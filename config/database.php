
<?php

// Use Render environment variables when deployed.
// Otherwise, use the local XAMPP database settings.

$host = getenv('DB_HOST') ?: 'localhost';
$dbname = getenv('DB_NAME') ?: 'incident_management';
$username = getenv('DB_USER') ?: 'root';
$password = getenv('DB_PASS') ?: '';
$port = getenv('DB_PORT') ?: '3306';

try {
    $dsn = "mysql:host=$host;port=$port;dbname=$dbname;charset=utf8mb4";

    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ];

    // Enable SSL when connecting to TiDB Cloud.
    if (getenv('DB_HOST')) {
        $caFile = __DIR__ . '/isrgrootx1.pem';

        if (!file_exists($caFile)) {
            throw new RuntimeException('TiDB SSL certificate not found.');
        }

        $options[PDO::MYSQL_ATTR_SSL_CA] = $caFile;
        $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = true;
    }

    $pdo = new PDO($dsn, $username, $password, $options);

    // Apply small schema upgrades.
    require_once __DIR__ . '/../includes/schema.php';
    ensure_schema_v2($pdo);

} catch (Throwable $e) {
    error_log('Database connection error: ' . $e->getMessage());
    die("Database connection failed. Please check your database configuration.");
}
