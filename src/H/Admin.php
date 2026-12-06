<?php
namespace H;

use App;
use Crypto;
use Ctx;
use Db;
use Tg;
use Ui;

/**
 * Admin panel. On the main bot: the OmniFiles admin (ADMIN_ID). On a clone: its owner sees that bot's numbers.
 *
 * Commands (main bot, admin only):
 *   /admin                  panel
 *   /banlink <code|url>     /unbanlink <code|url>
 *   /banuser <user id>      /unbanuser <user id>
 *   /banbot <@username|id>  /unbanbot <@username|id>
 *   /link <code or link>    who uploaded a link, what is in it
 *   /user <id|@username>    everything about one user: uploads, reports, bots
 *   /alllinks [id|@username] every link, newest first, with who uploaded it; filter by uploader
 *   /view <code or link>    see the files of any link yourself, then ban from there
 *   /addpro <id|@username>  give Pro by hand (the user gets a message)
 *   /delpro <id|@username>  take Pro back
 *   /emojipack [map]        build the Omni emoji packs and switch the bot to them
 *   /emojis                 every emoji the bot uses: Premium or still normal
 *   /setemoji 🔗📁✅         (Premium emoji) each replaces the normal emoji it is based on
 *   /setemoji 🗂 <Premium>   the Premium emoji replaces 🗂
 *   /delemoji 🔗             back to the normal emoji
 *   send a message with custom emoji → the bot replies with their ids
 */
final class Admin
{
    private static function global(Ctx $c): bool
    {
        return $c->isMain && $c->uid === App::adminId();
    }

    public static function command(Ctx $c, string $command, string $arg): bool
    {
        if ($command === '/admin') {
            self::home($c);
            return true;
        }
        if (!self::global($c)) {
            return false;
        }
        switch ($command) {
            case '/emojis':
                self::emojiList($c);
                return true;
            case '/emojipack':
                EmojiPack::command($c, $arg);
                return true;
            case '/setemoji':
                self::emojiSet($c, $arg);
                return true;
            case '/delemoji':
                $removed = [];
                preg_match_all(\Emoji::RE, $arg, $m);
                foreach ($m[0] as $emoji) {
                    \Emoji::delete($emoji);
                    $removed[] = $emoji;
                }
                $c->say($removed
                    ? '<code>' . implode(' ', $removed) . '</code> use the normal emoji again.'
                    : 'Usage: <code>/delemoji 🔗</code> (one or more normal emoji)');
                return true;
            case '/banlink':
            case '/unbanlink':
                $ban = $command === '/banlink';
                $code = strtolower(preg_replace('/^.*start=/', '', $arg));
                $n = Db::q('UPDATE links SET banned = ? WHERE code = ?', [$ban, $code])->rowCount();
                $c->say($n ? "✅ $n link(s) " . ($ban ? 'banned' : 'unbanned') : '❌ Link not found');
                return true;
            case '/banuser':
            case '/unbanuser':
                $ban = $command === '/banuser';
                $n = self::banUser((int) $arg, $ban);
                $c->say($n ? '✅ User ' . ($ban ? 'banned (with their links and bots)' : 'unbanned') : '❌ User not found');
                return true;
            case '/user':
                self::userInfo($c, $arg);
                return true;
            case '/alllinks':
                $uploader = trim($arg) === '' ? 0 : self::resolveUser($arg);
                if (trim($arg) !== '' && $uploader === 0) {
                    $c->say('❌ No user found. Use <code>/alllinks</code>, <code>/alllinks 123456789</code> or <code>/alllinks @username</code>');
                    return true;
                }
                self::allLinks($c, 0, $uploader, false);
                return true;
            case '/view':
                $link = self::findLink($arg);
                if ($link === null) {
                    $c->say('Usage: <code>/view abc123</code> or <code>/view https://t.me/OmniFilesApp?start=abc123</code>');
                    return true;
                }
                self::view($c, $link, 0);
                return true;
            case '/addpro':
            case '/delpro':
                self::setPro($c, $arg, $command === '/addpro');
                return true;
            case '/link':
                self::linkInfo($c, $arg);
                return true;
            case '/banbot':
            case '/unbanbot':
                $ban = $command === '/banbot';
                $key = ltrim($arg, '@');
                $n = Db::q(
                    'UPDATE bots SET status = ? WHERE is_main = FALSE AND (lower(username) = lower(?) OR id::text = ?)',
                    [$ban ? 'banned' : 'active', $key, $key]
                )->rowCount();
                $c->say($n ? '✅ Bot ' . ($ban ? 'banned' : 'unbanned') : '❌ Bot not found');
                return true;
        }
        return false;
    }

    /** /emojis: every emoji the bot uses, Premium (✅ shown animated) or not yet (⬜). */
    private static function emojiList(Ctx $c): void
    {
        \Emoji::reload();
        $used = \Emoji::used();
        $done = [];
        $todo = [];
        foreach ($used as $norm => $emoji) {
            $id = \Emoji::id($emoji);
            if ($id === null) {
                $todo[] = $emoji;
            } else {
                $done[] = '<tg-emoji emoji-id="' . $id . '">' . $emoji . '</tg-emoji>';
            }
        }
        $text = '<b>Premium emoji: ' . count($done) . ' / ' . count($used) . "</b>\n\n";
        if ($done) {
            $text .= "✅ Premium:\n" . implode(' ', $done) . "\n\n";
        }
        if ($todo) {
            $text .= "⬜ Still normal:\n<code>" . implode(' ', $todo) . "</code>\n\n";
        }
        $text .= "Set: <code>/setemoji</code> + Premium emoji (many at once is fine).\n"
            . "Pick a different look: <code>/setemoji 🗂</code> + the Premium emoji to show instead.\n"
            . "Remove: <code>/delemoji 🔗</code>";
        // Sent as-is: the ✅ list is already Premium, the ⬜ list must stay normal
        $c->tg->call('sendMessage', [
            'chat_id' => $c->chatId,
            'text' => $text,
            'parse_mode' => 'HTML',
        ]);
    }

    /**
     * /setemoji + Premium emoji.
     *   /setemoji 🔗📁✅        each Premium emoji replaces the normal emoji it is based on
     *   /setemoji 🗂 <Premium>  the Premium emoji replaces 🗂, whatever it is based on
     */
    private static function emojiSet(Ctx $c, string $arg): void
    {
        $text = (string) ($c->message['text'] ?? '');
        $utf16 = mb_convert_encoding($text, 'UTF-16LE', 'UTF-8');
        $customs = [];
        foreach ($c->message['entities'] ?? [] as $e) {
            if (($e['type'] ?? '') === 'custom_emoji') {
                $alt = mb_convert_encoding(substr($utf16, $e['offset'] * 2, $e['length'] * 2), 'UTF-8', 'UTF-16LE');
                $customs[] = ['offset' => (int) $e['offset'], 'alt' => $alt, 'id' => (string) $e['custom_emoji_id']];
            }
        }
        if (!$customs) {
            $c->say("Send Premium (animated) emoji with the command, e.g. <code>/setemoji</code> 🔗📁✅\n\nSend /emojis to see which ones the bot uses.");
            return;
        }

        // Explicit form: a normal emoji written before the first Premium one
        $firstOffset = $customs[0]['offset'];
        $before = mb_convert_encoding(substr($utf16, 0, $firstOffset * 2), 'UTF-8', 'UTF-16LE');
        $before = trim(preg_replace('#^/setemoji(@\w+)?#i', '', $before));
        $saved = [];
        if ($before !== '' && preg_match(\Emoji::RE, $before, $m) && count($customs) === 1) {
            \Emoji::save($m[0], $customs[0]['id']);
            $saved[] = '<tg-emoji emoji-id="' . $customs[0]['id'] . '">' . $m[0] . '</tg-emoji> → ' . $m[0];
        } else {
            foreach ($customs as $custom) {
                \Emoji::save($custom['alt'], $custom['id']);
                $saved[] = '<tg-emoji emoji-id="' . $custom['id'] . '">' . $custom['alt'] . '</tg-emoji> → ' . $custom['alt'];
            }
        }
        $c->tg->call('sendMessage', [
            'chat_id' => $c->chatId,
            'text' => "✅ Saved, live now:\n" . implode("\n", $saved) . "\n\nSend /emojis to see what is left.",
            'parse_mode' => 'HTML',
        ]);
    }

    /** Reply with the ids of custom emoji in the admin's message. */
    public static function emojiIds(Ctx $c): bool
    {
        $entities = $c->message['entities'] ?? $c->message['caption_entities'] ?? [];
        $text = (string) ($c->message['text'] ?? $c->message['caption'] ?? '');
        $lines = [];
        foreach ($entities as $e) {
            if (($e['type'] ?? '') === 'custom_emoji') {
                $emoji = mb_convert_encoding(
                    substr(mb_convert_encoding($text, 'UTF-16LE', 'UTF-8'), $e['offset'] * 2, $e['length'] * 2),
                    'UTF-8',
                    'UTF-16LE'
                );
                $lines[] = $emoji . ' <code>' . $e['custom_emoji_id'] . '</code>';
            }
        }
        if (!$lines) {
            return false;
        }
        $c->say("Custom emoji ids:\n" . implode("\n", $lines));
        return true;
    }

    public static function home(Ctx $c): void
    {
        $c->setState(null);
        if (self::global($c)) {
            $s = [
                'main_users' => (int) Db::val('SELECT COUNT(*) FROM users WHERE bot_id = ?', [$c->botId()]),
                'all_users' => (int) Db::val('SELECT COUNT(DISTINCT user_id) FROM users'),
                'today' => (int) Db::val("SELECT COUNT(*) FROM users WHERE created_at >= date_trunc('day', now())"),
                'links' => (int) Db::val('SELECT COUNT(*) FROM links'),
                'files' => (int) Db::val('SELECT COUNT(*) FROM files'),
                'opens' => (int) Db::val('SELECT COUNT(*) FROM open_events'),
                'clones' => (int) Db::val('SELECT COUNT(*) FROM bots WHERE is_main = FALSE'),
                'pro' => (int) Db::val('SELECT COUNT(*) FROM accounts WHERE is_pro'),
                'stars' => (int) Db::val('SELECT COALESCE(SUM(stars), 0) FROM payments WHERE NOT refunded'),
                'reports' => (int) Db::val("SELECT COUNT(*) FROM reports WHERE status = 'open'"),
            ];
            $text = "👥 Main bot users: {$s['main_users']}\n"
                . "🌍 Users (all bots): {$s['all_users']} · new today: {$s['today']}\n"
                . "🔗 Links: {$s['links']} · 📁 Files: {$s['files']}\n"
                . "👁 Opens: {$s['opens']}\n"
                . "🤖 Clone bots: {$s['clones']}\n"
                . "⭐ Pro users: {$s['pro']} · Stars earned: {$s['stars']}\n"
                . "⚠️ Open reports: {$s['reports']}";
            $rows = [
                [Ui::btn($c, '📢 Ads', 'adm:ads'), Ui::btn($c, '⚠️ Reports', 'adm:rep')],
                [Ui::btn($c, '🔗 All links', 'adm:al:0.0'), Ui::btn($c, '🔄 Refresh', 'adm:home')],
            ];
        } else {
            $text = '👥 Users: ' . (int) Db::val('SELECT COUNT(*) FROM users WHERE bot_id = ?', [$c->botId()]) . "\n"
                . '🔗 Links: ' . (int) Db::val('SELECT COUNT(*) FROM links WHERE bot_id = ?', [$c->botId()]) . "\n"
                . '👁 Opens: ' . (int) Db::val('SELECT COUNT(*) FROM open_events e JOIN links l ON l.id = e.link_id WHERE l.bot_id = ?', [$c->botId()]);
            $rows = [[Ui::btn($c, '🔄 Refresh', 'adm:home')]];
        }
        $caption = Ui::title($c, 'stats', '🛠', 'Admin') . "\n\n" . Ui::quote($text);
        Ui::show($c, 'stats', $caption, $rows, $c->callback === null);
    }

    public static function callback(Ctx $c, string $action, string $arg): void
    {
        if ($action === 'home') {
            self::home($c);
            return;
        }
        if (!self::global($c)) {
            $c->answer();
            return;
        }
        switch ($action) {
            case 'ads':
                self::ads($c);
                return;
            case 'at':
                Db::q('UPDATE ads SET active = NOT active WHERE id = ?', [(int) $arg]);
                self::ads($c);
                return;
            case 'ax':
                Db::q('DELETE FROM ads WHERE id = ?', [(int) $arg]);
                self::ads($c);
                return;
            case 'aa':
                $c->setState('admin_ad');
                $caption = Ui::title($c, 'ad', '📢', 'New ad') . "\n\n"
                    . Ui::quote("Send the ad in one line:\n<code>Text | Button | https://link</code>\n\nExample:\n<code>Join our channel for updates | Join | https://t.me/omnigatework</code>");
                Ui::show($c, 'help', $caption, [[Ui::btn($c, '✖️ Cancel', 'adm:ads')]]);
                return;
            case 'rep':
                self::reports($c);
                return;
            case 'al':
                [$page, $uploader] = array_map('intval', explode('.', $arg . '.0'));
                self::allLinks($c, $page, $uploader, true);
                return;
            case 'vw':
                if (($c->callback['message']['chat']['type'] ?? 'private') !== 'private') {
                    $c->chatId = $c->uid; // from the backup channel: files go to the admin's own chat
                }
                [$linkId, $offset] = array_map('intval', explode('.', $arg . '.0'));
                $link = Db::one('SELECT l.*, b.username FROM links l JOIN bots b ON b.id = l.bot_id WHERE l.id = ?', [$linkId]);
                if ($link !== null) {
                    $c->answer('Sending the files…');
                    self::view($c, $link, $offset);
                }
                return;
            case 'lb':
                $link = Db::one('SELECT banned FROM links WHERE id = ?', [(int) $arg]);
                if ($link !== null) {
                    Db::q('UPDATE links SET banned = ? WHERE id = ?', [!$link['banned'], (int) $arg]);
                    $c->answer($link['banned'] ? 'Link unbanned' : 'Link banned');
                    self::refreshViewCard($c, (int) $arg);
                }
                return;
            case 'ub':
                $owner = (int) Db::val('SELECT owner_id FROM links WHERE id = ?', [(int) $arg]);
                if ($owner) {
                    self::banUser($owner, true);
                    $c->answer('Uploader banned, with all their links');
                    self::refreshViewCard($c, (int) $arg);
                }
                return;
            case 'rd':
                self::reportScreen($c, (int) $arg);
                return;
            case 'bu':
                $report = Db::one(
                    'SELECT r.*, l.owner_id FROM reports r JOIN links l ON l.id = r.link_id WHERE r.id = ?',
                    [(int) $arg]
                );
                if ($report) {
                    self::banUser((int) $report['owner_id'], true);
                    Db::q(
                        "UPDATE reports SET status = 'banned' WHERE status = 'open'
                         AND link_id IN (SELECT id FROM links WHERE owner_id = ?)",
                        [(int) $report['owner_id']]
                    );
                }
                $c->answer('Uploader banned, with all their links');
                self::afterAction($c);
                return;
            case 'bl':
            case 'ig':
                $report = Db::one('SELECT * FROM reports WHERE id = ?', [(int) $arg]);
                if ($report) {
                    if ($action === 'bl') {
                        Db::q('UPDATE links SET banned = TRUE WHERE id = ?', [(int) $report['link_id']]);
                        Db::q("UPDATE reports SET status = 'banned' WHERE link_id = ?", [(int) $report['link_id']]);
                    } else {
                        Db::q("UPDATE reports SET status = 'ignored' WHERE id = ?", [(int) $arg]);
                    }
                }
                $c->answer($action === 'bl' ? 'Link banned' : 'Ignored');
                self::afterAction($c);
                return;
        }
    }

    private static function ads(Ctx $c): void
    {
        $c->setState(null);
        $ads = Db::all('SELECT * FROM ads ORDER BY id');
        $text = $ads ? 'Tap an ad to turn it on/off. Free users see one active ad at random.' : 'No ads yet. Free users see the default ad (your news channel).';
        $rows = [];
        foreach ($ads as $ad) {
            $rows[] = [
                Ui::btn($c, ($ad['active'] ? '✅ ' : '⏸ ') . mb_strimwidth($ad['text'], 0, 30, '…'), 'adm:at:' . $ad['id']),
                Ui::btn($c, '🗑', 'adm:ax:' . $ad['id'], 'danger'),
            ];
        }
        $rows[] = [Ui::btn($c, '➕ Add ad', 'adm:aa', 'success')];
        $rows[] = [Ui::back($c, 'adm:home')];
        $caption = Ui::title($c, 'ad', '📢', 'Ads') . "\n\n" . Ui::quote($text);
        Ui::show($c, 'help', $caption, $rows);
    }

    public static function adText(Ctx $c, string $text): bool
    {
        $parts = array_map('trim', explode('|', $text));
        if (count($parts) !== 3 || !preg_match('#^(https?://|tg://)#', $parts[2])) {
            $c->say('❌ Format: <code>Text | Button | https://link</code>');
            return true;
        }
        Db::q('INSERT INTO ads (text, button_text, url) VALUES (?, ?, ?)', [$parts[0], $parts[1], $parts[2]]);
        $c->setState(null);
        $c->say('✅ Ad added.');
        self::ads($c);
        return true;
    }

    /** After a report action: back to the list (panel screen) or clear the alert's buttons. */
    private static function afterAction(Ctx $c): void
    {
        if (!empty($c->callback['message']['photo'])) {
            self::reports($c);
            return;
        }
        $c->tg->call('editMessageReplyMarkup', [
            'chat_id' => $c->chatId,
            'message_id' => $c->callback['message']['message_id'],
            'reply_markup' => ['inline_keyboard' => []],
        ]);
    }

    /** Ban or unban a user everywhere. Banning also bans their links and clone bots. Returns rows changed. */
    private static function banUser(int $userId, bool $ban): int
    {
        $n = Db::q('UPDATE users SET banned = ? WHERE user_id = ?', [$ban, $userId])->rowCount();
        if ($ban) {
            Db::q('UPDATE links SET banned = TRUE WHERE owner_id = ?', [$userId]);
            Db::q("UPDATE bots SET status = 'banned' WHERE owner_id = ? AND is_main = FALSE", [$userId]);
        }
        return $n;
    }

    /* ---------------- Who is who ---------------- */

    /** "Juan Dela Cruz @juan · 123456" with a tap-able name. Prefers what the given bot knows. */
    private static function person(int $userId, ?int $botId = null): string
    {
        $u = Db::one(
            'SELECT first_name, username FROM users WHERE user_id = ?
             ORDER BY (bot_id = ?) DESC, last_seen DESC LIMIT 1',
            [$userId, $botId ?? 0]
        );
        $name = trim((string) ($u['first_name'] ?? '')) !== '' ? $u['first_name'] : 'User';
        $line = '<a href="tg://user?id=' . $userId . '">' . Ui::esc(mb_strimwidth($name, 0, 32, '…')) . '</a>';
        if (!empty($u['username'])) {
            $line .= ' @' . Ui::esc($u['username']);
        }
        return $line . ' · <code>' . $userId . '</code>';
    }

    /** Short record of an uploader: Pro, links, files, reports against them, banned. */
    private static function uploaderStats(int $userId): string
    {
        $links = (int) Db::val('SELECT COUNT(*) FROM links WHERE owner_id = ?', [$userId]);
        $files = (int) Db::val('SELECT COUNT(*) FROM files f JOIN links l ON l.id = f.link_id WHERE l.owner_id = ?', [$userId]);
        $against = (int) Db::val('SELECT COUNT(*) FROM reports r JOIN links l ON l.id = r.link_id WHERE l.owner_id = ?', [$userId]);
        $acc = Ctx::account($userId);
        $banned = (bool) Db::val('SELECT bool_or(banned) FROM users WHERE user_id = ?', [$userId]);
        return ($acc['is_pro'] ? '⭐ Pro · ' : '')
            . "$links links · $files files · reported {$against}×"
            . ($banned ? ' · ⛔ banned' : '');
    }

    /** Short record of a reporter: how many reports, and how they were judged. */
    private static function reporterStats(int $userId): string
    {
        $r = Db::one(
            "SELECT COUNT(*) AS total,
                    COUNT(*) FILTER (WHERE status = 'banned') AS banned,
                    COUNT(*) FILTER (WHERE status = 'ignored') AS ignored
             FROM reports WHERE reporter_id = ?",
            [$userId]
        );
        return "{$r['total']} reports sent · {$r['banned']} led to a ban · {$r['ignored']} ignored";
    }

    /** What the link holds: "12 files (10 video, 2 photo) · 340 people opened". */
    private static function linkContents(int $linkId): string
    {
        $kinds = Db::all('SELECT kind, COUNT(*) AS n FROM files WHERE link_id = ? GROUP BY kind ORDER BY n DESC', [$linkId]);
        $total = array_sum(array_map(fn($k) => (int) $k['n'], $kinds));
        $parts = array_map(fn($k) => $k['n'] . ' ' . $k['kind'], $kinds);
        $people = (int) Db::val('SELECT COUNT(*) FROM opens WHERE link_id = ?', [$linkId]);
        return "$total files" . ($parts ? ' (' . implode(', ', $parts) . ')' : '') . " · $people people opened";
    }

    /** The full report card, used by the alert and the panel. */
    private static function reportText(int $reportId): ?string
    {
        $r = Db::one(
            'SELECT r.*, l.id AS lid, l.code, l.title, l.owner_id, l.bot_id, l.banned AS link_banned, l.created_at AS link_created, b.username
             FROM reports r JOIN links l ON l.id = r.link_id JOIN bots b ON b.id = l.bot_id WHERE r.id = ?',
            [$reportId]
        );
        if ($r === null) {
            return null;
        }
        $others = (int) Db::val('SELECT COUNT(*) FROM reports WHERE link_id = ?', [(int) $r['lid']]);
        return "⚠️ <b>Report #{$r['id']}</b> · {$r['reason']} · " . $r['status'] . "\n"
            . 'Reported ' . date('M j, H:i', strtotime($r['created_at'])) . " UTC · this link has $others report(s)\n\n"
            . "🔗 <b>Link</b>\n"
            . "https://t.me/{$r['username']}?start={$r['code']}\n"
            . Ui::esc($r['title']) . "\n"
            . self::linkContents((int) $r['lid'])
            . ($r['link_banned'] ? "\n⛔ link banned" : '') . "\n\n"
            . "📤 <b>Uploaded by</b>\n"
            . self::person((int) $r['owner_id'], (int) $r['bot_id']) . "\n"
            . self::uploaderStats((int) $r['owner_id']) . "\n\n"
            . "🚩 <b>Reported by</b>\n"
            . self::person((int) $r['reporter_id'], (int) $r['bot_id']) . "\n"
            . self::reporterStats((int) $r['reporter_id']);
    }

    private static function reportButtons(Ctx $c, int $reportId, bool $panel): array
    {
        $linkId = (int) Db::val('SELECT link_id FROM reports WHERE id = ?', [$reportId]);
        $rows = [
            [Ui::btn($c, '👁 View files', 'adm:vw:' . $linkId, 'primary')],
            [
                Ui::btn($c, '🚫 Ban link', 'adm:bl:' . $reportId, 'danger'),
                Ui::btn($c, '⛔ Ban uploader', 'adm:bu:' . $reportId, 'danger'),
            ],
            [Ui::btn($c, 'Ignore', 'adm:ig:' . $reportId)],
        ];
        if ($panel) {
            $rows[] = [Ui::back($c, 'adm:rep')];
        }
        return $rows;
    }

    /** Panel: open reports, newest first, one button each. */
    private static function reports(Ctx $c): void
    {
        $reports = Db::all(
            "SELECT r.id, r.reason, r.reporter_id, l.owner_id, l.bot_id, l.title FROM reports r
             JOIN links l ON l.id = r.link_id
             WHERE r.status = 'open' ORDER BY r.id DESC LIMIT 5"
        );
        $lines = [];
        $rows = [];
        foreach ($reports as $r) {
            $lines[] = "<b>#{$r['id']}</b> · {$r['reason']} · " . Ui::esc(mb_strimwidth($r['title'], 0, 24, '…')) . "\n"
                . '📤 ' . self::person((int) $r['owner_id'], (int) $r['bot_id']) . "\n"
                . '🚩 ' . self::person((int) $r['reporter_id'], (int) $r['bot_id']);
            $rows[] = [Ui::btn($c, "🔎 Open report #{$r['id']}", 'adm:rd:' . $r['id'])];
        }
        $rows[] = [Ui::back($c, 'adm:home')];
        $text = $lines ? implode("\n\n", $lines) : 'No open reports.';
        $caption = Ui::title($c, 'report', '⚠️', 'Reports') . "\n\n" . Ui::quote($text);
        Ui::show($c, 'report', $caption, $rows);
    }

    private static function reportScreen(Ctx $c, int $reportId): void
    {
        $text = self::reportText($reportId);
        if ($text === null) {
            $c->answer('Report not found');
            return;
        }
        Ui::show($c, 'report', $text, self::reportButtons($c, $reportId, true));
    }

    /** /link <code or link>: who uploaded it, what is in it, reports. */
    private static function linkInfo(Ctx $c, string $arg): void
    {
        $l = self::findLink($arg);
        if ($l === null) {
            $c->say('Usage: <code>/link abc123</code> or <code>/link https://t.me/bot?start=abc123</code>');
            return;
        }
        $c->say(self::linkCard($l), ['inline_keyboard' => self::linkButtons($c, $l)]);
    }

    /** Link info: where, what is in it, who uploaded it. */
    private static function linkCard(array $l): string
    {
        $reports = (int) Db::val('SELECT COUNT(*) FROM reports WHERE link_id = ?', [(int) $l['id']]);
        return
            "🔗 <b>Link</b> · @{$l['username']}\n"
            . "https://t.me/{$l['username']}?start={$l['code']}\n"
            . Ui::esc($l['title']) . "\n"
            . self::linkContents((int) $l['id']) . "\n"
            . 'Made ' . date('M j Y, H:i', strtotime($l['created_at'])) . " UTC · $reports report(s)"
            . ($l['banned'] ? ' · ⛔ banned' : '') . "\n\n"
            . "📤 <b>Uploaded by</b>\n"
            . self::person((int) $l['owner_id'], (int) $l['bot_id']) . "\n"
            . self::uploaderStats((int) $l['owner_id']);
    }

    private static function linkButtons(Ctx $c, array $l, bool $withView = true): array
    {
        $rows = [];
        if ($withView) {
            $rows[] = [Ui::btn($c, '👁 View files', 'adm:vw:' . $l['id'], 'primary')];
        }
        $rows[] = [
            $l['banned']
                ? Ui::btn($c, '✅ Unban link', 'adm:lb:' . $l['id'], 'success')
                : Ui::btn($c, '🚫 Ban link', 'adm:lb:' . $l['id'], 'danger'),
            Ui::btn($c, '⛔ Ban uploader', 'adm:ub:' . $l['id'], 'danger'),
        ];
        return $rows;
    }

    /** A link from "abc123", "t.me/bot?start=abc123" or "https://t.me/bot?start=abc123". */
    private static function findLink(string $arg): ?array
    {
        $arg = trim($arg);
        if ($arg === '') {
            return null;
        }
        $bot = null;
        if (preg_match('~t\.me/([A-Za-z0-9_]+)\?start=([A-Za-z0-9_-]+)~', $arg, $m)) {
            [$bot, $code] = [$m[1], strtolower($m[2])];
        } else {
            $code = strtolower(preg_replace('/^.*start=/', '', $arg));
        }
        return Db::one(
            'SELECT l.*, b.username FROM links l JOIN bots b ON b.id = l.bot_id
             WHERE l.code = ? AND (CAST(? AS TEXT) IS NULL OR lower(b.username) = lower(CAST(? AS TEXT)))
             ORDER BY l.id DESC LIMIT 1',
            [$code, $bot, $bot]
        );
    }

    /* ---------------- All links / view files ---------------- */

    private const PAGE = 8;
    private const VIEW_BATCH = 30;

    /** Every link, newest first, 8 a page; optionally only one uploader's. */
    private static function allLinks(Ctx $c, int $page, int $uploader, bool $edit): void
    {
        $where = $uploader ? 'WHERE l.owner_id = ' . $uploader : '';
        $total = (int) Db::val("SELECT COUNT(*) FROM links l $where");
        $pages = max(1, (int) ceil($total / self::PAGE));
        $page = max(0, min($page, $pages - 1));
        $links = Db::all(
            "SELECT l.*, b.username,
                    (SELECT COUNT(*) FROM files f WHERE f.link_id = l.id) AS files,
                    (SELECT COUNT(*) FROM opens o WHERE o.link_id = l.id) AS people
             FROM links l JOIN bots b ON b.id = l.bot_id $where
             ORDER BY l.id DESC LIMIT " . self::PAGE . ' OFFSET ' . ($page * self::PAGE)
        );

        $head = $uploader
            ? '🔗 <b>Links by</b> ' . self::person($uploader) . "\n"
            : "🔗 <b>All links</b>\n";
        $lines = [];
        $rows = [];
        foreach ($links as $i => $l) {
            // Numbered across pages, so "View 12" on the button matches "12." in the list
            $n = $page * self::PAGE + $i + 1;
            $flags = ($l['banned'] ? ' ⛔' : '') . ($l['password_hash'] ? ' 🔑' : '') . ($l['paused'] ? ' ⏸' : '');
            $lines[] = "<b>$n. " . Ui::esc(mb_strimwidth($l['title'], 0, 34, '…')) . "</b>$flags\n"
                . "<code>{$l['code']}</code> · @{$l['username']} · " . date('M j, H:i', strtotime($l['created_at'])) . "\n"
                . '📁 ' . $l['files'] . ($l['files'] == 1 ? ' file' : ' files') . " · 👁 {$l['people']} opened\n"
                . '📤 ' . self::person((int) $l['owner_id'], (int) $l['bot_id']);
            $rows[] = [Ui::btn(
                $c,
                "👁 $n. " . mb_strimwidth($l['title'], 0, 30, '…'),
                'adm:vw:' . $l['id']
            )];
        }
        $text = $head . 'Page ' . ($page + 1) . " of $pages · $total links\n"
            . "Tap a button to see that link's files.\n\n"
            . ($lines ? implode("\n\n", $lines) : 'No links yet.');

        $nav = [];
        if ($page > 0) {
            $nav[] = Ui::btn($c, '◀️ Newer', 'adm:al:' . ($page - 1) . '.' . $uploader);
        }
        if ($page < $pages - 1) {
            $nav[] = Ui::btn($c, 'Older ▶️', 'adm:al:' . ($page + 1) . '.' . $uploader);
        }
        if ($nav) {
            $rows[] = $nav;
        }

        $params = [
            'chat_id' => $c->chatId,
            'text' => $text,
            'parse_mode' => 'HTML',
            'link_preview_options' => ['is_disabled' => true],
            'reply_markup' => ['inline_keyboard' => $rows],
        ];
        if ($edit && empty($c->callback['message']['photo'])) {
            $c->tg->call('editMessageText', $params + ['message_id' => (int) $c->callback['message']['message_id']]);
        } else {
            $c->tg->call('sendMessage', $params);
        }
    }

    /**
     * Send a link's files to the admin (30 at a time), then the link card with ban buttons.
     * Clone links are sent by that clone bot, because only it can send its files.
     */
    private static function view(Ctx $c, array $link, int $offset): void
    {
        $total = (int) Db::val('SELECT COUNT(*) FROM files WHERE link_id = ?', [(int) $link['id']]);
        $files = Db::all(
            'SELECT * FROM files WHERE link_id = ? ORDER BY position LIMIT ' . self::VIEW_BATCH . ' OFFSET ' . max(0, $offset),
            [(int) $link['id']]
        );
        $bot = Db::one('SELECT * FROM bots WHERE id = ?', [(int) $link['bot_id']]);
        $tg = $bot['is_main'] ? $c->tg : new Tg((string) Crypto::decrypt($bot['token_enc']));

        $sent = $files ? Deliver::sendForReview($tg, (int) $c->chatId, $files) : 0;
        if ($sent === null) {
            $c->say("⚠️ This link is on the clone bot @{$link['username']}, and only that bot can send its files.\n"
                . "Open @{$link['username']}, tap Start once, then tap 👁 View files again.");
            return;
        }

        $shownTo = $offset + count($files);
        $note = $total === 0
            ? '📭 This link has no files.'
            : "👁 Files " . ($offset + 1) . "–$shownTo of $total" . ($sent < count($files) ? ' · ' . (count($files) - $sent) . " couldn't be sent" : '')
                . ($bot['is_main'] ? '' : " · sent by @{$link['username']}");
        $rows = self::linkButtons($c, $link, false);
        if ($shownTo < $total) {
            array_unshift($rows, [Ui::btn($c, '👁 Next ' . min(self::VIEW_BATCH, $total - $shownTo) . ' files', 'adm:vw:' . $link['id'] . '.' . $shownTo, 'primary')]);
        }
        $c->say($note . "\n\n" . self::linkCard($link), ['inline_keyboard' => $rows]);
    }

    /**
     * Backup channel: who uploaded a link, where, and buttons to act on it.
     * Posted by the main bot, also for clone links (whose files the main bot can't copy).
     */
    public static function backupNotice(Ctx $c, int $linkId, int $count, bool $added, ?int $replyTo): void
    {
        $backup = App::backupChat();
        $link = Db::one('SELECT l.*, b.username, b.is_main FROM links l JOIN bots b ON b.id = l.bot_id WHERE l.id = ?', [$linkId]);
        if ($backup === null || $link === null) {
            return;
        }
        $main = $c->isMain ? $c->bot : Db::one('SELECT * FROM bots WHERE is_main LIMIT 1');
        $tg = $c->isMain ? $c->tg : new Tg((string) Crypto::decrypt($main['token_enc']));

        // Time in the admin's own time zone
        $tz = (int) (Db::val('SELECT tz_offset FROM users WHERE bot_id = ? AND user_id = ?', [(int) $main['id'], App::adminId()]) ?? 0);
        $when = gmdate('M j, H:i', time() + $tz * 60) . ' (UTC' . ($tz >= 0 ? '+' : '-') . rtrim(rtrim(number_format(abs($tz) / 60, 1), '0'), '.') . ')';

        $files = $count . ($count === 1 ? ' file' : ' files');
        $head = $added
            ? "➕ <b>$files added</b>"
            : "📤 <b>New link</b> · $files";
        if (!$link['is_main']) {
            $head .= " · clone @{$link['username']}";
        }
        $text = $head . "\n"
            . '<b>' . Ui::esc($link['title']) . "</b>\n"
            . "https://t.me/{$link['username']}?start={$link['code']}\n\n"
            . '👤 ' . self::person((int) $link['owner_id'], (int) $link['bot_id']) . "\n"
            . self::uploaderStats((int) $link['owner_id']) . "\n"
            . "🕐 $when";

        $params = [
            'chat_id' => $backup,
            'text' => $text,
            'parse_mode' => 'HTML',
            'link_preview_options' => ['is_disabled' => true],
            // Clone links: the files aren't in the channel, so offer to see them
            'reply_markup' => ['inline_keyboard' => self::linkButtons($c, $link, !$link['is_main'])],
        ];
        if ($replyTo !== null) {
            $params['reply_parameters'] = ['message_id' => $replyTo, 'allow_sending_without_reply' => true];
        }
        $tg->call('sendMessage', $params);
    }

    /** After a ban button on a link card: show the new state on the same card. */
    private static function refreshViewCard(Ctx $c, int $linkId): void
    {
        $link = Db::one('SELECT l.*, b.username FROM links l JOIN bots b ON b.id = l.bot_id WHERE l.id = ?', [$linkId]);
        $msg = $c->callback['message'] ?? null;
        if ($link === null || $msg === null || !empty($msg['photo'])) {
            return;
        }
        $old = $msg['reply_markup']['inline_keyboard'] ?? [];
        $hasView = isset($old[0][0]['callback_data']) && str_starts_with($old[0][0]['callback_data'], 'adm:vw:' . $linkId)
            && !str_contains($old[0][0]['callback_data'], '.');
        $rows = self::linkButtons($c, $link, $hasView);
        if (isset($old[0][0]['callback_data']) && str_contains($old[0][0]['callback_data'], 'adm:vw:' . $linkId . '.')) {
            array_unshift($rows, $old[0]);
        }
        $c->tg->call('editMessageReplyMarkup', [
            'chat_id' => $c->chatId,
            'message_id' => (int) $msg['message_id'],
            'reply_markup' => ['inline_keyboard' => $rows],
        ]);
    }

    /** A user id from "123456789" or "@username" (any bot they used), 0 if unknown. */
    private static function resolveUser(string $arg): int
    {
        $arg = trim($arg);
        if (ctype_digit($arg)) {
            return (int) $arg;
        }
        return (int) Db::val(
            'SELECT user_id FROM users WHERE lower(username) = lower(?) ORDER BY last_seen DESC LIMIT 1',
            [ltrim($arg, '@')]
        );
    }

    /** /addpro and /delpro: give or take back Pro by hand (no payment). */
    private static function setPro(Ctx $c, string $arg, bool $on): void
    {
        $userId = self::resolveUser($arg);
        if ($userId === 0) {
            $c->say('Usage: <code>/' . ($on ? 'addpro' : 'delpro') . ' 123456789</code> or <code>/' . ($on ? 'addpro' : 'delpro') . ' @username</code>'
                . ($arg !== '' && !ctype_digit(trim($arg)) ? "\n\n❌ No user with that @username has used the bot. Use their id." : ''));
            return;
        }
        $was = (bool) Ctx::account($userId)['is_pro'];
        if ($on) {
            Db::q('UPDATE accounts SET is_pro = TRUE, pro_since = COALESCE(pro_since, now()) WHERE user_id = ?', [$userId]);
        } else {
            Db::q('UPDATE accounts SET is_pro = FALSE, pro_since = NULL WHERE user_id = ?', [$userId]);
        }
        App::log(($on ? 'addpro ' : 'delpro ') . $userId . ' by admin ' . $c->uid);

        if ($was === $on) {
            $c->say(($on ? '⭐ Already Pro: ' : 'ℹ️ Not Pro: ') . self::person($userId));
            return;
        }
        $c->say(($on ? '⭐ Pro given to ' : '✅ Pro removed from ') . self::person($userId)
            . ($on ? "\nThey get no ads, unlimited files per link and 30 / 60 min auto-delete." : ''));
        if ($on) {
            self::tellProGift($userId);
        }
    }

    /** Message the user from the main bot: they got Pro from the admin. */
    private static function tellProGift(int $userId): void
    {
        $main = Db::one('SELECT * FROM bots WHERE is_main LIMIT 1');
        $u = $main ? Db::one('SELECT lang FROM users WHERE bot_id = ? AND user_id = ?', [(int) $main['id'], $userId]) : null;
        if ($u === null) {
            return; // never opened the main bot: Telegram won't let us message them
        }
        (new Tg((string) Crypto::decrypt($main['token_enc'])))->call('sendMessage', [
            'chat_id' => $userId,
            'text' => '🎁 ' . \Lang::t($u['lang'] ?: 'en', 'pro_gifted'),
            'parse_mode' => 'HTML',
        ]);
    }

    /** /user <id or @username>: everything about one person. */
    private static function userInfo(Ctx $c, string $arg): void
    {
        $userId = self::resolveUser($arg);
        $seen = $userId ? Db::one('SELECT MIN(created_at) AS first, MAX(last_seen) AS last FROM users WHERE user_id = ?', [$userId]) : null;
        if (!$userId || $seen['first'] === null) {
            $c->say('Usage: <code>/user 123456789</code> or <code>/user @username</code>');
            return;
        }
        $bots = Db::all(
            "SELECT username, status FROM bots WHERE owner_id = ? AND is_main = FALSE ORDER BY id",
            [$userId]
        );
        $recent = Db::all(
            'SELECT l.code, l.title, b.username, l.banned,
                    (SELECT COUNT(*) FROM files f WHERE f.link_id = l.id) AS files,
                    (SELECT COUNT(*) FROM reports r WHERE r.link_id = l.id) AS reports
             FROM links l JOIN bots b ON b.id = l.bot_id WHERE l.owner_id = ? ORDER BY l.id DESC LIMIT 5',
            [$userId]
        );
        $text = "👤 <b>User</b>\n"
            . self::person($userId) . "\n"
            . 'First seen ' . date('M j Y', strtotime($seen['first'])) . ' · last active ' . date('M j, H:i', strtotime($seen['last'])) . " UTC\n\n"
            . "📤 <b>As uploader</b>\n" . self::uploaderStats($userId) . "\n\n"
            . "🚩 <b>As reporter</b>\n" . self::reporterStats($userId);
        if ($bots) {
            $text .= "\n\n🤖 <b>Clone bots</b>\n" . implode("\n", array_map(
                fn($b) => '@' . Ui::esc($b['username']) . ' · ' . $b['status'],
                $bots
            ));
        }
        if ($recent) {
            $text .= "\n\n🔗 <b>Latest links</b>\n" . implode("\n", array_map(
                fn($l) => "<code>{$l['code']}</code> · {$l['files']} files · {$l['reports']} reports"
                    . ($l['banned'] ? ' · ⛔' : '') . ' · ' . Ui::esc(mb_strimwidth($l['title'], 0, 24, '…')),
                $recent
            ));
        }
        $c->say($text);
    }

    /** Tell the admin about a new report, from the main bot. */
    public static function notifyReport(int $reportId): void
    {
        $admin = App::adminId();
        $main = Db::one('SELECT * FROM bots WHERE is_main LIMIT 1');
        if (!$admin || !$main) {
            return;
        }
        $text = self::reportText($reportId);
        if ($text === null) {
            return;
        }
        (new Tg((string) Crypto::decrypt($main['token_enc'])))->call('sendMessage', [
            'chat_id' => $admin,
            'text' => $text,
            'parse_mode' => 'HTML',
            'link_preview_options' => ['is_disabled' => true],
            'reply_markup' => ['inline_keyboard' => [
                [['text' => '👁 View files', 'callback_data' => 'adm:vw:' . (int) Db::val('SELECT link_id FROM reports WHERE id = ?', [$reportId]), 'style' => 'primary']],
                [
                    ['text' => '🚫 Ban link', 'callback_data' => 'adm:bl:' . $reportId, 'style' => 'danger'],
                    ['text' => '⛔ Ban uploader', 'callback_data' => 'adm:bu:' . $reportId, 'style' => 'danger'],
                ],
                [['text' => 'Ignore', 'callback_data' => 'adm:ig:' . $reportId]],
            ]],
        ]);
    }
}
