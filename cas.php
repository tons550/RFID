<?php 
$active = 'dept'; 
include 'admin_layout_start.php'; 
require 'db.php';

// Get CAS department info
$casDept = $pdo->query("SELECT * FROM departments WHERE LOWER(name) = 'college of arts & sciences'")->fetch();

if (!$casDept) {
    die("College of Arts & Sciences department not found!");
}

// Get CAS students
$stmt = $pdo->prepare("
    SELECT s.*, d.name as department_name 
    FROM students s 
    LEFT JOIN departments d ON s.department_id = d.id 
    WHERE s.department_id = ?
    ORDER BY s.last_name, s.first_name
");
$stmt->execute([$casDept['id']]);
$casStudents = $stmt->fetchAll();
$studentCount = count($casStudents);

// Handle delete
if (isset($_GET['delete'])) {
    $studentId = $_GET['delete'];
    $stmt = $pdo->prepare("DELETE FROM students WHERE student_id = ?");
    $stmt->execute([$studentId]);
    header("Location: cas.php");
    exit();
}

// Handle add student
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_student'])) {
    $stmt = $pdo->prepare("
        INSERT INTO students (first_name, last_name, middle_initial, contact, rfid, department_id) 
        VALUES (?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([
        $_POST['first_name'], 
        $_POST['last_name'], 
        $_POST['middle_initial'], 
        $_POST['contact'], 
        $_POST['rfid'], 
        $casDept['id']
    ]);
    header("Location: cas.php");
    exit();
}
?>

<div class="container-fluid px-4">
    <!-- Breadcrumb -->
    <h5 class="mt-4">
        <a href="departments.php" class="text-decoration-none">Departments</a> › College Of Arts & Sciences
    </h5>

    <!-- Student Count Card -->
    <div class="card mb-4">
        <div class="card-body d-flex justify-content-between align-items-center">
            <div>
                <h6><i class="bi bi-people"></i> <?= $studentCount ?> Students in Department</h6>
            </div>
            <div>
                <a href="departments.php" class="btn btn-secondary">← Back to Departments</a>
                <button class="btn btn-primary" data-bs-toggle="collapse" data-bs-target="#addStudentForm">
                    + Add Student
                </button>
            </div>
        </div>
    </div>

    <!-- Students Table -->
    <div class="card mb-4">
        <div class="card-header">
            <i class="bi bi-list"></i> Students in This Department
            <span class="badge bg-success float-end"><?= $studentCount ?> students</span>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover align-middle">
                    <thead class="table-light">
                        <tr>
                            <th>ID</th>
                            <th>NAME</th>
                            <th>CONTACT</th>
                            <th>RFID</th>
                            <th>ACTIONS</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($studentCount > 0): ?>
                            <?php foreach ($casStudents as $student): ?>
                                <tr>
                                    <td><?= htmlspecialchars($student['student_id']) ?></td>
                                    <td>
                                        <?= htmlspecialchars($student['last_name'] . ', ' . $student['first_name'] . ' ' . ($student['middle_initial'] ?? '')) ?>
                                    </td>
                                    <td><?= htmlspecialchars($student['contact'] ?? '—') ?></td>
                                    <td><?= htmlspecialchars($student['rfid'] ?? '—') ?></td>
                                    <td>
                                        <a href="edit_student.php?id=<?= $student['student_id'] ?>" class="btn btn-sm btn-primary">
                                            <i class="bi bi-pencil"></i> Edit
                                        </a>
                                        <a href="cas.php?delete=<?= $student['student_id'] ?>" 
                                           class="btn btn-sm btn-danger"
                                           onclick="return confirm('Delete this student?')">
                                           <i class="bi bi-trash"></i> Delete
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="5" class="text-center">No students found in this department</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Add Student Form -->
    <div class="collapse" id="addStudentForm">
        <div class="card">
            <div class="card-header">
                Add Student
            </div>
            <div class="card-body">
                <form method="POST" action="cas.php">
                    <input type="hidden" name="add_student" value="1">
                    <div class="row">
                        <div class="col-md-3 mb-3">
                            <label for="first_name">First Name</label>
                            <input type="text" class="form-control" name="first_name" required>
                        </div>
                        <div class="col-md-3 mb-3">
                            <label for="last_name">Last Name</label>
                            <input type="text" class="form-control" name="last_name" required>
                        </div>
                        <div class="col-md-2 mb-3">
                            <label for="middle_initial">Middle Initial</label>
                            <input type="text" class="form-control" name="middle_initial" maxlength="1">
                        </div>
                        <div class="col-md-2 mb-3">
                            <label for="contact">Contact</label>
                            <input type="text" class="form-control" name="contact" required>
                        </div>
                        <div class="col-md-2 mb-3">
                            <label for="rfid">RFID</label>
                            <input type="text" class="form-control" name="rfid" required>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-success">Save Student</button>
                </form>
            </div>
        </div>
    </div>
</div>

<?php include 'admin_layout_end.php'; ?>
