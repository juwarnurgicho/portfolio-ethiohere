<?php

require_once __DIR__ . '/app/config/app.php';
require_once __DIR__ . '/app/helpers/functions.php';
require_once __DIR__ . '/app/config/session.php';
require_once __DIR__ . '/app/config/database.php';
require_once __DIR__ . '/app/helpers/auth.php';
require_once __DIR__ . '/app/helpers/csrf.php';
require_once __DIR__ . '/app/models/User.php';

if (is_logged_in()) {
    $role = $_SESSION['user_role'] ?? '';

    if ($role === 'job_seeker') {
        redirect('job_seeker_dashboard.php');
    }

    if ($role === 'employer') {
        redirect('employer_dashboard.php');
    }

    if ($role === 'admin') {
        redirect('admin_dashboard.php');
    }

    logout_user();
}

$error = '';
$email = '';

$successMessage = $_SESSION['flash_success'] ?? '';
unset($_SESSION['flash_success']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $email = strtolower(trim($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';
    $token = $_POST['csrf_token'] ?? null;

    if (!verify_csrf_token($token)) {
        $error = 'Invalid or expired request. Please refresh the page.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } elseif ($password === '') {
        $error = 'Please enter your password.';
    } else {

        try {
            $userModel = new User(db());
            $user = $userModel->findByEmail($email);

            if ($user && password_verify($password, $user['password'])) {

                login_user($user);

                if ($user['role'] === 'job_seeker') {
                    redirect('job_seeker_dashboard.php');
                }

                if ($user['role'] === 'employer') {
                    redirect('employer_dashboard.php');
                }

                if ($user['role'] === 'admin') {
                    redirect('admin_dashboard.php');
                }

                logout_user();
                $error = 'Your account role is not supported.';
            } else {
                $error = 'Incorrect email address or password.';
            }
        } catch (Throwable $exception) {

            error_log('EthioHire Login Error: ' . $exception->getMessage());

            $error = 'Login is temporarily unavailable. Please try again.';
        }
    }
}

$pageTitle = 'Login';

require_once __DIR__ . '/includes/header.php';
?>

<section class="login-page">

    <div class="login-container">

        <!-- Left Information Panel -->
        <div class="login-intro">

            <div class="login-intro-content">

                <span class="login-label">WELCOME TO ETHIOHIRE</span>

                <h1>
                    Your Next Career
                    <span>Starts Here.</span>
                </h1>

                <p>
                    Connect with opportunities, discover your potential
                    and take the next step in your professional journey.
                </p>

                <div class="login-benefits">
                    <div>
                        <span>✓</span>
                        Find exciting job opportunities
                    </div>

                    <div>
                        <span>✓</span>
                        Connect with top employers
                    </div>

                    <div>
                        <span>✓</span>
                        Manage your career easily
                    </div>
                </div>

                <div class="login-decoration">
                    <span>💼</span>
                    <div>
                        <strong>Your Future Matters</strong>
                        <small>Build your career with EthioHire.</small>
                    </div>
                </div>

            </div>

        </div>

        <!-- Right Login Form -->
        <div class="login-form-panel">

            <div class="login-form-content">

                <div class="login-heading">
                    <span class="login-icon">👋</span>

                    <h2>Welcome Back!</h2>

                    <p>
                        Please enter your details to access your account.
                    </p>
                </div>

                <?php if ($successMessage !== ''): ?>
                    <div class="auth-success" role="status">
                        <?= e($successMessage) ?>
                    </div>
                <?php endif; ?>

                <?php if ($error !== ''): ?>
                    <div class="auth-errors" role="alert">
                        <?= e($error) ?>
                    </div>
                <?php endif; ?>

                <form
                    method="POST"
                    action="<?= e(url('login.php')) ?>"
                    class="modern-login-form">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= e(csrf_token()) ?>">

                    <div class="login-input-group">

                        <label for="email">Email Address</label>

                        <div class="login-input-wrapper">

                            <span class="input-icon">✉</span>

                            <input
                                type="email"
                                id="email"
                                name="email"
                                value="<?= e($email) ?>"
                                placeholder="example@email.com"
                                autocomplete="email"
                                required>

                        </div>

                    </div>

                    <div class="login-input-group">

                        <label for="password">Password</label>

                        <div class="login-input-wrapper">

                            <span class="input-icon">🔒</span>

                            <input
                                type="password"
                                id="password"
                                name="password"
                                placeholder="Enter your password"
                                autocomplete="current-password"
                                required>

                            <button
                                type="button"
                                class="password-toggle"
                                id="togglePassword"
                                aria-label="Show password">
                                Show
                            </button>

                        </div>

                    </div>

                    <button
                        type="submit"
                        class="btn btn-primary modern-login-button">
                        Login to Your Account
                        <span>→</span>
                    </button>

                </form>

                <div class="login-register-link">
                    <p>
                        Don't have an account?
                        <a href="<?= e(url('register.php')) ?>">
                            Create Account
                        </a>
                    </p>
                </div>

                <div class="login-security">
                    🔐 Your account information is protected.
                </div>

            </div>

        </div>

    </div>

</section>

<script>
    document.addEventListener('DOMContentLoaded', function() {

        const passwordInput = document.getElementById('password');
        const toggleButton = document.getElementById('togglePassword');

        if (passwordInput && toggleButton) {

            toggleButton.addEventListener('click', function() {

                if (passwordInput.type === 'password') {
                    passwordInput.type = 'text';
                    toggleButton.textContent = 'Hide';
                    toggleButton.setAttribute('aria-label', 'Hide password');
                } else {
                    passwordInput.type = 'password';
                    toggleButton.textContent = 'Show';
                    toggleButton.setAttribute('aria-label', 'Show password');
                }

            });
        }

    });
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>