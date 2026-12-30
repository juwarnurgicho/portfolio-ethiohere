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

$pdo = db();
$userId = (int) $_SESSION['user_id'];

/* Find employer profile */
$stmt = $pdo->prepare(
    "SELECT id FROM employers WHERE user_id = ? LIMIT 1"
);
$stmt->execute([$userId]);
$employer = $stmt->fetch();

if (!$employer) {
    exit('Employer profile not found.');
}

$employerId = (int) $employer['id'];

/* CSRF token */
if (empty($_SESSION['applicants_csrf'])) {
    $_SESSION['applicants_csrf'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['applicants_csrf'];

$message = '';
$messageType = 'success';

/* Update application status */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (!hash_equals($csrfToken, $token)) {
        http_response_code(403);
        exit('Invalid security token. Please refresh the page.');
    }

    $applicationId = (int) ($_POST['application_id'] ?? 0);
    $newStatus = $_POST['status'] ?? '';

    $allowedStatuses = [
        'pending',
        'reviewed',
        'shortlisted',
        'accepted',
        'rejected'
    ];

    if (!in_array($newStatus, $allowedStatuses, true)) {
        $message = 'Invalid application status.';
        $messageType = 'error';
    } else {
        try {
            $update = $pdo->prepare(
                "UPDATE applications AS a
                 INNER JOIN jobs AS j ON j.id = a.job_id
                 SET a.status = ?, a.updated_at = NOW()
                 WHERE a.id = ? AND j.employer_id = ?"
            );

            $update->execute([
                $newStatus,
                $applicationId,
                $employerId
            ]);

            if ($update->rowCount() > 0) {
                $message = 'Application status updated successfully.';
            } else {
                $message = 'No application was updated. Check the application.';
                $messageType = 'error';
            }
        } catch (PDOException $exception) {
            error_log('Application status update error: ' . $exception->getMessage());
            $message = 'Could not update application status.';
            $messageType = 'error';
        }
    }
}

/* Search and filter */
$search = trim($_GET['search'] ?? '');
$statusFilter = trim($_GET['status'] ?? '');

$allowedFilters = [
    'pending',
    'reviewed',
    'shortlisted',
    'accepted',
    'rejected'
];

$sql = "
    SELECT
        a.id AS application_id,
        a.status AS application_status,
        a.applied_at AS application_date,
        a.cover_letter AS cover_letter,

        j.id AS job_id,
        j.title AS job_title,

        u.full_name AS applicant_name,
        u.email AS applicant_email,

        r.id AS resume_id,
        r.resume_title AS resume_title

    FROM applications AS a

    INNER JOIN jobs AS j
        ON j.id = a.job_id

    INNER JOIN job_seekers AS js
        ON js.id = a.job_seeker_id

    INNER JOIN users AS u
        ON u.id = js.user_id

    LEFT JOIN resumes AS r
        ON r.id = a.resume_id
       AND r.job_seeker_id = js.id

    WHERE j.employer_id = :employer_id
";

$params = [
    'employer_id' => $employerId
];

if ($search !== '') {
    $sql .= " AND (
        u.full_name LIKE :search_name
        OR u.email LIKE :search_email
        OR j.title LIKE :search_job
    )";

    $searchValue = '%' . $search . '%';

    $params['search_name'] = $searchValue;
    $params['search_email'] = $searchValue;
    $params['search_job'] = $searchValue;
}

if (in_array($statusFilter, $allowedFilters, true)) {
    $sql .= " AND a.status = :status_filter";
    $params['status_filter'] = $statusFilter;
}

$sql .= " ORDER BY a.applied_at DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$applicants = $stmt->fetchAll();

/* Dashboard statistics */
$statsQuery = $pdo->prepare("
    SELECT
        COUNT(a.id) AS total_applications,
        SUM(CASE WHEN a.status = 'pending' THEN 1 ELSE 0 END) AS pending_count,
        SUM(CASE WHEN a.status = 'shortlisted' THEN 1 ELSE 0 END) AS shortlisted_count,
        SUM(CASE WHEN a.status = 'accepted' THEN 1 ELSE 0 END) AS accepted_count
    FROM applications AS a
    INNER JOIN jobs AS j ON j.id = a.job_id
    WHERE j.employer_id = ?
");

$statsQuery->execute([$employerId]);
$stats = $statsQuery->fetch();

$pageTitle = 'Manage Applicants';

require_once __DIR__ . '/../includes/header.php';

function applicant_status_class(string $status): string
{
    $classes = [
        'pending' => 'pending',
        'reviewed' => 'reviewed',
        'shortlisted' => 'shortlisted',
        'accepted' => 'accepted',
        'rejected' => 'rejected'
    ];

    return $classes[$status] ?? 'pending';
}
?>

<style>
    .applicants-page {
        min-height: 80vh;
        padding: 45px 0;
        background: #f3f6fb;
    }

    .applicants-container {
        width: min(1250px, 94%);
        margin: auto;
    }

    .applicants-heading {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 20px;
        margin-bottom: 28px;
    }

    .applicants-heading h1 {
        color: #172554;
        font-size: 32px;
        margin-bottom: 8px;
    }

    .applicants-heading p {
        color: #64748b;
    }

    .applicant-stats {
        display: grid;
        grid-template-columns: repeat(4, 1fr);
        gap: 18px;
        margin-bottom: 28px;
    }

    .applicant-stat {
        background: white;
        padding: 23px;
        border-radius: 15px;
        box-shadow: 0 5px 20px rgba(15, 23, 42, .04);
    }

    .applicant-stat h2 {
        font-size: 29px;
        color: #1d4ed8;
        margin-bottom: 7px;
    }

    .applicant-stat p {
        color: #64748b;
    }

    .applicant-card {
        background: white;
        border-radius: 17px;
        padding: 25px;
        box-shadow: 0 5px 20px rgba(15, 23, 42, .04);
    }

    .applicant-toolbar {
        display: flex;
        justify-content: space-between;
        gap: 15px;
        flex-wrap: wrap;
        margin-bottom: 22px;
    }

    .applicant-toolbar form {
        display: flex;
        gap: 10px;
        flex-wrap: wrap;
    }

    .applicant-toolbar input,
    .applicant-toolbar select {
        padding: 11px 13px;
        border: 1px solid #cbd5e1;
        border-radius: 8px;
    }

    .applicant-btn {
        border: 0;
        border-radius: 8px;
        padding: 10px 15px;
        background: #2563eb;
        color: white;
        text-decoration: none;
        cursor: pointer;
        font-weight: 600;
    }

    .applicant-btn:hover {
        background: #1d4ed8;
    }

    .applicant-table-wrap {
        overflow-x: auto;
    }

    .applicant-table {
        width: 100%;
        min-width: 850px;
        border-collapse: collapse;
    }

    .applicant-table th,
    .applicant-table td {
        padding: 16px 12px;
        border-bottom: 1px solid #e2e8f0;
        text-align: left;
        vertical-align: middle;
    }

    .applicant-table th {
        color: #475569;
        background: #f8fafc;
    }

    .applicant-table td {
        color: #334155;
    }

    .status-badge {
        display: inline-block;
        padding: 6px 11px;
        border-radius: 20px;
        font-size: 12px;
        font-weight: 700;
        text-transform: capitalize;
    }

    .status-badge.pending {
        background: #fef3c7;
        color: #92400e;
    }

    .status-badge.reviewed {
        background: #dbeafe;
        color: #1e40af;
    }

    .status-badge.shortlisted {
        background: #ede9fe;
        color: #6d28d9;
    }

    .status-badge.accepted {
        background: #dcfce7;
        color: #166534;
    }

    .status-badge.rejected {
        background: #fee2e2;
        color: #991b1b;
    }

    .status-form {
        display: flex;
        gap: 7px;
    }

    .status-form select {
        max-width: 125px;
        padding: 8px;
        border: 1px solid #cbd5e1;
        border-radius: 7px;
    }

    .resume-link {
        color: #2563eb;
        font-weight: 600;
        text-decoration: none;
    }

    .resume-missing {
        color: #94a3b8;
    }

    .applicant-alert {
        padding: 14px 17px;
        border-radius: 9px;
        margin-bottom: 20px;
    }

    .applicant-alert.success {
        background: #dcfce7;
        color: #166534;
    }

    .applicant-alert.error {
        background: #fee2e2;
        color: #991b1b;
    }

    .applicant-empty {
        text-align: center;
        padding: 40px 15px;
        color: #64748b;
    }

    @media(max-width: 800px) {
        .applicant-stats {
            grid-template-columns: repeat(2, 1fr);
        }
    }

    @media(max-width: 550px) {
        .applicants-heading {
            align-items: flex-start;
            flex-direction: column;
        }

        .applicant-stats {
            grid-template-columns: 1fr 1fr;
            gap: 10px;
        }

        .applicant-card {
            padding: 15px;
        }
    }
</style>

<section class="applicants-page">
    <div class="applicants-container">

        <div class="applicants-heading">
            <div>
                <h1>Applicants Management</h1>
                <p>Review candidates who applied for your job opportunities.</p>
            </div>

            <a href="<?= e(url('employer_dashboard.php')) ?>"
                class="applicant-btn">
                Back to Dashboard
            </a>
        </div>

        <?php if ($message !== ''): ?>
            <div class="applicant-alert <?= e($messageType) ?>">
                <?= e($message) ?>
            </div>
        <?php endif; ?>

        <div class="applicant-stats">
            <div class="applicant-stat">
                <h2><?= (int) ($stats['total_applications'] ?? 0) ?></h2>
                <p>Total Applicants</p>
            </div>

            <div class="applicant-stat">
                <h2><?= (int) ($stats['pending_count'] ?? 0) ?></h2>
                <p>Pending Reviews</p>
            </div>

            <div class="applicant-stat">
                <h2><?= (int) ($stats['shortlisted_count'] ?? 0) ?></h2>
                <p>Shortlisted</p>
            </div>

            <div class="applicant-stat">
                <h2><?= (int) ($stats['accepted_count'] ?? 0) ?></h2>
                <p>Accepted</p>
            </div>
        </div>

        <div class="applicant-card">

            <div class="applicant-toolbar">
                <h2>Applications</h2>

                <form method="GET">
                    <input
                        type="text"
                        name="search"
                        placeholder="Search applicant or job..."
                        value="<?= e($search) ?>">

                    <select name="status">
                        <option value="">All Statuses</option>
                        <?php foreach ($allowedFilters as $filter): ?>
                            <option
                                value="<?= e($filter) ?>"
                                <?= $statusFilter === $filter ? 'selected' : '' ?>>
                                <?= e(ucfirst($filter)) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>

                    <button class="applicant-btn" type="submit">
                        Search
                    </button>
                </form>
            </div>

            <?php if (empty($applicants)): ?>

                <div class="applicant-empty">
                    <h3>No Applications Found</h3>
                    <p>Applications will appear here when candidates apply for your jobs.</p>
                </div>

            <?php else: ?>

                <div class="applicant-table-wrap">
                    <table class="applicant-table">
                        <thead>
                            <tr>
                                <th>Applicant</th>
                                <th>Email</th>
                                <th>Job Title</th>
                                <th>Applied Date</th>
                                <th>CV</th>
                                <th>Status</th>
                                <th>Update Status</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php foreach ($applicants as $applicant): ?>
                                <tr>
                                    <td>
                                        <strong>
                                            <?= e($applicant['applicant_name']) ?>
                                        </strong>
                                    </td>

                                    <td>
                                        <?= e($applicant['applicant_email']) ?>
                                    </td>

                                    <td>
                                        <?= e($applicant['job_title']) ?>
                                    </td>

                                    <td>
                                        <?= e(date(
                                            'M d, Y',
                                            strtotime($applicant['application_date'])
                                        )) ?>
                                    </td>

                                    <td>
                                        <?php if (!empty($applicant['resume_id'])): ?>
                                            <a class="resume-link"
                                                href="<?= e(url(
                                                            'employer/download_resume.php?id=' .
                                                                (int) $applicant['resume_id']
                                                        )) ?>">
                                                Download CV
                                            </a>
                                        <?php else: ?>
                                            <span class="resume-missing">No CV attached</span>
                                        <?php endif; ?>
                                    </td>

                                    <td>
                                        <span class="status-badge <?= e(
                                                                        applicant_status_class(
                                                                            $applicant['application_status']
                                                                        )
                                                                    ) ?>">
                                            <?= e($applicant['application_status']) ?>
                                        </span>
                                    </td>

                                    <td>
                                        <form method="POST" class="status-form">
                                            <input type="hidden"
                                                name="csrf_token"
                                                value="<?= e($csrfToken) ?>">

                                            <input type="hidden"
                                                name="application_id"
                                                value="<?= (int) $applicant['application_id'] ?>">

                                            <select name="status">
                                                <?php foreach ($allowedFilters as $filter): ?>
                                                    <option
                                                        value="<?= e($filter) ?>"
                                                        <?= $applicant['application_status'] === $filter ? 'selected' : '' ?>>
                                                        <?= e(ucfirst($filter)) ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>

                                            <button type="submit" class="applicant-btn">
                                                Save
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

            <?php endif; ?>

        </div>
    </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>