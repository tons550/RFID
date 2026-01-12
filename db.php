<?php
// db.php
$DB_HOST = 'localhost';
$DB_NAME = 'rfid_db';
$DB_USER = 'root';
$DB_PASS = ''; // change if you set a password

$options = [
  PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
  PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
  PDO::ATTR_EMULATE_PREPARES => false,
];

try {
  $pdo = new PDO("mysql:host=$DB_HOST;dbname=$DB_NAME;charset=utf8mb4", $DB_USER, $DB_PASS, $options);
} catch (Exception $e) {
  http_response_code(500);
  echo "Database connection failed: " . htmlspecialchars($e->getMessage());
  exit;
}

if (session_status() === PHP_SESSION_NONE) {
  session_start();
}
