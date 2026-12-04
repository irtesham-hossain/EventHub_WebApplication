<?php
/** Student sign-up (owner: Md. Noman Paloan). Organizer, approver and admin accounts are made by the admin. */
require_once __DIR__ . '/includes/init.php';

if (current_user()) {
    redirect(home_for_role(user_role()));
}
$errors = [];
$in = ['name' => '', 'email' => '', 'section' => ''];
$sections = db()->query('SELECT section_id, code FROM sections ORDER BY department, semester, code')->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $in = ['name' => trim((string)($_POST['name'] ?? '')), 'email' => strtolower(trim((string)($_POST['email'] ?? ''))),
           'section' => (int)($_POST['section'] ?? 0)];
    $pw = (string)($_POST['password'] ?? '');
    if (mb_strlen($in['name']) < 3) $errors['name'] = 'Enter your full name.';
    if (!preg_match('/^[a-z0-9._-]+@iub\.edu\.bd$/', $in['email'])) $errors['email'] = 'Use your @iub.edu.bd email.';
    if (strlen($pw) < 8) $errors['password'] = 'At least 8 characters.';
    $sec = null;
    foreach ($sections as $s) if ((int)$s['section_id'] === $in['section']) $sec = $s;
    if (!$sec) $errors['section'] = 'Pick your section so we know your class routine.';
    if (!$errors) {
        $s = db()->prepare('SELECT COUNT(*) FROM users WHERE email = ?');
        $s->execute([$in['email']]);
        if ($s->fetchColumn()) $errors['email'] = 'An account with this email already exists.';
    }
    if (!$errors) {
        $info = db()->prepare('SELECT department, semester FROM sections WHERE section_id = ?');
        $info->execute([$in['section']]);
        $d = $info->fetch();
        db()->prepare("INSERT INTO users (name, email, password, role, department, semester) VALUES (?, ?, ?, 'student', ?, ?)")
            ->execute([$in['name'], $in['email'], password_hash($pw, PASSWORD_BCRYPT), $d['department'], $d['semester']]);
        $uid = (int)db()->lastInsertId();
        db()->prepare('INSERT INTO student_sections (user_id, section_id) VALUES (?, ?)')->execute([$uid, $in['section']]);
        attempt_login($in['email'], $pw);
        flash('success', 'Welcome to EventHub!');
        redirect('student/home.php');
    }
}
page_header('Create account', '', [], 'eh-body--auth');
?>
<main class="eh-narrow">
  <form method="post" class="eh-tile eh-stack" novalidate>
    <?= csrf_field() ?>
    <a class="eh-logo" href="<?= url('login.php') ?>">EVENT<span>HUB</span></a>
    <h1 class="eh-h2">Create a student account</h1>
    <?php foreach (['name' => ['Full name', 'text'], 'email' => ['IUB email', 'email']] as $k => [$label, $type]): ?>
      <div class="eh-field">
        <label for="<?= $k ?>"><?= $label ?></label>
        <input id="<?= $k ?>" name="<?= $k ?>" type="<?= $type ?>" class="eh-input" value="<?= e((string)$in[$k]) ?>" required>
        <?php if (isset($errors[$k])): ?><div class="eh-error"><?= e($errors[$k]) ?></div><?php endif; ?>
      </div>
    <?php endforeach; ?>
    <div class="eh-field">
      <label for="section">Your section</label>
      <select id="section" name="section" class="eh-input" required>
        <option value="">Choose</option>
        <?php foreach ($sections as $s): ?>
          <option value="<?= (int)$s['section_id'] ?>" <?= (int)$in['section'] === (int)$s['section_id'] ? 'selected' : '' ?>><?= e($s['code']) ?></option>
        <?php endforeach; ?>
      </select>
      <?php if (isset($errors['section'])): ?><div class="eh-error"><?= e($errors['section']) ?></div><?php endif; ?>
    </div>
    <div class="eh-field">
      <label for="password">Password</label>
      <input id="password" name="password" type="password" class="eh-input" required>
      <?php if (isset($errors['password'])): ?><div class="eh-error"><?= e($errors['password']) ?></div><?php endif; ?>
    </div>
    <button class="eh-btn eh-btn--dark eh-btn--block" type="submit">Create account</button>
    <a class="small fw-semibold" href="<?= url('login.php') ?>">I already have an account</a>
  </form>
</main>
<?php page_footer(); ?>
