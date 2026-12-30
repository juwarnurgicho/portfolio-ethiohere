<?php

require_once __DIR__ . '/app/config/app.php';
require_once __DIR__ . '/app/helpers/functions.php';
require_once __DIR__ . '/app/config/session.php';
require_once __DIR__ . '/app/config/database.php';
require_once __DIR__ . '/app/helpers/auth.php';
require_once __DIR__ . '/app/helpers/csrf.php';
require_once __DIR__ . '/app/models/User.php';

if (is_logged_in()) {
    redirect('index.php');
}

$errors = [];
$fullName = '';
$email = '';
$phone = '';
$role = 'job_seeker';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $fullName = trim($_POST['full_name'] ?? '');
    $email = strtolower(trim($_POST['email'] ?? ''));
    $phone = trim($_POST['phone'] ?? '');
    $role = $_POST['role'] ?? 'job_seeker';
    $password = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';
    $token = $_POST['csrf_token'] ?? null;

    // CSRF validation
    if (!verify_csrf_token($token)) {
        $errors[] = 'Invalid request. Please refresh the page and try again.';
    }

    // Full name validation
    if ($fullName === '') {
        $errors[] = 'Full name is required.';
    } elseif (mb_strlen($fullName) < 3 || mb_strlen($fullName) > 120) {
        $errors[] = 'Full name must be between 3 and 120 characters.';
    }

    // Email validation
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address.';
    }

    // Phone validation (optional)
    if ($phone !== '' && !preg_match('/^\+?[0-9\s\-]{7,20}$/', $phone)) {
        $errors[] = 'Please enter a valid phone number.';
    }

    // Role validation
    if (!in_array($role, ['job_seeker', 'employer'], true)) {
        $errors[] = 'Please select a valid account type.';
    }

    // Password validation
    if (strlen($password) < 8) {
        $errors[] = 'Password must contain at least 8 characters.';
    }

    if ($password !== $confirmPassword) {
        $errors[] = 'Password confirmation does not match.';
    }

    if (empty($errors)) {

        try {
            $userModel = new User(db());

            if ($userModel->findByEmail($email)) {
                $errors[] = 'This email address is already registered.';
            } else {

                $connection = db();

                $connection->beginTransaction();

                try {

                    $userId = $userModel->create([
                        'full_name' => $fullName,
                        'email' => $email,
                        'phone' => $phone !== '' ? $phone : null,
                        'password' => $password,
                        'role' => $role
                    ]);

                    if ($role === 'job_seeker') {

                        $statement = $connection->prepare(
                            "INSERT INTO job_seekers (user_id)
                             VALUES (:user_id)"
                        );

                        $statement->execute([
                            'user_id' => $userId
                        ]);
                    } else {

                        $statement = $connection->prepare(
                            "INSERT INTO employers (user_id)
                             VALUES (:user_id)"
                        );

                        $statement->execute([
                            'user_id' => $userId
                        ]);
                    }

                    $connection->commit();

                    $_SESSION['flash_success'] =
                        'Your account has been created successfully. Please login.';

                    redirect('login.php');
                } catch (Throwable $exception) {

                    if ($connection->inTransaction()) {
                        $connection->rollBack();
                    }

                    throw $exception;
                }
            }
        } catch (Throwable $exception) {

            error_log('EthioHire Registration Error: ' . $exception->getMessage());

            if (empty($errors)) {
                $errors[] = 'Registration failed. Please try again.';
            }
        }
    }
}

$pageTitle = 'Create Account';

require_once __DIR__ . '/includes/header.php';
?>

<section class="register-page">

    <div class="register-container">

        <div class="register-intro">

            <span class="register-label">JOIN ETHIOHIRE TODAY</span>

            <h1>
                Build Your
                <span>Career Future.</span>
            </h1>

            <p>
                Create your account and connect with thousands of
                career opportunities and talented professionals.
            </p>

            <div class="register-benefits">
                <div>✓ Discover exciting job opportunities</div>
                <div>✓ Connect with trusted employers</div>
                <div>✓ Manage applications easily</div>
                <div>✓ Build your professional profile</div>
            </div>

            <div class="register-note">
                <span>💼</span>
                <div>
                    <strong>Your Future Starts Here</strong>
                    <small>One account. Endless opportunities.</small>
                </div>
            </div>

        </div>

        <div class="register-form-panel">

            <div class="register-form-content">

                <div class="register-heading">
                    <span>🚀</span>
                    <h2>Create Account</h2>
                    <p>Fill in your details to join EthioHire.</p>
                </div>

                <?php if (!empty($errors)): ?>
                    <div class="auth-errors" role="alert">
                        <ul>
                            <?php foreach ($errors as $error): ?>
                                <li><?= e($error) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <form method="POST" action="<?= e(url('register.php')) ?>">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= e(csrf_token()) ?>">

                    <div class="register-field">
                        <label for="full_name">Full Name</label>
                        <input
                            type="text"
                            id="full_name"
                            name="full_name"
                            value="<?= e($fullName) ?>"
                            placeholder="Enter your full name"
                            autocomplete="name"
                            required>
                    </div>

                    <div class="register-field">
                        <label for="email">Email Address</label>
                        <input
                            type="email"
                            id="email"
                            name="email"
                            value="<?= e($email) ?>"
                            placeholder="example@email.com"
                            autocomplete="email"
                            required>
                    </div>

                    <div class="register-field">
                        <label for="phone">Phone Number (Optional)</label>
                        <input
                            type="tel"
                            id="phone"
                            name="phone"
                            value="<?= e($phone) ?>"
                            placeholder="+251 9XX XXX XXX"
                            autocomplete="tel">
                    </div>

                    <div class="register-field">
                        <label for="role">Account Type</label>
                        <select id="role" name="role" required>
                            <option value="job_seeker"
                                <?= $role === 'job_seeker' ? 'selected' : '' ?>>
                                Job Seeker
                            </option>

                            <option value="employer"
                                <?= $role === 'employer' ? 'selected' : '' ?>>
                                Employer
                            </option>
                        </select>
                    </div>

                    <div class="register-field">
                        <label for="password">Password</label>
                        <input
                            type="password"
                            id="password"
                            name="password"
                            placeholder="At least 8 characters"
                            autocomplete="new-password"
                            minlength="8"
                            required>
                    </div>

                    <div class="register-field">
                        <label for="confirm_password">Confirm Password</label>
                        <input
                            type="password"
                            id="confirm_password"
                            name="confirm_password"
                            placeholder="Enter password again"
                            autocomplete="new-password"
                            required>
                    </div>

                    <button
                        type="submit"
                        class="btn btn-primary register-submit">
                        Create My Account →
                    </button>

                </form>

                <div class="register-login-link">
                    Already have an account?
                    <a href="<?= e(url('login.php')) ?>">Login</a>
                </div>

            </div>

        </div>

    </div>

</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>