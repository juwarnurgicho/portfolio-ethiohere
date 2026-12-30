<?php

require_once __DIR__ . '/../app/config/app.php';
require_once __DIR__ . '/../app/helpers/functions.php';
require_once __DIR__ . '/../app/config/session.php';
require_once __DIR__ . '/../app/config/database.php';
require_once __DIR__ . '/../app/helpers/auth.php';
require_once __DIR__ . '/../app/helpers/csrf.php';

require_role('job_seeker');

$user = current_user();
$connection = db();

$errors = [];
$success = '';

/*
|--------------------------------------------------------------------------
| Configuration
|--------------------------------------------------------------------------
*/

$uploadDirectory = dirname(__DIR__) . '/storage/resumes/';
$relativeDirectory = 'storage/resumes/';

$maxFileSize = 5 * 1024 * 1024; // 5 MB

$allowedTypes = [
    'pdf' => ['application/pdf'],
    'doc' => ['application/msword', 'application/x-ole-storage'],
    'docx' => [
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'application/zip'
    ]
];

/*
|--------------------------------------------------------------------------
| Get Job Seeker ID
|--------------------------------------------------------------------------
*/

$stmt = $connection->prepare("
    SELECT id
    FROM job_seekers
    WHERE user_id = :user_id
    LIMIT 1
");

$stmt->execute([
    'user_id' => $user['id']
]);

$jobSeeker = $stmt->fetch();

if (!$jobSeeker) {
    exit('Job seeker profile not found. Please complete your profile first.');
}

$jobSeekerId = (int)$jobSeeker['id'];

/*
|--------------------------------------------------------------------------
| Create Upload Directory
|--------------------------------------------------------------------------
*/

if (!is_dir($uploadDirectory)) {
    if (!mkdir($uploadDirectory, 0750, true) && !is_dir($uploadDirectory)) {
        exit('Unable to create resume storage directory.');
    }
}

/*
|--------------------------------------------------------------------------
| Secure File Download
|--------------------------------------------------------------------------
*/

if (isset($_GET['download'])) {

    $resumeId = filter_var(
        $_GET['download'],
        FILTER_VALIDATE_INT
    );

    if (!$resumeId || $resumeId < 1) {
        http_response_code(400);
        exit('Invalid resume ID.');
    }

    $stmt = $connection->prepare("
        SELECT file_name, file_path
        FROM resumes
        WHERE id = :resume_id
          AND job_seeker_id = :job_seeker_id
        LIMIT 1
    ");

    $stmt->execute([
        'resume_id' => $resumeId,
        'job_seeker_id' => $jobSeekerId
    ]);

    $resume = $stmt->fetch();

    if (!$resume) {
        http_response_code(404);
        exit('Resume not found.');
    }

    $basePath = realpath(dirname(__DIR__) . '/storage/resumes');
    $filePath = realpath(dirname(__DIR__) . '/' . $resume['file_path']);

    if (
        !$basePath ||
        !$filePath ||
        !is_file($filePath) ||
        strpos($filePath, $basePath . DIRECTORY_SEPARATOR) !== 0
    ) {
        http_response_code(404);
        exit('Resume file is unavailable.');
    }

    $downloadName = basename($resume['file_name']);

    $extension = strtolower(pathinfo($downloadName, PATHINFO_EXTENSION));

    $mimeTypes = [
        'pdf' => 'application/pdf',
        'doc' => 'application/msword',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'
    ];

    header('Content-Type: ' . ($mimeTypes[$extension] ?? 'application/octet-stream'));
    header('Content-Disposition: attachment; filename="' . str_replace('"', '', $downloadName) . '"');
    header('Content-Length: ' . filesize($filePath));
    header('X-Content-Type-Options: nosniff');

    readfile($filePath);
    exit;
}

/*
|--------------------------------------------------------------------------
| Handle POST Actions
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!csrf_verify()) {

        $errors[] = 'Security verification failed. Please refresh the page.';
    } else {

        $action = $_POST['action'] ?? '';

        /*
        |--------------------------------------------------------------
        | Upload Resume
        |--------------------------------------------------------------
        */

        if ($action === 'upload') {

            $resumeTitle = trim($_POST['resume_title'] ?? '');

            if ($resumeTitle === '') {
                $errors[] = 'Resume title is required.';
            } elseif (strlen($resumeTitle) > 180) {
                $errors[] = 'Resume title must not exceed 180 characters.';
            }

            if (
                !isset($_FILES['resume_file']) ||
                $_FILES['resume_file']['error'] === UPLOAD_ERR_NO_FILE
            ) {
                $errors[] = 'Please select a resume file.';
            }

            if (!$errors) {

                $file = $_FILES['resume_file'];

                if ($file['error'] !== UPLOAD_ERR_OK) {

                    $errors[] = 'File upload failed. Please try again.';
                } elseif ($file['size'] > $maxFileSize || $file['size'] <= 0) {

                    $errors[] = 'File size must be greater than 0 and not exceed 5 MB.';
                } else {

                    $originalName = basename($file['name']);
                    $extension = strtolower(
                        pathinfo($originalName, PATHINFO_EXTENSION)
                    );

                    if (!isset($allowedTypes[$extension])) {

                        $errors[] = 'Only PDF, DOC and DOCX files are allowed.';
                    } else {

                        $finfo = new finfo(FILEINFO_MIME_TYPE);
                        $mimeType = $finfo->file($file['tmp_name']);

                        if (!in_array($mimeType, $allowedTypes[$extension], true)) {

                            $errors[] = 'The uploaded file type is not valid.';
                        } elseif (!is_uploaded_file($file['tmp_name'])) {

                            $errors[] = 'Invalid uploaded file.';
                        } else {

                            $storedName = bin2hex(random_bytes(20))
                                . '.' . $extension;

                            $destination = $uploadDirectory . $storedName;

                            if (move_uploaded_file($file['tmp_name'], $destination)) {

                                try {

                                    $connection->beginTransaction();

                                    $countStmt = $connection->prepare("
                                        SELECT COUNT(*)
                                        FROM resumes
                                        WHERE job_seeker_id = :job_seeker_id
                                    ");

                                    $countStmt->execute([
                                        'job_seeker_id' => $jobSeekerId
                                    ]);

                                    $isFirstResume = (int)$countStmt->fetchColumn() === 0;

                                    $insert = $connection->prepare("
                                        INSERT INTO resumes (
                                            job_seeker_id,
                                            resume_title,
                                            file_name,
                                            file_path,
                                            is_default
                                        ) VALUES (
                                            :job_seeker_id,
                                            :resume_title,
                                            :file_name,
                                            :file_path,
                                            :is_default
                                        )
                                    ");

                                    $insert->execute([
                                        'job_seeker_id' => $jobSeekerId,
                                        'resume_title' => $resumeTitle,
                                        'file_name' => $originalName,
                                        'file_path' => $relativeDirectory . $storedName,
                                        'is_default' => $isFirstResume ? 1 : 0
                                    ]);

                                    $connection->commit();

                                    redirect('job_seeker/resumes.php?uploaded=1');
                                } catch (Throwable $exception) {

                                    if ($connection->inTransaction()) {
                                        $connection->rollBack();
                                    }

                                    if (is_file($destination)) {
                                        unlink($destination);
                                    }

                                    error_log('Resume Upload Error: ' . $exception->getMessage());

                                    $errors[] = 'Unable to save resume information.';
                                }
                            } else {

                                $errors[] = 'Unable to store uploaded file.';
                            }
                        }
                    }
                }
            }
        }

        /*
        |--------------------------------------------------------------
        | Set Default Resume
        |--------------------------------------------------------------
        */ elseif ($action === 'set_default') {

            $resumeId = filter_var(
                $_POST['resume_id'] ?? null,
                FILTER_VALIDATE_INT
            );

            if (!$resumeId || $resumeId < 1) {

                $errors[] = 'Invalid resume selection.';
            } else {

                try {

                    $connection->beginTransaction();

                    $check = $connection->prepare("
                        SELECT id
                        FROM resumes
                        WHERE id = :id
                          AND job_seeker_id = :job_seeker_id
                        LIMIT 1
                    ");

                    $check->execute([
                        'id' => $resumeId,
                        'job_seeker_id' => $jobSeekerId
                    ]);

                    if (!$check->fetch()) {
                        throw new RuntimeException('Resume not found.');
                    }

                    $reset = $connection->prepare("
                        UPDATE resumes
                        SET is_default = 0
                        WHERE job_seeker_id = :job_seeker_id
                    ");

                    $reset->execute([
                        'job_seeker_id' => $jobSeekerId
                    ]);

                    $update = $connection->prepare("
                        UPDATE resumes
                        SET is_default = 1
                        WHERE id = :id
                          AND job_seeker_id = :job_seeker_id
                    ");

                    $update->execute([
                        'id' => $resumeId,
                        'job_seeker_id' => $jobSeekerId
                    ]);

                    $connection->commit();

                    redirect('job_seeker/resumes.php?default=1');
                } catch (Throwable $exception) {

                    if ($connection->inTransaction()) {
                        $connection->rollBack();
                    }

                    error_log('Set Default Resume Error: ' . $exception->getMessage());

                    $errors[] = 'Unable to update primary resume.';
                }
            }
        }

        /*
        |--------------------------------------------------------------
        | Delete Resume
        |--------------------------------------------------------------
        */ elseif ($action === 'delete') {

            $resumeId = filter_var(
                $_POST['resume_id'] ?? null,
                FILTER_VALIDATE_INT
            );

            if (!$resumeId || $resumeId < 1) {

                $errors[] = 'Invalid resume selection.';
            } else {

                try {

                    $connection->beginTransaction();

                    $check = $connection->prepare("
                        SELECT id, file_path
                        FROM resumes
                        WHERE id = :id
                          AND job_seeker_id = :job_seeker_id
                        LIMIT 1
                    ");

                    $check->execute([
                        'id' => $resumeId,
                        'job_seeker_id' => $jobSeekerId
                    ]);

                    $resume = $check->fetch();

                    if (!$resume) {
                        throw new RuntimeException('Resume not found.');
                    }

                    $delete = $connection->prepare("
                        DELETE FROM resumes
                        WHERE id = :id
                          AND job_seeker_id = :job_seeker_id
                    ");

                    $delete->execute([
                        'id' => $resumeId,
                        'job_seeker_id' => $jobSeekerId
                    ]);

                    $connection->commit();

                    // Delete physical file only after database commit.
                    $basePath = realpath($uploadDirectory);
                    $filePath = realpath(dirname(__DIR__) . '/' . $resume['file_path']);

                    if (
                        $basePath &&
                        $filePath &&
                        is_file($filePath) &&
                        strpos($filePath, $basePath . DIRECTORY_SEPARATOR) === 0
                    ) {
                        unlink($filePath);
                    }

                    // If the deleted resume was primary, select another one.
                    $remaining = $connection->prepare("
                        SELECT id
                        FROM resumes
                        WHERE job_seeker_id = :job_seeker_id
                        ORDER BY uploaded_at DESC, id DESC
                        LIMIT 1
                    ");

                    $remaining->execute([
                        'job_seeker_id' => $jobSeekerId
                    ]);

                    $nextResume = $remaining->fetch();

                    if ($nextResume) {

                        $makeDefault = $connection->prepare("
                            UPDATE resumes
                            SET is_default = 1
                            WHERE id = :id
                              AND job_seeker_id = :job_seeker_id
                        ");

                        $makeDefault->execute([
                            'id' => $nextResume['id'],
                            'job_seeker_id' => $jobSeekerId
                        ]);
                    }

                    redirect('job_seeker/resumes.php?deleted=1');
                } catch (Throwable $exception) {

                    if ($connection->inTransaction()) {
                        $connection->rollBack();
                    }

                    error_log('Delete Resume Error: ' . $exception->getMessage());

                    $errors[] = 'Unable to delete this resume.';
                }
            }
        }
    }
}

/*
|--------------------------------------------------------------------------
| Notifications
|--------------------------------------------------------------------------
*/

if (isset($_GET['uploaded'])) {
    $success = 'Your resume was uploaded successfully.';
} elseif (isset($_GET['default'])) {
    $success = 'Primary resume updated successfully.';
} elseif (isset($_GET['deleted'])) {
    $success = 'Resume deleted successfully.';
}

/*
|--------------------------------------------------------------------------
| Fetch Resume List
|--------------------------------------------------------------------------
*/

$stmt = $connection->prepare("
    SELECT
        id,
        resume_title,
        file_name,
        file_path,
        is_default,
        uploaded_at
    FROM resumes
    WHERE job_seeker_id = :job_seeker_id
    ORDER BY is_default DESC, uploaded_at DESC
");

$stmt->execute([
    'job_seeker_id' => $jobSeekerId
]);

$resumes = $stmt->fetchAll();

$pageTitle = 'My Resumes';

require_once __DIR__ . '/../includes/header.php';

?>

<style>
    .resume-page {
        background: #f5f7fb;
        min-height: 100vh;
        padding: 40px 0 65px;
    }

    .resume-container {
        width: min(1100px, 94%);
        margin: auto;
    }

    .resume-heading {
        margin-bottom: 28px;
    }

    .resume-heading h1 {
        color: #14213d;
        font-size: 30px;
        font-weight: 800;
        margin-bottom: 8px;
    }

    .resume-heading p {
        color: #64748b;
        font-size: 14px;
    }

    .resume-layout {
        display: grid;
        grid-template-columns: 340px 1fr;
        gap: 24px;
        align-items: start;
    }

    .resume-card {
        background: #fff;
        border: 1px solid #e5eaf1;
        border-radius: 16px;
        padding: 25px;
        box-shadow: 0 5px 20px rgba(15, 23, 42, .04);
    }

    .resume-card h2 {
        color: #172554;
        font-size: 19px;
        margin-bottom: 8px;
    }

    .resume-card-description {
        color: #64748b;
        font-size: 13px;
        line-height: 1.6;
        margin-bottom: 22px;
    }

    .resume-upload-icon {
        width: 65px;
        height: 65px;
        display: grid;
        place-items: center;
        border-radius: 15px;
        background: #eff6ff;
        color: #2563eb;
        font-size: 30px;
        margin-bottom: 18px;
    }

    .resume-form-group {
        margin-bottom: 17px;
    }

    .resume-form-group label {
        display: block;
        font-size: 13px;
        color: #334155;
        font-weight: 700;
        margin-bottom: 8px;
    }

    .resume-form-group input {
        width: 100%;
        box-sizing: border-box;
        padding: 12px;
        border: 1px solid #dce3ed;
        border-radius: 9px;
        font-size: 14px;
        outline: none;
    }

    .resume-form-group input:focus {
        border-color: #3b82f6;
        box-shadow: 0 0 0 3px rgba(59, 130, 246, .10);
    }

    .file-help {
        display: block;
        color: #94a3b8;
        font-size: 11px;
        margin-top: 7px;
    }

    .btn-upload {
        width: 100%;
        border: none;
        padding: 13px;
        border-radius: 9px;
        color: #fff;
        background: #1d4ed8;
        font-weight: 700;
        font-size: 14px;
        cursor: pointer;
    }

    .btn-upload:hover {
        background: #1e40af;
    }

    .resume-list-card {
        background: #fff;
        border: 1px solid #e5eaf1;
        border-radius: 16px;
        padding: 25px;
        box-shadow: 0 5px 20px rgba(15, 23, 42, .04);
    }

    .resume-list-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 12px;
        margin-bottom: 22px;
    }

    .resume-list-header h2 {
        color: #172554;
        font-size: 19px;
    }

    .resume-count {
        background: #eff6ff;
        color: #1d4ed8;
        padding: 6px 12px;
        border-radius: 20px;
        font-size: 12px;
        font-weight: 700;
    }

    .resume-item {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 15px;
        padding: 18px 0;
        border-bottom: 1px solid #edf0f5;
    }

    .resume-item:last-child {
        border-bottom: none;
    }

    .resume-info {
        display: flex;
        align-items: center;
        gap: 13px;
        min-width: 0;
    }

    .resume-file-icon {
        width: 48px;
        height: 52px;
        display: grid;
        place-items: center;
        flex-shrink: 0;
        background: #fef2f2;
        color: #dc2626;
        border-radius: 9px;
        font-size: 12px;
        font-weight: 800;
    }

    .resume-details {
        min-width: 0;
    }

    .resume-details h3 {
        font-size: 14px;
        color: #1e293b;
        margin-bottom: 6px;
        overflow-wrap: anywhere;
    }

    .resume-details p {
        font-size: 11px;
        color: #94a3b8;
        overflow-wrap: anywhere;
    }

    .primary-label {
        display: inline-block;
        margin-top: 7px;
        padding: 4px 8px;
        background: #ecfdf5;
        color: #047857;
        font-size: 10px;
        font-weight: 800;
        border-radius: 20px;
    }

    .resume-actions {
        display: flex;
        align-items: center;
        justify-content: flex-end;
        gap: 7px;
        flex-wrap: wrap;
    }

    .resume-actions form {
        margin: 0;
    }

    .action-btn {
        display: inline-block;
        border: none;
        padding: 8px 10px;
        border-radius: 7px;
        font-size: 11px;
        font-weight: 700;
        text-decoration: none;
        cursor: pointer;
    }

    .download-btn {
        background: #eff6ff;
        color: #1d4ed8;
    }

    .default-btn {
        background: #ecfdf5;
        color: #047857;
    }

    .delete-btn {
        background: #fef2f2;
        color: #dc2626;
    }

    .alert {
        padding: 14px 17px;
        border-radius: 9px;
        margin-bottom: 20px;
        font-size: 13px;
        line-height: 1.6;
    }

    .alert-success {
        background: #ecfdf5;
        border: 1px solid #a7f3d0;
        color: #047857;
    }

    .alert-error {
        background: #fef2f2;
        border: 1px solid #fecaca;
        color: #b91c1c;
    }

    .empty-resumes {
        text-align: center;
        padding: 50px 15px;
        color: #64748b;
    }

    .empty-resumes .empty-icon {
        font-size: 42px;
        margin-bottom: 12px;
    }

    .empty-resumes h3 {
        color: #334155;
        font-size: 17px;
        margin-bottom: 8px;
    }

    @media(max-width: 850px) {
        .resume-layout {
            grid-template-columns: 1fr;
        }
    }

    @media(max-width: 600px) {
        .resume-heading h1 {
            font-size: 24px;
        }

        .resume-item {
            align-items: flex-start;
            flex-direction: column;
        }

        .resume-actions {
            justify-content: flex-start;
            padding-left: 61px;
        }

        .resume-card,
        .resume-list-card {
            padding: 19px;
        }
    }
</style>

<main class="resume-page">

    <div class="resume-container">

        <div class="resume-heading">
            <h1>My Resumes</h1>
            <p>Upload and manage your professional CVs for job applications.</p>
        </div>

        <?php if ($success): ?>
            <div class="alert alert-success">
                <?= e($success) ?>
            </div>
        <?php endif; ?>

        <?php if ($errors): ?>
            <div class="alert alert-error">
                <strong>Please check:</strong>
                <ul>
                    <?php foreach ($errors as $error): ?>
                        <li><?= e($error) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <div class="resume-layout">

            <!-- UPLOAD FORM -->

            <section class="resume-card">

                <div class="resume-upload-icon">↑</div>

                <h2>Upload New Resume</h2>

                <p class="resume-card-description">
                    Upload your latest CV to make it available
                    for your job applications.
                </p>

                <form method="POST" enctype="multipart/form-data">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= e(csrf_token()) ?>">

                    <input type="hidden" name="action" value="upload">

                    <div class="resume-form-group">
                        <label for="resume_title">Resume Title *</label>

                        <input
                            type="text"
                            name="resume_title"
                            id="resume_title"
                            maxlength="180"
                            placeholder="e.g. My Software Developer CV"
                            required>
                    </div>

                    <div class="resume-form-group">
                        <label for="resume_file">Choose CV File *</label>

                        <input
                            type="file"
                            name="resume_file"
                            id="resume_file"
                            accept=".pdf,.doc,.docx"
                            required>

                        <small class="file-help">
                            PDF, DOC, DOCX — Maximum file size: 5 MB.
                        </small>
                    </div>

                    <button type="submit" class="btn-upload">
                        Upload Resume
                    </button>

                </form>

            </section>

            <!-- RESUME LIST -->

            <section class="resume-list-card">

                <div class="resume-list-header">
                    <h2>Uploaded Resumes</h2>

                    <span class="resume-count">
                        <?= count($resumes) ?> Files
                    </span>
                </div>

                <?php if (!$resumes): ?>

                    <div class="empty-resumes">
                        <div class="empty-icon">📄</div>

                        <h3>No Resumes Uploaded Yet</h3>

                        <p>
                            Upload your first CV to get started.
                        </p>
                    </div>

                <?php else: ?>

                    <?php foreach ($resumes as $resume): ?>

                        <?php
                        $extension = strtoupper(
                            pathinfo($resume['file_name'], PATHINFO_EXTENSION)
                        );

                        $uploadedDate = date(
                            'M d, Y',
                            strtotime($resume['uploaded_at'])
                        );
                        ?>

                        <article class="resume-item">

                            <div class="resume-info">

                                <div class="resume-file-icon">
                                    <?= e($extension) ?>
                                </div>

                                <div class="resume-details">

                                    <h3>
                                        <?= e($resume['resume_title']) ?>
                                    </h3>

                                    <p>
                                        <?= e($resume['file_name']) ?>
                                    </p>

                                    <p>
                                        Uploaded: <?= e($uploadedDate) ?>
                                    </p>

                                    <?php if ((int)$resume['is_default'] === 1): ?>
                                        <span class="primary-label">
                                            PRIMARY RESUME
                                        </span>
                                    <?php endif; ?>

                                </div>

                            </div>

                            <div class="resume-actions">

                                <a
                                    class="action-btn download-btn"
                                    href="<?= url('job_seeker/resumes.php?download=' . (int)$resume['id']) ?>">
                                    Download
                                </a>

                                <?php if ((int)$resume['is_default'] !== 1): ?>

                                    <form method="POST">

                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?= e(csrf_token()) ?>">

                                        <input type="hidden" name="action" value="set_default">

                                        <input
                                            type="hidden"
                                            name="resume_id"
                                            value="<?= (int)$resume['id'] ?>">

                                        <button
                                            type="submit"
                                            class="action-btn default-btn">
                                            Set Primary
                                        </button>

                                    </form>

                                <?php endif; ?>

                                <form
                                    method="POST"
                                    onsubmit="return confirm('Are you sure you want to delete this resume?');">

                                    <input
                                        type="hidden"
                                        name="csrf_token"
                                        value="<?= e(csrf_token()) ?>">

                                    <input type="hidden" name="action" value="delete">

                                    <input
                                        type="hidden"
                                        name="resume_id"
                                        value="<?= (int)$resume['id'] ?>">

                                    <button
                                        type="submit"
                                        class="action-btn delete-btn">
                                        Delete
                                    </button>

                                </form>

                            </div>

                        </article>

                    <?php endforeach; ?>

                <?php endif; ?>

            </section>

        </div>

    </div>

</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>