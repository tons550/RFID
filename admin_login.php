<?php require 'db.php';
if (isset($_SESSION['admin_id'])) { header("Location: admin_dashboard.php"); exit; }

$msg = $_SESSION['flash'] ?? ''; unset($_SESSION['flash']);

if (!empty($_POST['username']) && !empty($_POST['password'])) {
  $u = trim($_POST['username']);
  $p = $_POST['password'];
  $stmt = $pdo->prepare("SELECT * FROM admins WHERE username=?");
  $stmt->execute([$u]);
  $admin = $stmt->fetch();
  if ($admin && password_verify($p, $admin['password_hash'])) {
    $_SESSION['admin_id'] = $admin['id'];
    $_SESSION['admin_user'] = $admin['username'];
    header("Location: admin_dashboard.php"); exit;
  } else { $msg = "Invalid credentials."; }
}
?>
<!doctype html><html><head><meta charset="utf-8"><title>Admin Login - RFID System</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<style>
  * {
    box-sizing: border-box;
    margin: 0;
    padding: 0;
  }
  
  body {
    margin: 0;
    background: linear-gradient(135deg, #eaf6ff 0%, #d1ebf5 100%);
    font-family: system-ui, -apple-system, Segoe UI, Roboto, Ubuntu, sans-serif;
    min-height: 100vh;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 20px;
  }
  
  .login-container {
    width: 100%;
    max-width: 420px;
    margin: 0 auto;
  }
  
  .box {
    background: #fff;
    padding: 40px 35px;
    border-radius: 20px;
    box-shadow: 0 15px 35px rgba(0, 0, 0, 0.1);
    transition: transform 0.3s ease, box-shadow 0.3s ease;
  }
  
  .box:hover {
    transform: translateY(-5px);
    box-shadow: 0 20px 45px rgba(0, 0, 0, 0.15);
  }
  
  .logo {
    text-align: center;
    margin-bottom: 30px;
  }
  
  .logo h1 {
    color: #0ea5b7;
    font-size: 28px;
    margin-bottom: 8px;
    font-weight: 700;
  }
  
  .logo p {
    color: #64748b;
    font-size: 16px;
  }
  
  h2 {
    color: #1e293b;
    margin: 0 0 25px;
    font-size: 24px;
    text-align: center;
    font-weight: 600;
  }
  
  .form-group {
    margin-bottom: 20px;
  }
  
  input {
    width: 100%;
    padding: 15px 18px;
    border: 2px solid #e2e8f0;
    border-radius: 12px;
    font-size: 16px;
    transition: all 0.3s ease;
    background-color: #f8fafc;
  }
  
  input:focus {
    outline: none;
    border-color: #0ea5b7;
    background-color: #fff;
    box-shadow: 0 0 0 3px rgba(14, 165, 183, 0.2);
  }
  
  input::placeholder {
    color: #94a3b8;
  }
  
  button {
    width: 100%;
    padding: 16px;
    border: none;
    background: linear-gradient(135deg, #0ea5b7 0%, #0891b2 100%);
    color: #fff;
    border-radius: 12px;
    cursor: pointer;
    font-weight: 600;
    font-size: 16px;
    transition: all 0.3s ease;
    margin-top: 10px;
  }
  
  button:hover {
    background: linear-gradient(135deg, #0891b2 0%, #0ea5b7 100%);
    transform: translateY(-2px);
    box-shadow: 0 5px 15px rgba(14, 165, 183, 0.4);
  }
  
  .links {
    margin-top: 25px;
    text-align: center;
  }
  
  .links a {
    color: #0ea5b7;
    text-decoration: none;
    transition: color 0.3s ease;
    display: block;
    margin-bottom: 12px;
    font-weight: 500;
  }
  
  .links a:hover {
    color: #0891b2;
    text-decoration: underline;
  }
  
  .msg {
    margin: 15px 0;
    padding: 12px 16px;
    background-color: #fef2f2;
    color: #dc2626;
    border-radius: 10px;
    border-left: 4px solid #dc2626;
    font-size: 15px;
    text-align: center;
  }
  
  .success-msg {
    background-color: #f0fdf4;
    color: #16a34a;
    border-left: 4px solid #16a34a;
  }
  
  @media (max-width: 480px) {
    .box {
      padding: 30px 25px;
    }
    
    input, button {
      padding: 14px 16px;
    }
  }
</style>
</head>
<body>
  <div class="login-container">
    <div class="box">
      <div class="logo">
        <h1>RFID Monitoring System</h1>
        <p>Admin Portal</p>
      </div>
      
      <h2>Sign In</h2>
      
      <?php if($msg): ?>
        <div class="msg"><?=htmlspecialchars($msg)?></div>
      <?php endif; ?>
      
      <form method="post">
        <div class="form-group">
          <input name="username" placeholder="Username" required>
        </div>
        
        <div class="form-group">
          <input name="password" type="password" placeholder="Password" required>
        </div>
        
        <button type="submit">Login</button>
      </form>
      
      <div class="links">
        <a href="admin_register.php">Create Admin Account</a>
        <a href="index.php">← Back to User Dashboard</a>
      </div>
    </div>
  </div>
</body>
</html>