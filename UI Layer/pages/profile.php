<?php
$pageTitle = 'My profile';
$active = 'profile';
require __DIR__ . '/../includes/header.php';

$user = current_user();
$error = null;
$success = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name'] ?? '');
    $phone = trim($_POST['phone'] ?? '') ?: null;
    $newPassword = (string) ($_POST['new_password'] ?? '');
    $currentPassword = (string) ($_POST['current_password'] ?? '');

    if ($name === '') {
        $error = 'Name is required.';
    } else {
        $stmt = db()->prepare('SELECT * FROM users WHERE id = ?');
        $stmt->execute([$user['id']]);
        $row = $stmt->fetch();

        if ($newPassword !== '' && !password_verify($currentPassword, $row['password_hash'])) {
            $error = 'Current password is incorrect.';
        } elseif ($newPassword !== '' && strlen($newPassword) < 10) {
            $error = 'New password must be at least 10 characters.';
        } else {
            // Only name, phone, and (optionally) password are ever writable
            // here — emp_id, hr_role, role, department, manager_id are
            // deliberately absent from this form and from this query.
            if ($newPassword !== '') {
                $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
                db()->prepare('UPDATE users SET name = ?, phone = ?, password_hash = ? WHERE id = ?')
                    ->execute([$name, $phone, password_hash($newPassword, $algo), $user['id']]);
            } else {
                db()->prepare('UPDATE users SET name = ?, phone = ? WHERE id = ?')->execute([$name, $phone, $user['id']]);
            }
            $_SESSION['user']['name'] = $name;
            log_activity('updated_profile');
            $success = 'Profile updated.';
        }
    }
}

$stmt = db()->prepare('SELECT * FROM users WHERE id = ?');
$stmt->execute([$user['id']]);
$me = $stmt->fetch();
?>
<h1>My profile</h1>

<?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
<?php if ($success): ?><div class="alert alert-success"><?= e($success) ?></div><?php endif; ?>

<div class="card">
<div class="card-header"> <h3>Read-only (contact HR or Admin to change these)</h3></div>
  <div class="card-body">
  <table>
    <tr><td>Employee ID</td><td style="font-family:monospace;"><?= e($me['emp_id'] ?? 'Not yet assigned') ?></td></tr>
    <tr><td>Email</td><td><?= e($me['email']) ?></td></tr>
    <tr><td>HR role</td><td><?= e(str_replace('_', ' ', $me['hr_role'])) ?></td></tr>
    <tr><td>Plant role</td><td><?= e($me['role']) ?></td></tr>
    <tr><td>Department</td><td><?= e($me['department'] ?? '—') ?></td></tr>
  </table>
</div>
</div>

<div class="card">
<div class="card-header"><h3>Editable</h3></div>
 <div class="card-body">
  <form method="POST" action="/pages/profile.php">
    <div class="form-group"><label>Full name</label><input type="text" name="name" required value="<?= e($me['name']) ?>"></div>
    <div class="form-group"><label>Phone</label><input type="text" name="phone" value="<?= e($me['phone'] ?? '') ?>"></div>
    <hr style="border-color:var(--border);margin:16px 0;">
    <p class="text-muted" style="font-size:12px;">Leave both password fields blank to keep your current password.</p>
    <div class="form-group"><label>Current password</label><input type="password" name="current_password"></div>
    <div class="form-group"><label>New password</label><input type="password" name="new_password" minlength="10"></div>
    <button type="submit" class="btn">Save changes</button>
  </form>
</div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
