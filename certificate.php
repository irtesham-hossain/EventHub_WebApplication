<?php
/**
 * A printable certificate, issued in the name of the event's club - feature 7.
 *   certificate.php?code=EVH-2026-XXXXXXXX
 * Public like verify.php: the random code is the proof. The QR code points to
 * verify.php?code=..., so anyone can scan it and see the record in EventHub.
 * The QR is drawn in the browser (assets/vendor/qrcode), so no outside service sees the code.
 */
require_once __DIR__ . '/includes/init.php';
$c = certificate_document((string)($_GET['code'] ?? ''));
if (!$c) {
    http_response_code(404);
}
$roleText = ($c['role'] ?? '') === 'volunteer' ? 'for volunteering at' : 'for participating in';
page_header($c ? 'Certificate · ' . $c['name'] : 'Certificate not found', '', ['certificate.js'], 'eh-body--cert');
?>
<main class="eh-cert-wrap">
<?php if (!$c): ?>
  <div class="eh-tile eh-stack eh-narrow" style="margin:60px auto">
    <h1 class="eh-h2">Certificate not found</h1>
    <p class="eh-muted">No valid certificate has this code. It may be mistyped, or it was withdrawn by the club.</p>
    <a class="eh-btn eh-btn--dark" href="<?= url('verify.php') ?>">Check another code</a>
  </div>
<?php else: ?>
  <div class="eh-cert-tools">
    <button class="eh-btn eh-btn--dark" type="button" onclick="window.print()"><i class="bi bi-printer"></i> Print or save as PDF</button>
    <a class="eh-btn" href="<?= e($c['verify_url']) ?>"><i class="bi bi-patch-check"></i> Verify</a>
  </div>

  <article class="eh-cert" aria-label="Certificate">
    <div class="eh-cert__border">
      <header class="eh-cert__top">
        <div>
          <div class="eh-cert__club"><?= e($c['club']) ?></div>
          <div class="eh-cert__uni">Independent University, Bangladesh</div>
        </div>
        <div class="eh-logo">EVENT<span>HUB</span></div>
      </header>

      <div class="eh-cert__body">
        <div class="eh-cert__kicker">Certificate of <?= $c['role'] === 'volunteer' ? 'Volunteering' : 'Participation' ?></div>
        <p class="eh-cert__small">This certifies that</p>
        <h1 class="eh-cert__name"><?= e($c['name']) ?></h1>
        <p class="eh-cert__small"><?= e(trim($c['student_id'] . ($c['department'] ? ' · ' . $c['department'] : ''), ' ·')) ?></p>
        <p class="eh-cert__text"><?= e($roleText) ?></p>
        <h2 class="eh-cert__event"><?= e($c['event']) ?></h2>
        <p class="eh-cert__text">
          a <?= e(strtolower($c['category'])) ?> organised by <b><?= e($c['club']) ?></b>
          on <?= e($c['date']) ?><?= $c['place'] ? ' · ' . e($c['place']) : '' ?>,
          with <b><?= e(rtrim(rtrim(number_format($c['hours'], 1), '0'), '.')) ?> verified hours</b> of attendance.
        </p>
      </div>

      <footer class="eh-cert__foot">
        <div class="eh-cert__sign">
          <div class="eh-cert__line"></div>
          <b><?= e($c['club']) ?></b>
          <span>Organizing club</span>
        </div>
        <?php if ($c['advisor']): ?>
        <div class="eh-cert__sign">
          <div class="eh-cert__line"></div>
          <b><?= e($c['advisor']) ?></b>
          <span>Faculty advisor</span>
        </div>
        <?php endif; ?>
        <div class="eh-cert__qr">
          <div id="qr" data-url="<?= e($c['verify_url']) ?>" role="img" aria-label="QR code to verify this certificate"></div>
          <div>
            <span>Scan or visit to verify</span>
            <b><?= e($c['code']) ?></b>
            <span>Issued <?= e($c['issued']) ?></span>
          </div>
        </div>
      </footer>
    </div>
  </article>
<?php endif; ?>
</main>
<script src="<?= url('assets/vendor/qrcode/qrcode.js') ?>"></script>
<?php page_footer(); ?>
