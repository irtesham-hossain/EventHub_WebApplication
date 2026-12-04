<?php
/** Public certificate check (owner: Md. Noman Paloan). Calls api/records.php?code= with fetch. */
require_once __DIR__ . '/includes/init.php';
page_header('Verify a certificate', '', ['verify.js'], 'eh-body--auth');
?>
<main class="eh-narrow">
  <form id="verify-form" class="eh-tile eh-stack" novalidate>
    <a class="eh-logo" href="<?= url('login.php') ?>">EVENT<span>HUB</span></a>
    <h1 class="eh-h2">Check a certificate</h1>
    <p class="eh-muted">Type the code printed on an EventHub certificate.</p>
    <div class="eh-field">
      <label for="code">Certificate code</label>
      <input id="code" class="eh-input eh-input--code" placeholder="EVH-2026-4F7A2C91" value="<?= e((string)($_GET['code'] ?? '')) ?>" required>
    </div>
    <button class="eh-btn eh-btn--dark eh-btn--block" type="submit">Check</button>
    <div id="verify-result" aria-live="polite"></div>
  </form>
</main>
<?php page_footer(); ?>
