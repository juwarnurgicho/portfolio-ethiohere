<?php

declare(strict_types=1);

require_once __DIR__ . '/app/config/app.php';
require_once __DIR__ . '/app/helpers/functions.php';
require_once __DIR__ . '/app/config/database.php';
require_once __DIR__ . '/app/models/Job.php';

/*
|--------------------------------------------------------------------------
| EthioHire Homepage
|--------------------------------------------------------------------------
| Public visitors can view approved, non-expired jobs only.
| Search filters: keyword, location, category and employment type.
*/

$pageTitle = 'Find Your Dream Job';

$keyword = trim((string)($_GET['keyword'] ?? ''));
$location = trim((string)($_GET['location'] ?? ''));

$categoryId = filter_var(
    $_GET['category_id'] ?? 0,
    FILTER_VALIDATE_INT
);

$categoryId = ($categoryId !== false && $categoryId > 0)
    ? $categoryId
    : 0;

$employmentType = trim(
    (string)($_GET['employment_type'] ?? '')
);

$allowedEmploymentTypes = [
    'full_time',
    'part_time',
    'contract',
    'internship',
    'temporary'
];

if (!in_array($employmentType, $allowedEmploymentTypes, true)) {
    $employmentType = '';
}

$categories = [];
$jobs = [];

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
    error_log('Homepage Error: ' . $exception->getMessage());

    $categories = [];
    $jobs = [];
}

/*
|--------------------------------------------------------------------------
| Category Icons
|--------------------------------------------------------------------------
*/

$categoryIcons = [
    'Information Technology' => '💻',
    'Engineering' => '🏗️',
    'Accounting and Finance' => '📊',
    'Business and Management' => '🏢',
    'Education' => '🎓',
    'Health and Medical' => '🏥',
    'Marketing' => '📢',
    'Customer Service' => '🎧',
    'Construction' => '🏗️',
    'Agriculture' => '🌱',
    'Other' => '💼'
];

require_once __DIR__ . '/includes/header.php';

?>

<!-- =====================================
     HERO SECTION
===================================== -->

<section class="hero hero-modern">
    <div class="container hero-content">

        <div class="hero-text">

            <span class="hero-badge">
                ✨ Your Career Journey Starts Here
            </span>

            <h1>
                Find Your
                <span>Dream Job</span>
                Build Your Future.
            </h1>

            <p>
                Discover career opportunities across
                Ethiopia and around the world.
                Connect with employers and take the next
                step in your professional journey.
            </p>

            <div class="hero-buttons">

                <a href="#featured-jobs" class="btn btn-primary">
                    Explore Jobs →
                </a>

                <a href="<?= e(url('register.php')) ?>"
                    class="btn btn-outline">
                    Create Free Account
                </a>

            </div>

            <div class="hero-trust">
                <span>✓ Easy Registration</span>
                <span>✓ Career Opportunities</span>
                <span>✓ Professional Network</span>
            </div>

        </div>

        <div class="hero-image">

            <div class="hero-card hero-card-modern">

                <div class="hero-icon">💼</div>

                <span class="hero-card-label">
                    YOUR NEXT OPPORTUNITY
                </span>

                <h3>Your Future Starts Today</h3>

                <p>
                    Find opportunities that match
                    your skills, experience and ambitions.
                </p>

                <div class="hero-card-bottom">
                    <span>🌍</span>
                    Ethiopia & Worldwide
                </div>

            </div>

        </div>

    </div>
</section>


<!-- =====================================
     JOB SEARCH SECTION
===================================== -->

<section class="search-section search-modern" id="jobs">
    <div class="container">

        <div class="section-heading">
            <h2>Find Your Perfect Job</h2>

            <p>
                Search opportunities that match your career goals.
            </p>
        </div>

        <form
            action="<?= e(url('index.php')) ?>"
            method="GET"
            id="jobSearchForm"
            class="search-box search-box-modern">

            <div class="search-field">
                <label for="keyword">
                    Job Title or Keyword
                </label>

                <input
                    type="text"
                    id="keyword"
                    name="keyword"
                    value="<?= e($keyword) ?>"
                    placeholder="e.g. Software Developer">
            </div>

            <div class="search-field">
                <label for="location">
                    Job Location
                </label>

                <input
                    type="text"
                    id="location"
                    name="location"
                    value="<?= e($location) ?>"
                    placeholder="e.g. Addis Ababa">
            </div>

            <div class="search-field">
                <label for="category_id">
                    Job Category
                </label>

                <select name="category_id" id="category_id">
                    <option value="0">All Categories</option>

                    <?php foreach ($categories as $category): ?>
                        <option
                            value="<?= (int)$category['id'] ?>"
                            <?= $categoryId === (int)$category['id']
                                ? 'selected'
                                : '' ?>>
                            <?= e((string)$category['category_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="search-field">
                <label for="employment_type">
                    Employment Type
                </label>

                <select
                    name="employment_type"
                    id="employment_type">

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

            <button
                class="btn btn-primary search-button"
                id="searchBtn"
                type="submit">
                🔍 Search Jobs
            </button>

        </form>

        <p class="search-hint">
            Popular searches:

            <a href="<?= e(url('index.php?keyword=Software#featured-jobs')) ?>">
                IT Jobs
            </a>

            ·

            <a href="<?= e(url('index.php?category_id=3#featured-jobs')) ?>">
                Accounting
            </a>

            ·

            <a href="<?= e(url('index.php?keyword=Engineer#featured-jobs')) ?>">
                Engineering
            </a>

            ·

            <a href="<?= e(url('index.php?keyword=Marketing#featured-jobs')) ?>">
                Marketing
            </a>
        </p>

    </div>
</section>


<!-- =====================================
     POPULAR CATEGORIES
===================================== -->

<section class="categories-section" id="categories">
    <div class="container">

        <div class="section-heading">

            <span class="section-label">
                EXPLORE CAREERS
            </span>

            <h2>Popular Job Categories</h2>

            <p>
                Explore different career paths
                and discover new opportunities.
            </p>

        </div>

        <div class="categories-grid">

            <?php if (!empty($categories)): ?>

                <?php foreach ($categories as $category): ?>

                    <?php
                    $categoryName = (string)$category['category_name'];
                    $categoryIcon = $categoryIcons[$categoryName] ?? '💼';

                    $categoryLink = url(
                        'index.php?category_id=' .
                            (int)$category['id'] .
                            '#featured-jobs'
                    );
                    ?>

                    <a
                        href="<?= e($categoryLink) ?>"
                        class="category-card">

                        <div class="category-icon">
                            <?= $categoryIcon ?>
                        </div>

                        <h3>
                            <?= e($categoryName) ?>
                        </h3>

                        <p>
                            Explore career opportunities
                            in this category.
                        </p>

                        <span>Explore Jobs →</span>

                    </a>

                <?php endforeach; ?>

            <?php else: ?>

                <div class="jobs-empty-state">
                    <div class="empty-job-icon">📂</div>

                    <h3>No Categories Available</h3>

                    <p>
                        Job categories will appear here
                        when they are available.
                    </p>
                </div>

            <?php endif; ?>

        </div>

    </div>
</section>


<!-- =====================================
     FEATURED JOBS
===================================== -->

<section
    class="featured-jobs-section"
    id="featured-jobs">

    <div class="container">

        <div class="featured-heading">

            <div>
                <span class="section-label">
                    CAREER OPPORTUNITIES
                </span>

                <h2>Latest Job Opportunities</h2>

                <p>
                    Discover opportunities for your next career move.
                </p>
            </div>

            <a href="#jobs" class="view-all-link">
                Search Jobs →
            </a>

        </div>


        <!-- Search Results Information -->

        <?php if (
            $keyword !== '' ||
            $location !== '' ||
            $categoryId > 0 ||
            $employmentType !== ''
        ): ?>

            <div class="search-results-info">

                <h3>Search Results</h3>

                <p>

                    <?php if ($keyword !== ''): ?>
                        Keyword:
                        <strong><?= e($keyword) ?></strong>
                    <?php endif; ?>

                    <?php if ($location !== ''): ?>
                        Location:
                        <strong><?= e($location) ?></strong>
                    <?php endif; ?>

                    <?php if ($categoryId > 0): ?>
                        Category:
                        <strong>
                            <?php
                            foreach ($categories as $category) {
                                if ((int)$category['id'] === $categoryId) {
                                    echo e((string)$category['category_name']);
                                    break;
                                }
                            }
                            ?>
                        </strong>
                    <?php endif; ?>

                    <?php if ($employmentType !== ''): ?>
                        Employment Type:
                        <strong>
                            <?= e($employmentLabels[$employmentType]) ?>
                        </strong>
                    <?php endif; ?>

                </p>

                <a href="<?= e(url('index.php#featured-jobs')) ?>">
                    Clear Filters
                </a>

            </div>

        <?php endif; ?>


        <!-- Dynamic Approved Job Cards -->

        <?php if (!empty($jobs)): ?>

            <div class="jobs-grid">

                <?php foreach ($jobs as $job): ?>

                    <?php
                    $jobId = (int)$job['id'];

                    $jobDetailsUrl = url(
                        'job_details.php?id=' . $jobId
                    );

                    $jobEmploymentType = (string)$job['employment_type'];

                    $employmentTypeLabel =
                        $employmentLabels[$jobEmploymentType]
                        ?? ucfirst(str_replace('_', ' ', $jobEmploymentType));

                    $jobWorkplaceType = (string)($job['workplace_type'] ?? '');

                    $workplaceTypeLabel =
                        $workplaceLabels[$jobWorkplaceType]
                        ?? 'Not specified';

                    $jobLocation = !empty($job['location'])
                        ? (string)$job['location']
                        : (string)($job['country'] ?? 'Location not specified');

                    $companyName = (string)(
                        $job['company_name'] ?? 'Company not specified'
                    );
                    ?>

                    <article class="job-card">

                        <!-- Job Card Header -->

                        <div class="job-card-top">

                            <div class="job-company-logo">

                                <?php if (!empty($job['logo'])): ?>

                                    <img
                                        src="<?= e(url((string)$job['logo'])) ?>"
                                        alt="<?= e($companyName) ?>">

                                <?php else: ?>

                                    <span>🏢</span>

                                <?php endif; ?>

                            </div>

                            <span class="job-type">
                                <?= e($employmentTypeLabel) ?>
                            </span>

                        </div>


                        <!-- Job Title -->

                        <h3 class="job-title">
                            <a
                                href="<?= e($jobDetailsUrl) ?>"
                                style="color: inherit; text-decoration: none;">

                                <?= e((string)$job['title']) ?>

                            </a>
                        </h3>


                        <!-- Company -->

                        <p class="job-company">
                            <?= e($companyName) ?>
                        </p>


                        <!-- Job Information -->

                        <div class="job-meta">

                            <span>
                                📍 <?= e($jobLocation) ?>
                            </span>

                            <span>
                                💼 <?= e($workplaceTypeLabel) ?>
                            </span>

                            <span>
                                📂 <?= e((string)($job['category_name'] ?? 'General')) ?>
                            </span>

                        </div>


                        <!-- Salary -->

                        <?php if (
                            $job['salary_min'] !== null ||
                            $job['salary_max'] !== null
                        ): ?>

                            <div class="job-salary">
                                💰

                                <?php if ($job['salary_min'] !== null): ?>
                                    <?= number_format((float)$job['salary_min'], 0) ?>
                                <?php endif; ?>

                                <?php if (
                                    $job['salary_min'] !== null &&
                                    $job['salary_max'] !== null
                                ): ?>
                                    -
                                <?php endif; ?>

                                <?php if ($job['salary_max'] !== null): ?>
                                    <?= number_format((float)$job['salary_max'], 0) ?>
                                <?php endif; ?>

                                <?= e((string)($job['currency'] ?? 'ETB')) ?>
                            </div>

                        <?php else: ?>

                            <div class="job-salary">
                                Salary: Negotiable
                            </div>

                        <?php endif; ?>


                        <!-- Job Card Footer -->

                        <div class="job-card-footer">

                            <span>
                                <?= !empty($job['created_at'])
                                    ? e(date(
                                        'M d, Y',
                                        strtotime((string)$job['created_at'])
                                    ))
                                    : 'Recently posted'
                                ?>
                            </span>

                            <a
                                href="<?= e($jobDetailsUrl) ?>"
                                class="btn btn-primary">
                                View Details →
                            </a>

                        </div>

                    </article>

                <?php endforeach; ?>

            </div>

        <?php else: ?>

            <!-- Empty State -->

            <div class="jobs-empty-state">

                <div class="empty-job-icon">💼</div>

                <h3>No Approved Jobs Available Yet</h3>

                <p>
                    There are currently no approved job listings
                    matching your search.

                    Please check again later or explore
                    other career opportunities.
                </p>

                <a
                    href="<?= e(url('register.php')) ?>"
                    class="btn btn-primary">
                    Join EthioHire
                </a>

            </div>

        <?php endif; ?>

    </div>
</section>


<!-- =====================================
     HOW IT WORKS
===================================== -->

<section class="how-it-works-section">
    <div class="container">

        <div class="section-heading">

            <span class="section-label">
                SIMPLE PROCESS
            </span>

            <h2>How EthioHire Works</h2>

            <p>
                Start your career journey in three simple steps.
            </p>

        </div>

        <div class="steps-grid">

            <div class="step-card">

                <div class="step-number">01</div>

                <div class="step-icon">👤</div>

                <h3>Create Your Account</h3>

                <p>
                    Register as a job seeker and
                    build your professional profile.
                </p>

            </div>

            <div class="step-card">

                <div class="step-number">02</div>

                <div class="step-icon">🔎</div>

                <h3>Discover Opportunities</h3>

                <p>
                    Search for jobs based on your
                    skills, interests and location.
                </p>

            </div>

            <div class="step-card">

                <div class="step-number">03</div>

                <div class="step-icon">🚀</div>

                <h3>Apply for Jobs</h3>

                <p>
                    Submit applications and move
                    closer to your dream career.
                </p>

            </div>

        </div>

    </div>
</section>


<!-- =====================================
     EMPLOYER SECTION
===================================== -->

<section class="employer-section" id="companies">
    <div class="container">

        <div class="employer-content">

            <div>

                <span class="section-label">
                    FOR EMPLOYERS
                </span>

                <h2>
                    Find the Right Talent
                    for Your Company
                </h2>

                <p>
                    Connect with skilled professionals,
                    publish job opportunities and build
                    your dream team with EthioHire.
                </p>

                <a
                    href="<?= e(url('register.php')) ?>"
                    class="btn btn-light">
                    Start Hiring →
                </a>

            </div>

            <div class="employer-icon">
                🏢
            </div>

        </div>

    </div>
</section>


<!-- =====================================
     ABOUT ETHIOHIRE
===================================== -->

<section class="about-section about-modern" id="about">
    <div class="container">

        <span class="section-label">
            ABOUT OUR PLATFORM
        </span>

        <h2>Welcome to EthioHire</h2>

        <p>
            EthioHire is an online employment platform
            designed to connect job seekers and employers
            across Ethiopia and internationally.

            Our mission is to make recruitment easier,
            improve access to employment opportunities
            and help people build successful careers.
        </p>

    </div>
</section>


<?php

require_once __DIR__ . '/includes/footer.php';

?>