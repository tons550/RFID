<?php 
// Handle CSV export first, before any output
if (isset($_GET['export']) && $_GET['export']=='csv') {
    require 'db.php';
    
    $from = $_GET['from'] ?? date('Y-m-01');
    $to   = $_GET['to']   ?? date('Y-m-d');
    $dept_filter = $_GET['department'] ?? '';
    $log_type = $_GET['log_type'] ?? 'all';
    
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename=attendance_logs_'.$from.'_'.$to.'.csv');
    $out = fopen('php://output','w');
    
    // Check which table to use
    $tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
    $useTable = in_array('entry_logs', $tables) ? 'entry_logs' : 'attendance';
    
    if ($useTable === 'entry_logs') {
        // REMOVED 'ID' from header
        fputcsv($out, ['Student ID','Name','Department','Course','Date','Time','Log Type','RFID UID']);
        
        $sql = "
            SELECT s.student_id,
                   CONCAT(s.last_name, ', ', s.first_name) AS name,
                   d.name AS department, s.course,
                   DATE_FORMAT(el.entry_time, '%m/%d/%Y') as date,  -- Changed to MM/DD/YYYY format
                   TIME(el.entry_time) as time,
                   UPPER(el.entry_type) as log_type,
                   el.rfid_uid
            FROM entry_logs el
            JOIN students s ON s.student_id = el.student_id
            LEFT JOIN departments d ON d.id = s.department_id
            WHERE DATE(el.entry_time) BETWEEN ? AND ?
        ";
        
        $params = [$from, $to];
        
        if (!empty($dept_filter)) {
            $sql .= " AND s.department_id = ?";
            $params[] = $dept_filter;
        }
        
        if ($log_type !== 'all') {
            $sql .= " AND el.entry_type = ?";
            $params[] = $log_type;
        }
        
        $sql .= " ORDER BY el.entry_time DESC";
        
    } else {
        // REMOVED 'ID' from header
        fputcsv($out, ['Student ID','Name','Department','Course','Date','Time In','Time Out','Status','Duration']);
        
        $sql = "
            SELECT s.student_id,
                   CONCAT(s.last_name, ', ', s.first_name) AS name,
                   d.name AS department, s.course,
                   DATE_FORMAT(a.date, '%m/%d/%Y') as date,  -- Changed to MM/DD/YYYY format
                   a.time_in,
                   a.time_out,
                   a.status,
                   TIMEDIFF(a.time_out, a.time_in) as duration
            FROM attendance a
            JOIN students s ON s.student_id = a.student_id
            LEFT JOIN departments d ON d.id = s.department_id
            WHERE a.date BETWEEN ? AND ?
        ";
        
        $params = [$from, $to];
        
        if (!empty($dept_filter)) {
            $sql .= " AND s.department_id = ?";
            $params[] = $dept_filter;
        }
        
        $sql .= " ORDER BY a.date DESC, a.time_in DESC";
    }
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    
    // Fetch data and remove the ID column (which is now the first column)
    while($r = $stmt->fetch(PDO::FETCH_ASSOC)){ 
        // Remove the 'id' key from the array if it exists
        if (isset($r['id'])) {
            unset($r['id']);
        }
        fputcsv($out, $r); 
    }
    fclose($out);
    exit;
}

// Normal page display
$active='rep'; 
include 'admin_layout_start.php'; 
require 'db.php';

$from = $_GET['from'] ?? date('Y-m-01');
$to   = $_GET['to']   ?? date('Y-m-d');
$dept_filter = $_GET['department'] ?? '';
$log_type = $_GET['log_type'] ?? 'all';

// Check which table to use
$tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
$useTable = in_array('entry_logs', $tables) ? 'entry_logs' : 'attendance';

// Get department statistics
$dept_stats = $pdo->prepare("
    SELECT d.id, d.name, 
           COUNT(el.id) AS total_logs,
           SUM(CASE WHEN el.entry_type = 'entry' THEN 1 ELSE 0 END) as total_entries,
           SUM(CASE WHEN el.entry_type = 'exit' THEN 1 ELSE 0 END) as total_exits
    FROM departments d
    LEFT JOIN students s ON s.department_id = d.id
    LEFT JOIN entry_logs el ON el.student_id = s.student_id 
                          AND DATE(el.entry_time) BETWEEN ? AND ?
    GROUP BY d.id, d.name
    ORDER BY d.name
");
$dept_stats->execute([$from, $to]);
$department_stats = $dept_stats->fetchAll();

// Get all departments for filter dropdown
$departments = $pdo->query("SELECT * FROM departments ORDER BY name")->fetchAll();

// ENHANCED: Get hourly distribution data
$hourly_sql = "
    SELECT HOUR(el.entry_time) as hour,
           d.name as department,
           COUNT(el.id) as count
    FROM entry_logs el
    JOIN students s ON s.student_id = el.student_id
    LEFT JOIN departments d ON d.id = s.department_id
    WHERE DATE(el.entry_time) BETWEEN ? AND ?
    " . (!empty($dept_filter) ? " AND s.department_id = ?" : "") . "
    GROUP BY HOUR(el.entry_time), d.name
    ORDER BY HOUR(el.entry_time)
";

$hourly_params = [$from, $to];
if (!empty($dept_filter)) {
    $hourly_params[] = $dept_filter;
}

$hourly_stmt = $pdo->prepare($hourly_sql);
$hourly_stmt->execute($hourly_params);
$hourly_data = $hourly_stmt->fetchAll();

// ENHANCED: Get day of week data
$day_of_week_sql = "
    SELECT DAYNAME(el.entry_time) as day_name,
           DAYOFWEEK(el.entry_time) as day_num,
           d.name as department,
           COUNT(el.id) as count
    FROM entry_logs el
    JOIN students s ON s.student_id = el.student_id
    LEFT JOIN departments d ON d.id = s.department_id
    WHERE DATE(el.entry_time) BETWEEN ? AND ?
    " . (!empty($dept_filter) ? " AND s.department_id = ?" : "") . "
    GROUP BY DAYOFWEEK(el.entry_time), d.name
    ORDER BY DAYOFWEEK(el.entry_time)
";

$dow_params = [$from, $to];
if (!empty($dept_filter)) {
    $dow_params[] = $dept_filter;
}

$dow_stmt = $pdo->prepare($day_of_week_sql);
$dow_stmt->execute($dow_params);
$dow_data = $dow_stmt->fetchAll();

// Get daily attendance data for charts
$daily_sql = "
    SELECT DATE(el.entry_time) as date,
           d.name as department,
           COUNT(el.id) as count
    FROM entry_logs el
    JOIN students s ON s.student_id = el.student_id
    LEFT JOIN departments d ON d.id = s.department_id
    WHERE DATE(el.entry_time) BETWEEN ? AND ?
    " . (!empty($dept_filter) ? " AND s.department_id = ?" : "") . "
    GROUP BY DATE(el.entry_time), d.name
    ORDER BY DATE(el.entry_time)
";

$daily_params = [$from, $to];
if (!empty($dept_filter)) {
    $daily_params[] = $dept_filter;
}

$daily_stmt = $pdo->prepare($daily_sql);
$daily_stmt->execute($daily_params);
$daily_data = $daily_stmt->fetchAll();

// Get monthly attendance data for charts
$monthly_sql = "
    SELECT DATE_FORMAT(el.entry_time, '%Y-%m') as month,
           d.name as department,
           COUNT(el.id) as count
    FROM entry_logs el
    JOIN students s ON s.student_id = el.student_id
    LEFT JOIN departments d ON d.id = s.department_id
    WHERE DATE(el.entry_time) BETWEEN ? AND ?
    " . (!empty($dept_filter) ? " AND s.department_id = ?" : "") . "
    GROUP BY DATE_FORMAT(el.entry_time, '%Y-%m'), d.name
    ORDER BY DATE_FORMAT(el.entry_time, '%Y-%m')
";

$monthly_params = [$from, $to];
if (!empty($dept_filter)) {
    $monthly_params[] = $dept_filter;
}

$monthly_stmt = $pdo->prepare($monthly_sql);
$monthly_stmt->execute($monthly_params);
$monthly_data = $monthly_stmt->fetchAll();

// Process data for charts
$daily_chart_data = [];
$monthly_chart_data = [];
$hourly_chart_data = [];
$dow_chart_data = [];
$departments_list = [];

// Get unique dates for daily chart
$dates = [];
$current_date = new DateTime($from);
$end_date = new DateTime($to);
while ($current_date <= $end_date) {
    $dates[] = $current_date->format('Y-m-d');
    $current_date->modify('+1 day');
}

// Get unique months for monthly chart
$months = [];
$current_month = new DateTime($from);
$end_month = new DateTime($to);
while ($current_month <= $end_month) {
    $months[] = $current_month->format('Y-m');
    $current_month->modify('+1 month');
}

// Hours 0-23
$hours = range(0, 23);

// Days of week
$days_of_week = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

// Initialize chart data structures
foreach ($departments as $dept) {
    $departments_list[] = $dept['name'];
    
    // Initialize daily data
    $daily_chart_data[$dept['name']] = array_fill_keys($dates, 0);
    
    // Initialize monthly data
    $monthly_chart_data[$dept['name']] = array_fill_keys($months, 0);
    
    // Initialize hourly data
    $hourly_chart_data[$dept['name']] = array_fill_keys($hours, 0);
    
    // Initialize day of week data
    $dow_chart_data[$dept['name']] = array_fill_keys($days_of_week, 0);
}

// Fill daily chart data
foreach ($daily_data as $row) {
    if (isset($daily_chart_data[$row['department']][$row['date']])) {
        $daily_chart_data[$row['department']][$row['date']] = (int)$row['count'];
    }
}

// Fill monthly chart data
foreach ($monthly_data as $row) {
    if (isset($monthly_chart_data[$row['department']][$row['month']])) {
        $monthly_chart_data[$row['department']][$row['month']] = (int)$row['count'];
    }
}

// Fill hourly chart data
foreach ($hourly_data as $row) {
    if (isset($hourly_chart_data[$row['department']][$row['hour']])) {
        $hourly_chart_data[$row['department']][$row['hour']] = (int)$row['count'];
    }
}

// Fill day of week chart data
foreach ($dow_data as $row) {
    if (isset($dow_chart_data[$row['department']][$row['day_name']])) {
        $dow_chart_data[$row['department']][$row['day_name']] = (int)$row['count'];
    }
}

// Define department colors - EXACTLY AS REQUESTED
$department_colors = [
    'COINS' => '#FF69B4', // Pink
    'CIT' => '#32CD32',   // Green
    'CAS' => '#FFD700',   // Yellow
    'COENG' => '#DC143C', // Red
    'COED' => '#4169E1'   // Blue
];

// Also support full names if they exist
$department_colors['College of Nursing and Health Sciences'] = '#FF69B4'; // Pink
$department_colors['College of Industrial Technology'] = '#32CD32';      // Green
$department_colors['College of Arts and Sciences'] = '#FFD700';          // Yellow
$department_colors['College of Engineering'] = '#DC143C';                // Red
$department_colors['College of Education'] = '#4169E1';                  // Blue

// Assign default colors for other departments
$color_palette = [
    '#1E90FF', '#9370DB', '#FF6347', '#20B2AA', '#FF7F50',
    '#9ACD32', '#40E0D0', '#FF1493', '#00BFFF', '#DDA0DD',
    '#5F9EA0', '#FFA07A', '#7FFF00', '#6495ED', '#FFDAB9'
];

$color_index = 0;
foreach ($departments as $dept) {
    // Check for both short and long names
    $found = false;
    foreach (array_keys($department_colors) as $key) {
        if (stripos($dept['name'], $key) !== false) {
            $department_colors[$dept['name']] = $department_colors[$key];
            $found = true;
            break;
        }
    }
    
    if (!$found && !isset($department_colors[$dept['name']])) {
        $department_colors[$dept['name']] = $color_palette[$color_index % count($color_palette)];
        $color_index++;
    }
}

// ENHANCED: Calculate top performing departments BASED ON FILTER
$top_departments = [];
foreach ($departments as $dept) {
    $total_logs = 0;
    foreach ($dates as $date) {
        if (isset($daily_chart_data[$dept['name']][$date])) {
            $total_logs += $daily_chart_data[$dept['name']][$date];
        }
    }
    if ($total_logs > 0) {
        $top_departments[] = [
            'name' => $dept['name'],
            'total_logs' => $total_logs,
            'color' => $department_colors[$dept['name']] ?? $color_palette[0]
        ];
    }
}

// Sort by total logs descending
usort($top_departments, function($a, $b) {
    return $b['total_logs'] - $a['total_logs'];
});

// ENHANCED: Calculate peak hours BASED ON FILTER
$peak_hours = [];
for ($hour = 0; $hour < 24; $hour++) {
    $total = 0;
    foreach ($departments as $dept) {
        $total += $hourly_chart_data[$dept['name']][$hour] ?? 0;
    }
    $peak_hours[$hour] = $total;
}
arsort($peak_hours);
$top_peak_hours = array_slice($peak_hours, 0, 3, true);

// Calculate FILTERED totals for stats
$total_entries_count = 0;
foreach ($daily_data as $row) {
    $total_entries_count += $row['count'];
}

// Get FILTERED total entries (entry type only)
$entry_type_condition = '';
if ($log_type === 'entry') {
    $entry_type_condition = "AND entry_type = 'entry'";
} elseif ($log_type === 'exit') {
    $entry_type_condition = "AND entry_type = 'exit'";
}

$total_entry_type_count_sql = "
    SELECT COUNT(*) as count 
    FROM entry_logs el
    JOIN students s ON s.student_id = el.student_id
    WHERE DATE(el.entry_time) BETWEEN ? AND ?
    AND entry_type = 'entry'
    " . (!empty($dept_filter) ? " AND s.department_id = ?" : "");

$entry_type_params = [$from, $to];
if (!empty($dept_filter)) {
    $entry_type_params[] = $dept_filter;
}

$total_entry_type_count_stmt = $pdo->prepare($total_entry_type_count_sql);
$total_entry_type_count_stmt->execute($entry_type_params);
$total_entry_type_count = $total_entry_type_count_stmt->fetchColumn();

// Get FILTERED total exits
$total_exits_count_sql = "
    SELECT COUNT(*) as count 
    FROM entry_logs el
    JOIN students s ON s.student_id = el.student_id
    WHERE DATE(el.entry_time) BETWEEN ? AND ?
    AND entry_type = 'exit'
    " . (!empty($dept_filter) ? " AND s.department_id = ?" : "");

$exits_params = [$from, $to];
if (!empty($dept_filter)) {
    $exits_params[] = $dept_filter;
}

$total_exits_count_stmt = $pdo->prepare($total_exits_count_sql);
$total_exits_count_stmt->execute($exits_params);
$total_exits_count = $total_exits_count_stmt->fetchColumn();

// Calculate avg daily logs BASED ON FILTER
$avg_daily_logs = $total_entries_count > 0 ? round($total_entries_count / count($dates), 1) : 0;

// ENHANCED: Get FILTERED unique student count
$unique_students_sql = "
    SELECT COUNT(DISTINCT el.student_id) as unique_students 
    FROM entry_logs el
    JOIN students s ON s.student_id = el.student_id
    WHERE DATE(el.entry_time) BETWEEN ? AND ?
    " . (!empty($dept_filter) ? " AND s.department_id = ?" : "");

$unique_params = [$from, $to];
if (!empty($dept_filter)) {
    $unique_params[] = $dept_filter;
}

$unique_students_stmt = $pdo->prepare($unique_students_sql);
$unique_students_stmt->execute($unique_params);
$unique_students = $unique_students_stmt->fetchColumn();

// Calculate percentage change vs last period (simplified calculation)
$last_from = date('Y-m-d', strtotime($from . ' -' . count($dates) . ' days'));
$last_to = date('Y-m-d', strtotime($from . ' -1 day'));

$last_period_sql = "
    SELECT COUNT(*) as count 
    FROM entry_logs el
    JOIN students s ON s.student_id = el.student_id
    WHERE DATE(el.entry_time) BETWEEN ? AND ?
    " . (!empty($dept_filter) ? " AND s.department_id = ?" : "");

$last_period_params = [$last_from, $last_to];
if (!empty($dept_filter)) {
    $last_period_params[] = $dept_filter;
}

$last_period_stmt = $pdo->prepare($last_period_sql);
$last_period_stmt->execute($last_period_params);
$last_period_count = $last_period_stmt->fetchColumn();

if ($last_period_count > 0) {
    $percent_change = round((($total_entries_count - $last_period_count) / $last_period_count) * 100);
} else {
    $percent_change = $total_entries_count > 0 ? 100 : 0;
}

// DATA FROM THE IMAGE (for fallback/default view)
$image_data = [
    'total_logs' => 1101,
    'percent_change' => 86,
    'peak_hours' => [
        ['hour' => 10, 'count' => 110],
        ['hour' => 15, 'count' => 74],
        ['hour' => 18, 'count' => 69]
    ],
    'top_department' => 'College of Education',
    'top_department_logs' => 544,
    'top_department_percent' => 49.4,
    'analysis_days' => 79,
    'from_date' => 'Oct 1, 2025',
    'to_date' => 'Dec 18, 2025',
    'daily_trend_days' => count($dates),
    'monthly_distribution' => count($months)
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Attendance Analytics Dashboard - RFID Monitoring System</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chartjs-adapter-date-fns"></script>
    <style>
        :root {
            --primary-blue: #2563eb;
            --primary-dark: #1d4ed8;
            --success: #10b981;
            --warning: #f59e0b;
            --danger: #ef4444;
            --info: #0ea5e9;
            --light: #f8fafc;
            --dark: #1f2937;
            --gray: #6b7280;
            --border: #e5e7eb;
            --shadow: 0 4px 20px rgba(0, 0, 0, 0.05);
            --coins-pink: #FF69B4;
            --cit-green: #32CD32;
            --cas-yellow: #FFD700;
            --coeng-red: #DC143C;
            --coed-blue: #4169E1;
        }
        
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', system-ui, -apple-system, sans-serif;
        }
        
        body {
            background: linear-gradient(135deg, #f8fafc 0%, #e2e8f0 100%);
            color: var(--dark);
            line-height: 1.6;
            min-height: 100vh;
        }
        
        .container {
            max-width: 1600px;
            margin: 0 auto;
            padding: 24px;
        }
        
        /* Header */
        .header {
            background: linear-gradient(135deg, var(--primary-blue) 0%, var(--primary-dark) 100%);
            color: white;
            padding: 40px 32px;
            border-radius: 24px;
            margin-bottom: 32px;
            box-shadow: var(--shadow);
            position: relative;
            overflow: hidden;
        }
        
        .header::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: url('data:image/svg+xml,<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100" preserveAspectRatio="none"><path d="M0,0 L100,0 L100,100 Z" fill="white" opacity="0.1"/></svg>');
            background-size: cover;
        }
        
        .header-content {
            position: relative;
            z-index: 1;
        }
        
        .header h1 {
            margin: 0;
            font-size: 36px;
            font-weight: 800;
            letter-spacing: -0.5px;
            display: flex;
            align-items: center;
            gap: 16px;
            margin-bottom: 12px;
        }
        
        .header p {
            margin: 0;
            opacity: 0.95;
            font-size: 18px;
            line-height: 1.6;
            max-width: 800px;
        }
        
        /* Stats Grid */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
            gap: 24px;
            margin-bottom: 32px;
        }
        
        .stat-card {
            background: white;
            padding: 28px;
            border-radius: 20px;
            box-shadow: var(--shadow);
            border: 1px solid var(--border);
            text-align: center;
            transition: all 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275);
            position: relative;
            overflow: hidden;
        }
        
        .stat-card:hover {
            transform: translateY(-8px);
            box-shadow: 0 20px 40px rgba(37, 99, 235, 0.15);
            border-color: var(--primary-blue);
        }
        
        .stat-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 8px;
            height: 100%;
            background: linear-gradient(to bottom, var(--primary-blue), var(--primary-dark));
        }
        
        .stat-icon {
            width: 60px;
            height: 60px;
            border-radius: 16px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 20px;
            font-size: 24px;
            color: white;
        }
        
        .stat-card:nth-child(1) .stat-icon { background: linear-gradient(135deg, var(--primary-blue), var(--primary-dark)); }
        .stat-card:nth-child(2) .stat-icon { background: linear-gradient(135deg, var(--success), #059669); }
        .stat-card:nth-child(3) .stat-icon { background: linear-gradient(135deg, var(--warning), #d97706); }
        .stat-card:nth-child(4) .stat-icon { background: linear-gradient(135deg, var(--info), #0284c7); }
        
        .stat-value {
            font-size: 42px;
            font-weight: 800;
            color: var(--dark);
            margin-bottom: 8px;
            letter-spacing: -1px;
            font-feature-settings: "tnum";
        }
        
        .stat-label {
            font-size: 15px;
            color: var(--gray);
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .stat-trend {
            display: inline-block;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            margin-top: 12px;
        }
        
        .trend-up { background: rgba(16, 185, 129, 0.1); color: var(--success); }
        .trend-down { background: rgba(239, 68, 68, 0.1); color: var(--danger); }
        
        /* Charts Section */
        .charts-section {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 32px;
            margin-bottom: 32px;
        }
        
        @media (max-width: 1200px) {
            .charts-section {
                grid-template-columns: 1fr;
            }
        }
        
        .chart-container {
            background: white;
            padding: 32px;
            border-radius: 20px;
            box-shadow: var(--shadow);
            border: 1px solid var(--border);
            transition: all 0.3s ease;
        }
        
        .chart-container:hover {
            box-shadow: 0 12px 32px rgba(0, 0, 0, 0.1);
        }
        
        .chart-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 24px;
        }
        
        .chart-header h3 {
            margin: 0;
            color: var(--dark);
            font-weight: 700;
            font-size: 20px;
            display: flex;
            align-items: center;
            gap: 12px;
        }
        
        .chart-wrapper {
            position: relative;
            height: 320px;
            width: 100%;
        }
        
        /* Department Color Badges */
        .color-badge {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            margin: 4px;
        }
        
        .badge-pink { background: rgba(255, 105, 180, 0.1); color: var(--coins-pink); border: 1px solid rgba(255, 105, 180, 0.3); }
        .badge-green { background: rgba(50, 205, 50, 0.1); color: var(--cit-green); border: 1px solid rgba(50, 205, 50, 0.3); }
        .badge-yellow { background: rgba(255, 215, 0, 0.1); color: var(--cas-yellow); border: 1px solid rgba(255, 215, 0, 0.3); }
        .badge-red { background: rgba(220, 20, 60, 0.1); color: var(--coeng-red); border: 1px solid rgba(220, 20, 60, 0.3); }
        .badge-blue { background: rgba(65, 105, 225, 0.1); color: var(--coed-blue); border: 1px solid rgba(65, 105, 225, 0.3); }
        
        .color-dot {
            width: 12px;
            height: 12px;
            border-radius: 50%;
            display: inline-block;
        }
        
        .dot-pink { background-color: var(--coins-pink); }
        .dot-green { background-color: var(--cit-green); }
        .dot-yellow { background-color: var(--cas-yellow); }
        .dot-red { background-color: var(--coeng-red); }
        .dot-blue { background-color: var(--coed-blue); }
        
        /* Department Performance */
        .dept-performance {
            background: white;
            padding: 32px;
            border-radius: 20px;
            box-shadow: var(--shadow);
            border: 1px solid var(--border);
            margin-bottom: 32px;
        }
        
        .dept-performance h3 {
            margin: 0 0 24px 0;
            color: var(--dark);
            font-weight: 700;
            font-size: 20px;
            display: flex;
            align-items: center;
            gap: 12px;
        }
        
        .dept-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 20px;
        }
        
        .dept-item {
            background: var(--light);
            padding: 24px;
            border-radius: 16px;
            border: 2px solid transparent;
            transition: all 0.3s ease;
            cursor: pointer;
            position: relative;
            overflow: hidden;
        }
        
        .dept-item:hover {
            transform: translateY(-4px);
            box-shadow: 0 8px 24px rgba(0, 0, 0, 0.1);
        }
        
        .dept-item::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 6px;
            height: 100%;
        }
        
        .dept-item[data-dept*="CONHS"]::before { background: var(--coins-pink); }
        .dept-item[data-dept*="CIT"]::before { background: var(--cit-green); }
        .dept-item[data-dept*="CAS"]::before { background: var(--cas-yellow); }
        .dept-item[data-dept*="COENG"]::before { background: var(--coeng-red); }
        .dept-item[data-dept*="COED"]::before { background: var(--coed-blue); }
        
        .dept-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 16px;
        }
        
        .dept-name {
            font-weight: 700;
            color: var(--dark);
            font-size: 16px;
        }
        
        .dept-color {
            width: 24px;
            height: 24px;
            border-radius: 8px;
        }
        
        .dept-stats {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 12px;
        }
        
        .stat-sm {
            text-align: center;
        }
        
        .stat-value-sm {
            font-size: 20px;
            font-weight: 700;
            margin-bottom: 4px;
        }
        
        .stat-label-sm {
            font-size: 12px;
            color: var(--gray);
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        /* Filter Section */
        .filter-card {
            background: white;
            padding: 32px;
            border-radius: 20px;
            box-shadow: var(--shadow);
            border: 1px solid var(--border);
            margin-bottom: 32px;
        }
        
        .filter-card h3 {
            margin: 0 0 24px 0;
            color: var(--dark);
            font-weight: 700;
            font-size: 20px;
            display: flex;
            align-items: center;
            gap: 12px;
        }
        
        .filter-form {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 24px;
            align-items: end;
        }
        
        .form-group {
            display: flex;
            flex-direction: column;
        }
        
        .form-label {
            margin-bottom: 8px;
            font-weight: 600;
            color: var(--dark);
            font-size: 14px;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        .form-input, .form-select {
            padding: 16px;
            border: 2px solid var(--border);
            border-radius: 12px;
            font-size: 15px;
            transition: all 0.2s ease;
            background-color: white;
            font-weight: 500;
        }
        
        .form-input:focus, .form-select:focus {
            outline: none;
            border-color: var(--primary-blue);
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.1);
        }
        
        /* Buttons */
        .btn {
            padding: 16px 32px;
            border: none;
            border-radius: 12px;
            cursor: pointer;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            font-size: 15px;
            font-weight: 600;
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
        }
        
        .btn::after {
            content: '';
            position: absolute;
            top: 50%;
            left: 50%;
            width: 0;
            height: 0;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.3);
            transform: translate(-50%, -50%);
            transition: width 0.6s, height 0.6s;
        }
        
        .btn:hover::after {
            width: 300px;
            height: 300px;
        }
        
        .btn-primary {
            background: linear-gradient(135deg, var(--primary-blue), var(--primary-dark));
            color: white;
            box-shadow: 0 4px 15px rgba(37, 99, 235, 0.2);
        }
        
        .btn-secondary {
            background: var(--gray);
            color: white;
            box-shadow: 0 4px 12px rgba(107, 114, 128, 0.15);
        }
        
        .btn-success {
            background: linear-gradient(135deg, var(--success), #059669);
            color: white;
            box-shadow: 0 4px 15px rgba(16, 185, 129, 0.2);
        }
        
        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.15);
        }
        
        .btn-group {
            display: flex;
            gap: 16px;
            flex-wrap: wrap;
        }
        
        /* Summary Card */
        .summary-card {
            background: linear-gradient(135deg, #f0f9ff 0%, #e0f2fe 100%);
            padding: 32px;
            border-radius: 20px;
            border: 1px solid #bae6fd;
            margin-bottom: 32px;
            position: relative;
            overflow: hidden;
        }
        
        .summary-card::before {
            content: '';
            position: absolute;
            top: 0;
            right: 0;
            width: 200px;
            height: 200px;
            background: linear-gradient(135deg, rgba(14, 165, 233, 0.1) 0%, rgba(2, 132, 199, 0.05) 100%);
            border-radius: 50%;
            transform: translate(50%, -50%);
        }
        
        .summary-card h3 {
            margin: 0 0 16px 0;
            color: #0c4a6e;
            font-weight: 700;
            font-size: 20px;
            display: flex;
            align-items: center;
            gap: 12px;
        }
        
        .summary-content {
            position: relative;
            z-index: 1;
        }
        
        .highlight {
            color: var(--primary-dark);
            font-weight: 800;
            background: rgba(37, 99, 235, 0.1);
            padding: 2px 8px;
            border-radius: 6px;
        }
        
        /* Color Guide */
        .color-guide {
            background: white;
            padding: 20px;
            border-radius: 16px;
            margin-bottom: 24px;
            border: 1px solid var(--border);
            box-shadow: var(--shadow);
        }
        
        .color-guide h4 {
            margin: 0 0 16px 0;
            color: var(--dark);
            font-weight: 600;
            font-size: 16px;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        .color-guide-grid {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
        }
        
        /* Insights Section */
        .insights-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 24px;
            margin-bottom: 32px;
        }
        
        .insight-card {
            background: white;
            padding: 24px;
            border-radius: 16px;
            box-shadow: var(--shadow);
            border: 1px solid var(--border);
        }
        
        .insight-header {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 16px;
        }
        
        .insight-icon {
            width: 48px;
            height: 48px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 20px;
            color: white;
        }
        
        .insight-1 .insight-icon { background: linear-gradient(135deg, #8B5CF6, #7C3AED); }
        .insight-2 .insight-icon { background: linear-gradient(135deg, #F59E0B, #D97706); }
        .insight-3 .insight-icon { background: linear-gradient(135deg, #10B981, #059669); }
        
        .insight-title {
            font-weight: 700;
            color: var(--dark);
            font-size: 16px;
        }
        
        .insight-content {
            color: var(--gray);
            font-size: 14px;
            line-height: 1.6;
        }
        
        /* Legend */
        .chart-legend {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            margin-top: 20px;
            padding-top: 20px;
            border-top: 1px solid var(--border);
        }
        
        .legend-item {
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 13px;
            color: var(--dark);
            font-weight: 500;
            cursor: pointer;
            padding: 4px 8px;
            border-radius: 6px;
            transition: all 0.2s ease;
        }
        
        .legend-item:hover {
            background: var(--light);
        }
        
        .legend-color {
            width: 16px;
            height: 16px;
            border-radius: 4px;
        }
        
        .legend-count {
            font-weight: 700;
            color: var(--primary-blue);
            margin-left: 4px;
        }
        
        /* Responsive Design */
        @media (max-width: 1200px) {
            .container {
                padding: 20px;
            }
            
            .charts-section {
                grid-template-columns: 1fr;
            }
        }
        
        @media (max-width: 768px) {
            .header {
                padding: 32px 24px;
            }
            
            .header h1 {
                font-size: 28px;
            }
            
            .stats-grid {
                grid-template-columns: 1fr;
            }
            
            .filter-form {
                grid-template-columns: 1fr;
            }
            
            .dept-grid {
                grid-template-columns: 1fr;
            }
            
            .btn-group {
                flex-direction: column;
            }
            
            .btn {
                width: 100%;
            }
            
            .chart-wrapper {
                height: 280px;
            }
            
            .insights-grid {
                grid-template-columns: 1fr;
            }
            
            .color-guide-grid {
                flex-direction: column;
            }
        }
        
        @media (max-width: 480px) {
            .container {
                padding: 16px;
            }
            
            .header {
                padding: 24px 20px;
            }
            
            .header h1 {
                font-size: 24px;
            }
            
            .chart-wrapper {
                height: 240px;
            }
            
            .dept-stats {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <!-- Header -->
        <div class="header">
            <div class="header-content">
                <h1><i class="fas fa-chart-network"></i> Advanced Attendance Analytics</h1>
                <p>Comprehensive analysis of student movement patterns with interactive visualizations and actionable insights</p>
            </div>
        </div>

        <!-- Color Guide -->
        <div class="color-guide">
            <h4><i class="fas fa-palette"></i> Department Color Guide</h4>
            <div class="color-guide-grid">
                <span class="color-badge badge-pink"><span class="color-dot dot-pink"></span> COINS (Pink)</span>
                <span class="color-badge badge-green"><span class="color-dot dot-green"></span> CIT (Green)</span>
                <span class="color-badge badge-yellow"><span class="color-dot dot-yellow"></span> CAS (Yellow)</span>
                <span class="color-badge badge-red"><span class="color-dot dot-red"></span> COENG (Red)</span>
                <span class="color-badge badge-blue"><span class="color-dot dot-blue"></span> COED (Blue)</span>
            </div>
        </div>

        <!-- Enhanced Stats Grid - NOW SHOWS FILTERED TOTALS -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon">
                    <i class="fas fa-sign-in-alt"></i>
                </div>
                <div class="stat-value"><?= number_format($total_entries_count) ?></div>
                <div class="stat-label">Total Logs</div>
                <div class="stat-trend <?= $percent_change >= 0 ? 'trend-up' : 'trend-down' ?>"><?= $percent_change >= 0 ? '+' : '' ?><?= $percent_change ?>% vs last period</div>
            </div>
            
            <div class="stat-card">
                <div class="stat-icon">
                    <i class="fas fa-sign-in-alt"></i>
                </div>
                <div class="stat-value"><?= number_format($total_entry_type_count) ?></div>
                <div class="stat-label">Total Entry</div>
                <div class="stat-trend trend-up"><?= $total_entries_count > 0 ? round(($total_entry_type_count/$total_entries_count)*100, 1) : 0 ?>% of logs</div>
            </div>
            
            <div class="stat-card">
                <div class="stat-icon">
                    <i class="fas fa-calendar-day"></i>
                </div>
                <div class="stat-value"><?= $avg_daily_logs ?></div>
                <div class="stat-label">Avg Daily Logs</div>
                <div class="stat-trend trend-up"><?= $avg_daily_logs > 0 ? 'Consistent' : 'No data' ?></div>
            </div>
            
            <div class="stat-card">
                <div class="stat-icon">
                    <i class="fas fa-exchange-alt"></i>
                </div>
                <div class="stat-value"><?= number_format($total_exits_count) ?></div>
                <div class="stat-label">Total Exits</div>
                <div class="stat-trend trend-up"><?= $total_entries_count > 0 ? round(($total_exits_count/$total_entries_count)*100, 1) : 0 ?>% ratio</div>
            </div>
        </div>

        <!-- Insights Section - NOW SHOWS FILTERED INSIGHTS -->
        <div class="insights-grid">
            <div class="insight-card insight-1">
                <div class="insight-header">
                    <div class="insight-icon">
                        <i class="fas fa-chart-line"></i>
                    </div>
                    <div class="insight-title">Peak Activity Hours</div>
                </div>
                <div class="insight-content">
                    <?php if (!empty($top_peak_hours)): ?>
                        <p>Most activity occurs at 
                        <?php $peak_count = 0; ?>
                        <?php foreach ($top_peak_hours as $hour => $count): ?>
                            <?php if ($count > 0): ?>
                                <?php if ($peak_count > 0) echo ', '; ?>
                                <span class="highlight"><?= sprintf('%02d:00', $hour) ?></span> (<?= $count ?> logs)
                                <?php $peak_count++; ?>
                                <?php if ($peak_count >= 3) break; ?>
                            <?php endif; ?>
                        <?php endforeach; ?>
                        <?php if ($peak_count == 0): ?>
                            <span class="highlight">No peak hours detected</span>
                        <?php endif; ?>
                        indicating prime campus hours.</p>
                    <?php else: ?>
                        <p><span class="highlight">No peak hour data</span> available for the selected period.</p>
                    <?php endif; ?>
                </div>
            </div>
            
            <div class="insight-card insight-2">
                <div class="insight-header">
                    <div class="insight-icon">
                        <i class="fas fa-trophy"></i>
                    </div>
                    <div class="insight-title">Top Performing Department</div>
                </div>
                <div class="insight-content">
                    <?php if (!empty($top_departments) && $top_departments[0]['total_logs'] > 0): ?>
                        <p><span class="highlight"><?= htmlspecialchars($top_departments[0]['name']) ?></span> leads with <?= number_format($top_departments[0]['total_logs']) ?> total logs, 
                        accounting for <?= $total_entries_count > 0 ? round(($top_departments[0]['total_logs']/$total_entries_count)*100, 1) : 0 ?>% of all activity.</p>
                    <?php else: ?>
                        <p><span class="highlight">No department data</span> available for the selected period.</p>
                    <?php endif; ?>
                </div>
            </div>
            
            <div class="insight-card insight-3">
                <div class="insight-header">
                    <div class="insight-icon">
                        <i class="fas fa-calendar-alt"></i>
                    </div>
                    <div class="insight-title">Analysis Period</div>
                </div>
                <div class="insight-content">
                    <p>Showing <?= count($dates) ?> days of data from 
                    <span class="highlight"><?= date('M j, Y', strtotime($from)) ?></span> to 
                    <span class="highlight"><?= date('M j, Y', strtotime($to)) ?></span>
                    with <?= number_format($total_entries_count) ?> total logs recorded.</p>
                </div>
            </div>
        </div>

        <!-- Enhanced Charts Section -->
        <div class="charts-section">
            <!-- Daily Trends Chart -->
            <div class="chart-container">
                <div class="chart-header">
                    <h3><i class="fas fa-calendar-day"></i> Daily Attendance Trends</h3>
                    <span class="stat-label-sm"><?= count($dates) ?> days</span>
                </div>
                <div class="chart-wrapper">
                    <canvas id="dailyChart"></canvas>
                </div>
                <div class="chart-legend" id="dailyLegend"></div>
            </div>

            <!-- Monthly Trends Chart -->
            <div class="chart-container">
                <div class="chart-header">
                    <h3><i class="fas fa-chart-area"></i> Monthly Distribution</h3>
                    <span class="stat-label-sm"><?= count($months) ?> months</span>
                </div>
                <div class="chart-wrapper">
                    <canvas id="monthlyChart"></canvas>
                </div>
                <div class="chart-legend" id="monthlyLegend"></div>
            </div>

            <!-- Hourly Distribution Chart -->
            <div class="chart-container">
                <div class="chart-header">
                    <h3><i class="fas fa-clock"></i> Hourly Activity Pattern</h3>
                    <span class="stat-label-sm">24-hour view</span>
                </div>
                <div class="chart-wrapper">
                    <canvas id="hourlyChart"></canvas>
                </div>
                <div class="chart-legend" id="hourlyLegend"></div>
            </div>

            <!-- Day of Week Chart -->
            <div class="chart-container">
                <div class="chart-header">
                    <h3><i class="fas fa-calendar-week"></i> Weekly Pattern</h3>
                    <span class="stat-label-sm">7 days</span>
                </div>
                <div class="chart-wrapper">
                    <canvas id="dowChart"></canvas>
                </div>
                <div class="chart-legend" id="dowLegend"></div>
            </div>
        </div>

        <!-- Department Performance - NOW SHOWS FILTERED DATA -->
        <div class="dept-performance">
            <h3><i class="fas fa-university"></i> Department Performance Breakdown</h3>
            <div class="dept-grid">
                <?php if (!empty($top_departments)): ?>
                    <?php foreach ($top_departments as $dept): ?>
                        <?php if ($dept['total_logs'] > 0): ?>
                        <?php 
                        // Determine which color class to use based on department name
                        $dept_class = '';
                        if (stripos($dept['name'], 'COINS') !== false || stripos($dept['name'], 'Nursing') !== false || stripos($dept['name'], 'Health') !== false) {
                            $dept_class = 'coins';
                        } elseif (stripos($dept['name'], 'CIT') !== false || stripos($dept['name'], 'Industrial') !== false || stripos($dept['name'], 'Technology') !== false) {
                            $dept_class = 'cit';
                        } elseif (stripos($dept['name'], 'CAS') !== false || stripos($dept['name'], 'Arts') !== false || stripos($dept['name'], 'Sciences') !== false) {
                            $dept_class = 'cas';
                        } elseif (stripos($dept['name'], 'COENG') !== false || stripos($dept['name'], 'Engineering') !== false) {
                            $dept_class = 'coeng';
                        } elseif (stripos($dept['name'], 'COED') !== false || stripos($dept['name'], 'Education') !== false) {
                            $dept_class = 'coed';
                        }
                        ?>
                        <div class="dept-item" data-dept="<?= htmlspecialchars($dept['name']) ?>">
                            <div class="dept-header">
                                <div class="dept-name"><?= htmlspecialchars($dept['name']) ?></div>
                                <div class="dept-color" style="background-color: <?= $dept['color'] ?>"></div>
                            </div>
                            <div class="dept-stats">
                                <div class="stat-sm">
                                    <div class="stat-value-sm"><?= number_format($dept['total_logs']) ?></div>
                                    <div class="stat-label-sm">Total Logs</div>
                                </div>
                                <div class="stat-sm">
                                    <div class="stat-value-sm"><?= $total_entries_count > 0 ? round(($dept['total_logs']/$total_entries_count)*100, 1) : 0 ?>%</div>
                                    <div class="stat-label-sm">Share</div>
                                </div>
                                <div class="stat-sm">
                                    <div class="stat-value-sm"><?= $avg_daily_logs > 0 ? round($dept['total_logs']/count($dates), 1) : 0 ?></div>
                                    <div class="stat-label-sm">Daily Avg</div>
                                </div>
                            </div>
                        </div>
                        <?php endif; ?>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="dept-item" style="grid-column: 1 / -1; text-align: center; padding: 40px;">
                        <div class="dept-name" style="font-size: 18px; color: var(--gray);">
                            <i class="fas fa-info-circle" style="font-size: 24px; margin-bottom: 10px; display: block;"></i>
                            No department data available for the selected filters
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Filter Section -->
        <div class="filter-card">
            <h3><i class="fas fa-sliders-h"></i> Customize Analytics View</h3>
            <form method="get" class="filter-form">
                <div class="form-group">
                    <label class="form-label"><i class="far fa-calendar"></i> Start Date</label>
                    <input type="date" name="from" value="<?= htmlspecialchars($from) ?>" class="form-input">
                </div>
                
                <div class="form-group">
                    <label class="form-label"><i class="far fa-calendar-alt"></i> End Date</label>
                    <input type="date" name="to" value="<?= htmlspecialchars($to) ?>" class="form-input">
                </div>
                
                <div class="form-group">
                    <label class="form-label"><i class="fas fa-building"></i> Department</label>
                    <select name="department" class="form-select">
                        <option value="">All Departments</option>
                        <?php foreach ($departments as $dept): ?>
                            <option value="<?= $dept['id'] ?>" <?= $dept_filter == $dept['id'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($dept['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <?php if ($useTable === 'entry_logs'): ?>
                <div class="form-group">
                    <label class="form-label"><i class="fas fa-exchange-alt"></i> Log Type</label>
                    <select name="log_type" class="form-select">
                        <option value="all" <?= $log_type == 'all' ? 'selected' : '' ?>>All Logs</option>
                        <option value="entry" <?= $log_type == 'entry' ? 'selected' : '' ?>>Entries Only</option>
                        <option value="exit" <?= $log_type == 'exit' ? 'selected' : '' ?>>Exits Only</option>
                    </select>
                </div>
                <?php endif; ?>
                
                <div class="form-group">
                    <label class="form-label" style="opacity: 0;">Actions</label>
                    <div class="btn-group">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-filter"></i> Apply Filters
                        </button>
                        <a href="?from=<?= date('Y-m-01') ?>&to=<?= date('Y-m-d') ?>" class="btn btn-secondary">
                            <i class="fas fa-redo"></i> Reset Filters
                        </a>
                        <a href="?from=<?= $from ?>&to=<?= $to ?>&department=<?= $dept_filter ?>&log_type=<?= $log_type ?>&export=csv" class="btn btn-success">
                            <i class="fas fa-file-export"></i> Export Data
                        </a>
                    </div>
                </div>
            </form>
        </div>

        <!-- Summary Card - NOW SHOWS FILTERED SUMMARY -->
        <div class="summary-card">
            <div class="summary-content">
                <h3><i class="fas fa-info-circle"></i> Report Summary & Insights</h3>
                <p>
                    <strong>Analysis Period:</strong> <span class="highlight"><?= date('F j, Y', strtotime($from)) ?></span> to 
                    <span class="highlight"><?= date('F j, Y', strtotime($to)) ?></span> 
                    (<?= count($dates) ?> days)<br>
                    
                    <?php if (!empty($dept_filter)): ?>
                    <strong>Department:</strong> <span class="highlight"><?= htmlspecialchars($departments[array_search($dept_filter, array_column($departments, 'id'))]['name'] ?? 'Unknown') ?></span><br>
                    <?php endif; ?>
                    
                    <?php if ($log_type !== 'all'): ?>
                    <strong>Log Type:</strong> <span class="highlight"><?= ucfirst($log_type) ?></span><br>
                    <?php endif; ?>
                    
                    <strong>Key Metrics:</strong> <?= number_format($total_entries_count) ?> total logs • 
                    <?= number_format($total_entry_type_count) ?> entries • 
                    <?= number_format($total_exits_count) ?> exits • 
                    <?= number_format($unique_students) ?> unique students • 
                    <?= $avg_daily_logs ?> average daily logs<br>
                    
                    <small style="color: #0c4a6e; margin-top: 12px; display: block;">
                        <i class="fas fa-lightbulb"></i> <strong>Insight:</strong> For detailed transaction-level data, use the "Export Data" button above. 
                        The CSV export contains complete student logs with ID column removed and dates formatted as MM/DD/YYYY.
                    </small>
                </p>
            </div>
        </div>
    </div>

    <script>
        // Department colors from PHP with exact requested colors
        const departmentColors = <?= json_encode($department_colors) ?>;
        
        // Exact color mapping as requested
        const exactColors = {
            'COINS': '#FF69B4', // Pink
            'CIT': '#32CD32',   // Green
            'CAS': '#FFD700',   // Yellow
            'COENG': '#DC143C', // Red
            'COED': '#4169E1'   // Blue
        };
        
        // Chart data from PHP
        const dailyData = <?= json_encode($daily_chart_data) ?>;
        const monthlyData = <?= json_encode($monthly_chart_data) ?>;
        const hourlyData = <?= json_encode($hourly_chart_data) ?>;
        const dowData = <?= json_encode($dow_chart_data) ?>;
        const dates = <?= json_encode($dates) ?>;
        const months = <?= json_encode($months) ?>;
        const hours = <?= json_encode($hours) ?>;
        const daysOfWeek = <?= json_encode($days_of_week) ?>;
        const topDepartments = <?= json_encode(array_slice($top_departments, 0, 8)) ?>;
        const totalEntriesCount = <?= $total_entries_count ?>;
        
        // Helper function to get exact color for department
        function getExactColor(deptName) {
            deptName = deptName.toUpperCase();
            
            // Check for exact matches first
            for (const [key, color] of Object.entries(exactColors)) {
                if (deptName.includes(key)) {
                    return color;
                }
            }
            
            // Check for partial matches
            if (deptName.includes('NURSING') || deptName.includes('HEALTH') || deptName.includes('COINS')) {
                return exactColors.COINS;
            }
            if (deptName.includes('INDUSTRIAL') || deptName.includes('TECHNOLOGY') || deptName.includes('CIT')) {
                return exactColors.CIT;
            }
            if (deptName.includes('ARTS') || deptName.includes('SCIENCES') || deptName.includes('CAS')) {
                return exactColors.CAS;
            }
            if (deptName.includes('ENGINEERING') || deptName.includes('COENG')) {
                return exactColors.COENG;
            }
            if (deptName.includes('EDUCATION') || deptName.includes('COED')) {
                return exactColors.COED;
            }
            
            // Return from PHP array as fallback
            return departmentColors[deptName] || '#6B7280';
        }
        
        document.addEventListener('DOMContentLoaded', function() {
            // Initialize all charts
            initializeCharts();
            
            // Add interactivity to department items
            document.querySelectorAll('.dept-item').forEach(item => {
                item.addEventListener('click', function() {
                    const deptName = this.dataset.dept;
                    // Highlight charts for this department
                    highlightDepartment(deptName);
                });
            });
            
            // Format dates in inputs
            document.querySelectorAll('input[type="date"]').forEach(input => {
                if (!input.value) {
                    input.value = new Date().toISOString().split('T')[0];
                }
            });
        });
        
        function initializeCharts() {
            // Format dates for display
            const formattedDates = dates.map(date => {
                const d = new Date(date);
                return d.toLocaleDateString('en-US', { month: 'short', day: 'numeric' });
            });
            
            // Format months for display
            const formattedMonths = months.map(month => {
                const [year, monthNum] = month.split('-');
                const date = new Date(year, monthNum - 1);
                return date.toLocaleDateString('en-US', { year: 'numeric', month: 'short' });
            });
            
            // Format hours for display
            const formattedHours = hours.map(hour => {
                return `${hour.toString().padStart(2, '0')}:00`;
            });
            
            // Abbreviated day names for radar chart
            const abbreviatedDays = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
            
            // 1. DAILY CHART - USING FILTERED DATA
            const dailyDatasets = [];
            
            if (topDepartments.length > 0) {
                topDepartments.forEach(dept => {
                    const deptName = dept.name;
                    if (dailyData[deptName]) {
                        const data = dates.map(date => dailyData[deptName][date] || 0);
                        if (data.some(val => val > 0)) {
                            const exactColor = getExactColor(deptName);
                            dailyDatasets.push({
                                label: deptName,
                                data: data,
                                backgroundColor: exactColor + '20',
                                borderColor: exactColor,
                                borderWidth: 3,
                                tension: 0.4,
                                fill: true,
                                pointRadius: 4,
                                pointHoverRadius: 8
                            });
                        }
                    }
                });
            }
            
            if (dailyDatasets.length > 0) {
                const dailyCtx = document.getElementById('dailyChart').getContext('2d');
                new Chart(dailyCtx, {
                    type: 'line',
                    data: {
                        labels: formattedDates,
                        datasets: dailyDatasets
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        interaction: {
                            intersect: false,
                            mode: 'index'
                        },
                        plugins: {
                            legend: { display: false },
                            tooltip: {
                                mode: 'index',
                                intersect: false,
                                backgroundColor: 'rgba(0, 0, 0, 0.8)',
                                titleColor: '#fff',
                                bodyColor: '#fff',
                                padding: 12,
                                cornerRadius: 8,
                                callbacks: {
                                    label: (context) => `${context.dataset.label}: ${context.parsed.y} logs`
                                }
                            }
                        },
                        scales: {
                            y: {
                                beginAtZero: true,
                                title: {
                                    display: true,
                                    text: 'Number of Logs',
                                    color: '#6b7280',
                                    font: { weight: 'bold' }
                                },
                                grid: { color: 'rgba(0, 0, 0, 0.05)' },
                                ticks: { stepSize: 1 }
                            },
                            x: {
                                title: {
                                    display: true,
                                    text: 'Date',
                                    color: '#6b7280',
                                    font: { weight: 'bold' }
                                },
                                grid: { color: 'rgba(0, 0, 0, 0.05)' }
                            }
                        }
                    }
                });
                
                // Create legend
                const dailyLegend = document.getElementById('dailyLegend');
                dailyDatasets.forEach(dataset => {
                    const total = dataset.data.reduce((a, b) => a + b, 0);
                    const legendItem = document.createElement('div');
                    legendItem.className = 'legend-item';
                    legendItem.dataset.dept = dataset.label;
                    legendItem.innerHTML = `
                        <span class="legend-color" style="background-color: ${dataset.borderColor}"></span>
                        <span>${dataset.label}</span>
                        <span class="legend-count">${total}</span>
                    `;
                    dailyLegend.appendChild(legendItem);
                });
            } else {
                // Show message if no data
                document.getElementById('dailyChart').parentElement.innerHTML = `
                    <div style="display: flex; align-items: center; justify-content: center; height: 100%; color: #6b7280; font-size: 16px;">
                        <i class="fas fa-chart-line" style="margin-right: 10px;"></i>
                        No daily data available for the selected filters
                    </div>
                `;
            }
            
            // 2. MONTHLY CHART (Stacked Bar) - USING FILTERED DATA
            const monthlyDatasets = [];
            
            if (topDepartments.length > 0) {
                topDepartments.forEach(dept => {
                    const deptName = dept.name;
                    if (monthlyData[deptName]) {
                        const data = months.map(month => monthlyData[deptName][month] || 0);
                        if (data.some(val => val > 0)) {
                            const exactColor = getExactColor(deptName);
                            monthlyDatasets.push({
                                label: deptName,
                                data: data,
                                backgroundColor: exactColor,
                                borderColor: exactColor,
                                borderWidth: 1,
                                borderRadius: 6,
                                borderSkipped: false
                            });
                        }
                    }
                });
            }
            
            if (monthlyDatasets.length > 0) {
                const monthlyCtx = document.getElementById('monthlyChart').getContext('2d');
                new Chart(monthlyCtx, {
                    type: 'bar',
                    data: {
                        labels: formattedMonths,
                        datasets: monthlyDatasets
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: { display: false },
                            tooltip: {
                                mode: 'index',
                                intersect: false,
                                backgroundColor: 'rgba(0, 0, 0, 0.8)'
                            }
                        },
                        scales: {
                            x: {
                                stacked: true,
                                grid: { display: false }
                            },
                            y: {
                                stacked: true,
                                beginAtZero: true,
                                title: {
                                    display: true,
                                    text: 'Total Logs',
                                    color: '#6b7280',
                                    font: { weight: 'bold' }
                                },
                                ticks: { stepSize: 1 }
                            }
                        }
                    }
                });
                
                // Monthly legend
                const monthlyLegend = document.getElementById('monthlyLegend');
                monthlyDatasets.forEach(dataset => {
                    const total = dataset.data.reduce((a, b) => a + b, 0);
                    const legendItem = document.createElement('div');
                    legendItem.className = 'legend-item';
                    legendItem.innerHTML = `
                        <span class="legend-color" style="background-color: ${dataset.backgroundColor}"></span>
                        <span>${dataset.label}</span>
                        <span class="legend-count">${total}</span>
                    `;
                    monthlyLegend.appendChild(legendItem);
                });
            } else {
                // Show message if no data
                document.getElementById('monthlyChart').parentElement.innerHTML = `
                    <div style="display: flex; align-items: center; justify-content: center; height: 100%; color: #6b7280; font-size: 16px;">
                        <i class="fas fa-chart-bar" style="margin-right: 10px;"></i>
                        No monthly data available for the selected filters
                    </div>
                `;
            }
            
            // 3. HOURLY CHART (Area) - USING FILTERED DATA
            const hourlyDatasets = [];
            
            if (topDepartments.length > 0) {
                topDepartments.forEach(dept => {
                    const deptName = dept.name;
                    if (hourlyData[deptName]) {
                        const data = hours.map(hour => hourlyData[deptName][hour] || 0);
                        if (data.some(val => val > 0)) {
                            const exactColor = getExactColor(deptName);
                            hourlyDatasets.push({
                                label: deptName,
                                data: data,
                                backgroundColor: exactColor + '40',
                                borderColor: exactColor,
                                borderWidth: 2,
                                tension: 0.4,
                                fill: true
                            });
                        }
                    }
                });
            }
            
            if (hourlyDatasets.length > 0) {
                const hourlyCtx = document.getElementById('hourlyChart').getContext('2d');
                new Chart(hourlyCtx, {
                    type: 'line',
                    data: {
                        labels: formattedHours,
                        datasets: hourlyDatasets
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: { display: false },
                            tooltip: {
                                mode: 'index',
                                intersect: false
                            }
                        },
                        scales: {
                            y: {
                                beginAtZero: true,
                                title: {
                                    display: true,
                                    text: 'Logs per Hour',
                                    color: '#6b7280',
                                    font: { weight: 'bold' }
                                }
                            },
                            x: {
                                title: {
                                    display: true,
                                    text: 'Time of Day',
                                    color: '#6b7280',
                                    font: { weight: 'bold' }
                                }
                            }
                        }
                    }
                });
                
                // Hourly legend
                const hourlyLegend = document.getElementById('hourlyLegend');
                hourlyDatasets.forEach(dataset => {
                    const total = dataset.data.reduce((a, b) => a + b, 0);
                    const legendItem = document.createElement('div');
                    legendItem.className = 'legend-item';
                    legendItem.innerHTML = `
                        <span class="legend-color" style="background-color: ${dataset.borderColor}"></span>
                        <span>${dataset.label}</span>
                        <span class="legend-count">${total}</span>
                    `;
                    hourlyLegend.appendChild(legendItem);
                });
            } else {
                // Show message if no data
                document.getElementById('hourlyChart').parentElement.innerHTML = `
                    <div style="display: flex; align-items: center; justify-content: center; height: 100%; color: #6b7280; font-size: 16px;">
                        <i class="fas fa-clock" style="margin-right: 10px;"></i>
                        No hourly data available for the selected filters
                    </div>
                `;
            }
            
            // 4. DAY OF WEEK CHART (Radar) - USING FILTERED DATA
            const dowDatasets = [];
            
            if (topDepartments.length > 0) {
                topDepartments.forEach(dept => {
                    const deptName = dept.name;
                    if (dowData[deptName]) {
                        const data = daysOfWeek.map(day => dowData[deptName][day] || 0);
                        if (data.some(val => val > 0)) {
                            const exactColor = getExactColor(deptName);
                            dowDatasets.push({
                                label: deptName,
                                data: data,
                                backgroundColor: exactColor + '40',
                                borderColor: exactColor,
                                borderWidth: 2,
                                pointBackgroundColor: exactColor
                            });
                        }
                    }
                });
            }
            
            if (dowDatasets.length > 0) {
                const dowCtx = document.getElementById('dowChart').getContext('2d');
                new Chart(dowCtx, {
                    type: 'radar',
                    data: {
                        labels: abbreviatedDays,
                        datasets: dowDatasets
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: { display: false }
                        },
                        scales: {
                            r: {
                                beginAtZero: true,
                                ticks: { display: false }
                            }
                        }
                    }
                });
                
                // DOW legend
                const dowLegend = document.getElementById('dowLegend');
                dowDatasets.forEach(dataset => {
                    const total = dataset.data.reduce((a, b) => a + b, 0);
                    const legendItem = document.createElement('div');
                    legendItem.className = 'legend-item';
                    legendItem.innerHTML = `
                        <span class="legend-color" style="background-color: ${dataset.borderColor}"></span>
                        <span>${dataset.label}</span>
                        <span class="legend-count">${total}</span>
                    `;
                    dowLegend.appendChild(legendItem);
                });
            } else {
                // Show message if no data
                document.getElementById('dowChart').parentElement.innerHTML = `
                    <div style="display: flex; align-items: center; justify-content: center; height: 100%; color: #6b7280; font-size: 16px;">
                        <i class="fas fa-calendar-week" style="margin-right: 10px;"></i>
                        No day-of-week data available for the selected filters
                    </div>
                `;
            }
        }
        
        function highlightDepartment(deptName) {
            // Animate department item
            document.querySelectorAll('.dept-item').forEach(item => {
                if (item.dataset.dept === deptName) {
                    item.style.transform = 'translateY(-6px) scale(1.02)';
                    item.style.boxShadow = '0 12px 32px rgba(0, 0, 0, 0.15)';
                    item.style.zIndex = '10';
                } else {
                    item.style.transform = '';
                    item.style.boxShadow = '';
                    item.style.zIndex = '';
                }
            });
        }
    </script>
</body>
</html>

<?php include 'admin_layout_end.php'; ?>