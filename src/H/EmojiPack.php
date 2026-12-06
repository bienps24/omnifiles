<?php
namespace H;

use App;
use Ctx;
use Db;
use Emoji;

/**
 * /emojipack (admin): turns the Omni emoji in assets/emoji into two Telegram custom emoji packs,
 * then makes the bot use the icon pack everywhere.
 *
 *   /emojipack        build (or rebuild) both packs, then map the icons to the bot's emoji
 *   /emojipack map    only map again (and update the pack titles), from packs that already exist
 *
 * Packs (owned by ADMIN_ID, made by the main bot):
 *   omni_icons_by_<bot>  one icon for every emoji the bot uses  → mapped, shown in all texts and buttons
 *   omni_by_<bot>        Omni the mascot, 30 expressions        → for chats, posts and reactions
 */
final class EmojiPack
{
    private const SETS = [
        'icons' => ['slug' => 'omni_icons', 'title' => 'OmniFiles Icons', 'map' => true],
        'omni' => ['slug' => 'omni', 'title' => 'Omni', 'map' => false],
    ];

    /** Telegram takes at most 50 emoji when a pack is created; the rest are added one by one. */
    private const FIRST_BATCH = 50;

    public static function command(Ctx $c, string $arg): void
    {
        set_time_limit(900);
        $onlyMap = strtolower(trim($arg)) === 'map';

        // One build at a time
        $running = Db::val("SELECT value FROM settings WHERE key = 'emojipack_running'");
        if ($running !== null && time() - (int) $running < 900) {
            $c->say('⏳ The emoji packs are already being built. You will get a message when they are ready.');
            return;
        }
        Db::q(
            "INSERT INTO settings (key, value) VALUES ('emojipack_running', ?) ON CONFLICT (key) DO UPDATE SET value = EXCLUDED.value",
            [(string) time()]
        );

        try {
            $manifest = json_decode((string) file_get_contents(App::root() . '/assets/emoji/manifest.json'), true);
            $c->say($onlyMap
                ? '⏳ Mapping the icon pack to the bot…'
                : '⏳ Building the Omni emoji packs. This takes about two minutes…');

            $lines = [];
            foreach (self::SETS as $key => $set) {
                $name = $set['slug'] . '_by_' . $c->bot['username'];
                $set['title'] = self::title($set['title']);
                if (!$onlyMap) {
                    $error = self::build($c, $name, $set['title'], $key, $manifest[$key]);
                    if ($error !== null) {
                        $lines[] = "❌ <b>{$set['title']}</b>: $error";
                        continue;
                    }
                }
                $pack = $c->tg->get('getStickerSet', ['name' => $name]);
                if (!$pack) {
                    $lines[] = "❌ <b>{$set['title']}</b>: pack not found. Send /emojipack to build it.";
                    continue;
                }
                if (($pack['title'] ?? '') !== $set['title']) {
                    $c->tg->call('setStickerSetTitle', ['name' => $name, 'title' => $set['title']]);
                }
                $count = count($pack['stickers']);
                $line = "✅ <b>{$set['title']}</b>: $count emoji\nt.me/addemoji/$name";
                if ($set['map']) {
                    $mapped = 0;
                    foreach ($pack['stickers'] as $sticker) {
                        if (!empty($sticker['emoji']) && !empty($sticker['custom_emoji_id'])) {
                            Emoji::save($sticker['emoji'], (string) $sticker['custom_emoji_id']);
                            $mapped++;
                        }
                    }
                    $line .= "\n🔁 $mapped emoji in the bot now use these icons";
                }
                $lines[] = $line;
            }
            Emoji::reload();
            $c->say(implode("\n\n", $lines) . "\n\nSend /emojis to check every emoji the bot uses.");
        } finally {
            Db::q("DELETE FROM settings WHERE key = 'emojipack_running'");
        }
    }

    /** "OmniFiles Icons · @omnigatework": the pack title carries the updates channel (NEWS_CHANNEL). */
    private static function title(string $base): string
    {
        $channel = ltrim(App::newsChannel(), '@');
        return mb_substr($channel !== '' ? "$base · @$channel" : $base, 0, 64);
    }

    /** Create the pack from scratch (an old one with the same name is deleted first). Returns an error or null. */
    private static function build(Ctx $c, string $name, string $title, string $dir, array $items): ?string
    {
        $folder = App::root() . '/assets/emoji/' . $dir;
        if ($c->tg->get('getStickerSet', ['name' => $name])) {
            $c->tg->call('deleteStickerSet', ['name' => $name]);
        }

        $first = array_slice($items, 0, self::FIRST_BATCH);
        $stickers = [];
        $files = [];
        foreach ($first as $i => $item) {
            $stickers[] = ['sticker' => "attach://e$i", 'format' => 'video', 'emoji_list' => [$item['emoji']]];
            $files["e$i"] = "$folder/{$item['file']}";
        }
        $res = self::withRetry(fn() => $c->tg->call('createNewStickerSet', [
            'user_id' => App::adminId(),
            'name' => $name,
            'title' => $title,
            'sticker_type' => 'custom_emoji',
            'stickers' => $stickers,
        ], $files));
        if (!$res['ok']) {
            return 'Telegram said: ' . ($res['description'] ?? 'unknown error');
        }

        $failed = [];
        foreach (array_slice($items, self::FIRST_BATCH) as $item) {
            $res = self::withRetry(fn() => $c->tg->call('addStickerToSet', [
                'user_id' => App::adminId(),
                'name' => $name,
                'sticker' => ['sticker' => 'attach://e', 'format' => 'video', 'emoji_list' => [$item['emoji']]],
            ], ['e' => "$folder/{$item['file']}"]));
            if (!$res['ok']) {
                $failed[] = $item['emoji'];
            }
        }
        return $failed ? 'not added: ' . implode(' ', $failed) : null;
    }

    /** Telegram slows down bulk uploads with 429 "Too Many Requests": wait as asked, then try again. */
    private static function withRetry(callable $call): array
    {
        for ($try = 0; $try < 5; $try++) {
            $res = $call();
            if ($res['ok'] || ($res['error_code'] ?? 0) !== 429) {
                return $res;
            }
            sleep((int) ($res['parameters']['retry_after'] ?? 5) + 1);
        }
        return $res;
    }
}
