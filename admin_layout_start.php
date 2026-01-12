<?php require 'auth.php'; ?>
<!doctype html><html><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Admin Dashboard</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<style>
  :root {
    --bg: #f0f7fa;
    --brand: #0ea5b7;
    --brand-light: #e0f2fe;
    --dark: #0b4b55;
    --text: #334155;
    --text-light: #64748b;
    --border: #e2e8f0;
    --sidebar-bg: #ffffff;
    --card-bg: #ffffff;
    --hover: #f1f5f9;
    --active: #dbeafe;
  }
  
  * {
    box-sizing: border-box;
    margin: 0;
    padding: 0;
  }
  
  body {
    margin: 0;
    background: var(--bg);
    font-family: 'Segoe UI', system-ui, -apple-system, Roboto, Arial, sans-serif;
    color: var(--text);
    line-height: 1.6;
  }
  
  .shell {
    display: flex;
    min-height: 100vh;
  }
  
  .side {
    width: 280px;
    background: var(--sidebar-bg);
    padding: 24px 16px;
    border-right: 1px solid var(--border);
    position: fixed;
    height: 100vh;
    overflow-y: auto;
    z-index: 1000;
    box-shadow: 0 0 20px rgba(0, 0, 0, 0.05);
  }
  
  .side-header {
    padding: 0 12px 20px 12px;
    border-bottom: 1px solid var(--border);
    margin-bottom: 16px;
    text-align: center;
  }
  
  .logo-container {
    width: 80px;
    height: 80px;
    border-radius: 50%;
    background: var(--brand-light);
    margin: 0 auto 16px;
    display: flex;
    align-items: center;
    justify-content: center;
    border: 3px solid var(--brand);
    overflow: hidden;
  }
  
  .logo {
    width: 100%;
    height: 100%;
    object-fit: cover;
  }
  
  .side-title {
    font-weight: 800;
    font-size: 22px;
    color: var(--brand);
    margin: 0;
  }
  
  .side-subtitle {
    font-size: 14px;
    color: var(--text-light);
    margin-top: 4px;
  }
  
  .item {
    display: flex;
    align-items: center;
    gap: 14px;
    padding: 14px 16px;
    border-radius: 12px;
    color: var(--text);
    text-decoration: none;
    margin: 6px 0;
    transition: all 0.3s ease;
    font-weight: 500;
  }
  
  .item:hover {
    background: var(--hover);
    transform: translateX(4px);
  }
  
  .item.active {
    background: var(--active);
    color: var(--brand);
    font-weight: 600;
    box-shadow: 0 4px 12px rgba(14, 165, 183, 0.15);
  }
  
  .item i {
    width: 20px;
    text-align: center;
    font-size: 18px;
  }
  
  .logout-section {
    margin-top: 30px;
    padding-top: 20px;
    border-top: 1px solid var(--border);
  }
  
  .main {
    flex: 1;
    padding: 28px;
    margin-left: 280px;
    width: calc(100% - 280px);
  }
  
  .topbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 24px;
    padding: 20px;
    background: var(--card-bg);
    border-radius: 16px;
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
  }
  
  .topbar h1 {
    margin: 0;
    color: var(--dark);
    font-size: 28px;
    font-weight: 700;
  }
  
  .user-info {
    display: flex;
    align-items: center;
    gap: 12px;
    color: var(--text-light);
    font-weight: 500;
  }
  
  .user-badge {
    background: var(--brand-light);
    color: var(--brand);
    padding: 8px 16px;
    border-radius: 20px;
    font-size: 14px;
    font-weight: 600;
  }
  
  .card {
    background: var(--card-bg);
    border-radius: 20px;
    padding: 24px;
    box-shadow: 0 4px 20px rgba(0, 0, 0, 0.06);
    margin-bottom: 24px;
    border: 1px solid var(--border);
  }
  
  table {
    width: 100%;
    border-collapse: collapse;
    background: var(--card-bg);
    border-radius: 14px;
    overflow: hidden;
    margin-top: 16px;
  }
  
  th, td {
    padding: 16px 20px;
    border: 1px solid var(--border);
    text-align: left;
  }
  
  th {
    background: #f8fafc;
    font-weight: 600;
    color: var(--text);
    font-size: 14px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
  }
  
  input, select {
    padding: 14px 16px;
    border: 2px solid var(--border);
    border-radius: 12px;
    width: 100%;
    font-size: 16px;
    transition: border-color 0.3s ease;
  }
  
  input:focus, select:focus {
    outline: none;
    border-color: var(--brand);
    box-shadow: 0 0 0 3px rgba(14, 165, 183, 0.1);
  }
  
  button {
    padding: 14px 24px;
    border: none;
    border-radius: 12px;
    background: var(--brand);
    color: #fff;
    cursor: pointer;
    font-weight: 600;
    font-size: 16px;
    transition: all 0.3s ease;
  }
  
  button:hover {
    background: #0891b2;
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(14, 165, 183, 0.3);
  }
  
  .muted {
    color: var(--text-light);
  }
  
  @media (max-width: 1024px) {
    .side {
      width: 240px;
    }
    .main {
      margin-left: 240px;
      width: calc(100% - 240px);
    }
  }
  
  @media (max-width: 768px) {
    .side {
      position: relative;
      width: 100%;
      height: auto;
      padding: 20px;
    }
    .main {
      margin-left: 0;
      width: 100%;
      padding: 20px;
    }
    .topbar {
      flex-direction: column;
      gap: 16px;
      text-align: center;
    }
    .item {
      padding: 12px 14px;
    }
  }
  
  @keyframes fadeIn {
    from { opacity: 0; transform: translateY(10px); }
    to { opacity: 1; transform: translateY(0); }
  }
  
  .card {
    animation: fadeIn 0.5s ease-out;
  }
</style>
</head>
<body>
<div class="shell">
  <div class="side">
    <div class="side-header">
      <div class="logo-container">
        <img src="OIP.jpg" alt="SSU Logo" class="logo">
      </div>
      <div class="side-title">Admin Dashboard</div>
      <div class="side-subtitle">RFID Monitoring System</div>
    </div>
    
    <a class="item <?=($active??'')==='dash'?'active':''?>" href="dashboard.php">
      <i class="fas fa-chart-bar"></i> Dashboard
    </a>
    <a class="item <?=($active??'')==='stud'?'active':''?>" href="students.php">
      <i class="fas fa-user-graduate"></i> Register Student
    </a>
    <a class="item <?=($active??'')==='dept'?'active':''?>" href="departments.php">
      <i class="fas fa-building"></i> Departments
    </a>
    
    <a class="item <?=($active??'')==='rep'?'active':''?>" href="reports.php">
      <i class="fas fa-chart-line"></i> Reports
    </a>
    
    <div class="logout-section">
      <a class="item" href="logout.php">
        <i class="fas fa-sign-out-alt"></i> Logout (<?=htmlspecialchars($_SESSION['admin_user'])?>)
      </a>
    </div>
  </div>
  
  <div class="main">