<?php
require_once __DIR__ . '/includes/init.php';
logout();
session_start();
flash('info', 'You are signed out.');
redirect('login.php');
