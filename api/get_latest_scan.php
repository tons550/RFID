<?php
require 'db.php';

header('Content-Type: application/json');

// Get last scan ID from request
$lastId = isset($_GET['last_id']) ? intval($_GET['last_id']) : 0;

try {
    // Get new scans since last ID
    $query = "
        SELECT 
            el.id,
            s.student_id,
            CONCAT(s.first_name, ' ', s.last_name) AS name,
            d.name AS department,
            el.entry_type,
            DATE_FORMAT(el.entry_time, '%h:%i %p') AS scan_time,
            s.photo_path
        FROM entry_logs el
        JOIN students s ON s.student_id = el.student_id
        LEFT JOIN departments d ON d.id = s.department_id
        WHERE el.id > ? AND DATE(el.entry_time) = CURDATE()
        ORDER BY el.entry_time DESC
        LIMIT 10
    ";
    
    $stmt = $pdo->prepare($query);
    $stmt->execute([$lastId]);
    $newScans = $stmt->fetchAll();

    // Get updated statistics
    $today = date('Y-m-d');
    
    $enteredToday = $pdo->query("
        SELECT COUNT(DISTINCT student_id) as entered_today 
        FROM entry_logs 
        WHERE DATE(entry_time) = '$today' AND entry_type = 'entry'
    ")->fetch()['entered_today'];
    
    $exitedToday = $pdo->query("
        SELECT COUNT(DISTINCT student_id) as exited_today 
        FROM entry_logs 
        WHERE DATE(entry_time) = '$today' AND entry_type = 'exit'
    ")->fetch()['exited_today'];
    
    $presentCount = $enteredToday - $exitedToday;
    $totalStudents = $pdo->query("SELECT COUNT(*) as total FROM students")->fetch()['total'];
    $remainingCount = $totalStudents - $enteredToday;

    echo json_encode([
        'success' => true,
        'newScans' => $newScans,
        'statistics' => [
            'enteredToday' => $enteredToday,
            'exitedToday' => $exitedToday,
            'presentCount' => $presentCount,
            'remainingCount' => $remainingCount
        ]
    ]);

} catch (PDOException $e) {
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}
?>