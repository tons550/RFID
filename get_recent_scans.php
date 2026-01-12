<?php
require 'db.php';

header('Content-Type: application/json');

$lastScanId = isset($_GET['last_id']) ? intval($_GET['last_id']) : 0;
$today = date('Y-m-d');

try {
    // Get new scans since last check
    $query = "SELECT 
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
              WHERE DATE(el.entry_time) = ? AND el.id > ?
              ORDER BY el.entry_time DESC
              LIMIT 10";
    
    $stmt = $pdo->prepare($query);
    $stmt->execute([$today, $lastScanId]);
    $newScans = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get current statistics
    $enteredToday = $pdo->query("SELECT COUNT(*) as entered_today 
                                FROM entry_logs 
                                WHERE DATE(entry_time) = '$today' AND entry_type = 'entry'")
                        ->fetch()['entered_today'];
    
    $exitedToday = $pdo->query("SELECT COUNT(*) as exited_today 
                               FROM entry_logs 
                               WHERE DATE(entry_time) = '$today' AND entry_type = 'exit'")
                        ->fetch()['exitedToday'];
    
    $presentCount = $pdo->query("
        SELECT COUNT(*) as present_count
        FROM (
            SELECT 
                s.student_id,
                COALESCE(entry_counts.entry_count, 0) as entry_count,
                COALESCE(exit_counts.exit_count, 0) as exit_count
            FROM students s
            LEFT JOIN (
                SELECT student_id, COUNT(*) as entry_count
                FROM entry_logs 
                WHERE DATE(entry_time) = '$today' AND entry_type = 'entry'
                GROUP BY student_id
            ) entry_counts ON s.student_id = entry_counts.student_id
            LEFT JOIN (
                SELECT student_id, COUNT(*) as exit_count
                FROM entry_logs 
                WHERE DATE(entry_time) = '$today' AND entry_type = 'exit'
                GROUP BY student_id
            ) exit_counts ON s.student_id = exit_counts.student_id
            WHERE COALESCE(entry_counts.entry_count, 0) > COALESCE(exit_counts.exit_count, 0)
        ) as present_students
    ")->fetch()['present_count'];
    
    $totalStudents = $pdo->query("SELECT COUNT(*) as total FROM students")->fetch()['total'];
    $remainingCount = $totalStudents - $presentCount;
    
    // Get department statistics
    $departmentStats = [];
    $departments = $pdo->query("SELECT id, name FROM departments ORDER BY name")->fetchAll();
    
    foreach ($departments as $dept) {
        $deptId = $dept['id'];
        
        $enteredDept = $pdo->query("
            SELECT COUNT(*) as entered_today 
            FROM entry_logs el
            JOIN students s ON s.student_id = el.student_id
            WHERE DATE(el.entry_time) = '$today' 
            AND s.department_id = $deptId 
            AND el.entry_type = 'entry'
        ")->fetch()['entered_today'];
        
        $exitedDept = $pdo->query("
            SELECT COUNT(*) as exited_today 
            FROM entry_logs el
            JOIN students s ON s.student_id = el.student_id
            WHERE DATE(el.entry_time) = '$today' 
            AND s.department_id = $deptId 
            AND el.entry_type = 'exit'
        ")->fetch()['exited_today'];
        
        $presentDept = $enteredDept - $exitedDept;
        
        $departmentStats[] = [
            'name' => $dept['name'],
            'entered' => $enteredDept,
            'exited' => $exitedDept,
            'present' => $presentDept
        ];
    }
    
    echo json_encode([
        'success' => true,
        'newScans' => $newScans,
        'statistics' => [
            'enteredToday' => $enteredToday,
            'exitedToday' => $exitedToday,
            'presentCount' => $presentCount,
            'remainingCount' => $remainingCount
        ],
        'departmentStats' => $departmentStats
    ]);
    
} catch (PDOException $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Database error: ' . $e->getMessage()
    ]);
}
?>