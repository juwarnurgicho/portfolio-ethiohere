<?php

require_once __DIR__ . '/../app/config/app.php';
require_once __DIR__ . '/../app/helpers/functions.php';
require_once __DIR__ . '/../app/config/session.php';
require_once __DIR__ . '/../app/config/database.php';
require_once __DIR__ . '/../app/helpers/auth.php';
require_once __DIR__ . '/../app/helpers/csrf.php';
require_once __DIR__ . '/../app/models/Job.php';

require_role('employer');

$user = current_user();
$jobModel = new Job(db());

$employerId = $jobModel->getEmployerId((int) $user['id']);

if (!$employerId) {
    http_response_code(403);
    exit('Employer profile not found.');
}

$jobs = $jobModel->getByEmployer($employerId);

$success = $_SESSION['job_flash_success'] ?? '';
unset($_SESSION['job_flash_success']);

$pageTitle = 'Manage Jobs';
require_once __DIR__ . '/../includes/header.php';
?>

<style>
    .manage-page {
        background: #f4f7fb;
        min-height: 80vh;
        padding: 40px 0 60px;
    }

    .manage-container {
        max-width: 1100px;
        margin: auto;
    }

    .manage-heading {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 15px;
        margin-bottom: 25px;
    }

    .manage-heading h1 {
        color: #172554;
        font-size: 28px;
        margin: 0 0 6px;
    }

    .manage-heading p {
        color: #64748b;
        margin: 0;
    }

    .manage-card {
        background: white;
        border-radius: 15px;
        padding: 25px;
        box-shadow: 0 6px 25px rgba(15, 23, 42, .05);
        overflow-x: auto;
    }

    .manage-table {
        width: 100%;
        border-collapse: collapse;
        min-width: 700px;
    }

    .manage-table th,
    .manage-table td {
        text-align: left;
        padding: 15px 12px;
        border-bottom: 1px solid #e2e8f0;
        font-size: 14px;
    }

    .manage-table th {
        background: #f8fafc;
        color: #475569;
    }

    .job-status {
        display: inline-block;
        padding: 6px 11px;
        border-radius: 20px;
        font-size: 12px;
        font-weight: 700;
        text-transform: capitalize;
    }

    .status-pending {
        color: #92400e;
        background: #fef3c7;
    }

    .status-approved {
        color: #047857;
        background: #d1fae5;
    }

    .status-rejected {
        color: #be123c;
        background: #ffe4e6;
    }

    .status-closed {
        color: #475569;
        background: #e2e8f0;
    }

    .manage-success {
        background: #ecfdf5;
        color: #047857;
        padding: 14px;
        border-radius: 9px;
        margin-bottom: 20px;
    }

    .manage-empty {
        text-align: center;
        padding: 45px 15px;
        color: #64748b;
    }

    .manage-empty h3 {
        color: #172554;
    }

    @media(max-width:650px) {
        .manage-heading {
            align-items: flex-start;
            flex-direction: column;
        }

        .manage-card {
            padding: 15px;
        }
    }
</style>

<section class="manage-page">
    <div class="container manage-container">

        <div class="manage-heading">
            <div>
                <h1>Manage Jobs</h1>
                <p>View and manage your job advertisements.</p>
            </div>

            <a href="<?= e(url('employer/post_job.php')) ?>"
                class="btn btn-primary">
                + Post New Job
            </a>
        </div>

        <?php if ($success !== ''): ?>
            <div class="manage-success">
                <?= e($success) ?>
            </div>
        <?php endif; ?>

        <div class="manage-card">

            <?php if (empty($jobs)): ?>

                <div class="manage-empty">
                    <h3>No Jobs Posted Yet</h3>
                    <p>Start by publishing your first job opportunity.</p>

                    <a href="<?= e(url('employer/post_job.php')) ?>"
                        class="btn btn-primary">
                        Post Your First Job
                    </a>
                </div>

            <?php else: ?>

                <table class="manage-table">
                    <thead>
                        <tr>
                            <th>Job Title</th>
                            <th>Category</th>
                            <th>Location</th>
                            <th>Employment</th>
                            <th>Status</th>
                            <th>Posted Date</th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php foreach ($jobs as $job): ?>
                            <tr>
                                <td>
                                    <strong><?= e($job['title']) ?></strong>
                                </td>

                                <td>
                                    <?= e($job['category_name'] ?? 'Uncategorized') ?>
                                </td>

                                <td>
                                    <?= e($job['location'] ?? 'Not specified') ?>
                                </td>

                                <td>
                                    <?= e(ucwords(str_replace(
                                        '_',
                                        ' ',
                                        $job['employment_type']
                                    ))) ?>
                                </td>

                                <td>
                                    <span class="job-status status-<?= e($job['status']) ?>">
                                        <?= e($job['status']) ?>
                                    </span>
                                </td>

                                <td>
                                    <?= e(date(
                                        'M d, Y',
                                        strtotime($job['created_at'])
                                    )) ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

            <?php endif; ?>

        </div>
    </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>