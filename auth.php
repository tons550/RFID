<?php
// auth.php – include on admin pages
if (session_status() === PHP_SESSION_NONE) { session_start(); }
if (!isset($_SESSION['admin_id'])) {
  header("Location: admin_login.php");
  exit;
}
