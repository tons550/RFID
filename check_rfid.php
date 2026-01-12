<?php
require 'db.php';

header('Content-Type: application/json');

if (isset($_POST['rfid_uid']) && !empty($_POST['rfid_uid'])) {
    $rfid_uid = trim($_POST['rfid_uid']);
    
    try {
        $stmt = $pdo->prepare("SELECT student_id, first_name, last_name FROM students WHERE rfid_uid = ?");
        $stmt->execute([$rfid_uid]);
        $student = $stmt->fetch();
        
        if ($student) {
            echo json_encode([
                'exists' => true,
                'student_id' => $student['student_id'],
                'student_name' => $student['first_name'] . ' ' . $student['last_name']
            ]);
        } else {
            echo json_encode([
                'exists' => false
            ]);
        }
    } catch (PDOException $e) {
        echo json_encode([
            'exists' => false,
            'error' => $e->getMessage()
        ]);
    }
} else {
    echo json_encode([
        'exists' => false,
        'error' => 'No RFID provided'
    ]);
}
?>