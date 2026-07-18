<?php
$pageTitle = 'Personnel';
$active = 'personnel';
require __DIR__ . '/../includes/header.php';

$user = current_user();
if (!empty($user['hr_role']) && hr_rank($user['hr_role']) < HR_RANK['jr_hr']) {
    http_response_code(403);
    echo '<div class="alert alert-error">Only HR/Manager level and above can manage the personnel directory.</div>';
    require __DIR__ . '/../includes/footer.php';
    exit;
}

$error = null;
$success = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name'] ?? '');
    $role = trim($_POST['role'] ?? '');
    if ($name === '' || $role === '') {
        $error = 'Name and role are required.';
    } else {
        try {
            call_fastapi('POST', '/api/personnel', [], ['name' => $name, 'role' => $role]);
            log_activity('added_personnel', 'personnel', null, "{$name} ({$role})");
            $success = "\"{$name}\" added.";
        } catch (Throwable $ex) {
            $error = $ex->getMessage();
        }
    }
}

try {
    $personnel = core_list_personnel();
} catch (Throwable $ex) {
    echo error_banner($ex);
    require __DIR__ . '/../includes/footer.php';
    exit;
}
?>
<h1>Personnel</h1>
<p class="text-muted">Document authors/inspectors referenced by the knowledge graph. Most entries here get created automatically during document ingestion (matched by document type — SOPs to a reliability engineer, inspection reports to an inspection engineer, etc.) — this page is for adding real names manually.</p>

<?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
<?php if ($success): ?><div class="alert alert-success"><?= e($success) ?></div><?php endif; ?>

<div class="card">
	
  <div class="card-header"><h3>Add a person</h3></div>
  <div class="card-body">
  <form method="POST" action="/pages/personnel.php">
    <div class="form-group"><label>Name</label><input type="text" name="name" required></div>
    <div class="form-group"><label>Role</label><input type="text" name="role" required placeholder="e.g. Reliability Engineer, Inspection Engineer, Safety Officer"></div>
    <button type="submit" class="btn">Add</button>
  </form>
</div>
</div>

<div class="card">
  <div class="card-header"><h3>Directory</h3></div>
  <div class="card-body">
  <table>
    <thead><tr><th>Name</th><th>Role</th></tr></thead>
    <tbody>
      <?php foreach ($personnel as $p): ?>
        <tr><td><?= e($p['name']) ?></td><td><?= e($p['role']) ?></td></tr>
      <?php endforeach; ?>
      <?php if (empty($personnel)): ?><tr><td colspan="2" class="text-muted">None yet.</td></tr><?php endif; ?>
    </tbody>
  </table>
</div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
