<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| EthioHire - Job Application System
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/app/config/app.php';
require_once __DIR__ . '/app/helpers/functions.php';
require_once __DIR__ . '/app/config/session.php';
require_once __DIR__ . '/app/config/database.php';
require_once __DIR__ . '/app/helpers/auth.php';
require_once __DIR__ . '/app/helpers/csrf.php';
require_once __DIR__ . '/app/models/Job.php';

/*
|--------------------------------------------------------------------------
| Authentication
|--------------------------------------------------------------------------
*/

require_role('job_seeker');

$user = current_user();
$userId = (int) $user['id'];

$db = db();

$jobModel = new Job($db);

/*
|--------------------------------------------------------------------------
| Get Job ID
|--------------------------------------------------------------------------
*/

$jobId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $jobId = filter_input(INPUT_POST, 'job_id', FILTER_VALIDATE_INT);
}

if (!$jobId || $jobId <= 0) {
    http_response_code(400);
    exit('Invalid Job ID.');
}

/*
|--------------------------------------------------------------------------
| Get Job Seeker ID
|--------------------------------------------------------------------------
*/

$stmt = $db->prepare("
    SELECT id
    FROM job_seekers
    WHERE user_id = :user_id
    LIMIT 1
");

$stmt->execute([
    'user_id' => $userId
]);

$jobSeekerId = $stmt->fetchColumn();

if ($jobSeekerId === false) {
    http_response_code(403);
    exit('Job Seeker Profile Not Found.');
}

$jobSeekerId = (int) $jobSeekerId;

/*
|--------------------------------------------------------------------------
| Find Approved Job
|--------------------------------------------------------------------------
*/

$job = $jobModel->findApprovedJob((int) $jobId);

if (!$job) {
    http_response_code(404);
    exit('This job is unavailable or has expired.');
}

/*
|--------------------------------------------------------------------------
| Load Job Seeker Resumes
|--------------------------------------------------------------------------
*/

$stmt = $db->prepare("
    SELECT
        id,
        resume_title,
        file_name,
        is_default
    FROM resumes
    WHERE job_seeker_id = :job_seeker_id
    ORDER BY is_default DESC, uploaded_at DESC
");

$stmt->execute([
    'job_seeker_id' => $jobSeekerId
]);

$resumes = $stmt->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| Application Messages
|--------------------------------------------------------------------------
*/

$errors = [];
$successMessage = '';

/*
|--------------------------------------------------------------------------
| Handle Application Submission
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    /*
    |--------------------------------------------------------------------------
    | Verify CSRF
    |--------------------------------------------------------------------------
    */

    if (!csrf_verify()) {
        $errors[] = 'Your session has expired. Please refresh the page and try again.';
    }

    /*
    |--------------------------------------------------------------------------
    | Validate Resume
    |--------------------------------------------------------------------------
    */

    $resumeId = filter_input(
        INPUT_POST,
        'resume_id',
        FILTER_VALIDATE_INT
    );

    if (!$resumeId || $resumeId <= 0) {
        $errors[] = 'Please select a valid resume.';
    }

    /*
    |--------------------------------------------------------------------------
    | Validate Cover Letter
    |--------------------------------------------------------------------------
    */

    $coverLetter = trim($_POST['cover_letter'] ?? '');

    if (strlen($coverLetter) > 10000) {
        $errors[] = 'Cover letter must not exceed 10,000 characters.';
    }

    /*
    |--------------------------------------------------------------------------
    | Verify Resume Ownership
    |--------------------------------------------------------------------------
    */

    $selectedResume = null;

    if ($resumeId && $resumeId > 0) {

        $stmt = $db->prepare("
            SELECT id, resume_title, file_path
            FROM resumes
            WHERE id = :resume_id
              AND job_seeker_id = :job_seeker_id
            LIMIT 1
        ");

        $stmt->execute([
            'resume_id' => $resumeId,
            'job_seeker_id' => $jobSeekerId
        ]);

        $selectedResume = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$selectedResume) {
            $errors[] = 'The selected resume does not belong to your account.';
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Check Existing Application
    |--------------------------------------------------------------------------
    */

    if (empty($errors)) {

        $stmt = $db->prepare("
            SELECT id
            FROM applications
            WHERE job_id = :job_id
              AND job_seeker_id = :job_seeker_id
            LIMIT 1
        ");

        $stmt->execute([
            'job_id' => $jobId,
            'job_seeker_id' => $jobSeekerId
        ]);

        if ($stmt->fetchColumn()) {
            $errors[] = 'You have already applied for this job.';
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Save Application
    |--------------------------------------------------------------------------
    */

    if (empty($errors)) {

        try {

            $stmt = $db->prepare("
                INSERT INTO applications (
                    job_id,
                    job_seeker_id,
                    resume_id,
                    cover_letter,
                    status
                ) VALUES (
                    :job_id,
                    :job_seeker_id,
                    :resume_id,
                    :cover_letter,
                    'pending'
                )
            ");

            $stmt->execute([
                'job_id' => $jobId,
                'job_seeker_id' => $jobSeekerId,
                'resume_id' => $resumeId,
                'cover_letter' => $coverLetter !== ''
                    ? $coverLetter
                    : null
            ]);

            $successMessage = 'Your application has been submitted successfully!';

            // Refresh resume list after successful submission.
            $stmt = $db->prepare("
                SELECT
                    id,
                    resume_title,
                    file_name,
                    is_default
                FROM resumes
                WHERE job_seeker_id = :job_seeker_id
                ORDER BY is_default DESC, uploaded_at DESC
            ");

            $stmt->execute([
                'job_seeker_id' => $jobSeekerId
            ]);

            $resumes = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $exception) {

            if ($exception->getCode() === '23000') {
                $errors[] = 'You have already applied for this job.';
            } else {
                error_log(
                    'EthioHire Application Error: ' .
                        $exception->getMessage()
                );

                $errors[] = 'Something went wrong. Please try again later.';
            }
        }
    }
}

/*
|--------------------------------------------------------------------------
| Page Title
|--------------------------------------------------------------------------
*/

$pageTitle = 'Apply for Job | EthioHire';

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
        content="width=device-width, initial-scale=1.0">

    <title><?= e($pageTitle) ?></title>

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: Arial, Helvetica, sans-serif;
            background: #f4f7fb;
            color: #1e293b;
            line-height: 1.6;
        }

        .page-header {
            background: #ffffff;
            border-bottom: 1px solid #e2e8f0;
            padding: 20px 7%;
        }

        .brand {
            color: #2563eb;
            font-size: 25px;
            font-weight: 800;
            text-decoration: none;
        }

        .page-container {
            max-width: 1050px;
            margin: 45px auto;
            padding: 0 20px;
        }

        .page-heading {
            margin-bottom: 25px;
        }

        .page-heading h1 {
            font-size: 30px;
            color: #0f172a;
            margin-bottom: 8px;
        }

        .page-heading p {
            color: #64748b;
        }

        .application-grid {
            display: grid;
            grid-template-columns: 1.5fr 1fr;
            gap: 25px;
            align-items: start;
        }

        .application-card,
        .job-card {
            background: #ffffff;
            padding: 30px;
            border-radius: 14px;
            border: 1px solid #e2e8f0;
            box-shadow: 0 5px 20px rgba(15, 23, 42, 0.04);
        }

        .card-title {
            font-size: 20px;
            font-weight: 700;
            margin-bottom: 22px;
            color: #0f172a;
        }

        .form-group {
            margin-bottom: 22px;
        }

        .form-group label {
            display: block;
            font-weight: 600;
            margin-bottom: 9px;
            color: #334155;
        }

        .form-control {
            width: 100%;
            padding: 13px 14px;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            font-size: 15px;
            background: #ffffff;
            outline: none;
        }

        .form-control:focus {
            border-color: #2563eb;
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12);
        }

        textarea.form-control {
            resize: vertical;
            min-height: 180px;
        }

        .help-text {
            font-size: 13px;
            color: #64748b;
            margin-top: 7px;
        }

        .submit-button {
            display: inline-block;
            width: 100%;
            padding: 15px;
            border: none;
            border-radius: 9px;
            background: #2563eb;
            color: #ffffff;
            font-size: 16px;
            font-weight: 700;
            cursor: pointer;
            transition: 0.2s;
        }

        .submit-button:hover {
            background: #1d4ed8;
        }

        .submit-button:disabled {
            background: #94a3b8;
            cursor: not-allowed;
        }

        .job-card h2 {
            font-size: 21px;
            margin-bottom: 12px;
            color: #0f172a;
        }

        .company-name {
            color: #2563eb;
            font-weight: 600;
            margin-bottom: 18px;
        }

        .job-info {
            padding: 12px 0;
            border-bottom: 1px solid #e2e8f0;
            color: #475569;
            font-size: 14px;
        }

        .job-info strong {
            display: block;
            color: #334155;
            margin-bottom: 3px;
        }

        .alert {
            padding: 15px 18px;
            border-radius: 9px;
            margin-bottom: 22px;
            font-size: 14px;
        }

        .alert-success {
            background: #dcfce7;
            color: #166534;
            border: 1px solid #86efac;
        }

        .alert-error {
            background: #fee2e2;
            color: #991b1b;
            border: 1px solid #fecaca;
        }

        .alert ul {
            padding-left: 20px;
        }

        .back-link {
            display: inline-block;
            margin-top: 22px;
            color: #2563eb;
            text-decoration: none;
            font-weight: 600;
        }

        .back-link:hover {
            text-decoration: underline;
        }

        .no-resume {
            padding: 18px;
            background: #fff7ed;
            border: 1px solid #fed7aa;
            border-radius: 9px;
            color: #9a3412;
            margin-bottom: 20px;
        }

        @media (max-width: 750px) {

            .application-grid {
                grid-template-columns: 1fr;
            }

            .page-container {
                margin: 25px auto;
            }

            .application-card,
            .job-card {
                padding: 22px;
            }

            .page-heading h1 {
                font-size: 25px;
            }

        }
    </style>

</head>

<body>

    <header class="page-header">

        <a href="<?= e(url('index.php')) ?>" class="brand">
            EthioHire
        </a>

    </header>

    <main class="page-container">

        <div class="page-heading">

            <h1>Apply for This Job</h1>

            <p>
                Complete your application and take the next step
                toward your career.
            </p>

        </div>

        <?php if ($successMessage !== ''): ?>

            <div class="alert alert-success">
                <?= e($successMessage) ?>
                <br><br>
                Your application status is currently <strong>Pending</strong>.
            </div>

            <a href="<?= e(url('job_seeker_dashboard.php')) ?>"
                class="back-link">
                Go to My Dashboard →
            </a>

        <?php else: ?>

            <?php if (!empty($errors)): ?>

                <div class="alert alert-error">

                    <strong>Please check the following:</strong>

                    <ul>
                        <?php foreach ($errors as $error): ?>
                            <li><?= e($error) ?></li>
                        <?php endforeach; ?>
                    </ul>

                </div>

            <?php endif; ?>

            <div class="application-grid">

                <section class="application-card">

                    <h2 class="card-title">
                        Application Form
                    </h2>

                    <?php if (empty($resumes)): ?>

                        <div class="no-resume">

                            <strong>No Resume Found</strong>

                            <p>
                                You must upload a resume before applying
                                for this job.
                            </p>

                        </div>

                        <p>
                            Please upload your CV through your Job Seeker
                            profile, then return to this page.
                        </p>

                        <a href="<?= e(url('job_seeker_dashboard.php')) ?>"
                            class="back-link">
                            Return to Dashboard →
                        </a>

                    <?php else: ?>

                        <form method="POST"
                            action="<?= e(url('apply.php?id=' . $jobId)) ?>">

                            <input type="hidden"
                                name="csrf_token"
                                value="<?= e(csrf_token()) ?>">

                            <input type="hidden"
                                name="job_id"
                                value="<?= (int) $jobId ?>">

                            <div class="form-group">

                                <label for="resume_id">
                                    Select Your Resume / CV *
                                </label>

                                <select name="resume_id"
                                    id="resume_id"
                                    class="form-control"
                                    required>

                                    <option value="">
                                        -- Select Resume --
                                    </option>

                                    <?php foreach ($resumes as $resume): ?>

                                        <option
                                            value="<?= (int) $resume['id'] ?>"
                                            <?= (
                                                isset($_POST['resume_id']) &&
                                                (int) $_POST['resume_id'] === (int) $resume['id']
                                            ) || (
                                                !isset($_POST['resume_id']) &&
                                                (int) $resume['is_default'] === 1
                                            ) ? 'selected' : '' ?>>

                                            <?= e($resume['resume_title']) ?>

                                            <?= (int) $resume['is_default'] === 1
                                                ? ' (Default)'
                                                : '' ?>

                                        </option>

                                    <?php endforeach; ?>

                                </select>

                                <p class="help-text">
                                    Choose the CV you want the employer to review.
                                </p>

                            </div>

                            <div class="form-group">

                                <label for="cover_letter">
                                    Cover Letter
                                </label>

                                <textarea
                                    name="cover_letter"
                                    id="cover_letter"
                                    class="form-control"
                                    maxlength="10000"
                                    placeholder="Introduce yourself and explain why you are suitable for this position..."><?= e($_POST['cover_letter'] ?? '') ?></textarea>

                                <p class="help-text">
                                    Explain your skills, experience and interest
                                    in this position.
                                </p>

                            </div>

                            <button type="submit"
                                class="submit-button">

                                Submit Application

                            </button>

                        </form>

                    <?php endif; ?>

                </section>

                <aside class="job-card">

                    <h2><?= e($job['title'] ?? 'Job Position') ?></h2>

                    <p class="company-name">
                        <?= e($job['company_name'] ?? 'Company') ?>
                    </p>

                    <div class="job-info">

                        <strong>Location</strong>

                        <?= e($job['location'] ?? 'Not specified') ?>,
                        <?= e($job['country'] ?? '') ?>

                    </div>

                    <div class="job-info">

                        <strong>Employment Type</strong>

                        <?= e($job['employment_type'] ?? 'Not specified') ?>

                    </div>

                    <div class="job-info">

                        <strong>Workplace Type</strong>

                        <?= e($job['workplace_type'] ?? 'Not specified') ?>

                    </div>

                    <div class="job-info">

                        <strong>Category</strong>

                        <?= e($job['category_name'] ?? 'Not specified') ?>

                    </div>

                    <div class="job-info">

                        <strong>Application Deadline</strong>

                        <?= !empty($job['deadline'])
                            ? e($job['deadline'])
                            : 'Not specified' ?>

                    </div>

                    <a href="<?= e(url('job_details.php?id=' . $jobId)) ?>"
                        class="back-link">

                        ← Back to Job Details

                    </a>

                </aside>

            </div>

        <?php endif; ?>

    </main>

</body>

</html>