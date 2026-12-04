<?php
/** Sign-in page (owner: Md. Noman Paloan). Same login for every role. */
require_once __DIR__ . '/includes/init.php';

if (current_user()) {
    redirect(home_for_role(user_role()));
}
$error = null;
$email = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $email = trim((string)($_POST['email'] ?? ''));
    $error = attempt_login($email, (string)($_POST['password'] ?? ''));
    if (!$error) {
        redirect(home_for_role(user_role()));
    }
}
page_header('Sign in', '', [], 'eh-body--auth');
?>
<main class="eh-auth">
  <section class="eh-auth__art">
    <img src="<?= url('assets/img/iub-campus.jpg') ?>" alt="" aria-hidden="true">
    <div class="eh-auth__fade" aria-hidden="true"></div>
    <div class="eh-logo eh-logo--light">EVENT<span>HUB</span></div>
    <div class="eh-auth__cards" aria-hidden="true">
      <div class="eh-float">Best time found<br><small>86% of students free</small></div>
      <div class="eh-float eh-float--mint">Lab 5024 booked<br><small>Smallest room that fits</small></div>
      <div class="eh-float eh-float--dark">Checked in ✓<br><small>+2 verified hours</small></div>
    </div>
    <div class="eh-auth__copy">
      <h1>Every campus event, without the paperwork.</h1>
      <p>Plan around class routines, book the right room, check in with a live code and keep a verified record.</p>
    </div>
  </section>

  <section class="eh-auth__form">
    <form method="post" class="eh-stack" novalidate>
      <?= csrf_field() ?>
      <div>
        <h2 class="eh-h2">Sign in</h2>
        <p class="eh-muted">Students, club organizers, approvers and admins use the same login.</p>
      </div>
      <?php if ($error): ?><div class="eh-alert eh-alert--danger" role="alert"><?= e($error) ?></div><?php endif; ?>
      <div class="eh-field">
        <label for="email">IUB email</label>
        <input id="email" name="email" type="email" class="eh-input" value="<?= e($email) ?>" placeholder="2420913@iub.edu.bd" required autofocus>
      </div>
      <div class="eh-field">
        <label for="password">Password</label>
        <input id="password" name="password" type="password" class="eh-input" required>
      </div>
      <button class="eh-btn eh-btn--dark eh-btn--block" type="submit">Sign in</button>
      <div class="d-flex justify-content-between flex-wrap gap-2 small fw-semibold">
        <a href="<?= url('register.php') ?>">Create a student account</a>
      </div>
      <a class="eh-verify-link" href="<?= url('verify.php') ?>"><span>Got a certificate code?</span><b>Verify it →</b></a>
      <?php if (DEMO_LOGINS): ?>
      <details class="eh-demo">
        <summary>Demo accounts (password: password123)</summary>
        <ul>
          <li><b>Student</b> 2420913@iub.edu.bd</li>
          <li><b>Organizer</b> cseclub@iub.edu.bd · robotics@iub.edu.bd</li>
          <li><b>Approver</b> advisor@iub.edu.bd · dosa@iub.edu.bd · security@iub.edu.bd</li>
          <li><b>Admin</b> admin@iub.edu.bd</li>
        </ul>
      </details>
      <?php endif; ?>
    </form>
  </section>
</main>
<?php page_footer(); ?>
