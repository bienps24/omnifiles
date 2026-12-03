<?php
/**
 * Terms of use, content rules and privacy: https://files.omnigate.info/terms.php
 */
require dirname(__DIR__) . '/src/App.php';

$c = Site::config();
$bot = Site::e($c['bot']);

Site::head(
    'Terms and privacy · OmniFiles',
    'The rules for sharing files with OmniFiles, how reports work, payments, and what data the bot keeps.',
    '/terms.php'
);
Site::header($c);
?>
<main id="main">
<section class="doc">
    <h1>Terms and privacy</h1>
    <p class="updated">Last updated December 3, 2026</p>

    <p>OmniFiles is a Telegram bot, @<?= $bot ?>, that turns files you send it into links you can share. By using the bot, its clone bots or this website, you agree to these terms.</p>

    <h2 id="using">Using OmniFiles</h2>
    <ul>
        <li>You need a Telegram account. Telegram’s own Terms of Service apply as well.</li>
        <li>You are responsible for the files you upload and for who you share your links with.</li>
        <li>We may change limits, prices or features. Changes to these terms are posted on this page.</li>
        <li>The service is provided as it is. We work to keep it running, but we can’t promise it will never be interrupted.</li>
    </ul>

    <h2 id="rules">Content rules</h2>
    <p>Only share files you have the right to share. These are not allowed:</p>
    <ul>
        <li>Pirated movies, series, music, software, books or courses, or any file that breaks someone’s copyright</li>
        <li>Sexual content of any kind, and anything involving minors</li>
        <li>Violence, terrorism, or content that promotes hate</li>
        <li>Malware, scams, phishing or stolen accounts and data</li>
        <li>Personal information or private photos of other people shared without their consent</li>
        <li>Anything else that is illegal or breaks Telegram’s Terms of Service</li>
    </ul>

    <h2 id="reports">Reports and removal</h2>
    <p>Anyone who opens a link can report it with the Report button under the files. We review reports and may, without notice:</p>
    <ul>
        <li>ban a link so it no longer opens</li>
        <li>ban the person who uploaded it, together with all of their links</li>
        <li>ban a clone bot that is used to break these rules</li>
    </ul>
    <p>Copyright holders can report a link the same way. If you need to reach us directly, write to us through the bot or our updates channel, @<?= Site::e($c['channel']) ?>.</p>

    <h2 id="clones">Clone bots</h2>
    <p>A clone bot works like OmniFiles under its owner’s name. The owner is responsible for how it is used, and the same content rules apply. Clone bots show OmniFiles ads unless the owner has Pro.</p>

    <h2 id="payments">Payments</h2>
    <ul>
        <li>Pro and extra clone bots are paid in Telegram Stars through @<?= Site::e($c['pay_bot']) ?>.</li>
        <li>Pro is a one-time payment of <?= (int) $c['pro'] ?> Stars with no renewals.</li>
        <li>An account banned for breaking the content rules loses Pro and clone bots without a refund.</li>
        <li>For any problem with a payment, contact us through the bot.</li>
    </ul>

    <h2 id="privacy">Privacy</h2>
    <p>To run the service, OmniFiles keeps:</p>
    <ul>
        <li>your Telegram user ID, first name, username and language</li>
        <li>the links you make, their settings, and references to the files in them</li>
        <li>who opened each link and when, so limits and stats work</li>
        <li>reports you send and payments you make</li>
    </ul>
    <p>Your files themselves stay on Telegram. We don’t sell your data or share it with advertisers. We may share information when the law requires it or to stop abuse. To have your data deleted, contact us through the bot.</p>
</section>
</main>
<?php
Site::footer($c);
