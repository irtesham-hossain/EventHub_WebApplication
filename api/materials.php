<?php
/**
 * Workshop materials API - feature 9
 *
 *   GET    api/materials.php?event_id=7       materials of one event, with lock reasons     (student, organizer, admin)
 *   GET    api/materials.php?mine=1           my workshops: materials, online room, certificate (student)
 *   GET    api/materials.php?download=12      the file itself, if allowed                   (student, organizer, admin)
 *   POST   api/materials.php                  multipart form: event_id, kind=file|link,
 *                                             title, visibility, file or url                 (organizer, owner)
 *   PUT    api/materials.php?id=12            {title, visibility}                            (organizer, owner)
 *   DELETE api/materials.php?id=12            remove it (and the file)                       (organizer, owner)
 */
require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../includes/api.php';

api_start(['GET', 'POST', 'PUT', 'DELETE'], ['student', 'organizer', 'admin']);
$me = current_user();

/** The event if this user may see it at all, else a 404. */
function visible_event(int $eventId, array $me): array
{
    $e = event_row($eventId);
    $mine = $e && (int)$e['organizer_id'] === (int)$me['user_id'];
    if (!$e || ($me['role'] === 'organizer' && !$mine)
        || ($me['role'] === 'student' && !in_array($e['status'], ['approved', 'completed'], true))) {
        api_error('Event not found.', 404);
    }
    return $e;
}

function owned_event(int $eventId, array $me): array
{
    $e = event_row($eventId);
    if (!$e || $me['role'] !== 'organizer' || (int)$e['organizer_id'] !== (int)$me['user_id']) {
        api_error('Event not found.', 404);
    }
    if ($e['status'] === 'cancelled') {
        api_error('This event is cancelled.', 409);
    }
    return $e;
}

function owned_material(int $id, array $me): array
{
    $m = find_material($id);
    if (!$m) {
        api_error('Material not found.', 404);
    }
    return $m + ['event' => owned_event((int)$m['event_id'], $me)];
}

function clean_visibility($v): string
{
    return $v === 'attended' ? 'attended' : 'registered';
}

switch (api_method()) {
    case 'GET':
        if (!empty($_GET['download'])) {
            $m = find_material((int)$_GET['download']);
            $e = $m ? visible_event((int)$m['event_id'], $me) : null;
            if (!$m || $m['kind'] !== 'file') {
                api_error('Material not found.', 404);
            }
            $lock = material_lock($m, $e, access_to_event($e, $me));
            if ($lock !== null) {
                api_error($lock, 403);
            }
            send_material_file($m);
        }
        if (!empty($_GET['mine'])) {
            api_require_role('student');
            api_json(student_workshops((int)$me['user_id']));
        }
        $e = visible_event((int)($_GET['event_id'] ?? 0), $me);
        api_json([
            'event_id' => (int)$e['event_id'], 'title' => $e['title'], 'status' => $e['status'],
            'date_label' => fmt_date($e['event_date']), 'can_edit' => (int)$e['organizer_id'] === (int)$me['user_id'],
            'max_mb' => MAX_UPLOAD_MB, 'types' => array_keys(MATERIAL_TYPES),
            'materials' => event_materials($e, $me),
        ]);

    case 'POST':
        api_require_role('organizer');
        // A file over post_max_size empties $_POST and $_FILES altogether.
        if (!$_POST && !$_FILES && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
            api_error('The file is bigger than the server allows (' . ini_get('post_max_size') . ').', 413);
        }
        $e = owned_event((int)($_POST['event_id'] ?? 0), $me);
        $title = trim((string)($_POST['title'] ?? ''));
        if (mb_strlen($title) > 150) {
            api_error('Please fix the highlighted fields.', 422, ['title' => 'Keep the title under 150 characters.']);
        }
        $visibility = clean_visibility($_POST['visibility'] ?? '');
        $r = ($_POST['kind'] ?? 'file') === 'link'
            ? add_material_link($e, (int)$me['user_id'], $title, $visibility, trim((string)($_POST['url'] ?? '')))
            : add_material_file($e, (int)$me['user_id'], $title, $visibility, $_FILES['file'] ?? ['error' => UPLOAD_ERR_NO_FILE]);
        if (!$r['ok']) {
            api_error($r['message'] ?? 'Please fix the highlighted fields.', $r['status'], $r['errors'] ?? []);
        }
        api_json(['material_id' => $r['material_id'], 'materials' => event_materials(event_row((int)$e['event_id']), $me)], 201);

    case 'PUT':
        api_require_role('organizer');
        $m = owned_material((int)($_GET['id'] ?? 0), $me);
        $b = api_body();
        $title = trim((string)($b['title'] ?? $m['title']));
        if (mb_strlen($title) < 1 || mb_strlen($title) > 150) {
            api_error('Please fix the highlighted fields.', 422, ['title' => 'Give it a title under 150 characters.']);
        }
        db()->prepare('UPDATE event_materials SET title = ?, visibility = ? WHERE material_id = ?')
            ->execute([$title, clean_visibility($b['visibility'] ?? $m['visibility']), $m['material_id']]);
        api_json(['materials' => event_materials($m['event'], $me)]);

    case 'DELETE':
        api_require_role('organizer');
        $m = owned_material((int)($_GET['id'] ?? 0), $me);
        delete_material($m);
        api_json(['message' => 'Removed.', 'materials' => event_materials($m['event'], $me)]);
}
