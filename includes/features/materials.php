<?php
/**
 * FEATURE 9 · Workshop materials with access by registration or attendance
 *
 * Input      organizer uploads a file (slides, handout, code, dataset) or adds
 *            a link (repository, recording, reading) and says who may open it:
 *              registered  = everyone with a place (handouts to read before)
 *              attended    = only people who actually attended (solutions, recording)
 * Processing 1. The file type is checked against MATERIAL_TYPES by extension
 *               and the size against MAX_UPLOAD_MB.
 *            2. The file is saved under a random name, without its extension,
 *               in a folder the web server refuses to serve. The uploaded
 *               name is kept only to show it and to name the download.
 *            3. Every download goes through access_to_event(): the owner and
 *               the admin always; a student only with a place (registered,
 *               rostered volunteer) or, for "attended" items, a check-in or
 *               time in the online room. Locked items are listed with the reason.
 *            4. Files are sent as attachments with a fixed content type from
 *               the extension and nosniff, so nothing uploaded can run in the page.
 * Storage    event_materials, uploads/materials/
 * Output     material list per event with lock reasons, downloads, counts
 */

/**
 * How the signed-in user relates to an event:
 *   ['owner' => bool, 'admin' => bool, 'place' => bool, 'attended' => bool]
 * place    = registered or given a volunteer shift
 * attended = checked in, or spent time in the online room
 */
function access_to_event(array $event, array $user): array
{
    $uid = (int)$user['user_id'];
    $eid = (int)$event['event_id'];
    $s = db()->prepare("SELECT
        (SELECT COUNT(*) FROM registrations WHERE event_id = ? AND user_id = ? AND status = 'registered') +
        (SELECT COUNT(*) FROM shift_assignments a JOIN shifts sh ON sh.shift_id = a.shift_id WHERE sh.event_id = ? AND a.user_id = ?) AS place,
        (SELECT COUNT(*) FROM checkins WHERE event_id = ? AND user_id = ?) +
        (SELECT COUNT(*) FROM online_attendance WHERE event_id = ? AND user_id = ? AND seconds > 0) AS attended");
    $s->execute([$eid, $uid, $eid, $uid, $eid, $uid, $eid, $uid]);
    $r = $s->fetch();
    return [
        'owner' => (int)$event['organizer_id'] === $uid,
        'admin' => $user['role'] === 'admin',
        'place' => (int)$r['place'] > 0 || (int)$r['attended'] > 0,
        'attended' => (int)$r['attended'] > 0,
    ];
}

/** Null when the user may open the material, otherwise the reason it is locked. */
function material_lock(array $material, array $event, array $access): ?string
{
    if ($access['owner'] || $access['admin']) {
        return null;
    }
    if (!in_array($event['status'], ['approved', 'completed'], true)) {
        return 'This event is not running.';
    }
    if (!$access['place']) {
        return 'Register for the event to open this.';
    }
    if ($material['visibility'] === 'attended' && !$access['attended']) {
        return 'Opens after you attend the event.';
    }
    return null;
}

function material_json(array $m, ?string $lock): array
{
    return [
        'material_id' => (int)$m['material_id'], 'title' => $m['title'], 'kind' => $m['kind'],
        'file_name' => $m['file_name'], 'size' => $m['size_bytes'] !== null ? (int)$m['size_bytes'] : null,
        'size_label' => $m['size_bytes'] !== null ? human_size((int)$m['size_bytes']) : null,
        'visibility' => $m['visibility'], 'downloads' => (int)$m['downloads'],
        'added' => fmt_date(substr($m['created_at'], 0, 10)),
        'locked' => $lock !== null, 'lock_reason' => $lock,
        // A link is only revealed to people who may open it.
        'url' => $m['kind'] === 'link' && $lock === null ? $m['url'] : null,
    ];
}

function human_size(int $bytes): string
{
    if ($bytes >= 1048576) {
        return round($bytes / 1048576, 1) . ' MB';
    }
    return max(1, (int)round($bytes / 1024)) . ' KB';
}

/** Materials of one event as the given user sees them. */
function event_materials(array $event, array $user): array
{
    $access = access_to_event($event, $user);
    $s = db()->prepare('SELECT * FROM event_materials WHERE event_id = ? ORDER BY created_at, material_id');
    $s->execute([$event['event_id']]);
    return array_map(fn($m) => material_json($m, material_lock($m, $event, $access)), $s->fetchAll());
}

/**
 * "My workshops": every event the student has a place at or attended (upcoming,
 * and the last 6 months), with its materials, the online room and, once it is
 * over, where their certificate stands (feature 10).
 */
function student_workshops(int $userId): array
{
    $s = db()->prepare("SELECT e.event_id FROM events e
        WHERE e.status IN ('approved','completed') AND e.event_date >= ? AND (
              e.event_id IN (SELECT event_id FROM registrations WHERE user_id = ? AND status = 'registered')
           OR e.event_id IN (SELECT event_id FROM checkins WHERE user_id = ?)
           OR e.event_id IN (SELECT sh.event_id FROM shift_assignments a JOIN shifts sh ON sh.shift_id = a.shift_id WHERE a.user_id = ?)
           OR e.event_id IN (SELECT event_id FROM online_attendance WHERE user_id = ?))
        ORDER BY (e.event_date < ?), IF(e.event_date < ?, DATEDIFF(?, e.event_date), DATEDIFF(e.event_date, ?)), e.start_time");
    $today = date('Y-m-d');
    $s->execute([date('Y-m-d', strtotime('-6 months')), $userId, $userId, $userId, $userId, $today, $today, $today, $today]);
    $user = current_user();
    $out = [];
    foreach ($s->fetchAll(PDO::FETCH_COLUMN) as $eid) {
        $e = event_row((int)$eid);
        $past = $e['event_date'] < $today || $e['status'] === 'completed';
        $cert = null;
        if ($past && function_exists('my_cert_status')) {
            $c = my_cert_status($e, $userId);
            if ($c) {
                $cert = ['code' => $c['code'], 'state' => $c['code'] ? 'issued' : ($e['cert_rule'] === 'evaluated' && $c['eligible'] ? 'review' : 'none'),
                         'reason' => $c['reason']];
            }
        }
        $out[] = ['event_id' => (int)$eid, 'title' => $e['title'], 'date' => fmt_date($e['event_date']),
                  'time' => fmt_time($e['start_time']) . '–' . fmt_time($e['end_time']), 'club' => $e['club_name'],
                  'online' => $e['mode'] === 'online', 'venue' => $e['mode'] === 'online' ? 'Online' : $e['venue_name'],
                  'past' => $past, 'today' => $e['event_date'] === $today, 'certificate' => $cert,
                  'materials' => event_materials($e, $user)];
    }
    return $out;
}

/** Validate and store one upload. $file is an entry of $_FILES. */
function add_material_file(array $event, int $userId, string $title, string $visibility, array $file): array
{
    $err = upload_error_message((int)($file['error'] ?? UPLOAD_ERR_NO_FILE));
    if ($err) {
        return ['ok' => false, 'status' => 422, 'errors' => ['file' => $err]];
    }
    if (!is_uploaded_file($file['tmp_name'])) {
        return ['ok' => false, 'status' => 422, 'errors' => ['file' => 'The upload did not arrive. Try again.']];
    }
    $original = basename(str_replace('\\', '/', (string)$file['name']));
    $ext = strtolower(pathinfo($original, PATHINFO_EXTENSION));
    if (!isset(MATERIAL_TYPES[$ext])) {
        return ['ok' => false, 'status' => 422, 'errors' => ['file' => 'This type of file is not allowed. Allowed: '
                . implode(', ', array_keys(MATERIAL_TYPES)) . '.']];
    }
    $size = (int)filesize($file['tmp_name']);
    if ($size <= 0 || $size > MAX_UPLOAD_MB * 1048576) {
        return ['ok' => false, 'status' => 422, 'errors' => ['file' => 'Files must be under ' . MAX_UPLOAD_MB . ' MB.']];
    }
    // Images must really be images.
    if (in_array($ext, ['png', 'jpg', 'jpeg'], true) && @getimagesize($file['tmp_name']) === false) {
        return ['ok' => false, 'status' => 422, 'errors' => ['file' => 'That file is not a real image.']];
    }
    if (!is_dir(UPLOAD_DIR) && !@mkdir(UPLOAD_DIR, 0755, true)) {
        return ['ok' => false, 'status' => 500, 'message' => 'The upload folder is missing and cannot be created.'];
    }
    $stored = bin2hex(random_bytes(16));
    if (!move_uploaded_file($file['tmp_name'], UPLOAD_DIR . '/' . $stored)) {
        return ['ok' => false, 'status' => 500, 'message' => 'The file could not be saved on the server.'];
    }
    $title = $title !== '' ? $title : pathinfo($original, PATHINFO_FILENAME);
    db()->prepare("INSERT INTO event_materials (event_id, uploaded_by, title, kind, file_name, stored_name, size_bytes, visibility, created_at)
                   VALUES (?, ?, ?, 'file', ?, ?, ?, ?, ?)")
        ->execute([$event['event_id'], $userId, mb_substr($title, 0, 150), mb_substr($original, 0, 200), $stored, $size, $visibility, now()]);
    $id = (int)db()->lastInsertId();
    notify_material_added($event, $title, $visibility);
    return ['ok' => true, 'material_id' => $id];
}

function add_material_link(array $event, int $userId, string $title, string $visibility, string $url): array
{
    $err = [];
    if (mb_strlen($title) < 3) $err['title'] = 'Give the link a title (at least 3 characters).';
    if (!is_web_url($url)) $err['url'] = 'Paste a full web address starting with https:// or http://.';
    if ($err) {
        return ['ok' => false, 'status' => 422, 'errors' => $err];
    }
    db()->prepare("INSERT INTO event_materials (event_id, uploaded_by, title, kind, url, visibility, created_at)
                   VALUES (?, ?, ?, 'link', ?, ?, ?)")
        ->execute([$event['event_id'], $userId, mb_substr($title, 0, 150), $url, $visibility, now()]);
    $id = (int)db()->lastInsertId();
    notify_material_added($event, $title, $visibility);
    return ['ok' => true, 'material_id' => $id];
}

function is_web_url(string $url): bool
{
    return strlen($url) <= 500 && filter_var($url, FILTER_VALIDATE_URL) !== false
        && in_array(strtolower((string)parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true);
}

/** Tell the people who can open it that something new is there. */
function notify_material_added(array $event, string $title, string $visibility): void
{
    if (!in_array($event['status'], ['approved', 'completed'], true)) {
        return;
    }
    $sql = $visibility === 'attended'
        ? 'SELECT user_id FROM checkins WHERE event_id = ? UNION SELECT user_id FROM online_attendance WHERE event_id = ? AND seconds > 0'
        : "SELECT user_id FROM registrations WHERE event_id = ? AND status = 'registered' UNION SELECT user_id FROM checkins WHERE event_id = ?";
    $s = db()->prepare($sql);
    $s->execute([$event['event_id'], $event['event_id']]);
    foreach ($s->fetchAll(PDO::FETCH_COLUMN) as $uid) {
        notify((int)$uid, 'New material for "' . $event['title'] . '": ' . mb_substr($title, 0, 120));
    }
}

function delete_material(array $material): void
{
    db()->prepare('DELETE FROM event_materials WHERE material_id = ?')->execute([$material['material_id']]);
    if ($material['kind'] === 'file' && $material['stored_name'] && preg_match('/^[a-f0-9]{32}$/', $material['stored_name'])) {
        @unlink(UPLOAD_DIR . '/' . $material['stored_name']);
    }
}

function find_material(int $materialId): ?array
{
    $s = db()->prepare('SELECT * FROM event_materials WHERE material_id = ?');
    $s->execute([$materialId]);
    return $s->fetch() ?: null;
}

/** Send a stored file to the browser as a download. Ends the request. */
function send_material_file(array $m): void
{
    $path = UPLOAD_DIR . '/' . $m['stored_name'];
    if (!preg_match('/^[a-f0-9]{32}$/', (string)$m['stored_name']) || !is_file($path)) {
        http_response_code(404);
        header('Content-Type: application/json; charset=utf-8');
        exit(json_encode(['message' => 'The file is missing on the server. Ask the organizer to upload it again.']));
    }
    db()->prepare('UPDATE event_materials SET downloads = downloads + 1 WHERE material_id = ?')->execute([$m['material_id']]);
    $ext = strtolower(pathinfo((string)$m['file_name'], PATHINFO_EXTENSION));
    $name = preg_replace('/[^A-Za-z0-9._ -]/', '_', (string)$m['file_name']) ?: 'material';
    header('Content-Type: ' . (MATERIAL_TYPES[$ext] ?? 'application/octet-stream'));
    header('X-Content-Type-Options: nosniff');
    header("Content-Security-Policy: default-src 'none'; sandbox");
    header('Content-Disposition: attachment; filename="' . $name . '"; filename*=UTF-8\'\'' . rawurlencode((string)$m['file_name']));
    header('Content-Length: ' . filesize($path));
    header('Cache-Control: private, no-store');
    readfile($path);
    exit;
}

function upload_error_message(int $code): ?string
{
    return match ($code) {
        UPLOAD_ERR_OK => null,
        UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'The file is bigger than the server allows (' . ini_get('upload_max_filesize') . ').',
        UPLOAD_ERR_PARTIAL => 'Only part of the file arrived. Try again.',
        UPLOAD_ERR_NO_FILE => 'Choose a file.',
        default => 'The server could not take the upload (error ' . $code . ').',
    };
}

function event_material_count(int $eventId): int
{
    $s = db()->prepare('SELECT COUNT(*) FROM event_materials WHERE event_id = ?');
    $s->execute([$eventId]);
    return (int)$s->fetchColumn();
}
