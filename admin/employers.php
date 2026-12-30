<?php

require_once __DIR__ . '/../app/config/app.php';
require_once __DIR__ . '/../app/helpers/functions.php';
require_once __DIR__ . '/../app/config/session.php';
require_once __DIR__ . '/../app/config/database.php';
require_once __DIR__ . '/../app/helpers/auth.php';

require_role('admin');

$pdo = db();

function employerEscape($value): string
{
    return htmlspecialchars(
        (string)($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

/*
|--------------------------------------------------------------------------
| SEARCH
|--------------------------------------------------------------------------
*/

$search = trim($_GET['search'] ?? '');

$condition = '';
$params = [];

if ($search !== '') {

    $condition = "
        AND (
            u.full_name LIKE :name
            OR u.email LIKE :email
            OR u.phone LIKE :phone
        )
    ";

    $value = '%' . $search . '%';

    $params = [
        'name' => $value,
        'email' => $value,
        'phone' => $value
    ];
}

/*
|--------------------------------------------------------------------------
| STATISTICS
|--------------------------------------------------------------------------
*/

$statsSql = "
    SELECT
        COUNT(*) AS total,
        SUM(u.status = 'active') AS active,
        SUM(u.status = 'inactive') AS inactive,
        SUM(u.status = 'blocked') AS blocked
    FROM employers e
    INNER JOIN users u ON u.id = e.user_id
";

$stats = $pdo->query($statsSql)->fetch(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| PAGINATION
|--------------------------------------------------------------------------
*/

$perPage = 10;

$page = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT);
$page = max(1, (int)$page);

/*
|--------------------------------------------------------------------------
| TOTAL EMPLOYERS
|--------------------------------------------------------------------------
*/

$countSql = "
    SELECT COUNT(*)
    FROM employers e
    INNER JOIN users u ON u.id = e.user_id
    WHERE u.role = 'employer'
    $condition
";

$countStmt = $pdo->prepare($countSql);
$countStmt->execute($params);

$totalEmployers = (int)$countStmt->fetchColumn();

$totalPages = max(
    1,
    (int)ceil($totalEmployers / $perPage)
);

$page = min($page, $totalPages);

$offset = ($page - 1) * $perPage;

/*
|--------------------------------------------------------------------------
| FETCH EMPLOYERS
|--------------------------------------------------------------------------
*/

$sql = "
    SELECT
        e.id AS employer_id,
        u.id AS user_id,
        u.full_name,
        u.email,
        u.phone,
        u.status,
        u.created_at
    FROM employers e
    INNER JOIN users u ON u.id = e.user_id
    WHERE u.role = 'employer'
    $condition
    ORDER BY e.id DESC
    LIMIT :limit OFFSET :offset
";

$stmt = $pdo->prepare($sql);

foreach ($params as $key => $value) {
    $stmt->bindValue(':' . $key, $value, PDO::PARAM_STR);
}

$stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);

$stmt->execute();

$employers = $stmt->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| PAGINATION URL
|--------------------------------------------------------------------------
*/

function employerPageUrl(int $page): string
{
    $query = $_GET;
    $query['page'] = $page;

    return 'employers.php?' . http_build_query($query);
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Manage Employers | EthioHire</title>

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: Arial, sans-serif;
            background: #f4f7fb;
            color: #334155;
        }

        .layout {
            display: flex;
            min-height: 100vh;
        }

        /* SIDEBAR */

        .sidebar {
            width: 245px;
            flex-shrink: 0;
            background: #111827;
            color: white;
            padding: 28px 18px;
        }

        .brand {
            font-size: 25px;
            font-weight: 800;
            margin: 0 12px 42px;
        }

        .brand span {
            color: #60a5fa;
        }

        .menu-label {
            color: #64748b;
            font-size: 11px;
            font-weight: bold;
            margin: 0 12px 15px;
        }

        .nav {
            display: flex;
            flex-direction: column;
            gap: 7px;
        }

        .nav a {
            text-decoration: none;
            color: #cbd5e1;
            padding: 13px;
            border-radius: 8px;
            font-size: 13px;
        }

        .nav a:hover,
        .nav a.active {
            background: #1e3a8a;
            color: white;
        }

        /* MAIN */

        .main {
            flex: 1;
            min-width: 0;
            padding: 30px;
        }

        .topbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            margin-bottom: 28px;
        }

        .topbar h1 {
            color: #172033;
            font-size: 27px;
        }

        .topbar p {
            color: #64748b;
            font-size: 13px;
            margin-top: 8px;
        }

        .back-link {
            color: #2563eb;
            text-decoration: none;
            font-size: 13px;
            font-weight: bold;
        }

        /* STATS */

        .stats {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 16px;
            margin-bottom: 25px;
        }

        .stat-card {
            background: white;
            padding: 22px;
            border-radius: 12px;
            border: 1px solid #e8edf4;
        }

        .stat-card small {
            color: #64748b;
            font-size: 12px;
        }

        .stat-card h2 {
            font-size: 29px;
            margin-top: 12px;
            color: #172033;
        }

        /* CONTENT */

        .card {
            background: white;
            border-radius: 13px;
            border: 1px solid #e8edf4;
            padding: 24px;
        }

        .card-heading {
            margin-bottom: 22px;
        }

        .card-heading h2 {
            color: #172033;
            font-size: 19px;
        }

        .card-heading p {
            color: #64748b;
            font-size: 12px;
            margin-top: 7px;
        }

        /* SEARCH */

        .search-form {
            display: flex;
            gap: 10px;
            margin-bottom: 15px;
        }

        .search-form input {
            flex: 1;
            min-width: 0;
            padding: 13px;
            border: 1px solid #dbe3ef;
            border-radius: 8px;
            outline: none;
        }

        .search-form input:focus {
            border-color: #2563eb;
        }

        .search-form button {
            padding: 13px 22px;
            border: none;
            background: #2563eb;
            color: white;
            border-radius: 8px;
            cursor: pointer;
            font-weight: bold;
        }

        .reset {
            display: inline-block;
            color: #64748b;
            font-size: 12px;
            text-decoration: none;
            margin-bottom: 20px;
        }

        /* TABLE */

        .table-wrapper {
            overflow-x: auto;
        }

        table {
            width: 100%;
            min-width: 800px;
            border-collapse: collapse;
        }

        th {
            background: #f8fafc;
            color: #64748b;
            text-align: left;
            padding: 15px 12px;
            font-size: 11px;
            text-transform: uppercase;
        }

        td {
            padding: 16px 12px;
            border-bottom: 1px solid #edf1f6;
            font-size: 12px;
        }

        tbody tr:hover {
            background: #fafcff;
        }

        .user-name {
            color: #172033;
            font-weight: bold;
        }

        .user-email {
            color: #64748b;
            margin-top: 5px;
            font-size: 11px;
        }

        .status {
            display: inline-block;
            padding: 6px 10px;
            border-radius: 20px;
            font-size: 10px;
            font-weight: bold;
        }

        .active {
            background: #dcfce7;
            color: #166534;
        }

        .inactive {
            background: #f1f5f9;
            color: #475569;
        }

        .blocked {
            background: #fee2e2;
            color: #991b1b;
        }

        .role {
            display: inline-block;
            background: #eff6ff;
            color: #1d4ed8;
            padding: 6px 10px;
            border-radius: 20px;
            font-size: 10px;
            font-weight: bold;
        }

        .empty {
            text-align: center;
            padding: 40px;
            color: #64748b;
        }

        /* PAGINATION */

        .pagination {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            flex-wrap: wrap;
            margin-top: 23px;
        }

        .pagination p {
            color: #64748b;
            font-size: 12px;
        }

        .pagination a {
            display: inline-block;
            text-decoration: none;
            padding: 9px 13px;
            margin-left: 4px;
            background: #f1f5f9;
            border-radius: 6px;
            color: #334155;
            font-size: 12px;
        }

        .pagination a:hover {
            background: #2563eb;
            color: white;
        }

        /* RESPONSIVE */

        @media(max-width: 950px) {
            .stats {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media(max-width: 750px) {

            .layout {
                flex-direction: column;
            }

            .sidebar {
                width: 100%;
                padding: 18px;
            }

            .brand {
                margin-bottom: 20px;
            }

            .nav {
                flex-direction: row;
                flex-wrap: wrap;
            }

            .main {
                padding: 20px 14px;
            }
        }

        @media(max-width: 480px) {

            .stats {
                gap: 9px;
            }

            .stat-card {
                padding: 15px;
            }

            .search-form {
                flex-direction: column;
            }

            .topbar {
                align-items: flex-start;
                flex-direction: column;
            }

            .card {
                padding: 15px;
            }
        }
    </style>

</head>

<body>

    <div class="layout">

        <aside class="sidebar">

            <div class="brand">
                Ethio<span>Hire</span>
            </div>

            <div class="menu-label">ADMIN MENU</div>

            <nav class="nav">

                <a href="../admin_dashboard.php">▦ Dashboard</a>

                <a href="users.php">👥 Manage All Users</a>

                <a href="job_seekers.php">👤 Job Seekers</a>

                <a href="employers.php" class="active">🏢 Employers</a>

                <a href="#">💼 Job Management</a>

                <a href="#">📨 Applications</a>

            </nav>

        </aside>


        <main class="main">

            <header class="topbar">

                <div>
                    <h1>Manage Employers</h1>
                    <p>View and monitor registered employer accounts.</p>
                </div>

                <a href="../admin_dashboard.php" class="back-link">
                    ← Dashboard
                </a>

            </header>


            <section class="stats">

                <div class="stat-card">
                    <small>Total Employers</small>
                    <h2><?= number_format((int)$stats['total']) ?></h2>
                </div>

                <div class="stat-card">
                    <small>Active Employers</small>
                    <h2><?= number_format((int)$stats['active']) ?></h2>
                </div>

                <div class="stat-card">
                    <small>Inactive Employers</small>
                    <h2><?= number_format((int)$stats['inactive']) ?></h2>
                </div>

                <div class="stat-card">
                    <small>Blocked Employers</small>
                    <h2><?= number_format((int)$stats['blocked']) ?></h2>
                </div>

            </section>


            <section class="card">

                <div class="card-heading">
                    <h2>Registered Employers</h2>
                    <p>Search and view employer account information.</p>
                </div>


                <form method="GET" class="search-form">

                    <input
                        type="search"
                        name="search"
                        placeholder="Search by name, email or phone..."
                        value="<?= employerEscape($search) ?>">

                    <button type="submit">Search</button>

                </form>


                <a href="employers.php" class="reset">
                    ↻ Clear Search
                </a>


                <div class="table-wrapper">

                    <table>

                        <thead>
                            <tr>
                                <th>Employer ID</th>
                                <th>User ID</th>
                                <th>Employer Name</th>
                                <th>Email</th>
                                <th>Phone</th>
                                <th>Account Status</th>
                                <th>Registered Date</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php if (empty($employers)): ?>

                                <tr>
                                    <td colspan="7" class="empty">
                                        No employers found.
                                    </td>
                                </tr>

                            <?php else: ?>

                                <?php foreach ($employers as $employer): ?>

                                    <tr>

                                        <td>
                                            #<?= (int)$employer['employer_id'] ?>
                                        </td>

                                        <td>
                                            #<?= (int)$employer['user_id'] ?>
                                        </td>

                                        <td class="user-name">
                                            <?= employerEscape($employer['full_name']) ?>
                                        </td>

                                        <td>
                                            <?= employerEscape($employer['email']) ?>
                                        </td>

                                        <td>
                                            <?= employerEscape($employer['phone'] ?: 'N/A') ?>
                                        </td>

                                        <td>
                                            <span class="status <?= employerEscape($employer['status']) ?>">
                                                <?= employerEscape(ucfirst($employer['status'])) ?>
                                            </span>
                                        </td>

                                        <td>
                                            <?= employerEscape(
                                                date('M d, Y', strtotime($employer['created_at']))
                                            ) ?>
                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            <?php endif; ?>

                        </tbody>

                    </table>

                </div>


                <div class="pagination">

                    <p>
                        Showing <?= count($employers) ?>
                        of <?= number_format($totalEmployers) ?> employers.
                        Page <?= $page ?> of <?= $totalPages ?>.
                    </p>

                    <div>

                        <?php if ($page > 1): ?>

                            <a href="<?= employerEscape(employerPageUrl($page - 1)) ?>">
                                Previous
                            </a>

                        <?php endif; ?>

                        <?php if ($page < $totalPages): ?>

                            <a href="<?= employerEscape(employerPageUrl($page + 1)) ?>">
                                Next
                            </a>

                        <?php endif; ?>

                    </div>

                </div>

            </section>


            <footer style="text-align:center;margin-top:30px;color:#94a3b8;font-size:11px;">
                © <?= date('Y') ?> EthioHire. All Rights Reserved.
            </footer>

        </main>

    </div>

</body>

</html>