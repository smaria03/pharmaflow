<?php
/**
 * Page shell: top bar, role navigation, flash messages, main content.
 * @var string      $title
 * @var string      $content  already-escaped HTML from the screen template
 * @var \PharmaFlow\Model\User|null $user signed-in user (null on public pages)
 */
$username = $user?->username;
$area = $user?->area();
$nav = $user?->role->navigation() ?? [];
$flashes = session_status() === PHP_SESSION_ACTIVE ? take_flashes() : [];
$requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$currentNavPath = $user?->role->currentNavigationPath($requestPath);
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title) ?> · PharmaFlow</title>
    <link rel="stylesheet" href="<?= e(url('/assets/css/app.css')) ?>">
</head>
<body>
<a class="skip-link" href="#main" tabindex="0">Skip to main content</a><?php /* tabindex: Safari's default Tab skips links (UX review #32) */ ?>

<header class="topbar">
    <div class="topbar__inner">
        <a class="topbar__brand" href="<?= e(url('/')) ?>">PharmaFlow</a>
        <?php if ($username !== null): ?>
            <div class="topbar__user">
                <?php if ($area !== null): ?>
                    <span class="topbar__area"><?= e($area) ?></span>
                <?php endif; ?>
                <span class="topbar__username"><?= e($username) ?></span>
                <a class="topbar__link link-standalone" href="<?= e(url('/change-password.php')) ?>">Change password</a>
                <form method="post" action="<?= e(url('/logout.php')) ?>" class="topbar__signout">
                    <?= csrf_field() ?>
                    <button type="submit" class="button button--on-dark">Sign out</button>
                </form>
            </div>
        <?php endif; ?>
    </div>
    <?php if ($nav !== []): ?>
        <nav class="nav" aria-label="Main">
            <ul class="nav__list">
                <?php foreach ($nav as $item): ?>
                    <?php $isCurrent = $item['path'] === $currentNavPath; ?>
                    <li>
                        <a class="nav__link" href="<?= e(url($item['path'])) ?>"
                           <?= $isCurrent ? 'aria-current="page"' : '' ?>><?= e($item['label']) ?></a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </nav>
    <?php endif; ?>
</header>

<main id="main" class="container" tabindex="-1">
    <?php foreach ($flashes as $flash): ?>
        <div class="flash flash--<?= e($flash['type']) ?>"
             role="<?= $flash['type'] === 'error' ? 'alert' : 'status' ?>">
            <?= e($flash['message']) ?>
        </div>
    <?php endforeach; ?>

    <?= $content ?>
</main>
</body>
</html>
