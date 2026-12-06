<?php
/**
 * Website home: https://files.omnigate.info/
 * Health check for monitors: /health.php
 */
require dirname(__DIR__) . '/src/App.php';

$c = Site::config();
$bot = Site::e($c['bot']);
$botUrl = 'https://t.me/' . $bot;
$proUrl = 'https://t.me/' . Site::e($c['pay_bot']) . '?start=ofiles_pro';
$free = (int) $c['free_files'];

Site::head(
    'OmniFiles: share files on Telegram with one link',
    'Send photos, videos and documents to the OmniFiles bot and get one link. Set a password, a time limit or auto-delete. Free to start.'
);
Site::header($c);

// The six buttons of the bot's Limits screen, and what each one does
$limits = [
    ['icon' => 'hourglass', 'label' => 'Expires', 'value' => 'Never',
     'title' => 'Close the link on a date you choose',
     'text' => 'Pick a day and time, and the link stops working after it. Leave it on Never to keep it open.'],
    ['icon' => 'people', 'label' => 'People', 'value' => 'No limit',
     'title' => 'Let only a set number of people in',
     'text' => 'Choose how many people can open the link. When the last spot is taken, it closes for everyone else.'],
    ['icon' => 'key', 'label' => 'Password', 'value' => 'Off',
     'title' => 'Ask for a password first',
     'text' => 'Viewers type the password in the chat before the bot sends anything. Change or remove it any time.'],
    ['icon' => 'timer', 'label' => 'Auto-delete', 'value' => '5 min',
     'title' => 'Remove the files from the viewer’s chat',
     'text' => 'The files disappear from the viewer’s chat 1 or 5 minutes after they arrive. Pro adds 30 and 60 minutes.'],
    ['icon' => 'repeat', 'label' => 'Re-send', 'value' => 'On',
     'title' => 'Let viewers get the files again',
     'text' => 'After auto-delete, viewers can tap Get again to receive the files one more time. Turn it off to make every open count.'],
    ['icon' => 'shield', 'label' => 'No saving or sharing', 'value' => 'Off',
     'title' => 'Stop forwarding and saving',
     'text' => 'Off by default, so viewers can save and forward your files. Turn it on and nobody can forward them or save them to their device.'],
    ['icon' => 'megaphone', 'label' => 'Must join', 'value' => 'Off',
     'title' => 'Grow your channel with every link',
     'text' => 'With Pro, viewers join your channel before they get the files. Add the bot as an admin of your channel, and every link you share brings new members.'],
];
?>
<main id="main">

<section class="hero">
    <div class="hero-text">
        <h1>Send files on Telegram. Share them with one&nbsp;link.</h1>
        <p class="lead">OmniFiles keeps your photos, videos and documents together behind one link. You decide who can open it, for how long, and whether the files can be saved.</p>
        <div class="hero-actions">
            <a class="btn" href="<?= $botUrl ?>">Open @<?= $bot ?> in Telegram</a>
            <a class="btn btn-quiet" href="#pricing">Compare Free and Pro</a>
        </div>
        <p class="hero-note">Free to start. Works in <?= (int) $c['languages'] ?> languages.</p>
    </div>

    <div class="hero-demo">
        <img class="hero-omni" src="/assets/omni-wave.svg" width="150" height="128" alt="">
        <div class="phone" aria-label="Example chat with the OmniFiles bot">
            <div class="phone-bar">
                <img src="/assets/favicon.png" width="36" height="36" alt="">
                <div>
                    <strong>OmniFiles</strong>
                    <span>bot</span>
                </div>
            </div>
            <div class="chat" id="chat">
                <div class="msg msg-out step">
                    <div class="album" aria-label="An album of six photos and videos">
                        <span class="tile t-teal"><svg viewBox="0 0 64 56" aria-hidden="true"><rect x="10" y="12" width="44" height="32" rx="5"/><circle cx="22" cy="23" r="5" class="dot"/><path d="M12 42 L28 30 L38 37 L46 31 L54 40"/></svg></span>
                        <span class="tile t-coral"><svg viewBox="0 0 64 56" aria-hidden="true"><rect x="10" y="12" width="44" height="32" rx="5"/><path d="M27 21 L40 28 L27 35 Z" class="fill"/></svg></span>
                        <span class="tile t-sun"><svg viewBox="0 0 64 56" aria-hidden="true"><rect x="10" y="12" width="44" height="32" rx="5"/><circle cx="22" cy="23" r="5" class="dot"/><path d="M12 42 L28 30 L38 37 L46 31 L54 40"/></svg></span>
                        <span class="tile t-sun"><svg viewBox="0 0 64 56" aria-hidden="true"><rect x="10" y="12" width="44" height="32" rx="5"/><path d="M27 21 L40 28 L27 35 Z" class="fill"/></svg></span>
                        <span class="tile t-teal"><svg viewBox="0 0 64 56" aria-hidden="true"><rect x="10" y="12" width="44" height="32" rx="5"/><circle cx="22" cy="23" r="5" class="dot"/><path d="M12 42 L28 30 L38 37 L46 31 L54 40"/></svg></span>
                        <span class="tile t-coral"><svg viewBox="0 0 64 56" aria-hidden="true"><rect x="10" y="12" width="44" height="32" rx="5"/><circle cx="22" cy="23" r="5" class="dot"/><path d="M12 42 L28 30 L38 37 L46 31 L54 40"/></svg></span>
                    </div>
                    <span class="time">10:24</span>
                </div>
                <div class="msg msg-in typing step" aria-hidden="true"><i></i><i></i><i></i></div>
                <div class="msg msg-in reply step">
                    <p class="reply-title"><?= Site::icon('check', 18) ?> Link ready</p>
                    <p class="reply-quote"><?= Site::icon('books', 18) ?> Trip photos · 6 files</p>
                    <p class="reply-link"><?= Site::icon('link', 18) ?> t.me/<?= $bot ?>?start=k32qxck4oh</p>
                    <p class="reply-hint">Share it with anyone. Whoever taps the link gets the files.</p>
                    <span class="time">10:24</span>
                </div>
                <div class="keys step" aria-hidden="true">
                    <span><?= Site::icon('outbox', 16) ?> Share</span><span><?= Site::icon('clipboard', 16) ?> Copy link</span>
                    <span><?= Site::icon('pencil', 16) ?> Rename</span><span><?= Site::icon('plus', 16) ?> Add files</span>
                    <span class="wide"><?= Site::icon('gear', 16) ?> Options</span>
                </div>
            </div>
        </div>
        <button class="replay" type="button" id="replay">Replay the example</button>
    </div>
</section>

<section class="how" id="how">
    <h2>How it works</h2>
    <ol class="steps">
        <li>
            <h3>Send your files</h3>
            <p>Open the bot and send photos, videos, documents or music. Send several at once and they stay together as an album.</p>
        </li>
        <li>
            <h3>Get your link</h3>
            <p>The bot answers with a link right away. Rename it, add more files later, or set limits before you share.</p>
        </li>
        <li>
            <h3>Share it</h3>
            <p>Anyone who taps the link gets the files in their own Telegram chat. Stats show how many people opened it.</p>
        </li>
    </ol>
</section>

<section class="limits" id="limits">
    <div class="limits-head">
        <img src="/assets/omni-lock.svg" width="120" height="103" alt="">
        <div>
            <h2>Decide what happens after you share</h2>
            <p>Every link has its own limits. These are the same buttons you’ll see in the bot. Tap one to see what it does.</p>
        </div>
    </div>
    <div class="limits-body">
        <div class="limit-keys" role="group" aria-label="Link limits">
            <?php foreach ($limits as $i => $l): ?>
                <button type="button" class="limit-key" data-i="<?= $i ?>" aria-pressed="<?= $i === 0 ? 'true' : 'false' ?>" aria-controls="limit-panel">
                    <?= Site::icon($l['icon'], 22) ?> <?= Site::e($l['label']) ?>: <?= Site::e($l['value']) ?>
                </button>
            <?php endforeach; ?>
        </div>
        <div class="limit-panel" id="limit-panel" aria-live="polite">
            <?php foreach ($limits as $i => $l): ?>
                <div class="limit-info" data-i="<?= $i ?>"<?= $i === 0 ? '' : ' hidden' ?>>
                    <h3><?= Site::e($l['title']) ?></h3>
                    <p><?= Site::e($l['text']) ?></p>
                </div>
            <?php endforeach; ?>
            <p class="limit-default">Set your defaults once in Settings, and every new link starts with them.</p>
        </div>
    </div>
</section>

<section class="clone">
    <img src="/assets/omni-clone.svg" width="220" height="188" alt="">
    <div>
        <h2>Your own file bot, with your name on it</h2>
        <p>Make a bot that works like OmniFiles, under your own name and username. Telegram sets it up in a few taps, with no code and no server.</p>
        <p>Already made a bot with BotFather? Connect it with its token instead.</p>
        <p class="clone-price">Your first bot is free. Each extra bot is <?= (int) $c['slot'] ?> Stars.</p>
    </div>
</section>

<section class="pricing" id="pricing">
    <h2>Free and Pro</h2>
    <p class="pricing-lead">Start free. Pro is a one-time payment in Telegram Stars, and it’s yours for good.</p>
    <div class="plans">
        <article class="plan">
            <h3>Free</h3>
            <p class="price">0 Stars</p>
            <p class="plan-note">With short ads in the bot</p>
            <ul>
                <li>Albums and bulk uploads</li>
                <li>Up to <?= $free ?> files per link. In Many Files, every <?= $free ?> files get their own link.</li>
                <li>Auto-delete after 1 or 5 minutes</li>
                <li>Password, people and time limits</li>
                <li>One free clone bot</li>
            </ul>
            <a class="btn btn-quiet" href="<?= $botUrl ?>">Start free</a>
        </article>
        <article class="plan plan-pro">
            <h3>Pro</h3>
            <p class="price"><?= (int) $c['pro'] ?> Stars</p>
            <p class="plan-note">Paid once, yours for good</p>
            <ul>
                <li>Everything in Free</li>
                <li>Viewers join your channel before they get the files</li>
                <li>Unlimited files in one link</li>
                <li>Auto-delete after 30 or 60 minutes too</li>
                <li>No ads, on OmniFiles and your clone bots</li>
            </ul>
            <a class="btn" href="<?= $proUrl ?>">Get Pro in Telegram</a>
        </article>
    </div>
</section>

<section class="faq" id="faq">
    <h2>Questions</h2>
    <details>
        <summary>Is OmniFiles free?</summary>
        <p>Yes. Uploading, sharing and limits are free. Pro removes ads and adds Must join for your channel, unlimited files per link and longer auto-delete. It costs <?= (int) $c['pro'] ?> Stars once.</p>
    </details>
    <details>
        <summary>Where are my files kept?</summary>
        <p>On Telegram. OmniFiles keeps a reference to each file and the settings of your links, so it can send the files when someone opens a link.</p>
    </details>
    <details>
        <summary>What can’t I share?</summary>
        <p>Only share files you have the right to share. Pirated movies and music, adult content, and anything illegal or harmful are not allowed. Links that break these rules are removed, and the person who uploaded them can be banned. <a href="/terms.php#rules">Read the full rules</a>.</p>
    </details>
    <details>
        <summary>How do I report a link?</summary>
        <p>Open the link in Telegram, tap Report under the files, and choose a reason. Reports go straight to the OmniFiles team.</p>
    </details>
    <details>
        <summary>What are Telegram Stars?</summary>
        <p>Stars are Telegram’s own currency for paying bots. You buy them inside Telegram and pay without leaving the app.</p>
    </details>
    <details>
        <summary>Which languages does the bot speak?</summary>
        <p>English, Filipino, Spanish, Portuguese, Russian, Arabic, Hindi, Indonesian, French, German, Turkish, Chinese, Japanese and Korean. Change it any time in Settings.</p>
    </details>
</section>

<section class="closing">
    <img src="/assets/omni-link.svg" width="150" height="128" alt="">
    <h2>Your next link is one message away</h2>
    <a class="btn" href="<?= $botUrl ?>">Open @<?= $bot ?> in Telegram</a>
</section>

</main>

<script>
(function () {
    // Hero example: plays once on load; "Replay" plays it again
    var chat = document.getElementById('chat');
    var steps = chat.querySelectorAll('.step');
    var timers = [];
    var still = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var plan = [[0, 300], [1, 1100], [1, -2300], [2, 2300], [3, 2700]];

    function play() {
        timers.forEach(clearTimeout);
        timers = [];
        steps.forEach(function (s) { s.classList.remove('shown'); });
        if (still) {
            [0, 2, 3].forEach(function (i) { steps[i].classList.add('shown'); });
            return;
        }
        plan.forEach(function (p) {
            timers.push(setTimeout(function () {
                if (p[1] < 0) {
                    steps[p[0]].classList.remove('shown');
                } else {
                    steps[p[0]].classList.add('shown');
                }
            }, Math.abs(p[1])));
        });
    }
    chat.classList.add('ready');
    play();
    document.getElementById('replay').addEventListener('click', play);

    // Limits: one button at a time shows its explanation
    var keys = document.querySelectorAll('.limit-key');
    var infos = document.querySelectorAll('.limit-info');
    var panel = document.getElementById('limit-panel');
    var body = panel.parentNode;
    var narrow = window.matchMedia('(max-width: 900px)');

    function place() {
        var pressed = document.querySelector('.limit-key[aria-pressed="true"]');
        if (narrow.matches) {
            pressed.after(panel);
        } else if (panel.parentNode !== body) {
            body.appendChild(panel);
        }
    }

    keys.forEach(function (key) {
        key.addEventListener('click', function () {
            keys.forEach(function (k) { k.setAttribute('aria-pressed', k === key ? 'true' : 'false'); });
            infos.forEach(function (info) { info.hidden = info.dataset.i !== key.dataset.i; });
            place();
        });
    });
    narrow.addEventListener('change', place);
    place();
})();
</script>
<?php
Site::footer($c);
