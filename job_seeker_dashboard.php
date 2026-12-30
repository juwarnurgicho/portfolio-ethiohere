<?php

declare(strict_types=1);

require_once __DIR__ . '/app/config/app.php';
require_once __DIR__ . '/app/helpers/functions.php';
require_once __DIR__ . '/app/config/session.php';
require_once __DIR__ . '/app/config/database.php';
require_once __DIR__ . '/app/helpers/auth.php';
require_once __DIR__ . '/app/helpers/csrf.php';

require_role('job_seeker');

$user = current_user();
$connection = db();

$error = '';
$jobSeekerId = null;

$stats = [
    'applications' => 0,
    'saved_jobs' => 0,
    'resumes' => 0
];

try {

    // Find the logged-in Job Seeker profile.
    $statement = $connection->prepare(
        "SELECT id
         FROM job_seekers
         WHERE user_id = :user_id
         LIMIT 1"
    );

    $statement->execute([
        'user_id' => $user['id']
    ]);

    $profile = $statement->fetch();

    if (!$profile) {
        throw new RuntimeException('Job seeker profile not found.');
    }

    $jobSeekerId = (int) $profile['id'];

    // Total applications.
    $statement = $connection->prepare(
        "SELECT COUNT(*)
         FROM applications
         WHERE job_seeker_id = :id"
    );

    $statement->execute(['id' => $jobSeekerId]);

    $stats['applications'] = (int) $statement->fetchColumn();

    // Saved jobs.
    $statement = $connection->prepare(
        "SELECT COUNT(*)
         FROM saved_jobs
         WHERE job_seeker_id = :id"
    );

    $statement->execute(['id' => $jobSeekerId]);

    $stats['saved_jobs'] = (int) $statement->fetchColumn();

    // Uploaded resumes.
    $statement = $connection->prepare(
        "SELECT COUNT(*)
         FROM resumes
         WHERE job_seeker_id = :id"
    );

    $statement->execute(['id' => $jobSeekerId]);

    $stats['resumes'] = (int) $statement->fetchColumn();
} catch (Throwable $exception) {

    error_log(
        'Job Seeker Dashboard Error: ' .
            $exception->getMessage()
    );

    $error = 'Unable to load dashboard information. Please try again.';
}

$pageTitle = 'Job Seeker Dashboard';

require_once __DIR__ . '/includes/header.php';

?>

<style>
    /* =========================================
   JOB SEEKER DASHBOARD
========================================= */

    .js-dashboard {
        background: #f4f7fc;
        min-height: 85vh;
        padding: 35px 0 60px;
    }

    .js-container {
        max-width: 1250px;
        margin: auto;
    }

    .js-layout {
        display: grid;
        grid-template-columns: 250px minmax(0, 1fr);
        gap: 25px;
        align-items: start;
    }

    /* SIDEBAR */

    .js-sidebar {
        background: #fff;
        padding: 25px 18px;
        border-radius: 17px;
        box-shadow: 0 5px 25px rgba(15, 23, 42, .05);
        position: sticky;
        top: 20px;
    }

    .js-sidebar-brand {
        color: #172554;
        font-size: 23px;
        font-weight: 800;
        margin-bottom: 5px;
    }

    .js-sidebar-brand span {
        color: #2563eb;
    }

    .js-sidebar-subtitle {
        color: #94a3b8;
        font-size: 13px;
        margin-bottom: 30px;
    }

    .js-menu-label {
        color: #94a3b8;
        font-size: 11px;
        font-weight: 800;
        letter-spacing: 1px;
        margin: 22px 10px 12px;
    }

    .js-menu {
        display: flex;
        flex-direction: column;
        gap: 7px;
    }

    .js-menu a {
        display: flex;
        align-items: center;
        gap: 12px;
        padding: 13px;
        border-radius: 10px;
        text-decoration: none;
        color: #475569;
        font-size: 14px;
        font-weight: 600;
        transition: .2s ease;
    }

    .js-menu a:hover,
    .js-menu a.active {
        background: #eff6ff;
        color: #2563eb;
    }

    .js-menu-icon {
        font-size: 19px;
        width: 25px;
        text-align: center;
    }

    .js-logout {
        margin-top: 30px;
    }

    .js-logout button {
        width: 100%;
        border: none;
        cursor: pointer;
    }

    /* MAIN CONTENT */

    .js-main {
        min-width: 0;
    }

    .js-topbar {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 15px;
        margin-bottom: 25px;
    }

    .js-topbar h1 {
        color: #172554;
        font-size: 27px;
        margin: 0 0 7px;
    }

    .js-topbar p {
        color: #64748b;
        margin: 0;
        font-size: 14px;
    }

    .js-avatar {
        width: 50px;
        height: 50px;
        border-radius: 50%;
        background: #dbeafe;
        color: #1d4ed8;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 21px;
        font-weight: 800;
        flex-shrink: 0;
    }

    /* WELCOME BANNER */

    .js-welcome {
        background: linear-gradient(120deg, #172554, #2563eb);
        color: #fff;
        padding: 35px;
        border-radius: 17px;
        margin-bottom: 25px;
        position: relative;
        overflow: hidden;
    }

    .js-welcome-tag {
        display: inline-block;
        background: rgba(255, 255, 255, .16);
        padding: 7px 13px;
        border-radius: 20px;
        font-size: 11px;
        font-weight: 700;
        letter-spacing: .6px;
        margin-bottom: 17px;
    }

    .js-welcome h2 {
        font-size: 27px;
        margin: 0 0 12px;
    }

    .js-welcome p {
        color: #dbeafe;
        line-height: 1.7;
        margin: 0 0 22px;
        max-width: 600px;
    }

    .js-welcome-button {
        display: inline-block;
        padding: 12px 19px;
        border-radius: 9px;
        background: #fff;
        color: #1d4ed8;
        text-decoration: none;
        font-weight: 700;
        font-size: 13px;
        transition: .2s;
    }

    .js-welcome-button:hover {
        background: #eff6ff;
        transform: translateY(-2px);
    }

    /* STATISTICS */

    .js-stats {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 18px;
        margin-bottom: 25px;
    }

    .js-stat-card {
        background: #fff;
        padding: 23px;
        border-radius: 15px;
        box-shadow: 0 5px 20px rgba(15, 23, 42, .04);
        transition: .2s;
    }

    .js-stat-card:hover {
        transform: translateY(-3px);
    }

    .js-stat-icon {
        width: 45px;
        height: 45px;
        display: flex;
        align-items: center;
        justify-content: center;
        background: #eff6ff;
        border-radius: 11px;
        font-size: 21px;
        margin-bottom: 18px;
    }

    .js-stat-card h3 {
        color: #172554;
        font-size: 30px;
        margin: 0 0 5px;
    }

    .js-stat-card p {
        color: #64748b;
        font-size: 13px;
        margin: 0;
    }

    /* PANELS */

    .js-panel {
        background: #fff;
        padding: 25px;
        border-radius: 15px;
        margin-bottom: 22px;
        box-shadow: 0 5px 20px rgba(15, 23, 42, .04);
    }

    .js-panel-heading {
        margin-bottom: 20px;
    }

    .js-panel-heading h2 {
        color: #172554;
        font-size: 19px;
        margin: 0 0 7px;
    }

    .js-panel-heading p {
        color: #64748b;
        font-size: 13px;
        margin: 0;
    }

    /* QUICK ACTIONS */

    .js-actions {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 15px;
    }

    .js-action {
        display: flex;
        align-items: center;
        gap: 14px;
        padding: 18px;
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        text-decoration: none;
        transition: .2s;
    }

    .js-action:hover {
        border-color: #93c5fd;
        background: #f8fbff;
        transform: translateY(-2px);
    }

    .js-action-icon {
        width: 45px;
        height: 45px;
        display: flex;
        align-items: center;
        justify-content: center;
        background: #eff6ff;
        border-radius: 10px;
        font-size: 21px;
        flex-shrink: 0;
    }

    .js-action strong {
        display: block;
        color: #1e293b;
        font-size: 14px;
        margin-bottom: 5px;
    }

    .js-action small {
        display: block;
        color: #94a3b8;
        font-size: 12px;
        line-height: 1.5;
    }

    /* CAREER GUIDANCE */

    .js-tips {
        background: #f8fafc;
        padding: 18px;
        border-radius: 11px;
        border-left: 4px solid #2563eb;
    }

    .js-tips h3 {
        color: #172554;
        font-size: 15px;
        margin: 0 0 8px;
    }

    .js-tips p {
        color: #64748b;
        font-size: 13px;
        line-height: 1.7;
        margin: 0;
    }

    /* ERROR */

    .js-error {
        background: #fff1f2;
        color: #be123c;
        padding: 15px;
        border-radius: 10px;
        margin-bottom: 20px;
        font-size: 14px;
    }

    /* RESPONSIVE */

    @media(max-width: 950px) {
        .js-layout {
            grid-template-columns: 1fr;
        }

        .js-sidebar {
            position: static;
        }

        .js-menu {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
    }

    @media(max-width: 650px) {
        .js-dashboard {
            padding: 20px 0 40px;
        }

        .js-stats,
        .js-actions {
            grid-template-columns: 1fr;
        }

        .js-welcome {
            padding: 24px;
        }

        .js-welcome h2 {
            font-size: 22px;
        }

        .js-topbar h1 {
            font-size: 22px;
        }

        .js-panel {
            padding: 19px;
        }

        .js-menu {
            grid-template-columns: 1fr;
        }
    }
</style>

<section class="js-dashboard">

    <div class="container js-container">

        <div class="js-layout">

            <!-- SIDEBAR -->

            <aside class="js-sidebar">

                <div class="js-sidebar-brand">
                    Ethio<span>Hire</span>
                </div>

                <p class="js-sidebar-subtitle">
                    Job Seeker Workspace
                </p>

                <div class="js-menu-label">
                    MAIN MENU
                </div>

                <nav class="js-menu">

                    <a href="<?= e(url('job_seeker_dashboard.php')) ?>"
                        class="active">

                        <span class="js-menu-icon">🏠</span>
                        Dashboard

                    </a>

                    <a href="<?= e(url('job_seeker/profile.php')) ?>">

                        <span class="js-menu-icon">👤</span>
                        My Profile

                    </a>

                    <a href="<?= e(url('find_jobs.php')) ?>">

                        <span class="js-menu-icon">💼</span>
                        Find Jobs

                    </a>

                    <a href="<?= e(url('index.php#companies')) ?>">

                        <span class="js-menu-icon">🏢</span>
                        Companies

                    </a>

                </nav>

                <div class="js-menu-label">
                    ACCOUNT
                </div>

                <form class="js-logout"
                    method="POST"
                    action="<?= e(url('logout.php')) ?>">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= e(csrf_token()) ?>">

                    <button type="submit" class="btn btn-primary">
                        ↪ Logout
                    </button>

                </form>

            </aside>

            <!-- MAIN CONTENT -->

            <main class="js-main">

                <!-- TOP BAR -->

                <div class="js-topbar">

                    <div>
                        <h1>My Dashboard</h1>

                        <p>
                            Manage your career and discover new opportunities.
                        </p>
                    </div>

                    <div class="js-avatar">
                        <?= e(strtoupper(substr($user['name'], 0, 1))) ?>
                    </div>

                </div>

                <!-- WELCOME -->

                <section class="js-welcome">

                    <span class="js-welcome-tag">
                        JOB SEEKER WORKSPACE
                    </span>

                    <h2>
                        Welcome back,
                        <?= e($user['name']) ?>!
                    </h2>

                    <p>
                        Your next career opportunity starts here.
                        Explore available jobs and take the next step
                        toward your professional goals.
                    </p>

                    <a href="<?= e(url('find_jobs.php')) ?>"
                        class="js-welcome-button">

                        Explore Job Opportunities →

                    </a>

                </section>

                <!-- ERROR MESSAGE -->

                <?php if ($error !== ''): ?>

                    <div class="js-error">
                        <?= e($error) ?>
                    </div>

                <?php else: ?>

                    <!-- STATISTICS -->

                    <div class="js-stats">

                        <div class="js-stat-card">

                            <div class="js-stat-icon">📨</div>

                            <h3>
                                <?= number_format($stats['applications']) ?>
                            </h3>

                            <p>Total Applications</p>

                        </div>

                        <div class="js-stat-card">

                            <div class="js-stat-icon">❤️</div>

                            <h3>
                                <?= number_format($stats['saved_jobs']) ?>
                            </h3>

                            <p>Saved Jobs</p>

                        </div>

                        <div class="js-stat-card">

                            <div class="js-stat-icon">📄</div>

                            <h3>
                                <?= number_format($stats['resumes']) ?>
                            </h3>

                            <p>Uploaded CVs</p>

                        </div>

                    </div>

                <?php endif; ?>

                <!-- QUICK ACTIONS -->

                <section class="js-panel">

                    <div class="js-panel-heading">

                        <h2>Explore Opportunities</h2>

                        <p>
                            Start building your professional career.
                        </p>

                    </div>

                    <div class="js-actions">

                        <a href="<?= e(url('find_jobs.php')) ?>"
                            class="js-action">

                            <div class="js-action-icon">🔍</div>

                            <div>
                                <strong>Find Jobs</strong>

                                <small>
                                    Discover available job opportunities.
                                </small>
                            </div>

                        </a>

                        <a href="<?= e(url('index.php#companies')) ?>"
                            class="js-action">

                            <div class="js-action-icon">🏢</div>

                            <div>
                                <strong>Explore Companies</strong>

                                <small>
                                    Learn about companies and employers.
                                </small>
                            </div>

                        </a>

                        <a href="<?= e(url('job_seeker/profile.php')) ?>"
                            class="js-action">

                            <div class="js-action-icon">👤</div>

                            <div>
                                <strong>My Profile</strong>

                                <small>
                                    Manage your professional information.
                                </small>
                            </div>

                        </a>

                    </div>

                </section>

                <!-- CAREER GUIDANCE -->

                <section class="js-panel">

                    <div class="js-panel-heading">

                        <h2>Career Success Tips</h2>

                        <p>
                            Improve your chances of getting hired.
                        </p>

                    </div>

                    <div class="js-tips">

                        <h3>
                            💡 Build a Strong Professional Profile
                        </h3>

                        <p>
                            Keep your professional information accurate,
                            prepare an updated CV, highlight your skills
                            and experience, and apply for opportunities
                            that match your qualifications.
                        </p>

                    </div>

                </section>

            </main>

        </div>

    </div>

</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>