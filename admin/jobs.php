<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/config/app.php';
require_once __DIR__ . '/../app/helpers/functions.php';
require_once __DIR__ . '/../app/config/session.php';
require_once __DIR__ . '/../app/config/database.php';
require_once __DIR__ . '/../app/helpers/auth.php';
require_once __DIR__ . '/../app/helpers/csrf.php';

require_role('admin');

$admin = current_user();
$connection = db();

$pageTitle = 'Job Management';

$jobs = [];
$errorMessage = '';
$successMessage = '';

/*
|--------------------------------------------------------------------------
| Handle Approve / Reject Actions
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = (string)($_POST['csrf_token'] ?? '');
    $jobId = filter_input(INPUT_POST, 'job_id', FILTER_VALIDATE_INT);
    $action = (string)($_POST['action'] ?? '');

    if (
        $token === '' ||
        !hash_equals(csrf_token(), $token)
    ) {
        $errorMessage = 'Invalid security token. Please refresh the page.';
    } elseif (!$jobId || !in_array($action, ['approve', 'reject'], true)) {
        $errorMessage = 'Invalid job action.';
    } else {

        try {

            $connection->beginTransaction();

            /*
             * Get job and employer account.
             */
            $jobQuery = $connection->prepare("
                SELECT
                    j.id,
                    j.title,
                    j.status,
                    e.user_id
                FROM jobs j
                INNER JOIN employers e
                    ON e.id = j.employer_id
                WHERE j.id = :job_id
                LIMIT 1
                FOR UPDATE
            ");

            $jobQuery->execute([
                'job_id' => $jobId
            ]);

            $job = $jobQuery->fetch();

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
             * Update job status.
             */
            $updateQuery = $connection->prepare("
                UPDATE jobs
                SET status = :status
                WHERE id = :job_id
                  AND status = 'pending'
            ");

            $updateQuery->execute([
                'status' => $newStatus,
                'job_id' => $jobId
            ]);

            if ($updateQuery->rowCount() !== 1) {

                throw new RuntimeException(
                    'Unable to update this job. Please try again.'
                );
            }

            /*
             * Notify the employer.
             */
            $notificationTitle = $action === 'approve'
                ? 'Your job has been approved'
                : 'Your job has been rejected';

            $notificationMessage = $action === 'approve'
                ? 'Congratulations! Your job "' . $job['title'] .
                '" has been approved and is now available to job seekers.'
                : 'Your job "' . $job['title'] .
                '" was not approved. Please review the job details and contact support if necessary.';

            $notificationQuery = $connection->prepare("
                INSERT INTO notifications (
                    user_id,
                    title,
                    message,
                    is_read,
                    created_at
                )
                VALUES (
                    :user_id,
                    :title,
                    :message,
                    0,
                    CURRENT_TIMESTAMP
                )
            ");

            $notificationQuery->execute([
                'user_id' => $job['user_id'],
                'title' => $notificationTitle,
                'message' => $notificationMessage
            ]);

            $connection->commit();

            $result = $action === 'approve'
                ? 'approved'
                : 'rejected';

            redirect('admin/jobs.php?result=' . $result);
        } catch (Throwable $exception) {

            if ($connection->inTransaction()) {
                $connection->rollBack();
            }

            error_log(
                'Admin Job Moderation Error: ' .
                    $exception->getMessage()
            );

            $errorMessage = $exception instanceof RuntimeException
                ? $exception->getMessage()
                : 'Something went wrong while reviewing this job.';
        }
    }
}

/*
|--------------------------------------------------------------------------
| Display Result Messages
|--------------------------------------------------------------------------
*/

$result = (string)($_GET['result'] ?? '');

if ($result === 'approved') {
    $successMessage = 'Job approved successfully. The employer has been notified.';
} elseif ($result === 'rejected') {
    $successMessage = 'Job rejected successfully. The employer has been notified.';
}

/*
|--------------------------------------------------------------------------
| Job Status Filter
|--------------------------------------------------------------------------
*/

$allowedStatuses = [
    'all',
    'pending',
    'approved',
    'rejected',
    'closed'
];

$filter = (string)($_GET['status'] ?? 'pending');

if (!in_array($filter, $allowedStatuses, true)) {
    $filter = 'pending';
}

/*
|--------------------------------------------------------------------------
| Fetch Jobs
|--------------------------------------------------------------------------
*/

try {

    $sql = "
        SELECT
            j.id,
            j.title,
            j.description,
            j.location,
            j.country,
            j.employment_type,
            j.workplace_type,
            j.salary_min,
            j.salary_max,
            j.currency,
            j.deadline,
            j.status,
            j.created_at,
            u.full_name AS employer_name,
            u.email AS employer_email
        FROM jobs j
        INNER JOIN employers e
            ON e.id = j.employer_id
        INNER JOIN users u
            ON u.id = e.user_id
    ";

    if ($filter !== 'all') {
        $sql .= " WHERE j.status = :status ";
    }

    $sql .= " ORDER BY
        CASE WHEN j.status = 'pending' THEN 0 ELSE 1 END,
        j.created_at DESC
    ";

    $jobQuery = $connection->prepare($sql);

    if ($filter !== 'all') {
        $jobQuery->execute([
            'status' => $filter
        ]);
    } else {
        $jobQuery->execute();
    }

    $jobs = $jobQuery->fetchAll();
} catch (Throwable $exception) {

    error_log('Admin Jobs List Error: ' . $exception->getMessage());

    $errorMessage = 'Unable to load job listings. Please check the application logs.';
}

/*
|--------------------------------------------------------------------------
| Job Status Counts
|--------------------------------------------------------------------------
*/

$statusCounts = [
    'pending' => 0,
    'approved' => 0,
    'rejected' => 0,
    'closed' => 0
];

try {

    $countQuery = $connection->query("
        SELECT status, COUNT(*) AS total
        FROM jobs
        GROUP BY status
    ");

    foreach ($countQuery->fetchAll() as $row) {

        if (array_key_exists($row['status'], $statusCounts)) {
            $statusCounts[$row['status']] = (int)$row['total'];
        }
    }
} catch (Throwable $exception) {

    error_log('Admin Job Counts Error: ' . $exception->getMessage());
}

/*
|--------------------------------------------------------------------------
| Display Helpers
|--------------------------------------------------------------------------
*/

function adminJobStatusClass(string $status): string
{
    return match ($status) {
        'pending' => 'pending',
        'approved' => 'approved',
        'rejected' => 'rejected',
        'closed' => 'closed',
        default => 'closed'
    };
}

function adminJobStatusLabel(string $status): string
{
    return ucfirst(str_replace('_', ' ', $status));
}

function adminJobTypeLabel(?string $type): string
{
    if (!$type) {
        return 'Not specified';
    }

    return ucfirst(str_replace('_', ' ', $type));
}

function adminJobSalary(array $job): string
{
    if ($job['salary_min'] === null && $job['salary_max'] === null) {
        return 'Negotiable';
    }

    $currency = $job['currency'] ?: 'ETB';

    $minimum = $job['salary_min'] !== null
        ? number_format((float)$job['salary_min'])
        : '';

    $maximum = $job['salary_max'] !== null
        ? number_format((float)$job['salary_max'])
        : '';

    if ($minimum !== '' && $maximum !== '') {
        return $currency . ' ' . $minimum . ' - ' . $maximum;
    }

    if ($minimum !== '') {
        return 'From ' . $currency . ' ' . $minimum;
    }

    return 'Up to ' . $currency . ' ' . $maximum;
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title><?= e($pageTitle) ?> | <?= e(APP_NAME) ?></title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link
        href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap"
        rel="stylesheet">

    <style>
        :root {
            --primary: #2563eb;
            --primary-dark: #1d4ed8;
            --sidebar: #101c36;
            --background: #f5f7fb;
            --text: #172554;
            --muted: #64748b;
            --border: #e8edf4;
            --white: #ffffff;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', sans-serif;
            background: var(--background);
            color: var(--text);
        }

        a {
            text-decoration: none;
        }

        .layout {
            min-height: 100vh;
        }

        .sidebar {
            width: 255px;
            background: var(--sidebar);
            color: white;
            position: fixed;
            inset: 0 auto 0 0;
            padding: 24px 17px;
            display: flex;
            flex-direction: column;
            z-index: 1000;
            overflow-y: auto;
        }

        .brand {
            display: flex;
            align-items: center;
            gap: 11px;
            padding: 4px 9px 28px;
            border-bottom: 1px solid rgba(255, 255, 255, .1);
        }

        .brand-logo {
            width: 39px;
            height: 39px;
            border-radius: 11px;
            background: linear-gradient(135deg, #3b82f6, #6366f1);
            display: grid;
            place-items: center;
            font-size: 19px;
            font-weight: 800;
        }

        .brand h2 {
            font-size: 19px;
            font-weight: 800;
        }

        .brand span {
            color: #93c5fd;
        }

        .menu-label {
            padding: 26px 10px 12px;
            color: #8192b0;
            font-size: 10px;
            font-weight: 800;
            letter-spacing: 1.5px;
        }

        .nav {
            display: flex;
            flex-direction: column;
            gap: 5px;
        }

        .nav a {
            display: flex;
            align-items: center;
            gap: 13px;
            color: #b6c3d9;
            font-size: 13px;
            font-weight: 600;
            padding: 13px 12px;
            border-radius: 9px;
            transition: .2s;
        }

        .nav a:hover,
        .nav a.active {
            background: #1e3156;
            color: white;
        }

        .nav a.active {
            border-left: 3px solid #60a5fa;
        }

        .nav-icon {
            width: 21px;
            text-align: center;
            font-size: 17px;
        }

        .sidebar-bottom {
            margin-top: auto;
            padding-top: 20px;
            border-top: 1px solid rgba(255, 255, 255, .1);
        }

        .profile-mini {
            display: flex;
            align-items: center;
            gap: 11px;
            padding: 12px 5px;
        }

        .avatar {
            width: 38px;
            height: 38px;
            border-radius: 50%;
            background: #2563eb;
            display: grid;
            place-items: center;
            color: white;
            font-weight: 800;
        }

        .profile-mini strong {
            display: block;
            font-size: 12px;
            color: white;
        }

        .profile-mini span {
            font-size: 10px;
            color: #94a3b8;
        }

        .logout-form {
            margin-top: 8px;
        }

        .logout-button {
            width: 100%;
            padding: 12px;
            border: 1px solid rgba(255, 255, 255, .12);
            background: transparent;
            color: #fca5a5;
            border-radius: 8px;
            font-weight: 700;
            cursor: pointer;
            text-align: left;
        }

        .main {
            margin-left: 255px;
            min-height: 100vh;
        }

        .topbar {
            height: 76px;
            background: white;
            border-bottom: 1px solid var(--border);
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0 34px;
            position: sticky;
            top: 0;
            z-index: 100;
        }

        .topbar h3 {
            font-size: 17px;
        }

        .topbar p {
            font-size: 11px;
            color: var(--muted);
            margin-top: 4px;
        }

        .topbar-right {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .topbar-right strong {
            font-size: 12px;
        }

        .top-avatar {
            width: 39px;
            height: 39px;
            border-radius: 50%;
            background: #dbeafe;
            color: #1d4ed8;
            display: grid;
            place-items: center;
            font-weight: 800;
        }

        .mobile-menu {
            display: none;
            border: 0;
            background: transparent;
            font-size: 25px;
            cursor: pointer;
            margin-right: 10px;
        }

        .content {
            max-width: 1500px;
            padding: 30px 34px 50px;
            margin: auto;
        }

        .welcome {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            margin-bottom: 27px;
        }

        .welcome h1 {
            font-size: 25px;
            font-weight: 800;
            margin-bottom: 8px;
        }

        .welcome p {
            font-size: 13px;
            color: var(--muted);
        }

        .date {
            background: white;
            border: 1px solid var(--border);
            padding: 12px 16px;
            border-radius: 9px;
            font-size: 12px;
            white-space: nowrap;
        }

        .alert {
            padding: 14px 16px;
            border-radius: 9px;
            margin-bottom: 20px;
            font-size: 13px;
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

        .stats {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 16px;
            margin-bottom: 25px;
        }

        .stat-card {
            background: white;
            border: 1px solid var(--border);
            border-radius: 12px;
            padding: 20px;
        }

        .stat-card span {
            display: block;
            color: var(--muted);
            font-size: 11px;
            font-weight: 600;
            margin-bottom: 12px;
        }

        .stat-card strong {
            font-size: 27px;
            font-weight: 800;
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

        .stat-card.closed strong {
            color: #64748b;
        }

        .panel {
            background: white;
            border: 1px solid var(--border);
            border-radius: 13px;
            padding: 23px;
        }

        .panel-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            margin-bottom: 20px;
        }

        .panel-heading h2 {
            font-size: 17px;
        }

        .panel-heading p {
            font-size: 11px;
            color: var(--muted);
            margin-top: 5px;
        }

        .filters {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
            margin-bottom: 22px;
        }

        .filter-link {
            padding: 9px 14px;
            border-radius: 8px;
            border: 1px solid var(--border);
            color: #64748b;
            font-size: 11px;
            font-weight: 700;
        }

        .filter-link.active {
            background: #eff6ff;
            color: #1d4ed8;
            border-color: #bfdbfe;
        }

        .job-list {
            display: flex;
            flex-direction: column;
            gap: 15px;
        }

        .job-card {
            border: 1px solid var(--border);
            border-radius: 12px;
            padding: 20px;
            transition: .2s;
        }

        .job-card:hover {
            border-color: #bfdbfe;
            box-shadow: 0 5px 18px rgba(15, 23, 42, .04);
        }

        .job-top {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 15px;
        }

        .job-title {
            font-size: 17px;
            font-weight: 800;
            color: #172554;
            margin-bottom: 8px;
        }

        .employer-info {
            color: #64748b;
            font-size: 12px;
            line-height: 1.8;
        }

        .status {
            display: inline-block;
            padding: 6px 10px;
            border-radius: 20px;
            font-size: 10px;
            font-weight: 800;
            white-space: nowrap;
        }

        .status.pending {
            background: #fff7ed;
            color: #c2410c;
        }

        .status.approved {
            background: #ecfdf5;
            color: #047857;
        }

        .status.rejected {
            background: #fef2f2;
            color: #b91c1c;
        }

        .status.closed {
            background: #f1f5f9;
            color: #475569;
        }

        .job-meta {
            display: flex;
            flex-wrap: wrap;
            gap: 9px;
            margin: 15px 0;
        }

        .meta-item {
            padding: 7px 10px;
            border-radius: 7px;
            background: #f8fafc;
            color: #475569;
            font-size: 11px;
        }

        .job-description {
            color: #64748b;
            font-size: 12px;
            line-height: 1.7;
            margin-bottom: 15px;
            overflow-wrap: anywhere;
        }

        .job-footer {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            border-top: 1px solid #edf0f5;
            padding-top: 15px;
        }

        .job-date {
            font-size: 10px;
            color: #94a3b8;
        }

        .actions {
            display: flex;
            gap: 9px;
        }

        .action-form {
            display: inline;
        }

        .action-button {
            border: 0;
            border-radius: 7px;
            padding: 10px 15px;
            font-size: 11px;
            font-weight: 800;
            cursor: pointer;
            transition: .2s;
        }

        .approve-button {
            background: #059669;
            color: white;
        }

        .approve-button:hover {
            background: #047857;
        }

        .reject-button {
            background: #fee2e2;
            color: #b91c1c;
        }

        .reject-button:hover {
            background: #fecaca;
        }

        .empty {
            padding: 55px 15px;
            text-align: center;
            color: #94a3b8;
            font-size: 13px;
        }

        .empty strong {
            display: block;
            font-size: 16px;
            color: #475569;
            margin-bottom: 8px;
        }

        .footer {
            text-align: center;
            color: #94a3b8;
            font-size: 11px;
            padding-top: 30px;
        }

        @media(max-width:1100px) {
            .stats {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media(max-width:760px) {
            .sidebar {
                transform: translateX(-100%);
                transition: .25s;
            }

            .sidebar.open {
                transform: translateX(0);
            }

            .main {
                margin-left: 0;
            }

            .mobile-menu {
                display: inline-block;
            }

            .topbar {
                padding: 0 17px;
            }

            .content {
                padding: 23px 16px 35px;
            }

            .welcome {
                align-items: flex-start;
                flex-direction: column;
            }

            .job-footer {
                align-items: flex-start;
                flex-direction: column;
            }
        }

        @media(max-width:480px) {
            .stats {
                gap: 10px;
            }

            .stat-card {
                padding: 14px;
            }

            .stat-card strong {
                font-size: 23px;
            }

            .topbar-right strong {
                display: none;
            }

            .job-top {
                flex-direction: column;
            }

            .actions {
                width: 100%;
            }

            .action-form {
                flex: 1;
            }

            .action-button {
                width: 100%;
            }

            .panel {
                padding: 15px;
            }
        }
    </style>

</head>

<body>

    <div class="layout">

        <aside class="sidebar" id="sidebar">

            <div class="brand">
                <div class="brand-logo">E</div>
                <h2>Ethio<span>Hire</span></h2>
            </div>

            <div class="menu-label">MAIN MENU</div>

            <nav class="nav">

                <a href="<?= url('admin_dashboard.php') ?>">
                    <span class="nav-icon">▦</span>
                    Dashboard
                </a>

                <a href="<?= url('admin/users.php') ?>">
                    <span class="nav-icon">♙</span>
                    Manage Users
                </a>

                <a href="<?= url('admin/employers.php') ?>">
                    <span class="nav-icon">▣</span>
                    Employers
                </a>

                <a href="<?= url('admin/job_seekers.php') ?>">
                    <span class="nav-icon">♧</span>
                    Job Seekers
                </a>

                <a href="<?= url('admin/jobs.php') ?>" class="active">
                    <span class="nav-icon">▤</span>
                    Job Management
                </a>

                <a href="<?= url('admin/applications.php') ?>">
                    <span class="nav-icon">▧</span>
                    Applications
                </a>

            </nav>

            <div class="menu-label">SYSTEM</div>

            <nav class="nav">
                <a href="<?= url('index.php') ?>">
                    <span class="nav-icon">⌂</span>
                    Visit Website
                </a>
            </nav>

            <div class="sidebar-bottom">

                <div class="profile-mini">

                    <div class="avatar">
                        <?= e(strtoupper(substr((string)($admin['name'] ?? 'A'), 0, 1))) ?>
                    </div>

                    <div>
                        <strong><?= e($admin['name'] ?? 'Administrator') ?></strong>
                        <span>System Administrator</span>
                    </div>

                </div>

                <form
                    method="POST"
                    action="<?= url('logout.php') ?>"
                    class="logout-form">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= e(csrf_token()) ?>">

                    <button type="submit" class="logout-button">
                        ↪ &nbsp; Sign Out
                    </button>

                </form>

            </div>

        </aside>

        <div class="main">

            <header class="topbar">

                <div style="display:flex;align-items:center;">

                    <button
                        type="button"
                        class="mobile-menu"
                        id="menuToggle"
                        aria-label="Open navigation">
                        ☰
                    </button>

                    <div>
                        <h3>Job Management</h3>
                        <p>Review and manage employer job submissions</p>
                    </div>

                </div>

                <div class="topbar-right">

                    <strong><?= e($admin['name'] ?? 'Administrator') ?></strong>

                    <div class="top-avatar">
                        <?= e(strtoupper(substr((string)($admin['name'] ?? 'A'), 0, 1))) ?>
                    </div>

                </div>

            </header>

            <main class="content">

                <section class="welcome">

                    <div>
                        <h1>Job Moderation Center</h1>
                        <p>Review employer submissions before they appear to job seekers.</p>
                    </div>

                    <div class="date">
                        <?= date('l, F j, Y') ?>
                    </div>

                </section>

                <?php if ($successMessage): ?>
                    <div class="alert alert-success">
                        <?= e($successMessage) ?>
                    </div>
                <?php endif; ?>

                <?php if ($errorMessage): ?>
                    <div class="alert alert-error">
                        <?= e($errorMessage) ?>
                    </div>
                <?php endif; ?>

                <section class="stats">

                    <div class="stat-card pending">
                        <span>Pending Review</span>
                        <strong><?= number_format($statusCounts['pending']) ?></strong>
                    </div>

                    <div class="stat-card approved">
                        <span>Approved Jobs</span>
                        <strong><?= number_format($statusCounts['approved']) ?></strong>
                    </div>

                    <div class="stat-card rejected">
                        <span>Rejected Jobs</span>
                        <strong><?= number_format($statusCounts['rejected']) ?></strong>
                    </div>

                    <div class="stat-card closed">
                        <span>Closed Jobs</span>
                        <strong><?= number_format($statusCounts['closed']) ?></strong>
                    </div>

                </section>

                <section class="panel">

                    <div class="panel-heading">

                        <div>
                            <h2>Employer Job Submissions</h2>
                            <p>Approve or reject jobs submitted by employers.</p>
                        </div>

                    </div>

                    <div class="filters">

                        <?php foreach ($allowedStatuses as $status): ?>

                            <?php
                            $label = $status === 'all'
                                ? 'All Jobs'
                                : adminJobStatusLabel($status);
                            ?>

                            <a
                                class="filter-link <?= $filter === $status ? 'active' : '' ?>"
                                href="<?= url('admin/jobs.php?status=' . $status) ?>">

                                <?= e($label) ?>

                            </a>

                        <?php endforeach; ?>

                    </div>

                    <div class="job-list">

                        <?php if (!$jobs): ?>

                            <div class="empty">
                                <strong>No jobs found</strong>
                                There are no jobs in this category right now.
                            </div>

                        <?php else: ?>

                            <?php foreach ($jobs as $job): ?>

                                <article class="job-card">

                                    <div class="job-top">

                                        <div>

                                            <h3 class="job-title">
                                                <?= e($job['title']) ?>
                                            </h3>

                                            <div class="employer-info">
                                                Employer: <?= e($job['employer_name']) ?>
                                                <br>
                                                Email: <?= e($job['employer_email']) ?>
                                            </div>

                                        </div>

                                        <span class="status <?= e(adminJobStatusClass($job['status'])) ?>">
                                            <?= e(adminJobStatusLabel($job['status'])) ?>
                                        </span>

                                    </div>

                                    <div class="job-meta">

                                        <span class="meta-item">
                                            Location:
                                            <?= e($job['location'] ?: 'Not specified') ?>,
                                            <?= e($job['country'] ?: 'Not specified') ?>
                                        </span>

                                        <span class="meta-item">
                                            <?= e(adminJobTypeLabel($job['employment_type'])) ?>
                                        </span>

                                        <span class="meta-item">
                                            <?= e(adminJobTypeLabel($job['workplace_type'])) ?>
                                        </span>

                                        <span class="meta-item">
                                            <?= e(adminJobSalary($job)) ?>
                                        </span>

                                    </div>

                                    <p class="job-description">
                                        <?= e(mb_strimwidth(
                                            (string)$job['description'],
                                            0,
                                            350,
                                            '...'
                                        )) ?>
                                    </p>

                                    <div class="job-footer">

                                        <div class="job-date">

                                            Submitted:
                                            <?= e(date(
                                                'M d, Y',
                                                strtotime($job['created_at'])
                                            )) ?>

                                            <?php if ($job['deadline']): ?>
                                                &nbsp; | &nbsp;
                                                Deadline:
                                                <?= e(date(
                                                    'M d, Y',
                                                    strtotime($job['deadline'])
                                                )) ?>
                                            <?php endif; ?>

                                        </div>

                                        <?php if ($job['status'] === 'pending'): ?>

                                            <div class="actions">

                                                <form
                                                    method="POST"
                                                    class="action-form"
                                                    onsubmit="return confirm('Are you sure you want to APPROVE this job?');">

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

                                                    <button
                                                        type="submit"
                                                        class="action-button approve-button">
                                                        ✓ Approve Job
                                                    </button>

                                                </form>

                                                <form
                                                    method="POST"
                                                    class="action-form"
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

                                                    <button
                                                        type="submit"
                                                        class="action-button reject-button">
                                                        ✕ Reject Job
                                                    </button>

                                                </form>

                                            </div>

                                        <?php endif; ?>

                                    </div>

                                </article>

                            <?php endforeach; ?>

                        <?php endif; ?>

                    </div>

                </section>

                <footer class="footer">
                    © <?= date('Y') ?> EthioHire. All rights reserved.
                </footer>

            </main>

        </div>

    </div>

    <script>
        const menuToggle = document.getElementById('menuToggle');
        const sidebar = document.getElementById('sidebar');

        if (menuToggle && sidebar) {

            menuToggle.addEventListener('click', function() {
                sidebar.classList.toggle('open');
            });

            document.addEventListener('click', function(event) {

                if (
                    window.innerWidth <= 760 &&
                    !sidebar.contains(event.target) &&
                    !menuToggle.contains(event.target)
                ) {
                    sidebar.classList.remove('open');
                }

            });

        }
    </script>

</body>

</html>