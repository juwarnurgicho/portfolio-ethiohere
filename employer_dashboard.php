<?php

require_once __DIR__ . '/app/config/app.php';
require_once __DIR__ . '/app/helpers/functions.php';
require_once __DIR__ . '/app/config/database.php';
require_once __DIR__ . '/app/config/session.php';
require_once __DIR__ . '/app/helpers/auth.php';

require_role('employer');

$user = current_user();
$pdo = db();

/*
|--------------------------------------------------------------------------
| Get Employer and Company Information
|--------------------------------------------------------------------------
*/

$employerQuery = $pdo->prepare("
    SELECT
        e.id AS employer_id,
        e.position,
        e.company_id,
        c.company_name,
        c.industry,
        c.address,
        c.country,
        c.verification_status
    FROM employers e
    LEFT JOIN companies c ON c.id = e.company_id
    WHERE e.user_id = :user_id
    LIMIT 1
");

$employerQuery->execute([
    'user_id' => $user['id']
]);

$employer = $employerQuery->fetch();

if (!$employer) {
    exit('Employer profile not found. Please contact the administrator.');
}

$employerId = (int) $employer['employer_id'];

/*
|--------------------------------------------------------------------------
| Dashboard Statistics
|--------------------------------------------------------------------------
*/

// Total jobs
$totalJobsQuery = $pdo->prepare("
    SELECT COUNT(*)
    FROM jobs
    WHERE employer_id = :employer_id
");

$totalJobsQuery->execute([
    'employer_id' => $employerId
]);

$totalJobs = (int) $totalJobsQuery->fetchColumn();


// Total applicants
$totalApplicantsQuery = $pdo->prepare("
    SELECT COUNT(*)
    FROM applications a
    INNER JOIN jobs j ON j.id = a.job_id
    WHERE j.employer_id = :employer_id
");

$totalApplicantsQuery->execute([
    'employer_id' => $employerId
]);

$totalApplicants = (int) $totalApplicantsQuery->fetchColumn();


// Pending applications
$pendingQuery = $pdo->prepare("
    SELECT COUNT(*)
    FROM applications a
    INNER JOIN jobs j ON j.id = a.job_id
    WHERE j.employer_id = :employer_id
    AND a.status = 'pending'
");

$pendingQuery->execute([
    'employer_id' => $employerId
]);

$pendingApplications = (int) $pendingQuery->fetchColumn();


/*
|--------------------------------------------------------------------------
| Recent Job Posts
|--------------------------------------------------------------------------
*/

$recentJobsQuery = $pdo->prepare("
    SELECT
        j.id,
        j.title,
        j.location,
        j.country,
        j.employment_type,
        j.status,
        j.created_at,
        (
            SELECT COUNT(*)
            FROM applications a
            WHERE a.job_id = j.id
        ) AS applicant_count
    FROM jobs j
    WHERE j.employer_id = :employer_id
    ORDER BY j.created_at DESC
    LIMIT 5
");

$recentJobsQuery->execute([
    'employer_id' => $employerId
]);

$recentJobs = $recentJobsQuery->fetchAll();

$pageTitle = 'Employer Dashboard';

require_once __DIR__ . '/includes/header.php';

?>

<style>
    .employer-dashboard {
        background: #f4f7fb;
        min-height: 85vh;
        padding: 35px 0 60px;
    }

    .employer-layout {
        display: grid;
        grid-template-columns: 250px minmax(0, 1fr);
        gap: 25px;
        align-items: start;
    }

    .employer-sidebar {
        background: #fff;
        border-radius: 16px;
        padding: 25px 18px;
        box-shadow: 0 5px 25px rgba(15, 23, 42, .05);
        position: sticky;
        top: 20px;
    }

    .employer-sidebar h3 {
        color: #172554;
        font-size: 22px;
        margin: 0 0 8px;
    }

    .sidebar-description {
        color: #94a3b8;
        font-size: 13px;
        margin-bottom: 28px;
    }

    .sidebar-label {
        color: #94a3b8;
        font-size: 11px;
        font-weight: 700;
        letter-spacing: 1px;
        margin: 20px 10px 12px;
    }

    .employer-menu {
        display: flex;
        flex-direction: column;
        gap: 7px;
    }

    .employer-menu a {
        display: flex;
        align-items: center;
        gap: 12px;
        padding: 13px;
        border-radius: 9px;
        text-decoration: none;
        color: #475569;
        font-size: 14px;
        font-weight: 600;
        transition: .2s;
    }

    .employer-menu a:hover,
    .employer-menu a.active {
        background: #eff6ff;
        color: #2563eb;
    }

    .menu-icon {
        font-size: 18px;
    }

    .sidebar-logout {
        margin-top: 25px;
    }

    .sidebar-logout button {
        width: 100%;
        cursor: pointer;
        border: none;
    }

    .employer-main {
        min-width: 0;
    }

    .dashboard-topbar {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 15px;
        margin-bottom: 25px;
    }

    .dashboard-topbar h1 {
        color: #172554;
        font-size: 28px;
        margin: 0 0 7px;
    }

    .dashboard-topbar p {
        color: #64748b;
        margin: 0;
    }

    .employer-avatar {
        width: 50px;
        height: 50px;
        border-radius: 50%;
        background: #dbeafe;
        color: #1d4ed8;
        display: flex;
        justify-content: center;
        align-items: center;
        font-size: 20px;
        font-weight: 700;
    }

    .employer-welcome {
        background: linear-gradient(120deg, #172554, #2563eb);
        color: white;
        border-radius: 17px;
        padding: 35px;
        margin-bottom: 25px;
    }

    .welcome-tag {
        display: inline-block;
        background: rgba(255, 255, 255, .17);
        padding: 7px 13px;
        border-radius: 20px;
        font-size: 12px;
        margin-bottom: 15px;
    }

    .employer-welcome h2 {
        font-size: 27px;
        margin: 0 0 12px;
    }

    .employer-welcome p {
        color: #dbeafe;
        line-height: 1.7;
        margin: 0;
    }

    .employer-stats {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 18px;
        margin-bottom: 25px;
    }

    .employer-stat-card {
        background: white;
        padding: 23px;
        border-radius: 15px;
        box-shadow: 0 5px 20px rgba(15, 23, 42, .04);
    }

    .stat-card-top {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 20px;
    }

    .stat-icon {
        width: 45px;
        height: 45px;
        display: flex;
        align-items: center;
        justify-content: center;
        background: #eff6ff;
        border-radius: 11px;
        font-size: 21px;
    }

    .stat-status {
        font-size: 11px;
        background: #f1f5f9;
        color: #64748b;
        padding: 6px 10px;
        border-radius: 20px;
    }

    .employer-stat-card h3 {
        color: #172554;
        font-size: 29px;
        margin: 0 0 5px;
    }

    .employer-stat-card p {
        color: #64748b;
        font-size: 13px;
        margin: 0;
    }

    .employer-panel {
        background: white;
        padding: 25px;
        border-radius: 15px;
        margin-bottom: 22px;
        box-shadow: 0 5px 20px rgba(15, 23, 42, .04);
    }

    .panel-heading {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 10px;
        margin-bottom: 20px;
    }

    .panel-heading h2 {
        color: #172554;
        font-size: 19px;
        margin: 0;
    }

    .panel-heading a {
        color: #2563eb;
        text-decoration: none;
        font-size: 13px;
        font-weight: 600;
    }

    .quick-actions {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 15px;
    }

    .quick-action {
        display: flex;
        align-items: center;
        gap: 14px;
        padding: 17px;
        border: 1px solid #e2e8f0;
        border-radius: 11px;
        text-decoration: none;
        transition: .2s;
    }

    .quick-action:hover {
        border-color: #93c5fd;
        background: #f8fbff;
        transform: translateY(-2px);
    }

    .quick-action-icon {
        width: 45px;
        height: 45px;
        display: flex;
        align-items: center;
        justify-content: center;
        background: #eff6ff;
        border-radius: 10px;
        font-size: 21px;
    }

    .quick-action strong {
        display: block;
        color: #1e293b;
        font-size: 14px;
        margin-bottom: 5px;
    }

    .quick-action small {
        color: #94a3b8;
        font-size: 12px;
    }

    .table-wrapper {
        width: 100%;
        overflow-x: auto;
    }

    .jobs-table {
        width: 100%;
        border-collapse: collapse;
        min-width: 650px;
    }

    .jobs-table th {
        background: #f8fafc;
        color: #475569;
        text-align: left;
        padding: 15px;
        font-size: 13px;
    }

    .jobs-table td {
        padding: 16px 15px;
        border-bottom: 1px solid #e2e8f0;
        color: #475569;
        font-size: 13px;
    }

    .jobs-table td:first-child {
        color: #172554;
        font-weight: 600;
    }

    .status-badge {
        display: inline-block;
        padding: 6px 11px;
        border-radius: 20px;
        font-size: 11px;
        font-weight: 700;
        text-transform: capitalize;
        background: #fef3c7;
        color: #92400e;
    }

    .status-badge.approved,
    .status-badge.published {
        background: #dcfce7;
        color: #166534;
    }

    .status-badge.rejected {
        background: #fee2e2;
        color: #991b1b;
    }

    .status-badge.closed {
        background: #e2e8f0;
        color: #475569;
    }

    .empty-state {
        text-align: center;
        padding: 35px 15px;
        color: #64748b;
    }

    .empty-state h3 {
        color: #172554;
        margin-bottom: 8px;
    }

    .company-details {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 15px;
    }

    .company-detail {
        padding: 15px;
        background: #f8fafc;
        border-radius: 10px;
    }

    .company-detail small {
        display: block;
        color: #94a3b8;
        margin-bottom: 7px;
    }

    .company-detail strong {
        color: #172554;
        font-size: 14px;
    }

    @media(max-width:950px) {
        .employer-layout {
            grid-template-columns: 1fr;
        }

        .employer-sidebar {
            position: static;
        }

        .employer-menu {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
    }

    @media(max-width:650px) {
        .employer-dashboard {
            padding: 20px 0 40px;
        }

        .employer-stats,
        .quick-actions,
        .company-details {
            grid-template-columns: 1fr;
        }

        .employer-welcome {
            padding: 23px;
        }

        .employer-welcome h2 {
            font-size: 22px;
        }

        .dashboard-topbar h1 {
            font-size: 22px;
        }

        .employer-panel {
            padding: 18px;
        }

        .employer-menu {
            grid-template-columns: 1fr;
        }
    }
</style>

<section class="employer-dashboard">

    <div class="container">

        <div class="employer-layout">

            <!-- SIDEBAR -->

            <aside class="employer-sidebar">

                <h3>EthioHire</h3>

                <p class="sidebar-description">
                    Employer Workspace
                </p>

                <div class="sidebar-label">MAIN MENU</div>

                <nav class="employer-menu">

                    <a href="<?= e(url('employer_dashboard.php')) ?>"
                        class="active">
                        <span class="menu-icon">🏠</span>
                        Overview
                    </a>

                    <a href="<?= e(url('employer/manage_jobs.php')) ?>">
                        <span class="menu-icon">💼</span>
                        Manage Jobs
                    </a>

                    <a href="<?= e(url('employer/applicants.php')) ?>">
                        <span class="menu-icon">👥</span>
                        Applicants
                    </a>

                    <a href="<?= e(url('employer/company_profile.php')) ?>">
                        <span class="menu-icon">🏢</span>
                        Company Profile
                    </a>

                    <a href="<?= e(url('employer/post_job.php')) ?>">
                        <span class="menu-icon">➕</span>
                        Post New Job
                    </a>

                </nav>

                <div class="sidebar-label">ACCOUNT</div>

                <form class="sidebar-logout"
                    method="POST"
                    action="<?= e(url('logout.php')) ?>">

                    <input type="hidden"
                        name="csrf_token"
                        value="<?= e(csrf_token()) ?>">

                    <button type="submit" class="btn btn-primary">
                        ↪ Logout
                    </button>

                </form>

            </aside>


            <!-- MAIN DASHBOARD -->

            <main class="employer-main">

                <div class="dashboard-topbar">

                    <div>
                        <h1>Employer Dashboard</h1>
                        <p>Manage your recruitment activities.</p>
                    </div>

                    <div class="employer-avatar">
                        <?= e(strtoupper(substr($user['name'], 0, 1))) ?>
                    </div>

                </div>


                <!-- WELCOME BANNER -->

                <section class="employer-welcome">

                    <span class="welcome-tag">
                        EMPLOYER WORKSPACE
                    </span>

                    <h2>
                        Welcome back, <?= e($user['name']) ?>!
                    </h2>

                    <p>
                        Find talented professionals, manage your job
                        opportunities and build your dream team with
                        EthioHire.
                    </p>

                </section>


                <!-- STATISTICS -->

                <div class="employer-stats">

                    <div class="employer-stat-card">

                        <div class="stat-card-top">
                            <div class="stat-icon">💼</div>
                            <span class="stat-status">Total</span>
                        </div>

                        <h3><?= number_format($totalJobs) ?></h3>
                        <p>Total Jobs</p>

                    </div>


                    <div class="employer-stat-card">

                        <div class="stat-card-top">
                            <div class="stat-icon">👥</div>
                            <span class="stat-status">Total</span>
                        </div>

                        <h3><?= number_format($totalApplicants) ?></h3>
                        <p>Total Applicants</p>

                    </div>


                    <div class="employer-stat-card">

                        <div class="stat-card-top">
                            <div class="stat-icon">📋</div>
                            <span class="stat-status">Pending</span>
                        </div>

                        <h3><?= number_format($pendingApplications) ?></h3>
                        <p>Pending Reviews</p>

                    </div>

                </div>


                <!-- QUICK ACTIONS -->

                <section class="employer-panel">

                    <div class="panel-heading">
                        <h2>Quick Actions</h2>
                        <span>Recruitment Tools</span>
                    </div>

                    <div class="quick-actions">

                        <a href="<?= e(url('employer/post_job.php')) ?>"
                            class="quick-action">

                            <div class="quick-action-icon">➕</div>

                            <div>
                                <strong>Post a New Job</strong>
                                <small>Create a job opportunity</small>
                            </div>

                        </a>


                        <a href="<?= e(url('employer/manage_jobs.php')) ?>"
                            class="quick-action">

                            <div class="quick-action-icon">💼</div>

                            <div>
                                <strong>Manage Jobs</strong>
                                <small>View your job advertisements</small>
                            </div>

                        </a>


                        <a href="<?= e(url('employer/applicants.php')) ?>"
                            class="quick-action">

                            <div class="quick-action-icon">👥</div>

                            <div>
                                <strong>View Applicants</strong>
                                <small>Review candidate applications</small>
                            </div>

                        </a>


                        <a href="<?= e(url('employer/company_profile.php')) ?>"
                            class="quick-action">

                            <div class="quick-action-icon">🏢</div>

                            <div>
                                <strong>Company Profile</strong>
                                <small>Manage company information</small>
                            </div>

                        </a>

                    </div>

                </section>


                <!-- RECENT JOBS -->

                <section class="employer-panel">

                    <div class="panel-heading">

                        <h2>Recent Job Posts</h2>

                        <a href="<?= e(url('employer/manage_jobs.php')) ?>">
                            View All Jobs →
                        </a>

                    </div>

                    <?php if (empty($recentJobs)): ?>

                        <div class="empty-state">
                            <h3>No Jobs Posted Yet</h3>
                            <p>
                                Start by creating your first job opportunity.
                            </p>

                            <a href="<?= e(url('employer/post_job.php')) ?>"
                                class="btn btn-primary">
                                + Post Your First Job
                            </a>
                        </div>

                    <?php else: ?>

                        <div class="table-wrapper">

                            <table class="jobs-table">

                                <thead>
                                    <tr>
                                        <th>Job Title</th>
                                        <th>Location</th>
                                        <th>Employment</th>
                                        <th>Applicants</th>
                                        <th>Status</th>
                                        <th>Posted Date</th>
                                    </tr>
                                </thead>

                                <tbody>

                                    <?php foreach ($recentJobs as $job): ?>

                                        <tr>

                                            <td>
                                                <?= e($job['title']) ?>
                                            </td>

                                            <td>
                                                <?= e($job['location'] ?: 'Not specified') ?>
                                            </td>

                                            <td>
                                                <?= e($job['employment_type'] ?: 'Not specified') ?>
                                            </td>

                                            <td>
                                                <?= (int) $job['applicant_count'] ?>
                                            </td>

                                            <td>
                                                <span class="status-badge <?= e(strtolower($job['status'])) ?>">
                                                    <?= e($job['status']) ?>
                                                </span>
                                            </td>

                                            <td>
                                                <?= e(date('M d, Y', strtotime($job['created_at']))) ?>
                                            </td>

                                        </tr>

                                    <?php endforeach; ?>

                                </tbody>

                            </table>

                        </div>

                    <?php endif; ?>

                </section>


                <!-- COMPANY INFORMATION -->

                <section class="employer-panel">

                    <div class="panel-heading">

                        <h2>Company Information</h2>

                        <a href="<?= e(url('employer/company_profile.php')) ?>">
                            Edit Profile →
                        </a>

                    </div>

                    <?php if (!empty($employer['company_name'])): ?>

                        <div class="company-details">

                            <div class="company-detail">
                                <small>Company Name</small>
                                <strong>
                                    <?= e($employer['company_name']) ?>
                                </strong>
                            </div>

                            <div class="company-detail">
                                <small>Industry</small>
                                <strong>
                                    <?= e($employer['industry'] ?: 'Not specified') ?>
                                </strong>
                            </div>

                            <div class="company-detail">
                                <small>Address</small>
                                <strong>
                                    <?= e($employer['address'] ?: 'Not specified') ?>
                                </strong>
                            </div>

                            <div class="company-detail">
                                <small>Country</small>
                                <strong>
                                    <?= e($employer['country'] ?: 'Not specified') ?>
                                </strong>
                            </div>

                            <div class="company-detail">
                                <small>Verification Status</small>
                                <strong>
                                    <?= e($employer['verification_status'] ?: 'Pending') ?>
                                </strong>
                            </div>

                            <div class="company-detail">
                                <small>Employer Position</small>
                                <strong>
                                    <?= e($employer['position'] ?: 'Not specified') ?>
                                </strong>
                            </div>

                        </div>

                    <?php else: ?>

                        <div class="empty-state">

                            <h3>Complete Your Company Profile</h3>

                            <p>
                                Add your company details to help job seekers
                                learn more about your organization.
                            </p>

                            <a href="<?= e(url('employer/company_profile.php')) ?>"
                                class="btn btn-primary">
                                Complete Company Profile
                            </a>

                        </div>

                    <?php endif; ?>

                </section>


            </main>

        </div>

    </div>

</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>