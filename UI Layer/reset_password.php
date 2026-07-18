<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';

$rawToken = $_GET['token'] ?? $_POST['token'] ?? '';
$error = null;
$success = false;

function find_valid_reset(string $rawToken): ?array {
    $hash = hash('sha256', $rawToken);
    $stmt = db()->prepare('SELECT * FROM password_resets WHERE token_hash = ? AND used = 0 AND expires_at > NOW()');
    $stmt->execute([$hash]);
    $row = $stmt->fetch();
    return $row ?: null;
}

if ($rawToken === '' || find_valid_reset($rawToken) === null) {
    $error = 'This reset link is invalid or has expired. Request a new one.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $password = (string) ($_POST['password'] ?? '');
    $confirm = (string) ($_POST['password_confirm'] ?? '');

    if (strlen($password) < 10) {
        $error = 'Password must be at least 10 characters.';
    } elseif ($password !== $confirm) {
        $error = 'Passwords do not match.';
    } else {
        $reset = find_valid_reset($rawToken);
        $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
        $hash = password_hash($password, $algo);

        db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([$hash, $reset['user_id']]);
        db()->prepare('UPDATE password_resets SET used = 1 WHERE id = ?')->execute([$reset['id']]);
        // Revoke any existing sessions row for this user as a precaution
        // (your schema already tracks sessions via the `sessions` table).
        db()->prepare('UPDATE sessions SET revoked = 1 WHERE user_id = ?')->execute([$reset['user_id']]);

        $success = true;
    }
}
?>
<!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Set new password — Plant Brain</title>
<link rel="stylesheet" href="/assets/css/style.css"></head>
<body>
<div class="login-wrap">
  <div class="card">
    <h2>Set a new password</h2>
    <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
    <?php if ($success): ?>
      <div class="alert alert-success">Password updated. You can now log in.</div>
      <p><a href="/login.php" class="btn">Go to log in</a></p>
    <?php elseif (!$error): ?>
      <form method="POST" action="/reset_password.php">
        <input type="hidden" name="token" value="<?= e($rawToken) ?>">
        <div class="form-group"><label>New password</label><input type="password" name="password" required minlength="10"></div>
        <div class="form-group"><label>Confirm password</label><input type="password" name="password_confirm" required minlength="10"></div>
        <button type="submit" class="btn">Update password</button>
      </form>
    <?php endif; ?>
  </div>
</div>
</body></html>
