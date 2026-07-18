<?php
$pageTitle = 'Assets';
$active = 'assets';
require __DIR__ . '/../includes/header.php';

$error = null;
$success = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = trim($_POST['id'] ?? '');
    $name = trim($_POST['name'] ?? '');
    $type = trim($_POST['type'] ?? '');
    if ($id === '' || $name === '' || $type === '') {
        $error = 'Asset ID, name, and type are required.';
    } else {
        // Comma-separated free text -> array, trimmed, empty entries dropped
        $hazards = array_values(array_filter(array_map('trim', explode(',', $_POST['chemical_hazards'] ?? ''))));
        $nearby = array_values(array_filter(array_map('trim', explode(',', $_POST['nearby_equipment'] ?? ''))));
        try {
            call_fastapi('POST', '/api/assets', [], [
                'id' => $id, 'name' => $name, 'type' => $type,
                'manufacturer' => trim($_POST['manufacturer'] ?? '') ?: null,
                'location' => trim($_POST['location'] ?? '') ?: null,
                'hot_work_permit_required' => isset($_POST['hot_work_permit_required']),
                'loto_required' => isset($_POST['loto_required']),
                'chemical_hazards' => $hazards,
                'nearby_equipment' => $nearby,
            ]);
            $success = "Asset \"{$name}\" created.";
            log_activity('created_asset', 'asset', $id, $name);
        } catch (Throwable $ex) {
            $error = $ex->getMessage();
        }
    }
}

// Pure retrieval, no business logic — read directly from bmezdlbk_core
// instead of round-tripping through FastAPI -> DB API for a plain list.
try {
    $assets = core_list_assets();
} catch (Throwable $ex) {
    echo error_banner($ex);
    require __DIR__ . '/../includes/footer.php';
    exit;
}
?>
<h1>Assets</h1>
<p class="text-muted">Scan an equipment QR tag with any phone camera to jump straight to its profile — the QR simply encodes this page's URL.</p>

<?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
<?php if ($success): ?><div class="alert alert-success"><?= e($success) ?></div><?php endif; ?>

<div class="card">
  <div class="card-header"><h3>Add an asset</h3></div>
  <div class="card-body">
  <form method="POST" action="/pages/assets.php">
    <div class="form-group"><label>Asset ID</label><input type="text" name="id" required placeholder="e.g. PUMP-P101"></div>
    <div class="form-group"><label>Name</label><input type="text" name="name" required></div>
    <div class="form-group"><label>Type</label><input type="text" name="type" required placeholder="Pump, Reactor, Compressor, Boiler..."></div>
    <div class="form-group"><label>Manufacturer</label><input type="text" name="manufacturer"></div>
    <div class="form-group"><label>Location</label><input type="text" name="location"></div>
    <div class="form-group"><label>Chemical hazards (comma-separated)</label><input type="text" name="chemical_hazards" placeholder="e.g. Lubricating oil - slip hazard, Trace hydrocarbon vapour"></div>
    <div class="form-group"><label>Nearby equipment (comma-separated)</label><input type="text" name="nearby_equipment" placeholder="e.g. Pump P-102 (standby), Cooling water header"></div>
    <div class="form-group"><label><input type="checkbox" name="hot_work_permit_required" style="width:auto"> Hot work permit required</label></div>
    <div class="form-group"><label><input type="checkbox" name="loto_required" style="width:auto"> LOTO required</label></div>
    <button type="submit" class="btn">Create asset</button>
  </form>
  </div>
</div>

<div class="stat-grid">
  <?php foreach ($assets as $asset): ?>
    <?php
      $profileUrl = rtrim(env('APP_BASE_URL', ''), '/') . '/pages/asset_detail.php?id=' . urlencode($asset['id']);
      $qrImgUrl = 'https://api.qrserver.com/v1/create-qr-code/?size=140x140&data=' . urlencode($profileUrl);
    ?>
    <div class="card text-center" style="padding:25px;">
      <img src="<?= e($qrImgUrl) ?>" alt="QR code for <?= e($asset['name']) ?>" style="background:#fff;padding:8px;border-radius:6px; max-width:100%;">
      <h3 style="margin-bottom:4px;"><?= e($asset['name']) ?></h3>
      <div class="text-muted" style="font-size:12px;margin-bottom:10px;"><?= e($asset['type']) ?> &middot; <?= e($asset['location'] ?? '') ?></div>
      <a class="btn" href="/pages/asset_detail.php?id=<?= urlencode($asset['id']) ?>">Open profile</a>
    </div>
  <?php endforeach; ?>
  <?php if (empty($assets)): ?><p class="text-muted">No assets yet — add one above to get started.</p><?php endif; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
