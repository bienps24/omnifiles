<?php
namespace H;

use App;
use Ctx;
use Db;
use Tg;
use Ui;

/**
 * Someone opens a link: checks, password, sending the files as albums, auto-delete, re-send, report.
 */
final class Deliver
{
    /** Kinds that can share one album, by family. */
    private const FAMILY = ['photo' => 'visual', 'video' => 'visual', 'document' => 'document', 'audio' => 'audio'];

    private const SEND_METHOD = [
        'photo' => ['sendPhoto', 'photo'],
        'video' => ['sendVideo', 'video'],
        'document' => ['sendDocument', 'document'],
        'audio' => ['sendAudio', 'audio'],
        'voice' => ['sendVoice', 'voice'],
        'animation' => ['sendAnimation', 'animation'],
        'video_note' => ['sendVideoNote', 'video_note'],
        'sticker' => ['sendSticker', 'sticker'],
    ];

    public const REPORT_REASONS = ['illegal', 'adult', 'scam', 'copyright', 'other'];

    public static function open(Ctx $c, string $code): void
    {
        $link = \Links::byCode($c->botId(), $code);
        if ($link === null) {
            self::notice($c, 'deleted', 'gone_title', 'link_missing');
            return;
        }
        if ($c->userIsNew) {
            Db::q('UPDATE users SET joined_via = ? WHERE bot_id = ? AND user_id = ?', [(int) $link['id'], $c->botId(), $c->uid]);
        }
        if ($link['banned']) {
            self::notice($c, 'report', 'gone_title', 'link_removed');
            return;
        }
        if ($link['paused']) {
            self::notice($c, 'paused', 'paused_title', 'link_paused');
            return;
        }
        if ($link['expires_at'] !== null && strtotime($link['expires_at']) < time()) {
            self::notice($c, 'paused', 'expired_title', 'link_expired');
            return;
        }
        $seen = Db::val('SELECT 1 FROM opens WHERE link_id = ? AND user_id = ?', [(int) $link['id'], $c->uid]);
        if ($link['max_people'] !== null && !$seen) {
            $people = (int) Db::val('SELECT COUNT(*) FROM opens WHERE link_id = ?', [(int) $link['id']]);
            if ($people >= (int) $link['max_people'] && (int) $link['owner_id'] !== $c->uid) {
                self::notice($c, 'people', 'full_title', 'link_full');
                return;
            }
        }
        if (!self::joinedIfNeeded($c, $link)) {
            return;
        }
        if ($link['password_hash'] !== null && (int) $link['owner_id'] !== $c->uid) {
            $c->setState('link_password', ['link' => (int) $link['id'], 'new' => $c->userIsNew]);
            $caption = Ui::title($c, 'password', '🔑', $c->t('t_password_needed')) . "\n\n"
                . Ui::quote($c->t('password_needed_text') . "\n💡 " . $c->t('password_needed_tip'));
            Ui::show($c, 'password_needed', $caption, [[Ui::btn($c, '✖️ ' . $c->t('btn_cancel'), 'pwc', null, 'cancel')]], true);
            return;
        }
        self::deliver($c, $link, false, $c->userIsNew);
    }

    /* ---------------- Must join (Pro) ---------------- */

    /** The channel viewers must join for this link, or null when there is none to enforce. */
    private static function mustJoinOf(Ctx $c, array $link): ?array
    {
        $mj = $link['must_join'] ? json_decode($link['must_join'], true) : null;
        if (!is_array($mj) || empty($mj['id'])) {
            return null;
        }
        if ((int) $link['owner_id'] === $c->uid || !Ctx::proOn($c->bot, (int) $link['owner_id'])) {
            return null; // the owner, or the uploader is no longer Pro
        }
        return $mj;
    }

    /** null = can't tell (bot removed from the channel, Telegram error): let the viewer through. */
    private static function isMember(Ctx $c, array $mj): ?bool
    {
        $res = $c->tg->call('getChatMember', ['chat_id' => (int) $mj['id'], 'user_id' => $c->uid]);
        if (!$res['ok']) {
            return null;
        }
        $m = $res['result'];
        return in_array($m['status'], ['creator', 'administrator', 'member'], true)
            || ($m['status'] === 'restricted' && !empty($m['is_member']));
    }

    /** True when the viewer may continue; otherwise shows "Join first". */
    private static function joinedIfNeeded(Ctx $c, array $link): bool
    {
        $mj = self::mustJoinOf($c, $link);
        if ($mj === null || self::isMember($c, $mj) !== false) {
            return true;
        }
        $title = '<b>' . Ui::esc($mj['title']) . '</b>';
        $caption = Ui::title($c, 'channel', '📣', $c->t('t_join_first')) . "\n\n"
            . Ui::quote($c->t('join_first_text', ['title' => $title]));
        Ui::show($c, 'link_ready', $caption . Ui::credit($c), [
            [Ui::urlBtn($c, '📣 ' . $c->t('btn_join_channel'), $mj['url'], 'primary', 'channel')],
            [Ui::btn($c, '✅ ' . $c->t('btn_joined'), 'mjc:' . $link['id'], 'success', 'done')],
        ], true, true);
        return false;
    }

    /** "✅ I joined": check again, then carry on with the link (password, files). */
    public static function joinedCheck(Ctx $c, int $linkId): void
    {
        $link = Db::one('SELECT * FROM links WHERE id = ? AND bot_id = ?', [$linkId, $c->botId()]);
        if ($link === null) {
            $c->answer();
            return;
        }
        $mj = self::mustJoinOf($c, $link);
        if ($mj !== null && self::isMember($c, $mj) === false) {
            $c->answer($c->t('not_joined_yet'), true);
            return;
        }
        $c->answer('✅');
        $c->tg->call('deleteMessage', ['chat_id' => $c->chatId, 'message_id' => (int) $c->callback['message']['message_id']]);
        self::open($c, $link['code']);
    }

    private static function notice(Ctx $c, string $banner, string $titleKey, string $textKey): void
    {
        $caption = Ui::title($c, 'info', 'ℹ️', $c->t($titleKey)) . "\n\n" . Ui::quote($c->t($textKey));
        Ui::show($c, $banner, $caption . Ui::credit($c), ['reply' => Ui::menu($c)], true, true);
    }

    public static function passwordText(Ctx $c, int $linkId, string $text): bool
    {
        $c->tg->call('deleteMessage', ['chat_id' => $c->chatId, 'message_id' => $c->message['message_id']]);
        $link = Db::one('SELECT * FROM links WHERE id = ? AND bot_id = ?', [$linkId, $c->botId()]);
        if (!$link || $link['password_hash'] === null) {
            $c->setState(null);
            return true;
        }
        if (!password_verify(trim($text), $link['password_hash'])) {
            $c->say('❌ ' . $c->t('password_wrong'));
            return true;
        }
        $wasNew = (bool) ($c->stateData()['new'] ?? false);
        $c->setState(null);
        self::deliver($c, $link, false, $wasNew);
        return true;
    }

    public static function passwordCancel(Ctx $c): void
    {
        $c->setState(null);
        $c->answer($c->t('cancelled'));
        $c->tg->call('deleteMessage', ['chat_id' => $c->chatId, 'message_id' => $c->callback['message']['message_id']]);
    }

    /** Re-send button after auto-delete. */
    public static function resend(Ctx $c, int $linkId): void
    {
        $link = Db::one('SELECT * FROM links WHERE id = ? AND bot_id = ?', [$linkId, $c->botId()]);
        if (!$link || !$link['resend']) {
            $c->answer($c->t('resend_off'), true);
            return;
        }
        if ($link['banned'] || $link['paused'] || ($link['expires_at'] !== null && strtotime($link['expires_at']) < time())) {
            $c->answer($c->t('link_unavailable'), true);
            return;
        }
        $c->answer();
        self::deliver($c, $link, true, false);
    }

    /** Send every file of the link, then the info message, and schedule the auto-delete. */
    public static function deliver(Ctx $c, array $link, bool $isResend, bool $isNewUser): void
    {
        $files = Db::all('SELECT * FROM files WHERE link_id = ? ORDER BY position', [(int) $link['id']]);
        // The uploader decides: files can be saved and forwarded unless 🛡 is on for this link
        $protect = (bool) $link['protect'];
        $sent = [];
        $official = \Links::isOfficial($c, $link);

        if ($official) {
            $caption = Ui::title($c, 'official', '✅', $c->t('official_label') . ' · OmniFiles') . "\n\n"
                . Ui::quote('<b>' . Ui::esc($link['title']) . "</b>\n" . $c->t('official_from'));
            $m = Ui::show($c, 'official', $caption, [], true, true);
            if ($m) {
                $sent[] = (int) $m['message_id'];
            }
        }

        if ($link['intro']) {
            $m = $c->tg->get('sendMessage', ['chat_id' => $c->chatId, 'text' => $link['intro'], 'protect_content' => $protect]);
            if ($m) {
                $sent[] = (int) $m['message_id'];
            }
        }

        foreach (self::groups($files) as $group) {
            $ids = self::sendGroup($c->tg, $c->chatId, $group, $protect);
            if ($ids === null) {
                // 403: the person blocked the bot
                Db::q('UPDATE users SET blocked = TRUE WHERE bot_id = ? AND user_id = ?', [$c->botId(), $c->uid]);
                return;
            }
            array_push($sent, ...$ids);
        }

        $seconds = self::autodeleteFor($c, $link);
        $minutes = intdiv($seconds, 60);
        $text = Ui::e($c, 'clock', '⏲') . ' ' . $c->t('files_will_delete', ['n' => $minutes]);
        if ($link['resend']) {
            $text .= "\n🔁 " . $c->t('files_resend_hint');
        }
        $rows = [];
        if ($link['resend']) {
            $rows[] = [Ui::btn($c, '🔁 ' . $c->t('btn_get_again'), 'get:' . $link['id'], 'success', 'resend')];
        }
        if ($official) {
            // No report button and no random ad: the buttons point to OmniFiles itself
            $text = '✅ <b>' . $c->t('official_after') . "</b>\n\n" . $text;
            $rows[] = [Ui::btn($c, '🚀 ' . $c->t('btn_start_sharing'), 'wl', 'success', 'rocket')];
            $rows[] = [
                Ui::urlBtn($c, '📣 ' . $c->t('btn_updates'), 'https://t.me/' . ltrim(App::newsChannel(), '@'), 'primary', 'channel'),
                Ui::urlBtn($c, '🌐 ' . $c->t('btn_website'), App::websiteUrl(), null, 'website'),
            ];
        } else {
            $rows[] = [Ui::btn($c, '⚠️ ' . $c->t('btn_report'), 'rp:' . $link['id'], null, 'report')];
            $ad = Ui::ad($c);
            if ($ad) {
                $text .= $ad[0];
                $rows[] = $ad[1];
            }
        }
        $info = $c->tg->get('sendMessage', [
            'chat_id' => $c->chatId,
            'text' => \Emoji::render($c, $text . Ui::credit($c)),
            'parse_mode' => 'HTML',
            'link_preview_options' => ['is_disabled' => true],
            'protect_content' => $c->protect(),
            'reply_markup' => ['inline_keyboard' => $rows],
        ]);
        if ($info && !$link['resend']) {
            $sent[] = (int) $info['message_id'];
        }

        if ($sent) {
            Db::q(
                'INSERT INTO deletions (bot_id, chat_id, message_ids, due_at) VALUES (?, ?, ?::bigint[], ?)',
                [$c->botId(), $c->chatId, '{' . implode(',', $sent) . '}', gmdate('c', time() + $seconds)]
            );
        }

        // Stats
        Db::q('INSERT INTO open_events (link_id, user_id) VALUES (?, ?)', [(int) $link['id'], $c->uid]);
        Db::q(
            'INSERT INTO opens (link_id, user_id, was_new) VALUES (?, ?, ?)
             ON CONFLICT (link_id, user_id) DO UPDATE SET times = opens.times + 1, last_at = now()',
            [(int) $link['id'], $c->uid, $isNewUser]
        );
    }

    /** The link's auto-delete time; 30 min / 60 min work only while the link owner is Pro. */
    private static function autodeleteFor(Ctx $c, array $link): int
    {
        $seconds = (int) $link['autodelete_sec'];
        if (in_array($seconds, \Links::AUTODELETE_PRO, true) && !Ctx::proOn($c->bot, (int) $link['owner_id'])) {
            return \Links::AUTODELETE_FREE_MAX;
        }
        return $seconds;
    }


    /** Split files into sendable groups: albums of up to 10 of the same family, others alone. */
    private static function groups(array $files): array
    {
        $groups = [];
        $current = [];
        $family = null;
        foreach ($files as $f) {
            $fam = self::FAMILY[$f['kind']] ?? null;
            if ($fam === null) {
                if ($current) {
                    $groups[] = $current;
                    $current = [];
                }
                $groups[] = [$f];
                $family = null;
                continue;
            }
            if ($fam !== $family || count($current) >= 10) {
                if ($current) {
                    $groups[] = $current;
                }
                $current = [];
                $family = $fam;
            }
            $current[] = $f;
        }
        if ($current) {
            $groups[] = $current;
        }
        return $groups;
    }

    /**
     * Admin view: send files to a chat with no protection, no auto-delete and no open counted.
     * A file the bot can no longer send is copied from the backup channel when there is a copy.
     * Returns how many files arrived, or null if this bot can't message the chat (never started).
     */
    public static function sendForReview(Tg $tg, int $chatId, array $files): ?int
    {
        $sent = 0;
        $backup = App::backupChat();
        foreach (self::groups($files) as $group) {
            $ids = self::sendGroup($tg, $chatId, $group, false);
            if ($ids === null) {
                return null;
            }
            if ($ids) {
                $sent += count($group);
                continue;
            }
            foreach ($group as $f) {
                if ($backup !== null && $f['backup_msg_id']) {
                    $res = $tg->call('copyMessage', [
                        'chat_id' => $chatId,
                        'from_chat_id' => $backup,
                        'message_id' => (int) $f['backup_msg_id'],
                    ]);
                    $sent += $res['ok'] ? 1 : 0;
                }
            }
        }
        return $sent;
    }

    /** Returns sent message ids, or null if the user blocked the bot. */
    private static function sendGroup(Tg $tg, int $chatId, array $group, bool $protect): ?array
    {
        if (count($group) === 1 || !isset(self::FAMILY[$group[0]['kind']])) {
            $f = $group[0];
            [$method, $field] = self::SEND_METHOD[$f['kind']] ?? ['sendDocument', 'document'];
            $params = ['chat_id' => $chatId, $field => $f['file_id'], 'protect_content' => $protect];
            if ($f['caption'] && !in_array($f['kind'], ['sticker', 'video_note'], true)) {
                $params['caption'] = $f['caption'];
            }
            $res = $tg->call($method, $params);
            if (!$res['ok']) {
                return ($res['error_code'] ?? 0) === 403 ? null : [];
            }
            return [(int) $res['result']['message_id']];
        }

        $media = [];
        foreach ($group as $f) {
            $item = ['type' => $f['kind'], 'media' => $f['file_id']];
            if ($f['caption']) {
                $item['caption'] = $f['caption'];
            }
            $media[] = $item;
        }
        $res = $tg->call('sendMediaGroup', ['chat_id' => $chatId, 'media' => $media, 'protect_content' => $protect]);
        if (!$res['ok']) {
            return ($res['error_code'] ?? 0) === 403 ? null : [];
        }
        return array_map(fn($m) => (int) $m['message_id'], $res['result']);
    }

    /* ---------------- Report ---------------- */

    public static function report(Ctx $c, int $linkId): void
    {
        $rows = [];
        foreach (self::REPORT_REASONS as $reason) {
            $rows[] = [Ui::btn($c, $c->t('reason_' . $reason), "rpr:$linkId:$reason")];
        }
        $caption = Ui::title($c, 'report', '⚠️', $c->t('t_report')) . "\n\n" . Ui::quote($c->t('report_text'));
        Ui::show($c, 'report', $caption, $rows, true);
    }

    public static function reportReason(Ctx $c, int $linkId, string $reason): void
    {
        if (!in_array($reason, self::REPORT_REASONS, true)) {
            return;
        }
        $link = Db::one('SELECT * FROM links WHERE id = ? AND bot_id = ?', [$linkId, $c->botId()]);
        if (!$link) {
            return;
        }
        $already = Db::val('SELECT 1 FROM reports WHERE link_id = ? AND reporter_id = ?', [$linkId, $c->uid]);
        if (!$already) {
            $reportId = (int) Db::val(
                'INSERT INTO reports (link_id, reporter_id, reason) VALUES (?, ?, ?) RETURNING id',
                [$linkId, $c->uid, $reason]
            );
            Admin::notifyReport($reportId);
        }
        $c->answer($c->t('report_thanks'), true);
        $c->tg->call('deleteMessage', ['chat_id' => $c->chatId, 'message_id' => $c->callback['message']['message_id']]);
    }
}
