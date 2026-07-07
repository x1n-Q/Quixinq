<?php
// includes/db.php
// Database Connection Configuration for QuiXinq

// Production database credentials for the InfinityFree deployment.
define('DB_HOST', 'sql200.infinityfree.com');
define('DB_NAME', 'if0_41914652_quixinq');
define('DB_USER', 'if0_41914652');
define('DB_PASS', 'pRhtzXg2PnB'); 

try {
    $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4";
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];
    $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
} catch (PDOException $e) {
    // In production, hide detailed error messages to prevent path disclosure
    // To debug locally, you can change this to output $e->getMessage()
    die("Database Connection Failed. Please check the database credentials and configuration.");
}
