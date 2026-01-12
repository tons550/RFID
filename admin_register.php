<?php require 'db.php';

// Initialize variables
$err = '';

if (!empty($_POST['username']) && !empty($_POST['password']) && !empty($_POST['confirm_password'])) {
  $u = trim($_POST['username']);
  $p = $_POST['password'];
  $cp = $_POST['confirm_password'];
  
  // Validate username length
  if (strlen($u) < 3) {
    $err = "Username must be at least 3 characters long.";
  } 
  // Validate password length
  elseif (strlen($p) < 6) {
    $err = "Password must be at least 6 characters long.";
  }
  // Check if passwords match
  elseif ($p !== $cp) {
    $err = "Passwords do not match.";
  } else {
    // Hash password and insert into database
    $p_hashed = password_hash($p, PASSWORD_DEFAULT);
    try {
      $stmt = $pdo->prepare("INSERT INTO admins (username, password_hash) VALUES (?, ?)");
      $stmt->execute([$u, $p_hashed]);
      $_SESSION['flash'] = "Registration successful! You can now log in.";
      header("Location: admin_login.php"); 
      exit;
    } catch (Exception $e) {
      $err = "Username already taken.";
    }
  }
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <title>Admin Register - RFID System</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <style>
    * {
      box-sizing: border-box;
      margin: 0;
      padding: 0;
    }
    
    body {
      margin: 0;
      background: #f8fafc;
      font-family: 'Segoe UI', system-ui, -apple-system, sans-serif;
      min-height: 100vh;
      display: flex;
      align-items: center;
      justify-content: center;
      padding: 20px;
      line-height: 1.5;
    }
    
    .register-container {
      width: 100%;
      max-width: 400px;
    }
    
    .box {
      background: #fff;
      padding: 40px;
      border-radius: 12px;
      box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
      border: 1px solid #e2e8f0;
    }
    
    .logo {
      text-align: center;
      margin-bottom: 30px;
    }
    
    .logo h1 {
      color: #0ea5b7;
      font-size: 24px;
      margin-bottom: 8px;
      font-weight: 600;
    }
    
    .logo p {
      color: #64748b;
      font-size: 14px;
    }
    
    h2 {
      color: #1e293b;
      margin: 0 0 25px;
      font-size: 20px;
      text-align: center;
      font-weight: 600;
    }
    
    .form-group {
      margin-bottom: 20px;
    }
    
    input {
      width: 100%;
      padding: 12px 16px;
      border: 1px solid #d1d5db;
      border-radius: 8px;
      font-size: 14px;
      transition: border-color 0.2s;
      background-color: #fff;
    }
    
    input:focus {
      outline: none;
      border-color: #0ea5b7;
      box-shadow: 0 0 0 2px rgba(14, 165, 183, 0.1);
    }
    
    input::placeholder {
      color: #9ca3af;
    }
    
    button {
      width: 100%;
      padding: 12px;
      border: none;
      background: #0ea5b7;
      color: #fff;
      border-radius: 8px;
      cursor: pointer;
      font-weight: 500;
      font-size: 14px;
      transition: background-color 0.2s;
      margin-top: 10px;
    }
    
    button:hover {
      background: #0891b2;
    }
    
    .links {
      margin-top: 20px;
      text-align: center;
    }
    
    .links a {
      color: #0ea5b7;
      text-decoration: none;
      font-size: 14px;
      font-weight: 500;
    }
    
    .links a:hover {
      text-decoration: underline;
    }
    
    .err {
      margin: 15px 0;
      padding: 12px 16px;
      background-color: #fef2f2;
      color: #dc2626;
      border-radius: 6px;
      border: 1px solid #fecaca;
      font-size: 14px;
      text-align: center;
    }
    
    .requirements {
      background: #f8fafc;
      border-radius: 6px;
      padding: 16px;
      margin-top: 20px;
      font-size: 13px;
      border: 1px solid #e2e8f0;
    }
    
    .requirements h3 {
      margin-bottom: 8px;
      color: #374151;
      font-size: 14px;
      font-weight: 600;
    }
    
    .requirements ul {
      list-style: none;
      color: #6b7280;
    }
    
    .requirements li {
      margin-bottom: 6px;
      padding-left: 16px;
      position: relative;
    }
    
    .requirements li:before {
      content: "•";
      color: #0ea5b7;
      position: absolute;
      left: 0;
    }
    
    @media (max-width: 480px) {
      .box {
        padding: 30px 24px;
      }
    }
  </style>
</head>
<body>
  <div class="register-container">
    <div class="box">
      <div class="logo">
        <h1>RFID Monitoring System</h1>
        <p>Admin Registration</p>
      </div>
      
      <h2>Create Admin Account</h2>
      
      <?php if(!empty($err)): ?>
        <div class='err'>
          <?php echo $err; ?>
        </div>
      <?php endif; ?>
      
      <form method="post" id="registerForm">
        <div class="form-group">
          <input name="username" placeholder="Username" required 
                 value="<?php echo !empty($_POST['username']) ? htmlspecialchars($_POST['username']) : ''; ?>">
        </div>
        
        <div class="form-group">
          <input name="password" type="password" id="password" placeholder="Password" required>
        </div>
        
        <div class="form-group">
          <input name="confirm_password" type="password" id="confirmPassword" placeholder="Confirm Password" required>
        </div>
        
        <button type="submit">Create Account</button>
      </form>
      
      <div class="requirements">
        <h3>Password Requirements</h3>
        <ul>
          <li>At least 6 characters long</li>
          <li>Username must be unique</li>
          <li>Both passwords must match</li>
        </ul>
      </div>
      
      <div class="links">
        <a href="admin_login.php">← Back to Login</a>
      </div>
    </div>
  </div>

  <script>
    // Simple form validation
    document.getElementById('registerForm').addEventListener('submit', function(e) {
      const password = document.getElementById('password').value;
      const confirmPassword = document.getElementById('confirmPassword').value;
      
      if (password !== confirmPassword) {
        e.preventDefault();
        alert('Passwords do not match. Please check and try again.');
        document.getElementById('confirmPassword').focus();
      }
    });
  </script>
</body>
</html>