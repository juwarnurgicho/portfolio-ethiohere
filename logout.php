
<?php

require_once __DIR__ . '/app/config/app.php';
require_once __DIR__ . '/app/helpers/functions.php';
require_once __DIR__ . '/app/config/session.php';
require_once __DIR__ . '/app/helpers/auth.php';
require_once __DIR__ . '/app/helpers/csrf.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('index.php');
}

$token = $_POST['csrf_token'] ?? null;

if (!verify_csrf_token($token)) {
    http_response_code(403);
    exit('Invalid logout request.');
}

logout_user();

redirect('index.php');
