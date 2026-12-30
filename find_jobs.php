<?php

require_once __DIR__ . '/app/config/app.php';
require_once __DIR__ . '/app/helpers/functions.php';
require_once __DIR__ . '/app/config/session.php';
require_once __DIR__ . '/app/config/database.php';
require_once __DIR__ . '/app/models/Job.php';

$pageTitle = 'Find Jobs';

$keyword = trim((string)($_GET['keyword'] ?? ''));
$location = trim((string)($_GET['location'] ?? ''));

$categoryId = filter_var(
    $_GET['category_id'] ?? 0,
    FILTER_VALIDATE_INT
);

$categoryId = ($categoryId !== false && $categoryId > 0)
    ? $categoryId
    : 0;

$employmentType = trim((string)($_GET['employment_type'] ?? ''));

$allowedTypes = [
    'full_time',
    'part_time',
    'contract',
    'internship',
    'temporary'
];

if (!in_array($employmentType, $allowedTypes, true)) {
    $employmentType = '';
}

$categories = [];
$jobs = [];
$error = '';

$employmentLabels = [
    'full_time' => 'Full Time',
    'part_time' => 'Part Time',
    'contract' => 'Contract',
    'internship' => 'Internship',
    'temporary' => 'Temporary'
];

$workplaceLabels = [
    'onsite' => 'On-site',
    'remote' => 'Remote',
    'hybrid' => 'Hybrid'
];

try {
    $jobModel = new Job(db());

    $categories = $jobModel->getCategories();

    $jobs = $jobModel->searchApprovedJobs(
        $keyword,
        $location,
        $categoryId,
        $employmentType
    );
} catch (Throwable $exception) {

    error_log('Find Jobs Error: ' . $exception->getMessage());

    $error = 'Unable to load jobs right now. Please try again later.';
}

require_once __DIR__ . '/includes/header.php';

?>

<style>
    .find-jobs-page {
        background: #f4f7fb;
        min-height: 75vh;
        padding: 45px 0 70px;
    }

    .find-jobs-heading {
        text-align: center;
        margin-bottom: 30px;
    }

    .find-jobs-heading h1 {
        color: #172554;
        font-size: 34px;
        margin-bottom: 10px;
    }

    .find-jobs-heading p {
        color: #64748b;
    }

    .find-jobs-search {
        background: #fff;
        padding: 25px;
        border-radius: 16px;
        box-shadow: 0 8px 25px rgba(15, 23, 42, .06);
        display: grid;
        grid-template-columns: repeat(2, 1fr);
        gap: 18px;
        margin-bottom: 30px;
    }

    .find-jobs-field label {
        display: block;
        color: #334155;
        font-weight: 600;
        margin-bottom: 8px;
    }

    .find-jobs-field input,
    .find-jobs-field select {
        width: 100%;
        padding: 13px;
        border: 1px solid #dbe3ef;
        border-radius: 9px;
        background: #fff;
        font-size: 15px;
    }

    .find-jobs-search button {
        grid-column: 1 / -1;
        width: 100%;
        padding: 14px;
    }

    .find-jobs-results-heading {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 15px;
        margin: 25px 0 20px;
    }

    .find-jobs-results-heading h2 {
        color: #172554;
    }

    .find-jobs-results-heading span {
        color: #64748b;
    }

    .find-jobs-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 20px;
    }

    .find-job-card {
        background: #fff;
        border: 1px solid #e8edf5;
        border-radius: 14px;
        padding: 23px;
        transition: .2s ease;
    }

    .find-job-card:hover {
        transform: translateY(-3px);
        box-shadow: 0 12px 28px rgba(15, 23, 42, .08);
    }

    .find-job-card h3 {
        color: #172554;
        margin: 15px 0 7px;
    }

    .find-job-company {
        color: #2563eb;
        font-weight: 600;
    }

    .find-job-meta {
        display: flex;
        flex-wrap: wrap;
        gap: 12px;
        margin: 18px 0;
        color: #64748b;
        font-size: 14px;
    }

    .find-job-salary {
        color: #15803d;
        font-weight: 600;
        margin-bottom: 18px;
    }

    .find-job-footer {
        border-top: 1px solid #edf0f5;
        padding-top: 17px;
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 12px;
    }

    .find-job-footer small {
        color: #94a3b8;
    }

    .find-job-empty,
    .find-job-error {
        background: #fff;
        padding: 40px 20px;
        border-radius: 14px;
        text-align: center;
        color: #64748b;
    }

    .find-job-error {
        color: #be123c;
    }

    .find-job-type {
        display: inline-block;
        background: #eff6ff;
        color: #2563eb;
        padding: 6px 11px;
        border-radius: 20px;
        font-size: 12px;
        font-weight: 600;
    }

    @media(max-width: 700px) {

        .find-jobs-search,
        .find-jobs-grid {
            grid-template-columns: 1fr;
        }

        .find-jobs-heading h1 {
            font-size: 27px;
        }

        .find-jobs-results-heading {
            align-items: flex-start;
            flex-direction: column;
        }
    }
</style>

<section class="find-jobs-page">
    <div class="container">

        <div class="find-jobs-heading">
            <h1>Find Your Next Opportunity</h1>
            <p>
                Discover approved job opportunities
                across Ethiopia and worldwide.
            </p>
        </div>

        <form method="GET"
            action="<?= e(url('find_jobs.php')) ?>"
            class="find-jobs-search">

            <div class="find-jobs-field">
                <label for="keyword">Job Title or Keyword</label>
                <input
                    type="text"
                    id="keyword"
                    name="keyword"
                    placeholder="e.g. Software Developer"
                    value="<?= e($keyword) ?>">
            </div>

            <div class="find-jobs-field">
                <label for="location">Location</label>
                <input
                    type="text"
                    id="location"
                    name="location"
                    placeholder="e.g. Addis Ababa"
                    value="<?= e($location) ?>">
            </div>

            <div class="find-jobs-field">
                <label for="category_id">Job Category</label>
                <select id="category_id" name="category_id">
                    <option value="0">All Categories</option>

                    <?php foreach ($categories as $category): ?>
                        <option
                            value="<?= (int)$category['id'] ?>"
                            <?= $categoryId === (int)$category['id']
                                ? 'selected'
                                : '' ?>>

                            <?= e($category['category_name']) ?>

                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="find-jobs-field">
                <label for="employment_type">Employment Type</label>
                <select id="employment_type" name="employment_type">
                    <option value="">All Employment Types</option>

                    <?php foreach ($employmentLabels as $value => $label): ?>
                        <option
                            value="<?= e($value) ?>"
                            <?= $employmentType === $value
                                ? 'selected'
                                : '' ?>>

                            <?= e($label) ?>

                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <button type="submit" class="btn btn-primary">
                🔍 Search Jobs
            </button>

        </form>

        <div class="find-jobs-results-heading">
            <div>
                <h2>Available Opportunities</h2>
                <span>
                    Latest approved job listings
                </span>
            </div>

            <span>
                <?= count($jobs) ?> jobs found
            </span>
        </div>

        <?php if ($error !== ''): ?>

            <div class="find-job-error">
                <?= e($error) ?>
            </div>

        <?php elseif (!empty($jobs)): ?>

            <div class="find-jobs-grid">

                <?php foreach ($jobs as $job): ?>

                    <?php
                    $jobId = (int)$job['id'];

                    $type = $employmentLabels[$job['employment_type']]
                        ?? ucfirst(str_replace('_', ' ', $job['employment_type']));

                    $workplace = $workplaceLabels[$job['workplace_type']]
                        ?? 'Not specified';

                    $jobLocation = !empty($job['location'])
                        ? $job['location']
                        : ($job['country'] ?? 'Location not specified');

                    $salaryMin = $job['salary_min'] ?? null;
                    $salaryMax = $job['salary_max'] ?? null;
                    ?>

                    <article class="find-job-card">

                        <span class="find-job-type">
                            <?= e($type) ?>
                        </span>

                        <h3>
                            <?= e($job['title']) ?>
                        </h3>

                        <div class="find-job-company">
                            <?= e($job['company_name'] ?? 'Company') ?>
                        </div>

                        <div class="find-job-meta">
                            <span>📍 <?= e($jobLocation) ?></span>
                            <span>🌐 <?= e($workplace) ?></span>
                            <span>
                                📂 <?= e($job['category_name'] ?? 'General') ?>
                            </span>
                        </div>

                        <div class="find-job-salary">
                            <?php if ($salaryMin !== null || $salaryMax !== null): ?>

                                💰

                                <?= $salaryMin !== null
                                    ? number_format((float)$salaryMin)
                                    : '' ?>

                                <?= $salaryMin !== null && $salaryMax !== null
                                    ? ' - '
                                    : '' ?>

                                <?= $salaryMax !== null
                                    ? number_format((float)$salaryMax)
                                    : '' ?>

                                <?= e($job['currency'] ?? 'ETB') ?>

                            <?php else: ?>
                                Salary: Negotiable
                            <?php endif; ?>
                        </div>

                        <div class="find-job-footer">

                            <small>
                                <?= !empty($job['created_at'])
                                    ? e(date('M d, Y', strtotime($job['created_at'])))
                                    : 'Recently posted' ?>
                            </small>

                            <a
                                href="<?= e(url('job_details.php?id=' . $jobId)) ?>"
                                class="btn btn-primary">

                                View Details →

                            </a>

                        </div>

                    </article>

                <?php endforeach; ?>

            </div>

        <?php else: ?>

            <div class="find-job-empty">
                <h3>No Jobs Found</h3>
                <p>
                    No approved jobs match your search.
                    Try another keyword or location.
                </p>

                <a href="<?= e(url('find_jobs.php')) ?>"
                    class="btn btn-primary">
                    Clear Search
                </a>
            </div>

        <?php endif; ?>

    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>