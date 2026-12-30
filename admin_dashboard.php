<?php

require_once __DIR__ . '/app/config/app.php';
require_once __DIR__ . '/app/helpers/functions.php';
require_once __DIR__ . '/app/config/session.php';
require_once __DIR__ . '/app/config/database.php';
require_once __DIR__ . '/app/helpers/auth.php';
require_once __DIR__ . '/app/helpers/csrf.php';

require_role('admin');

$admin = current_user();
$connection = db();

$pageTitle = 'Admin Dashboard';

/*
|--------------------------------------------------------------------------
| Dashboard Statistics
|--------------------------------------------------------------------------
*/

$stats = [
    'users' => 0,
    'job_seekers' => 0,
    'employers' => 0,
    'companies' => 0,
    'jobs' => 0,
    'applications' => 0,
    'pending_jobs' => 0,
    'approved_jobs' => 0,
    'rejected_jobs' => 0,
    'closed_jobs' => 0
];

$roleStats = [
    'job_seeker' => 0,
    'employer' => 0,
    'admin' => 0
];

$recentUsers = [];
$dashboardError = '';

try {

    /*
    |--------------------------------------------------------------------------
    | General Statistics
    |--------------------------------------------------------------------------
    */

    $tables = [
        'users' => 'users',
        'job_seekers' => 'job_seekers',
        'employers' => 'employers',
        'companies' => 'companies',
        'jobs' => 'jobs',
        'applications' => 'applications'
    ];

    foreach ($tables as $key => $table) {

        $stmt = $connection->query(
            "SELECT COUNT(*) FROM `{$table}`"
        );

        $stats[$key] = (int) $stmt->fetchColumn();
    }

    /*
    |--------------------------------------------------------------------------
    | Job Approval Statistics
    |--------------------------------------------------------------------------
    */

    $jobStatusQuery = $connection->query("
        SELECT status, COUNT(*) AS total
        FROM jobs
        GROUP BY status
    ");

    foreach ($jobStatusQuery->fetchAll() as $row) {

        $status = $row['status'];
        $total = (int) $row['total'];

        if ($status === 'pending') {
            $stats['pending_jobs'] = $total;
        } elseif ($status === 'approved') {
            $stats['approved_jobs'] = $total;
        } elseif ($status === 'rejected') {
            $stats['rejected_jobs'] = $total;
        } elseif ($status === 'closed') {
            $stats['closed_jobs'] = $total;
        }
    }

    /*
    |--------------------------------------------------------------------------
    | User Role Statistics
    |--------------------------------------------------------------------------
    */

    $roleQuery = $connection->query("
        SELECT role, COUNT(*) AS total
        FROM users
        GROUP BY role
    ");

    foreach ($roleQuery->fetchAll() as $row) {

        if (array_key_exists($row['role'], $roleStats)) {
            $roleStats[$row['role']] = (int) $row['total'];
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Recent Registered Users
    |--------------------------------------------------------------------------
    */

    $recentQuery = $connection->query("
        SELECT
            id,
            full_name,
            email,
            phone,
            role,
            status,
            created_at
        FROM users
        ORDER BY created_at DESC, id DESC
        LIMIT 7
    ");

    $recentUsers = $recentQuery->fetchAll();
} catch (Throwable $exception) {

    error_log(
        'Admin Dashboard Error: ' . $exception->getMessage()
    );

    $dashboardError =
        'Unable to load all dashboard information. Please check the application logs.';
}

/*
|--------------------------------------------------------------------------
| Dashboard Helpers
|--------------------------------------------------------------------------
*/

function adminFormatNumber(int $number): string
{
    return number_format($number);
}

function adminRoleLabel(string $role): string
{
    return match ($role) {
        'job_seeker' => 'Job Seeker',
        'employer' => 'Employer',
        'admin' => 'Administrator',
        default => ucfirst(str_replace('_', ' ', $role))
    };
}

function adminStatusClass(string $status): string
{
    return match ($status) {
        'active' => 'status-active',
        'inactive' => 'status-inactive',
        'blocked' => 'status-blocked',
        default => 'status-inactive'
    };
}

/*
|--------------------------------------------------------------------------
| Role Percentages
|--------------------------------------------------------------------------
*/

$totalRoleUsers = array_sum($roleStats);

$jobSeekerPercentage = $totalRoleUsers > 0
    ? round(($roleStats['job_seeker'] / $totalRoleUsers) * 100)
    : 0;

$employerPercentage = $totalRoleUsers > 0
    ? round(($roleStats['employer'] / $totalRoleUsers) * 100)
    : 0;

$adminPercentage = $totalRoleUsers > 0
    ? round(($roleStats['admin'] / $totalRoleUsers) * 100)
    : 0;

$initial = strtoupper(
    substr((string)($admin['name'] ?? 'A'), 0, 1)
);

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title><?= e($pageTitle) ?> | <?= e(APP_NAME) ?></title>

    <link rel="preconnect" href="https://fonts.googleapis.com">

    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <style>
        :root {
            --primary: #2563eb;
            --primary-dark: #1d4ed8;
            --sidebar: #101c36;
            --sidebar-hover: #1e3156;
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

        .admin-layout {
            min-height: 100vh;
            display: flex;
        }

        /* SIDEBAR */

        .admin-sidebar {
            width: 255px;
            background: var(--sidebar);
            color: white;
            position: fixed;
            left: 0;
            top: 0;
            bottom: 0;
            padding: 25px 17px;
            display: flex;
            flex-direction: column;
            z-index: 1000;
            overflow-y: auto;
            transition: .25s;
        }

        .brand {
            display: flex;
            align-items: center;
            gap: 11px;
            padding: 4px 9px 30px;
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

        .admin-label {
            padding: 26px 10px 12px;
            color: #8192b0;
            font-size: 10px;
            font-weight: 800;
            letter-spacing: 1.5px;
        }

        .sidebar-nav {
            display: flex;
            flex-direction: column;
            gap: 5px;
        }

        .sidebar-nav a {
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

        .sidebar-nav a:hover,
        .sidebar-nav a.active {
            background: var(--sidebar-hover);
            color: white;
        }

        .sidebar-nav a.active {
            border-left: 3px solid #60a5fa;
        }

        .nav-icon {
            width: 21px;
            text-align: center;
            font-size: 17px;
        }

        .nav-count {
            margin-left: auto;
            min-width: 22px;
            height: 22px;
            padding: 0 6px;
            border-radius: 20px;
            background: #dc2626;
            color: white;
            display: grid;
            place-items: center;
            font-size: 10px;
            font-weight: 800;
        }

        .sidebar-bottom {
            margin-top: auto;
            padding-top: 20px;
            border-top: 1px solid rgba(255, 255, 255, .1);
        }

        .admin-mini-profile {
            display: flex;
            align-items: center;
            gap: 11px;
            padding: 12px 5px;
        }

        .mini-avatar {
            width: 38px;
            height: 38px;
            border-radius: 50%;
            background: #2563eb;
            display: grid;
            place-items: center;
            font-weight: 800;
        }

        .mini-info strong {
            display: block;
            font-size: 12px;
            color: white;
        }

        .mini-info span {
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

        .logout-button:hover {
            background: rgba(239, 68, 68, .12);
        }

        /* MAIN */

        .admin-main {
            width: calc(100% - 255px);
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

        .topbar-left h3 {
            font-size: 17px;
            color: #172554;
        }

        .topbar-left p {
            font-size: 11px;
            color: var(--muted);
            margin-top: 4px;
        }

        .topbar-right {
            display: flex;
            align-items: center;
            gap: 13px;
        }

        .admin-top-avatar {
            width: 39px;
            height: 39px;
            border-radius: 50%;
            background: #dbeafe;
            color: #1d4ed8;
            display: grid;
            place-items: center;
            font-weight: 800;
        }

        .top-admin-info strong {
            display: block;
            font-size: 12px;
        }

        .top-admin-info span {
            font-size: 10px;
            color: var(--muted);
        }

        .mobile-menu {
            display: none;
            border: none;
            background: transparent;
            font-size: 25px;
            cursor: pointer;
            color: var(--text);
        }

        .dashboard-content {
            padding: 30px 34px 50px;
            max-width: 1600px;
            margin: auto;
        }

        .welcome-section {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 20px;
            margin-bottom: 28px;
        }

        .welcome-section h1 {
            font-size: 26px;
            font-weight: 800;
            color: #14213d;
            margin-bottom: 8px;
        }

        .welcome-section p {
            font-size: 13px;
            color: var(--muted);
        }

        .welcome-date {
            background: white;
            border: 1px solid var(--border);
            padding: 12px 17px;
            border-radius: 9px;
            font-size: 12px;
            color: #475569;
            white-space: nowrap;
        }

        /* STATISTICS */

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 18px;
            margin-bottom: 27px;
        }

        .stat-card {
            background: white;
            padding: 22px;
            border: 1px solid var(--border);
            border-radius: 13px;
            box-shadow: 0 3px 12px rgba(15, 23, 42, .025);
            transition: .2s;
            display: block;
            color: inherit;
        }

        .stat-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 9px 24px rgba(15, 23, 42, .06);
        }

        .stat-top {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 19px;
        }

        .stat-icon {
            width: 43px;
            height: 43px;
            border-radius: 11px;
            display: grid;
            place-items: center;
            font-size: 20px;
        }

        .icon-blue {
            background: #eff6ff;
            color: #2563eb;
        }

        .icon-purple {
            background: #f3e8ff;
            color: #9333ea;
        }

        .icon-green {
            background: #ecfdf5;
            color: #059669;
        }

        .icon-orange {
            background: #fff7ed;
            color: #ea580c;
        }

        .icon-pink {
            background: #fdf2f8;
            color: #db2777;
        }

        .icon-cyan {
            background: #ecfeff;
            color: #0891b2;
        }

        .icon-red {
            background: #fef2f2;
            color: #dc2626;
        }

        .icon-gray {
            background: #f1f5f9;
            color: #475569;
        }

        .stat-category {
            font-size: 10px;
            font-weight: 800;
            color: #94a3b8;
            letter-spacing: .7px;
        }

        .stat-number {
            font-size: 29px;
            font-weight: 800;
            color: #172554;
            margin-bottom: 6px;
        }

        .stat-name {
            font-size: 12px;
            color: #64748b;
        }

        .stat-link {
            display: inline-block;
            margin-top: 12px;
            color: #2563eb;
            font-size: 11px;
            font-weight: 700;
        }

        /* PANELS */

        .dashboard-grid {
            display: grid;
            grid-template-columns: 1.5fr 1fr;
            gap: 22px;
            margin-bottom: 25px;
        }

        .panel {
            background: white;
            border: 1px solid var(--border);
            border-radius: 13px;
            padding: 23px;
            min-width: 0;
        }

        .panel-heading {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            margin-bottom: 23px;
        }

        .panel-heading h2 {
            font-size: 16px;
            color: #172554;
        }

        .panel-heading p {
            font-size: 11px;
            color: #94a3b8;
            margin-top: 5px;
        }

        .view-link {
            font-size: 11px;
            color: #2563eb;
            font-weight: 700;
            white-space: nowrap;
        }

        /* ROLE OVERVIEW */

        .role-item {
            margin-bottom: 23px;
        }

        .role-top {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 9px;
        }

        .role-name {
            font-size: 12px;
            color: #475569;
            font-weight: 600;
        }

        .role-value {
            font-size: 12px;
            color: #172554;
            font-weight: 800;
        }

        .role-track {
            height: 9px;
            background: #edf2f7;
            border-radius: 20px;
            overflow: hidden;
        }

        .role-fill {
            height: 100%;
            border-radius: 20px;
        }

        .role-jobseeker {
            background: #3b82f6;
        }

        .role-employer {
            background: #8b5cf6;
        }

        .role-admin {
            background: #f59e0b;
        }

        .role-summary {
            background: #f8fafc;
            border-radius: 9px;
            padding: 15px;
            margin-top: 8px;
        }

        .role-summary span {
            display: block;
            color: #64748b;
            font-size: 11px;
            margin-bottom: 5px;
        }

        .role-summary strong {
            font-size: 22px;
            color: #172554;
        }

        /* TABLE */

        .table-wrapper {
            overflow-x: auto;
        }

        .users-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 560px;
        }

        .users-table th {
            background: #f8fafc;
            color: #64748b;
            text-align: left;
            font-size: 10px;
            text-transform: uppercase;
            letter-spacing: .5px;
            padding: 13px 12px;
            font-weight: 800;
        }

        .users-table td {
            padding: 15px 12px;
            border-bottom: 1px solid #edf0f5;
            font-size: 11px;
            color: #475569;
        }

        .user-cell {
            display: flex;
            align-items: center;
            gap: 10px;
            min-width: 160px;
        }

        .user-avatar {
            width: 34px;
            height: 34px;
            flex-shrink: 0;
            border-radius: 50%;
            display: grid;
            place-items: center;
            background: #eff6ff;
            color: #2563eb;
            font-weight: 800;
        }

        .user-cell strong {
            display: block;
            color: #172554;
            font-size: 11px;
            margin-bottom: 4px;
        }

        .user-cell small {
            display: block;
            color: #94a3b8;
            font-size: 10px;
        }

        .role-badge,
        .status-badge {
            display: inline-block;
            padding: 5px 8px;
            border-radius: 20px;
            font-size: 9px;
            font-weight: 800;
            white-space: nowrap;
        }

        .role-badge {
            background: #eff6ff;
            color: #1d4ed8;
        }

        .status-active {
            background: #ecfdf5;
            color: #047857;
        }

        .status-inactive {
            background: #fff7ed;
            color: #c2410c;
        }

        .status-blocked {
            background: #fef2f2;
            color: #b91c1c;
        }

        .empty-state {
            text-align: center;
            color: #94a3b8;
            padding: 35px 10px;
            font-size: 12px;
        }

        /* QUICK ACTIONS */

        .quick-actions {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 15px;
        }

        .quick-action {
            background: white;
            border: 1px solid var(--border);
            padding: 19px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            gap: 13px;
            transition: .2s;
        }

        .quick-action:hover {
            border-color: #93c5fd;
            transform: translateY(-2px);
        }

        .quick-action-icon {
            width: 42px;
            height: 42px;
            display: grid;
            place-items: center;
            border-radius: 10px;
            background: #eff6ff;
            color: #2563eb;
            font-size: 20px;
            flex-shrink: 0;
        }

        .quick-action strong {
            display: block;
            font-size: 12px;
            color: #172554;
            margin-bottom: 5px;
        }

        .quick-action span {
            font-size: 10px;
            color: #94a3b8;
        }

        .approval-action {
            border-color: #fed7aa;
            background: #fffaf5;
        }

        .approval-action .quick-action-icon {
            background: #ffedd5;
            color: #ea580c;
        }

        .dashboard-footer {
            text-align: center;
            color: #94a3b8;
            font-size: 11px;
            padding-top: 35px;
        }

        /* RESPONSIVE */

        @media(max-width:1100px) {

            .stats-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .dashboard-grid {
                grid-template-columns: 1fr;
            }

            .quick-actions {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media(max-width:760px) {

            .admin-sidebar {
                transform: translateX(-100%);
            }

            .admin-sidebar.open {
                transform: translateX(0);
            }

            .admin-main {
                width: 100%;
                margin-left: 0;
            }

            .mobile-menu {
                display: block;
            }

            .topbar {
                padding: 0 17px;
            }

            .dashboard-content {
                padding: 25px 17px 40px;
            }

            .welcome-section {
                align-items: flex-start;
                flex-direction: column;
            }

            .welcome-date {
                white-space: normal;
            }
        }

        @media(max-width:480px) {

            .stats-grid {
                grid-template-columns: 1fr 1fr;
                gap: 10px;
            }

            .stat-card {
                padding: 15px;
            }

            .stat-number {
                font-size: 23px;
            }

            .stat-category {
                font-size: 8px;
            }

            .quick-actions {
                grid-template-columns: 1fr;
            }

            .top-admin-info {
                display: none;
            }

            .welcome-section h1 {
                font-size: 22px;
            }

            .panel {
                padding: 16px;
            }
        }
    </style>

</head>

<body>

    <div class="admin-layout">

        <!-- SIDEBAR -->

        <aside class="admin-sidebar" id="adminSidebar">

            <div class="brand">
                <div class="brand-logo">E</div>
                <h2>Ethio<span>Hire</span></h2>
            </div>

            <div class="admin-label">MAIN MENU</div>

            <nav class="sidebar-nav">

                <a href="<?= url('admin_dashboard.php') ?>" class="active">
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

                <a href="<?= url('admin/jobs.php') ?>">
                    <span class="nav-icon">▤</span>
                    Job Management
                    <?php if ($stats['pending_jobs'] > 0): ?>
                        <span class="nav-count">
                            <?= adminFormatNumber($stats['pending_jobs']) ?>
                        </span>
                    <?php endif; ?>
                </a>

                <a href="<?= url('admin/applications.php') ?>">
                    <span class="nav-icon">▧</span>
                    Applications
                </a>

            </nav>

            <div class="admin-label">SYSTEM</div>

            <nav class="sidebar-nav">

                <a href="<?= url('index.php') ?>">
                    <span class="nav-icon">⌂</span>
                    Visit Website
                </a>

            </nav>

            <div class="sidebar-bottom">

                <div class="admin-mini-profile">

                    <div class="mini-avatar">
                        <?= e($initial) ?>
                    </div>

                    <div class="mini-info">

                        <strong>
                            <?= e((string)($admin['name'] ?? 'Administrator')) ?>
                        </strong>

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

        <!-- MAIN CONTENT -->

        <div class="admin-main">

            <header class="topbar">

                <div class="topbar-left">

                    <button
                        type="button"
                        class="mobile-menu"
                        id="menuToggle"
                        aria-label="Open navigation">
                        ☰
                    </button>

                    <h3>Administration</h3>

                    <p>EthioHire Management System</p>

                </div>

                <div class="topbar-right">

                    <div class="top-admin-info">

                        <strong>
                            <?= e((string)($admin['name'] ?? 'Administrator')) ?>
                        </strong>

                        <span>Administrator</span>

                    </div>

                    <div class="admin-top-avatar">
                        <?= e($initial) ?>
                    </div>

                </div>

            </header>

            <main class="dashboard-content">

                <!-- WELCOME -->

                <section class="welcome-section">

                    <div>

                        <h1>
                            Welcome back,
                            <?= e((string)($admin['name'] ?? 'Admin')) ?>!
                        </h1>

                        <p>
                            Here is an overview of your EthioHire platform.
                        </p>

                    </div>

                    <div class="welcome-date">
                        <?= date('l, F j, Y') ?>
                    </div>

                </section>

                <?php if ($dashboardError): ?>

                    <div style="
                    background:#fef2f2;
                    color:#b91c1c;
                    border:1px solid #fecaca;
                    padding:15px;
                    border-radius:9px;
                    margin-bottom:20px;
                    font-size:13px;
                ">
                        <?= e($dashboardError) ?>
                    </div>

                <?php endif; ?>

                <!-- STATISTICS -->

                <section class="stats-grid">

                    <div class="stat-card">

                        <div class="stat-top">
                            <div class="stat-icon icon-blue">♙</div>
                            <span class="stat-category">PLATFORM USERS</span>
                        </div>

                        <div class="stat-number">
                            <?= adminFormatNumber($stats['users']) ?>
                        </div>

                        <div class="stat-name">Total Registered Users</div>

                    </div>

                    <div class="stat-card">

                        <div class="stat-top">
                            <div class="stat-icon icon-purple">♧</div>
                            <span class="stat-category">JOB SEEKERS</span>
                        </div>

                        <div class="stat-number">
                            <?= adminFormatNumber($stats['job_seekers']) ?>
                        </div>

                        <div class="stat-name">Registered Job Seekers</div>

                    </div>

                    <div class="stat-card">

                        <div class="stat-top">
                            <div class="stat-icon icon-green">▣</div>
                            <span class="stat-category">EMPLOYERS</span>
                        </div>

                        <div class="stat-number">
                            <?= adminFormatNumber($stats['employers']) ?>
                        </div>

                        <div class="stat-name">Registered Employers</div>

                    </div>

                    <div class="stat-card">

                        <div class="stat-top">
                            <div class="stat-icon icon-orange">▦</div>
                            <span class="stat-category">COMPANIES</span>
                        </div>

                        <div class="stat-number">
                            <?= adminFormatNumber($stats['companies']) ?>
                        </div>

                        <div class="stat-name">Registered Companies</div>

                    </div>

                    <div class="stat-card">

                        <div class="stat-top">
                            <div class="stat-icon icon-pink">▤</div>
                            <span class="stat-category">ALL JOBS</span>
                        </div>

                        <div class="stat-number">
                            <?= adminFormatNumber($stats['jobs']) ?>
                        </div>

                        <div class="stat-name">Total Job Listings</div>

                    </div>

                    <div class="stat-card">

                        <div class="stat-top">
                            <div class="stat-icon icon-cyan">▧</div>
                            <span class="stat-category">APPLICATIONS</span>
                        </div>

                        <div class="stat-number">
                            <?= adminFormatNumber($stats['applications']) ?>
                        </div>

                        <div class="stat-name">Total Job Applications</div>

                    </div>

                    <!-- PENDING JOBS -->

                    <a
                        href="<?= url('admin/jobs.php?status=pending') ?>"
                        class="stat-card">

                        <div class="stat-top">
                            <div class="stat-icon icon-orange">⏳</div>
                            <span class="stat-category">JOB APPROVAL</span>
                        </div>

                        <div class="stat-number">
                            <?= adminFormatNumber($stats['pending_jobs']) ?>
                        </div>

                        <div class="stat-name">
                            Jobs Waiting for Approval
                        </div>

                        <span class="stat-link">
                            Review Pending Jobs →
                        </span>

                    </a>

                    <!-- APPROVED JOBS -->

                    <a
                        href="<?= url('admin/jobs.php?status=approved') ?>"
                        class="stat-card">

                        <div class="stat-top">
                            <div class="stat-icon icon-green">✓</div>
                            <span class="stat-category">PUBLISHED JOBS</span>
                        </div>

                        <div class="stat-number">
                            <?= adminFormatNumber($stats['approved_jobs']) ?>
                        </div>

                        <div class="stat-name">
                            Approved Jobs
                        </div>

                        <span class="stat-link">
                            View Approved Jobs →
                        </span>

                    </a>

                    <!-- REJECTED JOBS -->

                    <a
                        href="<?= url('admin/jobs.php?status=rejected') ?>"
                        class="stat-card">

                        <div class="stat-top">
                            <div class="stat-icon icon-red">✕</div>
                            <span class="stat-category">REJECTED JOBS</span>
                        </div>

                        <div class="stat-number">
                            <?= adminFormatNumber($stats['rejected_jobs']) ?>
                        </div>

                        <div class="stat-name">
                            Rejected Job Listings
                        </div>

                        <span class="stat-link">
                            View Rejected Jobs →
                        </span>

                    </a>

                </section>

                <!-- DASHBOARD ANALYTICS -->

                <section class="dashboard-grid">

                    <!-- RECENT USERS -->

                    <div class="panel">

                        <div class="panel-heading">

                            <div>
                                <h2>Recent User Registrations</h2>
                                <p>Latest accounts registered on EthioHire</p>
                            </div>

                            <a
                                href="<?= url('admin/users.php') ?>"
                                class="view-link">
                                View All →
                            </a>

                        </div>

                        <div class="table-wrapper">

                            <table class="users-table">

                                <thead>
                                    <tr>
                                        <th>User</th>
                                        <th>Role</th>
                                        <th>Status</th>
                                        <th>Joined</th>
                                    </tr>
                                </thead>

                                <tbody>

                                    <?php if (!$recentUsers): ?>

                                        <tr>
                                            <td colspan="4">
                                                <div class="empty-state">
                                                    No registered users found.
                                                </div>
                                            </td>
                                        </tr>

                                    <?php else: ?>

                                        <?php foreach ($recentUsers as $recentUser): ?>

                                            <tr>

                                                <td>

                                                    <div class="user-cell">

                                                        <div class="user-avatar">
                                                            <?= e(strtoupper(substr(
                                                                (string)$recentUser['full_name'],
                                                                0,
                                                                1
                                                            ))) ?>
                                                        </div>

                                                        <div>

                                                            <strong>
                                                                <?= e((string)$recentUser['full_name']) ?>
                                                            </strong>

                                                            <small>
                                                                <?= e((string)$recentUser['email']) ?>
                                                            </small>

                                                        </div>

                                                    </div>

                                                </td>

                                                <td>

                                                    <span class="role-badge">
                                                        <?= e(adminRoleLabel(
                                                            (string)$recentUser['role']
                                                        )) ?>
                                                    </span>

                                                </td>

                                                <td>

                                                    <span class="status-badge <?= e(adminStatusClass(
                                                                                    (string)$recentUser['status']
                                                                                )) ?>">
                                                        <?= e(ucfirst((string)$recentUser['status'])) ?>
                                                    </span>

                                                </td>

                                                <td>
                                                    <?= e(date(
                                                        'M d, Y',
                                                        strtotime((string)$recentUser['created_at'])
                                                    )) ?>
                                                </td>

                                            </tr>

                                        <?php endforeach; ?>

                                    <?php endif; ?>

                                </tbody>

                            </table>

                        </div>

                    </div>

                    <!-- ROLE OVERVIEW -->

                    <div class="panel">

                        <div class="panel-heading">

                            <div>
                                <h2>User Role Overview</h2>
                                <p>Distribution of registered accounts</p>
                            </div>

                        </div>

                        <div class="role-item">

                            <div class="role-top">

                                <span class="role-name">Job Seekers</span>

                                <span class="role-value">
                                    <?= adminFormatNumber($roleStats['job_seeker']) ?>
                                    (<?= $jobSeekerPercentage ?>%)
                                </span>

                            </div>

                            <div class="role-track">

                                <div
                                    class="role-fill role-jobseeker"
                                    style="width:<?= $jobSeekerPercentage ?>%">
                                </div>

                            </div>

                        </div>

                        <div class="role-item">

                            <div class="role-top">

                                <span class="role-name">Employers</span>

                                <span class="role-value">
                                    <?= adminFormatNumber($roleStats['employer']) ?>
                                    (<?= $employerPercentage ?>%)
                                </span>

                            </div>

                            <div class="role-track">

                                <div
                                    class="role-fill role-employer"
                                    style="width:<?= $employerPercentage ?>%">
                                </div>

                            </div>

                        </div>

                        <div class="role-item">

                            <div class="role-top">

                                <span class="role-name">Administrators</span>

                                <span class="role-value">
                                    <?= adminFormatNumber($roleStats['admin']) ?>
                                    (<?= $adminPercentage ?>%)
                                </span>

                            </div>

                            <div class="role-track">

                                <div
                                    class="role-fill role-admin"
                                    style="width:<?= $adminPercentage ?>%">
                                </div>

                            </div>

                        </div>

                        <div class="role-summary">

                            <span>Total Accounts</span>

                            <strong>
                                <?= adminFormatNumber($totalRoleUsers) ?>
                            </strong>

                        </div>

                    </div>

                </section>

                <!-- JOB APPROVAL OVERVIEW -->

                <section class="panel" style="margin-bottom:25px;">

                    <div class="panel-heading">

                        <div>
                            <h2>Job Approval Center</h2>
                            <p>Monitor employer job submissions and approval status</p>
                        </div>

                        <a
                            href="<?= url('admin/jobs.php?status=pending') ?>"
                            class="view-link">
                            Review Jobs →
                        </a>

                    </div>

                    <div class="quick-actions">

                        <a
                            href="<?= url('admin/jobs.php?status=pending') ?>"
                            class="quick-action approval-action">

                            <div class="quick-action-icon">⏳</div>

                            <div>
                                <strong>Pending Approval</strong>
                                <span>
                                    <?= adminFormatNumber($stats['pending_jobs']) ?>
                                    jobs waiting for review
                                </span>
                            </div>

                        </a>

                        <a
                            href="<?= url('admin/jobs.php?status=approved') ?>"
                            class="quick-action">

                            <div class="quick-action-icon">✓</div>

                            <div>
                                <strong>Approved Jobs</strong>
                                <span>
                                    <?= adminFormatNumber($stats['approved_jobs']) ?>
                                    published jobs
                                </span>
                            </div>

                        </a>

                        <a
                            href="<?= url('admin/jobs.php?status=rejected') ?>"
                            class="quick-action">

                            <div class="quick-action-icon"
                                style="background:#fef2f2;color:#dc2626;">
                                ✕
                            </div>

                            <div>
                                <strong>Rejected Jobs</strong>
                                <span>
                                    <?= adminFormatNumber($stats['rejected_jobs']) ?>
                                    rejected submissions
                                </span>
                            </div>

                        </a>

                    </div>

                </section>

                <!-- ADMINISTRATION SHORTCUTS -->

                <section class="panel">

                    <div class="panel-heading">

                        <div>
                            <h2>Administration Shortcuts</h2>
                            <p>Quick access to the main management areas</p>
                        </div>

                    </div>

                    <div class="quick-actions">

                        <a
                            href="<?= url('admin/users.php') ?>"
                            class="quick-action">

                            <div class="quick-action-icon">♙</div>

                            <div>
                                <strong>Manage Users</strong>
                                <span>View and manage accounts</span>
                            </div>

                        </a>

                        <a
                            href="<?= url('admin/employers.php') ?>"
                            class="quick-action">

                            <div class="quick-action-icon">▣</div>

                            <div>
                                <strong>Manage Employers</strong>
                                <span>Review employer accounts</span>
                            </div>

                        </a>

                        <a
                            href="<?= url('admin/jobs.php') ?>"
                            class="quick-action">

                            <div class="quick-action-icon">▤</div>

                            <div>
                                <strong>Manage Jobs</strong>
                                <span>Review job listings</span>
                            </div>

                        </a>

                    </div>

                </section>

                <footer class="dashboard-footer">

                    © <?= date('Y') ?> EthioHire. All rights reserved.

                    <br>

                    Professional Recruitment Management Platform.

                </footer>

            </main>

        </div>

    </div>

    <script>
        const menuToggle = document.getElementById('menuToggle');

        const adminSidebar = document.getElementById('adminSidebar');

        if (menuToggle && adminSidebar) {

            menuToggle.addEventListener('click', function() {

                adminSidebar.classList.toggle('open');

            });

            document.addEventListener('click', function(event) {

                if (
                    window.innerWidth <= 760 &&
                    !adminSidebar.contains(event.target) &&
                    !menuToggle.contains(event.target)
                ) {
                    adminSidebar.classList.remove('open');
                }

            });

        }
    </script>

</body>

</html>