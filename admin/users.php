<?php

require_once __DIR__ . '/../app/config/app.php';
require_once __DIR__ . '/../app/helpers/functions.php';
require_once __DIR__ . '/../app/config/session.php';
require_once __DIR__ . '/../app/config/database.php';
require_once __DIR__ . '/../app/helpers/auth.php';
require_once __DIR__ . '/../app/helpers/csrf.php';

require_role('admin');

$pdo = db();

function adminUserEscape($value): string
{
    return htmlspecialchars(
        (string)($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

$adminId = (int) $_SESSION['user_id'];
$success = '';
$error = '';

/*
|--------------------------------------------------------------------------
| UPDATE USER STATUS
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        http_response_code(403);
        exit('Invalid security token.');
    }

    $targetId = filter_var(
        $_POST['user_id'] ?? null,
        FILTER_VALIDATE_INT
    );

    $newStatus = $_POST['status'] ?? '';

    if (!$targetId || $targetId < 1) {

        $error = 'Invalid user account.';
    } elseif ($targetId === $adminId) {

        $error = 'You cannot change your own account status.';
    } elseif (!in_array($newStatus, ['active', 'inactive', 'blocked'], true)) {

        $error = 'Invalid account status.';
    } else {

        try {

            $check = $pdo->prepare(
                "SELECT id, role FROM users WHERE id = :id LIMIT 1"
            );

            $check->execute(['id' => $targetId]);

            $targetUser = $check->fetch(PDO::FETCH_ASSOC);

            if (!$targetUser) {

                $error = 'User account not found.';
            } else {

                $update = $pdo->prepare("
                    UPDATE users
                    SET status = :status
                    WHERE id = :id
                ");

                $update->execute([
                    'status' => $newStatus,
                    'id' => $targetId
                ]);

                $success = 'User account status updated successfully.';
            }
        } catch (PDOException $exception) {

            error_log('Admin user status error: ' . $exception->getMessage());

            $error = 'Unable to update user account status.';
        }
    }
}

/*
|--------------------------------------------------------------------------
| SEARCH AND FILTER
|--------------------------------------------------------------------------
*/

$search = trim($_GET['search'] ?? '');
$role = $_GET['role'] ?? '';
$status = $_GET['status'] ?? '';

$conditions = [];
$params = [];

if ($search !== '') {

    $conditions[] = "
        (
            full_name LIKE :search_name
            OR email LIKE :search_email
            OR phone LIKE :search_phone
        )
    ";

    $searchValue = '%' . $search . '%';

    $params['search_name'] = $searchValue;
    $params['search_email'] = $searchValue;
    $params['search_phone'] = $searchValue;
}

if (in_array($role, ['admin', 'employer', 'job_seeker'], true)) {

    $conditions[] = "role = :role";
    $params['role'] = $role;
} else {

    $role = '';
}

if (in_array($status, ['active', 'inactive', 'blocked'], true)) {

    $conditions[] = "status = :status";
    $params['status'] = $status;
} else {

    $status = '';
}

$where = '';

if (!empty($conditions)) {
    $where = 'WHERE ' . implode(' AND ', $conditions);
}

/*
|--------------------------------------------------------------------------
| PAGINATION
|--------------------------------------------------------------------------
*/

$perPage = 10;

$page = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT);
$page = max(1, (int) $page);

/*
|--------------------------------------------------------------------------
| TOTAL USERS
|--------------------------------------------------------------------------
*/

$countStmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM users
    $where
");

$countStmt->execute($params);

$totalUsers = (int) $countStmt->fetchColumn();

$totalPages = max(
    1,
    (int) ceil($totalUsers / $perPage)
);

$page = min($page, $totalPages);

$offset = ($page - 1) * $perPage;

/*
|--------------------------------------------------------------------------
| FETCH USERS
|--------------------------------------------------------------------------
*/

$sql = "
    SELECT
        id,
        full_name,
        email,
        phone,
        role,
        status,
        created_at
    FROM users
    $where
    ORDER BY id DESC
    LIMIT :limit OFFSET :offset
";

$stmt = $pdo->prepare($sql);

foreach ($params as $key => $value) {
    $stmt->bindValue(':' . $key, $value, PDO::PARAM_STR);
}

$stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);

$stmt->execute();

$users = $stmt->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| DASHBOARD STATISTICS
|--------------------------------------------------------------------------
*/

$stats = $pdo->query("
    SELECT
        COUNT(*) AS total,
        SUM(status = 'active') AS active,
        SUM(status = 'inactive') AS inactive,
        SUM(status = 'blocked') AS blocked
    FROM users
")->fetch(PDO::FETCH_ASSOC);

$totalPages = max(1, $totalPages);

function adminUsersPageUrl(int $page): string
{
    $query = $_GET;
    $query['page'] = $page;

    return 'users.php?' . http_build_query($query);
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Manage Users | EthioHire Admin</title>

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
            margin-bottom: 27px;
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

        .stats {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 16px;
            margin-bottom: 25px;
        }

        .stat-card {
            background: white;
            border: 1px solid #e8edf4;
            border-radius: 12px;
            padding: 22px;
        }

        .stat-card small {
            color: #64748b;
            font-size: 12px;
        }

        .stat-card h2 {
            margin-top: 12px;
            font-size: 29px;
            color: #172033;
        }

        .card {
            background: white;
            border: 1px solid #e8edf4;
            border-radius: 13px;
            padding: 24px;
        }

        .card-heading {
            margin-bottom: 20px;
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

        .alert {
            padding: 13px 15px;
            border-radius: 8px;
            font-size: 13px;
            margin-bottom: 18px;
        }

        .success {
            background: #dcfce7;
            color: #166534;
        }

        .error {
            background: #fee2e2;
            color: #991b1b;
        }

        .filters {
            display: grid;
            grid-template-columns: 2fr 1fr 1fr auto;
            gap: 10px;
            margin-bottom: 22px;
        }

        .filters input,
        .filters select {
            width: 100%;
            padding: 12px;
            border: 1px solid #dbe3ef;
            border-radius: 8px;
            outline: none;
            background: white;
        }

        .filters button {
            padding: 12px 20px;
            border: none;
            background: #2563eb;
            color: white;
            border-radius: 8px;
            font-weight: bold;
            cursor: pointer;
        }

        .reset {
            display: inline-block;
            margin-bottom: 18px;
            color: #64748b;
            text-decoration: none;
            font-size: 12px;
        }

        .table-wrapper {
            overflow-x: auto;
        }

        table {
            width: 100%;
            min-width: 850px;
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
            padding: 15px 12px;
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

        .role {
            display: inline-block;
            padding: 6px 9px;
            background: #eff6ff;
            color: #1d4ed8;
            border-radius: 20px;
            font-size: 10px;
            font-weight: bold;
        }

        .status {
            display: inline-block;
            padding: 6px 9px;
            border-radius: 20px;
            font-size: 10px;
            font-weight: bold;
        }

        .status-active {
            background: #dcfce7;
            color: #166534;
        }

        .status-inactive {
            background: #f1f5f9;
            color: #475569;
        }

        .status-blocked {
            background: #fee2e2;
            color: #991b1b;
        }

        .action-form {
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .action-form select {
            padding: 7px;
            border: 1px solid #dbe3ef;
            border-radius: 6px;
            font-size: 11px;
        }

        .action-form button {
            border: none;
            padding: 8px 10px;
            border-radius: 6px;
            background: #172554;
            color: white;
            cursor: pointer;
            font-size: 10px;
        }

        .self-label {
            color: #64748b;
            font-size: 11px;
        }

        .empty {
            text-align: center;
            padding: 35px;
            color: #64748b;
        }

        .pagination {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
            margin-top: 23px;
        }

        .pagination p {
            font-size: 12px;
            color: #64748b;
        }

        .pagination a {
            display: inline-block;
            padding: 9px 13px;
            margin-left: 4px;
            border-radius: 6px;
            background: #f1f5f9;
            color: #334155;
            text-decoration: none;
            font-size: 12px;
        }

        .pagination a:hover {
            background: #2563eb;
            color: white;
        }

        @media(max-width: 1050px) {
            .stats {
                grid-template-columns: repeat(2, 1fr);
            }

            .filters {
                grid-template-columns: 1fr 1fr;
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
                grid-template-columns: 1fr 1fr;
                gap: 9px;
            }

            .stat-card {
                padding: 15px;
            }

            .filters {
                grid-template-columns: 1fr;
            }

            .topbar {
                align-items: flex-start;
                flex-direction: column;
            }
        }
    </style>

</head>

<body>

    <div class="layout">

        <aside class="sidebar">

            <div class="brand">Ethio<span>Hire</span></div>

            <div class="menu-label">ADMIN MENU</div>

            <nav class="nav">

                <a href="../admin_dashboard.php">▦ Dashboard</a>

                <a href="users.php" class="active">👥 Manage All Users</a>

                <a href="job_seekers.php">👤 Job Seekers</a>

                <a href="#">🏢 Employers</a>

                <a href="#">💼 Job Management</a>

                <a href="#">📨 Applications</a>

            </nav>

        </aside>


        <main class="main">

            <header class="topbar">

                <div>
                    <h1>Manage All Users</h1>
                    <p>Monitor and manage all registered EthioHire accounts.</p>
                </div>

                <a href="../admin_dashboard.php" class="back-link">
                    ← Dashboard
                </a>

            </header>


            <?php if ($success !== ''): ?>
                <div class="alert success">
                    <?= adminUserEscape($success) ?>
                </div>
            <?php endif; ?>

            <?php if ($error !== ''): ?>
                <div class="alert error">
                    <?= adminUserEscape($error) ?>
                </div>
            <?php endif; ?>


            <section class="stats">

                <div class="stat-card">
                    <small>Total Users</small>
                    <h2><?= number_format((int)$stats['total']) ?></h2>
                </div>

                <div class="stat-card">
                    <small>Active Accounts</small>
                    <h2><?= number_format((int)$stats['active']) ?></h2>
                </div>

                <div class="stat-card">
                    <small>Inactive Accounts</small>
                    <h2><?= number_format((int)$stats['inactive']) ?></h2>
                </div>

                <div class="stat-card">
                    <small>Blocked Accounts</small>
                    <h2><?= number_format((int)$stats['blocked']) ?></h2>
                </div>

            </section>


            <section class="card">

                <div class="card-heading">
                    <h2>Registered Users</h2>
                    <p>Search, filter and manage account status.</p>
                </div>


                <form method="GET" class="filters">

                    <input
                        type="search"
                        name="search"
                        placeholder="Search name, email or phone..."
                        value="<?= adminUserEscape($search) ?>">

                    <select name="role">
                        <option value="">All Roles</option>
                        <option value="admin" <?= $role === 'admin' ? 'selected' : '' ?>>Admin</option>
                        <option value="employer" <?= $role === 'employer' ? 'selected' : '' ?>>Employer</option>
                        <option value="job_seeker" <?= $role === 'job_seeker' ? 'selected' : '' ?>>Job Seeker</option>
                    </select>

                    <select name="status">
                        <option value="">All Statuses</option>
                        <option value="active" <?= $status === 'active' ? 'selected' : '' ?>>Active</option>
                        <option value="inactive" <?= $status === 'inactive' ? 'selected' : '' ?>>Inactive</option>
                        <option value="blocked" <?= $status === 'blocked' ? 'selected' : '' ?>>Blocked</option>
                    </select>

                    <button type="submit">Filter</button>

                </form>


                <a href="users.php" class="reset">↻ Clear Filters</a>


                <div class="table-wrapper">

                    <table>

                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>User</th>
                                <th>Phone</th>
                                <th>Role</th>
                                <th>Status</th>
                                <th>Registered</th>
                                <th>Manage Status</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php if (empty($users)): ?>

                                <tr>
                                    <td colspan="7" class="empty">
                                        No users found.
                                    </td>
                                </tr>

                            <?php else: ?>

                                <?php foreach ($users as $user): ?>

                                    <tr>

                                        <td>#<?= (int)$user['id'] ?></td>

                                        <td>
                                            <div class="user-name">
                                                <?= adminUserEscape($user['full_name']) ?>
                                            </div>

                                            <div class="user-email">
                                                <?= adminUserEscape($user['email']) ?>
                                            </div>
                                        </td>

                                        <td>
                                            <?= adminUserEscape($user['phone'] ?: 'N/A') ?>
                                        </td>

                                        <td>
                                            <span class="role">
                                                <?= adminUserEscape(ucwords(str_replace('_', ' ', $user['role']))) ?>
                                            </span>
                                        </td>

                                        <td>
                                            <span class="status status-<?= adminUserEscape($user['status']) ?>">
                                                <?= adminUserEscape(ucfirst($user['status'])) ?>
                                            </span>
                                        </td>

                                        <td>
                                            <?= adminUserEscape(
                                                date('M d, Y', strtotime($user['created_at']))
                                            ) ?>
                                        </td>

                                        <td>

                                            <?php if ((int)$user['id'] === $adminId): ?>

                                                <span class="self-label">Your account</span>

                                            <?php else: ?>

                                                <form method="POST" class="action-form"
                                                    onsubmit="return confirm('Are you sure you want to update this account status?');">

                                                    <input
                                                        type="hidden"
                                                        name="csrf_token"
                                                        value="<?= adminUserEscape(csrf_token()) ?>">

                                                    <input
                                                        type="hidden"
                                                        name="user_id"
                                                        value="<?= (int)$user['id'] ?>">

                                                    <select name="status" required>
                                                        <option value="active"
                                                            <?= $user['status'] === 'active' ? 'selected' : '' ?>>
                                                            Active
                                                        </option>

                                                        <option value="inactive"
                                                            <?= $user['status'] === 'inactive' ? 'selected' : '' ?>>
                                                            Inactive
                                                        </option>

                                                        <option value="blocked"
                                                            <?= $user['status'] === 'blocked' ? 'selected' : '' ?>>
                                                            Blocked
                                                        </option>
                                                    </select>

                                                    <button type="submit">Save</button>

                                                </form>

                                            <?php endif; ?>

                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            <?php endif; ?>

                        </tbody>

                    </table>

                </div>


                <div class="pagination">

                    <p>
                        Showing <?= count($users) ?> of
                        <?= number_format($totalUsers) ?> users.
                        Page <?= $page ?> of <?= $totalPages ?>.
                    </p>

                    <div>

                        <?php if ($page > 1): ?>
                            <a href="<?= adminUserEscape(adminUsersPageUrl($page - 1)) ?>">
                                Previous
                            </a>
                        <?php endif; ?>

                        <?php if ($page < $totalPages): ?>
                            <a href="<?= adminUserEscape(adminUsersPageUrl($page + 1)) ?>">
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