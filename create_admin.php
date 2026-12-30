<?php

require_once __DIR__ . '/app/config/database.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/*
|--------------------------------------------------------------------------
| LOCALHOST ONLY
|--------------------------------------------------------------------------
*/

$allowedHosts = ['127.0.0.1', '::1'];

if (
    !isset($_SERVER['REMOTE_ADDR']) ||
    !in_array($_SERVER['REMOTE_ADDR'], $allowedHosts, true)
) {
    http_response_code(403);
    exit('Access denied.');
}

/*
|--------------------------------------------------------------------------
| CSRF TOKEN
|--------------------------------------------------------------------------
*/

if (empty($_SESSION['create_admin_csrf'])) {
    $_SESSION['create_admin_csrf'] = bin2hex(random_bytes(32));
}

$message = '';
$messageType = '';

/*
|--------------------------------------------------------------------------
| HANDLE ADMIN CREATION
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals($_SESSION['create_admin_csrf'], $token)
    ) {
        $message = 'Invalid security token. Refresh the page and try again.';
        $messageType = 'error';
    } else {

        $fullName = trim($_POST['full_name'] ?? '');
        $email = strtolower(trim($_POST['email'] ?? ''));
        $password = $_POST['password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';

        if ($fullName === '' || strlen($fullName) > 150) {

            $message = 'Please enter a valid full name.';
            $messageType = 'error';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) {

            $message = 'Please enter a valid email address.';
            $messageType = 'error';
        } elseif (!is_string($password) || strlen($password) < 12) {

            $message = 'Password must contain at least 12 characters.';
            $messageType = 'error';
        } elseif ($password !== $confirmPassword) {

            $message = 'Passwords do not match.';
            $messageType = 'error';
        } else {

            try {

                $pdo = db();

                $check = $pdo->prepare(
                    'SELECT id FROM users WHERE email = :email LIMIT 1'
                );

                $check->execute([
                    'email' => $email
                ]);

                if ($check->fetch()) {

                    $message = 'This email is already registered.';
                    $messageType = 'error';
                } else {

                    $hashedPassword = password_hash(
                        $password,
                        PASSWORD_DEFAULT
                    );

                    $insert = $pdo->prepare(
                        "INSERT INTO users
                        (full_name, email, password, role, status)
                        VALUES
                        (:full_name, :email, :password, 'admin', 'active')"
                    );

                    $insert->execute([
                        'full_name' => $fullName,
                        'email' => $email,
                        'password' => $hashedPassword
                    ]);

                    $_SESSION['create_admin_csrf'] =
                        bin2hex(random_bytes(32));

                    $message = 'Admin account created successfully! '
                        . 'Delete create_admin.php now.';
                    $messageType = 'success';
                }
            } catch (PDOException $exception) {

                error_log(
                    'Admin Creation Error: ' . $exception->getMessage()
                );

                $message = 'Unable to create Admin account. '
                    . 'Check the PHP error log.';
                $messageType = 'error';
            }
        }
    }
}

function adminSetupEscape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Create Admin | EthioHire</title>

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: Arial, sans-serif;
            background: #f1f5f9;
            min-height: 100vh;
            display: grid;
            place-items: center;
            padding: 20px;
        }

        .admin-box {
            width: 100%;
            max-width: 470px;
            background: white;
            padding: 35px;
            border-radius: 16px;
            box-shadow: 0 15px 45px rgba(0, 0, 0, .08);
        }

        .brand {
            color: #2563eb;
            font-size: 25px;
            font-weight: 800;
            text-align: center;
            margin-bottom: 10px;
        }

        h2 {
            text-align: center;
            color: #172033;
            margin-bottom: 10px;
        }

        .description {
            color: #64748b;
            text-align: center;
            font-size: 13px;
            line-height: 1.6;
            margin-bottom: 25px;
        }

        label {
            display: block;
            font-size: 13px;
            font-weight: 700;
            margin-bottom: 8px;
            color: #334155;
        }

        input {
            width: 100%;
            padding: 13px;
            border: 1px solid #dbe3ef;
            border-radius: 8px;
            outline: none;
            margin-bottom: 18px;
            font-size: 14px;
        }

        input:focus {
            border-color: #2563eb;
        }

        button {
            width: 100%;
            padding: 14px;
            border: none;
            background: #2563eb;
            color: white;
            border-radius: 8px;
            font-weight: 700;
            cursor: pointer;
            font-size: 14px;
        }

        button:hover {
            background: #1d4ed8;
        }

        .message {
            padding: 13px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-size: 13px;
            line-height: 1.6;
        }

        .success {
            background: #dcfce7;
            color: #166534;
        }

        .error {
            background: #fee2e2;
            color: #991b1b;
        }

        .security-note {
            margin-top: 20px;
            font-size: 11px;
            color: #64748b;
            line-height: 1.7;
            text-align: center;
        }
    </style>

</head>

<body>

    <main class="admin-box">

        <div class="brand">EthioHire</div>

        <h2>Create Administrator</h2>

        <p class="description">
            Create your secure administrator account.
            This account will manage the entire platform.
        </p>

        <?php if ($message !== ''): ?>

            <div class="message <?= $messageType ?>">
                <?= adminSetupEscape($message) ?>
            </div>

        <?php endif; ?>

        <form method="POST" autocomplete="off">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= adminSetupEscape(
                            $_SESSION['create_admin_csrf']
                        ) ?>">

            <label>Full Name</label>

            <input
                type="text"
                name="full_name"
                maxlength="150"
                placeholder="Enter administrator name"
                required>

            <label>Email Address</label>

            <input
                type="email"
                name="email"
                maxlength="150"
                placeholder="juwar@gmail.com"
                required>

            <label>Password</label>

            <input
                type="password"
                name="password"
                minlength="12"
                autocomplete="new-password"
                placeholder="Minimum 12 characters"
                required>

            <label>Confirm Password</label>

            <input
                type="password"
                name="confirm_password"
                minlength="12"
                autocomplete="new-password"
                placeholder="Confirm your password"
                required>

            <button type="submit">
                Create Admin Account
            </button>

        </form>

        <p class="security-note">
            Protected setup page. Localhost access only.
            Passwords are securely hashed.
        </p>

    </main>

</body>

</html>