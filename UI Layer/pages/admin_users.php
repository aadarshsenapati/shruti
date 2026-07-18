<?php
$pageTitle = 'User administration';
$active = 'admin_users';
require __DIR__ . '/../includes/header.php';

$user = current_user();
require_hr_rank(HR_RANK['admin']);

$error = null;
$success = null;

$allHrRoles = ['employee', 'intern_hr', 'jr_hr', 'sr_hr', 'jr_manager', 'sr_manager', 'c_suite', 'admin'];
$allPlantRoles = ['admin', 'engineer', 'technician', 'viewer'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $adminCode = $_POST['admin_create_code'] ?? '';
        $name = trim($_POST['name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $hrRole = $_POST['hr_role'] ?? 'employee';
        $plantRole = $_POST['plant_role'] ?? 'viewer';
        $department = trim($_POST['department'] ?? '') ?: null;
        $tempPassword = bin2hex(random_bytes(9));

        if (!hash_equals((string) env('ADMIN_CREATE_CODE'), $adminCode)) {
            $error = 'Incorrect admin creation code.';
        } elseif ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'A valid name and email are required.';
        } elseif (!in_array($hrRole, $allHrRoles, true) || !in_array($plantRole, $allPlantRoles, true)) {
            $error = 'Invalid role selected.';
        } else {
            $existing = db()->prepare('SELECT id FROM users WHERE email = ?');
            $existing->execute([$email]);
            if ($existing->fetch()) {
                $error = 'A user with that email already exists.';
            } else {
                $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
                db()->prepare('INSERT INTO users (name, email, password_hash, hr_role, role, department) VALUES (?, ?, ?, ?, ?, ?)')
                    ->execute([$name, $email, password_hash($tempPassword, $algo), $hrRole, $plantRole, $department]);
                $newId = (int) db()->lastInsertId();
                db()->prepare('UPDATE users SET emp_id = ? WHERE id = ?')->execute(['EMP-' . str_pad((string) $newId, 5, '0', STR_PAD_LEFT), $newId]);
                log_activity('admin_created_user', 'user', (string) $newId, "hr_role={$hrRole}, role={$plantRole}");
                $success = "Account created for {$email}. Temporary password: {$tempPassword} — share this securely and have them change it.";
            }
        }
    } elseif ($action === 'update_role' && isset($_POST['user_id'])) {
        $targetId = (int) $_POST['user_id'];
        $newHrRole = $_POST['hr_role'] ?? 'employee';
        $newPlantRole = $_POST['plant_role'] ?? 'viewer';
        if (in_array($newHrRole, $allHrRoles, true) && in_array($newPlantRole, $allPlantRoles, true)) {
            db()->prepare('UPDATE users SET hr_role = ?, role = ? WHERE id = ?')->execute([$newHrRole, $newPlantRole, $targetId]);
            log_activity('admin_updated_role', 'user', (string) $targetId, "hr_role={$newHrRole}, role={$newPlantRole}");
            $success = 'Role updated.';
        }
    } elseif ($action === 'toggle_active' && isset($_POST['user_id'])) {
        $targetId = (int) $_POST['user_id'];
        db()->prepare('UPDATE users SET is_active = NOT is_active WHERE id = ?')->execute([$targetId]);
        log_activity('admin_toggled_active', 'user', (string) $targetId);
        $success = 'Account status updated.';
    } elseif ($action === 'delete' && isset($_POST['user_id'])) {
        $targetId = (int) $_POST['user_id'];
        if ($targetId === $user['id']) {
            $error = "You can't delete your own account.";
        } else {
            db()->prepare('DELETE FROM users WHERE id = ?')->execute([$targetId]);
            log_activity('admin_deleted_user', 'user', (string) $targetId);
            $success = 'Account deleted.';
        }
    }
}

$allUsers = db()->query('SELECT id, emp_id, name, email, role, hr_role, department, is_active FROM users ORDER BY hr_role DESC, name')->fetchAll();
?>
<h1>User administration</h1>
<p class="text-muted">Only Admin can create HR, Manager, C-suite, or Admin accounts directly — everyone else onboards through invite codes.</p>

<?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
<?php if ($success): ?><div class="alert alert-success"><?= e($success) ?></div><?php endif; ?>

<div class="card">
  <div class="card-header"><h3>Create a privileged account</h3></div>
  <div class="card-body">
  <form method="POST" action="/pages/admin_users.php">
    <input type="hidden" name="action" value="create">
    <div class="form-group"><label>Admin creation code</label><input type="password" name="admin_create_code" required></div>
    <div class="form-group"><label>Name</label><input type="text" name="name" required></div>
    <div class="form-group"><label>Email</label><input type="email" name="email" required></div>
    <div class="form-group">
      <label>HR / org role</label>
      <select name="hr_role">
        <?php foreach ($allHrRoles as $r): ?><option value="<?= e($r) ?>"><?= e(str_replace('_', ' ', $r)) ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="form-group">
      <label>Plant permission role</label>
      <select name="plant_role">
        <?php foreach ($allPlantRoles as $r): ?><option value="<?= e($r) ?>"><?= e($r) ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="form-group"><label>Department</label><input type="text" name="department"></div>
    <button type="submit" class="btn">Create account</button>
  </form>
</div>
</div>

<div class="card">
  <div class="card-header"><h3>All users</h3></div>
  <div class="card-body">
  <table>
    <thead><tr><th>Emp ID</th><th>Name</th><th>Email</th><th>HR role</th><th>Plant role</th><th>Department</th><th>Active</th><th></th></tr></thead>
    <tbody>
      <?php foreach ($allUsers as $u): ?>
        <tr>
          <td style="font-family:monospace;"><?= e($u['emp_id'] ?? '—') ?></td>
          <td><a href="/pages/employee_activity.php?id=<?= (int) $u['id'] ?>"><?= e($u['name']) ?></a></td>
          <td><?= e($u['email']) ?></td>
          <td>
            <form method="POST" action="/pages/admin_users.php">
              <input type="hidden" name="action" value="update_role">
              <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
              <input type="hidden" name="plant_role" value="<?= e($u['role']) ?>">
              <select name="hr_role" onchange="this.form.submit()">
                <?php foreach ($allHrRoles as $r): ?><option value="<?= e($r) ?>" <?= $u['hr_role'] === $r ? 'selected' : '' ?>><?= e(str_replace('_', ' ', $r)) ?></option><?php endforeach; ?>
              </select>
            </form>
          </td>
          <td>
            <form method="POST" action="/pages/admin_users.php">
              <input type="hidden" name="action" value="update_role">
              <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
              <input type="hidden" name="hr_role" value="<?= e($u['hr_role']) ?>">
              <select name="plant_role" onchange="this.form.submit()">
                <?php foreach ($allPlantRoles as $r): ?><option value="<?= e($r) ?>" <?= $u['role'] === $r ? 'selected' : '' ?>><?= e($r) ?></option><?php endforeach; ?>
              </select>
            </form>
          </td>
          <td><?= e($u['department'] ?? '—') ?></td>
          <td class="<?= $u['is_active'] ? 'risk-low' : 'risk-high' ?>"><?= $u['is_active'] ? 'Yes' : 'No' ?></td>
          <td style="white-space:nowrap;">
            <form method="POST" action="/pages/admin_users.php" style="display:inline;">
              <input type="hidden" name="action" value="toggle_active">
              <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
              <button type="submit" class="btn btn-secondary" style="padding:4px 8px;font-size:11px;"><?= $u['is_active'] ? 'Deactivate' : 'Reactivate' ?></button>
            </form>
            <?php if ($u['id'] !== $user['id']): ?>
            <form method="POST" action="/pages/admin_users.php" style="display:inline;" onsubmit="return confirm('Delete this account permanently?');">
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
              <button type="submit" class="btn btn-secondary" style="padding:4px 8px;font-size:11px;color:var(--red);">Delete</button>
            </form>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
