<?php
/**
 * Approver: approval queue (owner: Irtesham Hossain) - feature 1
 * assets/js/approvals.js: GET api/approvals.php, POST {action:"decide"}
 */
require_once __DIR__ . '/../includes/init.php';
require_role('approver', 'admin');
page_header('Approvals', 'queue', ['approvals.js']);
?>
<main class="eh-main">
  <div class="d-flex flex-wrap gap-3 align-items-start">
    <section style="flex:1 1 340px;min-width:0" class="eh-stack">
      <h1 class="eh-h2" id="count">Waiting for you</h1>
      <div id="list" class="eh-stack" style="gap:10px"></div>
    </section>
    <section style="flex:2 1 520px;min-width:0" class="eh-tile eh-stack" id="detail" aria-live="polite">
      <p class="eh-empty">Nothing selected.</p>
    </section>
  </div>
</main>
<?php page_footer(); ?>
