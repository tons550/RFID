<?php 
require 'db.php';

// Create entry_logs table with first_name and last_name if it doesn't exist
try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS entry_logs (
        id INT AUTO_INCREMENT PRIMARY KEY,
        student_id VARCHAR(50) NOT NULL,
        first_name VARCHAR(100) NOT NULL,
        last_name VARCHAR(100) NOT NULL,
        rfid_uid VARCHAR(100) NOT NULL,
        entry_time DATETIME NOT NULL,
        entry_type ENUM('entry', 'exit') DEFAULT 'entry',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");
} catch (PDOException $e) {
    // Table already exists or error
}

// Handle RFID scan if posted
if ($_POST && isset($_POST['rfid_number'])) {
    $rfid_number = trim($_POST['rfid_number']);
    
    // Find student by RFID
    $stmt = $pdo->prepare("
        SELECT s.*, d.name as department_name 
        FROM students s 
        LEFT JOIN departments d ON s.department_id = d.id 
        WHERE s.rfid_uid = ?
    ");
    $stmt->execute([$rfid_number]);
    $student = $stmt->fetch();
    
    if ($student) {
        // ========== 1-MINUTE COOLDOWN CHECK FOR SAME STUDENT ==========
        $cooldown_stmt = $pdo->prepare("
            SELECT entry_time 
            FROM entry_logs 
            WHERE student_id = ? 
            AND entry_time > DATE_SUB(NOW(), INTERVAL 60 SECOND)
            ORDER BY entry_time DESC 
            LIMIT 1
        ");
        $cooldown_stmt->execute([$student['student_id']]);
        $recent_scan = $cooldown_stmt->fetch();
        
        if ($recent_scan) {
            // Student has scanned within the last 60 seconds
            $recent_time = new DateTime($recent_scan['entry_time']);
            $current_time = new DateTime();
            $interval = $recent_time->diff($current_time);
            $seconds_passed = $interval->s + ($interval->i * 60);
            $cooldown_remaining = 60 - $seconds_passed;
            
            if ($cooldown_remaining <= 0) $cooldown_remaining = 0;
            
            echo json_encode([
                'success' => false,
                'message' => 'Please wait 60 seconds before scanning again',
                'student_id' => $student['student_id'],
                'student_name' => $student['first_name'] . ' ' . $student['last_name'],
                'cooldown_remaining' => $cooldown_remaining
            ]);
            exit;
        }
        // ========== END COOLDOWN CHECK ==========
        
        // Set timezone to Philippines
        date_default_timezone_set('Asia/Manila');
        
        // Get current date and time
        $current_date = date('Y-m-d');
        $current_time = date('H:i:s');
        $current_datetime = date('Y-m-d H:i:s');
        $student_name = $student['first_name'] . ' ' . $student['last_name'];
        
        // Check the last entry type for this student today
        $stmt = $pdo->prepare("
            SELECT entry_type 
            FROM entry_logs 
            WHERE student_id = ? 
            AND DATE(entry_time) = ? 
            ORDER BY entry_time DESC 
            LIMIT 1
        ");
        $stmt->execute([$student['student_id'], $current_date]);
        $last_entry = $stmt->fetch();
        
        // Determine current entry type (alternate between entry and exit)
        $current_entry_type = 'entry'; // Default to entry
        
        if ($last_entry) {
            // Alternate: if last was entry, now is exit; if last was exit, now is entry
            $current_entry_type = ($last_entry['entry_type'] == 'entry') ? 'exit' : 'entry';
        }
        
        // Insert into entry_logs with names
        $stmt = $pdo->prepare("
            INSERT INTO entry_logs (student_id, first_name, last_name, rfid_uid, entry_time, entry_type) 
            VALUES (?, ?, ?, ?, NOW(), ?)
        ");
        $stmt->execute([
            $student['student_id'], 
            $student['first_name'],
            $student['last_name'],
            $rfid_number, 
            $current_entry_type
        ]);
        
        // Handle attendance table (only for "entry" type)
        if ($current_entry_type == 'entry') {
            // Check if there's already an entry for today
            $stmt = $pdo->prepare("
                SELECT id FROM attendance 
                WHERE student_id = ? AND date = ?
            ");
            $stmt->execute([$student['student_id'], $current_date]);
            $existing_entry = $stmt->fetch();
            
            if ($existing_entry) {
                // Update existing entry
                $stmt = $pdo->prepare("
                    UPDATE attendance 
                    SET time_in = ?, status = 'present' 
                    WHERE id = ?
                ");
                $stmt->execute([$current_time, $existing_entry['id']]);
            } else {
                // Insert new entry
                $stmt = $pdo->prepare("
                    INSERT INTO attendance (student_id, student_name, date, time_in, status, department_id) 
                    VALUES (?, ?, ?, ?, 'present', ?)
                ");
                $stmt->execute([
                    $student['student_id'], 
                    $student_name,
                    $current_date, 
                    $current_time,
                    $student['department_id']
                ]);
            }
        } else {
            // For exit type, update time_out in attendance if exists
            $stmt = $pdo->prepare("
                SELECT id FROM attendance 
                WHERE student_id = ? AND date = ?
            ");
            $stmt->execute([$student['student_id'], $current_date]);
            $existing_entry = $stmt->fetch();
            
            if ($existing_entry) {
                $stmt = $pdo->prepare("
                    UPDATE attendance 
                    SET time_out = ? 
                    WHERE id = ?
                ");
                $stmt->execute([$current_time, $existing_entry['id']]);
            }
        }
        
        // After successfully processing the RFID scan, update dashboard statistics
        // This is a background call
        $url = "http://" . $_SERVER['HTTP_HOST'] . rtrim(dirname($_SERVER['PHP_SELF']), '/\\') . "/update_dashboard_stats.php";
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 1);
        curl_exec($ch);
        curl_close($ch);
        
        echo json_encode([
            'success' => true,
            'student_name' => $student_name,
            'student_id' => $student['student_id'],
            'department' => $student['department_name'],
            'photo_path' => $student['photo_path'],
            'timestamp' => date('g:i A'),
            'entry_type' => $current_entry_type
        ]);
        exit;
    } else {
        echo json_encode([
            'success' => false,
            'message' => 'RFID card not registered'
        ]);
        exit;
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>RFID Entry - User Dashboard</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --primary: #2563eb;
            --primary-dark: #1d4ed8;
            --secondary: #64748b;
            --accent: #06b6d4;
            --success: #10b981;
            --warning: #f59e0b;
            --danger: #ef4444;
            --light: #f8fafc;
            --dark: #1e293b;
            --gradient: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            --gradient-primary: linear-gradient(135deg, var(--primary) 0%, var(--accent) 100%);
            --shadow: 0 10px 25px rgba(0, 0, 0, 0.1);
            --shadow-lg: 0 20px 40px rgba(0, 0, 0, 0.15);
            --radius: 16px;
            --radius-lg: 24px;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Inter', 'Segoe UI', system-ui, -apple-system, sans-serif;
        }

        body {
            background: white;
            color: var(--dark);
            line-height: 1.6;
            min-height: 100vh;
            padding: 20px;
        }

        .wrap {
            max-width: 1400px;
            margin: 0 auto;
        }

        .card {
            background: white;
            border-radius: var(--radius-lg);
            padding: 30px;
            box-shadow: var(--shadow-lg);
            min-height: 85vh;
            position: relative;
            overflow: hidden;
            border: 1px solid #e2e8f0;
        }

        .card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 6px;
            background: var(--gradient-primary);
        }

        .top {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
            padding-bottom: 20px;
            border-bottom: 2px solid #f1f5f9;
        }

        .brand {
            display: flex;
            align-items: center;
            gap: 16px;
        }

        .brand img {
            width: 60px;
            height: 60px;
            border-radius: 12px;
            object-fit: cover;
            border: 3px solid #e2e8f0;
        }

        .brand-text {
            display: flex;
            flex-direction: column;
        }

        .university {
            font-size: 28px;
            font-weight: 700;
            background: var(--gradient-primary);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        .system-name {
            color: var(--secondary);
            font-size: 16px;
            font-weight: 500;
        }

        .time-section {
            text-align: center;
            background: var(--light);
            padding: 20px 30px;
            border-radius: var(--radius);
            box-shadow: var(--shadow);
        }

        .clock {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--primary);
            margin-bottom: 8px;
            font-feature-settings: "tnum";
        }

        .date {
            font-size: 1.2rem;
            color: var(--secondary);
            font-weight: 500;
        }

        .row {
            display: flex;
            gap: 40px;
            flex-wrap: wrap;
        }

        .left {
            flex: 1 1 400px;
            background: var(--light);
            border-radius: var(--radius);
            display: flex;
            align-items: flex-start;
            justify-content: center;
            padding: 25px;
            box-shadow: var(--shadow);
        }

        .avatar {
            width: 320px;
            height: 380px;
            border-radius: 20px;
            background: linear-gradient(135deg, #e2e8f0 0%, #cbd5e1 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            position: relative;
            overflow: hidden;
            border: 4px solid white;
            box-shadow: var(--shadow);
            animation: gentleMove 8s infinite ease-in-out;
        }

        @keyframes gentleMove {
            0%, 100% { transform: translateY(0); }
            50% { transform: translateY(-5px); }
        }

        .avatar::before {
            content: '\f007';
            font-family: 'Font Awesome 6 Free';
            font-weight: 900;
            font-size: 80px;
            color: #94a3b8;
        }

        .avatar.has-photo::before {
            display: none;
        }

        .avatar.has-photo {
            background-size: cover;
            background-position: center;
            background-repeat: no-repeat;
        }

        .right {
            flex: 2 1 800px;
        }

        .info-container {
            display: flex;
            flex-direction: column;
            gap: 20px;
            margin-bottom: 30px;
        }

        .field-row {
            display: flex;
            align-items: center;
            gap: 20px;
            background: var(--light);
            padding: 20px;
            border-radius: var(--radius);
            box-shadow: var(--shadow);
            transition: transform 0.2s, box-shadow 0.2s;
        }

        .field-row:hover {
            transform: translateY(-2px);
            box-shadow: 0 15px 30px rgba(0, 0, 0, 0.1);
        }

        .field-label {
            font-weight: 600;
            min-width: 100px;
            text-align: right;
            color: var(--primary);
            font-size: 1.1rem;
        }

        .pill {
            background: white;
            padding: 16px 20px;
            border-radius: 12px;
            flex: 1;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
            font-size: 1.1rem;
            font-weight: 500;
            border-left: 4px solid var(--accent);
        }

        .table-container {
            background: white;
            border-radius: var(--radius);
            overflow: hidden;
            box-shadow: var(--shadow);
            margin-top: 10px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            background: white;
        }

        th {
            background: var(--gradient-primary);
            color: white;
            padding: 18px 20px;
            text-align: left;
            font-weight: 600;
            font-size: 0.95rem;
        }

        td {
            padding: 16px 20px;
            border-bottom: 1px solid #e2e8f0;
            color: var(--dark);
        }

        tr:last-child td {
            border-bottom: none;
        }

        tr:hover {
            background-color: #f8fafc;
        }

        .admin-btn {
            position: fixed;
            right: 30px;
            bottom: 30px;
            background: var(--gradient-primary);
            color: white;
            border: none;
            border-radius: 50px;
            padding: 16px 24px;
            font-size: 15px;
            font-weight: 600;
            cursor: pointer;
            box-shadow: var(--shadow-lg);
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            gap: 10px;
            z-index: 1000;
        }

        .admin-btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 15px 35px rgba(37, 99, 235, 0.4);
        }

        .scan-indicator {
            text-align: center;
            margin: 20px 0;
            padding: 15px;
            background: var(--light);
            border-radius: var(--radius);
            box-shadow: var(--shadow);
        }

        .scan-pulse {
            display: inline-block;
            width: 12px;
            height: 12px;
            background: var(--success);
            border-radius: 50%;
            margin-right: 10px;
            animation: pulse 2s infinite;
        }

        @keyframes pulse {
            0% { transform: scale(0.95); opacity: 1; }
            50% { transform: scale(1.1); opacity: 0.7; }
            100% { transform: scale(0.95); opacity: 1; }
        }

        .status-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 8px 16px;
            background: var(--success);
            color: white;
            border-radius: 20px;
            font-size: 0.9rem;
            font-weight: 600;
        }

        .empty-state {
            text-align: center;
            padding: 40px 20px;
            color: var(--secondary);
        }

        .empty-state i {
            font-size: 3rem;
            margin-bottom: 15px;
            color: #cbd5e0;
        }

        /* Entry recorded notification */
        .entry-recorded {
            background: #d1fae5;
            border: 2px solid #10b981;
            border-radius: 12px;
            padding: 15px 20px;
            margin: 15px 0;
            text-align: center;
            display: none;
            animation: fadeIn 0.5s ease-in;
        }
        
        .entry-recorded.show {
            display: block;
        }
        
        .exit-recorded {
            background: #fef3c7;
            border: 2px solid #f59e0b;
            border-radius: 12px;
            padding: 15px 20px;
            margin: 15px 0;
            text-align: center;
            display: none;
            animation: fadeIn 0.5s ease-in;
        }
        
        .exit-recorded.show {
            display: block;
        }
        
        /* RFID Scanner Input Styles */
        .rfid-scanner-input {
            max-width: 600px;
            margin: 0 auto;
            padding: 20px;
            font-size: 18px;
            text-align: center;
            border: 3px solid #4CAF50;
            background: #f8fff8;
            border-radius: 12px;
            width: 90%;
            font-weight: bold;
            color: #2d5016;
        }
        
        .rfid-scanner-input::placeholder {
            color: #4CAF50;
            opacity: 0.7;
        }
        
        .rfid-scanner-input:focus {
            outline: none;
            border-color: #2E7D32;
            box-shadow: 0 0 10px rgba(76, 175, 80, 0.3);
        }
        
        /* Type indicator badge */
        .type-indicator {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 10px 20px;
            border-radius: 25px;
            font-weight: 600;
            margin-top: 10px;
            font-size: 1rem;
        }
        
        .type-entry {
            background: #d1fae5;
            color: #065f46;
            border: 2px solid #10b981;
        }
        
        .type-exit {
            background: #fef3c7;
            color: #92400e;
            border: 2px solid #f59e0b;
        }

        /* Enhanced animations */
        .fade-in {
            animation: fadeIn 0.5s ease-in;
        }

        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .slide-in {
            animation: slideIn 0.3s ease-out;
        }

        @keyframes slideIn {
            from { opacity: 0; transform: translateX(-20px); }
            to { opacity: 1; transform: translateX(0); }
        }
        
        /* ========== COOLDOWN NOTIFICATION - CONTINUOUS FROM FIRST TAP ========== */
        .cooldown-notification {
            position: fixed;
            top: 20px;
            right: 20px;
            background: #fef3c7;
            color: #92400e;
            padding: 15px 20px;
            border-radius: 12px;
            font-size: 14px;
            font-weight: 600;
            border: 2px solid #f59e0b;
            box-shadow: 0 5px 15px rgba(0,0,0,0.15);
            display: none;
            align-items: center;
            gap: 12px;
            z-index: 1000;
            animation: slideIn 0.3s ease-out;
            max-width: 350px;
        }
        
        .cooldown-notification.show {
            display: flex;
        }
        
        .cooldown-notification.entry {
            background: #d1fae5;
            color: #065f46;
            border-color: #10b981;
        }
        
        .cooldown-notification.exit {
            background: #fef3c7;
            color: #92400e;
            border-color: #f59e0b;
        }
        
        .cooldown-notification.cooldown-only {
            background: #fee2e2;
            color: #991b1b;
            border-color: #ef4444;
        }
        
        .cooldown-icon {
            font-size: 22px;
        }
        
        .cooldown-student-info {
            flex: 1;
        }
        
        .cooldown-student-name {
            font-weight: 700;
            margin-bottom: 4px;
            font-size: 16px;
        }
        
        .cooldown-student-id {
            font-size: 12px;
            opacity: 0.8;
            margin-bottom: 6px;
        }
        
        .cooldown-type {
            display: inline-block;
            padding: 2px 8px;
            border-radius: 10px;
            font-size: 11px;
            font-weight: bold;
            margin-right: 6px;
        }
        
        .cooldown-type.entry-type {
            background: #10b981;
            color: white;
        }
        
        .cooldown-type.exit-type {
            background: #f59e0b;
            color: white;
        }
        
        .cooldown-type.cooldown-type {
            background: #ef4444;
            color: white;
        }
        
        .cooldown-timer-section {
            text-align: center;
            min-width: 70px;
        }
        
        .cooldown-label {
            font-size: 11px;
            opacity: 0.8;
            margin-bottom: 4px;
        }
        
        .cooldown-counter {
            font-weight: bold;
            color: #dc2626;
            font-size: 24px;
            background: white;
            padding: 4px 8px;
            border-radius: 8px;
            display: inline-block;
            min-width: 50px;
            text-align: center;
            border: 2px solid #fca5a5;
            font-family: monospace;
        }
        
        .cooldown-close {
            background: transparent;
            border: none;
            color: #92400e;
            cursor: pointer;
            font-size: 14px;
            padding: 4px 6px;
            border-radius: 4px;
            margin-left: 5px;
        }
        
        .cooldown-notification.entry .cooldown-close {
            color: #065f46;
        }
        
        .cooldown-notification.cooldown-only .cooldown-close {
            color: #991b1b;
        }
        
        .cooldown-close:hover {
            background: rgba(0,0,0,0.1);
        }

        /* Responsive adjustments */
        @media (max-width: 1024px) {
            .clock {
                font-size: 3rem;
            }
            
            .row {
                gap: 30px;
            }

            .left {
                flex: 1 1 350px;
            }

            .right {
                flex: 2 1 600px;
            }
            
            .cooldown-notification {
                max-width: 300px;
                padding: 12px 16px;
            }
        }

        @media (max-width: 768px) {
            body {
                padding: 15px;
            }

            .card {
                padding: 20px;
                min-height: auto;
            }

            .top {
                flex-direction: column;
                text-align: center;
                gap: 20px;
            }

            .clock {
                font-size: 2.5rem;
            }

            .field-row {
                flex-direction: column;
                align-items: flex-start;
                gap: 12px;
            }

            .field-label {
                text-align: left;
                min-width: auto;
            }

            .pill {
                width: 100%;
            }

            .avatar {
                width: 260px;
                height: 320px;
            }

            .admin-btn {
                right: 20px;
                bottom: 20px;
                padding: 14px 20px;
                font-size: 14px;
            }
            
            .cooldown-notification {
                position: relative;
                top: auto;
                right: auto;
                margin: 15px auto;
                width: 90%;
                max-width: none;
            }
        }

        @media (max-width: 480px) {
            .brand {
                flex-direction: column;
                text-align: center;
            }

            .clock {
                font-size: 2rem;
            }

            .university {
                font-size: 24px;
            }

            .avatar {
                width: 220px;
                height: 280px;
            }
            
            .cooldown-notification {
                flex-direction: column;
                text-align: center;
                gap: 10px;
            }
            
            .cooldown-timer-section {
                margin-top: 5px;
            }
        }
    </style>
</head>
<body>
<div class="wrap">
    <div class="card">
        <!-- Cooldown Notification - Shows continuous countdown from FIRST tap -->
        <div id="cooldownNotification" class="cooldown-notification">
            <div class="cooldown-icon">
                <i class="fas fa-clock"></i>
            </div>
            <div class="cooldown-student-info">
                <div class="cooldown-student-name" id="cooldownStudentName">—</div>
                <div class="cooldown-student-id" id="cooldownStudentId">ID: —</div>
                <div>
                    <span class="cooldown-type" id="cooldownTypeBadge">COOLDOWN</span>
                    <span style="font-size: 11px;">Tap again in</span>
                </div>
            </div>
            <div class="cooldown-timer-section">
                <div class="cooldown-label">Seconds</div>
                <div id="cooldownCounter" class="cooldown-counter">60</div>
            </div>
            <button class="cooldown-close" onclick="hideCooldown()" title="Close">
                <i class="fas fa-times"></i>
            </button>
        </div>
        
        <div class="top">
            <div class="brand">
                <img src="OIP.jpg" alt="Samar State University Logo">
                <div class="brand-text">
                    <div class="university">Samar State University</div>
                    <div class="system-name">RFID Entry Monitoring System</div>
                </div>
            </div>
            <div class="time-section">
                <div id="clock" class="clock">--:--:--</div>
                <div id="date" class="date"></div>
            </div>
        </div>

        <div class="scan-indicator">
            <span class="scan-pulse"></span>
            <span class="muted">Ready to scan - Tap your RFID card to register entry/exit</span>
        </div>

        <!-- Entry Recorded Notification -->
        <div id="entryRecorded" class="entry-recorded">
            <i class="fas fa-check-circle" style="color: #10b981; font-size: 24px; margin-right: 10px;"></i>
            <strong>ENTRY RECORDED!</strong>
            <div style="margin-top: 8px;">
                Student: <span id="recordedName">—</span> • 
                ID: <span id="recordedId">—</span> • 
                Time: <span id="recordedTime">—</span>
            </div>
        </div>

        <!-- Exit Recorded Notification -->
        <div id="exitRecorded" class="exit-recorded">
            <i class="fas fa-sign-out-alt" style="color: #f59e0b; font-size: 24px; margin-right: 10px;"></i>
            <strong>EXIT RECORDED!</strong>
            <div style="margin-top: 8px;">
                Student: <span id="exitRecordedName">—</span> • 
                ID: <span id="exitRecordedId">—</span> • 
                Time: <span id="exitRecordedTime">—</span>
            </div>
        </div>

        <!-- RFID Scanner Input -->
        <div class="scan-input-container" style="text-align: center; margin: 20px 0;">
            <input type="text" 
                   id="rfidScanner" 
                   placeholder=" Tap RFID Card Here"
                   class="rfid-scanner-input">
            <div id="scanStatus" style="margin-top: 10px; min-height: 60px;"></div>
        </div>

        <div class="row">
            <div class="left">
                <div class="avatar" id="avatar"></div>
            </div>
            <div class="right">
                <div class="info-container">
                    <div class="field-row fade-in">
                        <div class="field-label">
                            <i class="fas fa-user"></i> Name:
                        </div>
                        <div class="pill" id="student_name">—</div>
                    </div>
                    <div class="field-row fade-in">
                        <div class="field-label">
                            <i class="fas fa-id-card"></i> Student ID:
                        </div>
                        <div class="pill" id="student_id">—</div>
                    </div>
                    <div class="field-row fade-in">
                        <div class="field-label">
                            <i class="fas fa-building"></i> Department:
                        </div>
                        <div class="pill" id="student_dept">—</div>
                    </div>
                    <!-- Entry/Exit Type Indicator -->
                    <div id="typeIndicator" class="field-row fade-in" style="display: none;">
                        <div class="field-label">
                            <i class="fas fa-exchange-alt"></i> Status:
                        </div>
                        <div id="typeBadge" class="pill" style="border-left-color: #06b6d4;">
                            <div id="typeText" style="display: flex; align-items: center; gap: 10px;">
                                <span id="typeIcon"></span>
                                <span id="typeLabel">—</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<a href="admin_login.php">
    <button class="admin-btn">
        <i class="fas fa-sign-in-alt"></i>
        Admin Login
    </button>
</a>

<script>
    // Set timezone to Philippines
    const phTimeOptions = { 
        timeZone: 'Asia/Manila',
        hour: '2-digit', 
        minute: '2-digit', 
        second: '2-digit', 
        hour12: false 
    };
    
    const phDateOptions = { 
        timeZone: 'Asia/Manila',
        weekday: 'long', 
        year: 'numeric', 
        month: 'long', 
        day: 'numeric' 
    };

    // Auto-clear timer
    let autoClearTimer = null;
    const AUTO_CLEAR_DELAY = 5000; // 5 seconds
    
    // Cooldown hide timer
    let cooldownHideTimer = null;
    const COOLDOWN_HIDE_DELAY = 5000; // 5 seconds
    
    // ========== CONTINUOUS COOLDOWN FROM FIRST TAP ==========
    let studentFirstTapTimes = {}; // Stores {studentId: {firstTapTime, studentName, entryType}}
    let activeCooldownDisplay = null; // Currently displayed student ID
    let cooldownInterval = null;
    const COOLDOWN_DURATION = 60000; // 60 seconds (1 minute) in milliseconds
    
    // Check if there are active cooldowns from a previous session
    function checkExistingCooldowns() {
        const savedCooldowns = localStorage.getItem('studentFirstTapTimes');
        if (savedCooldowns) {
            try {
                const cooldownData = JSON.parse(savedCooldowns);
                const now = Date.now();
                
                // Restore first tap times for all students
                for (const studentId in cooldownData) {
                    const data = cooldownData[studentId];
                    const firstTapTime = data.firstTapTime;
                    const remaining = (firstTapTime + COOLDOWN_DURATION) - now;
                    
                    if (remaining > 0) {
                        // Cooldown still active from first tap
                        studentFirstTapTimes[studentId] = {
                            firstTapTime: firstTapTime,
                            studentName: data.studentName,
                            studentId: studentId,
                            entryType: data.entryType || 'cooldown'
                        };
                        
                        // Set timer to end this cooldown
                        setTimeout(() => {
                            removeStudentCooldown(studentId);
                        }, remaining);
                    }
                }
                
                // If we have active cooldowns, show the most recent one
                const studentIds = Object.keys(studentFirstTapTimes);
                if (studentIds.length > 0) {
                    // Show the most recent student's cooldown
                    const latestStudentId = studentIds[0];
                    updateCooldownDisplay(studentFirstTapTimes[latestStudentId]);
                }
                
            } catch (e) {
                localStorage.removeItem('studentFirstTapTimes');
            }
        }
    }
    
    // Record student's FIRST tap and start continuous cooldown
    function recordStudentFirstTap(studentId, studentName, entryType = 'entry') {
        const firstTapTime = Date.now();
        
        // Store first tap time for this student
        studentFirstTapTimes[studentId] = {
            firstTapTime: firstTapTime,
            studentName: studentName,
            studentId: studentId,
            entryType: entryType
        };
        
        // Show cooldown display starting from first tap
        updateCooldownDisplay(studentFirstTapTimes[studentId]);
        
        // Save to localStorage
        saveFirstTapTimes();
        
        // Set timer to end cooldown
        setTimeout(() => {
            removeStudentCooldown(studentId);
        }, COOLDOWN_DURATION);
        
        return studentFirstTapTimes[studentId];
    }
    
    // Update cooldown display for a student (works for 1st, 2nd, 3rd taps)
    function updateCooldownDisplay(studentData) {
        if (!studentData) return;
        
        const cooldownNotification = document.getElementById('cooldownNotification');
        const cooldownName = document.getElementById('cooldownStudentName');
        const cooldownId = document.getElementById('cooldownStudentId');
        const cooldownType = document.getElementById('cooldownTypeBadge');
        const cooldownCounter = document.getElementById('cooldownCounter');
        const cooldownIcon = document.querySelector('.cooldown-icon i');
        
        // Update student info
        cooldownName.textContent = studentData.studentName;
        cooldownId.textContent = `ID: ${studentData.studentId}`;
        
        // Calculate remaining seconds from FIRST TAP
        const timeSinceFirstTap = Date.now() - studentData.firstTapTime;
        const remaining = Math.max(0, Math.ceil((COOLDOWN_DURATION - timeSinceFirstTap) / 1000));
        cooldownCounter.textContent = remaining;
        
        // Determine display type
        let displayType = 'cooldown-only';
        let typeText = 'COOLDOWN';
        let iconClass = 'fas fa-clock';
        
        if (timeSinceFirstTap < 1000) {
            // This is likely the first tap (or within 1 second)
            displayType = studentData.entryType;
            typeText = studentData.entryType.toUpperCase();
            iconClass = studentData.entryType === 'entry' ? 'fas fa-sign-in-alt' : 'fas fa-sign-out-alt';
        } else if (remaining > 0) {
            // Student is on cooldown from first tap (2nd, 3rd, etc. taps)
            displayType = 'cooldown-only';
            typeText = 'COOLDOWN';
            iconClass = 'fas fa-clock';
        }
        
        // Set styling based on type
        cooldownNotification.className = `cooldown-notification ${displayType} show`;
        cooldownType.className = `cooldown-type ${displayType}-type`;
        cooldownType.textContent = typeText;
        cooldownIcon.className = iconClass;
        
        // Set as active display
        activeCooldownDisplay = studentData.studentId;
        
        // Start continuous countdown update
        startContinuousCountdown(studentData);
        
        // Set timer to auto-hide cooldown after 5 seconds (but keep counting)
        startAutoHideCooldown();
    }
    
    // Start continuous countdown from first tap time
    function startContinuousCountdown(studentData) {
        if (cooldownInterval) {
            clearInterval(cooldownInterval);
        }
        
        cooldownInterval = setInterval(() => {
            const timeSinceFirstTap = Date.now() - studentData.firstTapTime;
            const remaining = Math.max(0, Math.ceil((COOLDOWN_DURATION - timeSinceFirstTap) / 1000));
            const counter = document.getElementById('cooldownCounter');
            
            if (counter) {
                counter.textContent = remaining;
                
                if (remaining <= 0) {
                    clearInterval(cooldownInterval);
                    // Update type to show cooldown ended
                    const cooldownType = document.getElementById('cooldownTypeBadge');
                    const cooldownIcon = document.querySelector('.cooldown-icon i');
                    
                    cooldownType.textContent = 'READY';
                    cooldownType.className = 'cooldown-type entry-type';
                    cooldownIcon.className = 'fas fa-check-circle';
                    
                    // Auto-hide after 2 seconds
                    setTimeout(() => {
                        if (activeCooldownDisplay === studentData.studentId) {
                            hideCooldown();
                        }
                    }, 2000);
                }
            }
        }, 1000);
    }
    
    // Auto-hide cooldown after 5 seconds
    function startAutoHideCooldown() {
        // Clear existing hide timer
        if (cooldownHideTimer) {
            clearTimeout(cooldownHideTimer);
        }
        
        // Set new timer to hide cooldown after 5 seconds
        cooldownHideTimer = setTimeout(() => {
            hideCooldown();
        }, COOLDOWN_HIDE_DELAY);
    }
    
    // Remove student cooldown
    function removeStudentCooldown(studentId) {
        if (studentFirstTapTimes[studentId]) {
            delete studentFirstTapTimes[studentId];
            
            // If this was the active display, hide it
            if (activeCooldownDisplay === studentId) {
                hideCooldown();
            }
            
            // Save to localStorage
            saveFirstTapTimes();
        }
    }
    
    // Hide cooldown display
    function hideCooldown() {
        const cooldownNotification = document.getElementById('cooldownNotification');
        cooldownNotification.classList.remove('show');
        
        if (cooldownInterval) {
            clearInterval(cooldownInterval);
            cooldownInterval = null;
        }
        
        if (cooldownHideTimer) {
            clearTimeout(cooldownHideTimer);
            cooldownHideTimer = null;
        }
        
        activeCooldownDisplay = null;
    }
    
    // Save all first tap times to localStorage
    function saveFirstTapTimes() {
        const cooldownData = {};
        for (const studentId in studentFirstTapTimes) {
            const data = studentFirstTapTimes[studentId];
            cooldownData[studentId] = {
                firstTapTime: data.firstTapTime,
                studentName: data.studentName,
                studentId: data.studentId,
                entryType: data.entryType
            };
        }
        localStorage.setItem('studentFirstTapTimes', JSON.stringify(cooldownData));
    }
    
    // Check if student is on cooldown from first tap
    function isStudentOnCooldown(studentId) {
        if (!studentFirstTapTimes[studentId]) return false;
        
        const timeSinceFirstTap = Date.now() - studentFirstTapTimes[studentId].firstTapTime;
        return timeSinceFirstTap < COOLDOWN_DURATION;
    }
    
    // Get remaining cooldown seconds from first tap
    function getRemainingCooldown(studentId) {
        if (!studentFirstTapTimes[studentId]) return 0;
        
        const timeSinceFirstTap = Date.now() - studentFirstTapTimes[studentId].firstTapTime;
        return Math.max(0, Math.ceil((COOLDOWN_DURATION - timeSinceFirstTap) / 1000));
    }
    // ========== END CONTINUOUS COOLDOWN ==========

    // Live clock & date
    function updateClock() {
        const now = new Date();
        
        document.getElementById('clock').textContent = 
            now.toLocaleTimeString([], phTimeOptions);
        document.getElementById('date').textContent = 
            now.toLocaleDateString([], phDateOptions);
    }
    
    setInterval(updateClock, 1000);
    updateClock();

    // Function to clear ALL student info including notifications
    function clearAllStudentInfo() {
        // Clear student data
        document.getElementById('student_name').textContent = '—';
        document.getElementById('student_id').textContent = '—';
        document.getElementById('student_dept').textContent = '—';
        
        // Clear avatar
        const avatar = document.getElementById('avatar');
        avatar.style.backgroundImage = '';
        avatar.classList.remove('has-photo');
        
        // Hide ALL notifications
        document.getElementById('entryRecorded').classList.remove('show');
        document.getElementById('exitRecorded').classList.remove('show');
        
        // Clear notification text
        document.getElementById('recordedName').textContent = '—';
        document.getElementById('recordedId').textContent = '—';
        document.getElementById('recordedTime').textContent = '—';
        document.getElementById('exitRecordedName').textContent = '—';
        document.getElementById('exitRecordedId').textContent = '—';
        document.getElementById('exitRecordedTime').textContent = '—';
        
        // Hide type indicator
        document.getElementById('typeIndicator').style.display = 'none';
        
        // Clear scan status
        document.getElementById('scanStatus').innerHTML = '';
    }

    // Function to update student information display
    function updateStudentInfo(data) {
        // Update student info
        document.getElementById('student_name').textContent = data.student_name;
        document.getElementById('student_id').textContent = data.student_id;
        document.getElementById('student_dept').textContent = data.department;
        
        // Update avatar if photo available
        const avatar = document.getElementById('avatar');
        if (data.photo_path) {
            avatar.style.backgroundImage = `url('${data.photo_path}')`;
            avatar.classList.add('has-photo');
        } else {
            avatar.style.backgroundImage = '';
            avatar.classList.remove('has-photo');
        }
        
        // Show and update type indicator
        const typeIndicator = document.getElementById('typeIndicator');
        const typeIcon = document.getElementById('typeIcon');
        const typeLabel = document.getElementById('typeLabel');
        const typeBadge = document.getElementById('typeBadge');
        
        typeIndicator.style.display = 'flex';
        
        if (data.entry_type === 'entry') {
            typeIcon.innerHTML = '<i class="fas fa-sign-in-alt" style="color: #10b981;"></i>';
            typeLabel.textContent = 'ENTRY';
            typeBadge.style.borderLeftColor = '#10b981';
        } else {
            typeIcon.innerHTML = '<i class="fas fa-sign-out-alt" style="color: #f59e0b;"></i>';
            typeLabel.textContent = 'EXIT';
            typeBadge.style.borderLeftColor = '#f59e0b';
        }
    }

    // Function to show appropriate notification
    function showNotification(data) {
        // Hide all notifications first
        document.getElementById('entryRecorded').classList.remove('show');
        document.getElementById('exitRecorded').classList.remove('show');
        
        if (data.entry_type === 'entry') {
            // Show entry recorded notification
            document.getElementById('recordedName').textContent = data.student_name;
            document.getElementById('recordedId').textContent = data.student_id;
            document.getElementById('recordedTime').textContent = data.timestamp;
            document.getElementById('entryRecorded').classList.add('show');
        } else {
            // Show exit recorded notification
            document.getElementById('exitRecordedName').textContent = data.student_name;
            document.getElementById('exitRecordedId').textContent = data.student_id;
            document.getElementById('exitRecordedTime').textContent = data.timestamp;
            document.getElementById('exitRecorded').classList.add('show');
        }
    }

    // Function to reset auto-clear timer
    function resetAutoClearTimer() {
        // Clear existing timer
        if (autoClearTimer) {
            clearTimeout(autoClearTimer);
        }
        
        // Set new timer to clear ALL info after 5 seconds
        autoClearTimer = setTimeout(clearAllStudentInfo, AUTO_CLEAR_DELAY);
    }

    // RFID Scanner Functionality
    document.addEventListener('DOMContentLoaded', function() {
        const rfidScanner = document.getElementById('rfidScanner');
        
        // Check for existing cooldowns on page load
        checkExistingCooldowns();
        
        // Auto-focus on scanner
        setTimeout(() => rfidScanner.focus(), 1000);
        
        // Handle RFID scans
        rfidScanner.addEventListener('keydown', function(e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                const rfidNumber = this.value.trim();
                
                if (rfidNumber) {
                    processRFIDScan(rfidNumber);
                    this.value = ''; // Clear for next scan
                }
            }
        });
        
        // Click anywhere to focus on scanner
        document.addEventListener('click', function() {
            rfidScanner.focus();
        });
        
        function processRFIDScan(rfidNumber) {
            // Show scanning animation
            const scanStatus = document.getElementById('scanStatus');
            scanStatus.innerHTML = `
                <div style="background: #dbeafe; color: #1e40af; padding: 15px; border-radius: 10px; margin: 10px 0;">
                    <i class="fas fa-sync fa-spin"></i>
                    Scanning RFID: <strong>${rfidNumber}</strong>...
                </div>
            `;
            
            // Reset auto-clear timer on scan (this will cancel any previous timer)
            resetAutoClearTimer();
            
            // Send to server
            fetch('index.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: 'rfid_number=' + encodeURIComponent(rfidNumber)
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    // Update student information display for BOTH entry and exit
                    updateStudentInfo(data);
                    
                    // Show appropriate notification (the main one above scanner)
                    showNotification(data);
                    
                    // Check if this is first tap or subsequent tap
                    if (!studentFirstTapTimes[data.student_id]) {
                        // FIRST TAP - Record first tap time and start continuous countdown
                        recordStudentFirstTap(data.student_id, data.student_name, data.entry_type);
                    } else {
                        // 2nd, 3rd, etc. TAP - Update display with remaining time from FIRST tap
                        updateCooldownDisplay(studentFirstTapTimes[data.student_id]);
                    }
                    
                    // Show scanning complete message
                    scanStatus.innerHTML = `
                        <div style="background: #d1fae5; color: #065f46; padding: 10px; border-radius: 10px; margin: 10px 0; text-align: center;">
                            <i class="fas fa-check-circle" style="color: #10b981;"></i>
                            <strong>Scan successful!</strong><br>
                            ${data.student_name} - ${data.entry_type.toUpperCase()} recorded
                        </div>
                    `;
                    
                    // Reset auto-clear timer for successful scan
                    resetAutoClearTimer();
                    
                } else {
                    // Check if it's a cooldown error
                    if (data.message && data.message.includes('wait 60 seconds')) {
                        // Student is on cooldown (server-side check)
                        if (data.student_id && data.student_name) {
                            // Check if we have first tap time for this student
                            if (!studentFirstTapTimes[data.student_id]) {
                                // This is likely the first tap (but server says cooldown)
                                // This could happen if server detects cooldown but client doesn't know yet
                                recordStudentFirstTap(data.student_id, data.student_name, 'cooldown');
                            }
                            
                            // Update display with remaining time from FIRST tap
                            updateCooldownDisplay(studentFirstTapTimes[data.student_id]);
                        }
                        
                        // Show detailed cooldown message
                        const remaining = data.cooldown_remaining || getRemainingCooldown(data.student_id);
                        scanStatus.innerHTML = `
                            <div style="background: #fef3c7; color: #92400e; padding: 15px; border-radius: 10px; margin: 10px 0; text-align: center;">
                                <i class="fas fa-clock"></i>
                                <strong>STUDENT ON COOLDOWN</strong><br>
                                ${data.student_name}<br>
                                Please wait ${remaining} seconds before scanning again
                            </div>
                        `;
                        
                        // Show student info with cooldown status
                        if (data.student_name) {
                            document.getElementById('student_name').textContent = data.student_name;
                            document.getElementById('student_id').textContent = data.student_id;
                            document.getElementById('student_dept').textContent = '—';
                            
                            // Show status indicator as cooldown
                            const typeIndicator = document.getElementById('typeIndicator');
                            const typeIcon = document.getElementById('typeIcon');
                            const typeLabel = document.getElementById('typeLabel');
                            const typeBadge = document.getElementById('typeBadge');
                            
                            typeIndicator.style.display = 'flex';
                            typeIcon.innerHTML = '<i class="fas fa-clock" style="color: #f59e0b;"></i>';
                            typeLabel.textContent = `ON COOLDOWN (${remaining}s)`;
                            typeBadge.style.borderLeftColor = '#f59e0b';
                        }
                        
                    } else {
                        // Clear all student info for unregistered card
                        clearAllStudentInfo();
                        
                        scanStatus.innerHTML = `
                            <div style="background: #fef3c7; color: #92400e; padding: 15px; border-radius: 10px; margin: 10px 0; text-align: center;">
                                <i class="fas fa-exclamation-triangle"></i>
                                <strong>UNKNOWN RFID CARD</strong><br>
                                Number: ${rfidNumber}<br>
                                Please register this card first
                            </div>
                        `;
                        
                        resetAutoClearTimer();
                    }
                }
            })
            .catch(error => {
                scanStatus.innerHTML = `
                    <div style="background: #fee2e2; color: #991b1b; padding: 15px; border-radius: 10px; margin: 10px 0; text-align: center;">
                        <i class="fas fa-times-circle"></i>
                        <strong>SCANNING ERROR</strong><br>
                        Please try again
                    </div>
                `;
                
                resetAutoClearTimer();
            });
        }
    });
</script>
</body>
</html>