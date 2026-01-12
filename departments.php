<?php 
$active='dept'; 
ob_start(); 
include 'admin_layout_start.php'; 
require 'db.php';

// Configure upload directory
$uploadDir = 'uploads/student_photos/';
if (!file_exists($uploadDir)) {
    mkdir($uploadDir, 0777, true);
}

// Allowed file types for photos - SUPPORT ALL IMAGE TYPES
$allowedTypes = ['jpg', 'jpeg', 'png', 'gif', 'bmp', 'webp', 'tiff', 'svg'];
$maxFileSize = 10 * 1024 * 1024; // 10MB

$searchTerm = '';
$searchResults = [];
if (isset($_GET['search']) && !empty(trim($_GET['search']))) {
    $searchTerm = trim($_GET['search']);
    
    // Split the search term into parts for better full name searching
    $searchParts = explode(' ', $searchTerm);
    
    // Build the WHERE clause with multiple conditions
    $whereConditions = [];
    $params = [];
    
    // For each search part, check against all relevant fields
    foreach ($searchParts as $part) {
        if (!empty(trim($part))) {
            $part = "%" . trim($part) . "%";
            $whereConditions[] = "(s.student_id LIKE ? OR s.first_name LIKE ? OR s.last_name LIKE ? OR s.rfid_uid LIKE ? OR CONCAT(s.first_name, ' ', s.last_name) LIKE ? OR CONCAT(s.last_name, ', ', s.first_name) LIKE ?)";
            // Add the parameter for each condition (6 times for each part)
            for ($i = 0; $i < 6; $i++) {
                $params[] = $part;
            }
        }
    }
    
    if (!empty($whereConditions)) {
        // Combine all conditions with AND
        $whereClause = implode(' AND ', $whereConditions);
        
        $stmt = $pdo->prepare("
            SELECT s.*, d.name as department_name 
            FROM students s 
            LEFT JOIN departments d ON s.department_id = d.id 
            WHERE $whereClause
            ORDER BY s.last_name, s.first_name
        ");
        
        $stmt->execute($params);
        $searchResults = $stmt->fetchAll();
    }
}

// Handle department creation
if (!empty($_POST['name'])) {
    $name = trim($_POST['name']);
    if ($name) { 
        $pdo->prepare("INSERT INTO departments(name) VALUES(?)")->execute([$name]); 
    }
}

// Handle student operations if department is selected
$selectedDept = null;
$deptStudents = [];
$editStudent = null;
$editMode = false;
$selectedYear = isset($_GET['year']) ? $_GET['year'] : 'all';
$viewStudent = null;
$viewMode = false;

if (isset($_GET['dept'])) {
    $deptId = $_GET['dept'];
    $stmt = $pdo->prepare("SELECT * FROM departments WHERE id = ?");
    $stmt->execute([$deptId]);
    $selectedDept = $stmt->fetch();
    
    // Get students for this department with year level filtering
    $yearFilter = '';
    $params = [$deptId];
    
    if ($selectedYear !== 'all') {
        $yearFilter = " AND s.year_level = ?";
        $params[] = $selectedYear;
    }
    
    $stmt = $pdo->prepare("
        SELECT s.*, d.name as department_name 
        FROM students s 
        LEFT JOIN departments d ON s.department_id = d.id 
        WHERE s.department_id = ? $yearFilter
        ORDER BY s.year_level, s.last_name, s.first_name
    ");
    $stmt->execute($params);
    $deptStudents = $stmt->fetchAll();
}

// Handle student viewing
if (isset($_GET['view'])) {
    $viewMode = true;
    $stmt = $pdo->prepare("SELECT * FROM students WHERE student_id = ?");
    $stmt->execute([$_GET['view']]);
    $viewStudent = $stmt->fetch();
    
    if ($viewStudent && $viewStudent['department_id']) {
        $stmt = $pdo->prepare("SELECT * FROM departments WHERE id = ?");
        $stmt->execute([$viewStudent['department_id']]);
        $selectedDept = $stmt->fetch();
    }
}

// Handle student editing
if (isset($_GET['edit'])) {
    $editMode = true;
    $stmt = $pdo->prepare("SELECT * FROM students WHERE student_id = ?");
    $stmt->execute([$_GET['edit']]);
    $editStudent = $stmt->fetch();
    
    if ($editStudent && $editStudent['department_id']) {
        $stmt = $pdo->prepare("SELECT * FROM departments WHERE id = ?");
        $stmt->execute([$editStudent['department_id']]);
        $selectedDept = $stmt->fetch();
    }
}

// Handle form submission for both add and edit student with photo upload
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['student_id'])) {
    $sid = trim($_POST['student_id']);
    $first = trim($_POST['first_name']);
    $last  = trim($_POST['last_name']);
    $mid   = trim($_POST['middle_initial'] ?? '');
    $dept  = isset($_POST['department_id']) && $_POST['department_id'] !== '' ? $_POST['department_id'] : null;
    $uid   = trim($_POST['rfid_uid'] ?? '');
    $contact = trim($_POST['contact_number'] ?? '');
    $course = trim($_POST['course'] ?? '');
    $emergency_name = trim($_POST['emergency_contact_name'] ?? '');
    $emergency_number = trim($_POST['emergency_contact_number'] ?? '');
    $year_level = isset($_POST['year_level']) ? $_POST['year_level'] : null;
    $gender = isset($_POST['gender']) ? trim($_POST['gender']) : null;
    
    // Handle photo upload
    $photoPath = isset($_POST['existing_photo']) && !empty($_POST['existing_photo']) ? $_POST['existing_photo'] : null;
    
    if (isset($_FILES['student_photo']) && $_FILES['student_photo']['error'] === UPLOAD_ERR_OK) {
        $file = $_FILES['student_photo'];
        $fileName = basename($file['name']);
        $fileTmp = $file['tmp_name'];
        $fileSize = $file['size'];
        $fileExt = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
        
        // Check if file is an image using MIME type
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = finfo_file($finfo, $fileTmp);
        finfo_close($finfo);
        
        $allowedMimes = [
            'image/jpeg',
            'image/png',
            'image/gif',
            'image/bmp',
            'image/webp',
            'image/tiff',
            'image/svg+xml'
        ];
        
        // Validate file
        if (in_array($mime, $allowedMimes) || in_array($fileExt, $allowedTypes)) {
            if ($fileSize <= $maxFileSize) {
                // Generate unique filename
                $newFileName = $sid . '_' . time() . '.' . $fileExt;
                $targetPath = $uploadDir . $newFileName;
                
                if (move_uploaded_file($fileTmp, $targetPath)) {
                    // Delete old photo if exists
                    if ($photoPath && file_exists($photoPath) && $photoPath !== $targetPath) {
                        unlink($photoPath);
                    }
                    $photoPath = $targetPath;
                } else {
                    $error = "Failed to upload photo. Please try again.";
                }
            } else {
                $error = "File is too large. Maximum size is 10MB.";
            }
        } else {
            $error = "Invalid file type. Only image files are allowed.";
        }
    } elseif (isset($_FILES['student_photo']) && $_FILES['student_photo']['error'] !== UPLOAD_ERR_NO_FILE) {
        // Handle other upload errors
        switch ($_FILES['student_photo']['error']) {
            case UPLOAD_ERR_INI_SIZE:
            case UPLOAD_ERR_FORM_SIZE:
                $error = "File is too large. Maximum size is 10MB.";
                break;
            case UPLOAD_ERR_PARTIAL:
                $error = "File was only partially uploaded.";
                break;
            case UPLOAD_ERR_NO_TMP_DIR:
                $error = "Missing temporary folder.";
                break;
            case UPLOAD_ERR_CANT_WRITE:
                $error = "Failed to write file to disk.";
                break;
            case UPLOAD_ERR_EXTENSION:
                $error = "File upload stopped by extension.";
                break;
            default:
                $error = "Unknown upload error.";
        }
    }

    if ($sid && $first && $last && empty($error)) {
        try {
            // Check if table needs to be altered for photo field
            $checkPhoto = $pdo->query("SHOW COLUMNS FROM students LIKE 'photo_path'");
            if ($checkPhoto->rowCount() == 0) {
                $pdo->exec("ALTER TABLE students ADD COLUMN photo_path VARCHAR(255)");
            }
            
            // Check if table needs to be altered for year_level field
            $checkYearLevel = $pdo->query("SHOW COLUMNS FROM students LIKE 'year_level'");
            if ($checkYearLevel->rowCount() == 0) {
                $pdo->exec("ALTER TABLE students ADD COLUMN year_level VARCHAR(20)");
            }
            
            // Check if table needs to be altered for gender field
            $checkGender = $pdo->query("SHOW COLUMNS FROM students LIKE 'gender'");
            if ($checkGender->rowCount() == 0) {
                $pdo->exec("ALTER TABLE students ADD COLUMN gender VARCHAR(10)");
            }
            
            // Check if table needs to be altered for other fields
            $checkColumns = $pdo->query("SHOW COLUMNS FROM students LIKE 'contact_number'");
            if ($checkColumns->rowCount() == 0) {
                $pdo->exec("ALTER TABLE students 
                            ADD COLUMN contact_number VARCHAR(20),
                            ADD COLUMN course VARCHAR(100),
                            ADD COLUMN emergency_contact_name VARCHAR(100),
                            ADD COLUMN emergency_contact_number VARCHAR(20)");
            }
            
            if (isset($_POST['edit_mode'])) {
                // Update existing student
                $stmt = $pdo->prepare("UPDATE students SET 
                    first_name = ?, last_name = ?, middle_initial = ?, 
                    department_id = ?, rfid_uid = ?, contact_number = ?, 
                    course = ?, emergency_contact_name = ?, emergency_contact_number = ?,
                    year_level = ?, gender = ?, photo_path = ?
                    WHERE student_id = ?");
                
                $stmt->execute([$first, $last, $mid ?: null, $dept, $uid ?: null, 
                               $contact, $course, $emergency_name, $emergency_number, 
                               $year_level, $gender, $photoPath, $sid]);
                $msg = "Student $sid updated successfully!";
            } else {
                // Add new student
                $stmt = $pdo->prepare("INSERT INTO students 
                    (student_id, first_name, last_name, middle_initial, department_id, rfid_uid, 
                     contact_number, course, emergency_contact_name, emergency_contact_number, 
                     year_level, gender, photo_path)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE
                    first_name = VALUES(first_name), 
                    last_name = VALUES(last_name), 
                    middle_initial = VALUES(middle_initial), 
                    department_id = VALUES(department_id), 
                    rfid_uid = VALUES(rfid_uid), 
                    contact_number = VALUES(contact_number), 
                    course = VALUES(course), 
                    emergency_contact_name = VALUES(emergency_contact_name), 
                    emergency_contact_number = VALUES(emergency_contact_number),
                    year_level = VALUES(year_level),
                    gender = VALUES(gender),
                    photo_path = VALUES(photo_path)");
                
                $stmt->execute([$sid, $first, $last, $mid ?: null, $dept, $uid ?: null, 
                               $contact, $course, $emergency_name, $emergency_number, 
                               $year_level, $gender, $photoPath]);
                $msg = "Student $sid registered successfully!";
            }
            
            // Redirect to avoid form resubmission
            ob_end_clean(); // Clean the output buffer before redirect
            header("Location: departments.php?dept=" . $dept . "&year=" . $selectedYear);
            exit();
            
        } catch (PDOException $e) {
            $error = "Database error: " . $e->getMessage();
        }
    }
}

// Handle student deletion
if (isset($_GET['delete'])) {
    $studentId = $_GET['delete'];
    $stmt = $pdo->prepare("SELECT department_id, photo_path FROM students WHERE student_id = ?");
    $stmt->execute([$studentId]);
    $student = $stmt->fetch();
    
    // Delete photo if exists
    if (!empty($student['photo_path']) && file_exists($student['photo_path'])) {
        unlink($student['photo_path']);
    }
    
    $stmt = $pdo->prepare("DELETE FROM students WHERE student_id = ?");
    if ($stmt->execute([$studentId])) {
        ob_end_clean(); // Clean the output buffer before redirect
        header("Location: departments.php?dept=" . $student['department_id'] . "&year=" . $selectedYear);
        exit();
    } else {
        $error = "Error deleting student.";
    }
}

// Get all departments
$depts = $pdo->query("SELECT * FROM departments ORDER BY name")->fetchAll();

// Get students count per department and year level
$studentCounts = [];
$yearLevelCounts = [];

foreach ($depts as $dept) {
    // Total count
    $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM students WHERE department_id = ?");
    $stmt->execute([$dept['id']]);
    $studentCounts[$dept['id']] = $stmt->fetch()['count'];
    
    // Year level counts - MODIFIED: Only Industrial Technology gets 5th year
    $isIndustrialTech = (strpos($dept['name'], 'Industrial Technology') !== false);
    $maxYear = $isIndustrialTech ? 5 : 4;
    
    $yearLevelCounts[$dept['id']] = [
        '1st Year' => 0,
        '2nd Year' => 0,
        '3rd Year' => 0,
        '4th Year' => 0
    ];
    
    // Add 5th year only for Industrial Technology
    if ($maxYear == 5) {
        $yearLevelCounts[$dept['id']]['5th Year'] = 0;
    }
    
    $yearLevelCounts[$dept['id']]['All'] = $studentCounts[$dept['id']];
    
    for ($i = 1; $i <= $maxYear; $i++) {
        $yearLabel = $i . ($i == 1 ? 'st' : ($i == 2 ? 'nd' : ($i == 3 ? 'rd' : 'th'))) . ' Year';
        $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM students WHERE department_id = ? AND year_level = ?");
        $stmt->execute([$dept['id'], $yearLabel]);
        $yearLevelCounts[$dept['id']][$yearLabel] = $stmt->fetch()['count'];
    }
}

// Get all students with their departments
$students = $pdo->query("
    SELECT s.student_id, s.first_name, s.last_name, s.middle_initial, s.year_level, s.gender, s.photo_path, d.name as department_name
    FROM students s 
    LEFT JOIN departments d ON s.department_id = d.id 
    ORDER BY d.name, s.year_level, s.last_name, s.first_name
")->fetchAll();

// Count unassigned students
$unassignedCount = count(array_filter($students, function($student) {
    return empty($student['department_name']);
}));

// Get statistics
$totalStudents = count($students);
$assignedStudents = count(array_filter($students, function($student) {
    return !empty($student['department_name']);
}));

// Gender statistics
$maleCount = count(array_filter($students, function($student) {
    return isset($student['gender']) && strtolower($student['gender']) === 'male';
}));
$femaleCount = count(array_filter($students, function($student) {
    return isset($student['gender']) && strtolower($student['gender']) === 'female';
}));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Department Management - RFID Monitoring System</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="styles/departments.css">
    <style>
        /* Enhanced Professional Button Styles */
        .dept-card {
            background: linear-gradient(145deg, #ffffff 0%, #f8fafc 100%);
            border-radius: 12px;
            padding: 2rem;
            box-shadow: 
                0 4px 6px -1px rgba(0, 0, 0, 0.1),
                0 2px 4px -1px rgba(0, 0, 0, 0.06);
            border: 1px solid #e2e8f0;
            transition: all 0.3s ease;
            text-decoration: none;
            color: inherit;
            display: block;
            position: relative;
            overflow: hidden;
        }

        .dept-card:hover {
            transform: translateY(-4px);
            box-shadow: 
                0 10px 15px -3px rgba(0, 0, 0, 0.1),
                0 4px 6px -2px rgba(0, 0, 0, 0.05);
            border-color: #3b82f6;
        }

        .dept-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 1.5rem;
            position: relative;
            z-index: 2;
        }

        .dept-title {
            font-size: 1.375rem;
            font-weight: 700;
            color: #1e293b;
            display: flex;
            align-items: center;
            gap: 0.75rem;
            line-height: 1.3;
        }

        .dept-title i {
            font-size: 1.75rem;
            color: #3b82f6;
        }

        .student-count {
            background: #3b82f6;
            color: white;
            padding: 0.5rem 1rem;
            border-radius: 8px;
            font-size: 0.875rem;
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            min-width: 70px;
            justify-content: center;
        }

        .dept-card p {
            color: #64748b;
            font-size: 0.95rem;
            line-height: 1.6;
            margin: 0;
            position: relative;
            z-index: 2;
        }

        /* Year Level Filter Styles */
        .year-filter {
            display: flex;
            gap: 0.5rem;
            margin: 1.5rem 0;
            flex-wrap: wrap;
        }

        .year-btn {
            padding: 0.75rem 1.5rem;
            border: 2px solid #e2e8f0;
            border-radius: 8px;
            background: white;
            color: #64748b;
            font-weight: 600;
            text-decoration: none;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .year-btn:hover {
            border-color: #3b82f6;
            color: #3b82f6;
            transform: translateY(-2px);
        }

        .year-btn.active {
            background: #3b82f6;
            color: white;
            border-color: #3b82f6;
        }

        .year-btn .count {
            background: rgba(255, 255, 255, 0.2);
            padding: 0.25rem 0.5rem;
            border-radius: 4px;
            font-size: 0.75rem;
        }

        .year-btn:not(.active) .count {
            background: #f1f5f9;
            color: #64748b;
        }

        /* Enhanced Action Button */
        .dept-btn {
            background: #3b82f6;
            color: white;
            border: none;
            border-radius: 8px;
            padding: 1rem 1.5rem;
            font-weight: 600;
            font-size: 1rem;
            cursor: pointer;
            transition: all 0.3s ease;
            display: inline-flex;
            align-items: center;
            gap: 0.75rem;
            text-decoration: none;
        }

        .dept-btn:hover {
            background: #2563eb;
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(37, 99, 235, 0.2);
        }

        /* Enhanced Department Grid */
        .dept-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(340px, 1fr));
            gap: 1.5rem;
            margin-top: 2rem;
        }

        /* Professional Card Enhancements */
        .card {
            background: white;
            border-radius: 12px;
            box-shadow: 
                0 4px 6px -1px rgba(0, 0, 0, 0.1),
                0 2px 4px -1px rgba(0, 0, 0, 0.06);
            padding: 2rem;
            margin-bottom: 2rem;
            border: 1px solid #e2e8f0;
            position: relative;
        }

        /* Enhanced Stats Cards */
        .stat-card {
            background: white;
            padding: 1.5rem;
            border-radius: 12px;
            box-shadow: 
                0 4px 6px -1px rgba(0, 0, 0, 0.1),
                0 2px 4px -1px rgba(0, 0, 0, 0.06);
            border-left: 4px solid #3b82f6;
            transition: all 0.3s ease;
            position: relative;
        }

        .stat-card:hover {
            transform: translateY(-4px);
            box-shadow: 
                0 10px 15px -3px rgba(0, 0, 0, 0.1),
                0 4px 6px -2px rgba(0, 0, 0, 0.05);
        }

        .stat-icon {
            font-size: 2rem;
            color: #3b82f6;
            margin-bottom: 1rem;
        }

        .stat-number {
            font-size: 2rem;
            font-weight: 700;
            color: #1e293b;
            margin-bottom: 0.5rem;
        }

        .stat-label {
            font-size: 0.875rem;
            color: #64748b;
            font-weight: 500;
        }

        /* Gender-specific styling */
        .gender-male {
            color: #3b82f6;
            font-weight: 600;
        }
        
        .gender-female {
            color: #ec4899;
            font-weight: 600;
        }

        /* Action Buttons */
        .btn {
            padding: 0.5rem 1rem;
            border: none;
            border-radius: 6px;
            font-weight: 600;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            transition: all 0.3s ease;
            cursor: pointer;
            font-size: 0.875rem;
        }

        .btn-sm {
            padding: 0.4rem 0.8rem;
            font-size: 0.8rem;
        }

        .btn-primary {
            background: #3b82f6;
            color: white;
        }

        .btn-primary:hover {
            background: #2563eb;
            transform: translateY(-2px);
        }

        .btn-info {
            background: #06b6d4;
            color: white;
        }

        .btn-info:hover {
            background: #0891b2;
            transform: translateY(-2px);
        }

        .btn-danger {
            background: #ef4444;
            color: white;
        }

        .btn-danger:hover {
            background: #dc2626;
            transform: translateY(-2px);
        }

        .btn-outline {
            background: transparent;
            border: 2px solid #e2e8f0;
            color: #64748b;
        }

        .btn-outline:hover {
            border-color: #3b82f6;
            color: #3b82f6;
        }

        .action-cell {
            display: flex;
            gap: 0.5rem;
            flex-wrap: wrap;
        }

        /* Gender select styling */
        .gender-options {
            display: flex;
            gap: 1rem;
            margin-top: 0.5rem;
        }

        .gender-option {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.75rem 1.5rem;
            border: 2px solid #e2e8f0;
            border-radius: 8px;
            background: white;
            cursor: pointer;
            transition: all 0.3s ease;
            flex: 1;
            justify-content: center;
        }

        .gender-option:hover {
            border-color: #9ca3af;
        }

        .gender-option.selected {
            border-color: #3b82f6;
            background: #eff6ff;
            color: #3b82f6;
        }

        .gender-option.male.selected {
            border-color: #3b82f6;
            background: #eff6ff;
            color: #3b82f6;
        }

        .gender-option.female.selected {
            border-color: #ec4899;
            background: #fdf2f8;
            color: #ec4899;
        }

        .gender-option i {
            font-size: 1.2rem;
        }

        /* Photo upload styling */
        .photo-upload-container {
            display: flex;
            align-items: center;
            gap: 2rem;
            margin-bottom: 2rem;
            padding: 1.5rem;
            background: #f8fafc;
            border-radius: 12px;
            border: 2px dashed #e2e8f0;
        }

        .photo-preview {
            width: 150px;
            height: 150px;
            border-radius: 8px;
            overflow: hidden;
            border: 2px solid #e2e8f0;
            background: #ffffff;
            display: flex;
            align-items: center;
            justify-content: center;
            position: relative;
        }

        .photo-preview img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .photo-upload-box {
            flex: 1;
        }

        .photo-upload-label {
            display: block;
            padding: 2rem;
            border: 2px dashed #e2e8f0;
            border-radius: 8px;
            text-align: center;
            cursor: pointer;
            transition: all 0.3s ease;
            background: white;
        }

        .photo-upload-label:hover {
            border-color: #3b82f6;
            background: #eff6ff;
            transform: translateY(-2px);
        }

        .photo-upload-label i {
            font-size: 3rem;
            color: #64748b;
            margin-bottom: 1rem;
        }

        .photo-upload-label div {
            font-size: 1.1rem;
            font-weight: 600;
            color: #1e293b;
            margin-bottom: 0.5rem;
        }

        .photo-info {
            font-size: 0.875rem;
            color: #64748b;
            margin-top: 0.5rem;
        }

        .photo-upload-input {
            display: none;
        }

        /* Remove photo button */
        .remove-photo-btn {
            position: absolute;
            top: 5px;
            right: 5px;
            background: rgba(239, 68, 68, 0.9);
            color: white;
            border: none;
            border-radius: 50%;
            width: 30px;
            height: 30px;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            font-size: 0.875rem;
            transition: all 0.3s ease;
            z-index: 10;
        }

        .remove-photo-btn:hover {
            background: #dc2626;
            transform: scale(1.1);
        }

        /* Student photo in table and view */
        .student-photo {
            width: 40px;
            height: 40px;
            border-radius: 4px;
            object-fit: cover;
            border: 1px solid #e2e8f0;
        }

        .student-photo-large {
            width: 150px;
            height: 150px;
            border-radius: 8px;
            object-fit: cover;
            border: 2px solid #e2e8f0;
        }

        /* Student info grid in view mode */
        .student-info-grid {
            display: grid;
            gap: 2rem;
        }

        .info-section {
            background: #f8fafc;
            padding: 1.5rem;
            border-radius: 8px;
            border-left: 4px solid #3b82f6;
        }

        .info-title {
            font-size: 1.25rem;
            font-weight: 600;
            color: #1e293b;
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
            gap: 1rem;
        }

        .info-item {
            display: flex;
            flex-direction: column;
            gap: 0.25rem;
        }

        .info-item label {
            font-size: 0.875rem;
            color: #64748b;
            font-weight: 500;
        }

        .info-item span {
            font-size: 1rem;
            color: #1e293b;
            font-weight: 500;
        }

        /* Responsive Design */
        @media (max-width: 768px) {
            .dept-grid {
                grid-template-columns: 1fr;
                gap: 1rem;
            }
            
            .dept-card {
                padding: 1.5rem;
            }
            
            .dept-header {
                flex-direction: column;
                gap: 1rem;
                align-items: flex-start;
            }
            
            .student-count {
                align-self: flex-start;
            }
            
            .dept-btn {
                width: 100%;
                justify-content: center;
                padding: 1rem;
            }
            
            .year-filter {
                justify-content: center;
            }
            
            .year-btn {
                flex: 1;
                min-width: 120px;
                justify-content: center;
            }
            
            .action-cell {
                flex-direction: column;
            }
            
            .gender-options {
                flex-direction: column;
            }
            
            .photo-upload-container {
                flex-direction: column;
                align-items: center;
                padding: 1rem;
            }
            
            .photo-preview {
                width: 120px;
                height: 120px;
            }
            
            .photo-upload-label {
                padding: 1.5rem;
            }
            
            .photo-upload-label i {
                font-size: 2.5rem;
            }
            
            .info-grid {
                grid-template-columns: 1fr;
            }
        }

        /* Table styling */
        .table-container {
            overflow-x: auto;
            margin-top: 1rem;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            background: white;
            border-radius: 8px;
            overflow: hidden;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
        }

        thead {
            background: #f8fafc;
        }

        th {
            padding: 1rem;
            text-align: left;
            font-weight: 600;
            color: #1e293b;
            border-bottom: 2px solid #e2e8f0;
            font-size: 0.875rem;
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }

        td {
            padding: 1rem;
            border-bottom: 1px solid #e2e8f0;
            color: #1e293b;
        }

        tbody tr:hover {
            background: #f8fafc;
        }

        /* Form styling */
        .form-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1.5rem;
            margin-top: 1rem;
        }

        .form-group {
            display: flex;
            flex-direction: column;
        }

        .form-label {
            font-size: 0.875rem;
            font-weight: 600;
            color: #1e293b;
            margin-bottom: 0.5rem;
        }

        .form-control {
            padding: 0.75rem 1rem;
            border: 2px solid #e2e8f0;
            border-radius: 6px;
            font-size: 1rem;
            transition: all 0.3s ease;
            background: white;
        }

        .form-control:focus {
            outline: none;
            border-color: #3b82f6;
            box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1);
        }

        .alert {
            padding: 1rem;
            border-radius: 8px;
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .alert-success {
            background: #dcfce7;
            border: 1px solid #86efac;
            color: #166534;
        }

        .alert-error {
            background: #fee2e2;
            border: 1px solid #fca5a5;
            color: #991b1b;
        }

        .empty-state {
            text-align: center;
            padding: 3rem;
            color: #64748b;
        }

        .empty-state i {
            font-size: 3rem;
            color: #cbd5e1;
            margin-bottom: 1rem;
        }

        .empty-state h3 {
            font-size: 1.5rem;
            color: #475569;
            margin-bottom: 0.5rem;
        }

        /* File upload status */
        .file-status {
            margin-top: 0.5rem;
            font-size: 0.875rem;
            color: #64748b;
        }

        .file-status.success {
            color: #166534;
        }

        .file-status.error {
            color: #991b1b;
        }
    </style>
</head>
<body>
    <div class="container">
        <!-- Main Content -->
        <div class="main-content">
            <div class="header">
                <h1 class="page-title">
                    <i class="fas fa-building"></i>
                    Department Management
                </h1>
                <div class="action-buttons">
                    <a href="students.php" class="dept-btn">
                        <i class="fas fa-user-graduate"></i> Manage Students
                    </a>
                </div>
            </div>
            
            <?php if(!empty($msg)): ?>
                <div class="alert alert-success">
                    <i class="fas fa-check-circle"></i> <?= htmlspecialchars($msg) ?>
                </div>
            <?php endif; ?>
            
            <?php if(!empty($error)): ?>
                <div class="alert alert-error">
                    <i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($error) ?>
                </div>
            <?php endif; ?>
            
            <!-- Search Bar -->
            <div class="search-container">
                <form method="get" class="search-form">
                    <div style="position: relative; flex: 1;">
                        <i class="fas fa-search search-icon"></i>
                        <input type="text" name="search" class="search-input" 
                            placeholder="Search students by ID, name, or RFID..." 
                            value="<?= htmlspecialchars($searchTerm) ?>">
                    </div>
                    <button type="submit" class="search-btn">Search</button>
                </form>
                <?php if (!empty($searchTerm)): ?>
                    <a href="departments.php" class="clear-search">
                        <i class="fas fa-times"></i> Clear search and show all departments
                    </a>
                <?php endif; ?>
            </div>
            
            <!-- Breadcrumb Navigation -->
            <?php if ($selectedDept): ?>
                <div class="breadcrumb">
                    <a href="departments.php"><i class="fas fa-home"></i> Departments</a>
                    <i class="fas fa-chevron-right"></i>
                    <span><?= htmlspecialchars($selectedDept['name']) ?></span>
                </div>
            <?php endif; ?>
            
            <!-- Show search results if search was performed -->
            <?php if (!empty($searchTerm)): ?>
                <div class="card search-results">
                    <div class="card-header">
                        <h2 class="card-title">
                            <i class="fas fa-search"></i>
                            Search Results
                        </h2>
                        <span class="badge badge-success"><?= count($searchResults) ?> results</span>
                    </div>
                    
                    <?php if (count($searchResults) > 0): ?>
                        <div class="results-count">
                            Found <?= count($searchResults) ?> student(s) matching "<?= htmlspecialchars($searchTerm) ?>"
                        </div>
                        <div class="table-container">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Photo</th>
                                        <th>ID</th>
                                        <th>Name</th>
                                        <th>Year Level</th>
                                        <th>Gender</th>
                                        <th>Department</th>
                                        <th>Contact</th>
                                        <th>RFID</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($searchResults as $student): ?>
                                        <tr>
                                            <td>
                                                <?php if (!empty($student['photo_path']) && file_exists($student['photo_path'])): ?>
                                                    <img src="<?= htmlspecialchars($student['photo_path']) ?>" alt="Student Photo" class="student-photo">
                                                <?php else: ?>
                                                    <div style="width: 40px; height: 40px; background: #f1f5f9; border-radius: 4px; display: flex; align-items: center; justify-content: center;">
                                                        <i class="fas fa-user text-gray-400"></i>
                                                    </div>
                                                <?php endif; ?>
                                            </td>
                                            <td><strong><?= $student['student_id'] ?></strong></td>
                                            <td>
                                                <?= htmlspecialchars($student['last_name']) ?>, 
                                                <?= htmlspecialchars($student['first_name']) ?>
                                                <?= !empty($student['middle_initial']) ? htmlspecialchars($student['middle_initial']) . '.' : '' ?>
                                            </td>
                                            <td><?= !empty($student['year_level']) ? htmlspecialchars($student['year_level']) : '—' ?></td>
                                            <td>
                                                <?php if (!empty($student['gender'])): ?>
                                                    <?php if (strtolower($student['gender']) === 'male'): ?>
                                                        <span class="gender-male"><i class="fas fa-mars"></i> Male</span>
                                                    <?php elseif (strtolower($student['gender']) === 'female'): ?>
                                                        <span class="gender-female"><i class="fas fa-venus"></i> Female</span>
                                                    <?php else: ?>
                                                        <?= htmlspecialchars($student['gender']) ?>
                                                    <?php endif; ?>
                                                <?php else: ?>
                                                    —
                                                <?php endif; ?>
                                            </td>
                                            <td><?= !empty($student['department_name']) ? htmlspecialchars($student['department_name']) : '—' ?></td>
                                            <td><?= !empty($student['contact_number']) ? htmlspecialchars($student['contact_number']) : '—' ?></td>
                                            <td><?= !empty($student['rfid_uid']) ? htmlspecialchars($student['rfid_uid']) : '—' ?></td>
                                            <td class="action-cell">
                                                <a href="?dept=<?= $student['department_id'] ?>&view=<?= $student['student_id'] ?>" class="btn btn-info btn-sm">
                                                    <i class="fas fa-eye"></i> View
                                                </a>
                                                <?php if (!empty($student['department_id'])): ?>
                                                    <a href="?dept=<?= $student['department_id'] ?>&edit=<?= $student['student_id'] ?>" class="btn btn-primary btn-sm">
                                                        <i class="fas fa-edit"></i> Edit
                                                    </a>
                                                <?php else: ?>
                                                    <a href="students.php?edit=<?= $student['student_id'] ?>" class="btn btn-primary btn-sm">
                                                        <i class="fas fa-edit"></i> Edit
                                                    </a>
                                                <?php endif; ?>
                                                <a href="?delete=<?= $student['student_id'] ?>" class="btn btn-danger btn-sm" 
                                                    onclick="return confirm('Are you sure you want to delete <?= htmlspecialchars($student['first_name'] . ' ' . $student['last_name']) ?>?')">
                                                    <i class="fas fa-trash"></i> Delete
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <div class="empty-state">
                            <i class="fas fa-search"></i>
                            <h3>No Students Found</h3>
                            <p>No students found matching "<?= htmlspecialchars($searchTerm) ?>"</p>
                            <p>Try searching with different terms or <a href="departments.php">view all departments</a></p>
                        </div>
                    <?php endif; ?>
                </div>
            
            <?php elseif (!$selectedDept): ?>
            <!-- Regular department view when no search is performed -->
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="fas fa-building"></i>
                    </div>
                    <div class="stat-number"><?= count($depts) ?></div>
                    <div class="stat-label">Total Departments</div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="fas fa-users"></i>
                    </div>
                    <div class="stat-number"><?= $totalStudents ?></div>
                    <div class="stat-label">Total Students</div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="fas fa-user-check"></i>
                    </div>
                    <div class="stat-number"><?= $assignedStudents ?></div>
                    <div class="stat-label">Assigned to Departments</div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="fas fa-venus-mars"></i>
                    </div>
                    <div class="stat-number"><?= $maleCount ?> / <?= $femaleCount ?></div>
                    <div class="stat-label">Male / Female</div>
                </div>
            </div>
            
            <div class="card">
                <div class="card-header">
                    <h2 class="card-title">
                        <i class="fas fa-plus-circle"></i>
                        Create New Department
                    </h2>
                </div>
                
                <form method="post" class="form-grid">
                    <div class="form-group">
                        <input type="text" name="name" class="form-control" placeholder="Enter department name" required>
                    </div>
                    <div class="form-group">
                        <button type="submit" class="dept-btn">
                            <i class="fas fa-plus"></i> Create Department
                        </button>
                    </div>
                </form>
            </div>
            
            <div class="card">
                <div class="card-header">
                    <h2 class="card-title">
                        <i class="fas fa-list-ol"></i>
                        Departments
                    </h2>
                    <span class="badge badge-success"><?= count($depts) ?> departments</span>
                </div>
                
                <?php if (count($depts) > 0): ?>
                    <div class="dept-grid">
                        <?php foreach ($depts as $dept): ?>
                            <a href="?dept=<?= $dept['id'] ?>" class="dept-card">
                                <div class="dept-header">
                                    <div class="dept-title">
                                        <i class="fas fa-building"></i> <?= htmlspecialchars($dept['name']) ?>
                                    </div>
                                    <div class="student-count">
                                        <i class="fas fa-users"></i> <?= $studentCounts[$dept['id']] ?>
                                    </div>
                                </div>
                                <div class="year-breakdown">
                                    <?php 
                                    // MODIFIED: Show only relevant years for each department
                                    $isIndustrialTech = (strpos($dept['name'], 'Industrial Technology') !== false);
                                    $maxYear = $isIndustrialTech ? 5 : 4;
                                    
                                    for ($i = 1; $i <= $maxYear; $i++): 
                                        $yearLabel = $i . ($i == 1 ? 'st' : ($i == 2 ? 'nd' : ($i == 3 ? 'rd' : 'th'))) . ' Year';
                                        if ($yearLevelCounts[$dept['id']][$yearLabel] > 0): ?>
                                            <small style="display: block; margin: 0.25rem 0; color: #64748b;">
                                                <?= $yearLabel ?>: <?= $yearLevelCounts[$dept['id']][$yearLabel] ?> students
                                            </small>
                                        <?php endif;
                                    endfor; ?>
                                </div>
                                <p>Click to view and manage students by year level</p>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="empty-state">
                        <i class="fas fa-building"></i>
                        <h3>No Departments Yet</h3>
                        <p>Create your first department using the form above.</p>
                    </div>
                <?php endif; ?>
            </div>
            
            <?php if ($unassignedCount > 0): ?>
            <div class="card">
                <div class="card-header">
                    <h2 class="card-title">
                        <i class="fas fa-user-times"></i>
                        Students Needing Department Assignment
                    </h2>
                    <span class="badge badge-warning"><?= $unassignedCount ?> students</span>
                </div>
                
                <div class="table-container">
                    <table>
                        <thead>
                            <tr>
                                <th>Photo</th>
                                <th>ID</th>
                                <th>Name</th>
                                <th>Year Level</th>
                                <th>Gender</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            $noDeptStudents = array_filter($students, function($student) {
                                return empty($student['department_name']);
                            });
                            ?>
                            
                            <?php foreach ($noDeptStudents as $student): ?>
                                <tr>
                                    <td>
                                        <?php if (!empty($student['photo_path']) && file_exists($student['photo_path'])): ?>
                                            <img src="<?= htmlspecialchars($student['photo_path']) ?>" alt="Student Photo" class="student-photo">
                                        <?php else: ?>
                                            <div style="width: 40px; height: 40px; background: #f1f5f9; border-radius: 4px; display: flex; align-items: center; justify-content: center;">
                                                <i class="fas fa-user text-gray-400"></i>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td><strong><?= $student['student_id'] ?></strong></td>
                                    <td>
                                        <?= htmlspecialchars($student['last_name']) ?>, 
                                        <?= htmlspecialchars($student['first_name']) ?>
                                        <?= !empty($student['middle_initial']) ? htmlspecialchars($student['middle_initial']) . '.' : '' ?>
                                    </td>
                                    <td><?= !empty($student['year_level']) ? htmlspecialchars($student['year_level']) : '—' ?></td>
                                    <td>
                                        <?php if (!empty($student['gender'])): ?>
                                            <?php if (strtolower($student['gender']) === 'male'): ?>
                                                <span class="gender-male"><i class="fas fa-mars"></i> Male</span>
                                            <?php elseif (strtolower($student['gender']) === 'female'): ?>
                                                <span class="gender-female"><i class="fas fa-venus"></i> Female</span>
                                            <?php else: ?>
                                                <?= htmlspecialchars($student['gender']) ?>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            —
                                        <?php endif; ?>
                                    </td>
                                    <td class="action-cell">
                                        <a href="students.php?view=<?= $student['student_id'] ?>" class="btn btn-info btn-sm">
                                            <i class="fas fa-eye"></i> View
                                        </a>
                                        <a href="students.php?edit=<?= $student['student_id'] ?>" class="dept-btn" style="padding: 0.75rem 1.5rem; font-size: 0.875rem;">
                                            <i class="fas fa-edit"></i> Assign Department
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <?php endif; ?>
            
            <?php else: ?>
            <!-- Department Detail View -->
            <div class="card">
                <div class="card-header">
                    <h2 class="card-title">
                        <i class="fas fa-building"></i>
                        <?= htmlspecialchars($selectedDept['name']) ?> Department
                    </h2>
                    <div class="action-buttons">
                        <a href="departments.php" class="btn btn-outline">
                            <i class="fas fa-arrow-left"></i> Back to Departments
                        </a>
                        <a href="students.php" class="dept-btn">
                            <i class="fas fa-plus"></i> Add Student
                        </a>
                    </div>
                </div>
                
                <!-- Year Level Filter - MODIFIED: Only show 5th year for Industrial Technology -->
                <div class="year-filter">
                    <a href="?dept=<?= $selectedDept['id'] ?>&year=all" 
                       class="year-btn <?= $selectedYear === 'all' ? 'active' : '' ?>">
                        All Students
                        <span class="count"><?= $yearLevelCounts[$selectedDept['id']]['All'] ?></span>
                    </a>
                    <?php 
                    // MODIFIED: Determine which years to show based on department
                    $isIndustrialTech = (strpos($selectedDept['name'], 'Industrial Technology') !== false);
                    $maxYear = $isIndustrialTech ? 5 : 4;
                    
                    $years = [];
                    for ($i = 1; $i <= $maxYear; $i++) {
                        $years[] = $i . ($i == 1 ? 'st' : ($i == 2 ? 'nd' : ($i == 3 ? 'rd' : 'th'))) . ' Year';
                    }
                    
                    foreach ($years as $year): 
                    ?>
                        <a href="?dept=<?= $selectedDept['id'] ?>&year=<?= urlencode($year) ?>" 
                           class="year-btn <?= $selectedYear === $year ? 'active' : '' ?>">
                            <?= $year ?>
                            <span class="count"><?= $yearLevelCounts[$selectedDept['id']][$year] ?? 0 ?></span>
                        </a>
                    <?php endforeach; ?>
                </div>
                
                <div class="stats-grid">
                    <div class="stat-card">
                        <div class="stat-icon">
                            <i class="fas fa-users"></i>
                        </div>
                        <div class="stat-number"><?= count($deptStudents) ?></div>
                        <div class="stat-label">
                            <?= $selectedYear === 'all' ? 'Total Students' : $selectedYear . ' Students' ?>
                        </div>
                    </div>
                </div>
                
                <?php if ($viewMode && $viewStudent): ?>
                <!-- View Student Information -->
                <div class="card">
                    <div class="card-header">
                        <h2 class="card-title">
                            <i class="fas fa-user"></i>
                            Student Information: <?= htmlspecialchars($viewStudent['first_name'] . ' ' . $viewStudent['last_name']) ?>
                        </h2>
                        <a href="?dept=<?= $selectedDept['id'] ?>&year=<?= $selectedYear ?>" class="btn btn-outline">
                            <i class="fas fa-arrow-left"></i> Back to Students
                        </a>
                    </div>
                    
                    <div class="student-info-grid">
                        <div class="photo-upload-container" style="justify-content: center;">
                            <div class="photo-preview">
                                <?php if (!empty($viewStudent['photo_path']) && file_exists($viewStudent['photo_path'])): ?>
                                    <img src="<?= htmlspecialchars($viewStudent['photo_path']) ?>" alt="Student Photo" class="student-photo-large">
                                <?php else: ?>
                                    <div style="width: 100%; height: 100%; background: #f1f5f9; display: flex; align-items: center; justify-content: center;">
                                        <i class="fas fa-user text-gray-400" style="font-size: 4rem;"></i>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                        
                        <div class="info-section">
                            <h3 class="info-title">
                                <i class="fas fa-id-card"></i>
                                Basic Information
                            </h3>
                            <div class="info-grid">
                                <div class="info-item">
                                    <label>Student ID:</label>
                                    <span><?= htmlspecialchars($viewStudent['student_id']) ?></span>
                                </div>
                                <div class="info-item">
                                    <label>Full Name:</label>
                                    <span>
                                        <?= htmlspecialchars($viewStudent['first_name']) ?> 
                                        <?= !empty($viewStudent['middle_initial']) ? htmlspecialchars($viewStudent['middle_initial']) . '.' : '' ?> 
                                        <?= htmlspecialchars($viewStudent['last_name']) ?>
                                    </span>
                                </div>
                                <div class="info-item">
                                    <label>Gender:</label>
                                    <span>
                                        <?php if (!empty($viewStudent['gender'])): ?>
                                            <?php if (strtolower($viewStudent['gender']) === 'male'): ?>
                                                <span class="gender-male"><i class="fas fa-mars"></i> Male</span>
                                            <?php elseif (strtolower($viewStudent['gender']) === 'female'): ?>
                                                <span class="gender-female"><i class="fas fa-venus"></i> Female</span>
                                            <?php else: ?>
                                                <?= htmlspecialchars($viewStudent['gender']) ?>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            —
                                        <?php endif; ?>
                                    </span>
                                </div>
                                <div class="info-item">
                                    <label>Year Level:</label>
                                    <span><?= !empty($viewStudent['year_level']) ? htmlspecialchars($viewStudent['year_level']) : '—' ?></span>
                                </div>
                                <div class="info-item">
                                    <label>Department:</label>
                                    <span><?= !empty($selectedDept['name']) ? htmlspecialchars($selectedDept['name']) : '—' ?></span>
                                </div>
                                <div class="info-item">
                                    <label>Course/Major:</label>
                                    <span><?= !empty($viewStudent['course']) ? htmlspecialchars($viewStudent['course']) : '—' ?></span>
                                </div>
                            </div>
                        </div>
                        
                        <div class="info-section">
                            <h3 class="info-title">
                                <i class="fas fa-address-card"></i>
                                Contact Information
                            </h3>
                            <div class="info-grid">
                                <div class="info-item">
                                    <label>Contact Number:</label>
                                    <span><?= !empty($viewStudent['contact_number']) ? htmlspecialchars($viewStudent['contact_number']) : '—' ?></span>
                                </div>
                                <div class="info-item">
                                    <label>RFID Number:</label>
                                    <span><?= !empty($viewStudent['rfid_uid']) ? htmlspecialchars($viewStudent['rfid_uid']) : '—' ?></span>
                                </div>
                            </div>
                        </div>
                        
                        <div class="info-section">
                            <h3 class="info-title">
                                <i class="fas fa-exclamation-triangle"></i>
                                Emergency Contact
                            </h3>
                            <div class="info-grid">
                                <div class="info-item">
                                    <label>Parent/Guardian:</label>
                                    <span><?= !empty($viewStudent['emergency_contact_name']) ? htmlspecialchars($viewStudent['emergency_contact_name']) : '—' ?></span>
                                </div>
                                <div class="info-item">
                                    <label>Emergency Contact Number:</label>
                                    <span><?= !empty($viewStudent['emergency_contact_number']) ? htmlspecialchars($viewStudent['emergency_contact_number']) : '—' ?></span>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div style="margin-top: 2rem; display: flex; gap: 1rem; justify-content: center;">
                        <a href="?dept=<?= $selectedDept['id'] ?>&year=<?= $selectedYear ?>&edit=<?= $viewStudent['student_id'] ?>" class="dept-btn">
                            <i class="fas fa-edit"></i> Edit Student
                        </a>
                        <a href="?dept=<?= $selectedDept['id'] ?>&year=<?= $selectedYear ?>" class="btn btn-outline">
                            <i class="fas fa-times"></i> Close
                        </a>
                    </div>
                </div>
                <?php endif; ?>
                
                <?php if ($editMode && $editStudent): ?>
                <!-- Edit Student Form -->
                <div class="card">
                    <div class="card-header">
                        <h2 class="card-title">
                            <i class="fas fa-user-edit"></i>
                            Edit Student: <?= htmlspecialchars($editStudent['first_name'] . ' ' . $editStudent['last_name']) ?>
                        </h2>
                    </div>
                    
                    <form method="post" enctype="multipart/form-data">
                        <input type="hidden" name="edit_mode" value="1">
                        <?php if (!empty($editStudent['photo_path'])): ?>
                            <input type="hidden" name="existing_photo" value="<?= htmlspecialchars($editStudent['photo_path']) ?>">
                        <?php endif; ?>
                        
                        <!-- Photo Upload Section -->
                        <div class="photo-upload-container">
                            <div class="photo-preview">
                                <?php if (!empty($editStudent['photo_path']) && file_exists($editStudent['photo_path'])): ?>
                                    <img src="<?= htmlspecialchars($editStudent['photo_path']) ?>" alt="Student Photo" id="photoPreview" class="student-photo-large">
                                    <button type="button" class="remove-photo-btn" onclick="removePhoto()">
                                        <i class="fas fa-times"></i>
                                    </button>
                                <?php else: ?>
                                    <div id="photoPreview" style="width: 100%; height: 100%; background: #f1f5f9; display: flex; align-items: center; justify-content: center;">
                                        <i class="fas fa-user text-gray-400" style="font-size: 4rem;"></i>
                                    </div>
                                <?php endif; ?>
                            </div>
                            <div class="photo-upload-box">
                                <label class="photo-upload-label" for="studentPhoto">
                                    <i class="fas fa-cloud-upload-alt"></i>
                                    <div>Upload Student Photo</div>
                                    <div class="photo-info">Click to browse or drag and drop</div>
                                    <input type="file" name="student_photo" id="studentPhoto" class="photo-upload-input" accept="image/*">
                                </label>
                                <div class="photo-info">
                                    Supported formats: JPG, PNG, GIF, BMP, WebP, TIFF, SVG (max 10MB)
                                </div>
                                <div id="fileStatus" class="file-status"></div>
                            </div>
                        </div>
                        
                        <div class="form-grid">
                            <div class="form-group">
                                <label class="form-label">SCHOOL ID NUMBER *</label>
                                <input type="text" name="student_id" class="form-control" 
                                    value="<?= htmlspecialchars($editStudent['student_id']) ?>" 
                                    placeholder="Enter school ID" required readonly>
                            </div>
                            
                            <div class="form-group">
                                <label class="form-label">RFID NUMBER</label>
                                <input type="text" name="rfid_uid" class="form-control" 
                                    value="<?= htmlspecialchars($editStudent['rfid_uid'] ?? '') ?>" 
                                    placeholder="Enter RFID number">
                            </div>
                            
                            <div class="form-group">
                                <label class="form-label">LAST NAME *</label>
                                <input type="text" name="last_name" class="form-control" 
                                    value="<?= htmlspecialchars($editStudent['last_name']) ?>" 
                                    placeholder="Enter last name" required>
                            </div>
                            
                            <div class="form-group">
                                <label class="form-label">FIRST NAME *</label>
                                <input type="text" name="first_name" class="form-control" 
                                    value="<?= htmlspecialchars($editStudent['first_name']) ?>" 
                                    placeholder="Enter first name" required>
                            </div>
                            
                            <div class="form-group">
                                <label class="form-label">MIDDLE INITIAL</label>
                                <input type="text" name="middle_initial" class="form-control" 
                                    value="<?= htmlspecialchars($editStudent['middle_initial'] ?? '') ?>" 
                                    placeholder="Enter middle initial" maxlength="1">
                            </div>
                            
                            <div class="form-group">
                                <label class="form-label">GENDER</label>
                                <div class="gender-options">
                                    <div class="gender-option male <?= (!empty($editStudent['gender']) && strtolower($editStudent['gender']) === 'male') ? 'selected' : '' ?>" 
                                         onclick="selectGender('male')">
                                        <i class="fas fa-mars"></i>
                                        <span>Male</span>
                                        <input type="radio" name="gender" value="male" 
                                            <?= (!empty($editStudent['gender']) && strtolower($editStudent['gender']) === 'male') ? 'checked' : '' ?> 
                                            style="display: none;">
                                    </div>
                                    <div class="gender-option female <?= (!empty($editStudent['gender']) && strtolower($editStudent['gender']) === 'female') ? 'selected' : '' ?>" 
                                         onclick="selectGender('female')">
                                        <i class="fas fa-venus"></i>
                                        <span>Female</span>
                                        <input type="radio" name="gender" value="female" 
                                            <?= (!empty($editStudent['gender']) && strtolower($editStudent['gender']) === 'female') ? 'checked' : '' ?> 
                                            style="display: none;">
                                    </div>
                                </div>
                            </div>
                            
                            <div class="form-group">
                                <label class="form-label">YEAR LEVEL</label>
                                <select name="year_level" class="form-control">
                                    <option value="">— Select Year Level —</option>
                                    <?php 
                                    // MODIFIED: Show appropriate years based on department
                                    $isIndustrialTech = (strpos($selectedDept['name'], 'Industrial Technology') !== false);
                                    $maxYear = $isIndustrialTech ? 5 : 4;
                                    
                                    for ($i = 1; $i <= $maxYear; $i++): 
                                        $yearLabel = $i . ($i == 1 ? 'st' : ($i == 2 ? 'nd' : ($i == 3 ? 'rd' : 'th'))) . ' Year';
                                    ?>
                                        <option value="<?= $yearLabel ?>" 
                                            <?= ($editStudent['year_level'] == $yearLabel) ? 'selected' : '' ?>>
                                            <?= $yearLabel ?>
                                        </option>
                                    <?php endfor; ?>
                                </select>
                            </div>
                            
                            <div class="form-group">
                                <label class="form-label">CONTACT NUMBER</label>
                                <input type="tel" name="contact_number" class="form-control" 
                                    value="<?= htmlspecialchars($editStudent['contact_number'] ?? '') ?>" 
                                    placeholder="Enter contact number">
                            </div>
                            
                            <div class="form-group">
                                <label class="form-label">DEPARTMENT *</label>
                                <select name="department_id" class="form-control" required>
                                    <option value="">— Select Department —</option>
                                    <?php foreach($depts as $d): ?>
                                        <option value="<?= $d['id'] ?>" 
                                            <?= ($editStudent['department_id'] == $d['id']) ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($d['name']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            
                            <div class="form-group">
                                <label class="form-label">COURSE/MAJOR</label>
                                <input type="text" name="course" class="form-control" 
                                    value="<?= htmlspecialchars($editStudent['course'] ?? '') ?>" 
                                    placeholder="Enter course/major">
                            </div>
                        </div>
                        
                        <h3 class="card-title" style="margin: 2rem 0 1rem 0;">
                            <i class="fas fa-exclamation-triangle"></i> Emergency Contact Information
                        </h3>
                        
                        <div class="form-grid">
                            <div class="form-group">
                                <label class="form-label">PARENTS/GUARDIAN</label>
                                <input type="text" name="emergency_contact_name" class="form-control" 
                                    value="<?= htmlspecialchars($editStudent['emergency_contact_name'] ?? '') ?>" 
                                    placeholder="Enter full name">
                            </div>
                            
                            <div class="form-group">
                                <label class="form-label">CONTACT NUMBER</label>
                                <input type="tel" name="emergency_contact_number" class="form-control" 
                                    value="<?= htmlspecialchars($editStudent['emergency_contact_number'] ?? '') ?>" 
                                    placeholder="Enter contact number">
                            </div>
                        </div>
                        
                        <div style="margin-top: 2rem; display: flex; gap: 1rem; justify-content: center;">
                            <button type="submit" class="dept-btn">
                                <i class="fas fa-save"></i> Update Student
                            </button>
                            <a href="?dept=<?= $selectedDept['id'] ?>&year=<?= $selectedYear ?>" class="btn btn-outline">
                                <i class="fas fa-times"></i> Cancel
                            </a>
                        </div>
                    </form>
                </div>
                <?php endif; ?>
                
                <!-- Students in Department -->
                <div class="card">
                    <div class="card-header">
                        <h2 class="card-title">
                            <i class="fas fa-users"></i>
                            <?= $selectedYear === 'all' ? 'All Students' : $selectedYear . ' Students' ?> in This Department
                        </h2>
                        <span class="badge badge-success"><?= count($deptStudents) ?> students</span>
                    </div>
                    
                    <?php if (count($deptStudents) > 0): ?>
                        <div class="table-container">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Photo</th>
                                        <th>ID</th>
                                        <th>Name</th>
                                        <th>Year Level</th>
                                        <th>Gender</th>
                                        <th>Contact</th>
                                        <th>RFID</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($deptStudents as $student): ?>
                                        <tr>
                                            <td>
                                                <?php if (!empty($student['photo_path']) && file_exists($student['photo_path'])): ?>
                                                    <img src="<?= htmlspecialchars($student['photo_path']) ?>" alt="Student Photo" class="student-photo">
                                                <?php else: ?>
                                                    <div style="width: 40px; height: 40px; background: #f1f5f9; border-radius: 4px; display: flex; align-items: center; justify-content: center;">
                                                        <i class="fas fa-user text-gray-400"></i>
                                                    </div>
                                                <?php endif; ?>
                                            </td>
                                            <td><strong><?= $student['student_id'] ?></strong></td>
                                            <td>
                                                <?= htmlspecialchars($student['last_name']) ?>, 
                                                <?= htmlspecialchars($student['first_name']) ?>
                                                <?= !empty($student['middle_initial']) ? htmlspecialchars($student['middle_initial']) . '.' : '' ?>
                                            </td>
                                            <td><?= !empty($student['year_level']) ? htmlspecialchars($student['year_level']) : '—' ?></td>
                                            <td>
                                                <?php if (!empty($student['gender'])): ?>
                                                    <?php if (strtolower($student['gender']) === 'male'): ?>
                                                        <span class="gender-male"><i class="fas fa-mars"></i> Male</span>
                                                    <?php elseif (strtolower($student['gender']) === 'female'): ?>
                                                        <span class="gender-female"><i class="fas fa-venus"></i> Female</span>
                                                    <?php else: ?>
                                                        <?= htmlspecialchars($student['gender']) ?>
                                                    <?php endif; ?>
                                                <?php else: ?>
                                                    —
                                                <?php endif; ?>
                                            </td>
                                            <td><?= !empty($student['contact_number']) ? htmlspecialchars($student['contact_number']) : '—' ?></td>
                                            <td><?= !empty($student['rfid_uid']) ? htmlspecialchars($student['rfid_uid']) : '—' ?></td>
                                            <td class="action-cell">
                                                <a href="?dept=<?= $selectedDept['id'] ?>&year=<?= $selectedYear ?>&view=<?= $student['student_id'] ?>" class="btn btn-info btn-sm">
                                                    <i class="fas fa-eye"></i> View
                                                </a>
                                                <a href="?dept=<?= $selectedDept['id'] ?>&year=<?= $selectedYear ?>&edit=<?= $student['student_id'] ?>" class="btn btn-primary btn-sm">
                                                    <i class="fas fa-edit"></i> Edit
                                                </a>
                                                <a href="?delete=<?= $student['student_id'] ?>" class="btn btn-danger btn-sm" 
                                                    onclick="return confirm('Are you sure you want to delete <?= htmlspecialchars($student['first_name'] . ' ' . $student['last_name']) ?>?')">
                                                    <i class="fas fa-trash"></i> Delete
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <div class="empty-state">
                            <i class="fas fa-user-graduate"></i>
                            <h3>No Students Found</h3>
                            <p>
                                <?php if ($selectedYear === 'all'): ?>
                                    No students found in this department.
                                <?php else: ?>
                                    No <?= strtolower($selectedYear) ?> students found in this department.
                                <?php endif; ?>
                        </p>
                            <a href="students.php" class="dept-btn" style="margin-top: 1rem;">
                                <i class="fas fa-plus"></i> Add Students
                            </a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <script>
        // Gender selection functionality
        function selectGender(gender) {
            // Remove selected class from all options
            document.querySelectorAll('.gender-option').forEach(option => {
                option.classList.remove('selected');
            });
            
            // Add selected class to clicked option
            const selectedOption = document.querySelector(`.gender-option.${gender}`);
            selectedOption.classList.add('selected');
            
            // Check the corresponding radio button
            const radioBtn = selectedOption.querySelector('input[type="radio"]');
            radioBtn.checked = true;
        }
        
        // Photo preview functionality
        const studentPhotoInput = document.getElementById('studentPhoto');
        const photoPreview = document.getElementById('photoPreview');
        const fileStatus = document.getElementById('fileStatus');
        
        if (studentPhotoInput) {
            studentPhotoInput.addEventListener('change', function(e) {
                const file = e.target.files[0];
                fileStatus.textContent = '';
                fileStatus.className = 'file-status';
                
                if (file) {
                    // Check file size (10MB max)
                    if (file.size > 10 * 1024 * 1024) {
                        fileStatus.textContent = 'File is too large. Maximum size is 10MB.';
                        fileStatus.className = 'file-status error';
                        this.value = '';
                        return;
                    }
                    
                    // Check if file is an image
                    if (!file.type.match('image.*')) {
                        fileStatus.textContent = 'Please select an image file.';
                        fileStatus.className = 'file-status error';
                        this.value = '';
                        return;
                    }
                    
                    const reader = new FileReader();
                    reader.onload = function(e) {
                        photoPreview.innerHTML = '';
                        const img = document.createElement('img');
                        img.src = e.target.result;
                        img.className = 'student-photo-large';
                        img.style.width = '100%';
                        img.style.height = '100%';
                        img.style.objectFit = 'cover';
                        photoPreview.appendChild(img);
                        
                        // Add remove button
                        const removeBtn = document.createElement('button');
                        removeBtn.type = 'button';
                        removeBtn.className = 'remove-photo-btn';
                        removeBtn.innerHTML = '<i class="fas fa-times"></i>';
                        removeBtn.onclick = removePhoto;
                        photoPreview.appendChild(removeBtn);
                        
                        fileStatus.textContent = 'Photo selected: ' + file.name + ' (' + (file.size / 1024 / 1024).toFixed(2) + ' MB)';
                        fileStatus.className = 'file-status success';
                    }
                    reader.readAsDataURL(file);
                }
            });
        }
        
        // Remove photo functionality
        function removePhoto() {
            // Clear the file input
            if (studentPhotoInput) {
                studentPhotoInput.value = '';
            }
            
            // Reset to default preview
            photoPreview.innerHTML = '';
            const defaultIcon = document.createElement('div');
            defaultIcon.style.width = '100%';
            defaultIcon.style.height = '100%';
            defaultIcon.style.background = '#f1f5f9';
            defaultIcon.style.display = 'flex';
            defaultIcon.style.alignItems = 'center';
            defaultIcon.style.justifyContent = 'center';
            
            const icon = document.createElement('i');
            icon.className = 'fas fa-user text-gray-400';
            icon.style.fontSize = '4rem';
            defaultIcon.appendChild(icon);
            photoPreview.appendChild(defaultIcon);
            
            // Clear status
            if (fileStatus) {
                fileStatus.textContent = '';
                fileStatus.className = 'file-status';
            }
        }
        
        // Initialize gender selection if already selected
        document.addEventListener('DOMContentLoaded', function() {
            // Check if any gender is already selected
            const checkedGender = document.querySelector('input[name="gender"]:checked');
            if (checkedGender) {
                selectGender(checkedGender.value);
            }
            
            // Add confirmation for delete actions
            const deleteButtons = document.querySelectorAll('a[href*="delete="]');
            deleteButtons.forEach(button => {
                button.addEventListener('click', function(e) {
                    const studentName = this.closest('tr').querySelector('td:nth-child(3)').textContent;
                    if (!confirm(`Are you sure you want to delete ${studentName}? This action cannot be undone.`)) {
                        e.preventDefault();
                    }
                });
            });
            
            // Add input formatting for contact numbers
            const contactInputs = document.querySelectorAll('input[type="tel"]');
            contactInputs.forEach(input => {
                input.addEventListener('input', function() {
                    this.value = this.value.replace(/[^0-9+]/g, '');
                });
            });
            
            // Focus on search input when page loads if there's a search term
            <?php if (!empty($searchTerm)): ?>
                document.querySelector('input[name="search"]').focus();
            <?php endif; ?>
            
            // Add drag and drop functionality for photo upload
            const uploadLabel = document.querySelector('.photo-upload-label');
            if (uploadLabel) {
                uploadLabel.addEventListener('dragover', function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    this.style.borderColor = '#3b82f6';
                    this.style.background = '#eff6ff';
                });
                
                uploadLabel.addEventListener('dragleave', function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    this.style.borderColor = '#e2e8f0';
                    this.style.background = 'white';
                });
                
                uploadLabel.addEventListener('drop', function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    this.style.borderColor = '#e2e8f0';
                    this.style.background = 'white';
                    
                    const files = e.dataTransfer.files;
                    if (files.length > 0) {
                        studentPhotoInput.files = files;
                        studentPhotoInput.dispatchEvent(new Event('change'));
                    }
                });
            }
        });
    </script>
</body>
</html>
<?php include 'admin_layout_end.php'; ?>