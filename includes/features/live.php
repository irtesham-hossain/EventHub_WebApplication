<?php
/**
 * FEATURE 11 · Online workshops hosted in EventHub (live room)
 *
 * Input      organizer marks an event Online and picks how it is streamed:
 *              youtube = a YouTube live stream (or video) embedded in the room,
 *                        free and for any number of viewers
 *              jitsi   = a video call embedded in the room (JaaS or own server)
 *              link    = an outside meeting link (Zoom, Google Meet, Teams)
 *            students with a place open the room page; it reports attendance
 *            every LIVE_BEAT_SECONDS while the stream plays or the call is joined
 * Processing 1. The room opens LIVE_OPEN_EARLY_MIN before the start and closes
 *               LIVE_CLOSE_LATE_MIN after the end, on the event's date, and
 *               only for people with a place (or the organizer).
 *            2. Attendance: each beat adds the seconds since the previous beat,
 *               but only when the gap is short (the student never left) and
 *               only the part that falls inside the event's own start-end time.
 *               Beats come only while the video is playing or the call is joined.
 *            3. The first counted beat records a check-in (feature 6), so the
 *               turnout forecast (feature 5) learns from online events too.
 *            4. Attendance minutes feed certificate evaluation (feature 10).
 *            5. The Jitsi room name is signed with the event's secret, so it
 *               cannot be guessed; with JaaS a short-lived JWT names the
 *               organizer as moderator.
 *            6. A Q&A chat is stored per event and polled by the room page.
 * Storage    events.mode / online_provider / meeting_url, online_attendance, live_messages
 * Output     the room (embed or link), live attendance count, chat, my minutes
 */

const ONLINE_PROVIDERS = ['youtube', 'jitsi', 'link'];

function online_providers_available(): array
{
    return JITSI_DOMAIN !== '' ? ONLINE_PROVIDERS : ['youtube', 'link'];
}

/** The 11-character video id from any usual YouTube address, or null. */
function youtube_id(?string $url): ?string
{
    $url = trim((string)$url);
    if (!is_web_url($url)) {
        return null;
    }
    $host = strtolower((string)parse_url($url, PHP_URL_HOST));
    $path = (string)parse_url($url, PHP_URL_PATH);
    if ($host === 'youtu.be') {
        $id = ltrim($path, '/');
    } elseif (preg_match('/(^|\.)youtube(-nocookie)?\.com$/', $host)) {
        parse_str((string)parse_url($url, PHP_URL_QUERY), $q);
        $id = $q['v'] ?? (preg_match('#^/(live|embed|shorts)/([^/?]+)#', $path, $m) ? $m[2] : '');
    } else {
        return null;
    }
    return preg_match('/^[A-Za-z0-9_-]{11}$/', (string)$id) ? $id : null;
}

/** Problems with a provider + address pair, by field. Empty address is allowed for a draft. */
function validate_online(string $provider, string $url): array
{
    if (!in_array($provider, online_providers_available(), true)) {
        return ['online_provider' => $provider === 'jitsi' ? 'Video calls are not set up on this server (JITSI_DOMAIN).' : 'Pick how the workshop is streamed.'];
    }
    if ($url === '' || $provider === 'jitsi') {
        return [];
    }
    if ($provider === 'youtube' && !youtube_id($url)) {
        return ['meeting_url' => 'Paste the YouTube link of the live stream or video (youtube.com/watch?v=… or youtu.be/…).'];
    }
    if ($provider === 'link' && (!is_web_url($url) || !str_starts_with(strtolower($url), 'https://'))) {
        return ['meeting_url' => 'Paste the full meeting link, starting with https://.'];
    }
    return [];
}

/** ['open' => bool, 'opens_at' => 'Y-m-d H:i:s', 'closes_at' => ..., 'phase' => before|open|after] */
function live_window(array $e): array
{
    $opens = strtotime($e['event_date'] . ' ' . $e['start_time']) - LIVE_OPEN_EARLY_MIN * 60;
    $closes = strtotime($e['event_date'] . ' ' . $e['end_time']) + LIVE_CLOSE_LATE_MIN * 60;
    $now = time();
    $phase = $now < $opens ? 'before' : ($now > $closes ? 'after' : 'open');
    return ['open' => $phase === 'open' && in_array($e['status'], ['approved', 'completed'], true),
            'phase' => $phase, 'opens_at' => date('Y-m-d H:i:s', $opens), 'closes_at' => date('Y-m-d H:i:s', $closes),
            'opens_label' => fmt_date($e['event_date']) . ', ' . date('g:i A', $opens)];
}

/** May this user be in the room at all? Returns null or the reason why not. */
function live_refusal(?array $e, array $user): ?string
{
    if (!$e || $e['mode'] !== 'online') {
        return 'This is not an online event.';
    }
    $a = access_to_event($e, $user);          // feature 9
    if ($a['owner'] || $a['admin']) {
        return null;
    }
    if (!in_array($e['status'], ['approved', 'completed'], true)) {
        return 'This event is not running.';
    }
    if ($user['role'] !== 'student' || !$a['place']) {
        return 'Register for the event to join the online room.';
    }
    return null;
}

/** Signed, unguessable room name for Jitsi. */
function jitsi_room(array $e): string
{
    return 'EventHub' . (int)$e['event_id'] . '-' . substr(hash_hmac('sha256', 'room', $e['checkin_secret']), 0, 16);
}

function base64url(string $data): string
{
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

/** JaaS needs a JWT signed with the app's private key (RS256). Null when JaaS is not set up. */
function jaas_jwt(array $e, array $user, bool $moderator): ?string
{
    if (JAAS_APP_ID === '' || JAAS_KEY_ID === '' || JAAS_PRIVATE_KEY_FILE === '' || !is_readable(JAAS_PRIVATE_KEY_FILE)) {
        return null;
    }
    $key = openssl_pkey_get_private((string)file_get_contents(JAAS_PRIVATE_KEY_FILE));
    if (!$key) {
        return null;
    }
    $now = time();
    $header = ['alg' => 'RS256', 'kid' => JAAS_KEY_ID, 'typ' => 'JWT'];
    $claims = [
        'aud' => 'jitsi', 'iss' => 'chat', 'sub' => JAAS_APP_ID, 'room' => jitsi_room($e),
        'iat' => $now, 'nbf' => $now - 10, 'exp' => strtotime($e['event_date'] . ' ' . $e['end_time']) + 3 * 3600,
        'context' => [
            'user' => ['id' => 'eventhub-' . $user['user_id'], 'name' => $user['club_name'] ?: $user['name'],
                       'moderator' => $moderator ? 'true' : 'false'],
            'features' => ['livestreaming' => 'false', 'recording' => $moderator ? 'true' : 'false',
                           'transcription' => 'false', 'outbound-call' => 'false'],
        ],
    ];
    $input = base64url(json_encode($header)) . '.' . base64url(json_encode($claims));
    if (!openssl_sign($input, $sig, $key, OPENSSL_ALGO_SHA256)) {
        return null;
    }
    return $input . '.' . base64url($sig);
}

/** What the room page needs to show the stream. Only called for people allowed in. */
function live_embed(array $e, array $user, bool $host): ?array
{
    switch ($e['online_provider']) {
        case 'youtube':
            $id = youtube_id($e['meeting_url']);
            return $id ? ['type' => 'youtube', 'video_id' => $id] : null;
        case 'jitsi':
            if (JITSI_DOMAIN === '') {
                return null;
            }
            $jwt = jaas_jwt($e, $user, $host);
            $room = jitsi_room($e);
            return ['type' => 'jitsi', 'domain' => JITSI_DOMAIN,
                    'room' => JAAS_APP_ID !== '' ? JAAS_APP_ID . '/' . $room : $room,
                    'jwt' => $jwt, 'name' => $user['club_name'] ?: $user['name'], 'host' => $host];
        case 'link':
            return $e['meeting_url'] ? ['type' => 'link', 'url' => $e['meeting_url']] : null;
    }
    return null;
}

/** The whole room state for one poll. */
function live_state(array $e, array $user, int $afterMessage): array
{
    $host = (int)$e['organizer_id'] === (int)$user['user_id'];
    $w = live_window($e);
    $mine = db()->prepare('SELECT seconds FROM online_attendance WHERE event_id = ? AND user_id = ?');
    $mine->execute([$e['event_id'], $user['user_id']]);
    $now = db()->prepare('SELECT COUNT(*) FROM online_attendance WHERE event_id = ? AND last_seen >= ?');
    $now->execute([$e['event_id'], date('Y-m-d H:i:s', time() - 2 * LIVE_BEAT_SECONDS - 15)]);
    $length = max(60, to_minutes($e['end_time']) * 60 - to_minutes($e['start_time']) * 60);
    $state = [
        'event_id' => (int)$e['event_id'], 'title' => $e['title'], 'club' => $e['club_name'],
        'date_label' => fmt_date($e['event_date']), 'time' => fmt_time($e['start_time']) . '–' . fmt_time($e['end_time']),
        'provider' => $e['online_provider'], 'host' => $host, 'window' => $w,
        // The stream itself is only handed out while the room is open (the host can always test it).
        'embed' => ($w['open'] || $host) ? live_embed($e, $user, $host) : null,
        'beat_seconds' => LIVE_BEAT_SECONDS, 'length_seconds' => $length,
        'my_seconds' => (int)($mine->fetchColumn() ?: 0), 'watching_now' => (int)$now->fetchColumn(),
        'checkin_state' => $e['checkin_state'],
        'messages' => live_messages((int)$e['event_id'], $afterMessage, (int)$e['organizer_id']),
    ];
    if ($host) {
        $state['meeting_url'] = $e['meeting_url'];
        $state['providers'] = online_providers_available();
        $state['people'] = live_people($e);
    }
    return $state;
}

/** Host view: who has been in the room and for how long. */
function live_people(array $e): array
{
    $length = max(60, (to_minutes($e['end_time']) - to_minutes($e['start_time'])) * 60);
    $s = db()->prepare('SELECT u.name, u.department, a.seconds, a.last_seen FROM online_attendance a
                        JOIN users u ON u.user_id = a.user_id WHERE a.event_id = ? ORDER BY a.last_seen DESC');
    $s->execute([$e['event_id']]);
    $fresh = time() - 2 * LIVE_BEAT_SECONDS - 15;
    return array_map(fn($r) => ['name' => $r['name'], 'department' => $r['department'],
        'minutes' => (int)round($r['seconds'] / 60), 'percent' => min(100, (int)round($r['seconds'] / $length * 100)),
        'here' => strtotime($r['last_seen']) >= $fresh], $s->fetchAll());
}

/**
 * One attendance beat. Adds only time inside the event's start-end and only
 * when the previous beat was recent, so leaving the tab closed earns nothing.
 */
function live_beat(array $e, int $userId): array
{
    $w = live_window($e);
    if (!$w['open']) {
        return ['ok' => false, 'status' => 409, 'message' => 'The room is closed.'];
    }
    $now = time();
    $start = strtotime($e['event_date'] . ' ' . $e['start_time']);
    $end = strtotime($e['event_date'] . ' ' . $e['end_time']);
    $maxGap = 2 * LIVE_BEAT_SECONDS + 15;      // one missed beat is forgiven

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $s = $pdo->prepare('SELECT * FROM online_attendance WHERE event_id = ? AND user_id = ? FOR UPDATE');
        $s->execute([$e['event_id'], $userId]);
        $row = $s->fetch();
        $added = 0;
        if (!$row) {
            $pdo->prepare('INSERT INTO online_attendance (event_id, user_id, first_seen, last_seen, seconds) VALUES (?, ?, ?, ?, 0)')
                ->execute([$e['event_id'], $userId, date('Y-m-d H:i:s', $now), date('Y-m-d H:i:s', $now)]);
            $seconds = 0;
        } else {
            $last = strtotime($row['last_seen']);
            if ($now - $last <= $maxGap) {
                // Only the overlap of (last, now) with the event's own time counts.
                $added = max(0, min($now, $end) - max($last, $start));
            }
            $seconds = (int)$row['seconds'] + $added;
            $pdo->prepare('UPDATE online_attendance SET last_seen = ?, seconds = ? WHERE event_id = ? AND user_id = ?')
                ->execute([date('Y-m-d H:i:s', $now), $seconds, $e['event_id'], $userId]);
        }
        // First counted minute inside the event = checked in (feature 6), once.
        if ($seconds > 0) {
            $pdo->prepare("INSERT IGNORE INTO checkins (event_id, user_id, role, checked_at) VALUES (?, ?, 'participant', ?)")
                ->execute([$e['event_id'], $userId, now()]);
        }
        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
    $length = max(60, $end - $start);
    return ['ok' => true, 'seconds' => $seconds, 'added' => $added, 'percent' => min(100, (int)round($seconds / $length * 100))];
}

function live_messages(int $eventId, int $after, int $organizerId): array
{
    $s = db()->prepare('SELECT m.message_id, m.body, m.is_question, m.created_at, m.user_id, u.name, u.club_name
                        FROM live_messages m JOIN users u ON u.user_id = m.user_id
                        WHERE m.event_id = ? AND m.message_id > ? ORDER BY m.message_id DESC LIMIT 60');
    $s->execute([$eventId, $after]);
    return array_reverse(array_map(fn($m) => [
        'id' => (int)$m['message_id'], 'body' => $m['body'], 'question' => (bool)$m['is_question'],
        'name' => (int)$m['user_id'] === $organizerId ? ($m['club_name'] ?: $m['name']) : $m['name'],
        'host' => (int)$m['user_id'] === $organizerId, 'time' => date('g:i A', strtotime($m['created_at'])),
    ], $s->fetchAll()));
}

function live_say(array $e, int $userId, string $body, bool $question): array
{
    $body = trim(preg_replace('/\s+/u', ' ', $body));
    if ($body === '' || mb_strlen($body) > 500) {
        return ['ok' => false, 'status' => 422, 'message' => 'Write a message of up to 500 characters.'];
    }
    // At most 6 messages in 30 seconds per person.
    $s = db()->prepare('SELECT COUNT(*) FROM live_messages WHERE event_id = ? AND user_id = ? AND created_at > ?');
    $s->execute([$e['event_id'], $userId, date('Y-m-d H:i:s', time() - 30)]);
    if ((int)$s->fetchColumn() >= 6) {
        return ['ok' => false, 'status' => 429, 'message' => 'Slow down a little, then send again.'];
    }
    db()->prepare('INSERT INTO live_messages (event_id, user_id, body, is_question, created_at) VALUES (?, ?, ?, ?, ?)')
        ->execute([$e['event_id'], $userId, $body, $question ? 1 : 0, now()]);
    return ['ok' => true, 'id' => (int)db()->lastInsertId()];
}

/** Organizer changes the stream after approval (the link is often made on the day). */
function live_setup(array $e, string $provider, string $url): array
{
    if ($e['mode'] !== 'online') {
        return ['ok' => false, 'status' => 409, 'message' => 'This is not an online event.'];
    }
    if (in_array($e['status'], ['cancelled', 'completed'], true)) {
        return ['ok' => false, 'status' => 409, 'message' => 'This event is ' . $e['status'] . '.'];
    }
    $err = validate_online($provider, $url);
    if ($err) {
        return ['ok' => false, 'status' => 422, 'message' => reset($err), 'errors' => $err];
    }
    db()->prepare('UPDATE events SET online_provider = ?, meeting_url = ? WHERE event_id = ?')
        ->execute([$provider, $provider === 'jitsi' ? null : ($url ?: null), $e['event_id']]);
    return ['ok' => true];
}
