<?php
// update_dashboard_stats.php
require 'db.php';

// Set timezone
date_default_timezone_set('Asia/Manila');
$today = date('Y-m-d');

// Check for entry_logs table
$entryLogsExists = $pdo->query("SHOW TABLES LIKE 'entry_logs'")->rowCount() > 0;

if (!$entryLogsExists) {
    echo json_encode(['success' => false, 'message' => 'Entry logs table not found']);
    exit;
}

// Calculate statistics
try {
    // Total entries today (ALL TAPS)
    $totalEntriesToday = $pdo->query("
        SELECT COUNT(*) as total_entries 
        FROM entry_logs 
        WHERE DATE(entry_time) = '$today' AND entry_type = 'entry'
    ")->fetch()['total_entries'];
    
    // Total exits today (ALL TAPS)
    $totalExitsToday = $pdo->query("
        SELECT COUNT(*) as total_exits 
        FROM entry_logs 
        WHERE DATE(entry_time) = '$today' AND entry_type = 'exit'
    ")->fetch()['total_exits'];
    
    // Currently present count (entered but not exited)
    $presentCount = $pdo->query("
        SELECT COUNT(DISTINCT s.student_id) as present_count
        FROM entry_logs el
        JOIN students s ON s.student_id = el.student_id
        WHERE DATE(el.entry_time) = '$today' 
        AND el.entry_type = 'entry'
        AND s.student_id NOT IN (
            SELECT DISTINCT student_id FROM entry_logs 
            WHERE DATE(entry_time) = '$today' 
            AND entry_type = 'exit'
        )
    ")->fetch()['present_count'];
    
    // Get unique students entered today
    $enteredToday = $pdo->query("
        SELECT COUNT(DISTINCT student_id) as entered_today 
        FROM entry_logs 
        WHERE DATE(entry_time) = '$today' AND entry_type = 'entry'
    ")->fetch()['entered_today'];
    
    // Get unique students exited today
    $exitedToday = $pdo->query("
        SELECT COUNT(DISTINCT student_id) as exited_today 
        FROM entry_logs 
        WHERE DATE(entry_time) = '$today' AND entry_type = 'exit'
    ")->fetch()['exited_today'];
    
    // Get department-wise statistics (NUMBERS ONLY)
    $departmentStats = [];
    $departments = $pdo->query("SELECT id, name FROM departments ORDER BY name")->fetchAll();
    
    foreach ($departments as $dept) {
        $deptId = $dept['id'];
        $deptName = $dept['name'];
        
        // Total entries for department (ALL TAPS)
        $totalEntriesDept = $pdo->query("
            SELECT COUNT(*) as total_entries 
            FROM entry_logs el
            JOIN students s ON s.student_id = el.student_id
            WHERE DATE(el.entry_time) = '$today' AND s.department_id = $deptId AND el.entry_type = 'entry'
        ")->fetch()['total_entries'];
        
        // Total exits for department (ALL TAPS)
        $totalExitsDept = $pdo->query("
            SELECT COUNT(*) as total_exits 
            FROM entry_logs el
            JOIN students s ON s.student_id = el.student_id
            WHERE DATE(el.entry_time) = '$today' AND s.department_id = $deptId AND el.entry_type = 'exit'
        ")->fetch()['total_exits'];
        
        // Currently present in department
        $presentCountDept = $pdo->query("
            SELECT COUNT(DISTINCT s.student_id) as present_count
            FROM entry_logs el
            JOIN students s ON s.student_id = el.student_id
            WHERE DATE(el.entry_time) = '$today' 
            AND s.department_id = $deptId
            AND el.entry_type = 'entry'
            AND s.student_id NOT IN (
                SELECT DISTINCT student_id FROM entry_logs 
                WHERE DATE(entry_time) = '$today' 
                AND entry_type = 'exit'
            )
        ")->fetch()['present_count'];
        
        // Store only numbers
        $departmentStats[$deptName] = [
            'total_entries' => $totalEntriesDept,
            'total_exits' => $totalExitsDept,
            'present' => $presentCountDept
        ];
    }
    
    echo json_encode([
        'success' => true,
        'statistics' => [
            'totalEntriesToday' => $totalEntriesToday,
            'totalExitsToday' => $totalExitsToday,
            'presentCount' => $presentCount,
            'enteredToday' => $enteredToday,
            'exitedToday' => $exitedToday,
            'departmentStats' => $departmentStats
        ]
    ]);
    
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
}
?>