<?php

require_once __DIR__ . '/../app/config/app.php';
require_once __DIR__ . '/../app/helpers/functions.php';
require_once __DIR__ . '/../app/config/session.php';
require_once __DIR__ . '/../app/config/database.php';
require_once __DIR__ . '/../app/helpers/auth.php';
require_once __DIR__ . '/../app/helpers/csrf.php';

require_role('job_seeker');

$user = current_user();
$connection = db();

$errors = [];
$success = '';

/*
|--------------------------------------------------------------------------
| Load Job Seeker Profile
|--------------------------------------------------------------------------
*/

$sql = "
    SELECT
        u.id AS user_id,
        u.full_name,
        u.email,
        u.phone,
        js.id AS profile_id,
        js.date_of_birth,
        js.gender,
        js.education_level,
        js.experience_years,
        js.current_location,
        js.professional_title,
        js.bio,
        js.linkedin_url,
        js.portfolio_url
    FROM users u
    LEFT JOIN job_seekers js ON js.user_id = u.id
    WHERE u.id = :user_id
    LIMIT 1
";

$stmt = $connection->prepare($sql);
$stmt->execute(['user_id' => $user['id']]);
$profile = $stmt->fetch();

if (!$profile) {
    http_response_code(404);
    exit('User profile not found.');
}

/*
|--------------------------------------------------------------------------
| Handle Profile Update
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!csrf_verify()) {
        $errors[] = 'Invalid security token. Please refresh the page and try again.';
    }

    $fullName = trim($_POST['full_name'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $dateOfBirth = trim($_POST['date_of_birth'] ?? '');
    $gender = trim($_POST['gender'] ?? '');
    $education = trim($_POST['education_level'] ?? '');
    $experience = trim($_POST['experience_years'] ?? '0');
    $location = trim($_POST['current_location'] ?? '');
    $professionalTitle = trim($_POST['professional_title'] ?? '');
    $bio = trim($_POST['bio'] ?? '');
    $linkedin = trim($_POST['linkedin_url'] ?? '');
    $portfolio = trim($_POST['portfolio_url'] ?? '');

    // Required fields
    if ($fullName === '') {
        $errors[] = 'Full name is required.';
    }

    if (strlen($fullName) > 150) {
        $errors[] = 'Full name must not exceed 150 characters.';
    }

    if ($phone !== '' && strlen($phone) > 30) {
        $errors[] = 'Phone number must not exceed 30 characters.';
    }

    // Gender validation
    if (!in_array($gender, ['', 'male', 'female', 'other'], true)) {
        $errors[] = 'Please select a valid gender.';
    }

    // Date validation
    if ($dateOfBirth !== '') {
        $date = DateTime::createFromFormat('Y-m-d', $dateOfBirth);

        if (!$date || $date->format('Y-m-d') !== $dateOfBirth) {
            $errors[] = 'Please enter a valid date of birth.';
        } elseif ($dateOfBirth > date('Y-m-d')) {
            $errors[] = 'Date of birth cannot be in the future.';
        }
    }

    // Experience validation
    if (
        !is_numeric($experience) ||
        (float)$experience < 0 ||
        (float)$experience > 99.9
    ) {
        $errors[] = 'Experience must be between 0 and 99.9 years.';
    }

    if (strlen($education) > 120) {
        $errors[] = 'Education level is too long.';
    }

    if (strlen($location) > 180) {
        $errors[] = 'Location must not exceed 180 characters.';
    }

    if (strlen($professionalTitle) > 180) {
        $errors[] = 'Professional title must not exceed 180 characters.';
    }

    // URL validation
    foreach (
        [
            'LinkedIn URL' => $linkedin,
            'Portfolio URL' => $portfolio
        ] as $label => $value
    ) {

        if ($value !== '' && (
            !filter_var($value, FILTER_VALIDATE_URL) ||
            !in_array(
                strtolower((string)parse_url($value, PHP_URL_SCHEME)),
                ['http', 'https'],
                true
            )
        )) {
            $errors[] = $label . ' must be a valid HTTP or HTTPS URL.';
        }
    }

    if (!$errors) {

        try {

            $connection->beginTransaction();

            // Update user information
            $updateUser = $connection->prepare("
                UPDATE users
                SET full_name = :full_name,
                    phone = :phone
                WHERE id = :user_id
                  AND role = 'job_seeker'
            ");

            $updateUser->execute([
                'full_name' => $fullName,
                'phone' => $phone !== '' ? $phone : null,
                'user_id' => $user['id']
            ]);

            // Check whether the profile already exists
            $checkProfile = $connection->prepare("
                SELECT id
                FROM job_seekers
                WHERE user_id = :user_id
                LIMIT 1
            ");

            $checkProfile->execute([
                'user_id' => $user['id']
            ]);

            $existingProfile = $checkProfile->fetch();

            $profileData = [
                'date_of_birth' => $dateOfBirth !== '' ? $dateOfBirth : null,
                'gender' => $gender !== '' ? $gender : null,
                'education_level' => $education !== '' ? $education : null,
                'experience_years' => (float)$experience,
                'current_location' => $location !== '' ? $location : null,
                'professional_title' => $professionalTitle !== '' ? $professionalTitle : null,
                'bio' => $bio !== '' ? $bio : null,
                'linkedin_url' => $linkedin !== '' ? $linkedin : null,
                'portfolio_url' => $portfolio !== '' ? $portfolio : null
            ];

            if ($existingProfile) {

                $updateProfile = $connection->prepare("
                    UPDATE job_seekers SET
                        date_of_birth = :date_of_birth,
                        gender = :gender,
                        education_level = :education_level,
                        experience_years = :experience_years,
                        current_location = :current_location,
                        professional_title = :professional_title,
                        bio = :bio,
                        linkedin_url = :linkedin_url,
                        portfolio_url = :portfolio_url
                    WHERE user_id = :user_id
                ");

                $updateProfile->execute(
                    array_merge($profileData, [
                        'user_id' => $user['id']
                    ])
                );
            } else {

                $insertProfile = $connection->prepare("
                    INSERT INTO job_seekers (
                        user_id,
                        date_of_birth,
                        gender,
                        education_level,
                        experience_years,
                        current_location,
                        professional_title,
                        bio,
                        linkedin_url,
                        portfolio_url
                    ) VALUES (
                        :user_id,
                        :date_of_birth,
                        :gender,
                        :education_level,
                        :experience_years,
                        :current_location,
                        :professional_title,
                        :bio,
                        :linkedin_url,
                        :portfolio_url
                    )
                ");

                $insertProfile->execute(
                    array_merge($profileData, [
                        'user_id' => $user['id']
                    ])
                );
            }

            $connection->commit();

            $success = 'Your profile has been updated successfully!';

            // Refresh profile information
            $stmt->execute(['user_id' => $user['id']]);
            $profile = $stmt->fetch();
        } catch (Throwable $exception) {

            if ($connection->inTransaction()) {
                $connection->rollBack();
            }

            error_log('Job Seeker Profile Error: ' . $exception->getMessage());

            $errors[] = 'Unable to update your profile. Please try again.';
        }
    }
}

/*
|--------------------------------------------------------------------------
| Profile Completion
|--------------------------------------------------------------------------
*/

$completionFields = [
    $profile['full_name'] ?? '',
    $profile['phone'] ?? '',
    $profile['date_of_birth'] ?? '',
    $profile['gender'] ?? '',
    $profile['education_level'] ?? '',
    $profile['current_location'] ?? '',
    $profile['professional_title'] ?? '',
    $profile['bio'] ?? '',
    $profile['linkedin_url'] ?? '',
    $profile['portfolio_url'] ?? ''
];

$completedFields = 0;

foreach ($completionFields as $field) {
    if (trim((string)$field) !== '') {
        $completedFields++;
    }
}

$completion = (int)round(
    ($completedFields / count($completionFields)) * 100
);

$pageTitle = 'My Professional Profile';

require_once __DIR__ . '/../includes/header.php';

?>

<style>
    .profile-page {
        background: #f5f7fb;
        min-height: 100vh;
        padding: 35px 0 60px;
    }

    .profile-container {
        width: min(1120px, 94%);
        margin: auto;
    }

    .profile-heading {
        margin-bottom: 28px;
    }

    .profile-heading h1 {
        color: #14213d;
        font-size: 30px;
        margin-bottom: 8px;
        font-weight: 800;
    }

    .profile-heading p {
        color: #64748b;
        font-size: 14px;
    }

    .profile-layout {
        display: grid;
        grid-template-columns: 290px 1fr;
        gap: 24px;
        align-items: start;
    }

    .profile-card,
    .form-card {
        background: #fff;
        border: 1px solid #e8edf4;
        border-radius: 16px;
        box-shadow: 0 5px 20px rgba(15, 23, 42, .04);
    }

    .profile-card {
        padding: 26px;
        text-align: center;
    }

    .profile-avatar {
        width: 88px;
        height: 88px;
        border-radius: 50%;
        background: linear-gradient(135deg, #1d4ed8, #6366f1);
        color: white;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 34px;
        font-weight: 800;
        margin: 0 auto 16px;
    }

    .profile-card h2 {
        color: #14213d;
        font-size: 19px;
        margin-bottom: 6px;
    }

    .profile-card .profile-title {
        color: #64748b;
        font-size: 13px;
        margin-bottom: 20px;
    }

    .completion-label {
        display: flex;
        justify-content: space-between;
        font-size: 13px;
        color: #475569;
        margin-bottom: 9px;
    }

    .progress-track {
        height: 9px;
        background: #e9eef5;
        border-radius: 20px;
        overflow: hidden;
    }

    .progress-fill {
        height: 100%;
        background: #2563eb;
        border-radius: 20px;
        transition: width .3s ease;
    }

    .completion-note {
        margin-top: 12px;
        color: #64748b;
        font-size: 12px;
        line-height: 1.6;
    }

    .profile-navigation {
        margin-top: 25px;
        border-top: 1px solid #edf0f5;
        padding-top: 18px;
        text-align: left;
    }

    .profile-navigation a {
        display: block;
        padding: 12px 13px;
        text-decoration: none;
        color: #475569;
        border-radius: 9px;
        font-size: 14px;
        margin-bottom: 5px;
        transition: .2s;
    }

    .profile-navigation a:hover,
    .profile-navigation a.active {
        background: #eff6ff;
        color: #1d4ed8;
    }

    .form-card {
        padding: 30px;
    }

    .form-section {
        margin-bottom: 30px;
    }

    .form-section h3 {
        color: #172554;
        font-size: 18px;
        margin-bottom: 7px;
    }

    .form-section>p {
        color: #64748b;
        font-size: 13px;
        margin-bottom: 22px;
    }

    .form-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 19px;
    }

    .form-group {
        display: flex;
        flex-direction: column;
        gap: 8px;
    }

    .form-group.full-width {
        grid-column: 1 / -1;
    }

    .form-group label {
        color: #334155;
        font-size: 13px;
        font-weight: 700;
    }

    .form-group input,
    .form-group select,
    .form-group textarea {
        width: 100%;
        padding: 12px 13px;
        border: 1px solid #dce3ed;
        border-radius: 9px;
        font-family: inherit;
        font-size: 14px;
        color: #1e293b;
        background: #fff;
        outline: none;
        box-sizing: border-box;
        transition: .2s;
    }

    .form-group input:focus,
    .form-group select:focus,
    .form-group textarea:focus {
        border-color: #3b82f6;
        box-shadow: 0 0 0 3px rgba(59, 130, 246, .10);
    }

    .form-group textarea {
        min-height: 125px;
        resize: vertical;
    }

    .form-group input[readonly] {
        background: #f1f5f9;
        color: #64748b;
        cursor: not-allowed;
    }

    .form-divider {
        border: 0;
        border-top: 1px solid #edf0f5;
        margin: 28px 0;
    }

    .form-actions {
        display: flex;
        justify-content: flex-end;
        gap: 12px;
        flex-wrap: wrap;
    }

    .btn-save {
        border: none;
        background: #1d4ed8;
        color: white;
        padding: 13px 23px;
        border-radius: 9px;
        font-size: 14px;
        font-weight: 700;
        cursor: pointer;
        transition: .2s;
    }

    .btn-save:hover {
        background: #1e40af;
        transform: translateY(-1px);
    }

    .btn-cancel {
        display: inline-flex;
        align-items: center;
        text-decoration: none;
        background: #f1f5f9;
        color: #475569;
        padding: 13px 20px;
        border-radius: 9px;
        font-size: 14px;
        font-weight: 700;
    }

    .alert {
        padding: 14px 17px;
        border-radius: 9px;
        margin-bottom: 20px;
        font-size: 14px;
        line-height: 1.6;
    }

    .alert-success {
        background: #ecfdf5;
        border: 1px solid #a7f3d0;
        color: #047857;
    }

    .alert-error {
        background: #fef2f2;
        border: 1px solid #fecaca;
        color: #b91c1c;
    }

    @media(max-width: 800px) {
        .profile-layout {
            grid-template-columns: 1fr;
        }

        .profile-card {
            max-width: none;
        }
    }

    @media(max-width: 560px) {
        .form-card {
            padding: 20px 16px;
        }

        .form-grid {
            grid-template-columns: 1fr;
        }

        .form-group.full-width {
            grid-column: auto;
        }

        .profile-heading h1 {
            font-size: 24px;
        }

        .form-actions {
            flex-direction: column;
        }

        .btn-save,
        .btn-cancel {
            width: 100%;
            justify-content: center;
            text-align: center;
            box-sizing: border-box;
        }
    }
</style>

<main class="profile-page">

    <div class="profile-container">

        <div class="profile-heading">
            <h1>My Professional Profile</h1>
            <p>Manage your personal information and professional identity.</p>
        </div>

        <div class="profile-layout">

            <!-- PROFILE SIDEBAR -->

            <aside class="profile-card">

                <div class="profile-avatar">
                    <?= e(strtoupper(substr(
                        (string)$profile['full_name'],
                        0,
                        1
                    ))) ?>
                </div>

                <h2><?= e($profile['full_name'] ?? '') ?></h2>

                <p class="profile-title">
                    <?= e($profile['professional_title'] ?: 'Job Seeker') ?>
                </p>

                <div class="completion-label">
                    <strong>Profile Completion</strong>
                    <strong><?= $completion ?>%</strong>
                </div>

                <div
                    class="progress-track"
                    role="progressbar"
                    aria-valuenow="<?= $completion ?>"
                    aria-valuemin="0"
                    aria-valuemax="100">
                    <div
                        class="progress-fill"
                        style="width: <?= $completion ?>%;"></div>
                </div>

                <p class="completion-note">
                    Complete your profile to present yourself better
                    to potential employers.
                </p>

                <nav class="profile-navigation">

                    <a href="<?= url('job_seeker_dashboard.php') ?>">
                        Dashboard
                    </a>

                    <a href="<?= url('job_seeker/profile.php') ?>" class="active">
                        My Profile
                    </a>

                    <a href="<?= url('index.php#jobs') ?>">
                        Find Jobs
                    </a>

                    <a href="<?= url('index.php#companies') ?>">
                        Explore Companies
                    </a>

                </nav>

            </aside>

            <!-- PROFILE FORM -->

            <section class="form-card">

                <?php if ($success): ?>
                    <div class="alert alert-success">
                        <?= e($success) ?>
                    </div>
                <?php endif; ?>

                <?php if ($errors): ?>
                    <div class="alert alert-error">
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

                    <!-- PERSONAL INFORMATION -->

                    <div class="form-section">

                        <h3>Personal Information</h3>

                        <p>
                            Your basic account and contact information.
                        </p>

                        <div class="form-grid">

                            <div class="form-group">
                                <label for="full_name">Full Name *</label>

                                <input
                                    type="text"
                                    id="full_name"
                                    name="full_name"
                                    maxlength="150"
                                    required
                                    value="<?= e($profile['full_name'] ?? '') ?>">
                            </div>

                            <div class="form-group">
                                <label for="email">Email Address</label>

                                <input
                                    type="email"
                                    id="email"
                                    value="<?= e($profile['email'] ?? '') ?>"
                                    readonly>
                            </div>

                            <div class="form-group">
                                <label for="phone">Phone Number</label>

                                <input
                                    type="text"
                                    id="phone"
                                    name="phone"
                                    maxlength="30"
                                    value="<?= e($profile['phone'] ?? '') ?>"
                                    placeholder="+251 9XXXXXXXX">
                            </div>

                            <div class="form-group">
                                <label for="date_of_birth">Date of Birth</label>

                                <input
                                    type="date"
                                    id="date_of_birth"
                                    name="date_of_birth"
                                    max="<?= date('Y-m-d') ?>"
                                    value="<?= e($profile['date_of_birth'] ?? '') ?>">
                            </div>

                            <div class="form-group">
                                <label for="gender">Gender</label>

                                <select id="gender" name="gender">
                                    <option value="">Select Gender</option>

                                    <option value="male"
                                        <?= ($profile['gender'] ?? '') === 'male' ? 'selected' : '' ?>>
                                        Male
                                    </option>

                                    <option value="female"
                                        <?= ($profile['gender'] ?? '') === 'female' ? 'selected' : '' ?>>
                                        Female
                                    </option>

                                    <option value="other"
                                        <?= ($profile['gender'] ?? '') === 'other' ? 'selected' : '' ?>>
                                        Other
                                    </option>
                                </select>
                            </div>

                            <div class="form-group">
                                <label for="current_location">Current Location</label>

                                <input
                                    type="text"
                                    id="current_location"
                                    name="current_location"
                                    maxlength="180"
                                    value="<?= e($profile['current_location'] ?? '') ?>"
                                    placeholder="e.g. Dessie, Ethiopia">
                            </div>

                        </div>
                    </div>

                    <hr class="form-divider">

                    <!-- PROFESSIONAL INFORMATION -->

                    <div class="form-section">

                        <h3>Professional Information</h3>

                        <p>
                            Help employers understand your qualifications
                            and career background.
                        </p>

                        <div class="form-grid">

                            <div class="form-group">
                                <label for="professional_title">
                                    Professional Title
                                </label>

                                <input
                                    type="text"
                                    id="professional_title"
                                    name="professional_title"
                                    maxlength="180"
                                    value="<?= e($profile['professional_title'] ?? '') ?>"
                                    placeholder="e.g. Full Stack Web Developer">
                            </div>

                            <div class="form-group">
                                <label for="education_level">
                                    Education Level
                                </label>

                                <select
                                    id="education_level"
                                    name="education_level">
                                    <option value="">Select Education</option>

                                    <?php
                                    $educationOptions = [
                                        'High School',
                                        'Certificate',
                                        'Diploma',
                                        'Bachelor Degree',
                                        'Master Degree',
                                        'PhD',
                                        'Other'
                                    ];
                                    ?>

                                    <?php foreach ($educationOptions as $option): ?>
                                        <option
                                            value="<?= e($option) ?>"
                                            <?= ($profile['education_level'] ?? '') === $option ? 'selected' : '' ?>>
                                            <?= e($option) ?>
                                        </option>
                                    <?php endforeach; ?>

                                    <?php if (
                                        !empty($profile['education_level']) &&
                                        !in_array($profile['education_level'], $educationOptions, true)
                                    ): ?>
                                        <option
                                            value="<?= e($profile['education_level']) ?>"
                                            selected>
                                            <?= e($profile['education_level']) ?>
                                        </option>
                                    <?php endif; ?>

                                </select>
                            </div>

                            <div class="form-group">
                                <label for="experience_years">
                                    Experience (Years)
                                </label>

                                <input
                                    type="number"
                                    id="experience_years"
                                    name="experience_years"
                                    min="0"
                                    max="99.9"
                                    step="0.1"
                                    value="<?= e((string)($profile['experience_years'] ?? '0.0')) ?>">
                            </div>

                            <div class="form-group full-width">
                                <label for="bio">
                                    Professional Summary
                                </label>

                                <textarea
                                    id="bio"
                                    name="bio"
                                    maxlength="5000"
                                    placeholder="Write a short professional summary about yourself..."><?= e($profile['bio'] ?? '') ?></textarea>
                            </div>

                        </div>
                    </div>

                    <hr class="form-divider">

                    <!-- ONLINE PRESENCE -->

                    <div class="form-section">

                        <h3>Online Professional Presence</h3>

                        <p>
                            Add links to your professional and portfolio profiles.
                        </p>

                        <div class="form-grid">

                            <div class="form-group">
                                <label for="linkedin_url">LinkedIn URL</label>

                                <input
                                    type="url"
                                    id="linkedin_url"
                                    name="linkedin_url"
                                    maxlength="255"
                                    value="<?= e($profile['linkedin_url'] ?? '') ?>"
                                    placeholder="https://linkedin.com/in/yourname">
                            </div>

                            <div class="form-group">
                                <label for="portfolio_url">Portfolio URL</label>

                                <input
                                    type="url"
                                    id="portfolio_url"
                                    name="portfolio_url"
                                    maxlength="255"
                                    value="<?= e($profile['portfolio_url'] ?? '') ?>"
                                    placeholder="https://yourportfolio.com">
                            </div>

                        </div>

                    </div>

                    <hr class="form-divider">

                    <div class="form-actions">

                        <a
                            href="<?= url('job_seeker_dashboard.php') ?>"
                            class="btn-cancel">
                            Cancel
                        </a>

                        <button type="submit" class="btn-save">
                            Save Profile
                        </button>

                    </div>

                </form>

            </section>

        </div>

    </div>

</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>