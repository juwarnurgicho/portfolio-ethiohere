
<?php

/**
 * EthioHire Database Configuration
 * Connect PHP to MySQL using PDO.
 */

function db(): PDO
{
    static $connection = null;

    if ($connection instanceof PDO) {
        return $connection;
    }

    $host = '127.0.0.1';
    $database = 'ethiohire_db';
    $username = 'root';
    $password = '';

    $dsn = "mysql:host={$host};dbname={$database};charset=utf8mb4";

    try {

        $connection = new PDO(
            $dsn,
            $username,
            $password,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false
            ]
        );

        return $connection;
    } catch (PDOException $exception) {

        error_log('EthioHire Database Error: ' . $exception->getMessage());

        throw new RuntimeException(
            'Database connection failed. Check your database settings.'
        );
    }
}
