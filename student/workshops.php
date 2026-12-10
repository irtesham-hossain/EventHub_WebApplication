<?php
/**
 * My workshops: materials, online rooms and certificate status - features 9, 10, 11
 * assets/js/student-workshops.js draws it from GET api/materials.php?mine=1.
 */
require_once __DIR__ . '/../includes/init.php';
require_role('student');
page_header('My workshops', 'workshops', ['student-workshops.js']);
?>
<main class="eh-main eh-stack">
  <section class="eh-tile eh-tile--dark eh-stack" style="gap:6px">
    <div class="eh-label">Upcoming and the last 6 months</div>
    <h1 class="eh-h1">My workshops</h1>
    <div class="small" style="color:#B8BCC8">Slides, code and links from the events you joined, the online rooms, and where each certificate stands.</div>
  </section>
  <div id="list" class="eh-bento" aria-live="polite"></div>
</main>
<?php page_footer(); ?>
