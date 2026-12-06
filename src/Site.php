<?php
/**
 * The public website at files.omnigate.info: shared settings, page head and footer.
 * Prices and limits come from the same settings the bot uses, so the site never goes out of date.
 */
final class Site
{
    /** Everything the pages show that can change. */
    public static function config(): array
    {
        $config = [
            'bot' => 'OmniFilesApp',
            'channel' => ltrim(App::newsChannel(), '@'),
            'pay_bot' => App::payBot(),
            'pro' => App::proPrice(),
            'slot' => App::slotPrice(),
            'free_files' => App::freeFileLimit(),
            'contact' => App::contactUrl(),
            'languages' => count(Lang::LANGS),
        ];
        try {
            $username = Db::val('SELECT username FROM bots WHERE is_main AND username IS NOT NULL LIMIT 1');
            if ($username) {
                $config['bot'] = (string) $username;
            }
        } catch (Throwable $e) {
            // The page still works without the database; it falls back to @OmniFilesApp
        }
        return $config;
    }

    /** One of the Omni icons (same set as the bot's emoji). */
    public static function icon(string $name, int $size = 20): string
    {
        return '<img class="ico" src="/assets/icons/' . self::e($name) . '.svg" width="' . $size . '" height="' . $size . '" alt="">';
    }

    public static function e(string|int $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }

    public static function head(string $title, string $description, string $path = '/'): void
    {
        $url = 'https://files.omnigate.info' . $path;
        $css = '/assets/site.css?v=' . @filemtime(__DIR__ . '/../public/assets/site.css');
        ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= self::e($title) ?></title>
    <meta name="description" content="<?= self::e($description) ?>">
    <link rel="canonical" href="<?= self::e($url) ?>">
    <meta name="theme-color" content="#2BB3A3">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="OmniFiles">
    <meta property="og:title" content="<?= self::e($title) ?>">
    <meta property="og:description" content="<?= self::e($description) ?>">
    <meta property="og:url" content="<?= self::e($url) ?>">
    <meta property="og:image" content="https://files.omnigate.info/assets/og.png">
    <meta name="twitter:card" content="summary_large_image">
    <link rel="icon" type="image/png" href="/assets/favicon.png">
    <link rel="apple-touch-icon" href="/assets/apple-touch-icon.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Figtree:wght@400;500;600&family=Fredoka:wght@500;600;700&display=swap">
    <link rel="stylesheet" href="<?= self::e($css) ?>">
</head>
<body>
<a class="skip" href="#main">Skip to content</a>
        <?php
    }

    public static function header(array $config): void
    {
        ?>
<header class="top">
    <a class="brand" href="/" aria-label="OmniFiles home">
        <img src="/assets/favicon.png" width="36" height="36" alt="">
        <span>OmniFiles</span>
    </a>
    <nav class="top-nav" aria-label="Main">
        <a href="/#how">How it works</a>
        <a href="/#limits">Limits</a>
        <a href="/#pricing">Free and Pro</a>
        <a href="/#faq">FAQ</a>
    </nav>
    <a class="btn btn-small" href="https://t.me/<?= self::e($config['bot']) ?>">Open the bot</a>
</header>
        <?php
    }

    public static function footer(array $config): void
    {
        ?>
<footer class="foot">
    <div class="foot-inner">
        <div class="foot-brand">
            <img src="/assets/favicon.png" width="44" height="44" alt="">
            <p>OmniFiles is part of <strong>OMNIGATE NETWORK</strong>.<br>Share files on Telegram with one link.</p>
        </div>
        <nav class="foot-links" aria-label="Footer">
            <a href="https://t.me/<?= self::e($config['bot']) ?>">@<?= self::e($config['bot']) ?></a>
            <a href="https://t.me/<?= self::e($config['channel']) ?>">Updates channel</a>
            <a href="/terms.php">Terms and privacy</a>
            <?php if ($config['contact']): ?>
                <a href="<?= self::e($config['contact']) ?>">Contact</a>
            <?php endif; ?>
        </nav>
    </div>
    <p class="foot-note">© <?= date('Y') ?> OmniGate. Telegram is a trademark of Telegram FZ-LLC. OmniFiles is an independent service.</p>
</footer>
</body>
</html>
        <?php
    }
}
