<?php
$pageTitle = 'Incident Patterns';
$active = 'incidents';
require __DIR__ . '/../includes/header.php';

$searchText = trim($_POST['similar_text'] ?? '');
$similarResults = null;
$searchError = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $searchText !== '') {
    try {
        $similarResults = call_fastapi('POST', '/api/incidents/similar', [], ['text' => $searchText, 'top_k' => 3]);
        log_activity('searched_similar_incidents', null, null, substr($searchText, 0, 200));
    } catch (Throwable $ex) {
        $searchError = $ex;
    }
}

try {
    $patterns = call_fastapi('GET', '/api/incidents/patterns')['patterns'] ?? [];
    $patternsError = null;
} catch (Throwable $ex) {
    $patterns = [];
    $patternsError = $ex;
}
?>
<h1>Incident similarity search</h1>
<p class="text-muted">Describe a new incident, find similar historical ones with root cause and corrective action.</p>

<div class="card">
<div class="card-body">
  <form method="POST" action="/pages/incidents.php">
    <div class="form-group">
      <label>Incident description</label>
      <textarea name="similar_text" rows="3" placeholder="e.g. Found oil pooling under the pump near the seal housing"><?= e($searchText) ?></textarea>
    </div>
    <button type="submit" class="btn">Find similar incidents</button>
  </form>
</div>
</div>

<?php if ($searchError): ?><?= error_banner($searchError) ?><?php endif; ?>
<?php if ($similarResults): ?>
  <?php foreach ($similarResults['results'] as $r): ?>
    <div class="card">
	<div class="card-body">
      <div style="display:flex;justify-content:space-between;align-items:center;">
        <strong><?= e($r['incident']['title']) ?></strong>
        <span class="badge"><?= round($r['similarity'] * 100) ?>% match</span>
      </div>
      <p><b>Root cause:</b> <?= e($r['incident']['root_cause'] ?? 'Not documented') ?></p>
      <p><b>Corrective action:</b> <?= e($r['incident']['corrective_action'] ?? 'Not documented') ?></p>
      <p><b>Prevention:</b> <?= e($r['incident']['prevention'] ?? 'Not documented') ?></p>
    </div>
    </div>
  <?php endforeach; ?>
  <?php if (empty($similarResults['results'])): ?><p class="text-muted">No similar incidents found — has anything been created yet?</p><?php endif; ?>
<?php endif; ?>

<h2 style="margin-bottom: 15px;">Organization-wide patterns</h2>
<?php if ($patternsError): ?><?= error_banner($patternsError) ?><?php endif; ?>
<?php foreach ($patterns as $p): ?>
  <div class="card">
  <div class="card-body">
    <strong><?= e($p['pattern']) ?></strong> — <?= (int) $p['incident_count'] ?> incident(s)
    <?php if ($p['systemic']): ?><span class="risk-high"> (systemic — affects multiple assets)</span><?php endif; ?>
    <p class="text-muted">Affected assets: <?= e(implode(', ', $p['affected_assets'])) ?></p>
  </div>
  </div>
<?php endforeach; ?>
<?php if (empty($patterns) && !$patternsError): ?><p class="text-muted">No patterns detected yet — create a few incidents first.</p><?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
