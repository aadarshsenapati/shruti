<?php
$pageTitle = 'Employee activity';
$active = 'org_chart';
require __DIR__ . '/../includes/header.php';

$user = current_user();
$targetId = (int) ($_GET['id'] ?? 0);

$stmt = db()->prepare('SELECT * FROM users WHERE id = ?');
$stmt->execute([$targetId]);
$target = $stmt->fetch();

if (!$target) {
    echo '<div class="alert alert-error">Employee not found.</div>';
    require __DIR__ . '/../includes/footer.php';
    exit;
}

$isSelf = $target['id'] === $user['id'];
$canView = $isSelf || outranks($user, $target['hr_role']);

if (!$canView) {
    http_response_code(403);
    echo '<div class="alert alert-error">You do not have permission to view this employee\'s activity.</div>';
    require __DIR__ . '/../includes/footer.php';
    exit;
}

$activity = db()->prepare('SELECT * FROM activity_log WHERE user_id = ? ORDER BY occurred_at DESC LIMIT 100');
$activity->execute([$targetId]);
$activityRows = $activity->fetchAll();

$manager = null;
if ($target['manager_id']) {
    $mgrStmt = db()->prepare('SELECT name FROM users WHERE id = ?');
    $mgrStmt->execute([$target['manager_id']]);
    $manager = $mgrStmt->fetch();
}
?>
<h1><?= e($target['name']) ?></h1>
<p class="text-muted">
  <?= e(str_replace('_', ' ', $target['hr_role'])) ?> &middot;
  Plant role: <?= e($target['role']) ?> &middot;
  <?= e($target['department'] ?? 'No department set') ?>
  <?php if ($manager): ?> &middot; Reports to <?= e($manager['name']) ?><?php endif; ?>
</p>

<div class="card">
  <table>
    <tr><td>Employee ID</td><td style="font-family:monospace;"><?= e($target['emp_id'] ?? '—') ?></td></tr>
    <tr><td>Email</td><td><?= e($target['email']) ?></td></tr>
    <tr><td>Account created</td><td><?= e($target['created_at']) ?></td></tr>
    <tr><td>Status</td><td class="<?= $target['is_active'] ? 'risk-low' : 'risk-high' ?>"><?= $target['is_active'] ? 'Active' : 'Deactivated' ?></td></tr>
  </table>
</div>

<div class="card">
  <h3>Recent activity across Plant Brain</h3>
  <?php if (empty($activityRows)): ?>
    <p class="text-muted">No activity recorded yet.</p>
  <?php else: ?>
    <table>
      <thead><tr><th>When</th><th>Action</th><th>Target</th><th>Details</th></tr></thead>
      <tbody>
        <?php foreach ($activityRows as $a): ?>
          <tr>
            <td><?= e($a['occurred_at']) ?></td>
            <td><?= e(str_replace('_', ' ', $a['action'])) ?></td>
            <td><?= e($a['target_type'] ? $a['target_type'] . ': ' . $a['target_id'] : '—') ?></td>
            <td class="text-muted"><?= e($a['details'] ?? '') ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
