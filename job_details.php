<?php

require_once __DIR__ . '/app/config/app.php';
require_once __DIR__ . '/app/helpers/functions.php';
require_once __DIR__ . '/app/config/database.php';
require_once __DIR__ . '/app/models/Job.php';

/*
|--------------------------------------------------------------------------
| Helper: Safe HTML Output
|--------------------------------------------------------------------------
*/

function jobDetailsEscape($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

/*
|--------------------------------------------------------------------------
| Get Job ID
|--------------------------------------------------------------------------
*/

$jobId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

$job = null;
$errorMessage = '';

if (!$jobId || $jobId < 1) {
    $errorMessage = 'Invalid job listing.';
} else {
    try {
        $jobModel = new Job(db());

        // Only approved and non-expired jobs are displayed.
        $job = $jobModel->findApprovedJob($jobId);

        if (!$job) {
            $errorMessage = 'This job is unavailable or has expired.';
        }
    } catch (Throwable $exception) {
        error_log('Job Details Error: ' . $exception->getMessage());
        $errorMessage = 'Unable to load job details. Please try again later.';
    }
}

/*
|--------------------------------------------------------------------------
| Page Information
|--------------------------------------------------------------------------
*/

$pageTitle = $job
    ? $job['title'] . ' - EthioHire'
    : 'Job Details - EthioHire';

require_once __DIR__ . '/includes/header.php';

/*
|--------------------------------------------------------------------------
| Format Job Information
|--------------------------------------------------------------------------
*/

$employmentTypes = [
    'full_time' => 'Full Time',
    'part_time' => 'Part Time',
    'contract' => 'Contract',
    'internship' => 'Internship',
    'temporary' => 'Temporary'
];

$workplaceTypes = [
    'onsite' => 'On-site',
    'remote' => 'Remote',
    'hybrid' => 'Hybrid'
];

$salaryText = 'Salary not specified';

if ($job && ($job['salary_min'] !== null || $job['salary_max'] !== null)) {
    $currency = $job['currency'] ?: 'ETB';

    if ($job['salary_min'] !== null && $job['salary_max'] !== null) {
        $salaryText = $currency . ' ' .
            number_format((float)$job['salary_min'], 2) .
            ' - ' .
            number_format((float)$job['salary_max'], 2);
    } elseif ($job['salary_min'] !== null) {
        $salaryText = 'From ' . $currency . ' ' .
            number_format((float)$job['salary_min'], 2);
    } else {
        $salaryText = 'Up to ' . $currency . ' ' .
            number_format((float)$job['salary_max'], 2);
    }
}

?>

<style>
    /* Job Details Page */

    .job-details-page {
        background: #f7f9fc;
        min-height: 75vh;
        padding: 45px 0 70px;
    }

    .job-details-container {
        max-width: 1150px;
        margin: auto;
        padding: 0 20px;
    }

    .job-details-breadcrumb {
        margin-bottom: 25px;
        color: #64748b;
        font-size: 14px;
    }

    .job-details-breadcrumb a {
        color: #2563eb;
        text-decoration: none;
    }

    .job-details-layout {
        display: grid;
        grid-template-columns: minmax(0, 1fr) 320px;
        gap: 25px;
        align-items: start;
    }

    .job-details-card,
    .job-sidebar-card {
        background: #ffffff;
        border: 1px solid #e5eaf2;
        border-radius: 16px;
        padding: 30px;
        box-shadow: 0 8px 25px rgba(15, 23, 42, 0.04);
    }

    .job-details-header {
        border-bottom: 1px solid #e9edf4;
        padding-bottom: 25px;
        margin-bottom: 25px;
    }

    .job-company-logo {
        width: 75px;
        height: 75px;
        object-fit: contain;
        border: 1px solid #e5e7eb;
        border-radius: 12px;
        padding: 8px;
        margin-bottom: 18px;
    }

    .job-details-title {
        font-size: 30px;
        color: #172554;
        line-height: 1.3;
        margin: 0 0 12px;
    }

    .job-company-name {
        color: #2563eb;
        font-weight: 600;
        margin-bottom: 18px;
    }

    .job-meta-list {
        display: flex;
        flex-wrap: wrap;
        gap: 12px;
        margin-top: 18px;
    }

    .job-meta-item {
        background: #f1f5f9;
        color: #475569;
        padding: 8px 13px;
        border-radius: 7px;
        font-size: 13px;
    }

    .job-details-section {
        margin-top: 30px;
    }

    .job-details-section h2 {
        font-size: 20px;
        color: #172554;
        margin-bottom: 15px;
    }

    .job-details-description {
        color: #475569;
        line-height: 1.9;
        font-size: 15px;
        overflow-wrap: anywhere;
    }

    .job-sidebar-card {
        margin-bottom: 20px;
    }

    .job-sidebar-card h3 {
        font-size: 19px;
        color: #172554;
        margin: 0 0 20px;
    }

    .job-salary {
        color: #059669;
        font-size: 21px;
        font-weight: 700;
        margin-bottom: 22px;
        overflow-wrap: anywhere;
    }

    .job-info-row {
        display: flex;
        justify-content: space-between;
        gap: 12px;
        border-bottom: 1px solid #edf0f5;
        padding: 13px 0;
        font-size: 14px;
    }

    .job-info-row span:first-child {
        color: #64748b;
    }

    .job-info-row span:last-child {
        color: #1e293b;
        font-weight: 600;
        text-align: right;
        overflow-wrap: anywhere;
    }

    .job-apply-button {
        display: block;
        width: 100%;
        background: #2563eb;
        color: #ffffff;
        padding: 14px 18px;
        text-align: center;
        border-radius: 9px;
        text-decoration: none;
        font-weight: 700;
        margin-top: 22px;
        transition: background 0.2s ease;
    }

    .job-apply-button:hover {
        background: #1d4ed8;
        color: #ffffff;
    }

    .job-back-link {
        display: inline-block;
        margin-top: 22px;
        color: #2563eb;
        text-decoration: none;
        font-weight: 600;
    }

    .job-company-description {
        color: #64748b;
        line-height: 1.8;
        font-size: 14px;
    }

    .job-error-card {
        background: #ffffff;
        border: 1px solid #e5eaf2;
        border-radius: 16px;
        padding: 55px 25px;
        text-align: center;
        max-width: 650px;
        margin: 30px auto;
    }

    .job-error-card h2 {
        color: #172554;
        margin-bottom: 12px;
    }

    .job-error-card p {
        color: #64748b;
        margin-bottom: 22px;
    }

    @media (max-width: 850px) {
        .job-details-layout {
            grid-template-columns: 1fr;
        }
    }

    @media (max-width: 600px) {
        .job-details-page {
            padding: 25px 0 45px;
        }

        .job-details-card,
        .job-sidebar-card {
            padding: 20px;
        }

        .job-details-title {
            font-size: 24px;
        }

        .job-meta-list {
            gap: 8px;
        }
    }
</style>

<main class="job-details-page">

    <div class="job-details-container">

        <div class="job-details-breadcrumb">
            <a href="index.php">Home</a>
            <span> / </span>
            <span>Job Details</span>
        </div>

        <?php if (!$job): ?>

            <div class="job-error-card">

                <h2>Job Not Available</h2>

                <p>
                    <?= jobDetailsEscape($errorMessage) ?>
                </p>

                <a href="index.php" class="job-apply-button">
                    Browse Available Jobs
                </a>

            </div>

        <?php else: ?>

            <div class="job-details-layout">

                <!-- MAIN JOB INFORMATION -->

                <section class="job-details-card">

                    <div class="job-details-header">

                        <?php if (!empty($job['logo'])): ?>

                            <img
                                src="<?= jobDetailsEscape($job['logo']) ?>"
                                alt="Company Logo"
                                class="job-company-logo">

                        <?php else: ?>

                            <div class="job-company-logo"
                                style="display:flex;align-items:center;justify-content:center;background:#eff6ff;color:#2563eb;font-size:25px;font-weight:bold;">
                                <?= jobDetailsEscape(
                                    strtoupper(substr($job['company_name'] ?? 'C', 0, 1))
                                ) ?>
                            </div>

                        <?php endif; ?>

                        <h1 class="job-details-title">
                            <?= jobDetailsEscape($job['title']) ?>
                        </h1>

                        <div class="job-company-name">
                            <?= jobDetailsEscape($job['company_name']) ?>
                        </div>

                        <div class="job-meta-list">

                            <span class="job-meta-item">
                                📍 <?= jobDetailsEscape($job['location'] ?: $job['country']) ?>
                            </span>

                            <span class="job-meta-item">
                                💼
                                <?= jobDetailsEscape(
                                    $employmentTypes[$job['employment_type']]
                                        ?? $job['employment_type']
                                ) ?>
                            </span>

                            <span class="job-meta-item">
                                🌐
                                <?= jobDetailsEscape(
                                    $workplaceTypes[$job['workplace_type']]
                                        ?? $job['workplace_type']
                                ) ?>
                            </span>

                            <?php if (!empty($job['category_name'])): ?>
                                <span class="job-meta-item">
                                    <?= jobDetailsEscape($job['category_name']) ?>
                                </span>
                            <?php endif; ?>

                        </div>

                    </div>

                    <!-- JOB DESCRIPTION -->

                    <div class="job-details-section">

                        <h2>Job Description</h2>

                        <div class="job-details-description">
                            <?= nl2br(jobDetailsEscape($job['description'])) ?>
                        </div>

                    </div>

                    <!-- JOB RESPONSIBILITIES -->

                    <?php if (!empty($job['responsibilities'])): ?>

                        <div class="job-details-section">

                            <h2>Responsibilities</h2>

                            <div class="job-details-description">
                                <?= nl2br(jobDetailsEscape($job['responsibilities'])) ?>
                            </div>

                        </div>

                    <?php endif; ?>

                    <!-- JOB REQUIREMENTS -->

                    <?php if (!empty($job['requirements'])): ?>

                        <div class="job-details-section">

                            <h2>Requirements</h2>

                            <div class="job-details-description">
                                <?= nl2br(jobDetailsEscape($job['requirements'])) ?>
                            </div>

                        </div>

                    <?php endif; ?>

                    <!-- COMPANY INFORMATION -->

                    <div class="job-details-section">

                        <h2>About the Company</h2>

                        <h3>
                            <?= jobDetailsEscape($job['company_name']) ?>
                        </h3>

                        <?php if (!empty($job['industry'])): ?>
                            <p class="job-company-description">
                                Industry:
                                <?= jobDetailsEscape($job['industry']) ?>
                            </p>
                        <?php endif; ?>

                        <?php if (!empty($job['company_description'])): ?>
                            <div class="job-company-description">
                                <?= nl2br(jobDetailsEscape($job['company_description'])) ?>
                            </div>
                        <?php else: ?>
                            <p class="job-company-description">
                                Company information is not available.
                            </p>
                        <?php endif; ?>

                        <?php
                        $website = $job['website'] ?? '';
                        $websiteUrl = filter_var($website, FILTER_VALIDATE_URL);
                        $websiteScheme = $websiteUrl
                            ? strtolower((string)parse_url($websiteUrl, PHP_URL_SCHEME))
                            : '';
                        ?>

                        <?php if ($websiteUrl && in_array($websiteScheme, ['http', 'https'], true)): ?>

                            <p style="margin-top:15px;">
                                <a href="<?= jobDetailsEscape($websiteUrl) ?>"
                                    target="_blank"
                                    rel="noopener noreferrer">
                                    Visit Company Website
                                </a>
                            </p>

                        <?php endif; ?>

                    </div>

                </section>

                <!-- RIGHT SIDEBAR -->

                <aside>

                    <div class="job-sidebar-card">

                        <h3>Job Overview</h3>

                        <div class="job-salary">
                            <?= jobDetailsEscape($salaryText) ?>
                        </div>

                        <div class="job-info-row">
                            <span>Job Type</span>
                            <span>
                                <?= jobDetailsEscape(
                                    $employmentTypes[$job['employment_type']]
                                        ?? $job['employment_type']
                                ) ?>
                            </span>
                        </div>

                        <div class="job-info-row">
                            <span>Workplace</span>
                            <span>
                                <?= jobDetailsEscape(
                                    $workplaceTypes[$job['workplace_type']]
                                        ?? $job['workplace_type']
                                ) ?>
                            </span>
                        </div>

                        <div class="job-info-row">
                            <span>Location</span>
                            <span>
                                <?= jobDetailsEscape($job['location'] ?: $job['country']) ?>
                            </span>
                        </div>

                        <div class="job-info-row">
                            <span>Category</span>
                            <span>
                                <?= jobDetailsEscape($job['category_name'] ?? 'Other') ?>
                            </span>
                        </div>

                        <div class="job-info-row">
                            <span>Deadline</span>
                            <span>
                                <?= !empty($job['deadline'])
                                    ? jobDetailsEscape(date('M d, Y', strtotime($job['deadline'])))
                                    : 'Not specified'
                                ?>
                            </span>
                        </div>

                        <a href="login.php" class="job-apply-button">
                            Apply for This Job
                        </a>

                        <a href="index.php" class="job-back-link">
                            ← Back to Jobs
                        </a>

                    </div>

                    <div class="job-sidebar-card">

                        <h3>Why EthioHire?</h3>

                        <p class="job-company-description">
                            Discover opportunities across Ethiopia and internationally.
                            Connect with employers and take the next step in your career.
                        </p>

                    </div>

                </aside>

            </div>

        <?php endif; ?>

    </div>

</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>