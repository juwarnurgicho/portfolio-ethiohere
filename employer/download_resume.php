
<?php

require_once __DIR__ . '/../app/config/app.php';
require_once __DIR__ . '/../app/helpers/functions.php';
require_once __DIR__ . '/../app/config/session.php';
require_once __DIR__ . '/../app/helpers/auth.php';
require_once __DIR__ . '/../app/config/database.php';

if (!is_logged_in()) {
    redirect('login.php');
}

if ($_SESSION['user_role'] !== 'employer') {
    http_response_code(403);
    exit('403 - Access Denied');
}

$resumeId = (int) ($_GET['id'] ?? 0);

if ($resumeId <= 0) {
    http_response_code(400);
    exit('Invalid CV request.');
}

$pdo = db();
$userId = (int) $_SESSION['user_id'];

$stmt = $pdo->prepare("
    SELECT r.file_name, r.file_path
    FROM resumes AS r
    INNER JOIN applications AS a
        ON a.resume_id = r.id
       AND a.job_seeker_id = r.job_seeker_id
    INNER JOIN jobs AS j
        ON j.id = a.job_id
    INNER JOIN employers AS e
        ON e.id = j.employer_id
    WHERE r.id = ?
      AND e.user_id = ?
    LIMIT 1
");

$stmt->execute([$resumeId, $userId]);
$resume = $stmt->fetch();

if (!$resume) {
    http_response_code(404);
    exit('CV not found or you are not authorized to download it.');
}

$uploadDirectory = realpath(
    dirname(__DIR__) . '/storage/uploads/cvs'
);

$filePath = dirname(__DIR__) . '/' . $resume['file_path'];
$realFile = realpath($filePath);

if (
    !$uploadDirectory ||
    !$realFile ||
    strpos($realFile, $uploadDirectory . DIRECTORY_SEPARATOR) !== 0 ||
    !is_file($realFile)
) {
    http_response_code(404);
    exit('CV file is unavailable.');
}

$fileName = preg_replace(
    '/[^A-Za-z0-9._-]/',
    '_',
    basename($resume['file_name'])
);

header('Content-Type: application/octet-stream');
header('Content-Disposition: attachment; filename="' . $fileName . '"');
header('Content-Length: ' . filesize($realFile));
header('X-Content-Type-Options: nosniff');

readfile($realFile);
exit;
