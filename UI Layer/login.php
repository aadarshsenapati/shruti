<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';

if (current_user() !== null) {
    header('Location: pages/dashboard.php');
    exit;
}

$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $password = (string) ($_POST['password'] ?? '');

    if ($email === '' || $password === '') {
        $error = 'Enter both email and password.';
    } else {
        try {
            $stmt = db()->prepare('SELECT * FROM users WHERE email = ?');
            $stmt->execute([$email]);
            $user = $stmt->fetch();
        } catch (PDOException $e) {
            error_log('Login DB error: ' . $e->getMessage());
            $error = 'Could not reach the login database. If this is a fresh install, '
                . 'make sure the `users` table exists — see README.md.';
            $user = null;
        }

        if (!isset($error) && $user && password_verify($password, $user['password_hash'])) {
            if (!$user['is_active']) {
                $error = 'This account has been deactivated.';
            } else {
                session_regenerate_id(true); // prevent session fixation on privilege change
                $_SESSION['user'] = [
                    'id' => $user['id'], 'name' => $user['name'], 'email' => $user['email'],
                    'role' => $user['role'], 'hr_role' => $user['hr_role'], 'emp_id' => $user['emp_id'],
                    'department' => $user['department'], 'manager_id' => $user['manager_id'],
                ];
                log_activity('login');
                header('Location: pages/dashboard.php');
                exit;
            }
        } elseif (!isset($error)) {
            $error = 'Invalid email or password.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Log in — SHRUTI</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@500;600;700&family=IBM+Plex+Mono:wght@400;500;600&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/css/style.css"></head>
<body>
<div class="login-wrap">
  <div class="card">
  <div class="card-header"> <h2><span>SHRUTI</span></h2> </div>
  <div class="card-body">
    <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
    <form method="POST" action="login.php">
      <div class="form-group"><label>Email</label><input type="email" name="email" required autofocus value="<?= e($_POST['email'] ?? '') ?>"></div>
      <div class="form-group"><label>Password</label><input type="password" name="password" required></div>
      <button type="submit" class="btn">Log in</button>
	   <a href="index.php" style="float: right;">Back to Home </a>
    </form>
    
  </div>
  <div class="card-footer">
  <p style="display:flex;justify-content:space-between;">
      <a href="forgot_password.php">Forgot password?</a>
      <a href="signup.php">Have an invite code?</a>
    </p>
  </div>
 </div>

</div>


</body></html>
