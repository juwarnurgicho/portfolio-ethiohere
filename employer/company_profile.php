<?php

require_once __DIR__ . '/../app/config/app.php';
require_once __DIR__ . '/../app/helpers/functions.php';
require_once __DIR__ . '/../app/config/session.php';
require_once __DIR__ . '/../app/config/database.php';
require_once __DIR__ . '/../app/helpers/auth.php';
require_once __DIR__ . '/../app/helpers/csrf.php';
require_once __DIR__ . '/../app/models/Company.php';

require_role('employer');

$user = current_user();
$companyModel = new Company(db());

$errors = [];
$success = '';

$company = $companyModel->findByEmployer((int) $user['id']);

$form = [
    'company_name' => $company['company_name'] ?? '',
    'industry' => $company['industry'] ?? '',
    'description' => $company['description'] ?? '',
    'website' => $company['website'] ?? '',
    'email' => $company['email'] ?? '',
    'phone' => $company['phone'] ?? '',
    'address' => $company['address'] ?? '',
    'country' => $company['country'] ?? 'Ethiopia'
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Invalid form request. Please refresh the page.';
    }

    foreach ($form as $field => $default) {
        $form[$field] = trim($_POST[$field] ?? $default);
    }

    if ($form['company_name'] === '') {
        $errors[] = 'Company name is required.';
    } elseif (strlen($form['company_name']) > 180) {
        $errors[] = 'Company name is too long.';
    }

    if (strlen($form['industry']) > 120) {
        $errors[] = 'Industry must not exceed 120 characters.';
    }

    if (strlen($form['website']) > 255) {
        $errors[] = 'Website URL is too long.';
    } elseif (
        $form['website'] !== '' &&
        !filter_var($form['website'], FILTER_VALIDATE_URL)
    ) {
        $errors[] = 'Please enter a valid website URL including https://.';
    }

    if (
        $form['email'] !== '' &&
        !filter_var($form['email'], FILTER_VALIDATE_EMAIL)
    ) {
        $errors[] = 'Please enter a valid company email.';
    }

    if (strlen($form['email']) > 150) {
        $errors[] = 'Company email is too long.';
    }

    if (strlen($form['phone']) > 30) {
        $errors[] = 'Phone number is too long.';
    }

    if (strlen($form['address']) > 255) {
        $errors[] = 'Address is too long.';
    }

    if (strlen($form['country']) > 100) {
        $errors[] = 'Country name is too long.';
    }

    if (strlen($form['description']) > 20000) {
        $errors[] = 'Company description is too long.';
    }

    // Keep the existing logo unless a new valid image is uploaded.
    $logoPath = $company['logo'] ?? null;
    $newLogoAbsolutePath = null;

    if (
        isset($_FILES['logo']) &&
        $_FILES['logo']['error'] !== UPLOAD_ERR_NO_FILE
    ) {
        $file = $_FILES['logo'];

        if ($file['error'] !== UPLOAD_ERR_OK) {
            $errors[] = 'Logo upload failed. Please try again.';
        } elseif ($file['size'] > 2 * 1024 * 1024) {
            $errors[] = 'Logo must be 2 MB or smaller.';
        } else {

            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($file['tmp_name']);

            $allowedTypes = [
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/webp' => 'webp'
            ];

            if (
                !isset($allowedTypes[$mime]) ||
                @getimagesize($file['tmp_name']) === false
            ) {
                $errors[] = 'Logo must be JPG, PNG or WEBP image.';
            } else {
                $uploadDirectory =
                    __DIR__ . '/../storage/uploads/companies/';

                if (
                    !is_dir($uploadDirectory) ||
                    !is_writable($uploadDirectory)
                ) {
                    $errors[] = 'Company upload folder is not writable.';
                } else {
                    $fileName = bin2hex(random_bytes(16))
                        . '.' . $allowedTypes[$mime];

                    $newLogoAbsolutePath = $uploadDirectory . $fileName;
                    $logoPath = 'storage/uploads/companies/' . $fileName;
                }
            }
        }
    }

    if (empty($errors)) {

        try {
            if ($newLogoAbsolutePath !== null) {
                if (!move_uploaded_file(
                    $_FILES['logo']['tmp_name'],
                    $newLogoAbsolutePath
                )) {
                    throw new RuntimeException('Unable to save company logo.');
                }
            }

            $companyModel->save(
                (int) $user['id'],
                [
                    'company_name' => $form['company_name'],
                    'industry' => $form['industry'],
                    'description' => $form['description'],
                    'website' => $form['website'],
                    'email' => $form['email'],
                    'phone' => $form['phone'],
                    'logo' => $logoPath,
                    'address' => $form['address'],
                    'country' => $form['country']
                ]
            );

            $_SESSION['company_flash_success'] =
                'Company profile saved successfully.';

            redirect('employer/company_profile.php');
        } catch (Throwable $exception) {

            if (
                $newLogoAbsolutePath !== null &&
                is_file($newLogoAbsolutePath)
            ) {
                unlink($newLogoAbsolutePath);
            }

            error_log('Company Profile Error: ' . $exception->getMessage());

            $errors[] = 'Unable to save company profile. Please try again.';
        }
    }
}

if (isset($_SESSION['company_flash_success'])) {
    $success = $_SESSION['company_flash_success'];
    unset($_SESSION['company_flash_success']);
}

$pageTitle = 'Company Profile';

require_once __DIR__ . '/../includes/header.php';
?>

<style>
    .company-page {
        background: #f4f7fb;
        min-height: 80vh;
        padding: 40px 0 60px;
    }

    .company-container {
        max-width: 950px;
        margin: auto;
    }

    .company-heading {
        margin-bottom: 25px;
    }

    .company-heading h1 {
        color: #172554;
        font-size: 29px;
        margin-bottom: 8px;
    }

    .company-heading p {
        color: #64748b;
        margin: 0;
    }

    .company-card {
        background: #fff;
        border-radius: 16px;
        padding: 30px;
        box-shadow: 0 6px 25px rgba(15, 23, 42, .05);
    }

    .company-form-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 20px;
    }

    .company-field {
        margin-bottom: 18px;
    }

    .company-field.full-width {
        grid-column: 1 / -1;
    }

    .company-field label {
        display: block;
        font-size: 14px;
        font-weight: 600;
        color: #334155;
        margin-bottom: 8px;
    }

    .company-field input,
    .company-field select,
    .company-field textarea {
        box-sizing: border-box;
        width: 100%;
        padding: 13px 14px;
        border: 1px solid #cbd5e1;
        border-radius: 9px;
        font-size: 14px;
        font-family: inherit;
        background: #fff;
    }

    .company-field textarea {
        min-height: 140px;
        resize: vertical;
    }

    .company-field input:focus,
    .company-field textarea:focus,
    .company-field select:focus {
        outline: none;
        border-color: #2563eb;
        box-shadow: 0 0 0 3px rgba(37, 99, 235, .1);
    }

    .company-logo-preview {
        width: 100px;
        height: 100px;
        object-fit: contain;
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        padding: 5px;
        margin-bottom: 12px;
        background: #f8fafc;
    }

    .company-errors,
    .company-success {
        padding: 14px 17px;
        border-radius: 9px;
        margin-bottom: 20px;
    }

    .company-errors {
        background: #fff1f2;
        color: #be123c;
        border: 1px solid #fecdd3;
    }

    .company-success {
        background: #ecfdf5;
        color: #047857;
        border: 1px solid #a7f3d0;
    }

    .company-actions {
        display: flex;
        gap: 12px;
        margin-top: 10px;
    }

    .company-actions button {
        border: none;
        cursor: pointer;
    }

    .company-back {
        display: inline-block;
        margin-top: 22px;
        color: #2563eb;
        text-decoration: none;
        font-weight: 600;
    }

    @media(max-width: 650px) {
        .company-card {
            padding: 20px;
        }

        .company-form-grid {
            grid-template-columns: 1fr;
            gap: 0;
        }

        .company-field.full-width {
            grid-column: auto;
        }

        .company-heading h1 {
            font-size: 23px;
        }

        .company-actions {
            flex-direction: column;
        }
    }
</style>

<section class="company-page">
    <div class="container company-container">

        <div class="company-heading">
            <h1>Company Profile</h1>
            <p>
                Create and manage your company information on EthioHire.
            </p>
        </div>

        <div class="company-card">

            <?php if ($success !== ''): ?>
                <div class="company-success">
                    <?= e($success) ?>
                </div>
            <?php endif; ?>

            <?php if (!empty($errors)): ?>
                <div class="company-errors">
                    <strong>Please correct these issues:</strong>
                    <ul>
                        <?php foreach ($errors as $error): ?>
                            <li><?= e($error) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <form method="POST"
                enctype="multipart/form-data"
                action="<?= e(url('employer/company_profile.php')) ?>">

                <input type="hidden"
                    name="csrf_token"
                    value="<?= e(csrf_token()) ?>">

                <div class="company-form-grid">

                    <div class="company-field full-width">
                        <label for="company_name">Company Name *</label>
                        <input type="text"
                            id="company_name"
                            name="company_name"
                            maxlength="180"
                            value="<?= e($form['company_name']) ?>"
                            placeholder="Enter your company name"
                            required>
                    </div>

                    <div class="company-field">
                        <label for="industry">Industry</label>
                        <input type="text"
                            id="industry"
                            name="industry"
                            maxlength="120"
                            value="<?= e($form['industry']) ?>"
                            placeholder="e.g. Information Technology">
                    </div>

                    <div class="company-field">
                        <label for="email">Company Email</label>
                        <input type="email"
                            id="email"
                            name="email"
                            maxlength="150"
                            value="<?= e($form['email']) ?>"
                            placeholder="company@example.com">
                    </div>

                    <div class="company-field">
                        <label for="phone">Phone Number</label>
                        <input type="tel"
                            id="phone"
                            name="phone"
                            maxlength="30"
                            value="<?= e($form['phone']) ?>"
                            placeholder="+251 9XXXXXXXX">
                    </div>

                    <div class="company-field">
                        <label for="website">Website</label>
                        <input type="url"
                            id="website"
                            name="website"
                            maxlength="255"
                            value="<?= e($form['website']) ?>"
                            placeholder="https://example.com">
                    </div>

                    <div class="company-field">
                        <label for="address">Company Address</label>
                        <input type="text"
                            id="address"
                            name="address"
                            maxlength="255"
                            value="<?= e($form['address']) ?>"
                            placeholder="Addis Ababa, Bole">
                    </div>

                    <div class="company-field">
                        <label for="country">Country</label>
                        <input type="text"
                            id="country"
                            name="country"
                            maxlength="100"
                            value="<?= e($form['country']) ?>">
                    </div>

                    <div class="company-field full-width">
                        <label for="description">Company Description</label>
                        <textarea id="description"
                            name="description"
                            maxlength="20000"
                            placeholder="Tell job seekers about your company..."><?= e($form['description']) ?></textarea>
                    </div>

                    <div class="company-field full-width">
                        <label for="logo">Company Logo (JPG, PNG, WEBP — Max 2 MB)</label>

                        <?php if (!empty($company['logo'])): ?>
                            <div>
                                <img
                                    class="company-logo-preview"
                                    src="<?= e(url($company['logo'])) ?>"
                                    alt="Current company logo">
                            </div>
                        <?php endif; ?>

                        <input type="file"
                            id="logo"
                            name="logo"
                            accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp">
                    </div>

                </div>

                <div class="company-actions">
                    <button type="submit" class="btn btn-primary">
                        Save Company Profile
                    </button>

                    <a href="<?= e(url('employer_dashboard.php')) ?>"
                        class="btn btn-outline">
                        Back to Dashboard
                    </a>
                </div>

            </form>

        </div>

        <a class="company-back"
            href="<?= e(url('employer_dashboard.php')) ?>">
            ← Back to Employer Dashboard
        </a>

    </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>