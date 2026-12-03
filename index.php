<?php
require_once __DIR__ . '/includes/init.php';
redirect(current_user() ? home_for_role(user_role()) : 'login.php');
