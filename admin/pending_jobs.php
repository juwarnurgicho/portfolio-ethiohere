<?php

require_once __DIR__ . '/../app/config/app.php';
require_once __DIR__ . '/../app/helpers/functions.php';
require_once __DIR__ . '/../app/config/session.php';
require_once __DIR__ . '/../app/config/database.php';
require_once __DIR__ . '/../app/helpers/auth.php';
require_once __DIR__ . '/../app/helpers/csrf.php';

require_role('admin');

$connection = db();

$errorMessage = '';
$successMessage = $_SESSION['admin_job_message'] ?? '';

unset($_SESSION['admin_job_message']);

$search = trim((string)($_GET['search'] ?? ''));

/*
|--------------------------------------------------------------------------
| Approve / Reject Job
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {

        http_response_code(403);
        exit('Invalid security token. Please refresh the page.');
    }

    $jobId = filter_var(
        $_POST['job_id'] ?? null,
        FILTER_VALIDATE_INT
    );

    $action = $_POST['action'] ?? '';

    if (!$jobId || !in_array($action, ['approve', 'reject'], true)) {

        $errorMessage = 'Invalid job approval request.';
    } else {

        try {

            $connection->beginTransaction();

            /*
             * Lock the job row to prevent conflicting decisions.
             */

            $jobStatement = $connection->prepare("
                SELECT
                    j.id,
                    j.title,
                    j.status,
                    e.user_id AS employer_user_id

                FROM jobs j

                INNER JOIN employers e
                    ON e.id = j.employer_id

                WHERE j.id = :job_id

                LIMIT 1

                FOR UPDATE
            ");

            $jobStatement->execute([
                'job_id' => $jobId
            ]);

            $job = $jobStatement->fetch();

            if (!$job) {

                throw new RuntimeException('Job not found.');
            }

            if ($job['status'] !== 'pending') {

                throw new RuntimeException(
                    'This job has already been reviewed.'
                );
            }

            $newStatus = $action === 'approve'
                ? 'approved'
                : 'rejected';

            /*
             * Update Job Status
             */

            $updateStatement = $connection->prepare("
                UPDATE jobs

                SET status = :status

                WHERE id = :job_id
                AND status = 'pending'
            ");

            $updateStatement->execute([
                'status' => $newStatus,
                'job_id' => $jobId
            ]);

            if ($updateStatement->rowCount() !== 1) {

                throw new RuntimeException(
                    'Job status could not be updated.'
                );
            }

            /*
             * Notify Employer
             */

            $notificationTitle = $action === 'approve'
                ? 'Job Approved'
                : 'Job Rejected';

            $notificationMessage = $action === 'approve'
                ? 'Congratulations! Your job "' . $job['title'] . '" has been approved and is now published on EthioHire.'
                : 'Your job "' . $job['title'] . '" was not approved. Please review the job information and contact support if needed.';

            $notificationStatement = $connection->prepare("
                INSERT INTO notifications
                    (user_id, title, message, is_read)

                VALUES
                    (:user_id, :title, :message, 0)
            ");

            $notificationStatement->execute([
                'user_id' => $job['employer_user_id'],
                'title' => $notificationTitle,
                'message' => $notificationMessage
            ]);

            $connection->commit();

            $_SESSION['admin_job_message'] = $action === 'approve'
                ? 'Job successfully approved. Employer has been notified.'
                : 'Job successfully rejected. Employer has been notified.';

            redirect('admin/pending_jobs.php');
        } catch (Throwable $exception) {

            if ($connection->inTransaction()) {
                $connection->rollBack();
            }

            error_log(
                'EthioHire Job Approval Error: ' .
                    $exception->getMessage()
            );

            $errorMessage = $exception instanceof RuntimeException
                ? $exception->getMessage()
                : 'Unable to process this job. Please try again.';
        }
    }
}

/*
|--------------------------------------------------------------------------
| Pending Jobs Statistics
|--------------------------------------------------------------------------
*/

$pendingCount = 0;
$approvedCount = 0;
$rejectedCount = 0;
$jobs = [];

try {

    $pendingCount = (int)$connection->query("
        SELECT COUNT(*)
        FROM jobs
        WHERE status = 'pending'
    ")->fetchColumn();

    $approvedCount = (int)$connection->query("
        SELECT COUNT(*)
        FROM jobs
        WHERE status = 'approved'
    ")->fetchColumn();

    $rejectedCount = (int)$connection->query("
        SELECT COUNT(*)
        FROM jobs
        WHERE status = 'rejected'
    ")->fetchColumn();

    /*
     * Pending Job Search
     */

    $sql = "
        SELECT
            j.id,
            j.title,
            j.description,
            j.employment_type,
            j.workplace_type,
            j.location,
            j.country,
            j.salary_min,
            j.salary_max,
            j.currency,
            j.deadline,
            j.created_at,

            u.full_name AS employer_name,
            u.email AS employer_email

        FROM jobs j

        INNER JOIN employers e
            ON e.id = j.employer_id

        INNER JOIN users u
            ON u.id = e.user_id

        WHERE j.status = 'pending'
    ";

    $params = [];

    if ($search !== '') {

        $sql .= "
            AND (
                j.title LIKE :title
                OR u.full_name LIKE :employer
                OR u.email LIKE :email
                OR j.location LIKE :location
            )
        ";

        $keyword = '%' . $search . '%';

        $params = [
            'title' => $keyword,
            'employer' => $keyword,
            'email' => $keyword,
            'location' => $keyword
        ];
    }

    $sql .= "
        ORDER BY j.created_at DESC
        LIMIT 100
    ";

    $statement = $connection->prepare($sql);
    $statement->execute($params);

    $jobs = $statement->fetchAll();
} catch (Throwable $exception) {

    error_log(
        'EthioHire Pending Jobs Error: ' .
            $exception->getMessage()
    );

    $errorMessage = 'Unable to load pending jobs. Please check your database and application logs.';
}

function adminJobText(string $value): string
{
    return ucwords(str_replace('_', ' ', $value));
}

function adminJobSalary(array $job): string
{
    if ($job['salary_min'] === null && $job['salary_max'] === null) {
        return 'Negotiable';
    }

    $currency = (string)($job['currency'] ?? 'ETB');

    $minimum = $job['salary_min'] !== null
        ? number_format((float)$job['salary_min'])
        : null;

    $maximum = $job['salary_max'] !== null
        ? number_format((float)$job['salary_max'])
        : null;

    if ($minimum !== null && $maximum !== null) {
        return $currency . ' ' . $minimum . ' - ' . $maximum;
    }

    return $currency . ' ' . ($minimum ?? $maximum);
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Pending Jobs | EthioHire Admin</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', sans-serif;
            background: #f5f7fb;
            color: #14213d;
        }

        a {
            text-decoration: none;
        }

        .sidebar {
            width: 245px;
            position: fixed;
            inset: 0 auto 0 0;
            background: #101c36;
            padding: 25px 17px;
            color: white;
            z-index: 10;
        }

        .brand {
            display: flex;
            align-items: center;
            gap: 11px;
            padding: 5px 8px 28px;
            border-bottom: 1px solid rgba(255, 255, 255, .1);
        }

        .brand-icon {
            width: 39px;
            height: 39px;
            display: grid;
            place-items: center;
            border-radius: 10px;
            background: linear-gradient(135deg, #2563eb, #6366f1);
            font-weight: 800;
            font-size: 20px;
        }

        .brand h2 {
            font-size: 19px;
        }

        .brand span {
            color: #93c5fd;
        }

        .nav-title {
            padding: 27px 10px 12px;
            font-size: 10px;
            color: #8192b0;
            font-weight: 800;
            letter-spacing: 1px;
        }

        .nav a {
            display: block;
            color: #b6c3d9;
            padding: 13px 12px;
            border-radius: 8px;
            margin-bottom: 5px;
            font-size: 12px;
            font-weight: 600;
        }

        .nav a:hover,
        .nav a.active {
            background: #1e3156;
            color: white;
        }

        .nav a.active {
            border-left: 3px solid #60a5fa;
        }

        .sidebar-bottom {
            position: absolute;
            bottom: 25px;
            left: 17px;
            right: 17px;
        }

        .sidebar-bottom a {
            display: block;
            color: #cbd5e1;
            padding: 12px;
            font-size: 12px;
        }

        .main {
            margin-left: 245px;
            min-height: 100vh;
        }

        .topbar {
            height: 75px;
            background: white;
            border-bottom: 1px solid #e8edf4;
            padding: 0 32px;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .topbar h3 {
            font-size: 16px;
        }

        .topbar p {
            color: #64748b;
            font-size: 11px;
            margin-top: 4px;
        }

        .admin-label {
            background: #eff6ff;
            color: #1d4ed8;
            padding: 9px 13px;
            border-radius: 8px;
            font-size: 11px;
            font-weight: 700;
        }

        .content {
            padding: 32px;
            max-width: 1550px;
            margin: auto;
        }

        .heading {
            margin-bottom: 25px;
        }

        .heading h1 {
            font-size: 25px;
            margin-bottom: 8px;
        }

        .heading p {
            font-size: 12px;
            color: #64748b;
        }

        .stats {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 17px;
            margin-bottom: 25px;
        }

        .stat-card {
            background: white;
            padding: 20px;
            border: 1px solid #e8edf4;
            border-radius: 12px;
        }

        .stat-card p {
            font-size: 11px;
            color: #64748b;
            font-weight: 600;
        }

        .stat-card strong {
            display: block;
            font-size: 27px;
            margin-top: 10px;
        }

        .stat-card.pending strong {
            color: #d97706;
        }

        .stat-card.approved strong {
            color: #059669;
        }

        .stat-card.rejected strong {
            color: #dc2626;
        }

        .panel {
            background: white;
            border: 1px solid #e8edf4;
            border-radius: 12px;
            padding: 22px;
            margin-bottom: 20px;
        }

        .panel h2 {
            font-size: 15px;
            margin-bottom: 17px;
        }

        .search-form {
            display: flex;
            gap: 10px;
        }

        .search-form input {
            flex: 1;
            min-width: 0;
            height: 43px;
            border: 1px solid #dbe2ec;
            border-radius: 8px;
            padding: 0 13px;
            font-family: inherit;
            font-size: 12px;
            outline: none;
        }

        .search-form input:focus {
            border-color: #2563eb;
        }

        .btn {
            border: none;
            padding: 0 18px;
            min-height: 39px;
            border-radius: 7px;
            font-size: 11px;
            font-weight: 700;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }

        .btn-primary {
            background: #2563eb;
            color: white;
        }

        .btn-reset {
            background: #f1f5f9;
            color: #475569;
        }

        .job-card {
            background: white;
            border: 1px solid #e8edf4;
            border-radius: 12px;
            padding: 23px;
            margin-bottom: 17px;
        }

        .job-top {
            display: flex;
            justify-content: space-between;
            gap: 15px;
            margin-bottom: 15px;
        }

        .job-top h3 {
            font-size: 16px;
            margin-bottom: 8px;
        }

        .employer {
            font-size: 11px;
            color: #64748b;
            line-height: 1.8;
        }

        .pending-badge {
            background: #fff7ed;
            color: #c2410c;
            padding: 7px 10px;
            border-radius: 20px;
            height: fit-content;
            font-size: 9px;
            font-weight: 800;
            white-space: nowrap;
        }

        .job-meta {
            display: flex;
            flex-wrap: wrap;
            gap: 9px;
            margin: 16px 0;
        }

        .job-meta span {
            background: #f1f5f9;
            padding: 7px 10px;
            border-radius: 6px;
            color: #475569;
            font-size: 10px;
        }

        .job-description {
            font-size: 12px;
            color: #64748b;
            line-height: 1.8;
            margin-bottom: 17px;
            overflow-wrap: anywhere;
        }

        .job-actions {
            display: flex;
            align-items: center;
            gap: 10px;
            border-top: 1px solid #edf0f5;
            padding-top: 17px;
        }

        .approve {
            background: #059669;
            color: white;
        }

        .approve:hover {
            background: #047857;
        }

        .reject {
            background: #fee2e2;
            color: #b91c1c;
        }

        .reject:hover {
            background: #fecaca;
        }

        .message {
            padding: 14px 17px;
            border-radius: 8px;
            font-size: 12px;
            margin-bottom: 20px;
        }

        .success {
            background: #ecfdf5;
            color: #047857;
        }

        .error {
            background: #fef2f2;
            color: #b91c1c;
        }

        .empty {
            text-align: center;
            padding: 55px 20px;
            color: #94a3b8;
            font-size: 13px;
        }

        .footer {
            text-align: center;
            color: #94a3b8;
            padding: 30px 0;
            font-size: 11px;
        }

        @media(max-width: 800px) {

            .sidebar {
                display: none;
            }

            .main {
                margin-left: 0;
            }

            .content {
                padding: 20px 14px;
            }

            .topbar {
                padding: 0 15px;
            }

            .stats {
                grid-template-columns: 1fr;
            }

            .job-top {
                flex-direction: column;
            }

            .search-form {
                flex-direction: column;
            }

            .search-form .btn {
                min-height: 43px;
            }

        }

        @media(max-width: 420px) {

            .job-actions {
                flex-direction: column;
                align-items: stretch;
            }

            .job-actions .btn {
                width: 100%;
            }

        }
    </style>

</head>

<body>

    <aside class="sidebar">

        <div class="brand">
            <div class="brand-icon">E</div>
            <h2>Ethio<span>Hire</span></h2>
        </div>

        <div class="nav-title">ADMINISTRATION</div>

        <nav class="nav">

            <a href="<?= url('admin_dashboard.php') ?>">
                ▦ &nbsp; Dashboard
            </a>

            <a href="<?= url('admin/users.php') ?>">
                ♙ &nbsp; Manage Users
            </a>

            <a href="<?= url('admin/employers.php') ?>">
                ▣ &nbsp; Employers
            </a>

            <a href="<?= url('admin/job_seekers.php') ?>">
                ♧ &nbsp; Job Seekers
            </a>

            <a href="<?= url('admin/pending_jobs.php') ?>" class="active">
                ▤ &nbsp; Pending Jobs
            </a>

            <a href="<?= url('admin/applications.php') ?>">
                ▧ &nbsp; Applications
            </a>

        </nav>

        <div class="sidebar-bottom">

            <a href="<?= url('index.php') ?>">
                ← &nbsp; Visit Website
            </a>

            <a href="<?= url('admin_dashboard.php') ?>">
                ← &nbsp; Dashboard
            </a>

        </div>

    </aside>

    <main class="main">

        <header class="topbar">

            <div>
                <h3>Job Approval Center</h3>
                <p>Administration / Pending Jobs</p>
            </div>

            <div class="admin-label">
                System Administrator
            </div>

        </header>

        <div class="content">

            <section class="heading">

                <h1>Job Approval Management</h1>

                <p>
                    Review employer job submissions before publishing them on EthioHire.
                </p>

            </section>

            <?php if ($successMessage !== ''): ?>

                <div class="message success">
                    <?= e((string)$successMessage) ?>
                </div>

            <?php endif; ?>

            <?php if ($errorMessage !== ''): ?>

                <div class="message error">
                    <?= e($errorMessage) ?>
                </div>

            <?php endif; ?>

            <!-- STATISTICS -->

            <section class="stats">

                <div class="stat-card pending">
                    <p>Pending Review</p>
                    <strong><?= number_format($pendingCount) ?></strong>
                </div>

                <div class="stat-card approved">
                    <p>Approved Jobs</p>
                    <strong><?= number_format($approvedCount) ?></strong>
                </div>

                <div class="stat-card rejected">
                    <p>Rejected Jobs</p>
                    <strong><?= number_format($rejectedCount) ?></strong>
                </div>

            </section>

            <!-- SEARCH -->

            <section class="panel">

                <h2>Search Pending Jobs</h2>

                <form method="GET" class="search-form">

                    <input
                        type="search"
                        name="search"
                        value="<?= e($search) ?>"
                        placeholder="Search job title, employer, email or location...">

                    <button class="btn btn-primary" type="submit">
                        Search
                    </button>

                    <a href="<?= url('admin/pending_jobs.php') ?>" class="btn btn-reset">
                        Reset
                    </a>

                </form>

            </section>

            <!-- PENDING JOBS -->

            <?php if (empty($jobs)): ?>

                <section class="panel">

                    <div class="empty">
                        <h3>No Pending Jobs</h3>

                        <p style="margin-top:10px;">
                            There are currently no jobs waiting for approval.
                        </p>
                    </div>

                </section>

            <?php else: ?>

                <?php foreach ($jobs as $job): ?>

                    <article class="job-card">

                        <div class="job-top">

                            <div>

                                <h3>
                                    <?= e((string)$job['title']) ?>
                                </h3>

                                <div class="employer">

                                    Employer:
                                    <?= e((string)$job['employer_name']) ?>

                                    <br>

                                    Email:
                                    <?= e((string)$job['employer_email']) ?>

                                </div>

                            </div>

                            <span class="pending-badge">
                                PENDING REVIEW
                            </span>

                        </div>

                        <div class="job-meta">

                            <span>
                                <?= e(adminJobText((string)$job['employment_type'])) ?>
                            </span>

                            <span>
                                <?= e(adminJobText((string)$job['workplace_type'])) ?>
                            </span>

                            <span>
                                <?= e((string)($job['location'] ?: 'Location not specified')) ?>
                            </span>

                            <span>
                                <?= e((string)($job['country'] ?: 'Ethiopia')) ?>
                            </span>

                            <span>
                                <?= e(adminJobSalary($job)) ?>
                            </span>

                        </div>

                        <p class="job-description">

                            <?= e(
                                substr(
                                    (string)$job['description'],
                                    0,
                                    350
                                )
                            ) ?>

                            <?php if (strlen((string)$job['description']) > 350): ?>
                                ...
                            <?php endif; ?>

                        </p>

                        <div class="employer">

                            Submitted:
                            <?= e(date(
                                'M d, Y',
                                strtotime((string)$job['created_at'])
                            )) ?>

                            <?php if (!empty($job['deadline'])): ?>

                                &nbsp; | &nbsp;

                                Deadline:
                                <?= e(date(
                                    'M d, Y',
                                    strtotime((string)$job['deadline'])
                                )) ?>

                            <?php endif; ?>

                        </div>

                        <div class="job-actions">

                            <form method="POST"
                                onsubmit="return confirm('Are you sure you want to APPROVE this job? It will become visible to job seekers.');">

                                <input
                                    type="hidden"
                                    name="csrf_token"
                                    value="<?= e(csrf_token()) ?>">

                                <input
                                    type="hidden"
                                    name="job_id"
                                    value="<?= (int)$job['id'] ?>">

                                <input
                                    type="hidden"
                                    name="action"
                                    value="approve">

                                <button type="submit" class="btn approve">
                                    ✓ Approve Job
                                </button>

                            </form>

                            <form method="POST"
                                onsubmit="return confirm('Are you sure you want to REJECT this job?');">

                                <input
                                    type="hidden"
                                    name="csrf_token"
                                    value="<?= e(csrf_token()) ?>">

                                <input
                                    type="hidden"
                                    name="job_id"
                                    value="<?= (int)$job['id'] ?>">

                                <input
                                    type="hidden"
                                    name="action"
                                    value="reject">

                                <button type="submit" class="btn reject">
                                    ✕ Reject Job
                                </button>

                            </form>

                        </div>

                    </article>

                <?php endforeach; ?>

            <?php endif; ?>

            <footer class="footer">
                © <?= date('Y') ?> EthioHire. All rights reserved.
            </footer>

        </div>

    </main>

</body>

</html>