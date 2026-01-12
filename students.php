<?php 
$active='stud'; 
include 'admin_layout_start.php'; 
require 'db.php';

// Handle file upload
$uploadError = '';
$photoPath = '';

if (isset($_FILES['photo_path']) && $_FILES['photo_path']['error'] == UPLOAD_ERR_OK) {
    $uploadDir = 'uploads/';
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0777, true);
    }
    
    // Generate unique filename with proper extension
    $fileExtension = strtolower(pathinfo($_FILES['photo_path']['name'], PATHINFO_EXTENSION));
    $fileName = uniqid() . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '_', $_FILES['photo_path']['name']);
    $targetPath = $uploadDir . $fileName;
    
    // Check if image file is a actual image
    $check = getimagesize($_FILES['photo_path']['tmp_name']);
    if ($check !== false) {
        // Check file size (max 8MB)
        if ($_FILES['photo_path']['size'] <= 8000000) {
            // Allow certain file formats including JFIF
            if (in_array($fileExtension, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'jfif'])) {
                if (move_uploaded_file($_FILES['photo_path']['tmp_name'], $targetPath)) {
                    $photoPath = $targetPath;
                    // Debug: Check if file was actually created
                    if (!file_exists($targetPath)) {
                        $uploadError = 'File upload failed - file not created.';
                        $photoPath = '';
                    }
                } else {
                    $uploadError = 'Sorry, there was an error uploading your file. Check folder permissions.';
                }
            } else {
                $uploadError = 'Only JPG, JPEG, PNG, GIF, WEBP & JFIF files are allowed.';
            }
        } else {
            $uploadError = 'Sorry, your file is too large. Maximum size is 8MB.';
        }
    } else {
        $uploadError = 'File is not a valid image.';
    }
} elseif (isset($_FILES['photo_path']) && $_FILES['photo_path']['error'] != UPLOAD_ERR_NO_FILE) {
    $uploadError = 'Upload error: ' . $_FILES['photo_path']['error'];
}

$msg = '';
$alterError = '';

if (!empty($_POST)) {
    $sid = trim($_POST['student_id']);
    $first = trim($_POST['first_name']);
    $last  = trim($_POST['last_name']);
    $mid   = trim($_POST['middle_initial'] ?? '');
    $dept  = $_POST['department_id'] ?: null;
    $uid   = trim($_POST['rfid_uid'] ?? '');
    $contact = trim($_POST['contact_number'] ?? '');
    $course = trim($_POST['course'] ?? '');
    $year_level = trim($_POST['year_level'] ?? '');
    $gender = trim($_POST['gender'] ?? '');
    $emergency_name = trim($_POST['emergency_contact_name'] ?? '');
    $emergency_number = trim($_POST['emergency_contact_number'] ?? '');

    if ($sid && $first && $last) {
        try {
            // Check if RFID is already registered to another student
            $checkRFID = $pdo->prepare("SELECT student_id, first_name, last_name FROM students WHERE rfid_uid = ? AND student_id != ?");
            $checkRFID->execute([$uid, $sid]);
            $existingStudent = $checkRFID->fetch();
            
            if ($existingStudent) {
                // RFID is already registered to another student
                $alterError = "RFID number $uid is already registered to student: " . $existingStudent['first_name'] . " " . $existingStudent['last_name'] . " (ID: " . $existingStudent['student_id'] . "). Please use a different RFID card.";
            } else {
                // RFID is available, proceed with registration
                
                // Check if table needs to be altered for other fields
                $checkColumns = $pdo->query("SHOW COLUMNS FROM students LIKE 'contact_number'");
                if ($checkColumns->rowCount() == 0) {
                    $pdo->exec("ALTER TABLE students 
                                ADD COLUMN contact_number VARCHAR(20),
                                ADD COLUMN course VARCHAR(100),
                                ADD COLUMN year_level VARCHAR(20),
                                ADD COLUMN gender VARCHAR(10),
                                ADD COLUMN emergency_contact_name VARCHAR(100),
                                ADD COLUMN emergency_contact_number VARCHAR(20),
                                ADD COLUMN photo_path VARCHAR(255)");
                }
                
                // Check if gender column exists, if not add it separately
                $checkGender = $pdo->query("SHOW COLUMNS FROM students LIKE 'gender'");
                if ($checkGender->rowCount() == 0) {
                    $pdo->exec("ALTER TABLE students ADD COLUMN gender VARCHAR(10)");
                }
                
                // Check if entry_logs table exists, if not create it
                try {
                    $pdo->query("SELECT 1 FROM entry_logs LIMIT 1");
                } catch (PDOException $e) {
                    $pdo->exec("CREATE TABLE IF NOT EXISTS entry_logs (
                        id INT AUTO_INCREMENT PRIMARY KEY,
                        student_id VARCHAR(50) NOT NULL,
                        rfid_uid VARCHAR(100) NOT NULL,
                        entry_time DATETIME NOT NULL,
                        entry_type ENUM('entry', 'exit') DEFAULT 'entry',
                        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                    )");
                }
                
                // Insert or update student with all fields
                $stmt = $pdo->prepare("REPLACE INTO students 
                                      (student_id, first_name, last_name, middle_initial, department_id, rfid_uid, 
                                       contact_number, course, year_level, gender, emergency_contact_name, emergency_contact_number, photo_path)
                                      VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute([$sid, $first, $last, $mid ?: null, $dept, $uid ?: null, 
                               $contact, $course, $year_level, $gender, $emergency_name, $emergency_number, $photoPath]);
                
                $msg = "Student $sid registered successfully!";
                if ($photoPath) {
                    $msg .= " Photo uploaded: " . basename($photoPath);
                }
                if ($year_level) {
                    $msg .= " Year Level: " . $year_level;
                }
                if ($gender) {
                    $msg .= " Gender: " . $gender;
                }
            }
            
        } catch (PDOException $e) {
            // Fallback to basic query if extended fails
            try {
                // Check if RFID is already registered (fallback check)
                $checkRFID = $pdo->prepare("SELECT student_id, first_name, last_name FROM students WHERE rfid_uid = ? AND student_id != ?");
                $checkRFID->execute([$uid, $sid]);
                $existingStudent = $checkRFID->fetch();
                
                if ($existingStudent) {
                    $alterError = "RFID number $uid is already registered to student: " . $existingStudent['first_name'] . " " . $existingStudent['last_name'] . " (ID: " . $existingStudent['student_id'] . "). Please use a different RFID card.";
                } else {
                    $stmt = $pdo->prepare("REPLACE INTO students 
                                          (student_id, first_name, last_name, middle_initial, department_id, rfid_uid, photo_path, year_level, gender)
                                          VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
                    $stmt->execute([$sid, $first, $last, $mid ?: null, $dept, $uid ?: null, $photoPath, $year_level, $gender]);
                    $msg = "Saved student $sid (basic info with photo)";
                    if ($photoPath) {
                        $msg .= " Photo: " . basename($photoPath);
                    }
                    if ($year_level) {
                        $msg .= " Year Level: " . $year_level;
                    }
                    if ($gender) {
                        $msg .= " Gender: " . $gender;
                    }
                }
            } catch (PDOException $e2) {
                // Final fallback without photo
                // Check if RFID is already registered (final fallback check)
                $checkRFID = $pdo->prepare("SELECT student_id, first_name, last_name FROM students WHERE rfid_uid = ? AND student_id != ?");
                $checkRFID->execute([$uid, $sid]);
                $existingStudent = $checkRFID->fetch();
                
                if ($existingStudent) {
                    $alterError = "RFID number $uid is already registered to student: " . $existingStudent['first_name'] . " " . $existingStudent['last_name'] . " (ID: " . $existingStudent['student_id'] . "). Please use a different RFID card.";
                } else {
                    $stmt = $pdo->prepare("REPLACE INTO students 
                                          (student_id, first_name, last_name, middle_initial, department_id, rfid_uid, year_level, gender)
                                          VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                    $stmt->execute([$sid, $first, $last, $mid ?: null, $dept, $uid ?: null, $year_level, $gender]);
                    $msg = "Saved student $sid (basic info only)";
                    if ($year_level) {
                        $msg .= " Year Level: " . $year_level;
                    }
                    if ($gender) {
                        $msg .= " Gender: " . $gender;
                    }
                    $alterError = "Database structure issue: " . $e2->getMessage();
                }
            }
        }
    }
}

$depts = $pdo->query("SELECT * FROM departments ORDER BY name")->fetchAll();

// Query to get students with correct column names including year_level and gender
try {
    $students = $pdo->query("
        SELECT s.student_id, s.first_name, s.last_name, s.middle_initial,
               CONCAT(s.last_name, ', ', s.first_name, 
                      IFNULL(CONCAT(' ', s.middle_initial), '')) AS name,
               d.name AS dept, s.rfid_uid, 
               IFNULL(s.contact_number, '') as contact_number,
               IFNULL(s.course, '') as course,
               IFNULL(s.year_level, '') as year_level,
               IFNULL(s.gender, '') as gender,
               IFNULL(s.emergency_contact_name, '') as emergency_contact_name,
               IFNULL(s.emergency_contact_number, '') as emergency_contact_number,
               IFNULL(s.photo_path, '') as photo_path
        FROM students s
        LEFT JOIN departments d ON d.id = s.department_id
        ORDER BY s.created_at DESC LIMIT 20
    ")->fetchAll();
} catch (PDOException $e) {
    // Fallback to basic query
    $students = $pdo->query("
        SELECT s.student_id, s.first_name, s.last_name, s.middle_initial,
               CONCAT(s.last_name, ', ', s.first_name, 
                      IFNULL(CONCAT(' ', s.middle_initial), '')) AS name,
               d.name AS dept, s.rfid_uid,
               '' as contact_number, '' as course, '' as year_level,
               '' as gender, '' as emergency_contact_name, '' as emergency_contact_number,
               '' as photo_path
        FROM students s
        LEFT JOIN departments d ON d.id = s.department_id
        ORDER BY s.created_at DESC LIMIT 20
    ")->fetchAll();
}

// Debug: Check uploads directory
$uploadDir = 'uploads/';
$uploadFiles = is_dir($uploadDir) ? scandir($uploadDir) : [];
$uploadFileCount = count($uploadFiles) - 2; // Subtract . and ..
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register Student - RFID Monitoring System</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        
        body {
            background-color: #f8fafc;
            color: #1f2937;
            line-height: 1.6;
        }
        
        .container {
            display: flex;
            min-height: 100vh;
        }
        
        /* Main Content Styles */
        .main-content {
            flex: 1;
            padding: 24px;
        }
        
        .topbar {
            background: #ffffff;
            padding: 20px 24px;
            border-radius: 12px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
            margin-bottom: 24px;
            border-left: 4px solid #3b82f6;
        }
        
        .topbar h1 {
            font-size: 24px;
            color: #1f2937;
            font-weight: 600;
        }
        
        .card {
            background-color: white;
            border-radius: 12px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
            padding: 24px;
            margin-bottom: 24px;
            border: 1px solid #e5e7eb;
        }
        
        .form-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 20px;
        }
        
        .form-group {
            margin-bottom: 18px;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 6px;
            font-weight: 500;
            color: #374151;
            font-size: 14px;
        }
        
        .form-control {
            width: 100%;
            padding: 12px 16px;
            border: 1px solid #d1d5db;
            border-radius: 8px;
            font-size: 15px;
            transition: all 0.2s;
            background-color: white;
        }
        
        .form-control:focus {
            border-color: #3b82f6;
            outline: none;
            box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1);
        }
        
        select.form-control {
            appearance: none;
            background-image: url("data:image/svg+xml;charset=UTF-8,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='currentColor' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3e%3cpolyline points='6 9 12 15 18 9'%3e%3c/polyline%3e%3c/svg%3e");
            background-repeat: no-repeat;
            background-position: right 12px center;
            background-size: 16px;
            padding-right: 40px;
        }
        
        .btn-primary {
            background: #3b82f6;
            color: white;
            border: none;
            padding: 14px 28px;
            border-radius: 8px;
            cursor: pointer;
            font-size: 16px;
            font-weight: 500;
            transition: all 0.2s;
            grid-column: span 2;
            width: 200px;
            margin: 16px auto;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }
        
        .btn-primary:hover {
            background: #2563eb;
            transform: translateY(-1px);
        }
        
        .alert-success {
            background-color: #f0fdf4;
            color: #166534;
            padding: 16px 20px;
            border-radius: 8px;
            margin-bottom: 20px;
            border-left: 4px solid #22c55e;
            display: flex;
            align-items: center;
            gap: 12px;
        }
        
        .alert-error {
            background-color: #fef2f2;
            color: #991b1b;
            padding: 16px 20px;
            border-radius: 8px;
            margin-bottom: 20px;
            border-left: 4px solid #ef4444;
            display: flex;
            align-items: center;
            gap: 12px;
        }
        
        .alert-info {
            background-color: #eff6ff;
            color: #1e40af;
            padding: 16px 20px;
            border-radius: 8px;
            margin-bottom: 20px;
            border-left: 4px solid #3b82f6;
            display: flex;
            align-items: center;
            gap: 12px;
        }
        
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 16px;
            background: white;
            border-radius: 8px;
            overflow: hidden;
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
        }
        
        table th, table td {
            padding: 14px 16px;
            text-align: left;
            border-bottom: 1px solid #e5e7eb;
        }
        
        table th {
            background-color: #f9fafb;
            font-weight: 600;
            color: #374151;
            font-size: 14px;
        }
        
        table tr:hover {
            background-color: #f9fafb;
        }
        
        .section-title {
            font-size: 18px;
            color: #1f2937;
            margin-bottom: 20px;
            padding-bottom: 12px;
            border-bottom: 2px solid #e5e7eb;
            font-weight: 600;
        }
        
        .photo-upload {
            display: flex;
            flex-direction: column;
            align-items: center;
            margin-bottom: 24px;
            padding: 24px;
            background-color: #f9fafb;
            border-radius: 12px;
            border: 2px dashed #d1d5db;
        }
        
        .photo-preview {
            width: 140px;
            height: 140px;
            border-radius: 50%;
            background-color: #f3f4f6;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 16px;
            overflow: hidden;
            border: 3px solid #e5e7eb;
        }
        
        .photo-preview img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        
        .upload-btn {
            background-color: white;
            color: #374151;
            border: 1px solid #d1d5db;
            padding: 10px 20px;
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.2s;
            font-weight: 500;
        }
        
        .upload-btn:hover {
            background-color: #f9fafb;
            border-color: #9ca3af;
        }
        
        .profile-img {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            object-fit: cover;
            border: 2px solid #e5e7eb;
        }
        
        .no-photo {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background-color: #f3f4f6;
            display: flex;
            align-items: center;
            justify-content: center;
            border: 2px solid #e5e7eb;
            color: #9ca3af;
        }
        
        /* RFID Scanner Styles */
        .rfid-scanner {
            background: #f0f9ff;
            border: 1px solid #bae6fd;
            border-radius: 12px;
            padding: 20px;
            margin: 20px 0;
        }
        
        .rfid-scanner h3 {
            color: #0369a1;
            margin-bottom: 16px;
            font-size: 18px;
            font-weight: 600;
        }
        
        .rfid-input {
            width: 80%;
            max-width: 400px;
            padding: 14px;
            font-size: 16px;
            text-align: center;
            border: 2px solid #0ea5e9;
            border-radius: 8px;
            margin: 12px 0;
            font-weight: 500;
            background: white;
        }
        
        .scan-status {
            min-height: 60px;
            margin-top: 16px;
        }
        
        .test-button {
            background: #0ea5e9;
            color: white;
            border: none;
            padding: 10px 18px;
            border-radius: 8px;
            cursor: pointer;
            margin: 8px 6px;
            font-size: 14px;
            font-weight: 500;
            transition: all 0.2s;
        }
        
        .test-button:hover {
            background: #0284c7;
        }
        
        .debug-info {
            background: #f9fafb;
            padding: 12px 16px;
            border-radius: 8px;
            margin: 16px 0;
            font-size: 13px;
            color: #6b7280;
            border-left: 3px solid #d1d5db;
        }
        
        .required-field::after {
            content: " *";
            color: #ef4444;
        }
        
        /* Gender specific styles */
        .gender-male {
            color: #3b82f6;
            background-color: #eff6ff;
            padding: 4px 10px;
            border-radius: 4px;
            font-size: 13px;
            display: inline-block;
        }
        
        .gender-female {
            color: #ec4899;
            background-color: #fdf2f8;
            padding: 4px 10px;
            border-radius: 4px;
            font-size: 13px;
            display: inline-block;
        }
        
        @media (max-width: 992px) {
            .form-grid {
                grid-template-columns: 1fr;
            }
            
            .btn-primary {
                grid-column: 1;
            }
        }
        
        @media (max-width: 768px) {
            .main-content {
                padding: 16px;
            }
            
            .card {
                padding: 20px;
            }
            
            .rfid-input {
                width: 95%;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <!-- Main Content -->
        <div class="main-content">
            <div class="topbar">
                <h1>Register Student</h1>
            </div>
            
            <?php if(!empty($msg)): ?>
                <div class="alert-success">
                    <i class="fas fa-check-circle"></i>
                    <?=htmlspecialchars($msg)?>
                </div>
            <?php endif; ?>
            
            <?php if(!empty($alterError)): ?>
                <div class="alert-error">
                    <i class="fas fa-exclamation-triangle"></i>
                    <?=htmlspecialchars($alterError)?>
                </div>
            <?php endif; ?>
            
            <?php if(!empty($uploadError)): ?>
                <div class="alert-error">
                    <i class="fas fa-exclamation-triangle"></i>
                    <?=htmlspecialchars($uploadError)?>
                </div>
            <?php endif; ?>
            
            <!-- Debug Information -->
            <div class="debug-info">
                <strong>System Information:</strong> 
                Uploads folder: <?= is_dir($uploadDir) ? 'Exists' : 'Missing' ?> | 
                Files in uploads: <?= $uploadFileCount ?> | 
                Upload max size: <?= ini_get('upload_max_filesize') ?>
            </div>

            <div class="card">
                <!-- RFID Scanner for Testing -->
                <div class="rfid-scanner">
                    <h3>RFID Card Test</h3>
                    <input type="text" 
                           id="rfidTestInput" 
                           class="rfid-input" 
                           placeholder="Click here then tap RFID card"
                           style="background: white;">
                    <div id="rfidTestStatus" class="scan-status"></div>
                    
                </div>

                <form method="post" enctype="multipart/form-data">
                    <div class="photo-upload">
                        <div class="photo-preview" id="photoPreview">
                            <i class="fas fa-user fa-3x" style="color: #9ca3af;"></i>
                        </div>
                        <label class="upload-btn">
                            <input type="file" name="photo_path" id="photoPath" accept="image/*" style="display: none;" onchange="previewPhoto(this)">
                            <i class="fas fa-upload"></i> Upload Photo
                        </label>
                        <small style="color: #6b7280; margin-top: 8px; text-align: center;">
                            Maximum file size: 8MB<br>
                            Supported formats: JPG, JPEG, PNG, GIF, WEBP, JFIF
                        </small>
                    </div>
                    
                    <h3 class="section-title">Personal Information</h3>
                    <div class="form-grid">
                        <div class="form-group">
                            <label for="student_id" class="required-field">SCHOOL ID NUMBER</label>
                            <input type="text" id="student_id" name="student_id" class="form-control" placeholder="Enter school ID" required>
                        </div>
                        
                        <div class="form-group">
                            <label for="rfid_uid" class="required-field">RFID NUMBER</label>
                            <input type="text" id="rfid_uid" name="rfid_uid" class="form-control" placeholder="Tap RFID card or enter manually" required
                                   style="background-color: #fffbeb; border: 2px solid #f59e0b;">
                        </div>
                        
                        <div class="form-group">
                            <label for="last_name" class="required-field">LAST NAME</label>
                            <input type="text" id="last_name" name="last_name" class="form-control" placeholder="Enter last name" required>
                        </div>
                        
                        <div class="form-group">
                            <label for="first_name" class="required-field">FIRST NAME</label>
                            <input type="text" id="first_name" name="first_name" class="form-control" placeholder="Enter first name" required>
                        </div>
                        
                        <div class="form-group">
                            <label for="middle_initial">MIDDLE NAME</label>
                            <input type="text" id="middle_initial" name="middle_initial" class="form-control" placeholder="Enter middle name">
                        </div>
                        
                        <div class="form-group">
                            <label for="gender" class="required-field">GENDER</label>
                            <select id="gender" name="gender" class="form-control" required>
                                <option value="">— Select Gender —</option>
                                <option value="Male">Male</option>
                                <option value="Female">Female</option>
                                <option value="Other">Other</option>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label for="contact_number" class="required-field">CONTACT NUMBER</label>
                            <input type="text" id="contact_number" name="contact_number" class="form-control" placeholder="Enter contact number" required>
                        </div>
                        
                        <div class="form-group">
                            <label for="date" class="required-field">DATE</label>
                            <input type="date" id="date" name="date" class="form-control" value="<?php echo date('Y-m-d'); ?>" required>
                        </div>
                        
                        <div class="form-group">
                            <label for="department_id" class="required-field">DEPARTMENT</label>
                            <select id="department_id" name="department_id" class="form-control" required>
                                <option value="">— Select Department —</option>
                                <?php foreach($depts as $d): ?>
                                    <option value="<?=$d['id']?>"><?=htmlspecialchars($d['name'])?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label for="course" class="required-field">COURSE/MAJOR</label>
                            <input type="text" id="course" name="course" class="form-control" placeholder="Enter course/major" required>
                        </div>
                        
                        <div class="form-group">
                            <label for="year_level" class="required-field">YEAR LEVEL</label>
                            <select id="year_level" name="year_level" class="form-control" required>
                                <option value="">— Select Year Level —</option>
                                <option value="1st Year">1st Year</option>
                                <option value="2nd Year">2nd Year</option>
                                <option value="3rd Year">3rd Year</option>
                                <option value="4th Year">4th Year</option>
                                <option value="5th Year">5th Year</option>
                            </select>
                        </div>
                    </div>
                    
                    <h3 class="section-title" style="margin-top: 30px;">CONTACT PERSON IN CASE OF EMERGENCY</h3>
                    <div class="form-grid">
                        <div class="form-group">
                            <label for="emergency_contact_name" class="required-field">PARENTS/GUARDIAN</label>
                            <input type="text" id="emergency_contact_name" name="emergency_contact_name" class="form-control" placeholder="Enter name" required>
                        </div>
                        
                        <div class="form-group">
                            <label for="emergency_contact_number" class="required-field">CONTACT NUMBER</label>
                            <input type="text" id="emergency_contact_number" name="emergency_contact_number" class="form-control" placeholder="Enter contact number" required>
                        </div>
                    </div>
                    
                    <div class="form-group" style="margin-top: 24px; display: flex; justify-content: center;">
                        <button type="submit" class="btn-primary">
                            <i class="fas fa-save"></i> REGISTER STUDENT
                        </button>
                    </div>
                </form>
            </div>
            
            <div class="card">
                <h3 class="section-title">Recent Registered Students</h3>
                <table>
                    <thead>
                        <tr>
                            <th>Photo</th>
                            <th>ID</th>
                            <th>Name</th>
                            <th>Department</th>
                            <th>Year Level</th>
                            <th>Gender</th>
                            <th>RFID UID</th>
                            <th>Contact</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach($students as $s): 
                            // Handle profile picture display
                            $profilePic = '';
                            $hasPhoto = false;
                            
                            if (!empty($s['photo_path'])) {
                                if (file_exists($s['photo_path'])) {
                                    $profilePic = $s['photo_path'];
                                    $hasPhoto = true;
                                } else {
                                    // Try to find the file with different paths
                                    $filename = basename($s['photo_path']);
                                    $possiblePaths = [
                                        $s['photo_path'],
                                        'uploads/' . $filename,
                                        './uploads/' . $filename,
                                        '../uploads/' . $filename
                                    ];
                                    
                                    foreach ($possiblePaths as $path) {
                                        if (file_exists($path)) {
                                            $profilePic = $path;
                                            $hasPhoto = true;
                                            break;
                                        }
                                    }
                                }
                            }
                            
                            // Handle contact number display
                            $contactDisplay = !empty($s['contact_number']) ? htmlspecialchars($s['contact_number']) : 'N/A';
                            
                            // Handle year level display
                            $yearLevelDisplay = !empty($s['year_level']) ? htmlspecialchars($s['year_level']) : 'N/A';
                            
                            // Handle gender display with styling
                            $genderDisplay = 'N/A';
                            $genderClass = '';
                            if (!empty($s['gender'])) {
                                $genderDisplay = htmlspecialchars($s['gender']);
                                if ($s['gender'] == 'Male') {
                                    $genderClass = 'gender-male';
                                } elseif ($s['gender'] == 'Female') {
                                    $genderClass = 'gender-female';
                                }
                            }
                        ?>
                        <tr>
                            <td>
                                <?php if ($hasPhoto): ?>
                                    <img src="<?=$profilePic?>" alt="Profile" class="profile-img" 
                                         onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">
                                    <div class="no-photo" style="display: none;">
                                        <i class="fas fa-user"></i>
                                    </div>
                                <?php else: ?>
                                    <div class="no-photo">
                                        <i class="fas fa-user"></i>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td><?=htmlspecialchars($s['student_id'])?></td>
                            <td><?=htmlspecialchars($s['name'])?></td>
                            <td><?=htmlspecialchars($s['dept'])?></td>
                            <td><?=$yearLevelDisplay?></td>
                            <td>
                                <?php if ($genderClass): ?>
                                    <span class="<?=$genderClass?>"><?=$genderDisplay?></span>
                                <?php else: ?>
                                    <?=$genderDisplay?>
                                <?php endif; ?>
                            </td>
                            <td><?=htmlspecialchars($s['rfid_uid'])?></td>
                            <td><?=$contactDisplay?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <script>
        // Photo preview function
        function previewPhoto(input) {
            const photoPreview = document.getElementById('photoPreview');
            if (input.files && input.files[0]) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    photoPreview.innerHTML = `<img src="${e.target.result}" alt="Preview">`;
                }
                reader.readAsDataURL(input.files[0]);
            }
        }

        // Function to check if RFID is already registered
        function checkRFIDDuplicate(rfidNumber) {
            return new Promise((resolve) => {
                // Create a simple AJAX request to check RFID
                const xhr = new XMLHttpRequest();
                xhr.open('POST', 'check_rfid.php', true);
                xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
                xhr.onreadystatechange = function() {
                    if (xhr.readyState === 4 && xhr.status === 200) {
                        const response = JSON.parse(xhr.responseText);
                        resolve(response);
                    }
                };
                xhr.send('rfid_uid=' + encodeURIComponent(rfidNumber));
            });
        }

        // Set today's date as default
        document.addEventListener('DOMContentLoaded', function() {
            const today = new Date();
            const formattedDate = today.toISOString().substr(0, 10);
            document.getElementById('date').value = formattedDate;

            // RFID Scanner functionality
            const rfidTestInput = document.getElementById('rfidTestInput');
            const rfidUidInput = document.getElementById('rfid_uid');
            const testStatus = document.getElementById('rfidTestStatus');

            // Auto-focus on test input
            setTimeout(() => rfidTestInput.focus(), 1000);

            // Handle RFID test scans
            rfidTestInput.addEventListener('keydown', function(e) {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    const rfidNumber = this.value.trim();
                    
                    if (rfidNumber) {
                        testStatus.innerHTML = `
                            <div style="background: #dbeafe; color: #1e40af; padding: 12px; border-radius: 8px; display: flex; align-items: center; gap: 8px;">
                                <i class="fas fa-sync fa-spin"></i> Checking RFID: ${rfidNumber}...
                            </div>
                        `;

                        // Check if RFID is already registered
                        checkRFIDDuplicate(rfidNumber).then(response => {
                            if (response.exists) {
                                // RFID already registered - show error
                                testStatus.innerHTML = `
                                    <div style="background: #fef2f2; color: #991b1b; padding: 12px; border-radius: 8px; display: flex; align-items: center; gap: 8px;">
                                        <i class="fas fa-exclamation-triangle"></i> 
                                        <div>
                                            <strong>RFID ALREADY REGISTERED</strong><br>
                                            Student: ${response.student_name}<br>
                                            ID: ${response.student_id}
                                        </div>
                                    </div>
                                `;
                                // Clear the RFID field to prevent submission
                                rfidUidInput.value = '';
                                this.value = '';
                            } else {
                                // RFID is available
                                testStatus.innerHTML = `
                                    <div style="background: #d1fae5; color: #065f46; padding: 12px; border-radius: 8px; display: flex; align-items: center; gap: 8px;">
                                        <i class="fas fa-check-circle"></i> 
                                        <div>
                                            <strong>RFID READY FOR REGISTRATION</strong><br>
                                            RFID Number: ${rfidNumber}
                                        </div>
                                    </div>
                                `;
                                // Auto-fill the RFID field in the form
                                rfidUidInput.value = rfidNumber;
                                this.value = '';
                            }
                        }).catch(error => {
                            // Fallback if AJAX fails
                            testStatus.innerHTML = `
                                <div style="background: #d1fae5; color: #065f46; padding: 12px; border-radius: 8px; display: flex; align-items: center; gap: 8px;">
                                    <i class="fas fa-check-circle"></i> 
                                    <div>
                                        <strong>RFID READY FOR REGISTRATION</strong><br>
                                        RFID Number: ${rfidNumber}
                                    </div>
                                </div>
                            `;
                            rfidUidInput.value = rfidNumber;
                            this.value = '';
                        });
                    }
                }
            });

            // Also check when manually typing in RFID field
            rfidUidInput.addEventListener('blur', function() {
                const rfidNumber = this.value.trim();
                if (rfidNumber) {
                    checkRFIDDuplicate(rfidNumber).then(response => {
                        if (response.exists) {
                            testStatus.innerHTML = `
                                <div style="background: #fef2f2; color: #991b1b; padding: 12px; border-radius: 8px; display: flex; align-items: center; gap: 8px;">
                                    <i class="fas fa-exclamation-triangle"></i> 
                                    <div>
                                        <strong>RFID ALREADY REGISTERED</strong><br>
                                        Student: ${response.student_name}<br>
                                        ID: ${response.student_id}
                                    </div>
                                </div>
                            `;
                            this.value = '';
                        }
                    });
                }
            });

            // Click to focus on RFID inputs
            rfidTestInput.addEventListener('click', function() {
                this.focus();
            });
            
            rfidUidInput.addEventListener('click', function() {
                this.focus();
            });
        });

        function testCurrentRFID() {
            const currentRFID = document.getElementById('rfid_uid').value;
            if (currentRFID) {
                // Check if current RFID in form is duplicate
                checkRFIDDuplicate(currentRFID).then(response => {
                    if (response.exists) {
                        alert(`RFID ALREADY REGISTERED!\n\nStudent: ${response.student_name}\nID: ${response.student_id}\n\nPlease use a different RFID card.`);
                        // Clear the RFID field
                        document.getElementById('rfid_uid').value = '';
                    } else {
                        alert(`Current RFID in form: ${currentRFID}\n\nThis RFID is ready to be saved with the student registration.`);
                    }
                }).catch(error => {
                    alert(`Current RFID in form: ${currentRFID}\n\nThis RFID is ready to be saved with the student registration.`);
                });
            } else {
                alert('Please enter an RFID number first or use the scanner above.');
            }
        }

        function simulateRFID() {
            const testRFIDs = ['0036547737', '0035504528', '0036501234', '0037894561'];
            const randomRFID = testRFIDs[Math.floor(Math.random() * testRFIDs.length)];
            
            document.getElementById('rfidTestInput').value = randomRFID;
            
            // Simulate the check for the simulated RFID
            const testStatus = document.getElementById('rfidTestStatus');
            testStatus.innerHTML = `
                <div style="background: #dbeafe; color: #1e40af; padding: 12px; border-radius: 8px; display: flex; align-items: center; gap: 8px;">
                    <i class="fas fa-sync fa-spin"></i> Checking RFID: ${randomRFID}...
                </div>
            `;

            setTimeout(() => {
                // For simulation, we'll randomly show duplicate or available
                const isDuplicate = Math.random() > 0.7; // 30% chance of duplicate
                
                if (isDuplicate) {
                    testStatus.innerHTML = `
                        <div style="background: #fef2f2; color: #991b1b; padding: 12px; border-radius: 8px; display: flex; align-items: center; gap: 8px;">
                            <i class="fas fa-exclamation-triangle"></i> 
                            <div>
                                <strong>RFID ALREADY REGISTERED</strong><br>
                                Student: John Doe<br>
                                ID: 2023001
                            </div>
                        </div>
                    `;
                } else {
                    testStatus.innerHTML = `
                        <div style="background: #d1fae5; color: #065f46; padding: 12px; border-radius: 8px; display: flex; align-items: center; gap: 8px;">
                            <i class="fas fa-check-circle"></i> 
                            <div>
                                <strong>RFID READY FOR REGISTRATION</strong><br>
                                RFID Number: ${randomRFID}
                            </div>
                        </div>
                    `;
                    document.getElementById('rfid_uid').value = randomRFID;
                }
            }, 1000);
        }

        // Auto-focus on RFID field when page loads
        setTimeout(() => {
            document.getElementById('rfid_uid').focus();
        }, 500);
    </script>
</body>
</html>
<?php include 'admin_layout_end.php'; ?>