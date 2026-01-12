<?php
require 'db.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['rfid_number'])) {
    $rfidNumber = trim($_POST['rfid_number']);
    
    try {
        // Check if student exists with this RFID
        $stmt = $pdo->prepare("SELECT s.*, d.name as department_name FROM students s 
                              LEFT JOIN departments d ON d.id = s.department_id 
                              WHERE s.rfid_number = ?");
        $stmt->execute([$rfidNumber]);
        $student = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($student) {
            // Check if student has entered today
            $today = date('Y-m-d');
            $checkEntry = $pdo->prepare("SELECT COUNT(*) as entry_count, 
                                        SUM(CASE WHEN entry_type = 'exit' THEN 1 ELSE 0 END) as exit_count
                                        FROM entry_logs 
                                        WHERE student_id = ? AND DATE(entry_time) = ?");
            $checkEntry->execute([$student['student_id'], $today]);
            $counts = $checkEntry->fetch(PDO::FETCH_ASSOC);
            
            $entryCount = $counts['entry_count'] ?? 0;
            $exitCount = $counts['exit_count'] ?? 0;
            
            // Determine if this should be an entry or exit
            $entryType = ($entryCount > $exitCount) ? 'exit' : 'entry';
            
            // Record the entry/exit
            $stmt = $pdo->prepare("INSERT INTO entry_logs (student_id, entry_type, entry_time) VALUES (?, ?, NOW())");
            $stmt->execute([$student['student_id'], $entryType]);
            
            // Get current statistics
            $enteredToday = $pdo->query("SELECT COUNT(*) as entered_today 
                                        FROM entry_logs 
                                        WHERE DATE(entry_time) = '$today' AND entry_type = 'entry'")
                                ->fetch()['entered_today'];
            
            $exitedToday = $pdo->query("SELECT COUNT(*) as exited_today 
                                       FROM entry_logs 
                                       WHERE DATE(entry_time) = '$today' AND entry_type = 'exit'")
                                ->fetch()['exited_today'];
            
            // Calculate currently present
            $presentQuery = $pdo->query("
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
            $remainingCount = $totalStudents - $presentQuery;
            
            echo json_encode([
                'success' => true,
                'student_name' => $student['first_name'] . ' ' . $student['last_name'],
                'student_id' => $student['student_id'],
                'department' => $student['department_name'],
                'entry_type' => $entryType,
                'timestamp' => date('h:i A'),
                'photo_path' => $student['photo_path'],
                'statistics' => [
                    'enteredToday' => $enteredToday,
                    'exitedToday' => $exitedToday,
                    'presentCount' => $presentQuery,
                    'remainingCount' => $remainingCount
                ]
            ]);
            
        } else {
            echo json_encode([
                'success' => false,
                'message' => 'RFID card not registered'
            ]);
        }
        
    } catch (PDOException $e) {
        echo json_encode([
            'success' => false,
            'message' => 'Database error: ' . $e->getMessage()
        ]);
    }
} else {
    echo json_encode([
        'success' => false,
        'message' => 'Invalid request'
    ]);
}
?>