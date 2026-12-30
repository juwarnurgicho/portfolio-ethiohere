<?php

require_once __DIR__ . '/app/config/app.php';
require_once __DIR__ . '/app/helpers/functions.php';
require_once __DIR__ . '/app/config/session.php';
require_once __DIR__ . '/app/config/database.php';
require_once __DIR__ . '/app/helpers/auth.php';

require_role('job_seeker');

$user = current_user();
$connection = db();

$stats = [
    'applications' => 0,
    'pending' => 0,
    'shortlisted' => 0,
    'saved_jobs' => 0
];

try {
    $stmt = $connection->prepare(
        "SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN a.status = 'pending' THEN 1 ELSE 0 END) AS pending,
            SUM(CASE WHEN a.status = 'shortlisted' THEN 1 ELSE 0 END) AS shortlisted
         FROM applications a
         INNER JOIN job_seekers js ON js.id = a.job_seeker_id
         WHERE js.user_id = :user_id"
    );

    $stmt->execute(['user_id' => $user['id']]);
    $result = $stmt->fetch();

    if ($result) {
        $stats['applications'] = (int) $result['total'];
        $stats['pending'] = (int) $result['pending'];
        $stats['shortlisted'] = (int) $result['shortlisted'];
    }

    $stmt = $connection->prepare(
        "SELECT COUNT(*)
         FROM saved_jobs sj
         INNER JOIN job_seekers js ON js.id = sj.job_seeker_id
         WHERE js.user_id = :user_id"
    );

    $stmt->execute(['user_id' => $user['id']]);
    $stats['saved_jobs'] = (int) $stmt->fetchColumn();
} catch (Throwable $exception) {
    error_log('Job Seeker Dashboard: ' . $exception->getMessage());
}

$pageTitle = 'Job Seeker Dashboard';

require_once __DIR__ . '/includes/header.php';

?>

<style>
    .job-dashboard {
        background: #f4f7fb;
        min-height: 85vh;
        padding: 35px 0 60px;
    }

    .job-layout {
        display: grid;
        grid-template-columns: 250px minmax(0, 1fr);
        gap: 25px;
    }

    .job-sidebar,
    .job-panel,
    .job-stat {
        background: #fff;
        border-radius: 15px;
        box-shadow: 0 5px 25px rgba(15, 23, 42, .05);
    }

    .job-sidebar {
        padding: 25px 18px;
        align-self: start;
        position: sticky;
        top: 20px;
    }

    .job-sidebar h2 {
        color: #172554;
        font-size: 23px;
        margin-bottom: 5px;
    }

    .job-sidebar>p {
        color: #94a3b8;
        font-size: 12px;
        margin-bottom: 25px;
    }

    .job-menu {
        display: flex;
        flex-direction: column;
        gap: 8px;
    }

    .job-menu a {
        padding: 13px;
        border-radius: 9px;
        text-decoration: none;
        color: #475569;
        font-size: 14px;
        font-weight: 600;
    }

    .job-menu a:hover,
    .job-menu a.active {
        background: #eff6ff;
        color: #2563eb;
    }

    .job-main {
        min-width: 0;
    }

    .job-topbar {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 25px;
        gap: 15px;
    }

    .job-topbar h1 {
        color: #172554;
        font-size: 27px;
    }

    .job-topbar p {
        color: #64748b;
        font-size: 14px;
    }

    .job-avatar {
        width: 48px;
        height: 48px;
        border-radius: 50%;
        background: #dbeafe;
        color: #1d4ed8;
        display: grid;
        place-items: center;
        font-weight: 800;
        font-size: 20px;
    }

    .job-welcome {
        background: linear-gradient(120deg, #172554, #2563eb);
        color: white;
        padding: 32px;
        border-radius: 16px;
        margin-bottom: 25px;
    }

    .job-welcome h2 {
        font-size: 25px;
        margin-bottom: 10px;
    }

    .job-welcome p {
        color: #dbeafe;
        line-height: 1.7;
    }

    .job-stats {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 15px;
        margin-bottom: 25px;
    }

    .job-stat {
        padding: 22px;
    }

    .job-stat span {
        font-size: 25px;
    }

    .job-stat h3 {
        color: #172554;
        font-size: 27px;
        margin: 12px 0 5px;
    }

    .job-stat p {
        color: #64748b;
        font-size: 13px;
    }

    .job-panel {
        padding: 25px;
        margin-bottom: 22px;
    }

    .job-panel h2 {
        color: #172554;
        font-size: 19px;
        margin-bottom: 18px;
    }

    .job-actions {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 15px;
    }

    .job-action {
        border: 1px solid #e2e8f0;
        padding: 20px;
        border-radius: 12px;
        text-decoration: none;
        transition: .2s;
    }

    .job-action:hover {
        border-color: #93c5fd;
        background: #f8fbff;
        transform: translateY(-2px);
    }

    .job-action strong {
        display: block;
        color: #1e293b;
        margin-bottom: 7px;
    }

    .job-action small {
        color: #64748b;
    }

    .job-logout {
        margin-top: 25px;
    }

    .job-logout button {
        width: 100%;
    }

    @media(max-width:1000px) {
        .job-layout {
            grid-template-columns: 1fr;
        }

        .job-sidebar {
            position: static;
        }

        .job-stats {
            grid-template-columns: repeat(2, 1fr);
        }
    }

    @media(max-width:600px) {

        .job-stats,
        .job-actions {
            grid-template-columns: 1fr;
        }

        .job-welcome {
            padding: 23px;
        }

        .job-topbar h1 {
            font-size: 21px;
        }
    }
</style>

<section class="job-dashboard">
    <div class="container">
        <div class="job-layout">

            <aside class="job-sidebar">
                <h2>EthioHire</h2>
                <p>Job Seeker Workspace</p>

                <nav class="job-menu">
                    <a class="active" href="<?= e(url('job_seeker_dashboard.php')) ?>">🏠 Overview</a>
                    <a href="<?= e(url('jobs.php')) ?>">💼 Find Jobs</a>
                    <a href="<?= e(url('job_seeker/applications.php')) ?>">📋 My Applications</a>
                    <a href="<?= e(url('job_seeker/saved_jobs.php')) ?>">⭐ Saved Jobs</a>
                    <a href="<?= e(url('job_seeker/resume.php')) ?>">📄 My Resume</a>
                    <a href="<?= e(url('job_seeker/profile.php')) ?>">👤 My Profile</a>
                </nav>

                <form class="job-logout" method="POST"
                    action="<?= e(url('logout.php')) ?>">
                    <input type="hidden" name="csrf_token"
                        value="<?= e(csrf_token()) ?>">
                    <button class="btn btn-primary" type="submit">
                        ↪ Logout
                    </button>
                </form>
            </aside>

            <main class="job-main">

                <div class="job-topbar">
                    <div>
                        <h1>Job Seeker Dashboard</h1>
                        <p>Manage your career and job applications.</p>
                    </div>

                    <div class="job-avatar">
                        <?= e(strtoupper(substr($user['name'], 0, 1))) ?>
                    </div>
                </div>

                <div class="job-welcome">
                    <h2>Welcome back, <?= e($user['name']) ?>! 👋</h2>
                    <p>
                        Discover new opportunities, manage your applications
                        and take the next step in your career.
                    </p>
                </div>

                <div class="job-stats">

                    <div class="job-stat">
                        <span>📋</span>
                        <h3><?= $stats['applications'] ?></h3>
                        <p>Total Applications</p>
                    </div>

                    <div class="job-stat">
                        <span>⏳</span>
                        <h3><?= $stats['pending'] ?></h3>
                        <p>Pending Applications</p>
                    </div>

                    <div class="job-stat">
                        <span>⭐</span>
                        <h3><?= $stats['shortlisted'] ?></h3>
                        <p>Shortlisted</p>
                    </div>

                    <div class="job-stat">
                        <span>❤️</span>
                        <h3><?= $stats['saved_jobs'] ?></h3>
                        <p>Saved Jobs</p>
                    </div>

                </div>

                <section class="job-panel">
                    <h2>Quick Actions</h2>

                    <div class="job-actions">

                        <a class="job-action" href="<?= e(url('jobs.php')) ?>">
                            <strong>🔍 Find Jobs</strong>
                            <small>Explore available job opportunities.</small>
                        </a>

                        <a class="job-action"
                            href="<?= e(url('job_seeker/applications.php')) ?>">
                            <strong>📋 My Applications</strong>
                            <small>Track your job application status.</small>
                        </a>

                        <a class="job-action"
                            href="<?= e(url('job_seeker/resume.php')) ?>">
                            <strong>📄 Upload Resume</strong>
                            <small>Manage your professional CV.</small>
                        </a>

                        <a class="job-action"
                            href="<?= e(url('job_seeker/profile.php')) ?>">
                            <strong>👤 Update Profile</strong>
                            <small>Keep your information up to date.</small>
                        </a>

                    </div>
                </section>

                <section class="job-panel">
                    <h2>Career Dashboard</h2>
                    <p style="color:#64748b;line-height:1.8">
                        Your dashboard is ready. Next we will implement
                        dynamic job searching, applications, CV uploads
                        and profile management.
                    </p>
                </section>

            </main>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>