<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';

if (current_user() !== null) {
    header('Location: pages/dashboard.php');
    exit;
}

$error = null;
$prefilledCode = trim($_GET['code'] ?? $_POST['code'] ?? '');

function find_valid_code(string $code): ?array {
    $stmt = db()->prepare('SELECT * FROM reference_codes WHERE code = ? AND used_at IS NULL AND expires_at > NOW()');
    $stmt->execute([$code]);
    $row = $stmt->fetch();
    return $row ?: null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $code = trim($_POST['code'] ?? '');
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = (string) ($_POST['password'] ?? '');
    $confirm = (string) ($_POST['password_confirm'] ?? '');

    $refCode = $code !== '' ? find_valid_code($code) : null;

    if ($refCode === null) {
        $error = 'This invite code is invalid, already used, or has expired. Ask whoever onboarded you for a new one.';
    } elseif ($name === '' || $email === '' || $password === '') {
        $error = 'Name, email, and password are required.';
    } elseif (strlen($password) < 10) {
        $error = 'Password must be at least 10 characters.';
    } elseif ($password !== $confirm) {
        $error = 'Passwords do not match.';
    } else {
        $existing = db()->prepare('SELECT id FROM users WHERE email = ?');
        $existing->execute([$email]);
        if ($existing->fetch()) {
            $error = 'An account with that email already exists.';
        } else {
            db()->beginTransaction();
            try {
                $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
                db()->prepare('INSERT INTO users (name, email, password_hash, hr_role, department, manager_id, role)
                    VALUES (?, ?, ?, ?, ?, ?, ?)')->execute([
                    $name, $email, password_hash($password, $algo),
                    $refCode['assigned_hr_role'], $refCode['assigned_department'], $refCode['assigned_manager_id'],
                    'viewer', // default plant-permission role; an admin can raise this later
                ]);
                $newUserId = (int) db()->lastInsertId();
                db()->prepare('UPDATE users SET emp_id = ? WHERE id = ?')->execute(['EMP-' . str_pad((string) $newUserId, 5, '0', STR_PAD_LEFT), $newUserId]);
                db()->prepare('UPDATE reference_codes SET used_at = NOW(), used_by = ? WHERE id = ?')->execute([$newUserId, $refCode['id']]);
                db()->commit();
            } catch (Throwable $ex) {
                db()->rollBack();
                error_log('Signup failed: ' . $ex->getMessage());
                $error = 'Something went wrong creating your account. Please try again.';
            }

            if (!isset($error)) {
                $stmt = db()->prepare('SELECT * FROM users WHERE id = ?');
                $stmt->execute([$newUserId]);
                $user = $stmt->fetch();
                session_regenerate_id(true);
                $_SESSION['user'] = [
                    'id' => $user['id'], 'name' => $user['name'], 'email' => $user['email'],
                    'role' => $user['role'], 'hr_role' => $user['hr_role'], 'emp_id' => $user['emp_id'],
                    'department' => $user['department'], 'manager_id' => $user['manager_id'],
                ];
                log_activity('signup', 'user', (string) $user['id'], 'Onboarded via reference code');
                header('Location: /pages/dashboard.php');
                exit;
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Sign up — SHRUTI</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@500;600;700&family=IBM+Plex+Mono:wght@400;500;600&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/css/style.css"></head>
<body>
<div class="login-wrap">
  <div class="card">
	<div class="card-header"> <h2><span>SHRUTI</span></h2> </div>
	<div class="card-body">
    <h2>Create your account</h2>
    <p class="text-muted" style="font-size:12px;">You need an invite code from your manager or HR to sign up.</p>
    <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
    <form method="POST" action="signup.php">
      <div class="form-group"><label>Invite code</label><input type="text" name="code" required value="<?= e($prefilledCode) ?>" style="font-family:monospace;text-transform:uppercase;"></div>
      <div class="form-group"><label>Full name</label><input type="text" name="name" required value="<?= e($_POST['name'] ?? '') ?>"></div>
      <div class="form-group"><label>Email</label><input type="email" name="email" required value="<?= e($_POST['email'] ?? '') ?>"></div>
      <div class="form-group"><label>Password</label><input type="password" name="password" required minlength="10"></div>
      <div class="form-group"><label>Confirm password</label><input type="password" name="password_confirm" required minlength="10"></div>
      <button type="submit" class="btn">Create account</button>
	  <a href="index.php" style="float: right;">Back to Home </a>
    </form>
  </div>
  <div class="card-footer"> <p style="margin-top:14px;"><a href="login.php">Already have an account? Log in</a></p></div>
  </div>
</div>
</body></html>
