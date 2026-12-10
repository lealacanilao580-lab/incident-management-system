
<?php
$host = "localhost";
$dbname = "incident_management";
$username = "root";
$password = "";

try {
    $pdo = new PDO(
        "mysql:host=$host;dbname=$dbname;charset=utf8mb4",
        $username,
        $password
    );

    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // Apply small schema upgrades (adds new columns/tables only when missing).
    require_once __DIR__ . '/../includes/schema.php';
    ensure_schema_v2($pdo);

} catch (PDOException $e) {
    die("Database connection failed. Please check your XAMPP settings.");
}
?>
