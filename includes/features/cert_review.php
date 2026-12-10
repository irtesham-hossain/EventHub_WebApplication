<?php
/**
 * FEATURE 10 · Certificate evaluation: decide who gets a certificate
 *
 * Input      the organizer chooses a rule per event:
 *              checkin   = everyone who checked in (the original feature 7 rule)
 *              evaluated = the organizer reviews before anything is issued, with
 *                          a minimum attendance % and, optionally, a minimum score
 *            scores (0-100) typed in or pasted as "student id or email, score" lines,
 *            and per-person decisions: Auto, Approve (override) or Hold back
 * Processing 1. Candidates = everyone with a place, a check-in, time in the
 *               online room, a review row or a certificate.
 *            2. Attendance % = minutes in the online room / event length for an
 *               embedded online stream (feature 11); otherwise 100% with a
 *               check-in and 0% without.
 *            3. Verdict, first rule that applies wins:
 *                 organizer Approve / Hold back          -> as decided
 *                 rule "checkin"                         -> checked in?
 *                 volunteer who checked in               -> yes
 *                 never attended                         -> no
 *                 attendance below the minimum           -> no, with both numbers
 *                 score needed but missing or too low    -> no, with both numbers
 *                 otherwise                              -> yes
 *               Every verdict carries a plain reason, so the organizer and the
 *               student can see why.
 *            4. "Issue" creates certificates (feature 7) for every eligible
 *               person who has none; a certificate can be revoked later.
 * Storage    events.cert_rule / cert_min_attendance / cert_min_score, cert_reviews, certificates
 * Output     candidate table with attendance, score, verdict and reason; counts
 */

/** True when attendance is measured by the live room rather than by a check-in. */
function attendance_is_measured(array $e): bool
{
    return ($e['mode'] ?? '') === 'online' && in_array($e['online_provider'], ['youtube', 'jitsi'], true);
}

function event_length_seconds(array $e): int
{
    return max(60, (to_minutes($e['end_time']) - to_minutes($e['start_time'])) * 60);
}

function cert_candidates(array $e): array
{
    $id = (int)$e['event_id'];
    $s = db()->prepare("SELECT u.user_id, u.name, u.email, u.department,
            (SELECT status FROM registrations r WHERE r.event_id = ? AND r.user_id = u.user_id) AS reg,
            (SELECT role FROM checkins c WHERE c.event_id = ? AND c.user_id = u.user_id) AS checkin_role,
            (SELECT COUNT(*) FROM shift_assignments a JOIN shifts sh ON sh.shift_id = a.shift_id
              WHERE sh.event_id = ? AND a.user_id = u.user_id) AS shifts,
            (SELECT seconds FROM online_attendance o WHERE o.event_id = ? AND o.user_id = u.user_id) AS seconds,
            cr.score, cr.decision, cr.note,
            (SELECT code FROM certificates ce WHERE ce.event_id = ? AND ce.user_id = u.user_id) AS code
        FROM users u LEFT JOIN cert_reviews cr ON cr.event_id = ? AND cr.user_id = u.user_id
        WHERE u.user_id IN (
            SELECT user_id FROM registrations WHERE event_id = ? AND status = 'registered'
            UNION SELECT user_id FROM checkins WHERE event_id = ?
            UNION SELECT user_id FROM online_attendance WHERE event_id = ?
            UNION SELECT user_id FROM cert_reviews WHERE event_id = ?
            UNION SELECT user_id FROM certificates WHERE event_id = ?
            UNION SELECT a.user_id FROM shift_assignments a JOIN shifts sh ON sh.shift_id = a.shift_id WHERE sh.event_id = ?)
        ORDER BY u.name");
    $s->execute(array_fill(0, 12, $id));
    $length = event_length_seconds($e);
    $measured = attendance_is_measured($e);
    $out = [];
    foreach ($s->fetchAll() as $r) {
        $checkedIn = $r['checkin_role'] !== null;
        $seconds = (int)$r['seconds'];
        $c = [
            'user_id' => (int)$r['user_id'], 'name' => $r['name'], 'department' => $r['department'],
            'student_id' => strstr($r['email'], '@', true) ?: $r['email'],
            'role' => $r['checkin_role'] ?? ((int)$r['shifts'] > 0 && $r['reg'] !== 'registered' ? 'volunteer' : 'participant'),
            'checked_in' => $checkedIn, 'minutes' => (int)round($seconds / 60),
            'percent' => $measured ? min(100, (int)round($seconds / $length * 100)) : ($checkedIn ? 100 : 0),
            'score' => $r['score'] !== null ? (int)$r['score'] : null,
            'decision' => $r['decision'] ?? 'auto', 'note' => $r['note'],
            'code' => $r['code'], 'seconds' => $seconds,
        ];
        [$c['eligible'], $c['reason']] = cert_verdict($e, $c);
        $out[] = $c;
    }
    return $out;
}

/** [eligible, reason] for one candidate. */
function cert_verdict(array $e, array $c): array
{
    if ($c['decision'] === 'approve') {
        return [true, 'Approved by the organizer' . ($c['note'] ? ': ' . $c['note'] : '')];
    }
    if ($c['decision'] === 'deny') {
        return [false, 'Held back by the organizer' . ($c['note'] ? ': ' . $c['note'] : '')];
    }
    if ($e['cert_rule'] !== 'evaluated') {
        return $c['checked_in'] ? [true, 'Checked in'] : [false, 'Did not check in'];
    }
    if ($c['role'] === 'volunteer') {
        return $c['checked_in'] ? [true, 'Volunteer, checked in'] : [false, 'Volunteer, did not check in'];
    }
    if (!$c['checked_in'] && $c['seconds'] <= 0) {
        return [false, 'Did not attend'];
    }
    $min = (int)$e['cert_min_attendance'];
    if ($c['percent'] < $min) {
        return [false, 'Attended ' . $c['percent'] . '% (needs ' . $min . '%)'];
    }
    if ($e['cert_min_score'] !== null) {
        $need = (int)$e['cert_min_score'];
        if ($c['score'] === null) {
            return [false, 'No score yet (needs ' . $need . ')'];
        }
        if ($c['score'] < $need) {
            return [false, 'Scored ' . $c['score'] . ' (needs ' . $need . ')'];
        }
        return [true, 'Attended ' . $c['percent'] . '%, scored ' . $c['score']];
    }
    return [true, 'Attended ' . $c['percent'] . '%'];
}

function cert_review_state(array $e): array
{
    $people = cert_candidates($e);
    $eligible = array_filter($people, fn($c) => $c['eligible']);
    return [
        'event_id' => (int)$e['event_id'], 'title' => $e['title'], 'status' => $e['status'],
        'date_label' => fmt_date($e['event_date']), 'mode' => $e['mode'], 'measured' => attendance_is_measured($e),
        'rule' => $e['cert_rule'], 'min_attendance' => (int)$e['cert_min_attendance'],
        'min_score' => $e['cert_min_score'] !== null ? (int)$e['cert_min_score'] : null,
        'can_issue' => in_array($e['status'], ['approved', 'completed'], true) && $e['event_date'] <= date('Y-m-d'),
        'counts' => [
            'people' => count($people), 'eligible' => count($eligible),
            'issued' => count(array_filter($people, fn($c) => $c['code'])),
            'to_issue' => count(array_filter($eligible, fn($c) => !$c['code'])),
            'issued_not_eligible' => count(array_filter($people, fn($c) => $c['code'] && !$c['eligible'])),
        ],
        'people' => array_map(function ($c) { unset($c['seconds']); return $c; }, $people),
    ];
}

function save_cert_rule(array $e, array $in): array
{
    $rule = ($in['rule'] ?? '') === 'evaluated' ? 'evaluated' : 'checkin';
    $att = filter_var($in['min_attendance'] ?? 75, FILTER_VALIDATE_INT);
    $score = ($in['min_score'] ?? '') === '' || $in['min_score'] === null ? null : filter_var($in['min_score'], FILTER_VALIDATE_INT);
    $err = [];
    if ($att === false || $att < 0 || $att > 100) $err['min_attendance'] = 'Attendance must be 0 to 100 %.';
    if ($score === false || ($score !== null && ($score < 0 || $score > 100))) $err['min_score'] = 'The pass mark must be 0 to 100, or empty for none.';
    if ($err) {
        return ['ok' => false, 'status' => 422, 'message' => 'Please fix the highlighted fields.', 'errors' => $err];
    }
    db()->prepare('UPDATE events SET cert_rule = ?, cert_min_attendance = ?, cert_min_score = ? WHERE event_id = ?')
        ->execute([$rule, $att, $score, $e['event_id']]);
    return ['ok' => true];
}

/** Store one person's score and/or decision. Keys left out keep their old value. */
function save_cert_review(array $e, int $userId, array $in, int $reviewerId): array
{
    $known = array_column(cert_candidates($e), null, 'user_id');
    if (!isset($known[$userId])) {
        return ['ok' => false, 'status' => 404, 'message' => 'That person has no place at this event.'];
    }
    $cur = $known[$userId];
    $score = array_key_exists('score', $in) ? $in['score'] : $cur['score'];
    if ($score === '' || $score === null) {
        $score = null;
    } elseif (filter_var($score, FILTER_VALIDATE_INT) === false || $score < 0 || $score > 100) {
        return ['ok' => false, 'status' => 422, 'message' => 'A score must be a whole number from 0 to 100.'];
    }
    $decision = $in['decision'] ?? $cur['decision'];
    if (!in_array($decision, ['auto', 'approve', 'deny'], true)) {
        return ['ok' => false, 'status' => 422, 'message' => 'Unknown decision.'];
    }
    $note = array_key_exists('note', $in) ? mb_substr(trim((string)$in['note']), 0, 200) : $cur['note'];
    if ($decision === 'deny' && $cur['decision'] !== 'deny' && mb_strlen((string)$note) < 3) {
        return ['ok' => false, 'status' => 422, 'message' => 'Say briefly why the certificate is held back (the student sees it).'];
    }
    db()->prepare('INSERT INTO cert_reviews (event_id, user_id, score, decision, note, reviewed_by, reviewed_at) VALUES (?, ?, ?, ?, ?, ?, ?)
                   ON DUPLICATE KEY UPDATE score = VALUES(score), decision = VALUES(decision), note = VALUES(note),
                                           reviewed_by = VALUES(reviewed_by), reviewed_at = VALUES(reviewed_at)')
        ->execute([$e['event_id'], $userId, $score === null ? null : (int)$score, $decision, $note ?: null, $reviewerId, now()]);
    return ['ok' => true];
}

/**
 * Paste of quiz results, one per line: "2420913, 85" or "2420913@iub.edu.bd 85".
 * Returns how many were saved and the lines that could not be matched.
 */
function import_cert_scores(array $e, string $text, int $reviewerId): array
{
    $byId = [];
    foreach (cert_candidates($e) as $c) {
        $byId[strtolower($c['student_id'])] = $c['user_id'];
    }
    $saved = 0;
    $problems = [];
    foreach (preg_split('/\R/', $text) as $n => $line) {
        $line = trim($line);
        if ($line === '') {
            continue;
        }
        if (!preg_match('/^([^\s,;]+)[\s,;]+(\d{1,3})\s*$/', $line, $m)) {
            $problems[] = 'Line ' . ($n + 1) . ': write a student id or email, then a score.';
            continue;
        }
        $key = strtolower(strstr($m[1], '@', true) ?: $m[1]);
        if (!isset($byId[$key])) {
            $problems[] = 'Line ' . ($n + 1) . ': ' . $m[1] . ' has no place at this event.';
            continue;
        }
        if ((int)$m[2] > 100) {
            $problems[] = 'Line ' . ($n + 1) . ': scores go up to 100.';
            continue;
        }
        save_cert_review($e, $byId[$key], ['score' => (int)$m[2]], $reviewerId);
        $saved++;
    }
    return ['ok' => true, 'saved' => $saved, 'problems' => array_slice($problems, 0, 20)];
}

/** Issue certificates to every eligible person who has none yet. */
function issue_reviewed_certificates(array $e): array
{
    if (!in_array($e['status'], ['approved', 'completed'], true) || $e['event_date'] > date('Y-m-d')) {
        return ['ok' => false, 'status' => 409, 'message' => 'Certificates can be issued from the day of the event.'];
    }
    $made = 0;
    foreach (cert_candidates($e) as $c) {
        if ($c['eligible'] && !$c['code']) {
            create_certificate($e, $c['user_id'], $c['role']);      // feature 7
            $made++;
        }
    }
    return ['ok' => true, 'issued' => $made];
}

function revoke_certificate(array $e, int $userId): array
{
    $s = db()->prepare('DELETE FROM certificates WHERE event_id = ? AND user_id = ?');
    $s->execute([$e['event_id'], $userId]);
    if (!$s->rowCount()) {
        return ['ok' => false, 'status' => 404, 'message' => 'This person has no certificate for the event.'];
    }
    notify($userId, 'Your certificate for "' . $e['title'] . '" was withdrawn by the organizer.');
    return ['ok' => true];
}

/** What a student sees about their own certificate for a past event they attended. */
function my_cert_status(array $e, int $userId): ?array
{
    foreach (cert_candidates($e) as $c) {
        if ($c['user_id'] === $userId) {
            return ['code' => $c['code'], 'eligible' => $c['eligible'], 'reason' => $c['reason'],
                    'percent' => $c['percent'], 'score' => $c['score'], 'rule' => $e['cert_rule']];
        }
    }
    return null;
}
