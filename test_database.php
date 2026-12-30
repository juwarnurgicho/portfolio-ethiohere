
<?php

require_once __DIR__ . '/app/config/database.php';

try {

    $connection = db();

    $result = $connection->query(
        "SELECT DATABASE() AS database_name"
    );

    $database = $result->fetch();

    echo "<h1>EthioHire Database Connected!</h1>";

    echo "<p>Database: "
        . htmlspecialchars($database['database_name'])
        . "</p>";

    echo "<p>Connection successful.</p>";
} catch (Throwable $exception) {

    http_response_code(500);

    echo "<h1>Database Connection Failed</h1>";

    echo "<p>Please check XAMPP and database configuration.</p>";
}
