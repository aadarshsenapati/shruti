<?php
require_once __DIR__ . '/../config.php';
require_login();

$assetId = $_GET['id'] ?? '';
if ($assetId === '') {
    header('Location: /pages/assets.php');
    exit;
}

function safe_fetch(callable $fn) {
    try {
        return [$fn(), null];
    } catch (Throwable $ex) {
        return [null, $ex];
    }
}

$formError = null;
$formSuccess = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'update_asset') {
        try {
            call_fastapi('PUT', "/api/assets/{$assetId}", [], [
                'name' => trim($_POST['name'] ?? ''),
                'manufacturer' => trim($_POST['manufacturer'] ?? '') ?: null,
                'location' => trim($_POST['location'] ?? '') ?: null,
                'hot_work_permit_required' => isset($_POST['hot_work_permit_required']),
                'loto_required' => isset($_POST['loto_required']),
            ]);
            log_activity('updated_asset', 'asset', $assetId);
            $formSuccess = 'Asset updated.';
        } catch (Throwable $ex) {
            $formError = $ex->getMessage();
        }
    } elseif ($action === 'add_spare_part') {
        $partNo = trim($_POST['part_no'] ?? '');
        $partName = trim($_POST['part_name'] ?? '');
        $stock = (int) ($_POST['stock'] ?? 0);
        if ($partNo === '' || $partName === '') {
            $formError = 'Part number and name are required.';
        } else {
            try {
                call_fastapi('POST', '/api/spare-parts', [], ['asset_id' => $assetId, 'part_no' => $partNo, 'name' => $partName, 'stock' => $stock]);
                log_activity('added_spare_part', 'asset', $assetId, "{$partName} ({$partNo})");
                $formSuccess = "Spare part \"{$partName}\" added.";
            } catch (Throwable $ex) {
                $formError = $ex->getMessage();
            }
        }
    } elseif ($action === 'add_maintenance_event') {
        $stage = trim($_POST['stage'] ?? '');
        $eventDate = trim($_POST['event_date'] ?? '');
        $description = trim($_POST['description'] ?? '');
        if ($stage === '' || $eventDate === '' || $description === '') {
            $formError = 'Stage, date, and description are all required.';
        } else {
            try {
                call_fastapi('POST', '/api/maintenance-events', [], [
                    'asset_id' => $assetId, 'stage' => $stage, 'event_date' => $eventDate,
                    'description' => $description, 'work_order_ref' => trim($_POST['work_order_ref'] ?? '') ?: null,
                ]);
                log_activity('added_maintenance_event', 'asset', $assetId, "{$stage} on {$eventDate}");
                $formSuccess = 'Maintenance event added to the timeline.';
            } catch (Throwable $ex) {
                $formError = $ex->getMessage();
            }
        }
    } elseif ($action === 'add_incident') {
        $title = trim($_POST['title'] ?? '');
        $description = trim($_POST['inc_description'] ?? '');
        $incidentDate = trim($_POST['incident_date'] ?? '');
        if ($title === '' || $description === '' || $incidentDate === '') {
            $formError = 'Title, description, and date are required.';
        } else {
            $severity = $_POST['severity'] ?? 'minor';
            try {
                call_fastapi('POST', '/api/incidents', [], [
                    'asset_id' => $assetId, 'incident_date' => $incidentDate, 'title' => $title,
                    'description' => $description,
                    'root_cause' => trim($_POST['root_cause'] ?? '') ?: null,
                    'corrective_action' => trim($_POST['corrective_action'] ?? '') ?: null,
                    'prevention' => trim($_POST['prevention'] ?? '') ?: null,
                    'severity' => $severity,
                ]);
                log_activity('created_incident', 'asset', $assetId, $title);
                $formSuccess = "Incident \"{$title}\" reported.";
                // Notification needs the asset's name, which isn't fetched
                // until later in this file — deferred and fired just after
                // $profile loads below, not here.
                $pendingIncidentNotification = ['title' => $title, 'description' => $description, 'severity' => $severity];
            } catch (Throwable $ex) {
                $formError = $ex->getMessage();
            }
        }
    } elseif ($action === 'resolve_incident') {
        $incidentId = $_POST['incident_id'] ?? '';
        if ($incidentId === '') {
            $formError = 'Missing incident ID.';
        } else {
            try {
                call_fastapi('PUT', "/api/incidents/{$incidentId}", [], [
                    'root_cause' => trim($_POST['root_cause'] ?? '') ?: null,
                    'corrective_action' => trim($_POST['corrective_action'] ?? '') ?: null,
                    'prevention' => trim($_POST['prevention'] ?? '') ?: null,
                    'severity' => $_POST['severity'] ?? null,
                    'is_resolved' => isset($_POST['is_resolved']),
                ]);
                log_activity('updated_incident', 'incident', $incidentId);
                $formSuccess = 'Incident updated.';
            } catch (Throwable $ex) {
                $formError = $ex->getMessage();
            }
        }
    }
}

[$profile, $profileErr] = safe_fetch(fn() => core_get_asset($assetId));
if ($profile === null && !$profileErr) {
    $profileErr = new RuntimeException('Asset not found.');
}
if ($profile && !$profileErr) {
    log_activity('viewed_asset', 'asset', $assetId, $profile['name'] ?? null);
    if (isset($pendingIncidentNotification)) {
        notify_incident_stakeholders($pendingIncidentNotification, $profile, current_user());
    }
}
[$documents, $documentsErr] = safe_fetch(fn() => core_list_documents($assetId));
$manuals = array_values(array_filter($documents ?? [], fn($d) => in_array($d['doc_type'], ['SOP', 'OEM Manual', 'Safety Manual', 'Operating Procedure'], true)));
$inspectionReports = array_values(array_filter($documents ?? [], fn($d) => $d['doc_type'] === 'Inspection Report'));
[$spareParts, $sparePartsErr] = safe_fetch(fn() => core_list_spare_parts($assetId));
[$timelineEvents, $timelineErr] = safe_fetch(fn() => core_list_maintenance_events($assetId));
[$incidentHistory, $incidentHistoryErr] = safe_fetch(fn() => core_list_incidents($assetId));

// ---- Computed/business logic: stays through FastAPI ----
[$safety, $safetyErr] = safe_fetch(fn() => call_fastapi('GET', "/api/safety/{$assetId}/checklist"));
[$rca, $rcaErr] = safe_fetch(fn() => call_fastapi('GET', "/api/rca/{$assetId}"));
[$compliance, $complianceErr] = safe_fetch(fn() => call_fastapi('GET', '/api/compliance', ['asset_id' => $assetId]));
[$insights, $insightsErr] = safe_fetch(fn() => call_fastapi('GET', "/api/insights/{$assetId}"));
[$contradictions, $contraErr] = safe_fetch(fn() => call_fastapi('GET', '/api/contradictions', ['asset_id' => $assetId]));

$pageTitle = $profile['name'] ?? $assetId;
$active = 'assets';
require __DIR__ . '/../includes/header.php';
?>

<?php if ($profileErr): ?>
  <?= error_banner($profileErr) ?>
<?php else: ?>

  <h1><?= e($profile['name']) ?></h1>
  <p class="text-muted">
    <?= e($profile['type']) ?> &middot;
    <?= e($profile['manufacturer'] ?? 'Unknown manufacturer') ?> &middot;
    <?= e($profile['location'] ?? '') ?>
  </p>

  <?php if ($formError): ?><div class="alert alert-error"><?= e($formError) ?></div><?php endif; ?>
  <?php if ($formSuccess): ?><div class="alert alert-success"><?= e($formSuccess) ?></div><?php endif; ?>

  <div class="card">
    <h3>Edit asset</h3>
    <form method="POST" action="/pages/asset_detail.php?id=<?= urlencode($assetId) ?>">
      <input type="hidden" name="action" value="update_asset">
      <div class="form-group"><label>Name</label><input type="text" name="name" required value="<?= e($profile['name']) ?>"></div>
      <div class="form-group"><label>Manufacturer</label><input type="text" name="manufacturer" value="<?= e($profile['manufacturer'] ?? '') ?>"></div>
      <div class="form-group"><label>Location</label><input type="text" name="location" value="<?= e($profile['location'] ?? '') ?>"></div>
      <div class="form-group"><label><input type="checkbox" name="hot_work_permit_required" style="width:auto" <?= !empty($profile['hot_work_permit_required']) ? 'checked' : '' ?>> Hot work permit required</label></div>
      <div class="form-group"><label><input type="checkbox" name="loto_required" style="width:auto" <?= !empty($profile['loto_required']) ? 'checked' : '' ?>> LOTO required</label></div>
      <button type="submit" class="btn">Save changes</button>
    </form>
    <p class="text-muted" style="font-size:12px;">Note: asset type, ID, and hazard/nearby-equipment lists can't be changed here yet — edit those via direct SQL for now, or ask for that form to be added too.</p>
  </div>

  <?php if ($insights && !$insightsErr): ?>
    <div class="card">
      <h3>AI insights &amp; decision support</h3>
      <p><strong class="risk-<?= e($insights['overall_priority']) ?>">
        Overall priority: <?= strtoupper(e($insights['overall_priority'])) ?>
      </strong></p>
      <ul>
        <?php foreach ($insights['insights'] as $i): ?>
          <li><strong><?= e($i['category']) ?>:</strong> <?= e($i['summary']) ?></li>
        <?php endforeach; ?>
      </ul>
    </div>
  <?php elseif ($insightsErr): ?>
    <?= error_banner($insightsErr) ?>
  <?php endif; ?>

  <div class="card">
    <h3>Manuals &amp; inspection reports</h3>
    <table>
      <thead><tr><th>Title</th><th>Type</th></tr></thead>
      <tbody>
        <?php foreach (array_merge($manuals, $inspectionReports) as $d): ?>
          <tr><td><?= e($d['title']) ?></td><td><?= e($d['doc_type']) ?></td></tr>
        <?php endforeach; ?>
        <?php if (empty($manuals) && empty($inspectionReports)): ?>
          <tr><td colspan="2" class="text-muted">No documents ingested yet — try the Upload page.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>

  <div class="card">
    <h3>Spare parts</h3>
    <table>
      <thead><tr><th>Part</th><th>Part no.</th><th>Stock</th></tr></thead>
      <tbody>
        <?php foreach ($spareParts ?? [] as $p): ?>
          <tr><td><?= e($p['name']) ?></td><td><?= e($p['part_no']) ?></td><td><?= (int) $p['stock'] ?></td></tr>
        <?php endforeach; ?>
        <?php if (empty($spareParts)): ?><tr><td colspan="3" class="text-muted">None on record.</td></tr><?php endif; ?>
      </tbody>
    </table>
    <details style="margin-top:12px;">
      <summary style="cursor:pointer;color:var(--amber);">Add a spare part</summary>
      <form method="POST" action="/pages/asset_detail.php?id=<?= urlencode($assetId) ?>" style="margin-top:10px;">
        <input type="hidden" name="action" value="add_spare_part">
        <div class="form-group"><label>Part number</label><input type="text" name="part_no" required></div>
        <div class="form-group"><label>Name</label><input type="text" name="part_name" required></div>
        <div class="form-group"><label>Stock</label><input type="number" name="stock" value="0" min="0"></div>
        <button type="submit" class="btn">Add part</button>
      </form>
    </details>
  </div>

  <div class="card">
    <h3>Maintenance timeline</h3>
    <?php if (empty($timelineEvents)): ?>
      <p class="text-muted">No maintenance events recorded yet.</p>
    <?php else: ?>
      <table>
        <thead><tr><th>Date</th><th>Stage</th><th>Description</th></tr></thead>
        <tbody>
          <?php foreach ($timelineEvents as $ev): ?>
            <tr>
              <td><?= e($ev['event_date']) ?></td>
              <td class="<?= !empty($ev['is_warning']) ? 'risk-high' : '' ?>"><?= e($ev['stage']) ?></td>
              <td><?= e($ev['description']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
    <details style="margin-top:12px;">
      <summary style="cursor:pointer;color:var(--amber);">Add a timeline event</summary>
      <form method="POST" action="/pages/asset_detail.php?id=<?= urlencode($assetId) ?>" style="margin-top:10px;">
        <input type="hidden" name="action" value="add_maintenance_event">
        <div class="form-group">
          <label>Stage</label>
          <select name="stage" required>
            <option value="Installation">Installation</option>
            <option value="Inspection">Inspection</option>
            <option value="Oil Leak">Oil Leak</option>
            <option value="Repair">Repair</option>
            <option value="Failure">Failure</option>
            <option value="Replacement">Replacement</option>
            <option value="Pressure Excursion">Pressure Excursion</option>
            <option value="Valve Wear">Valve Wear</option>
            <option value="Scale Buildup">Scale Buildup</option>
          </select>
        </div>
        <div class="form-group"><label>Date</label><input type="date" name="event_date" required></div>
        <div class="form-group"><label>Description</label><textarea name="description" rows="2" required></textarea></div>
        <div class="form-group"><label>Work order ref (optional)</label><input type="text" name="work_order_ref"></div>
        <button type="submit" class="btn">Add event</button>
      </form>
    </details>
  </div>

  <?php if ($safety && !$safetyErr): ?>
    <div class="card">
      <h3>Safety hazard prediction</h3>
      <p><strong class="risk-<?= e($safety['risk_level']) ?>">Risk level: <?= strtoupper(e($safety['risk_level'])) ?></strong></p>
      <ul>
        <?php foreach ($safety['checklist'] as $c): ?>
          <li><strong><?= $c['required'] ? 'CHECK' : 'N/A' ?></strong> — <?= e($c['item']) ?>: <?= e($c['note']) ?></li>
        <?php endforeach; ?>
      </ul>
    </div>
  <?php elseif ($safetyErr): ?>
    <?= error_banner($safetyErr) ?>
  <?php endif; ?>

  <?php if ($rca && !$rcaErr && !empty($rca['has_failure_event'])): ?>
    <div class="card">
      <h3>Maintenance intelligence &amp; RCA</h3>
      <p><strong>Root cause:</strong> <?= e($rca['root_cause']) ?></p>
      <p><strong>Corrective action:</strong> <?= e($rca['corrective_action']) ?></p>
      <p><strong>Predictive recommendation:</strong> <?= e($rca['predictive_maintenance_recommendation']) ?></p>
      <p><strong class="risk-<?= e($rca['risk_priority']) ?>">Priority: <?= strtoupper(e($rca['risk_priority'])) ?></strong></p>
    </div>
  <?php endif; ?>

  <?php if ($compliance && !$complianceErr && !empty($compliance['assets'])): ?>
    <?php $c = $compliance['assets'][0]; ?>
    <div class="card">
      <h3>Regulatory compliance</h3>
      <p class="<?= $c['inspection_ready'] ? 'risk-low' : 'risk-high' ?>"><?= $c['inspection_ready'] ? 'Inspection ready' : ($c['gap_count'] . ' gap(s) open') ?></p>
      <?php if (empty($c['rules'])): ?>
        <p class="text-muted">No compliance rules apply to this asset type yet.</p>
      <?php else: ?>
        <table>
          <thead><tr><th>Regulation</th><th>Practiced value</th><th>Required</th><th>Status</th></tr></thead>
          <tbody>
            <?php foreach ($c['rules'] as $r): ?>
              <tr>
                <td><?= e($r['regulation']) ?></td>
                <td><?= e((string) ($r['practiced_value'] ?? '—')) ?></td>
                <td><?= e((string) $r['required_value']) ?></td>
                <td class="<?= $r['compliant'] === false ? 'risk-high' : 'risk-low' ?>"><?= $r['compliant'] === null ? 'No data' : ($r['compliant'] ? 'Compliant' : 'Gap') ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      <?php endif; ?>
    </div>
  <?php elseif ($complianceErr): ?>
    <?= error_banner($complianceErr) ?>
  <?php endif; ?>

  <?php if ($contradictions && !$contraErr && !empty($contradictions['conflicts'])): ?>
    <div class="card">
      <h3>Cross-document contradictions</h3>
      <?php foreach ($contradictions['conflicts'] as $c): ?>
        <p class="<?= $c['severity'] === 'critical' ? 'risk-high' : 'risk-medium' ?>">
          <strong><?= strtoupper(e($c['severity'])) ?>:</strong>
          <?= e($c['parameter_label']) ?> —
          <?php foreach ($c['sources'] as $s): ?>
            <?= e($s['doc_type']) ?>: <?= e((string) $s['value']) ?>;
          <?php endforeach; ?>
          <br><em><?= e($c['recommendation']) ?></em>
        </p>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <div class="card">
    <h3>Incident history</h3>
    <?php if (empty($incidentHistory)): ?>
      <p class="text-muted">No incidents reported for this asset yet.</p>
    <?php else: ?>
      <table>
        <thead><tr><th>Date</th><th>Title</th><th>Severity</th><th>Status</th><th></th></tr></thead>
        <tbody>
          <?php foreach ($incidentHistory as $inc): ?>
            <tr>
              <td><?= e($inc['incident_date']) ?></td>
              <td><?= e($inc['title']) ?></td>
              <td class="<?= in_array($inc['severity'], ['major', 'critical'], true) ? 'risk-high' : '' ?>"><?= e($inc['severity']) ?></td>
              <td class="<?= !empty($inc['is_resolved']) ? 'risk-low' : 'risk-high' ?>"><?= !empty($inc['is_resolved']) ? 'Resolved' : 'Open' ?></td>
              <td>
                <details>
                  <summary style="cursor:pointer;color:var(--amber);font-size:12px;">Update</summary>
                  <form method="POST" action="/pages/asset_detail.php?id=<?= urlencode($assetId) ?>" style="margin-top:10px;min-width:260px;">
                    <input type="hidden" name="action" value="resolve_incident">
                    <input type="hidden" name="incident_id" value="<?= e($inc['id']) ?>">
                    <div class="form-group"><label>Root cause</label><input type="text" name="root_cause" value="<?= e($inc['root_cause'] ?? '') ?>"></div>
                    <div class="form-group"><label>Corrective action</label><input type="text" name="corrective_action" value="<?= e($inc['corrective_action'] ?? '') ?>"></div>
                    <div class="form-group"><label>Prevention</label><input type="text" name="prevention" value="<?= e($inc['prevention'] ?? '') ?>"></div>
                    <div class="form-group">
                      <label>Severity</label>
                      <select name="severity">
                        <?php foreach (['near_miss', 'minor', 'major', 'critical'] as $sev): ?>
                          <option value="<?= e($sev) ?>" <?= $inc['severity'] === $sev ? 'selected' : '' ?>><?= e(ucfirst(str_replace('_', ' ', $sev))) ?></option>
                        <?php endforeach; ?>
                      </select>
                    </div>
                    <div class="form-group">
                        <label>
                            <input type="checkbox"
                                   name="is_resolved"
                                   value="1"
                                   style="width:auto"
                                   <?= !empty($inc['is_resolved']) ? 'checked' : '' ?>>
                            Mark as resolved
                        </label>
                    </div>
                    <button type="submit" class="btn">Save</button>
                  </form>
                </details>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
    <details style="margin-top:12px;">
      <summary style="cursor:pointer;color:var(--amber);">Report an incident on this asset</summary>
      <form method="POST" action="/pages/asset_detail.php?id=<?= urlencode($assetId) ?>" style="margin-top:10px;">
        <input type="hidden" name="action" value="add_incident">
        <div class="form-group"><label>Title</label><input type="text" name="title" required placeholder="e.g. Oil leak at seal"></div>
        <div class="form-group"><label>Date</label><input type="date" name="incident_date" required></div>
        <div class="form-group"><label>Description</label><textarea name="inc_description" rows="2" required></textarea></div>
        <div class="form-group"><label>Root cause (optional)</label><input type="text" name="root_cause"></div>
        <div class="form-group"><label>Corrective action (optional)</label><input type="text" name="corrective_action"></div>
        <div class="form-group"><label>Prevention (optional)</label><input type="text" name="prevention"></div>
        <div class="form-group">
          <label>Severity</label>
          <select name="severity">
            <option value="near_miss">Near miss</option>
            <option value="minor" selected>Minor</option>
            <option value="major">Major</option>
            <option value="critical">Critical</option>
          </select>
        </div>
        <button type="submit" class="btn">Report incident</button>
      </form>
    </details>
  </div>

  <p>
    <a class="btn" href="/pages/chat.php?asset_id=<?= urlencode($assetId) ?>">Ask the copilot about this asset</a>
    <a class="btn btn-secondary" href="/pages/upload.php?asset_id=<?= urlencode($assetId) ?>">Upload a document for this asset</a>
  </p>

<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>