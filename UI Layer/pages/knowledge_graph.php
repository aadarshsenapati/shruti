<?php
$pageTitle = 'Knowledge Graph';
$active = 'kg';
require __DIR__ . '/../includes/header.php';

$assetId = $_GET['asset_id'] ?? '';

try {
    $kg = call_fastapi('GET', '/api/knowledge-graph', $assetId ? ['asset_id' => $assetId] : []);
} catch (Throwable $ex) {
    echo error_banner($ex);
    require __DIR__ . '/../includes/footer.php';
    exit;
}

// Group nodes by type for a readable list view (no graph-drawing library needed)
$byType = [];
foreach ($kg['nodes'] as $node) {
    $byType[$node['type']][] = $node;
}
$labelById = array_column($kg['nodes'], 'label', 'id');
$typeList = array_keys($byType);
$typePalette = ['#5B8DEF', '#E4785E', '#4EBFA5', '#B98BD9', '#E0B04E', '#6FA8DC', '#D9647E', '#7FBF7F'];
$typeColor = [];
foreach ($typeList as $i => $t) {
    $typeColor[$t] = $typePalette[$i % count($typePalette)];
}

$graphNodes = array_map(function ($n) use ($typeColor) {
    return [
        'id' => $n['id'],
        'label' => $n['label'],
        'type' => $n['type'],
        'color' => $typeColor[$n['type']],
    ];
}, $kg['nodes']);

$graphEdges = array_map(function ($e) {
    return [
        'source' => $e['source'],
        'target' => $e['target'],
        'relation' => $e['relation'],
    ];
}, array_slice($kg['edges'], 0, 200));
?>
<style>
.kg-wrap { display: flex; flex-direction: column; gap: 20px; }
.kg-legend { display: flex; flex-wrap: wrap; gap: 8px 16px; align-items: center; }
.kg-legend-item { display: inline-flex; align-items: center; gap: 6px; font-size: 13px;  }
.kg-legend-dot { width: 10px; height: 10px; border-radius: 50%; display: inline-block; flex: none; }
.kg-stage {
  position: relative;
  width: 100%;
  height: 560px;
  border: 1px solid #e2e2e2;
  border-radius: 10px;
  background:
    radial-gradient(circle at 1px 1px, #eee 1px, transparent 0) 0 0 / 22px 22px,
    #fbfbfa;
  overflow: hidden;
  cursor: grab;
}
.kg-stage.panning { cursor: grabbing; }
.kg-svg { position: absolute; inset: 0; width: 100%; height: 100%; }
.kg-edge { stroke: #c9c9c9; stroke-width: 1.4; transition: stroke .15s, stroke-width .15s, opacity .15s; }
.kg-edge.dim { opacity: .12; }
.kg-edge.lit { stroke: #666; stroke-width: 2.2; opacity: 1; }
.kg-edge-label {
  font-size: 10.5px;
  fill: #8a8a8a;
  paint-order: stroke;
  stroke: #fbfbfa;
  stroke-width: 3px;
  transition: opacity .15s, fill .15s;
  pointer-events: none;
}
.kg-edge-label.dim { opacity: 0; }
.kg-edge-label.lit { fill: #444; font-weight: 600; }
.kg-node-g { cursor: pointer; }
.kg-node-circle { stroke: #fff; stroke-width: 2px; transition: r .15s, filter .15s, opacity .15s; filter: drop-shadow(0 1px 2px rgba(0,0,0,.18)); }
.kg-node-circle.dim { opacity: .25; }
.kg-node-circle.lit { filter: drop-shadow(0 2px 6px rgba(0,0,0,.3)); }
.kg-node-label { font-size: 11px; fill: #333; pointer-events: none; text-anchor: middle; transition: opacity .15s, font-weight .15s; }
.kg-node-label.dim { opacity: .3; }
.kg-node-label.lit { font-weight: 700; fill: #111; }
.kg-tooltip {
  position: absolute;
  z-index: 5;
  max-width: 240px;
  background: #1f2430;
  color: #f2f2f2;
  border-radius: 8px;
  padding: 10px 12px;
  font-size: 12.5px;
  line-height: 1.45;
  pointer-events: none;
  box-shadow: 0 8px 24px rgba(0,0,0,.25);
  opacity: 0;
  transform: translate(-50%, -100%);
  transition: opacity .1s;
}
.kg-tooltip.show { opacity: 1; }
.kg-tooltip .kg-tt-title { font-weight: 700; margin-bottom: 2px; }
.kg-tooltip .kg-tt-type { display: inline-block; font-size: 10.5px; text-transform: uppercase; letter-spacing: .04em; opacity: .75; margin-bottom: 6px; }
.kg-tooltip .kg-tt-row { display: flex; gap: 6px; padding: 1px 0; opacity: .9; }
.kg-tooltip .kg-tt-rel { color: #9fd0ff; white-space: nowrap; }
.kg-controls { position: absolute; top: 10px; right: 10px; display: flex; gap: 6px; z-index: 4; }
.kg-btn {
  background: #fff; border: 1px solid #ddd; border-radius: 6px; width: 28px; height: 28px;
  font-size: 15px; line-height: 1; cursor: pointer; color: #444; display: flex; align-items: center; justify-content: center;
}
.kg-btn:hover { background: #f2f2f2; }
.kg-empty-hint { position: absolute; bottom: 10px; left: 10px; font-size: 11.5px; color: #999; }
.kg-fallback { display: none; }
</style>

<h1>Knowledge graph</h1>
<p class="text-muted"><?= (int) $kg['node_count'] ?> nodes, <?= (int) $kg['edge_count'] ?> relationships<?= $assetId ? ' (scoped to ' . e($assetId) . ')' : ' (plant-wide)' ?>.</p>
<?php if ($assetId): ?><p><a href="/pages/knowledge_graph.php">View plant-wide graph</a></p><?php endif; ?>

<div class="card kg-wrap" style="padding:25px;">
  <div class="kg-legend">
    <?php foreach ($typeList as $t): ?>
      <span class="kg-legend-item"><span class="kg-legend-dot" style="background: <?= e($typeColor[$t]) ?>"></span><?= e($t) ?> (<?= count($byType[$t]) ?>)</span>
    <?php endforeach; ?>
  </div>

  <div class="kg-stage" id="kgStage">
    <svg class="kg-svg" id="kgSvg"></svg>
    <div class="kg-tooltip" id="kgTooltip"></div>
    <div class="kg-controls">
      <button type="button" class="kg-btn" id="kgZoomIn" title="Zoom in">+</button>
      <button type="button" class="kg-btn" id="kgZoomOut" title="Zoom out">&minus;</button>
      <button type="button" class="kg-btn" id="kgReset" title="Reset view">&#8635;</button>
    </div>
    <div class="kg-empty-hint">Hover a node for details &middot; drag to pan &middot; scroll to zoom</div>
  </div>

  <!-- Accessible fallback list, kept for screen readers / no-JS -->
  <div class="kg-fallback">
    <?php foreach ($byType as $type => $nodes): ?>
      <p><strong><?= e($type) ?></strong> (<?= count($nodes) ?>): <?= e(implode(', ', array_column($nodes, 'label'))) ?></p>
    <?php endforeach; ?>
  </div>

</div>

<div class="card">
  <div class="card-header"><h3>Relationships</h3></div>
  <div class="card-body">
  <table>
    <thead><tr><th>From</th><th>Relation</th><th>To</th></tr></thead>
    <tbody>
      <?php foreach (array_slice($kg['edges'], 0, 200) as $edge): ?>
        <tr>
          <td><?= e($labelById[$edge['source']] ?? $edge['source']) ?></td>
          <td class="text-muted"><?= e($edge['relation']) ?></td>
          <td><?= e($labelById[$edge['target']] ?? $edge['target']) ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  <?php if (count($kg['edges']) > 200): ?><p class="text-muted">Showing first 200 of <?= count($kg['edges']) ?> relationships.</p><?php endif; ?>
</div>
</div>

<script>
(function () {
  var NODES = <?= json_encode($graphNodes) ?>;
  var EDGES = <?= json_encode($graphEdges) ?>;

  var stage = document.getElementById('kgStage');
  var svg = document.getElementById('kgSvg');
  var tooltip = document.getElementById('kgTooltip');
  if (!stage || !NODES.length) return;

  var W = stage.clientWidth || 800, H = stage.clientHeight || 560;
  var svgNS = 'http://www.w3.org/2000/svg';

  // Build adjacency for hover highlighting + degree-based sizing
  var byId = {};
  NODES.forEach(function (n) { byId[n.id] = n; n._deg = 0; n._neighbors = {}; });
  var validEdges = [];
  EDGES.forEach(function (e) {
    if (!byId[e.source] || !byId[e.target]) return;
    validEdges.push(e);
    byId[e.source]._deg++; byId[e.target]._deg++;
    byId[e.source]._neighbors[e.target] = true;
    byId[e.target]._neighbors[e.source] = true;
  });

  // Simple deterministic radial layout, grouped by type, then a light force relaxation
  var types = [];
  NODES.forEach(function (n) { if (types.indexOf(n.type) === -1) types.push(n.type); });
  var cx = W / 2, cy = H / 2;
  var typeAngleStep = (2 * Math.PI) / Math.max(types.length, 1);

  NODES.forEach(function (n) {
    var typeIdx = types.indexOf(n.type);
    var siblings = NODES.filter(function (m) { return m.type === n.type; });
    var idxInType = siblings.indexOf(n);
    var baseAngle = typeIdx * typeAngleStep;
    var spread = Math.min(typeAngleStep * 0.85, 1.1);
    var angle = baseAngle + (siblings.length > 1 ? (idxInType / (siblings.length - 1) - 0.5) * spread : 0);
    var radius = Math.min(W, H) * (0.30 + 0.06 * (idxInType % 3));
    n.x = cx + Math.cos(angle) * radius;
    n.y = cy + Math.sin(angle) * radius;
  });

  // Force relaxation: gentle repulsion + edge springs, few iterations for a natural but stable layout
  for (var iter = 0; iter < 220; iter++) {
    var forces = {};
    NODES.forEach(function (n) { forces[n.id] = { x: 0, y: 0 }; });
    for (var i = 0; i < NODES.length; i++) {
      for (var j = i + 1; j < NODES.length; j++) {
        var a = NODES[i], b = NODES[j];
        var dx = a.x - b.x, dy = a.y - b.y;
        var dist = Math.sqrt(dx * dx + dy * dy) || 0.01;
        var minDist = 70;
        if (dist < minDist * 2.2) {
          var rep = (minDist * minDist) / (dist * dist) * 4;
          var fx = (dx / dist) * rep, fy = (dy / dist) * rep;
          forces[a.id].x += fx; forces[a.id].y += fy;
          forces[b.id].x -= fx; forces[b.id].y -= fy;
        }
      }
    }
    validEdges.forEach(function (e) {
      var a = byId[e.source], b = byId[e.target];
      var dx = b.x - a.x, dy = b.y - a.y;
      var dist = Math.sqrt(dx * dx + dy * dy) || 0.01;
      var target = 150;
      var k = (dist - target) * 0.02;
      var fx = (dx / dist) * k, fy = (dy / dist) * k;
      forces[a.id].x += fx; forces[a.id].y += fy;
      forces[b.id].x -= fx; forces[b.id].y -= fy;
    });
    NODES.forEach(function (n) {
      n.x += forces[n.id].x;
      n.y += forces[n.id].y;
      n.x = Math.max(40, Math.min(W - 40, n.x));
      n.y = Math.max(40, Math.min(H - 40, n.y));
    });
  }

  function radiusFor(n) { return Math.max(9, Math.min(22, 8 + n._deg * 2.2)); }

  // Build SVG
  svg.setAttribute('viewBox', '0 0 ' + W + ' ' + H);
  var gRoot = document.createElementNS(svgNS, 'g');
  gRoot.setAttribute('id', 'kgViewport');
  svg.appendChild(gRoot);

  var gEdges = document.createElementNS(svgNS, 'g');
  var gEdgeLabels = document.createElementNS(svgNS, 'g');
  var gNodes = document.createElementNS(svgNS, 'g');
  gRoot.appendChild(gEdges);
  gRoot.appendChild(gEdgeLabels);
  gRoot.appendChild(gNodes);

  var edgeEls = [], edgeLabelEls = [], nodeEls = [];

  validEdges.forEach(function (e) {
    var a = byId[e.source], b = byId[e.target];
    var line = document.createElementNS(svgNS, 'line');
    line.setAttribute('class', 'kg-edge');
    line.setAttribute('x1', a.x); line.setAttribute('y1', a.y);
    line.setAttribute('x2', b.x); line.setAttribute('y2', b.y);
    line._edge = e;
    gEdges.appendChild(line);
    edgeEls.push(line);

    var label = document.createElementNS(svgNS, 'text');
    label.setAttribute('class', 'kg-edge-label');
    label.setAttribute('x', (a.x + b.x) / 2);
    label.setAttribute('y', (a.y + b.y) / 2);
    label.textContent = e.relation;
    label._edge = e;
    gEdgeLabels.appendChild(label);
    edgeLabelEls.push(label);
  });

  NODES.forEach(function (n) {
    var g = document.createElementNS(svgNS, 'g');
    g.setAttribute('class', 'kg-node-g');
    g.setAttribute('transform', 'translate(' + n.x + ',' + n.y + ')');

    var circle = document.createElementNS(svgNS, 'circle');
    circle.setAttribute('class', 'kg-node-circle');
    circle.setAttribute('r', radiusFor(n));
    circle.setAttribute('fill', n.color);
    g.appendChild(circle);

    var label = document.createElementNS(svgNS, 'text');
    label.setAttribute('class', 'kg-node-label');
    label.setAttribute('y', radiusFor(n) + 13);
    label.textContent = n.label.length > 22 ? n.label.slice(0, 21) + '\u2026' : n.label;
    g.appendChild(label);

    g._node = n;
    g._circle = circle;
    g._label = label;
    gNodes.appendChild(g);
    nodeEls.push(g);

    g.addEventListener('mouseenter', function (evt) { highlight(n); showTooltip(n, evt); });
    g.addEventListener('mousemove', function (evt) { positionTooltip(evt); });
    g.addEventListener('mouseleave', function () { clearHighlight(); hideTooltip(); });
  });

  function highlight(n) {
    edgeEls.forEach(function (el) {
      var e = el._edge;
      var lit = e.source === n.id || e.target === n.id;
      el.classList.toggle('lit', lit);
      el.classList.toggle('dim', !lit);
    });
    edgeLabelEls.forEach(function (el) {
      var e = el._edge;
      var lit = e.source === n.id || e.target === n.id;
      el.classList.toggle('lit', lit);
      el.classList.toggle('dim', !lit);
    });
    nodeEls.forEach(function (el) {
      var m = el._node;
      var related = m.id === n.id || n._neighbors[m.id];
      el._circle.classList.toggle('lit', m.id === n.id);
      el._circle.classList.toggle('dim', !related);
      el._label.classList.toggle('lit', m.id === n.id);
      el._label.classList.toggle('dim', !related);
    });
  }
  function clearHighlight() {
    edgeEls.forEach(function (el) { el.classList.remove('lit', 'dim'); });
    edgeLabelEls.forEach(function (el) { el.classList.remove('lit', 'dim'); });
    nodeEls.forEach(function (el) { el._circle.classList.remove('lit', 'dim'); el._label.classList.remove('lit', 'dim'); });
  }

  function showTooltip(n, evt) {
    var rels = [];
    validEdges.forEach(function (e) {
      if (e.source === n.id) rels.push({ dir: '\u2192', rel: e.relation, other: (byId[e.target] || {}).label || e.target });
      else if (e.target === n.id) rels.push({ dir: '\u2190', rel: e.relation, other: (byId[e.source] || {}).label || e.source });
    });
    var html = '<div class="kg-tt-title">' + escapeHtml(n.label) + '</div>';
    html += '<div class="kg-tt-type">' + escapeHtml(n.type) + '</div>';
    rels.slice(0, 6).forEach(function (r) {
      html += '<div class="kg-tt-row"><span class="kg-tt-rel">' + r.dir + ' ' + escapeHtml(r.rel) + '</span><span>' + escapeHtml(r.other) + '</span></div>';
    });
    if (rels.length > 6) html += '<div class="kg-tt-row">+' + (rels.length - 6) + ' more</div>';
    if (!rels.length) html += '<div class="kg-tt-row">No relationships</div>';
    tooltip.innerHTML = html;
    tooltip.classList.add('show');
    positionTooltip(evt);
  }
  function positionTooltip(evt) {
    var rect = stage.getBoundingClientRect();
    tooltip.style.left = (evt.clientX - rect.left) + 'px';
    tooltip.style.top = (evt.clientY - rect.top - 14) + 'px';
  }
  function hideTooltip() { tooltip.classList.remove('show'); }
  function escapeHtml(s) {
    return String(s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  // Pan + zoom
  var scale = 1, tx = 0, ty = 0, dragging = false, lastX = 0, lastY = 0;
  function applyTransform() {
    gRoot.setAttribute('transform', 'translate(' + tx + ',' + ty + ') scale(' + scale + ')');
  }
  stage.addEventListener('mousedown', function (e) {
    if (e.target.closest('.kg-node-g')) return;
    dragging = true; lastX = e.clientX; lastY = e.clientY; stage.classList.add('panning');
  });
  window.addEventListener('mousemove', function (e) {
    if (!dragging) return;
    tx += (e.clientX - lastX); ty += (e.clientY - lastY);
    lastX = e.clientX; lastY = e.clientY;
    applyTransform();
  });
  window.addEventListener('mouseup', function () { dragging = false; stage.classList.remove('panning'); });
  stage.addEventListener('wheel', function (e) {
    e.preventDefault();
    var delta = e.deltaY > 0 ? 0.9 : 1.1;
    scale = Math.max(0.3, Math.min(3, scale * delta));
    applyTransform();
  }, { passive: false });
  document.getElementById('kgZoomIn').addEventListener('click', function () { scale = Math.min(3, scale * 1.2); applyTransform(); });
  document.getElementById('kgZoomOut').addEventListener('click', function () { scale = Math.max(0.3, scale * 0.8); applyTransform(); });
  document.getElementById('kgReset').addEventListener('click', function () { scale = 1; tx = 0; ty = 0; applyTransform(); });
})();
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
