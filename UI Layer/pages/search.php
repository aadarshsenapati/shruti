<?php
$pageTitle = 'Search';
$active = 'search';
require __DIR__ . '/../includes/header.php';

$q = trim($_GET['q'] ?? '');
$results = null;
$error = null;

if ($q !== '') {
    try {
        $results = call_fastapi('GET', '/api/search', ['q' => $q]);
    } catch (Throwable $ex) {
        $error = $ex;
    }
}
?>
<h1>Enterprise search</h1>
<form method="GET" action="search.php" style="display:flex;gap:10px;margin-bottom:20px;">
  <input type="text" name="q" value="<?= e($q) ?>" placeholder="e.g. torque, pressure, permit, seal">
  <button type="submit" class="btn">Search</button>
</form>

<?php if ($error): ?>
  <?= error_banner($error) ?>
<?php elseif ($results): ?>
  <div class="card">
    <div class="card-header"><h3>Assets</h3></div>
	<div class="card-body">
    <ul>
      <?php foreach ($results['assets'] as $a): ?>
        <li><a href="/pages/asset_detail.php?id=<?= urlencode($a['id']) ?>"><?= e($a['name']) ?></a></li>
      <?php endforeach; ?>
      <?php if (empty($results['assets'])): ?><li class="text-muted">No matches.</li><?php endif; ?>
    </ul>
  </div>
  </div>
  <div class="card">
    <div class="card-header"><h3>Documents</h3></div>
	<div class="card-body">
    <ul>
      <?php foreach ($results['documents'] as $d): ?>
        <li><?= e($d['title']) ?> <span class="text-muted">(<?= e($d['doc_type']) ?>)</span></li>
      <?php endforeach; ?>
      <?php if (empty($results['documents'])): ?><li class="text-muted">No matches.</li><?php endif; ?>
    </ul>
  </div>
  </div>
  <div class="card">
    <div class="card-header"><h3>Incidents</h3></div>
	<div class="card-body">
    <ul>
      <?php foreach ($results['incidents'] as $i): ?>
        <li><?= e($i['title']) ?></li>
      <?php endforeach; ?>
      <?php if (empty($results['incidents'])): ?><li class="text-muted">No matches.</li><?php endif; ?>
    </ul>
  </div>
  </div>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
