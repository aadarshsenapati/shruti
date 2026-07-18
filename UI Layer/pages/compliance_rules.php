<?php
$pageTitle = 'Compliance Rules';
$active = 'compliance_rules';
require __DIR__ . '/../includes/header.php';

$user = current_user();
if (($user['role'] ?? '') !== 'admin' && ($user['hr_role'] ?? '') !== 'admin') {
    http_response_code(403);
    echo '<div class="alert alert-error">Only admins can manage compliance rules.</div>';
    require __DIR__ . '/../includes/footer.php';
    exit;
}

$error = null;
$success = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = trim($_POST['id'] ?? '');
    $regulation = trim($_POST['regulation'] ?? '');
    $appliesToType = trim($_POST['applies_to_type'] ?? '');
    $requirement = trim($_POST['requirement'] ?? '');
    $parameter = trim($_POST['parameter'] ?? '');
    $comparator = $_POST['comparator'] ?? '<=';
    $requiredValue = $_POST['required_value'] ?? '';
    $practicedFromDocType = trim($_POST['practiced_from_doc_type'] ?? '');

    if ($id === '' || $regulation === '' || $appliesToType === '' || $requirement === '' || $parameter === '' || $requiredValue === '' || $practicedFromDocType === '') {
        $error = 'All fields are required.';
    } else {
        try {
            call_fastapi('POST', '/api/compliance/rules', [], [
                'id' => $id, 'regulation' => $regulation, 'applies_to_type' => $appliesToType,
                'requirement' => $requirement, 'parameter' => $parameter, 'comparator' => $comparator,
                'required_value' => (float) $requiredValue, 'practiced_from_doc_type' => $practicedFromDocType,
            ]);
            log_activity('created_compliance_rule', 'compliance_rule', $id, $regulation);
            $success = "Rule \"{$regulation}\" created.";
        } catch (Throwable $ex) {
            $error = $ex->getMessage();
        }
    }
}

try {
    $rules = core_list_compliance_rules();
} catch (Throwable $ex) {
    echo error_banner($ex);
    require __DIR__ . '/../includes/footer.php';
    exit;
}
?>
<h1>Compliance rules</h1>
<p class="text-muted"></p>

<?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
<?php if ($success): ?><div class="alert alert-success"><?= e($success) ?></div><?php endif; ?>

<div class="card">
  <div class="card-header"><h3>Add a rule</h3></div>
  <div class="card-body">
  <form method="POST" action="/pages/compliance_rules.php">
    <div class="form-group"><label>Rule ID</label><input type="text" name="id" required placeholder="e.g. REG-005"></div>
    <div class="form-group"><label>Regulation name</label><input type="text" name="regulation" required placeholder="e.g. Factory Act 1948 - Boiler Regulations"></div>
    <div class="form-group"><label>Applies to asset type</label><input type="text" name="applies_to_type" required placeholder="Must exactly match an asset's Type field, e.g. Pump"></div>
    <div class="form-group"><label>Requirement text</label><textarea name="requirement" rows="2" required></textarea></div>
    <div class="form-group"><label>Parameter key</label><input type="text" name="parameter" required placeholder="Must match a document parameter key, e.g. max_pressure_bar"></div>
    <div class="form-group">
      <label>Comparator</label>
      <select name="comparator">
        <option value="<=">&le; (at most)</option>
        <option value=">=">&ge; (at least)</option>
        <option value="==">== (exactly)</option>
      </select>
    </div>
    <div class="form-group"><label>Required value</label><input type="number" step="any" name="required_value" required></div>
    <div class="form-group"><label>Practiced-from document type</label><input type="text" name="practiced_from_doc_type" required placeholder="Which doc type counts as 'current practice', e.g. SOP"></div>
    <button type="submit" class="btn">Create rule</button>
  </form>
</div>
</div>

<div class="card">
  <div class="card-header"><h3>Existing rules</h3></div>
  <div class="card-body">
  <table>
    <thead><tr><th>ID</th><th>Regulation</th><th>Applies to</th><th>Parameter</th><th>Required</th></tr></thead>
    <tbody>
      <?php foreach ($rules as $r): ?>
        <tr>
          <td style="font-family:monospace;"><?= e($r['id']) ?></td>
          <td><?= e($r['regulation']) ?></td>
          <td><?= e($r['applies_to_type']) ?></td>
          <td><?= e($r['parameter']) ?></td>
          <td><?= e($r['comparator']) ?> <?= e((string) $r['required_value']) ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (empty($rules)): ?><tr><td colspan="5" class="text-muted">None yet.</td></tr><?php endif; ?>
    </tbody>
  </table>
</div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
