<?php
/**
 * Login, sessions and role checks.
 * Every protected page calls require_role(); every API calls api_require_role().
 */

function current_user(): ?array
{
    static $user = null;
    if (empty($_SESSION['user_id'])) {
        return null;
    }
    if ($user === null) {
        $stmt = db()->prepare('SELECT * FROM users WHERE user_id = ?');
        $stmt->execute([$_SESSION['user_id']]);
        $user = $stmt->fetch() ?: null;
        if (!$user || $user['status'] !== 'active') {
            $_SESSION = [];
            return $user = null;
        }
    }
    return $user;
}

function user_id(): int
{
    return (int)(current_user()['user_id'] ?? 0);
}

function user_role(): ?string
{
    return current_user()['role'] ?? null;
}

function has_role(string ...$roles): bool
{
    return in_array(user_role(), $roles, true);
}

function home_for_role(?string $role): string
{
    return match ($role) {
        'admin'     => 'admin/setup.php',
        'organizer' => 'organizer/events.php',
        'approver'  => 'approver/queue.php',
        'student'   => 'student/home.php',
        default     => 'login.php',
    };
}

function require_role(string ...$roles): void
{
    if (!current_user()) {
        flash('info', 'Sign in to continue.');
        redirect('login.php');
    }
    if (!has_role(...$roles)) {
        redirect(home_for_role(user_role()));
    }
}

/** Returns an error message, or null when the login worked. */
function attempt_login(string $email, string $password): ?string
{
    $stmt = db()->prepare('SELECT * FROM users WHERE email = ?');
    $stmt->execute([strtolower(trim($email))]);
    $user = $stmt->fetch();

    // Same message for a wrong email and a wrong password.
    if (!$user || !password_verify($password, $user['password'])) {
        return 'Email or password is incorrect.';
    }
    if ($user['status'] !== 'active') {
        return 'This account is suspended. Contact the administrator.';
    }
    session_regenerate_id(true);      // stops session fixation
    $_SESSION['user_id'] = (int)$user['user_id'];
    return null;
}

function logout(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}
