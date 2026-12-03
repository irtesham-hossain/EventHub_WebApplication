<?php
/** Small helpers used everywhere. */

/** Escape text for HTML. Every value printed into a page goes through this. */
function e(?string $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function url(string $path = ''): string
{
    return BASE_URL . '/' . ltrim($path, '/');
}

function redirect(string $path): void
{
    header('Location: ' . url($path));
    exit;
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function take_flash(): array
{
    $items = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $items;
}

// ---- CSRF: every form and every API write carries this token ---------
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . csrf_token() . '">';
}

function verify_csrf(): void
{
    if (!hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'] ?? '')) {
        http_response_code(419);
        exit('Session expired. Go back, reload the page and try again.');
    }
}

// ---- Time helpers ------------------------------------------------------
function fmt_time(?string $t): string
{
    return $t ? date('g:i A', strtotime($t)) : '';
}

function fmt_date(string $d): string
{
    return date('D j M', strtotime($d));
}

/** '14:40' or '14:40:00' -> minutes after midnight. */
function to_minutes(string $t): int
{
    [$h, $m] = array_map('intval', explode(':', $t));
    return $h * 60 + $m;
}

/** minutes after midnight -> 'HH:MM:SS'. Clamped to the same day. */
function from_minutes(int $m): string
{
    $m = max(0, min(23 * 60 + 59, $m));
    return sprintf('%02d:%02d:00', intdiv($m, 60), $m % 60);
}

function hours_between(string $start, string $end): float
{
    return round((to_minutes($end) - to_minutes($start)) / 60, 1);
}

/** Normalise '9:5', '09:05' or '09:05:00' to '09:05:00'. Null if not a time. */
function clean_time(?string $value): ?string
{
    if (!preg_match('/^(\d{1,2}):(\d{2})(?::\d{2})?$/', trim((string)$value), $m)) {
        return null;
    }
    if ((int)$m[1] > 23 || (int)$m[2] > 59) {
        return null;
    }
    return sprintf('%02d:%02d:00', $m[1], $m[2]);
}

function clean_date(?string $value): ?string
{
    $d = DateTime::createFromFormat('Y-m-d', (string)$value);
    return ($d && $d->format('Y-m-d') === $value) ? $value : null;
}

function now(): string
{
    return date('Y-m-d H:i:s');
}

/** One event with its room name and club name. Used by every feature. */
function event_row(int $eventId): ?array
{
    $s = db()->prepare('SELECT e.*, v.name AS venue_name, v.capacity AS venue_capacity, u.club_name
                        FROM events e LEFT JOIN venues v ON v.venue_id = e.venue_id
                        JOIN users u ON u.user_id = e.organizer_id WHERE e.event_id = ?');
    $s->execute([$eventId]);
    return $s->fetch() ?: null;
}

function notify(int $userId, string $message): void
{
    db()->prepare('INSERT INTO notifications (user_id, message) VALUES (?, ?)')->execute([$userId, $message]);
}
