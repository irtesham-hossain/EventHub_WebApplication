<?php
/**
 * My participation record (owner: Md. Noman Paloan) - feature 7
 * assets/js/student-record.js draws it from GET api/records.php.
 */
require_once __DIR__ . '/../includes/init.php';
require_role('student');
page_header('My record', 'record', ['student-record.js']);
?>
<main class="eh-main eh-bento">
  <section class="eh-tile eh-tile--blue eh-stack" style="gap:8px">
    <div class="eh-label">Verified hours · last 6 months</div>
    <div class="eh-display" style="font-size:110px" id="total">–</div>
    <div class="eh-muted" id="total-note">Hours count only when you checked in with the live code.</div>
    <button class="eh-btn eh-btn--sm mt-2 align-self-start" onclick="window.print()">Print or save as PDF</button>
  </section>
  <section class="eh-tile eh-span-2 eh-stack">
    <h2 class="eh-h3">By category</h2>
    <div id="cats" class="eh-stack" style="gap:14px"></div>
    <div class="small eh-muted">Each category counts up to its cap, so one kind of event cannot fill the whole record.</div>
  </section>
  <section class="eh-tile eh-span-2">
    <h2 class="eh-h3 mb-2">Timeline</h2>
    <div id="timeline"></div>
  </section>
  <section class="eh-tile eh-tile--dark eh-stack" style="gap:10px">
    <h2 class="eh-h3">Certificates</h2>
    <div id="certs" class="eh-stack" style="gap:10px"></div>
    <div class="small eh-muted">Anyone can check a code at <span id="verify-url"></span></div>
  </section>
</main>
<?php page_footer(); ?>
