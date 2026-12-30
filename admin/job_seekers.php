<?php

require_once __DIR__ . '/../app/config/app.php';
require_once __DIR__ . '/../app/helpers/functions.php';
require_once __DIR__ . '/../app/config/session.php';
require_once __DIR__ . '/../app/config/database.php';
require_once __DIR__ . '/../app/helpers/auth.php';

require_role('admin');

$connection = db();
$admin = current_user();

$pageTitle = 'Job Seeker Management';

$search = trim((string)($_GET['search'] ?? ''));
$status = trim((string)($_GET['status'] ?? ''));

$allowedStatuses = ['active', 'inactive', 'blocked'];

if (!in_array($status, $allowedStatuses, true)) {
    $status = '';
}

$jobSeekers = [];
$totalResults = 0;
$errorMessage = '';

/*
|--------------------------------------------------------------------------
| Search and Filter Job Seekers
|--------------------------------------------------------------------------
*/

try {

    $where = [];
    $params = [];

    if ($search !== '') {

        $where[] = "(
            u.full_name LIKE :name
            OR u.email LIKE :email
            OR u.phone LIKE :phone
            OR js.professional_title LIKE :title
            OR js.current_location LIKE :location
        )";

        $keyword = '%' . $search . '%';

        $params['name'] = $keyword;
        $params['email'] = $keyword;
        $params['phone'] = $keyword;
        $params['title'] = $keyword;
        $params['location'] = $keyword;
    }

    if ($status !== '') {

        $where[] = "u.status = :status";

        $params['status'] = $status;
    }

    $whereSQL = '';

    if (!empty($where)) {
        $whereSQL = 'WHERE ' . implode(' AND ', $where);
    }

    /*
    |--------------------------------------------------------------------------
    | Total Results
    |--------------------------------------------------------------------------
    */

    $countSQL = "
        SELECT COUNT(*)
        FROM job_seekers js
        INNER JOIN users u ON u.id = js.user_id
        {$whereSQL}
    ";

    $countStatement = $connection->prepare($countSQL);

    $countStatement->execute($params);

    $totalResults = (int)$countStatement->fetchColumn();

    /*
    |--------------------------------------------------------------------------
    | Job Seeker Records
    |--------------------------------------------------------------------------
    */

    $sql = "
        SELECT
            js.id AS profile_id,
            js.user_id,
            js.professional_title,
            js.education_level,
            js.experience_years,
            js.current_location,
            js.created_at AS profile_created_at,

            u.full_name,
            u.email,
            u.phone,
            u.status,
            u.created_at AS registered_at

        FROM job_seekers js

        INNER JOIN users u
            ON u.id = js.user_id

        {$whereSQL}

        ORDER BY u.created_at DESC, u.id DESC

        LIMIT 100
    ";

    $statement = $connection->prepare($sql);

    $statement->execute($params);

    $jobSeekers = $statement->fetchAll();
} catch (Throwable $exception) {

    error_log(
        'Admin Job Seeker Management Error: ' .
            $exception->getMessage()
    );

    $errorMessage = 'Unable to load job seeker records. Please check the application logs.';
}

/*
|--------------------------------------------------------------------------
| Display Helpers
|--------------------------------------------------------------------------
*/

function seekerStatusClass(string $status): string
{
    switch ($status) {

        case 'active':
            return 'active';

        case 'inactive':
            return 'inactive';

        case 'blocked':
            return 'blocked';

        default:
            return 'inactive';
    }
}

function seekerRoleText(string $value): string
{
    return $value !== ''
        ? $value
        : 'Not provided';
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

    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <style>
        :root {
            --primary: #2563eb;
            --dark: #14213d;
            --muted: #64748b;
            --background: #f5f7fb;
            --border: #e8edf4;
            --sidebar: #101c36;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', sans-serif;
            background: var(--background);
            color: var(--dark);
        }

        a {
            text-decoration: none;
        }

        .layout {
            min-height: 100vh;
        }

        /* SIDEBAR */

        .sidebar {
            width: 245px;
            position: fixed;
            inset: 0 auto 0 0;
            background: var(--sidebar);
            padding: 25px 17px;
            color: white;
            z-index: 100;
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
            display: flex;
            align-items: center;
            gap: 12px;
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
            border-radius: 8px;
        }

        .sidebar-bottom a:hover {
            background: #1e3156;
        }

        /* MAIN */

        .main {
            margin-left: 245px;
            min-height: 100vh;
        }

        .topbar {
            height: 75px;
            background: white;
            border-bottom: 1px solid var(--border);
            padding: 0 32px;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .topbar h3 {
            font-size: 16px;
        }

        .topbar p {
            color: var(--muted);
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
            max-width: 1600px;
            margin: auto;
        }

        .page-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            margin-bottom: 25px;
        }

        .page-heading h1 {
            font-size: 25px;
            margin-bottom: 8px;
        }

        .page-heading p {
            color: var(--muted);
            font-size: 12px;
        }

        .total-card {
            background: white;
            border: 1px solid var(--border);
            border-radius: 11px;
            padding: 13px 18px;
            font-size: 12px;
            color: var(--muted);
        }

        .total-card strong {
            display: block;
            color: var(--dark);
            font-size: 22px;
            margin-top: 5px;
        }

        /* FILTER */

        .filter-panel {
            background: white;
            padding: 21px;
            border: 1px solid var(--border);
            border-radius: 12px;
            margin-bottom: 22px;
        }

        .filter-panel h2 {
            font-size: 14px;
            margin-bottom: 15px;
        }

        .filter-form {
            display: grid;
            grid-template-columns: 1fr 200px auto auto;
            gap: 11px;
        }

        .filter-form input,
        .filter-form select {
            height: 43px;
            border: 1px solid #dbe2ec;
            border-radius: 8px;
            padding: 0 12px;
            outline: none;
            background: white;
            color: #334155;
            font-family: inherit;
            font-size: 12px;
            min-width: 0;
        }

        .filter-form input:focus,
        .filter-form select:focus {
            border-color: var(--primary);
        }

        .btn {
            height: 43px;
            border: none;
            border-radius: 8px;
            padding: 0 18px;
            background: var(--primary);
            color: white;
            font-size: 12px;
            font-weight: 700;
            cursor: pointer;
        }

        .btn:hover {
            background: #1d4ed8;
        }

        .reset-btn {
            height: 43px;
            padding: 0 16px;
            display: flex;
            align-items: center;
            justify-content: center;
            border: 1px solid var(--border);
            border-radius: 8px;
            color: #475569;
            font-size: 12px;
            font-weight: 600;
        }

        /* TABLE */

        .table-panel {
            background: white;
            border: 1px solid var(--border);
            border-radius: 12px;
            overflow: hidden;
        }

        .table-heading {
            padding: 21px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-bottom: 1px solid var(--border);
        }

        .table-heading h2 {
            font-size: 15px;
        }

        .table-heading span {
            font-size: 11px;
            color: var(--muted);
        }

        .table-scroll {
            overflow-x: auto;
        }

        table {
            width: 100%;
            min-width: 950px;
            border-collapse: collapse;
        }

        th {
            background: #f8fafc;
            color: #64748b;
            text-align: left;
            padding: 14px;
            font-size: 10px;
            text-transform: uppercase;
            letter-spacing: .5px;
        }

        td {
            padding: 15px 14px;
            border-bottom: 1px solid #edf0f5;
            font-size: 11px;
            color: #475569;
            vertical-align: middle;
        }

        tbody tr:hover {
            background: #fafcff;
        }

        .seeker-info {
            display: flex;
            align-items: center;
            gap: 10px;
            min-width: 190px;
        }

        .avatar {
            width: 37px;
            height: 37px;
            border-radius: 50%;
            background: #dbeafe;
            color: #1d4ed8;
            display: grid;
            place-items: center;
            font-weight: 800;
            flex-shrink: 0;
        }

        .seeker-info strong {
            display: block;
            font-size: 11px;
            color: #172554;
            margin-bottom: 4px;
        }

        .seeker-info small {
            color: #94a3b8;
            font-size: 10px;
        }

        .status {
            display: inline-block;
            border-radius: 20px;
            padding: 6px 9px;
            font-size: 9px;
            font-weight: 800;
        }

        .active {
            background: #ecfdf5;
            color: #047857;
        }

        .inactive {
            background: #fff7ed;
            color: #c2410c;
        }

        .blocked {
            background: #fef2f2;
            color: #b91c1c;
        }

        .empty {
            text-align: center;
            padding: 55px 20px;
            color: #94a3b8;
            font-size: 13px;
        }

        .error {
            background: #fef2f2;
            color: #b91c1c;
            padding: 15px;
            border-radius: 9px;
            font-size: 12px;
            margin-bottom: 20px;
        }

        .footer {
            text-align: center;
            color: #94a3b8;
            padding: 30px 0;
            font-size: 11px;
        }

        @media(max-width: 1000px) {

            .filter-form {
                grid-template-columns: 1fr 1fr;
            }

        }

        @media(max-width: 700px) {

            .sidebar {
                display: none;
            }

            .main {
                margin-left: 0;
            }

            .content {
                padding: 22px 15px;
            }

            .topbar {
                padding: 0 17px;
            }

            .page-heading {
                align-items: flex-start;
                flex-direction: column;
            }

            .filter-form {
                grid-template-columns: 1fr;
            }

            .filter-form button,
            .filter-form a {
                width: 100%;
            }

        }
    </style>

</head>

<body>

    <div class="layout">

        <!-- SIDEBAR -->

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

                <a href="<?= url('admin/job_seekers.php') ?>" class="active">
                    ♧ &nbsp; Job Seekers
                </a>

                <a href="<?= url('admin/jobs.php') ?>">
                    ▤ &nbsp; Job Management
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
                    ← &nbsp; Back to Dashboard
                </a>

            </div>

        </aside>

        <!-- MAIN -->

        <main class="main">

            <header class="topbar">

                <div>

                    <h3>Job Seeker Management</h3>

                    <p>Administration / Job Seekers</p>

                </div>

                <div class="admin-label">
                    System Administrator
                </div>

            </header>

            <div class="content">

                <section class="page-heading">

                    <div>

                        <h1>Job Seekers</h1>

                        <p>
                            View and search registered job seeker profiles.
                        </p>

                    </div>

                    <div class="total-card">

                        Total Job Seekers

                        <strong><?= number_format($totalResults) ?></strong>

                    </div>

                </section>

                <?php if ($errorMessage !== ''): ?>

                    <div class="error">
                        <?= e($errorMessage) ?>
                    </div>

                <?php endif; ?>

                <!-- SEARCH AND FILTER -->

                <section class="filter-panel">

                    <h2>Search and Filter</h2>

                    <form method="GET" class="filter-form">

                        <input
                            type="search"
                            name="search"
                            placeholder="Search name, email, title or location..."
                            value="<?= e($search) ?>">

                        <select name="status">

                            <option value="">All Account Statuses</option>

                            <option value="active"
                                <?= $status === 'active' ? 'selected' : '' ?>>
                                Active
                            </option>

                            <option value="inactive"
                                <?= $status === 'inactive' ? 'selected' : '' ?>>
                                Inactive
                            </option>

                            <option value="blocked"
                                <?= $status === 'blocked' ? 'selected' : '' ?>>
                                Blocked
                            </option>

                        </select>

                        <button type="submit" class="btn">
                            Search
                        </button>

                        <a href="<?= url('admin/job_seekers.php') ?>" class="reset-btn">
                            Reset
                        </a>

                    </form>

                </section>

                <!-- JOB SEEKER TABLE -->

                <section class="table-panel">

                    <div class="table-heading">

                        <h2>Registered Job Seekers</h2>

                        <span>
                            Showing up to 100 matching records
                        </span>

                    </div>

                    <div class="table-scroll">

                        <table>

                            <thead>

                                <tr>
                                    <th>Job Seeker</th>
                                    <th>Professional Title</th>
                                    <th>Education</th>
                                    <th>Experience</th>
                                    <th>Location</th>
                                    <th>Status</th>
                                    <th>Registered</th>
                                </tr>

                            </thead>

                            <tbody>

                                <?php if (empty($jobSeekers)): ?>

                                    <tr>

                                        <td colspan="7">

                                            <div class="empty">
                                                No job seekers found.
                                                Try another search or filter.
                                            </div>

                                        </td>

                                    </tr>

                                <?php else: ?>

                                    <?php foreach ($jobSeekers as $seeker): ?>

                                        <?php

                                        $fullName = (string)$seeker['full_name'];

                                        $statusValue = (string)$seeker['status'];

                                        $experience = number_format(
                                            (float)$seeker['experience_years'],
                                            1
                                        );

                                        ?>

                                        <tr>

                                            <td>

                                                <div class="seeker-info">

                                                    <div class="avatar">

                                                        <?= e(strtoupper(
                                                            substr($fullName, 0, 1)
                                                        )) ?>

                                                    </div>

                                                    <div>

                                                        <strong>
                                                            <?= e($fullName) ?>
                                                        </strong>

                                                        <small>
                                                            <?= e((string)$seeker['email']) ?>
                                                        </small>

                                                    </div>

                                                </div>

                                            </td>

                                            <td>
                                                <?= e(seekerRoleText(
                                                    (string)($seeker['professional_title'] ?? '')
                                                )) ?>
                                            </td>

                                            <td>
                                                <?= e(seekerRoleText(
                                                    (string)($seeker['education_level'] ?? '')
                                                )) ?>
                                            </td>

                                            <td>
                                                <?= e($experience) ?> years
                                            </td>

                                            <td>
                                                <?= e(seekerRoleText(
                                                    (string)($seeker['current_location'] ?? '')
                                                )) ?>
                                            </td>

                                            <td>

                                                <span class="status <?= e(seekerStatusClass($statusValue)) ?>">

                                                    <?= e(ucfirst($statusValue)) ?>

                                                </span>

                                            </td>

                                            <td>

                                                <?= e(
                                                    date(
                                                        'M d, Y',
                                                        strtotime((string)$seeker['registered_at'])
                                                    )
                                                ) ?>

                                            </td>

                                        </tr>

                                    <?php endforeach; ?>

                                <?php endif; ?>

                            </tbody>

                        </table>

                    </div>

                </section>

                <footer class="footer">

                    © <?= date('Y') ?> EthioHire. All rights reserved.

                </footer>

            </div>

        </main>

    </div>

</body>

</html>