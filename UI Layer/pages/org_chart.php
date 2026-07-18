<?php
$pageTitle = 'Org chart';
$active = 'org_chart';
require __DIR__ . '/../includes/header.php';

$allUsers = db()->query('SELECT id, emp_id, name, hr_role, department, manager_id FROM users WHERE is_active = 1 ORDER BY name')->fetchAll();

$byManager = [];
foreach ($allUsers as $u) {
    $key = $u['manager_id'] ?? 'root';
    $byManager[$key][] = $u;
}

function render_node(array $node, array $byManager): void {
    $children = $byManager[$node['id']] ?? [];
    echo '<details' . (empty($children) ? '' : ' open') . '>';
    echo '<summary>';
    echo '<a href="/pages/employee_activity.php?id=' . (int) $node['id'] . '">' . e($node['name']) . '</a>';
    echo ' <span class="text-muted">(' . e(str_replace('_', ' ', $node['hr_role'])) . ($node['department'] ? ', ' . e($node['department']) : '') . ')</span>';
    echo '</summary>';
    if ($children) {
        echo '<div class="org-children">';
        foreach ($children as $child) {
            render_node($child, $byManager);
        }
        echo '</div>';
    }
    echo '</details>';
}

$roots = $byManager['root'] ?? [];
// Anyone whose manager_id points to a user that no longer exists/is inactive
// would otherwise vanish from the tree entirely — surface them as roots too.
$allIds = array_column($allUsers, 'id');
foreach ($allUsers as $u) {
    if ($u['manager_id'] !== null && !in_array($u['manager_id'], $allIds, true)) {
        $roots[] = $u;
    }
}
?>
<h1>Org chart</h1>
<p class="text-muted">Click a name to see their activity. Click the triangle to expand/collapse.</p>

<div class="card org-tree" style="padding:25px;">
  <?php foreach ($roots as $root): ?>
    <?php render_node($root, $byManager); ?>
  <?php endforeach; ?>
  <?php if (empty($roots)): ?><p class="text-muted">No org structure yet.</p><?php endif; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
