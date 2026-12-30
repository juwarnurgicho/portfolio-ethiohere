
<?php

require_once __DIR__ . '/app/config/app.php';
require_once __DIR__ . '/app/helpers/functions.php';
require_once __DIR__ . '/app/config/session.php';
require_once __DIR__ . '/app/helpers/auth.php';

$_SESSION['test_user'] = 'EthioHire';

echo '<h1>Session Test Successful!</h1>';

echo '<p>Session ID: '
    . htmlspecialchars(session_id())
    . '</p>';

echo '<p>Session Value: '
    . htmlspecialchars($_SESSION['test_user'])
    . '</p>';
