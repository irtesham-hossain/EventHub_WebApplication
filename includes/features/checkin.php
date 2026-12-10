<?php
/**
 * FEATURE 6 · Verified check-in with a rotating code  (owner: Md. Noman Paloan)
 *
 * Input      organizer opens check-in; a student types the 6-character
 *            code shown on the screen in the room
 * Processing 1. Time is cut into windows of CODE_WINDOW_SECONDS (30 s).
 *            2. Code = HMAC-SHA256(event secret, window number), turned into
 *               6 characters from an alphabet without look-alikes (no 0/O, 1/I).
 *               Nobody can guess the next code without the secret, and a code
 *               forwarded by a friend stops working within 30 seconds.
 *            3. The server accepts the current or the previous window (a short
 *               grace period), only for students registered for the event or
 *               given a volunteer shift, once per person.
 *            4. More than 5 wrong codes in a minute are refused (429).
 * Storage    events.checkin_secret / checkin_state, checkins
 * Output     the live code and countdown for the screen, live counts,
 *            "checked in" for the student. Closing issues certificates (feature 7).
 */

const CODE_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';   // 32 characters

function code_window(?int $time = null): int
{
    return intdiv($time ?? time(), CODE_WINDOW_SECONDS);
}

function checkin_code(string $secret, int $window): string
{
    $hash = hash_hmac('sha256', (string)$window, $secret, true);
    $code = '';
    for ($i = 0; $i < 6; $i++) {
        $code .= CODE_ALPHABET[ord($hash[$i]) % 32];
    }
    return $code;
}

/** What the projector screen shows. Only the event's own organizer may see it. */
function screen_state(int $eventId, int $organizerId): ?array
{
    $e = event_row($eventId);
    if (!$e || (int)$e['organizer_id'] !== $organizerId) {
        return null;
    }
    $counts = event_counts($eventId);
    $recent = db()->prepare('SELECT u.name, c.checked_at, c.role FROM checkins c JOIN users u ON u.user_id = c.user_id
                             WHERE c.event_id = ? ORDER BY c.checked_at DESC, c.checkin_id DESC LIMIT 5');
    $recent->execute([$eventId]);
    $vol = db()->prepare('SELECT COUNT(*) FROM shift_assignments a JOIN shifts s ON s.shift_id = a.shift_id WHERE s.event_id = ?');
    $vol->execute([$eventId]);
    $open = $e['checkin_state'] === 'open';
    return [
        'event_id' => $eventId, 'title' => $e['title'], 'venue' => $e['venue_name'], 'state' => $e['checkin_state'],
        'code' => $open ? checkin_code($e['checkin_secret'], code_window()) : null,
        'seconds_left' => CODE_WINDOW_SECONDS - (time() % CODE_WINDOW_SECONDS),
        'window_seconds' => CODE_WINDOW_SECONDS,
        'checked_in' => $counts['checked_in'], 'registered' => $counts['registered'],
        'volunteers' => (int)$vol->fetchColumn(), 'seats' => (int)$e['seats'],
        'expected' => (int)round($counts['registered'] * (float)$e['forecast_rate']),
        'recent' => array_map(fn($r) => ['name' => $r['name'], 'role' => $r['role'],
                                         'ago' => max(0, time() - strtotime($r['checked_at']))], $recent->fetchAll()),
    ];
}

function set_checkin_state(int $eventId, int $organizerId, string $state): array
{
    $e = event_row($eventId);
    if (!$e || (int)$e['organizer_id'] !== $organizerId) {
        return ['ok' => false, 'status' => 404, 'message' => 'Event not found.'];
    }
    if (!in_array($e['status'], ['approved', 'completed'], true)) {
        return ['ok' => false, 'status' => 409, 'message' => 'Only approved events can run check-in.'];
    }
    $issued = 0;
    if ($state === 'open') {
        db()->prepare("UPDATE events SET checkin_state = 'open' WHERE event_id = ?")->execute([$eventId]);
    } else {
        $status = $e['event_date'] <= date('Y-m-d') ? 'completed' : $e['status'];
        db()->prepare("UPDATE events SET checkin_state = 'closed', status = ? WHERE event_id = ?")->execute([$status, $eventId]);
        $issued = issue_certificates($eventId);     // feature 7
    }
    return ['ok' => true, 'state' => $state, 'certificates' => $issued,
            'review' => ($e['cert_rule'] ?? 'checkin') === 'evaluated'];          // feature 10: organizer reviews first
}

/** Student types a code. Finds which open event it belongs to. */
function check_in_with_code(int $userId, string $code): array
{
    $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code));

    // Rate limit: at most 5 wrong codes per minute for this session.
    $_SESSION['bad_codes'] = array_filter($_SESSION['bad_codes'] ?? [], fn($t) => $t > time() - 60);
    if (count($_SESSION['bad_codes']) >= 5) {
        return ['ok' => false, 'status' => 429, 'message' => 'Too many wrong codes. Wait a minute and try again.'];
    }

    $s = db()->prepare("SELECT e.event_id, e.title, e.checkin_secret, e.start_time, e.end_time,
                               (SELECT status FROM registrations r WHERE r.event_id = e.event_id AND r.user_id = ?) AS reg,
                               (SELECT COUNT(*) FROM shift_assignments a JOIN shifts sh ON sh.shift_id = a.shift_id
                                 WHERE sh.event_id = e.event_id AND a.user_id = ?) AS shifts
                        FROM events e WHERE e.checkin_state = 'open'");
    $s->execute([$userId, $userId]);
    $w = code_window();
    foreach ($s->fetchAll() as $e) {
        $valid = hash_equals(checkin_code($e['checkin_secret'], $w), $code)
              || hash_equals(checkin_code($e['checkin_secret'], $w - 1), $code);   // grace window
        if (!$valid) {
            continue;
        }
        if ($e['reg'] !== 'registered' && !(int)$e['shifts']) {
            return ['ok' => false, 'status' => 403, 'message' => 'You are not registered for "' . $e['title'] . '".'];
        }
        $dupe = db()->prepare('SELECT COUNT(*) FROM checkins WHERE event_id = ? AND user_id = ?');
        $dupe->execute([$e['event_id'], $userId]);
        if ($dupe->fetchColumn()) {
            return ['ok' => false, 'status' => 409, 'message' => 'You are already checked in to "' . $e['title'] . '".'];
        }
        $role = $e['reg'] === 'registered' ? 'participant' : 'volunteer';
        db()->prepare('INSERT INTO checkins (event_id, user_id, role, checked_at) VALUES (?, ?, ?, ?)')
            ->execute([$e['event_id'], $userId, $role, now()]);
        return ['ok' => true, 'event_id' => (int)$e['event_id'], 'title' => $e['title'], 'role' => $role,
                'hours' => hours_between($e['start_time'], $e['end_time'])];
    }
    $_SESSION['bad_codes'][] = time();
    return ['ok' => false, 'status' => 422, 'message' => 'That code is not valid. Codes change every '
            . CODE_WINDOW_SECONDS . ' seconds, so type the one on the screen now.'];
}
