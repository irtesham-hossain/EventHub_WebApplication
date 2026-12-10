<?php
/**
 * Page shell shared by every screen: <head>, the top bar with the menu for
 * the signed-in role, flash messages, and the closing tags.
 *
 *   page_header('Plan an event', 'plan', ['plan.js']);
 *   ... page content ...
 *   page_footer();
 */

function nav_for_role(?string $role): array
{
    return match ($role) {
        'student'   => ['home' => ['Home', 'student/home.php'], 'events' => ['Events', 'student/events.php'],
                        'workshops' => ['My workshops', 'student/workshops.php'], 'record' => ['My record', 'student/record.php']],
        'organizer' => ['events' => ['My events', 'organizer/events.php'], 'plan' => ['Plan event', 'organizer/plan.php'],
                        'roster' => ['Volunteers', 'organizer/roster.php'], 'screen' => ['Check-in screen', 'organizer/screen.php'],
                        'materials' => ['Materials', 'organizer/materials.php'], 'certificates' => ['Certificates', 'organizer/certificates.php']],
        'approver'  => ['queue' => ['Waiting for me', 'approver/queue.php']],
        'admin'     => ['setup' => ['Setup', 'admin/setup.php'], 'queue' => ['Approvals', 'approver/queue.php']],
        default     => [],
    };
}

function page_header(string $title, string $active = '', array $scripts = [], string $bodyClass = ''): void
{
    $user = current_user();
    $GLOBALS['__page_scripts'] = $scripts;
    $initials = $user ? strtoupper(implode('', array_map(fn($w) => $w[0] ?? '', array_slice(explode(' ', $user['name']), 0, 2)))) : '';
    ?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> · EventHub</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Unbounded:wght@500;700;900&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= url('assets/vendor/bootstrap/bootstrap.min.css') ?>">
<link rel="stylesheet" href="<?= url('assets/vendor/bootstrap-icons/bootstrap-icons.min.css') ?>">
<link rel="stylesheet" href="<?= url('assets/css/app.css') ?>">
</head>
<!-- assets/js/api.js reads the base URL and CSRF token from these attributes -->
<body class="eh-body <?= e($bodyClass) ?>" data-base-url="<?= e(BASE_URL) ?>" data-csrf="<?= e(csrf_token()) ?>">
<?php if ($user && $user['role'] === 'student'): ?>
<?= ticker_html() ?>
<?php endif; ?>
<?php if ($user): ?>
<header class="eh-header">
  <a class="eh-logo" href="<?= url(home_for_role($user['role'])) ?>">EVENT<span>HUB</span></a>
  <nav class="eh-nav" aria-label="Main">
    <?php foreach (nav_for_role($user['role']) as $key => [$label, $href]): ?>
      <a href="<?= url($href) ?>" class="<?= $key === $active ? 'is-active' : '' ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
  </nav>
  <div class="eh-user">
    <span class="d-none d-md-inline"><?= e($user['club_name'] ?: $user['name']) ?></span>
    <span class="eh-avatar eh-avatar--<?= e($user['role']) ?>" aria-hidden="true"><?= e($initials) ?></span>
    <a class="eh-logout" href="<?= url('logout.php') ?>" aria-label="Sign out"><i class="bi bi-box-arrow-right"></i></a>
  </div>
</header>
<?php endif; ?>
<div class="eh-flash" id="flash" aria-live="polite">
  <?php foreach (take_flash() as $f): ?>
    <div class="eh-alert eh-alert--<?= e($f['type']) ?>"><?= e($f['message']) ?></div>
  <?php endforeach; ?>
</div>
<?php
}

function page_footer(): void
{
    ?>
<script src="<?= url('assets/js/api.js') ?>"></script>
<script src="<?= url('assets/js/ui.js') ?>"></script>
<?php foreach ($GLOBALS['__page_scripts'] ?? [] as $s): ?>
<script src="<?= url('assets/js/' . $s) ?>"></script>
<?php endforeach; ?>
</body>
</html>
<?php
}

/** Scrolling line of what is happening on campus (student pages). */
function ticker_html(): string
{
    $rows = db()->prepare("SELECT title, event_date, start_time FROM events
                           WHERE status = 'approved' AND event_date >= ? ORDER BY event_date, start_time LIMIT 5");
    $rows->execute([date('Y-m-d')]);
    $items = [];
    foreach ($rows->fetchAll() as $r) {
        $live = $r['event_date'] === date('Y-m-d');
        $items[] = ($live ? '<span class="eh-live">●</span> TODAY · ' : fmt_date($r['event_date']) . ' · ')
                 . e($r['title']) . ' · ' . fmt_time($r['start_time']);
    }
    if (!$items) {
        return '';
    }
    $line = '<span>' . implode('</span><span>', $items) . '</span>';
    return '<div class="eh-ticker" aria-label="Upcoming on campus"><div class="eh-ticker__track">'
         . $line . $line . '</div></div>';
}
