<?php 
require 'db.php';
require 'auth.php';

// Handle RFID scan
$message = '';
$message_type = ''; // success, error, warning

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['rfid_card'])) {
    $rfid_card = trim($_POST['rfid_card']);
    
    try {
        // Find student by RFID card
        $stmt = $pdo->prepare("SELECT * FROM students WHERE rfid_card = ?");
        $stmt->execute([$rfid_card]);
        $student = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($student) {
            // Check if student is currently inside (has is_inside = 1)
            if ($student['is_inside'] == 1) {
                // Student is inside - record exit
                
                // 1. Update attendance table - set time_out for the latest entry
                $update_attendance = $pdo->prepare("
                    UPDATE attendance 
                    SET time_out = NOW(), 
                        status = 'completed' 
                    WHERE student_id = ? 
                    AND date = CURDATE() 
                    AND time_out IS NULL 
                    ORDER BY id DESC 
                    LIMIT 1
                ");
                $update_attendance->execute([$student['student_id']]);
                
                // 2. Insert into exit_logs table
                $insert_exit = $pdo->prepare("
                    INSERT INTO exit_logs 
                    (student_id, student_name, rfid_card, department_id, exit_time, date) 
                    VALUES (?, ?, ?, ?, NOW(), CURDATE())
                ");
                $insert_exit->execute([
                    $student['student_id'],
                    $student['name'],
                    $rfid_card,
                    $student['department_id']
                ]);
                
                // 3. Update student status to outside
                $update_student = $pdo->prepare("UPDATE students SET is_inside = 0 WHERE student_id = ?");
                $update_student->execute([$student['student_id']]);
                
                $message = "✅ Exit recorded! Goodbye " . htmlspecialchars($student['name']) . "!";
                $message_type = "success";
                
            } else {
                // Student is not inside - show error
                $message = "❌ Error: " . htmlspecialchars($student['name']) . " is not currently inside the building!";
                $message_type = "error";
            }
            
        } else {
            // RFID card not found
            $message = "❌ Error: Unknown RFID card! Please register this card first.";
            $message_type = "error";
        }
        
    } catch (Exception $e) {
        $message = "❌ Database error: " . $e->getMessage();
        $message_type = "error";
    }
}

// Get statistics
$current_inside = 0;
$exited_today = 0;

try {
    // Count currently inside students
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM students WHERE is_inside = 1");
    $stmt->execute();
    $current_inside = $stmt->fetchColumn();
    
    // Count exits today
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM exit_logs WHERE date = CURDATE()");
    $stmt->execute();
    $exited_today = $stmt->fetchColumn();
} catch (Exception $e) {
    // Handle error silently
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Exit Monitoring - RFID System</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        :root {
            --primary: #0ea5b7;
            --error: #ef4444;
            --success: #10b981;
            --warning: #f59e0b;
            --light: #f8fafc;
            --dark: #1e293b;
            --gray: #64748b;
        }

        body {
            background: linear-gradient(135deg, #fee2e2 0%, #fecaca 50%, #fca5a5 100%);
            min-height: 100vh;
            padding: 20px;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .container {
            width: 100%;
            max-width: 500px;
        }

        .header {
            text-align: center;
            margin-bottom: 30px;
        }

        .header h1 {
            color: var(--dark);
            font-size: 2.2rem;
            margin-bottom: 8px;
            font-weight: 700;
        }

        .header p {
            color: var(--gray);
            font-size: 1rem;
        }

        .exit-card {
            background: white;
            border-radius: 20px;
            padding: 35px;
            box-shadow: 0 15px 35px rgba(0, 0, 0, 0.15);
            text-align: center;
            border: 4px solid var(--error);
            position: relative;
            overflow: hidden;
        }

        .exit-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 5px;
            background: linear-gradient(90deg, var(--error), #dc2626);
        }

        .exit-icon {
            width: 100px;
            height: 100px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--error), #dc2626);
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 20px;
            font-size: 2.5rem;
            color: white;
            box-shadow: 0 8px 20px rgba(220, 38, 38, 0.3);
        }

        .exit-card h2 {
            color: var(--dark);
            margin-bottom: 8px;
            font-size: 1.5rem;
        }

        .exit-card > p {
            color: var(--gray);
            margin-bottom: 25px;
            font-size: 0.95rem;
        }

        .scan-area {
            background: var(--light);
            border: 3px dashed #dc2626;
            border-radius: 15px;
            padding: 40px 20px;
            margin: 20px 0;
            cursor: pointer;
            transition: all 0.3s ease;
            position: relative;
        }

        .scan-area:hover {
            border-color: var(--error);
            background: #fef2f2;
            transform: translateY(-2px);
        }

        .scan-area.scanning {
            animation: pulse 1.5s infinite;
            border-style: solid;
        }

        @keyframes pulse {
            0% { border-color: #dc2626; }
            50% { border-color: #ef4444; }
            100% { border-color: #dc2626; }
        }

        .scan-text {
            font-size: 1.3rem;
            color: var(--dark);
            margin-bottom: 8px;
            font-weight: 600;
        }

        .scan-subtext {
            color: var(--gray);
            font-size: 0.9rem;
        }

        .message {
            padding: 15px 20px;
            border-radius: 12px;
            margin: 20px 0;
            font-weight: 500;
            text-align: center;
            animation: slideDown 0.5s ease-out;
        }

        @keyframes slideDown {
            from { opacity: 0; transform: translateY(-10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .message.success {
            background: #f0fdf4;
            color: var(--success);
            border: 2px solid var(--success);
        }

        .message.error {
            background: #fef2f2;
            color: var(--error);
            border: 2px solid var(--error);
        }

        .stats {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 15px;
            margin: 25px 0;
        }

        .stat-card {
            background: var(--light);
            padding: 18px;
            border-radius: 12px;
            text-align: center;
            border: 1px solid #e2e8f0;
        }

        .stat-number {
            font-size: 1.8rem;
            font-weight: bold;
            color: var(--dark);
            margin-bottom: 5px;
        }

        .stat-label {
            color: var(--gray);
            font-size: 0.85rem;
            font-weight: 500;
        }

        .back-link {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            margin-top: 20px;
            color: var(--primary);
            text-decoration: none;
            font-weight: 500;
            padding: 10px 20px;
            border-radius: 8px;
            transition: all 0.3s ease;
        }

        .back-link:hover {
            background: rgba(14, 165, 183, 0.1);
            text-decoration: none;
        }

        #rfidInput {
            position: absolute;
            opacity: 0;
            pointer-events: none;
        }

        .recent-exits {
            margin-top: 25px;
            padding-top: 20px;
            border-top: 1px solid #e2e8f0;
        }

        .recent-exits h3 {
            color: var(--dark);
            margin-bottom: 15px;
            font-size: 1.1rem;
        }

        .exit-item {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 10px;
            background: var(--light);
            border-radius: 8px;
            margin-bottom: 8px;
            font-size: 0.9rem;
        }

        .exit-item i {
            color: var(--success);
        }

        @media (max-width: 480px) {
            .container {
                padding: 10px;
            }
            
            .exit-card {
                padding: 25px 20px;
            }
            
            .scan-area {
                padding: 30px 15px;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>🚪 Exit Monitoring</h1>
            <p>RFID Monitoring System - Tap card to record exit</p>
        </div>

        <div class="exit-card">
            <div class="exit-icon">
                <i class="fas fa-door-open"></i>
            </div>

            <h2>Exit Scanner</h2>
            <p>Tap RFID card to record student exit</p>

            <?php if ($message): ?>
                <div class="message <?php echo $message_type; ?>">
                    <i class="fas <?php echo $message_type == 'success' ? 'fa-check-circle' : 'fa-exclamation-circle'; ?>"></i>
                    <?php echo $message; ?>
                </div>
            <?php endif; ?>

            <form method="POST" id="exitForm">
                <input type="text" name="rfid_card" id="rfidInput" autocomplete="off" placeholder="RFID Card Number">
                
                <div class="scan-area" id="scanArea" onclick="startScan()">
                    <div class="scan-text">📱 Tap RFID Card Here</div>
                    <div class="scan-subtext">Click this area and scan card</div>
                </div>
            </form>

            <div class="stats">
                <div class="stat-card">
                    <div class="stat-number" id="currentInside"><?php echo $current_inside; ?></div>
                    <div class="stat-label">Currently Inside</div>
                </div>
                <div class="stat-card">
                    <div class="stat-number" id="exitedToday"><?php echo $exited_today; ?></div>
                    <div class="stat-label">Exited Today</div>
                </div>
            </div>

            <?php
            // Show recent exits
            try {
                $recent_stmt = $pdo->prepare("
                    SELECT student_name, exit_time 
                    FROM exit_logs 
                    WHERE date = CURDATE() 
                    ORDER BY exit_time DESC 
                    LIMIT 3
                ");
                $recent_stmt->execute();
                $recent_exits = $recent_stmt->fetchAll(PDO::FETCH_ASSOC);
                
                if ($recent_exits) {
                    echo '<div class="recent-exits">';
                    echo '<h3>Recent Exits</h3>';
                    foreach ($recent_exits as $exit) {
                        $time = date('H:i', strtotime($exit['exit_time']));
                        echo '<div class="exit-item">';
                        echo '<i class="fas fa-user-check"></i>';
                        echo '<span>' . htmlspecialchars($exit['student_name']) . ' - ' . $time . '</span>';
                        echo '</div>';
                    }
                    echo '</div>';
                }
            } catch (Exception $e) {
                // Silent fail for recent exits
            }
            ?>

            <a href="dashboard.php" class="back-link">
                <i class="fas fa-arrow-left"></i>
                Back to Dashboard
            </a>
        </div>
    </div>

    <script>
        function startScan() {
            const scanArea = document.getElementById('scanArea');
            const rfidInput = document.getElementById('rfidInput');
            
            // Add scanning animation
            scanArea.classList.add('scanning');
            
            // Focus on input
            rfidInput.focus();
            
            // Remove animation after 2 seconds if no input
            setTimeout(() => {
                if (!rfidInput.value) {
                    scanArea.classList.remove('scanning');
                }
            }, 2000);
        }

        // Auto-submit when RFID input gets data
        document.getElementById('rfidInput').addEventListener('input', function(e) {
            if (e.target.value.length > 0) {
                document.getElementById('scanArea').classList.add('scanning');
                setTimeout(() => {
                    document.getElementById('exitForm').submit();
                }, 1000);
            }
        });

        // Auto-focus on page load
        document.addEventListener('DOMContentLoaded', function() {
            document.getElementById('rfidInput').focus();
        });
    </script>
</body>
</html>