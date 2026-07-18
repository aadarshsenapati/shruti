<?php
$pageTitle = 'Onboard employee';
$active = 'onboard';
require __DIR__ . '/../includes/header.php';

$user = current_user();
require_hr_rank(HR_RANK['jr_hr']); // any HR/manager level and above; blocks plain employees

$allowedRoles = onboardable_roles($user);
if (empty($allowedRoles)) {
    echo '<div class="alert alert-error">Your role cannot onboard anyone.</div>';
    require __DIR__ . '/../includes/footer.php';
    exit;
}

$error = null;
$success = null;
$generatedLink = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $assignedRole = $_POST['assigned_hr_role'] ?? '';
    $department = trim($_POST['department'] ?? '') ?: null;
    $email = trim($_POST['intended_email'] ?? '') ?: null;
    $sendEmail = isset($_POST['send_email']) && $email;

    if (!in_array($assignedRole, $allowedRoles, true)) {
        $error = 'You are not allowed to onboard that role.';
    } else {
        $code = generate_reference_code();
        try {
            db()->prepare('INSERT INTO reference_codes (code, generated_by, intended_email, assigned_hr_role, assigned_department, assigned_manager_id, expires_at)
                VALUES (?, ?, ?, ?, ?, ?, NOW() + INTERVAL 12 HOUR)')
                ->execute([$code, $user['id'], $email, $assignedRole, $department, $user['id']]);

            $signupLink = rtrim(env('APP_BASE_URL'), '/') . '/signup.php?code=' . urlencode($code);
            log_activity('generated_reference_code', 'reference_code', $code, "Assigned role: {$assignedRole}");

            if ($sendEmail) {
                // Email goes straight to the DB API (same pattern as this
                // project's original password-reset flow) since FastAPI
                // has no email endpoint — only the DB API has PHPMailer wired up.
                $emailUrl = rtrim(env('DB_API_BASE_URL'), '/') . '?resource=email';
                $ch = curl_init($emailUrl);
                curl_setopt_array($ch, [
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_POST => true,
                    CURLOPT_HTTPHEADER => ['X-API-Key: ' . env('API_KEY'), 'Content-Type: application/json'],
                    CURLOPT_POSTFIELDS => json_encode([
                        'template' => 'onboarding_invite',
                        'to_email' => $email,
                        'data' => ['signup_link' => $signupLink, 'inviter_name' => $user['name']],
                    ]),
                    CURLOPT_TIMEOUT => 20,
                ]);
                $emailResp = curl_exec($ch);
                $emailStatus = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_close($ch);
                if ($emailStatus >= 400) {
                    $success = "Code created, but the invite email failed to send (you can still share the link manually below).";
                } else {
                    $success = "Code created and emailed to {$email}.";
                }
            } else {
                $success = 'Code created. Share the link below with the new hire.';
            }
            $generatedLink = $signupLink;
        } catch (Throwable $ex) {
            $error = 'Could not create the code: ' . $ex->getMessage();
        }
    }
}

// Recent codes this user has generated, so they can see what's still pending/used
$recent = db()->prepare('SELECT * FROM reference_codes WHERE generated_by = ? ORDER BY created_at DESC LIMIT 20');
$recent->execute([$user['id']]);
$recentCodes = $recent->fetchAll();
?>
<h1>Onboard a new employee</h1>
<p class="text-muted">Generates a single-use invite code, valid for 12 hours.</p>

<?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
<?php if ($success): ?>
  <div class="alert alert-success">
    <?= e($success) ?>
    <?php if ($generatedLink): ?><br><input type="text" readonly value="<?= e($generatedLink) ?>" style="margin-top:8px;font-family:monospace;font-size:12px;" onclick="this.select()"><?php endif; ?>
  </div>
<?php endif; ?>

<div class="card">
<div class="card-body">
  <form method="POST" action="/pages/onboard.php">
    <div class="form-group">
      <label>Role to assign</label>
      <select name="assigned_hr_role" required>
        <?php foreach ($allowedRoles as $r): ?><option value="<?= e($r) ?>"><?= e(str_replace('_', ' ', $r)) ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="form-group"><label>Department</label><input type="text" name="department"></div>
    <div class="form-group"><label>New hire's email (optional — needed to auto-send the invite)</label><input type="email" name="intended_email"></div>
    <div class="form-group"><label><input type="checkbox" name="send_email" style="width:auto"> Email the invite link automatically</label></div>
    <button type="submit" class="btn">Generate invite code</button>
  </form>
</div>
</div>

<div class="card">
  <div class="card-header"><h3>Codes you've generated</h3></div>
  <div class="card-body">
  <table>
    <thead><tr><th>Code</th><th>Role</th><th>Created</th><th>Expires</th><th>Status</th></tr></thead>
    <tbody>
      <?php foreach ($recentCodes as $c): ?>
        <tr>
          <td style="font-family:monospace;"><?= e($c['code']) ?></td>
          <td><?= e(str_replace('_', ' ', $c['assigned_hr_role'])) ?></td>
          <td><?= e($c['created_at']) ?></td>
          <td><?= e($c['expires_at']) ?></td>
          <td class="<?= $c['used_at'] ? 'risk-low' : (strtotime($c['expires_at']) < time() ? 'risk-high' : '') ?>">
            <?= $c['used_at'] ? 'Used' : (strtotime($c['expires_at']) < time() ? 'Expired' : 'Pending') ?>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (empty($recentCodes)): ?><tr><td colspan="5" class="text-muted">None yet.</td></tr><?php endif; ?>
    </tbody>
  </table>
</div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
