<?php
require '../db.php';
header('Content-Type: application/json');

// Get last scan
$last_scan = $pdo->query("
    SELECT el.*, s.first_name, s.last_name, s.student_id, d.name as department_name, s.photo_path
    FROM entry_logs el
    LEFT JOIN students s ON el.student_id = s.student_id
    LEFT JOIN departments d ON s.department_id = d.id
    ORDER BY el.entry_time DESC 
    LIMIT 1
")->fetch();

// Get recent scans (last 10)
$recent_scans = $pdo->query("
    SELECT s.student_id, s.first_name, s.last_name, el.entry_time
    FROM entry_logs el
    LEFT JOIN students s ON el.student_id = s.student_id
    ORDER BY el.entry_time DESC 
    LIMIT 10
")->fetchAll();

echo json_encode([
    'last_name' => $last_scan ? $last_scan['first_name'] . ' ' . $last_scan['last_name'] : null,
    'last_id' => $last_scan ? $last_scan['student_id'] : null,
    'last_department' => $last_scan ? $last_scan['department_name'] : null,
    'last_photo' => $last_scan && !empty($last_scan['photo_path']) ? $last_scan['photo_path'] : null,
    'rows' => array_map(function($scan) {
        return [
            'student_id' => $scan['student_id'],
            'name' => $scan['first_name'] . ' ' . $scan['last_name'],
            'time' => date('g:i A', strtotime($scan['entry_time']))
        ];
    }, $recent_scans)
]);
?>