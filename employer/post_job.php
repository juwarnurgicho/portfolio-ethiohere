<?php

require_once __DIR__ . '/../app/config/app.php';
require_once __DIR__ . '/../app/helpers/functions.php';
require_once __DIR__ . '/../app/config/session.php';
require_once __DIR__ . '/../app/helpers/auth.php';
require_once __DIR__ . '/../app/config/database.php';

require_role('employer');

$user = current_user();
$pdo = db();

$pageTitle = 'Post a New Job';

$errors = [];
$success = '';

$form = [
    'title' => '',
    'category_id' => '',
    'employment_type' => 'full_time',
    'workplace_type' => 'onsite',
    'location' => '',
    'country' => 'Ethiopia',
    'salary_min' => '',
    'salary_max' => '',
    'currency' => 'ETB',
    'description' => '',
    'requirements' => '',
    'responsibilities' => '',
    'deadline' => ''
];

/*
|--------------------------------------------------------------------------
| Get employer record
|--------------------------------------------------------------------------
*/
$stmt = $pdo->prepare(
    "SELECT id FROM employers WHERE user_id = :user_id LIMIT 1"
);
$stmt->execute(['user_id' => $user['id']]);
$employer = $stmt->fetch();

if (!$employer) {
    exit('Employer profile not found. Please contact the administrator.');
}

$employerId = (int) $employer['id'];

/*
|--------------------------------------------------------------------------
| Get job categories
|--------------------------------------------------------------------------
*/
$categoryStmt = $pdo->query(
    "SELECT id, category_name
     FROM job_categories
     ORDER BY category_name ASC"
);
$categories = $categoryStmt->fetchAll();

/*
|--------------------------------------------------------------------------
| Handle job submission
|--------------------------------------------------------------------------
*/
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    foreach ($form as $field => $default) {
        $form[$field] = trim((string) ($_POST[$field] ?? $default));
    }

    // CSRF protection
    $submittedToken = $_POST['csrf_token'] ?? '';

    if (
        !isset($_SESSION['csrf_token']) ||
        !is_string($submittedToken) ||
        !hash_equals($_SESSION['csrf_token'], $submittedToken)
    ) {
        $errors[] = 'Invalid form request. Please refresh and try again.';
    }

    // Validate title
    if ($form['title'] === '') {
        $errors[] = 'Job title is required.';
    } elseif (mb_strlen($form['title']) > 180) {
        $errors[] = 'Job title cannot exceed 180 characters.';
    }

    // Validate category
    $categoryId = null;

    if ($form['category_id'] !== '') {
        $categoryId = filter_var(
            $form['category_id'],
            FILTER_VALIDATE_INT
        );

        if ($categoryId === false || $categoryId <= 0) {
            $errors[] = 'Please select a valid job category.';
            $categoryId = null;
        } else {
            $checkCategory = $pdo->prepare(
                "SELECT id FROM job_categories WHERE id = :id"
            );
            $checkCategory->execute(['id' => $categoryId]);

            if (!$checkCategory->fetch()) {
                $errors[] = 'Selected job category does not exist.';
            }
        }
    }

    // Validate employment type
    $allowedEmploymentTypes = [
        'full_time',
        'part_time',
        'contract',
        'internship',
        'temporary'
    ];

    if (!in_array($form['employment_type'], $allowedEmploymentTypes, true)) {
        $errors[] = 'Invalid employment type.';
    }

    // Validate workplace type
    $allowedWorkplaceTypes = ['onsite', 'remote', 'hybrid'];

    if (!in_array($form['workplace_type'], $allowedWorkplaceTypes, true)) {
        $errors[] = 'Invalid workplace type.';
    }

    // Validate location and country
    if (mb_strlen($form['location']) > 180) {
        $errors[] = 'Location cannot exceed 180 characters.';
    }

    if ($form['country'] === '') {
        $errors[] = 'Country is required.';
    } elseif (mb_strlen($form['country']) > 100) {
        $errors[] = 'Country cannot exceed 100 characters.';
    }

    // Validate salary
    $salaryMin = null;
    $salaryMax = null;

    if ($form['salary_min'] !== '') {
        if (!is_numeric($form['salary_min']) || (float) $form['salary_min'] < 0) {
            $errors[] = 'Minimum salary must be a valid positive number.';
        } else {
            $salaryMin = (float) $form['salary_min'];
        }
    }

    if ($form['salary_max'] !== '') {
        if (!is_numeric($form['salary_max']) || (float) $form['salary_max'] < 0) {
            $errors[] = 'Maximum salary must be a valid positive number.';
        } else {
            $salaryMax = (float) $form['salary_max'];
        }
    }

    if (
        $salaryMin !== null &&
        $salaryMax !== null &&
        $salaryMax < $salaryMin
    ) {
        $errors[] = 'Maximum salary must be greater than or equal to minimum salary.';
    }

    if (!in_array($form['currency'], ['ETB', 'USD', 'EUR', 'GBP'], true)) {
        $errors[] = 'Invalid salary currency.';
    }

    // Validate description
    if ($form['description'] === '') {
        $errors[] = 'Job description is required.';
    }

    if (mb_strlen($form['description']) > 20000) {
        $errors[] = 'Job description is too long.';
    }

    // Validate deadline
    $deadline = null;

    if ($form['deadline'] !== '') {
        $date = DateTime::createFromFormat('Y-m-d', $form['deadline']);

        if (!$date || $date->format('Y-m-d') !== $form['deadline']) {
            $errors[] = 'Please enter a valid application deadline.';
        } elseif ($form['deadline'] < date('Y-m-d')) {
            $errors[] = 'Application deadline cannot be in the past.';
        } else {
            $deadline = $form['deadline'];
        }
    }

    // Validate text lengths
    if (mb_strlen($form['requirements']) > 20000) {
        $errors[] = 'Requirements text is too long.';
    }

    if (mb_strlen($form['responsibilities']) > 20000) {
        $errors[] = 'Responsibilities text is too long.';
    }

    /*
    |--------------------------------------------------------------------------
    | Insert job into database
    |--------------------------------------------------------------------------
    */
    if (empty($errors)) {

        try {
            $insert = $pdo->prepare(
                "INSERT INTO jobs (
                    employer_id,
                    category_id,
                    title,
                    description,
                    requirements,
                    responsibilities,
                    employment_type,
                    workplace_type,
                    location,
                    country,
                    salary_min,
                    salary_max,
                    currency,
                    deadline,
                    status
                ) VALUES (
                    :employer_id,
                    :category_id,
                    :title,
                    :description,
                    :requirements,
                    :responsibilities,
                    :employment_type,
                    :workplace_type,
                    :location,
                    :country,
                    :salary_min,
                    :salary_max,
                    :currency,
                    :deadline,
                    'pending'
                )"
            );

            $insert->execute([
                'employer_id' => $employerId,
                'category_id' => $categoryId,
                'title' => $form['title'],
                'description' => $form['description'],
                'requirements' => $form['requirements'] ?: null,
                'responsibilities' => $form['responsibilities'] ?: null,
                'employment_type' => $form['employment_type'],
                'workplace_type' => $form['workplace_type'],
                'location' => $form['location'] ?: null,
                'country' => $form['country'],
                'salary_min' => $salaryMin,
                'salary_max' => $salaryMax,
                'currency' => $form['currency'],
                'deadline' => $deadline
            ]);

            $_SESSION['flash_success'] =
                'Your job has been submitted successfully and is waiting for admin approval.';

            redirect('employer/manage_jobs.php');
        } catch (PDOException $exception) {

            error_log('EthioHire Job Insert Error: ' . $exception->getMessage());

            $errors[] = 'Unable to save your job. Please try again.';
        }
    }
}

require_once __DIR__ . '/../includes/header.php';
?>

<style>
    .job-page {
        background: #f4f7fb;
        min-height: 85vh;
        padding: 40px 0 65px;
    }

    .job-page-header {
        margin-bottom: 25px;
    }

    .job-page-header h1 {
        color: #172554;
        font-size: 30px;
        margin: 0 0 8px;
    }

    .job-page-header p {
        color: #64748b;
        margin: 0;
    }

    .job-form-card {
        max-width: 950px;
        margin: auto;
        background: #fff;
        padding: 32px;
        border-radius: 16px;
        box-shadow: 0 8px 30px rgba(15, 23, 42, .06);
    }

    .form-section-title {
        color: #172554;
        font-size: 19px;
        margin: 25px 0 18px;
        padding-bottom: 12px;
        border-bottom: 1px solid #e2e8f0;
    }

    .form-section-title:first-child {
        margin-top: 0;
    }

    .job-form-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 20px;
    }

    .job-form-group {
        display: flex;
        flex-direction: column;
        gap: 8px;
    }

    .job-form-group.full-width {
        grid-column: 1 / -1;
    }

    .job-form-group label {
        color: #334155;
        font-weight: 600;
        font-size: 14px;
    }

    .job-form-group input,
    .job-form-group select,
    .job-form-group textarea {
        width: 100%;
        box-sizing: border-box;
        border: 1px solid #cbd5e1;
        border-radius: 9px;
        padding: 12px 14px;
        font: inherit;
        color: #1e293b;
        background: #fff;
        outline: none;
    }

    .job-form-group input:focus,
    .job-form-group select:focus,
    .job-form-group textarea:focus {
        border-color: #2563eb;
        box-shadow: 0 0 0 3px rgba(37, 99, 235, .10);
    }

    .job-form-group textarea {
        min-height: 130px;
        resize: vertical;
    }

    .job-form-help {
        color: #94a3b8;
        font-size: 12px;
    }

    .salary-grid {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 12px;
    }

    .job-alert {
        padding: 14px 17px;
        border-radius: 9px;
        margin-bottom: 20px;
        font-size: 14px;
    }

    .job-alert.error {
        background: #fef2f2;
        color: #b91c1c;
        border: 1px solid #fecaca;
    }

    .job-submit-area {
        display: flex;
        justify-content: flex-end;
        gap: 12px;
        margin-top: 30px;
        padding-top: 22px;
        border-top: 1px solid #e2e8f0;
    }

    .job-submit-area a {
        text-decoration: none;
        display: inline-flex;
        align-items: center;
    }

    @media (max-width: 650px) {
        .job-form-card {
            padding: 20px;
        }

        .job-form-grid,
        .salary-grid {
            grid-template-columns: 1fr;
        }

        .job-page-header h1 {
            font-size: 24px;
        }

        .job-submit-area {
            flex-direction: column;
        }

        .job-submit-area .btn {
            width: 100%;
            justify-content: center;
        }
    }
</style>

<section class="job-page">
    <div class="container">

        <div class="job-page-header">
            <h1>➕ Post a New Job</h1>
            <p>Create a job opportunity and find qualified candidates.</p>
        </div>

        <div class="job-form-card">

            <?php if (!empty($errors)): ?>
                <div class="job-alert error">
                    <strong>Please correct the following:</strong>
                    <ul>
                        <?php foreach ($errors as $error): ?>
                            <li><?= e($error) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <form method="POST" action="">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e(csrf_token()) ?>">

                <h2 class="form-section-title">📌 Basic Job Information</h2>

                <div class="job-form-grid">

                    <div class="job-form-group full-width">
                        <label for="title">Job Title *</label>
                        <input
                            type="text"
                            id="title"
                            name="title"
                            maxlength="180"
                            placeholder="Example: Full Stack Web Developer"
                            value="<?= e($form['title']) ?>"
                            required>
                    </div>

                    <div class="job-form-group">
                        <label for="category_id">Job Category</label>
                        <select name="category_id" id="category_id">
                            <option value="">Select Category</option>

                            <?php foreach ($categories as $category): ?>
                                <option
                                    value="<?= (int) $category['id'] ?>"
                                    <?= (string) $form['category_id'] === (string) $category['id'] ? 'selected' : '' ?>>
                                    <?= e($category['category_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="job-form-group">
                        <label for="employment_type">Employment Type *</label>
                        <select name="employment_type" id="employment_type" required>
                            <option value="full_time" <?= $form['employment_type'] === 'full_time' ? 'selected' : '' ?>>Full Time</option>
                            <option value="part_time" <?= $form['employment_type'] === 'part_time' ? 'selected' : '' ?>>Part Time</option>
                            <option value="contract" <?= $form['employment_type'] === 'contract' ? 'selected' : '' ?>>Contract</option>
                            <option value="internship" <?= $form['employment_type'] === 'internship' ? 'selected' : '' ?>>Internship</option>
                            <option value="temporary" <?= $form['employment_type'] === 'temporary' ? 'selected' : '' ?>>Temporary</option>
                        </select>
                    </div>

                    <div class="job-form-group">
                        <label for="workplace_type">Workplace Type *</label>
                        <select name="workplace_type" id="workplace_type" required>
                            <option value="onsite" <?= $form['workplace_type'] === 'onsite' ? 'selected' : '' ?>>Onsite</option>
                            <option value="remote" <?= $form['workplace_type'] === 'remote' ? 'selected' : '' ?>>Remote</option>
                            <option value="hybrid" <?= $form['workplace_type'] === 'hybrid' ? 'selected' : '' ?>>Hybrid</option>
                        </select>
                    </div>

                    <div class="job-form-group">
                        <label for="location">Location</label>
                        <input
                            type="text"
                            id="location"
                            name="location"
                            maxlength="180"
                            placeholder="Example: Addis Ababa"
                            value="<?= e($form['location']) ?>">
                    </div>

                    <div class="job-form-group">
                        <label for="country">Country *</label>
                        <input
                            type="text"
                            id="country"
                            name="country"
                            maxlength="100"
                            value="<?= e($form['country']) ?>"
                            required>
                    </div>

                </div>

                <h2 class="form-section-title">💰 Salary Information</h2>

                <div class="salary-grid">

                    <div class="job-form-group">
                        <label for="salary_min">Minimum Salary</label>
                        <input
                            type="number"
                            id="salary_min"
                            name="salary_min"
                            min="0"
                            step="0.01"
                            placeholder="0.00"
                            value="<?= e($form['salary_min']) ?>">
                    </div>

                    <div class="job-form-group">
                        <label for="salary_max">Maximum Salary</label>
                        <input
                            type="number"
                            id="salary_max"
                            name="salary_max"
                            min="0"
                            step="0.01"
                            placeholder="0.00"
                            value="<?= e($form['salary_max']) ?>">
                    </div>

                    <div class="job-form-group">
                        <label for="currency">Currency</label>
                        <select name="currency" id="currency">
                            <option value="ETB" <?= $form['currency'] === 'ETB' ? 'selected' : '' ?>>ETB - Ethiopian Birr</option>
                            <option value="USD" <?= $form['currency'] === 'USD' ? 'selected' : '' ?>>USD - US Dollar</option>
                            <option value="EUR" <?= $form['currency'] === 'EUR' ? 'selected' : '' ?>>EUR - Euro</option>
                            <option value="GBP" <?= $form['currency'] === 'GBP' ? 'selected' : '' ?>>GBP - British Pound</option>
                        </select>
                    </div>

                </div>

                <h2 class="form-section-title">📝 Job Description</h2>

                <div class="job-form-grid">

                    <div class="job-form-group full-width">
                        <label for="description">Job Description *</label>
                        <textarea
                            id="description"
                            name="description"
                            placeholder="Describe the job opportunity..."
                            required><?= e($form['description']) ?></textarea>
                    </div>

                    <div class="job-form-group full-width">
                        <label for="responsibilities">Responsibilities</label>
                        <textarea
                            id="responsibilities"
                            name="responsibilities"
                            placeholder="List the main responsibilities..."><?= e($form['responsibilities']) ?></textarea>
                    </div>

                    <div class="job-form-group full-width">
                        <label for="requirements">Requirements</label>
                        <textarea
                            id="requirements"
                            name="requirements"
                            placeholder="Education, skills, experience and other requirements..."><?= e($form['requirements']) ?></textarea>
                    </div>

                    <div class="job-form-group">
                        <label for="deadline">Application Deadline</label>
                        <input
                            type="date"
                            id="deadline"
                            name="deadline"
                            min="<?= e(date('Y-m-d')) ?>"
                            value="<?= e($form['deadline']) ?>">
                        <small class="job-form-help">
                            Leave empty if there is no fixed deadline.
                        </small>
                    </div>

                </div>

                <div class="job-submit-area">

                    <a
                        href="<?= e(url('employer_dashboard.php')) ?>"
                        class="btn btn-outline">
                        Cancel
                    </a>

                    <button type="submit" class="btn btn-primary">
                        Submit Job for Approval →
                    </button>

                </div>

            </form>

        </div>

    </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>