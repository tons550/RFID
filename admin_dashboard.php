<?php 
$active = 'dashboard'; 
include 'admin_layout_start.php'; 
require 'db.php';

// Get today's date
$today = date('Y-m-d');

// First, let's check if we have the correct tables
$tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);

// Check if entry_logs table exists (from your RFID system)
$entryLogsExists = in_array('entry_logs', $tables);
$attendanceExists = in_array('attendance', $tables);

// Determine which table to use
$useTable = $entryLogsExists ? 'entry_logs' : ($attendanceExists ? 'attendance' : null);

if (!$useTable) {
    echo "<div class='alert alert-danger'>No attendance tables found in database!</div>";
    include 'admin_layout_end.php';
    exit;
}

// Get total students count
$totalStudents = $pdo->query("SELECT COUNT(*) as total FROM students")->fetch()['total'];

// Calculate statistics based on entry_logs table
if ($useTable === 'entry_logs') {
    // Students who entered today (count entries)
    $enteredToday = $pdo->query("
        SELECT COUNT(*) as entered_today 
        FROM entry_logs 
        WHERE DATE(entry_time) = '$today' AND entry_type = 'entry'
    ")->fetch()['entered_today'];
    
    // Students who exited today (count exits)
    $exitedToday = $pdo->query("
        SELECT COUNT(*) as exited_today 
        FROM entry_logs 
        WHERE DATE(entry_time) = '$today' AND entry_type = 'exit'
    ")->fetch()['exited_today'];
    
    // Currently present = entries - exits
    $presentCount = $enteredToday - $exitedToday;
    
    // Get all students who entered today WITH THEIR ENTRY COUNT
    $enteredStudents = $pdo->query("
        SELECT 
            s.student_id, 
            CONCAT(s.first_name, ' ', s.last_name) as name, 
            d.name as department,
            COUNT(el.id) as entry_count
        FROM entry_logs el
        JOIN students s ON s.student_id = el.student_id
        LEFT JOIN departments d ON d.id = s.department_id
        WHERE DATE(el.entry_time) = '$today' AND el.entry_type = 'entry'
        GROUP BY s.student_id, s.first_name, s.last_name, d.name
        ORDER BY s.first_name
    ")->fetchAll();
    
    // Get all students who exited today WITH THEIR EXIT COUNT
    $exitedStudents = $pdo->query("
        SELECT 
            s.student_id, 
            CONCAT(s.first_name, ' ', s.last_name) as name, 
            d.name as department,
            COUNT(el.id) as exit_count
        FROM entry_logs el
        JOIN students s ON s.student_id = el.student_id
        LEFT JOIN departments d ON d.id = s.department_id
        WHERE DATE(el.entry_time) = '$today' AND el.entry_type = 'exit'
        GROUP BY s.student_id, s.first_name, s.last_name, d.name
        ORDER BY s.first_name
    ")->fetchAll();
    
    // Currently present students WITH THEIR ENTRY AND EXIT COUNTS
    $presentStudents = $pdo->query("
        SELECT 
            s.student_id, 
            CONCAT(s.first_name, ' ', s.last_name) as name, 
            d.name as department,
            COALESCE(entry_counts.entry_count, 0) as entry_count,
            COALESCE(exit_counts.exit_count, 0) as exit_count,
            (COALESCE(entry_counts.entry_count, 0) - COALESCE(exit_counts.exit_count, 0)) as present_status
        FROM students s
        LEFT JOIN departments d ON d.id = s.department_id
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
        ORDER BY s.first_name
    ")->fetchAll();
    
} else {
    // For attendance table (keeping original logic)
    $enteredToday = $pdo->query("
        SELECT COUNT(DISTINCT student_id) as entered_today 
        FROM attendance 
        WHERE DATE(date) = '$today'
    ")->fetch()['entered_today'];
    
    $exitedToday = $pdo->query("
        SELECT COUNT(DISTINCT student_id) as exited_today 
        FROM attendance 
        WHERE DATE(date) = '$today' 
        AND time_out IS NOT NULL
    ")->fetch()['exitedToday'];
    
    $presentCount = $enteredToday - $exitedToday;
    
    $enteredStudents = $pdo->query("
        SELECT DISTINCT s.student_id, CONCAT(s.first_name, ' ', s.last_name) as name, d.name as department
        FROM attendance a
        JOIN students s ON s.student_id = a.student_id
        LEFT JOIN departments d ON d.id = s.department_id
        WHERE DATE(a.date) = '$today'
        ORDER BY s.first_name
    ")->fetchAll();
    
    $exitedStudents = $pdo->query("
        SELECT DISTINCT s.student_id, CONCAT(s.first_name, ' ', s.last_name) as name, d.name as department
        FROM attendance a
        JOIN students s ON s.student_id = a.student_id
        LEFT JOIN departments d ON d.id = s.department_id
        WHERE DATE(a.date) = '$today' AND a.time_out IS NOT NULL
        ORDER BY s.first_name
    ")->fetchAll();
    
    $presentStudents = $pdo->query("
        SELECT DISTINCT s.student_id, CONCAT(s.first_name, ' ', s.last_name) as name, d.name as department
        FROM attendance a
        JOIN students s ON s.student_id = a.student_id
        LEFT JOIN departments d ON d.id = s.department_id
        WHERE DATE(a.date) = '$today' AND a.time_out IS NULL
        ORDER BY s.first_name
    ")->fetchAll();
}

// Get department-wise statistics
$departmentStats = [];
$departments = $pdo->query("SELECT id, name FROM departments ORDER BY name")->fetchAll();

foreach ($departments as $dept) {
    $deptId = $dept['id'];
    $deptName = $dept['name'];
    
    // Total students in department
    $totalInDept = $pdo->query("SELECT COUNT(*) as total FROM students WHERE department_id = $deptId")->fetch()['total'];
    
    if ($useTable === 'entry_logs') {
        // Total entries from this department today
        $enteredTodayDept = $pdo->query("
            SELECT COUNT(*) as entered_today 
            FROM entry_logs el
            JOIN students s ON s.student_id = el.student_id
            WHERE DATE(el.entry_time) = '$today' AND s.department_id = $deptId AND el.entry_type = 'entry'
        ")->fetch()['entered_today'];
        
        // Total exits from this department today
        $exitedTodayDept = $pdo->query("
            SELECT COUNT(*) as exited_today 
            FROM entry_logs el
            JOIN students s ON s.student_id = el.student_id
            WHERE DATE(el.entry_time) = '$today' AND s.department_id = $deptId AND el.entry_type = 'exit'
        ")->fetch()['exited_today'];
        
        // Currently present in this department (entries - exits)
        $presentDept = $enteredTodayDept - $exitedTodayDept;
        
        // Get students who entered today from this department WITH COUNT
        $enteredStudentsDept = $pdo->query("
            SELECT 
                s.student_id, 
                CONCAT(s.first_name, ' ', s.last_name) as name,
                d.name as department,
                COUNT(el.id) as entry_count
            FROM entry_logs el
            JOIN students s ON s.student_id = el.student_id
            LEFT JOIN departments d ON d.id = s.department_id
            WHERE DATE(el.entry_time) = '$today' 
            AND s.department_id = $deptId 
            AND el.entry_type = 'entry'
            GROUP BY s.student_id, s.first_name, s.last_name, d.name
            ORDER BY s.first_name
        ")->fetchAll();
        
        // Get students who exited today from this department WITH COUNT
        $exitedStudentsDept = $pdo->query("
            SELECT 
                s.student_id, 
                CONCAT(s.first_name, ' ', s.last_name) as name,
                d.name as department,
                COUNT(el.id) as exit_count
            FROM entry_logs el
            JOIN students s ON s.student_id = el.student_id
            LEFT JOIN departments d ON d.id = s.department_id
            WHERE DATE(el.entry_time) = '$today' 
            AND s.department_id = $deptId 
            AND el.entry_type = 'exit'
            GROUP BY s.student_id, s.first_name, s.last_name, d.name
            ORDER BY s.first_name
        ")->fetchAll();
        
        // Get currently present students in this department WITH COUNTS
        $presentStudentsDept = $pdo->query("
            SELECT 
                s.student_id, 
                CONCAT(s.first_name, ' ', s.last_name) as name,
                d.name as department,
                COALESCE(entry_counts.entry_count, 0) as entry_count,
                COALESCE(exit_counts.exit_count, 0) as exit_count,
                (COALESCE(entry_counts.entry_count, 0) - COALESCE(exit_counts.exit_count, 0)) as present_status
            FROM students s
            LEFT JOIN departments d ON d.id = s.department_id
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
            WHERE s.department_id = $deptId
            AND COALESCE(entry_counts.entry_count, 0) > COALESCE(exit_counts.exit_count, 0)
            ORDER BY s.first_name
        ")->fetchAll();
        
    } else {
        // For attendance table (keeping original logic)
        $enteredTodayDept = $pdo->query("
            SELECT COUNT(DISTINCT s.student_id) as entered_today 
            FROM attendance a
            JOIN students s ON s.student_id = a.student_id
            WHERE DATE(a.date) = '$today' AND s.department_id = $deptId
        ")->fetch()['entered_today'];
        
        $exitedTodayDept = $pdo->query("
            SELECT COUNT(DISTINCT s.student_id) as exited_today 
            FROM attendance a
            JOIN students s ON s.student_id = a.student_id
            WHERE DATE(a.date) = '$today' AND s.department_id = $deptId AND a.time_out IS NOT NULL
        ")->fetch()['exited_today'];
        
        $presentDept = $enteredTodayDept - $exitedTodayDept;
        
        $enteredStudentsDept = $pdo->query("
            SELECT DISTINCT s.student_id, CONCAT(s.first_name, ' ', s.last_name) as name, d.name as department
            FROM attendance a
            JOIN students s ON s.student_id = a.student_id
            LEFT JOIN departments d ON d.id = s.department_id
            WHERE DATE(a.date) = '$today' AND s.department_id = $deptId
            ORDER BY s.first_name
        ")->fetchAll();
        
        $exitedStudentsDept = $pdo->query("
            SELECT DISTINCT s.student_id, CONCAT(s.first_name, ' ', s.last_name) as name, d.name as department
            FROM attendance a
            JOIN students s ON s.student_id = a.student_id
            LEFT JOIN departments d ON d.id = s.department_id
            WHERE DATE(a.date) = '$today' AND s.department_id = $deptId AND a.time_out IS NOT NULL
            ORDER BY s.first_name
        ")->fetchAll();
        
        $presentStudentsDept = $pdo->query("
            SELECT DISTINCT s.student_id, CONCAT(s.first_name, ' ', s.last_name) as name, d.name as department
            FROM attendance a
            JOIN students s ON s.student_id = a.student_id
            LEFT JOIN departments d ON d.id = s.department_id
            WHERE DATE(a.date) = '$today' AND s.department_id = $deptId AND a.time_out IS NULL
            ORDER BY s.first_name
        ")->fetchAll();
    }
    
    $departmentStats[] = [
        'name' => $deptName,
        'total' => $totalInDept,
        'entered' => $enteredTodayDept,
        'exited' => $exitedTodayDept,
        'present' => $presentDept,
        'entered_students' => $enteredStudentsDept,
        'exited_students' => $exitedStudentsDept,
        'present_students' => $presentStudentsDept
    ];
}

// Get recent scans for real-time updates
$recentScans = $pdo->query("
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
    WHERE DATE(el.entry_time) = '$today'
    ORDER BY el.entry_time DESC
    LIMIT 10
")->fetchAll();
?>

<div class="topbar">
    <h1>Dashboard - Real-time Attendance Monitoring</h1>
    <small style="color: #6b7280;">Using <?= strtoupper($useTable) ?> table • Updates in real-time</small>
</div>

<!-- Top Section: Statistics Cards Only -->
<div class="row" style="display: flex; gap: 30px; margin-bottom: 30px;">
    <!-- Statistics Cards Section -->
    <div style="flex: 1;">
        <div class="stats-container" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 20px; margin-bottom: 30px;">
            <!-- Entered Today -->
            <div class="stat-card" style="background: linear-gradient(135deg, #10b981, #047857); color: white; padding: 25px; border-radius: 12px; box-shadow: 0 4px 12px rgba(0,0,0,0.1); cursor: pointer;" 
                 onclick="showStudentList('Entered Today (<?= $enteredToday ?> entries)', 'entered', <?= htmlspecialchars(json_encode($enteredStudents)) ?>, 'entry_count')">
                <div style="display: flex; align-items: center; justify-content: space-between;">
                    <div>
                        <h3 style="margin: 0 0 8px 0; font-size: 14px; opacity: 0.9;">ENTERED TODAY</h3>
                        <p style="margin: 0; font-size: 32px; font-weight: bold;" id="enteredCount"><?= $enteredToday ?></p>
                        <small style="opacity: 0.8;">Total entries today</small>
                    </div>
                    <div style="background: rgba(255,255,255,0.2); padding: 12px; border-radius: 10px;">
                        <i class="fas fa-sign-in-alt" style="font-size: 24px;"></i>
                    </div>
                </div>
            </div>

            <!-- Currently Present -->
            <div class="stat-card" style="background: linear-gradient(135deg, #f59e0b, #d97706); color: white; padding: 25px; border-radius: 12px; box-shadow: 0 4px 12px rgba(0,0,0,0.1); cursor: pointer;" 
                 onclick="showStudentList('Currently Present (<?= $presentCount ?> students)', 'present', <?= htmlspecialchars(json_encode($presentStudents)) ?>, 'present_status')">
                <div style="display: flex; align-items: center; justify-content: space-between;">
                    <div>
                        <h3 style="margin: 0 0 8px 0; font-size: 14px; opacity: 0.9;">CURRENTLY PRESENT</h3>
                        <p style="margin: 0; font-size: 32px; font-weight: bold;" id="presentCount"><?= $presentCount ?></p>
                        <small style="opacity: 0.8;">Inside the Campus</small>
                    </div>
                    <div style="background: rgba(255,255,255,0.2); padding: 12px; border-radius: 10px;">
                        <i class="fas fa-user-check" style="font-size: 24px;"></i>
                    </div>
                </div>
            </div>

            <!-- Exited Today -->
            <div class="stat-card" style="background: linear-gradient(135deg, #ef4444, #dc2626); color: white; padding: 25px; border-radius: 12px; box-shadow: 0 4px 12px rgba(0,0,0,0.1); cursor: pointer;" 
                 onclick="showStudentList('Exited Today (<?= $exitedToday ?> exits)', 'exited', <?= htmlspecialchars(json_encode($exitedStudents)) ?>, 'exit_count')">
                <div style="display: flex; align-items: center; justify-content: space-between;">
                    <div>
                        <h3 style="margin: 0 0 8px 0; font-size: 14px; opacity: 0.9;">EXITED TODAY</h3>
                        <p style="margin: 0; font-size: 32px; font-weight: bold;" id="exitedCount"><?= $exitedToday ?></p>
                        <small style="opacity: 0.8;">Already left</small>
                    </div>
                    <div style="background: rgba(255,255,255,0.2); padding: 12px; border-radius: 10px;">
                        <i class="fas fa-sign-out-alt" style="font-size: 24px;"></i>
                    </div>
                </div>
            </div>

            <!-- Total Students -->
            <div class="stat-card" style="background: linear-gradient(135deg, #6366f1, #4f46e5); color: white; padding: 25px; border-radius: 12px; box-shadow: 0 4px 12px rgba(0,0,0,0.1);">
                <div style="display: flex; align-items: center; justify-content: space-between;">
                    <div>
                        <h3 style="margin: 0 0 8px 0; font-size: 14px; opacity: 0.9;">TOTAL STUDENTS</h3>
                        <p style="margin: 0; font-size: 32px; font-weight: bold;"><?= $totalStudents ?></p>
                        <small style="opacity: 0.8;">All registered students</small>
                    </div>
                    <div style="background: rgba(255,255,255,0.2); padding: 12px; border-radius: 10px;">
                        <i class="fas fa-users" style="font-size: 24px;"></i>
                    </div>
                </div>
            </div>
        </div>

        <!-- Summary Card -->
        <div class="card" style="background: linear-gradient(135deg, #6b7280, #4b5563); color: white;">
            <div style="display: flex; justify-content: space-between; align-items: center;">
                <div>
                    <h3 style="margin: 0 0 8px 0; font-size: 16px; opacity: 0.9;">TODAY'S SUMMARY</h3>
                    <p style="margin: 0; font-size: 14px; opacity: 0.8;" id="todaySummary">
                        <?= $enteredToday ?> entries • <?= $exitedToday ?> exits • <?= $presentCount ?> currently present
                    </p>
                </div>
                <div style="text-align: right;">
                    <div style="font-size: 12px; opacity: 0.8;">Last Update</div>
                    <div style="font-size: 14px; font-weight: bold;" id="lastUpdateTime">Just now</div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Bottom Section: Live Activity Feed and Department Stats -->
<div class="row" style="display: flex; gap: 30px; margin-bottom: 30px;">
    <!-- Left Side - Live Activity Feed -->
    <div class="card" style="flex: 1;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
            <h2 style="margin: 0;">Live Activity Feed</h2>
            <div style="display: flex; gap: 10px; align-items: center;">
                <span style="color: #6b7280; font-size: 12px; background: #f3f4f6; padding: 5px 10px; border-radius: 6px;">
                    <i class="fas fa-sync-alt" id="refreshIcon"></i> Auto-refresh
                </span>
            </div>
        </div>

        <!-- Real-time Scanner Status -->
        <div style="background: #f8fafc; border-radius: 12px; padding: 20px; margin-bottom: 20px; border-left: 4px solid #10b981;">
            <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 10px;">
                <div style="width: 8px; height: 8px; background: #10b981; border-radius: 50%; animation: pulse 2s infinite;"></div>
                <span style="font-weight: 600; color: #065f46;">RFID Scanner Status: <span id="scannerStatus">Active</span></span>
            </div>
            <div style="color: #6b7280; font-size: 0.9rem;">
                Real-time updates enabled • Auto-update on every scan
            </div>
        </div>

        <!-- Recent Activity Feed -->
        <div style="background: white; border-radius: 12px; padding: 20px; box-shadow: 0 2px 8px rgba(0,0,0,0.1);">
            <h3 style="margin: 0 0 15px 0; color: #374151; font-size: 1.1rem;">
                <i class="fas fa-bolt" style="margin-right: 8px; color: #f59e0b;"></i>Live Scans
            </h3>
            <div id="liveActivityFeed" style="max-height: 400px; overflow-y: auto;">
                <?php if (!empty($recentScans)): ?>
                    <?php foreach($recentScans as $scan): ?>
                        <div class="activity-item" style="display: flex; align-items: center; gap: 12px; padding: 12px; border-bottom: 1px solid #f3f4f6; animation: slideIn 0.3s ease-out;">
                            <div class="activity-avatar" style="width: 40px; height: 40px; border-radius: 8px; background: #e5e7eb; display: flex; align-items: center; justify-content: center; font-size: 14px; color: #6b7280;">
                                <?php if ($scan['photo_path']): ?>
                                    <img src="<?= $scan['photo_path'] ?>" style="width: 100%; height: 100%; border-radius: 8px; object-fit: cover;">
                                <?php else: ?>
                                    <i class="fas fa-user"></i>
                                <?php endif; ?>
                            </div>
                            <div style="flex: 1;">
                                <div style="font-weight: 600; color: #374151;"><?= htmlspecialchars($scan['name']) ?></div>
                                <div style="font-size: 0.8rem; color: #6b7280;">
                                    <?= $scan['student_id'] ?> • <?= $scan['department'] ?>
                                </div>
                            </div>
                            <div style="text-align: right;">
                                <div style="font-size: 0.8rem; font-weight: 600; color: <?= $scan['entry_type'] === 'entry' ? '#10b981' : '#ef4444' ?>;">
                                    <i class="fas <?= $scan['entry_type'] === 'entry' ? 'fa-sign-in-alt' : 'fa-sign-out-alt' ?>"></i>
                                    <?= strtoupper($scan['entry_type']) ?>
                                </div>
                                <div style="font-size: 0.8rem; color: #6b7280;"><?= $scan['scan_time'] ?></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div style="text-align: center; padding: 40px; color: #6b7280;">
                        <i class="fas fa-inbox" style="font-size: 32px; margin-bottom: 10px; display: block; color: #d1d5db;"></i>
                        <div>No activity yet</div>
                        <div style="font-size: 0.8rem; margin-top: 5px;">Scans will appear here in real-time</div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Right Side - Department-wise Statistics -->
    <div class="card" style="flex: 1;">
        <h2 style="margin: 0 0 20px 0;">Department-wise Attendance</h2>
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 15px;" id="departmentStats">
            <?php foreach($departmentStats as $dept): ?>
                <div style="background: #f8fafc; border: 1px solid #e5e7eb; border-radius: 10px; padding: 20px; transition: all 0.3s ease;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px;">
                        <h3 style="margin: 0; color: #374151; font-size: 16px; flex: 1;"><?= htmlspecialchars($dept['name']) ?></h3>
                        <span style="background: #e5e7eb; color: #6b7280; padding: 4px 8px; border-radius: 12px; font-size: 12px; font-weight: 600;">
                            Total: <?= $dept['total'] ?>
                        </span>
                    </div>
                    
                    <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 8px; margin-bottom: 15px;">
                        <div style="text-align: center; padding: 10px; background: #d1fae5; border-radius: 8px; cursor: pointer;" 
                             onclick="showStudentList('<?= htmlspecialchars($dept['name']) ?> - Entered (<?= $dept['entered'] ?> entries)', 'entered', <?= htmlspecialchars(json_encode($dept['entered_students'])) ?>, 'entry_count')">
                            <div style="font-size: 18px; font-weight: bold; color: #065f46;" class="dept-entered" data-dept="<?= htmlspecialchars($dept['name']) ?>"><?= $dept['entered'] ?></div>
                            <div style="font-size: 11px; color: #047857; font-weight: 600;">ENTERED</div>
                        </div>
                        <div style="text-align: center; padding: 10px; background: #fee2e2; border-radius: 8px; cursor: pointer;" 
                             onclick="showStudentList('<?= htmlspecialchars($dept['name']) ?> - Exited (<?= $dept['exited'] ?> exits)', 'exited', <?= htmlspecialchars(json_encode($dept['exited_students'])) ?>, 'exit_count')">
                            <div style="font-size: 18px; font-weight: bold; color: #991b1b;" class="dept-exited" data-dept="<?= htmlspecialchars($dept['name']) ?>"><?= $dept['exited'] ?></div>
                            <div style="font-size: 11px; color: #dc2626; font-weight: 600;">EXITED</div>
                        </div>
                        <div style="text-align: center; padding: 10px; background: #fef3c7; border-radius: 8px; cursor: pointer;" 
                             onclick="showStudentList('<?= htmlspecialchars($dept['name']) ?> - Present (<?= $dept['present'] ?> students)', 'present', <?= htmlspecialchars(json_encode($dept['present_students'])) ?>, 'present_status')">
                            <div style="font-size: 18px; font-weight: bold; color: #92400e;" class="dept-present" data-dept="<?= htmlspecialchars($dept['name']) ?>"><?= $dept['present'] ?></div>
                            <div style="font-size: 11px; color: #b45309; font-weight: 600;">PRESENT</div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<!-- Student List Modal -->
<div id="studentListModal" style="display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 1000; align-items: center; justify-content: center;">
    <div style="background: white; border-radius: 12px; padding: 25px; max-width: 800px; width: 90%; max-height: 80vh; overflow-y: auto;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
            <h3 id="modalTitle" style="margin: 0; color: #374151;"></h3>
            <button onclick="closeStudentList()" style="background: none; border: none; font-size: 20px; cursor: pointer; color: #6b7280;">&times;</button>
        </div>
        <div id="studentListContent">
            <!-- Student list will be populated here -->
        </div>
    </div>
</div>

<style>
    .status-badge {
        padding: 6px 12px;
        border-radius: 20px;
        font-size: 12px;
        font-weight: 600;
        display: inline-flex;
        align-items: center;
        gap: 5px;
    }
    
    .status-present {
        background: #dcfce7;
        color: #166534;
        border: 1px solid #bbf7d0;
    }
    
    .status-left {
        background: #fee2e2;
        color: #991b1b;
        border: 1px solid #fecaca;
    }
    
    .stat-card {
        transition: transform 0.2s ease, box-shadow 0.2s ease;
    }
    
    .stat-card:hover {
        transform: translateY(-3px);
        box-shadow: 0 8px 25px rgba(0,0,0,0.15);
    }
    
    .card {
        background: white;
        border-radius: 12px;
        padding: 25px;
        box-shadow: 0 1px 3px rgba(0,0,0,0.1);
        margin-bottom: 20px;
    }
    
    .topbar {
        background: white;
        padding: 20px;
        border-radius: 12px;
        margin-bottom: 20px;
        box-shadow: 0 1px 3px rgba(0,0,0,0.1);
    }
    
    .topbar h1 {
        margin: 0;
        color: #1f2937;
        font-size: 24px;
        font-weight: 700;
    }
    
    .student-list-item {
        padding: 12px 15px;
        border-bottom: 1px solid #e5e7eb;
        display: flex;
        align-items: center;
        gap: 12px;
    }
    
    .student-list-item:last-child {
        border-bottom: none;
    }
    
    .student-list-item:hover {
        background: #f8fafc;
    }
    
    .student-avatar {
        width: 40px;
        height: 40px;
        border-radius: 50%;
        background: #e5e7eb;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 14px;
        color: #6b7280;
    }
    
    .student-info {
        flex: 1;
    }
    
    .student-name {
        font-weight: 600;
        color: #374151;
    }
    
    .student-id {
        font-size: 12px;
        color: #6b7280;
    }
    
    .student-department {
        font-size: 11px;
        color: #9ca3af;
        margin-top: 2px;
    }
    
    .activity-item {
        transition: all 0.3s ease;
    }
    
    .activity-item:hover {
        background: #f8fafc;
        transform: translateX(5px);
    }
    
    .new-scan {
        background: #f0fdf4 !important;
        border-left: 4px solid #10b981;
        animation: highlight 2s ease;
    }
    
    @keyframes pulse {
        0% { transform: scale(0.95); opacity: 1; }
        50% { transform: scale(1.1); opacity: 0.7; }
        100% { transform: scale(0.95); opacity: 1; }
    }
    
    @keyframes slideIn {
        from { opacity: 0; transform: translateY(-10px); }
        to { opacity: 1; transform: translateY(0); }
    }
    
    @keyframes highlight {
        0% { background: #f0fdf4; }
        100% { background: transparent; }
    }
    
    @keyframes spin {
        0% { transform: rotate(0deg); }
        100% { transform: rotate(360deg); }
    }
</style>

<script>
// ========== STUDENT-SPECIFIC 5-SECOND COOLDOWN ==========
let studentCooldowns = {}; // Store cooldowns for multiple students
const COOLDOWN_DURATION = 5000; // 5 seconds

// Start cooldown for specific student
function startStudentCooldown(studentId, studentName) {
    // Store the cooldown end time
    studentCooldowns[studentId] = Date.now() + COOLDOWN_DURATION;
    
    const scannerStatus = document.getElementById('scannerStatus');
    
    scannerStatus.innerHTML = '<span style="color: #f59e0b;">' + studentName + ' on 5s cooldown</span>';
    
    // Show countdown timer
    let secondsLeft = 5;
    const countdownInterval = setInterval(() => {
        secondsLeft--;
        
        if (secondsLeft <= 0) {
            clearInterval(countdownInterval);
            delete studentCooldowns[studentId];
            
            if (Object.keys(studentCooldowns).length === 0) {
                scannerStatus.innerHTML = 'Active';
            }
        }
    }, 1000);
}

// Check if student is on cooldown
function isStudentOnCooldown(studentId) {
    if (!studentCooldowns[studentId]) return false;
    
    if (Date.now() > studentCooldowns[studentId]) {
        delete studentCooldowns[studentId];
        return false;
    }
    
    return true;
}

// Start RFID cooldown (for unknown RFID cards)
function startRFIDCooldown(rfidNumber) {
    // Use RFID number as the key for unknown cards
    studentCooldowns[rfidNumber] = Date.now() + COOLDOWN_DURATION;
    
    const scannerStatus = document.getElementById('scannerStatus');
    
    scannerStatus.innerHTML = '<span style="color: #f59e0b;">Unknown RFID on 5s cooldown</span>';
    
    // Show countdown timer
    let secondsLeft = 5;
    const countdownInterval = setInterval(() => {
        secondsLeft--;
        
        if (secondsLeft <= 0) {
            clearInterval(countdownInterval);
            delete studentCooldowns[rfidNumber];
            
            if (Object.keys(studentCooldowns).length === 0) {
                scannerStatus.innerHTML = 'Active';
            }
        }
    }, 1000);
}

// Check if RFID is on cooldown
function isRFIDOnCooldown(rfidNumber) {
    if (!studentCooldowns[rfidNumber]) return false;
    
    if (Date.now() > studentCooldowns[rfidNumber]) {
        delete studentCooldowns[rfidNumber];
        return false;
    }
    
    return true;
}
// ========== END COOLDOWN ==========

// Store current student lists in memory WITH COUNTS
let enteredStudentsList = <?= json_encode($enteredStudents) ?>;
let presentStudentsList = <?= json_encode($presentStudents) ?>;
let exitedStudentsList = <?= json_encode($exitedStudents) ?>;

// Function to update student lists in memory WITH COUNTS
function updateStudentLists(rfidData) {
    const studentInfo = {
        student_id: rfidData.student_id,
        name: rfidData.student_name,
        department: rfidData.department,
        entry_count: 0,
        exit_count: 0
    };
    
    // Find existing student in lists
    let foundInEntered = false;
    let foundInPresent = false;
    let foundInExited = false;
    
    // Update entered students list
    enteredStudentsList.forEach((student, index) => {
        if (student.student_id === rfidData.student_id) {
            if (rfidData.entry_type === 'entry') {
                student.entry_count = (student.entry_count || 0) + 1;
            }
            foundInEntered = true;
        }
    });
    
    // If not found in entered list and it's an entry, add it
    if (!foundInEntered && rfidData.entry_type === 'entry') {
        studentInfo.entry_count = 1;
        enteredStudentsList.push(studentInfo);
    }
    
    // Update exited students list
    exitedStudentsList.forEach((student, index) => {
        if (student.student_id === rfidData.student_id) {
            if (rfidData.entry_type === 'exit') {
                student.exit_count = (student.exit_count || 0) + 1;
            }
            foundInExited = true;
        }
    });
    
    // If not found in exited list and it's an exit, add it
    if (!foundInExited && rfidData.entry_type === 'exit') {
        studentInfo.exit_count = 1;
        exitedStudentsList.push(studentInfo);
    }
    
    // Update present students list
    if (rfidData.entry_type === 'entry') {
        // Add to present list
        foundInPresent = false;
        presentStudentsList.forEach((student, index) => {
            if (student.student_id === rfidData.student_id) {
                student.entry_count = (student.entry_count || 0) + 1;
                foundInPresent = true;
            }
        });
        
        if (!foundInPresent) {
            studentInfo.entry_count = 1;
            studentInfo.exit_count = 0;
            studentInfo.present_status = 1;
            presentStudentsList.push(studentInfo);
        }
    } else if (rfidData.entry_type === 'exit') {
        // Remove from present list
        presentStudentsList = presentStudentsList.filter(s => {
            if (s.student_id === rfidData.student_id) {
                s.exit_count = (s.exit_count || 0) + 1;
                // If entry_count <= exit_count, remove from present list
                return (s.entry_count || 0) > (s.exit_count || 0);
            }
            return true;
        });
    }
}

// Function to update statistics in real-time
function updateStatistics(rfidData) {
    const enteredCount = document.getElementById('enteredCount');
    const presentCount = document.getElementById('presentCount');
    const exitedCount = document.getElementById('exitedCount');
    
    if (rfidData.entry_type === 'entry') {
        // Increment entered count
        let currentEntered = parseInt(enteredCount.textContent) || 0;
        enteredCount.textContent = currentEntered + 1;
        
        // Increment present count
        let currentPresent = parseInt(presentCount.textContent) || 0;
        presentCount.textContent = currentPresent + 1;
        
        // Pulse animation for entered count
        enteredCount.style.animation = 'pulse 0.5s ease';
        presentCount.style.animation = 'pulse 0.5s ease';
        
        // Update today's summary
        updateTodaySummary();
        
        // Update department stats if available
        updateDepartmentStats(rfidData.department, 'entered', 'present');
        
    } else if (rfidData.entry_type === 'exit') {
        // Increment exited count
        let currentExited = parseInt(exitedCount.textContent) || 0;
        exitedCount.textContent = currentExited + 1;
        
        // Decrement present count
        let currentPresent = parseInt(presentCount.textContent) || 0;
        if (currentPresent > 0) {
            presentCount.textContent = currentPresent - 1;
        }
        
        // Pulse animation for exited count
        exitedCount.style.animation = 'pulse 0.5s ease';
        presentCount.style.animation = 'pulse 0.5s ease';
        
        // Update today's summary
        updateTodaySummary();
        
        // Update department stats if available
        updateDepartmentStats(rfidData.department, 'exited', 'present');
    }
    
    // Remove animation after completion
    setTimeout(() => {
        enteredCount.style.animation = '';
        presentCount.style.animation = '';
        exitedCount.style.animation = '';
    }, 500);
    
    // Update last update time
    const now = new Date();
    const timeString = now.toLocaleTimeString([], {hour: '2-digit', minute:'2-digit', second:'2-digit'});
    document.getElementById('lastUpdateTime').textContent = timeString;
}

// Function to update today's summary
function updateTodaySummary() {
    const enteredCount = parseInt(document.getElementById('enteredCount').textContent) || 0;
    const exitedCount = parseInt(document.getElementById('exitedCount').textContent) || 0;
    const presentCount = parseInt(document.getElementById('presentCount').textContent) || 0;
    
    document.getElementById('todaySummary').textContent = 
        `${enteredCount} entries • ${exitedCount} exits • ${presentCount} currently present`;
}

// Function to update department statistics
function updateDepartmentStats(deptName, type, presentType) {
    // Find department elements
    const deptElements = document.querySelectorAll('#departmentStats > div');
    
    deptElements.forEach(deptEl => {
        const deptTitle = deptEl.querySelector('h3').textContent;
        
        if (deptTitle === deptName) {
            // Update entered count
            if (type === 'entered') {
                const enteredEl = deptEl.querySelector('.dept-entered');
                let current = parseInt(enteredEl.textContent) || 0;
                enteredEl.textContent = current + 1;
            }
            
            // Update exited count
            if (type === 'exited') {
                const exitedEl = deptEl.querySelector('.dept-exited');
                let current = parseInt(exitedEl.textContent) || 0;
                exitedEl.textContent = current + 1;
            }
            
            // Update present count
            const presentEl = deptEl.querySelector('.dept-present');
            let currentPresent = parseInt(presentEl.textContent) || 0;
            
            if (type === 'entered') {
                presentEl.textContent = currentPresent + 1;
            } else if (type === 'exited' && currentPresent > 0) {
                presentEl.textContent = currentPresent - 1;
            }
            
            // Add pulse animation
            presentEl.style.animation = 'pulse 0.5s ease';
            setTimeout(() => {
                presentEl.style.animation = '';
            }, 500);
        }
    });
}

// Function to add new scan to activity feed
function addNewScanToFeed(scan) {
    const feed = document.getElementById('liveActivityFeed');
    const activityItem = document.createElement('div');
    
    activityItem.className = 'activity-item new-scan';
    activityItem.innerHTML = `
        <div class="activity-avatar" style="width: 40px; height: 40px; border-radius: 8px; background: #e5e7eb; display: flex; align-items: center; justify-content: center; font-size: 14px; color: #6b7280;">
            ${scan.photo_path ? 
                `<img src="${scan.photo_path}" style="width: 100%; height: 100%; border-radius: 8px; object-fit: cover;">` : 
                `<i class="fas fa-user"></i>`
            }
        </div>
        <div style="flex: 1;">
            <div style="font-weight: 600; color: #374151;">${scan.name}</div>
            <div style="font-size: 0.8rem; color: #6b7280;">
                ${scan.student_id} • ${scan.department}
            </div>
        </div>
        <div style="text-align: right;">
            <div style="font-size: 0.8rem; font-weight: 600; color: ${scan.entry_type === 'entry' ? '#10b981' : '#ef4444'};">
                <i class="fas ${scan.entry_type === 'entry' ? 'fa-sign-in-alt' : 'fa-sign-out-alt'}"></i>
                ${scan.entry_type.toUpperCase()}
            </div>
            <div style="font-size: 0.8rem; color: #6b7280;">${scan.scan_time}</div>
        </div>
    `;
    
    // Add to top of feed
    if (feed.firstChild) {
        feed.insertBefore(activityItem, feed.firstChild);
    } else {
        feed.appendChild(activityItem);
    }
    
    // Remove highlight after animation
    setTimeout(() => {
        activityItem.classList.remove('new-scan');
    }, 2000);
    
    // Limit feed to 20 items
    if (feed.children.length > 20) {
        feed.removeChild(feed.lastChild);
    }
}

// RFID Scanner Functionality
document.addEventListener('DOMContentLoaded', function() {
    const rfidScanner = document.getElementById('rfidScanner');
    const scanStatus = document.getElementById('scanStatus');
    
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
        // Check if this RFID is already on cooldown
        if (isRFIDOnCooldown(rfidNumber)) {
            scanStatus.innerHTML = `
                <div style="background: #fef3c7; color: #92400e; padding: 15px; border-radius: 10px; margin: 10px 0; text-align: center;">
                    <i class="fas fa-clock"></i>
                    <strong>UNKNOWN RFID ON COOLDOWN</strong><br>
                    RFID: ${rfidNumber} - Please wait 5 seconds
                </div>
            `;
            return;
        }
        
        // Show scanning animation
        scanStatus.innerHTML = `
            <div style="background: #dbeafe; color: #1e40af; padding: 15px; border-radius: 10px; margin: 10px 0; text-align: center;">
                <i class="fas fa-sync fa-spin" style="margin-right: 8px;"></i>
                Scanning RFID: <strong>${rfidNumber}</strong>...
            </div>
        `;
        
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
                // Check if this student is on cooldown
                if (isStudentOnCooldown(data.student_id)) {
                    // Student is on cooldown
                    scanStatus.innerHTML = `
                        <div style="background: #fef3c7; color: #92400e; padding: 15px; border-radius: 10px; margin: 10px 0; text-align: center;">
                            <i class="fas fa-clock"></i>
                            <strong>STUDENT ON 5-SECOND COOLDOWN</strong><br>
                            ${data.student_name} - Please wait 5 seconds before scanning again
                        </div>
                    `;
                    return;
                }
                
                // Start 5-second cooldown for THIS student only
                startStudentCooldown(data.student_id, data.student_name);
                
                // Update student lists in memory WITH COUNTS
                updateStudentLists(data);
                
                // Show success message
                if (data.entry_type === 'entry') {
                    scanStatus.innerHTML = `
                        <div style="background: #d1fae5; color: #065f46; padding: 15px; border-radius: 10px; margin: 10px 0; text-align: center;">
                            <i class="fas fa-check-circle"></i>
                            <strong>ENTRY RECORDED SUCCESSFULLY!</strong><br>
                            ${data.student_name} - Other students can scan immediately
                        </div>
                    `;
                } else {
                    scanStatus.innerHTML = `
                        <div style="background: #fef3c7; color: #92400e; padding: 15px; border-radius: 10px; margin: 10px 0; text-align: center;">
                            <i class="fas fa-sign-out-alt"></i>
                            <strong>EXIT RECORDED SUCCESSFULLY!</strong><br>
                            ${data.student_name} - Other students can scan immediately
                        </div>
                    `;
                }
                
                // Add to recent activity feed
                addNewScanToFeed({
                    name: data.student_name,
                    student_id: data.student_id,
                    department: data.department,
                    entry_type: data.entry_type,
                    scan_time: data.timestamp,
                    photo_path: data.photo_path
                });
                
                // Update statistics in real-time
                updateStatistics(data);
                
            } else {
                // Check if it's a cooldown error
                if (data.message && data.message.includes('wait 5 seconds')) {
                    // Server-side cooldown detected
                    scanStatus.innerHTML = `
                        <div style="background: #fef3c7; color: #92400e; padding: 15px; border-radius: 10px; margin: 10px 0; text-align: center;">
                            <i class="fas fa-clock"></i>
                            <strong>STUDENT ON COOLDOWN</strong><br>
                            ${data.message}
                        </div>
                    `;
                    
                    // Start client-side cooldown using RFID number
                    startRFIDCooldown(rfidNumber);
                } else {
                    // Unknown RFID card
                    scanStatus.innerHTML = `
                        <div style="background: #fef3c7; color: #92400e; padding: 15px; border-radius: 10px; margin: 10px 0; text-align: center;">
                            <i class="fas fa-exclamation-triangle"></i>
                            <strong>UNKNOWN RFID CARD</strong><br>
                            Number: ${rfidNumber}<br>
                            Please register this card first
                        </div>
                    `;
                    
                    // Start 5-second cooldown for this unknown RFID
                    startRFIDCooldown(rfidNumber);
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
        });
    }
});

// Student list modal functions WITH COUNT DISPLAY
function showStudentList(title, type, students, countField = null) {
    const modal = document.getElementById('studentListModal');
    const modalTitle = document.getElementById('modalTitle');
    const content = document.getElementById('studentListContent');
    
    modalTitle.textContent = title;
    
    let studentList = students;
    
    // If no students provided, use the in-memory list
    if (!students || students.length === 0) {
        if (type === 'entered') {
            studentList = enteredStudentsList;
        } else if (type === 'present') {
            studentList = presentStudentsList;
        } else if (type === 'exited') {
            studentList = exitedStudentsList;
        }
    }
    
    if (studentList && studentList.length > 0) {
        let html = `
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px; padding-bottom: 10px; border-bottom: 2px solid #e5e7eb;">
                <div style="font-weight: 600; color: #374151;">Total: ${studentList.length} students</div>
                <div style="font-size: 12px; color: #6b7280;">
                    <i class="fas fa-info-circle"></i> Updated in real-time
                </div>
            </div>
        `;
        
        // Sort students by name
        studentList.sort((a, b) => a.name.localeCompare(b.name));
        
        studentList.forEach(student => {
            // Create count badge based on type
            let countBadge = '';
            if (type === 'entered' && student.entry_count) {
                countBadge = `<span style="background: #d1fae5; color: #065f46; padding: 4px 8px; border-radius: 12px; font-size: 11px; font-weight: 600; margin-left: 8px;">
                    ${student.entry_count} ${student.entry_count === 1 ? 'entry' : 'entries'}
                </span>`;
            } else if (type === 'exited' && student.exit_count) {
                countBadge = `<span style="background: #fee2e2; color: #991b1b; padding: 4px 8px; border-radius: 12px; font-size: 11px; font-weight: 600; margin-left: 8px;">
                    ${student.exit_count} ${student.exit_count === 1 ? 'exit' : 'exits'}
                </span>`;
            } else if (type === 'present') {
                let entryCount = student.entry_count || 0;
                let exitCount = student.exit_count || 0;
                let presentStatus = student.present_status || (entryCount - exitCount);
                countBadge = `<span style="background: #fef3c7; color: #92400e; padding: 4px 8px; border-radius: 12px; font-size: 11px; font-weight: 600; margin-left: 8px;">
                    Entries: ${entryCount} • Exits: ${exitCount}
                </span>`;
            }
            
            html += `
                <div class="student-list-item">
                    <div class="student-avatar">
                        <i class="fas fa-user"></i>
                    </div>
                    <div class="student-info">
                        <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                            <div class="student-name">${student.name}</div>
                            ${countBadge}
                        </div>
                        <div class="student-id">ID: ${student.student_id}</div>
                        ${student.department ? `<div class="student-department">${student.department}</div>` : ''}
                    </div>
                </div>
            `;
        });
        content.innerHTML = html;
    } else {
        content.innerHTML = `
            <div style="text-align: center; padding: 40px; color: #6b7280;">
                <i class="fas fa-inbox" style="font-size: 48px; margin-bottom: 15px; display: block; color: #d1d5db;"></i>
                <h4 style="margin: 0 0 10px 0; color: #6b7280;">No Students Found</h4>
                <p style="margin: 0; color: #9ca3af;">No students found in this category.</p>
            </div>
        `;
    }
    
    modal.style.display = 'flex';
}

function closeStudentList() {
    document.getElementById('studentListModal').style.display = 'none';
}

// Close modal when clicking outside
document.getElementById('studentListModal').addEventListener('click', function(e) {
    if (e.target === this) {
        closeStudentList();
    }
});

// Initialize last update time
document.addEventListener('DOMContentLoaded', function() {
    const now = new Date();
    const timeString = now.toLocaleTimeString([], {hour: '2-digit', minute:'2-digit', second:'2-digit'});
    document.getElementById('lastUpdateTime').textContent = timeString;
});
</script>

<?php include 'admin_layout_end.php'; ?>