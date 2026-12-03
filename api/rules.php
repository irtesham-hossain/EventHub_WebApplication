<?php
/**
 * Approval rules REST API (owner: Irtesham Hossain) - API-based CRUD for feature 1
 *
 *   GET    api/rules.php            all rules
 *   POST   api/rules.php            {name, field, operator, value, approver_type, step_order, sla_hours}
 *   PUT    api/rules.php?id=4       same body plus is_active
 *   DELETE api/rules.php?id=4
 * Admin only. Rules change who approves without touching any code.
 */
require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../includes/api.php';

api_start(['GET', 'POST', 'PUT', 'DELETE'], ['admin']);
$id = (int)($_GET['id'] ?? 0);

function rule_json(array $r): array
{
    return ['rule_id' => (int)$r['rule_id'], 'name' => $r['name'], 'field' => $r['field'], 'operator' => $r['operator'],
            'value' => $r['value'], 'approver_type' => $r['approver_type'], 'step_order' => (int)$r['step_order'],
            'sla_hours' => (int)$r['sla_hours'], 'is_active' => (bool)$r['is_active']];
}

function find_rule(int $id): array
{
    $s = db()->prepare('SELECT * FROM approval_rules WHERE rule_id = ?');
    $s->execute([$id]);
    return $s->fetch() ?: api_error('Rule not found.', 404);
}

function validate_rule(array $in): array
{
    $err = [];
    $r = [
        'name' => trim((string)($in['name'] ?? '')),
        'field' => (string)($in['field'] ?? ''),
        'operator' => (string)($in['operator'] ?? ''),
        'value' => trim((string)($in['value'] ?? '')) ?: null,
        'approver_type' => (string)($in['approver_type'] ?? ''),
        'step_order' => (int)($in['step_order'] ?? 1),
        'sla_hours' => (int)($in['sla_hours'] ?? 48),
    ];
    if ($r['name'] === '') $err['name'] = 'Give the rule a name.';
    if (!in_array($r['field'], RULE_FIELDS, true)) $err['field'] = 'Unknown field.';
    if (!in_array($r['operator'], RULE_OPERATORS, true)) $err['operator'] = 'Unknown operator.';
    if (!in_array($r['approver_type'], ['advisor', 'dosa', 'security', 'facilities'], true)) $err['approver_type'] = 'Unknown approver.';
    if ($r['field'] === 'always') { $r['operator'] = 'always'; $r['value'] = null; }
    elseif ($r['value'] === null) $err['value'] = 'Enter a value to compare with.';
    elseif ($r['field'] === 'end_time' && !clean_time($r['value'])) $err['value'] = 'Use a time like 18:00.';
    if ($r['step_order'] < 1 || $r['step_order'] > 20) $err['step_order'] = 'Order must be 1 to 20.';
    if ($r['sla_hours'] < 1 || $r['sla_hours'] > 336) $err['sla_hours'] = 'Deadline must be 1 to 336 hours.';
    return [$r, $err];
}

switch (api_method()) {
    case 'GET':
        api_json(array_map('rule_json', db()->query('SELECT * FROM approval_rules ORDER BY step_order, rule_id')->fetchAll()));
    case 'POST':
        [$r, $err] = validate_rule(api_body());
        if ($err) api_error('Please fix the highlighted fields.', 422, $err);
        db()->prepare('INSERT INTO approval_rules (name, field, operator, value, approver_type, step_order, sla_hours) VALUES (?, ?, ?, ?, ?, ?, ?)')
            ->execute(array_values($r));
        api_json(rule_json(find_rule((int)db()->lastInsertId())), 201);
    case 'PUT':
        find_rule($id);
        $body = api_body();
        [$r, $err] = validate_rule($body);
        if ($err) api_error('Please fix the highlighted fields.', 422, $err);
        db()->prepare('UPDATE approval_rules SET name = ?, field = ?, operator = ?, value = ?, approver_type = ?, step_order = ?, sla_hours = ?, is_active = ? WHERE rule_id = ?')
            ->execute(array_merge(array_values($r), [!isset($body['is_active']) || $body['is_active'] ? 1 : 0, $id]));
        api_json(rule_json(find_rule($id)));
    case 'DELETE':
        find_rule($id);
        db()->prepare('DELETE FROM approval_rules WHERE rule_id = ?')->execute([$id]);
        api_json(['deleted' => true, 'rule_id' => $id]);
}
