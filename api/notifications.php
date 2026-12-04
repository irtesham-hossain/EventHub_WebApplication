<?php
/**
 * Notifications API (owner: Md. Noman Paloan)
 *
 *   GET  api/notifications.php           my latest notifications and the unread count
 *   POST api/notifications.php {action:"read"}   mark all as read
 */
require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../includes/api.php';

api_start(['GET', 'POST'], []);
$uid = user_id();
if (api_method() === 'POST') {
    db()->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = ?')->execute([$uid]);
}
$s = db()->prepare('SELECT notif_id, message, is_read, created_at FROM notifications WHERE user_id = ? ORDER BY created_at DESC, notif_id DESC LIMIT 8');
$s->execute([$uid]);
$c = db()->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0');
$c->execute([$uid]);
api_json(['unread' => (int)$c->fetchColumn(), 'items' => $s->fetchAll()]);
