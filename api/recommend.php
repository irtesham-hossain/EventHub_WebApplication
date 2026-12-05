<?php
/**
 * Recommendations API (owner: Maliha Rahman) - feature 8
 *
 *   GET api/recommend.php?limit=3     events picked for the signed-in student, with the reason
 */
require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../includes/api.php';

api_start(['GET'], ['student']);
api_json(recommend_for(user_id(), max(1, min(10, (int)($_GET['limit'] ?? 3)))));
