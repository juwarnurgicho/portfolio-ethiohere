
<?php

/**
 * EthioHire CSRF Protection
 */

/**
 * Generate or retrieve CSRF token.
 */
if (!function_exists('csrf_token')) {
    function csrf_token(): string
    {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }

        return $_SESSION['csrf_token'];
    }
}

/**
 * Verify submitted CSRF token.
 */
function csrf_verify(): bool
{
    if (
        !isset($_POST['csrf_token']) ||
        !isset($_SESSION['csrf_token'])
    ) {
        return false;
    }

    return hash_equals(
        $_SESSION['csrf_token'],
        $_POST['csrf_token']
    );
}
