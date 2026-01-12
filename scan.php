<?php
require_once '../db.php';
header('Content-Type: application/json');

$uid = $_GET['uid'] ?? $_POST['uid'] ?? '';
$uid = trim($uid);

if ($uid === '') {
    echo json_encode(['ok' => false, 'msg' => 'Missing UID']);
    exit;
}

$stmt = $pdo->prepare("SELECT student_id, first_name, last_name, middle_initial, department, photo 
                       FROM students WHERE rfid_uid = ?");
$stmt->execute([$uid]);
$student = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$student) {
    echo json_encode(['ok' => false, 'msg' => 'RFID not registered']);
    exit;
}

$student_id = $student['student_id'];

// Check today's last record
$today = date('Y-m-d');
$stmt = $pdo->prepare("SELECT * FROM attendance 
                       WHERE student_id = ? AND DATE(created_at) = ?
                       ORDER BY id DESC LIMIT 1");
$stmt->execute([$student_id, $today]);
$last = $stmt->fetch(PDO::FETCH_ASSOC);

if ($last && $last['entry_time'] && !$last['exit_time']) {
    $pdo->prepare("UPDATE attendance SET exit_time = NOW() WHERE id = ?")->execute([$last['id']]);
    $mode = 'exit';
} else {
    $pdo->prepare("INSERT INTO attendance (student_id, entry_time) VALUES (?, NOW())")->execute([$student_id]);
    $mode = 'entry';
}

$full_name = trim($student['last_name'] . ", " . $student['first_name'] . " " . $student['middle_initial']);
echo json_encode([
    'ok' => true,
    'mode' => $mode,
    'student_id' => $student_id,
    'name' => $full_name,
    'department' => $student['department'] ?? '',
    'photo' => $student['photo'] ?? ''
]);
?>
