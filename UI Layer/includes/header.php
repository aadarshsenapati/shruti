<?php
require_once __DIR__ . '/../config.php';
require_login();
$user = current_user();
$active = $active ?? '';
?>
<!DOCTYPE html>
<html lang="en"><head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($pageTitle ?? 'Plant Brain') ?> — Plant Brain</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@500;600;700&family=IBM+Plex+Mono:wght@400;500;600&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
<header class="topbar">
  <div class="lp-brand">
  <span class="lp-brand-mark">S</span> 
 <a href="../index.php"> <strong>SHRUTI</strong></a>
  
  </div>
  <div class="user-info"><?= e($user['name']) ?> (<?= e(str_replace('_', ' ', $user['hr_role'] ?? 'employee')) ?>)   
  <a href="profile.php" style="margin-left:15px;"> <i class="fa-solid fa-user"></i> My profile</a>   
  <a href="../logout.php" style="margin-left:15px;"><i class="fa-solid fa-arrow-right-from-bracket"></i> Log out</a></div>
</header>
<nav class="nav">
  <a href="dashboard.php" class="<?= $active === 'dashboard' ? 'active' : '' ?>">Dashboard</a>
  <a href="assets.php" class="<?= $active === 'assets' ? 'active' : '' ?>">Assets</a>
  <a href="search.php" class="<?= $active === 'search' ? 'active' : '' ?>">Search</a>
  <a href="chat.php" class="<?= $active === 'chat' ? 'active' : '' ?>">AI Chat</a>
  <a href="upload.php" class="<?= $active === 'upload' ? 'active' : '' ?>">Upload Document</a>
  <a href="incidents.php" class="<?= $active === 'incidents' ? 'active' : '' ?>">Incident Patterns</a>
  <a href="knowledge_graph.php" class="<?= $active === 'kg' ? 'active' : '' ?>">Knowledge Graph</a>
  <a href="org_chart.php" class="<?= $active === 'org_chart' ? 'active' : '' ?>">Org Chart</a>
  <?php if (!empty($user['hr_role']) && hr_rank($user['hr_role']) >= HR_RANK['jr_hr']): ?>
    <a href="onboard.php" class="<?= $active === 'onboard' ? 'active' : '' ?>">Onboard Employee</a>
    <a href="personnel.php" class="<?= $active === 'personnel' ? 'active' : '' ?>">Personnel</a>
  <?php endif; ?>
  <?php if (($user['hr_role'] ?? '') === 'admin' || ($user['role'] ?? '') === 'admin'): ?>
    <a href="compliance_rules.php" class="<?= $active === 'compliance_rules' ? 'active' : '' ?>">Compliance Rules</a>
  <?php endif; ?>
  <?php if (($user['hr_role'] ?? '') === 'admin'): ?>
    <a href="admin_users.php" class="<?= $active === 'admin_users' ? 'active' : '' ?>">User Admin</a>
  <?php endif; ?>
</nav>
<main>
