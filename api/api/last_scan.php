<?php
require_once '../db.php';
header('Content-Type: application/json');

// Latest attendance rows (join student names)
$rows = $pdo->query("
  SELECT a.id, s.student_id,
         CONCAT(s.last_name, ', ', s.first_name, IF(s.middle_initial IS NULL OR s.middle_initial='', '', CONCAT(' ', s.middle_initial))) AS name,
         DATE_FORMAT(a.entry_time, '%h:%i %p') AS entry_time,
         DATE_FORMAT(a.exit_time, '%h:%i %p') AS exit_time
  FROM attendance a
  JOIN students s ON s.student_id = a.student_id
  ORDER BY a.id DESC
  LIMIT 6
")->fetchAll();

$lastName = $rows[0]['name'] ?? null;
$lastId   = $rows[0]['student_id'] ?? null;

echo json_encode([
  'last_name' => $lastName,
  'last_id'   => $lastId,
  'rows'      => $rows
]);
