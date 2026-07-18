<?php
$pageTitle = 'Dashboard';
$active = 'dashboard';
require __DIR__ . '/../includes/header.php';

try {
    $d = call_fastapi('GET', '/api/dashboard');
} catch (Throwable $ex) {
    echo error_banner($ex);
    require __DIR__ . '/../includes/footer.php';
    exit;
}
?>
<h1>Dashboard</h1>
<div class="stat-grid">
  <div class="stat-box"><div class="num"><?= (int) $d['totals']['assets'] ?></div><div class="label">Assets</div></div>
  <div class="stat-box"><div class="num"><?= (int) $d['totals']['documents'] ?></div><div class="label">Documents</div></div>
  <div class="stat-box"><div class="num"><?= (int) $d['totals']['incidents'] ?></div><div class="label">Incidents</div></div>
  <div class="stat-box"><div class="num risk-high"><?= (int) $d['totals']['critical_contradictions'] ?></div><div class="label">Critical contradictions</div></div>
  <div class="stat-box"><div class="num"><?= (int) $d['totals']['compliance_gaps'] ?></div><div class="label">Compliance gaps</div></div>
  <div class="stat-box"><div class="num risk-high"><?= (int) $d['totals']['high_risk_assets'] ?></div><div class="label">High-risk assets</div></div>
</div>

<div class="card">
  <div class="card-header"><h3>Incidents by asset</h3></div>
  <div class="card-body">
  <table>
    <thead><tr><th>Asset</th><th>Incidents</th></tr></thead>
    <tbody>
    <?php foreach ($d['incidents_by_asset'] as $row): ?>
      <tr>
        <td><a href="/pages/asset_detail.php?id=<?= urlencode($row['asset_id']) ?>"><?= e($row['asset_name']) ?></a></td>
        <td><?= (int) $row['incident_count'] ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (empty($d['incidents_by_asset'])): ?><tr><td colspan="2" class="text-muted">No assets yet — add one to get started.</td></tr><?php endif; ?>
    </tbody>
  </table>
</div>
</div>

<div class="card">
  <div class="card-header"><h3>Compliance readiness</h3></div>
  <div class="card-body">
  <table>
    <thead><tr><th>Asset</th><th>Status</th><th>Gaps</th></tr></thead>
    <tbody>
    <?php foreach ($d['compliance_readiness'] as $r): ?>
      <tr>
        <td><a href="/pages/asset_detail.php?id=<?= urlencode($r['asset_id']) ?>"><?= e($r['asset_name']) ?></a></td>
        <td class="<?= $r['inspection_ready'] ? 'risk-low' : 'risk-high' ?>"><?= $r['inspection_ready'] ? 'Ready' : 'Not ready' ?></td>
        <td><?= (int) $r['gap_count'] ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (empty($d['compliance_readiness'])): ?><tr><td colspan="3" class="text-muted">No assets yet.</td></tr><?php endif; ?>
    </tbody>
  </table>
</div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
