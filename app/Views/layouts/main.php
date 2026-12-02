<?php
$hasWizard = in_array($contentView, ['pages/home', 'pages/events', 'pages/calendar'], true);
$isWorkspace = $contentView === 'pages/event';
$isAdminPanel = isset($adminSection);
$hasAssistant = $contentView !== 'pages/account';
$urls = [];
foreach (['home', 'events', 'calendar', 'about-us', 'account'] as $route) {
    $urls[$route] = parse_url(site_url($route), PHP_URL_PATH);
}
?>
<!doctype html>
<html lang="en" data-theme="light" data-surface="hybrid" data-glass="strong">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="EventsHub — a workspace for planning school events, delegating tasks and organizing schedules.">
    <title><?= esc($title ?? 'EventsHub — Event planning workspace') ?></title>
    <link rel="icon" type="image/svg+xml" href="<?= esc(base_url('images/eventshub-mark.svg'), 'attr') ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script>
      (function () {
        try {
          var p = JSON.parse(localStorage.getItem('ep.appearance.v1') || '{}');
          if (p && p.theme === 'dark') document.documentElement.setAttribute('data-theme', 'dark');
        } catch (e) { /* defaults stay in the markup */ }
        window.EP = window.EP || {};
        window.EP.campusClock = {
          timeZone: <?= json_encode(config('App')->appTimezone, JSON_HEX_TAG) ?>,
          now: <?= (int) floor(microtime(true) * 1000) ?>,
          loadedAt: performance.now()
        };
        window.EP.urls = <?= json_encode($urls, JSON_HEX_TAG) ?>;
        <?php if ($workspace !== null): ?>
        window.EP.workspaceUrl = <?= json_encode(parse_url(site_url('workspace'), PHP_URL_PATH)) ?>;
        window.EP.workspace = <?= json_encode($workspace, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        <?php endif; ?>
        <?php if ($hasAssistant): ?>
        window.EP.assistantConfig = <?= json_encode([
            'enabled' => $currentUser !== null && \App\Libraries\EventPlanningAssistant::isConfigured(),
            'maxQuestionLength' => \App\Libraries\EventPlanningAssistant::MAX_QUESTION_LENGTH,
            'historyTurns' => \App\Libraries\EventPlanningAssistant::HISTORY_TURNS,
            'historyReplyLength' => \App\Libraries\EventPlanningAssistant::HISTORY_REPLY_LENGTH,
            'url' => parse_url(site_url(isset($adminSection) ? 'admin/assistant' : 'assistant'), PHP_URL_PATH),
            'admin' => $adminSection ?? null,
            'analytics' => ($adminSection ?? null) === 'analytics' && $rangeError === null
                ? ['from' => $from, 'through' => $through] : null,
            'tokenUrl' => parse_url(site_url('workspace/token'), PHP_URL_PATH),
            'siteTopics' => \App\Libraries\EventPlanningAssistant::SITE_TOPICS,
        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        <?php endif; ?>
        window.EP.accountConfig = <?= json_encode([
            'base' => rtrim(parse_url(site_url('account'), PHP_URL_PATH), '/') . '/',
            'user' => $currentUser,
            'verification' => $verification ?? null,
            'passwordReset' => $passwordReset ?? null,
            'csrfName' => csrf_token(),
            'csrf' => csrf_hash(),
        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
      })();
    </script>
    <link rel="stylesheet" href="<?= base_url('css/themes.css') ?>">
    <link rel="stylesheet" href="<?= base_url('css/style.css') ?>">
    <link rel="stylesheet" href="<?= base_url('css/glass.css') ?>">
    <link rel="stylesheet" href="<?= base_url('css/components.css') ?>">
    <link rel="stylesheet" href="<?= base_url('css/animations.css') ?>">
    <?php if ($hasWizard): ?>
    <link rel="stylesheet" href="<?= base_url('css/event-wizard.css') ?>">
    <?php endif; ?>
    <link rel="stylesheet" href="<?= base_url('css/responsive.css') ?>">
    <?php if ($isAdminPanel): ?>
    <link rel="stylesheet" href="<?= base_url('css/admin.css') ?>">
    <?php endif; ?>
</head>
<body>
    <a class="skip-link" href="#mainContent">Skip to content</a>

    <?= view('components/navbar', ['urls' => $urls, 'isAdminPanel' => $isAdminPanel, 'currentUser' => $currentUser]) ?>

    <main id="mainContent" class="main-content<?= $isAdminPanel ? ' admin-shell' : '' ?>" tabindex="-1">
        <?php if ($isAdminPanel): ?><?= view('components/admin_nav', ['adminSection' => $adminSection]) ?><?php endif; ?>
        <div id="pageContainer" class="page-view"
             data-view="<?= esc($contentView, 'attr') ?>"
             data-event-id="<?= esc($eventId ?? '', 'attr') ?>"
             data-tab="<?= esc($tab ?? 'details', 'attr') ?>">
             <?= view($contentView, ['urls' => $urls]) ?>
        </div>
    </main>

    <?= view('components/footer') ?>
    <?php if ($hasAssistant): ?><div id="aiMount"></div><?php endif; ?>
    <?php if ($hasWizard): ?><?= view('components/event_wizard') ?><?php endif; ?>

    <div class="toast-region" id="toastRegion" role="status" aria-live="polite" aria-atomic="true"></div>

    <script defer src="https://cdn.jsdelivr.net/npm/gsap@3.12.5/dist/gsap.min.js"></script>
    <script defer src="https://cdn.jsdelivr.net/npm/gsap@3.12.5/dist/Flip.min.js"></script>
    <script defer src="https://unpkg.com/lucide@latest/dist/umd/lucide.min.js"></script>
    <?php if ($isWorkspace && $tab === 'planner'): ?>
    <script defer src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
    <script defer src="https://unpkg.com/@zxing/browser@latest"></script>
    <?php endif; ?>

    <script defer src="<?= base_url('js/account-store.js') ?>"></script>
    <?php if ($workspace !== null): ?>
    <script defer src="<?= base_url('js/workspace-options.js') ?>"></script>
    <script defer src="<?= base_url('js/event-store.js') ?>"></script>
    <?php endif; ?>
    <script defer src="<?= base_url('js/theme.js') ?>"></script>
    <script defer src="<?= base_url('js/animations.js') ?>"></script>
    <script defer src="<?= base_url('js/ui.js') ?>"></script>
    <?php if ($currentUser): ?>
    <script defer src="<?= base_url('js/notifications.js') ?>"></script>
    <?php endif; ?>
    <?php if ($hasAssistant): ?>
    <script defer src="<?= base_url('js/components/ai-assistant.js') ?>"></script>
    <?php endif; ?>
    <?php if ($hasWizard || ($isWorkspace && $tab === 'tasks')): ?>
    <script defer src="<?= base_url('js/components/assignee-picker.js') ?>"></script>
    <?php endif; ?>
    <?php if ($isWorkspace || $contentView === 'pages/event_info'): ?>
    <script defer src="<?= base_url('js/event-countdown.js') ?>"></script>
    <?php endif; ?>
    <?php if ($isWorkspace): ?>
    <?php if ($tab !== 'details'): ?>
    <script defer src="<?= base_url("js/components/{$tab}.js") ?>"></script>
    <?php endif; ?>
    <?php if ($tab === 'details'): ?>
    <script defer src="<?= base_url('js/components/event-review.js') ?>"></script>
    <?php endif; ?>
    <script defer src="<?= base_url('js/pages/event-workspace.js') ?>"></script>
    <?php elseif ($contentView === 'pages/account'): ?>
    <script defer src="<?= base_url('js/pages/account.js') ?>"></script>
    <?php endif; ?>
    <?php if ($hasWizard): ?>
    <script defer src="<?= base_url('js/event-wizard.js') ?>"></script>
    <script defer src="<?= base_url('js/components/ai-event-plan.js') ?>"></script>
    <?php endif; ?>
    <?php if (($adminSection ?? null) === 'reviews'): ?>
    <script defer src="<?= base_url('js/pages/admin-reviews.js') ?>"></script>
    <?php endif; ?>
    <?php if (($adminSection ?? null) === 'history'): ?>
    <script defer src="<?= base_url('js/pages/admin-history.js') ?>"></script>
    <?php endif; ?>
    <script defer src="<?= base_url('js/app.js') ?>"></script>
</body>
</html>
