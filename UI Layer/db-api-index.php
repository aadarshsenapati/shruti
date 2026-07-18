<?php
/**
 * Plant Brain — DB API, single-file rebuild.
 *
 * WHY ONE FILE, WHY QUERY-STRING ROUTING:
 * The previous multi-file version broke because index.php guessed the
 * mount path by stripping a hardcoded "db-api/" prefix from the URL —
 * which silently produced the wrong resource name the moment the folder
 * was deployed anywhere else (e.g. under /api/ instead of /db-api/).
 * That's a whole class of bug (any URL-path assumption vs. actual deploy
 * location) that query-string routing makes structurally impossible:
 * index.php?resource=assets works identically no matter what folder,
 * subdomain, or path this file lives at. No .htaccess rewrite rules
 * required for routing at all — one less moving part to misconfigure.
 *
 * WHY ONE FILE:
 * Every previous bug (the Jwt/JWT class collision, the duplicate SQL
 * parameter, the mbstring crash masking real errors) came from something
 * going wrong in the seam BETWEEN files — a require path, a shared
 * function signature, an assumption one file made about another. A
 * single file has no seams. Everything relevant to debugging any given
 * request is on this one page, top to bottom.
 *
 * MINIMAL SECURITY, ON PURPOSE (per request):
 * One shared secret compared directly against .env — no per-key hashing,
 * no database lookup, no rate limiting. The `api_keys` table from the
 * original schema is left untouched but unused; nothing here reads it.
 *
 * URL SHAPE:
 *   GET  index.php?resource=health
 *   GET  index.php?resource=assets
 *   GET  index.php?resource=assets&id=PUMP-P101
 *   POST index.php?resource=assets                    (body: JSON)
 *   PUT  index.php?resource=assets&id=PUMP-P101        (body: JSON)
 *   GET  index.php?resource=documents&asset_id=PUMP-P101
 *   GET  index.php?resource=documents&id=D1
 *   GET  index.php?resource=documents&q=lubrication
 *   POST index.php?resource=documents
 *   GET  index.php?resource=maintenance-events&asset_id=PUMP-P101
 *   POST index.php?resource=maintenance-events
 *   GET  index.php?resource=incidents[&asset_id=|&id=|&q=]
 *   POST index.php?resource=incidents
 *   GET  index.php?resource=spare-parts&asset_id=PUMP-P101
 *   POST index.php?resource=spare-parts
 *   PUT  index.php?resource=spare-parts&id=1
 *   GET  index.php?resource=compliance-rules[&applies_to_type=Pump]
 *   POST index.php?resource=compliance-rules
 *   GET  index.php?resource=personnel
 *   POST index.php?resource=personnel
 *   GET  index.php?resource=contradictions[&asset_id=PUMP-P101]
 *   POST index.php?resource=contradictions
 *   PUT  index.php?resource=contradictions&id=1
 *   GET  index.php?resource=audit-log[&limit=100]
 *   POST index.php?resource=email                     (body: JSON, see email_templates())
 *   POST index.php?resource=upload                     (multipart/form-data, field "file")
 */

declare(strict_types=1);
error_reporting(E_ALL);
ini_set('display_errors', '0');

// =====================================================================
// Bootstrap: env, DB, response helper — all inline, nothing to require()
// =====================================================================

function env(string $key, $default = null) {
    static $vars = null;
    if ($vars === null) {
        $vars = [];
        $path = __DIR__ . '/.env';
        if (is_readable($path)) {
            foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
                $line = trim($line);
                if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) continue;
                [$k, $v] = explode('=', $line, 2);
                $vars[trim($k)] = trim($v);
            }
        }
    }
    return $vars[$key] ?? $default;
}

function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $pdo = new PDO(
            'mysql:host=' . env('DB_HOST', 'localhost') . ';dbname=' . env('DB_NAME', 'bmezdlbk_core') . ';charset=utf8mb4',
            env('DB_USER'), env('DB_PASS'),
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
        );
    }
    return $pdo;
}

function out($data, int $status = 200): void {
    audit_current_request($status);
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_SLASHES);
    exit;
}

function fail(string $message, int $status = 400): void {
    out(['error' => $message], $status);
}

function body(): array {
    return json_decode(file_get_contents('php://input'), true) ?? [];
}

function require_fields(array $data, array $fields): void {
    foreach ($fields as $f) {
        if (!isset($data[$f]) || $data[$f] === '') {
            fail("$f is required", 422);
        }
    }
}

set_exception_handler(function (Throwable $e) {
    error_log('DB API error: ' . $e->getMessage());
    fail($e->getMessage(), 500);
});

// Best-effort audit log — wrapped so a logging failure can NEVER mask or
// break the actual response (this is exactly how a prior version's audit
// logger once turned unrelated real errors into confusing 500s). Called
// from inside out()/fail() themselves, immediately before they exit —
// NOT from code placed after route() returns, because every endpoint
// terminates via exit(), and exit() never lets control flow back to any
// code that comes after it, no matter how that looks on the page.
function audit_current_request(int $status): void {
    try {
        $resource = $_GET['resource'] ?? '';
        $method = $_SERVER['REQUEST_METHOD'] ?? '';
        $summary = substr($resource, 0, 480); // plain substr — no mbstring dependency
        db()->prepare('INSERT INTO api_audit_log (endpoint, http_method, ip_address, status_code, request_summary)
            VALUES (?, ?, ?, ?, ?)')->execute([$resource, $method, $_SERVER['REMOTE_ADDR'] ?? 'unknown', $status, $summary]);
    } catch (Throwable $e) {
        error_log('Audit log failed (non-fatal): ' . $e->getMessage());
    }
}

// =====================================================================
// Routing
// =====================================================================

$method = $_SERVER['REQUEST_METHOD'];
$resource = $_GET['resource'] ?? '';

if ($resource === 'health') {
    out(['status' => 'ok', 'time' => gmdate('c')]);
}

// One shared secret, direct comparison — minimal security, on purpose.
$providedKey = $_SERVER['HTTP_X_API_KEY'] ?? '';
if ($providedKey === '' || !hash_equals((string) env('API_KEY'), $providedKey)) {
    fail('Missing or invalid X-API-Key header.', 401);
}

route($resource, $method);

// =====================================================================
// Route dispatch + all endpoint logic
// =====================================================================

function route(string $resource, string $method): void {
    switch ($resource) {
        case 'assets': handle_assets($method); return;
        case 'documents': handle_documents($method); return;
        case 'maintenance-events': handle_maintenance_events($method); return;
        case 'incidents': handle_incidents($method); return;
        case 'spare-parts': handle_spare_parts($method); return;
        case 'compliance-rules': handle_compliance_rules($method); return;
        case 'personnel': handle_personnel($method); return;
        case 'contradictions': handle_contradictions($method); return;
        case 'audit-log': handle_audit_log($method); return;
        case 'email': handle_email($method); return;
        case 'upload': handle_upload($method); return;
        default: fail('Unknown resource: ' . $resource, 404);
    }
}

// ---------- Assets ----------

function asset_with_children(string $id): ?array {
    $asset = db()->prepare('SELECT * FROM assets WHERE id = ?');
    $asset->execute([$id]);
    $row = $asset->fetch();
    if (!$row) return null;

    $hazards = db()->prepare('SELECT hazard FROM asset_chemical_hazards WHERE asset_id = ?');
    $hazards->execute([$id]);
    $row['chemical_hazards'] = array_column($hazards->fetchAll(), 'hazard');

    $nearby = db()->prepare('SELECT equipment FROM asset_nearby_equipment WHERE asset_id = ?');
    $nearby->execute([$id]);
    $row['nearby_equipment'] = array_column($nearby->fetchAll(), 'equipment');

    $parts = db()->prepare('SELECT part_no, name, stock FROM spare_parts WHERE asset_id = ?');
    $parts->execute([$id]);
    $row['spare_parts'] = $parts->fetchAll();

    $row['hot_work_permit_required'] = (bool) $row['hot_work_permit_required'];
    $row['loto_required'] = (bool) $row['loto_required'];
    return $row;
}

function handle_assets(string $method): void {
    $id = $_GET['id'] ?? null;

    if ($method === 'GET') {
        if ($id) {
            $row = asset_with_children($id);
            if (!$row) fail('Asset not found', 404);
            out($row);
        }
        $rows = db()->query('SELECT id, name, type, manufacturer, location, qr_token FROM assets ORDER BY name')->fetchAll();
        out(['assets' => $rows]);
    }

    if ($method === 'POST') {
        $b = body();
        require_fields($b, ['id', 'name', 'type']);
        db()->prepare('INSERT INTO assets (id, name, type, manufacturer, location, hot_work_permit_required, loto_required, qr_token)
            VALUES (?, ?, ?, ?, ?, ?, ?, UUID())')->execute([
            $b['id'], $b['name'], $b['type'], $b['manufacturer'] ?? null, $b['location'] ?? null,
            !empty($b['hot_work_permit_required']) ? 1 : 0, !empty($b['loto_required']) ? 1 : 0,
        ]);
        foreach ($b['chemical_hazards'] ?? [] as $h) {
            db()->prepare('INSERT INTO asset_chemical_hazards (asset_id, hazard) VALUES (?, ?)')->execute([$b['id'], $h]);
        }
        foreach ($b['nearby_equipment'] ?? [] as $eq) {
            db()->prepare('INSERT INTO asset_nearby_equipment (asset_id, equipment) VALUES (?, ?)')->execute([$b['id'], $eq]);
        }
        out(asset_with_children($b['id']), 201);
    }

    if ($method === 'PUT') {
        if (!$id) fail('id required', 400);
        $b = body();
        $allowed = ['name', 'manufacturer', 'location', 'hot_work_permit_required', 'loto_required'];
        $sets = [];
        $params = [];
        foreach ($allowed as $f) {
            if (array_key_exists($f, $b)) {
                $sets[] = "$f = ?";
                $params[] = is_bool($b[$f]) ? (int) $b[$f] : $b[$f];
            }
        }
        if (!$sets) fail('No updatable fields supplied', 400);
        $params[] = $id;
        db()->prepare('UPDATE assets SET ' . implode(', ', $sets) . ' WHERE id = ?')->execute($params);
        $row = asset_with_children($id);
        if (!$row) fail('Asset not found', 404);
        out($row);
    }

    fail('Method not allowed', 405);
}

// ---------- Documents ----------

function document_full(string $id): ?array {
    $stmt = db()->prepare('SELECT * FROM documents WHERE id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (!$row) return null;

    $params = db()->prepare('SELECT param_key, param_value, unit FROM document_parameters WHERE document_id = ?');
    $params->execute([$id]);
    $parameters = [];
    foreach ($params->fetchAll() as $p) {
        $parameters[$p['param_key']] = is_numeric($p['param_value']) ? $p['param_value'] + 0 : $p['param_value'];
    }
    // Force object encoding even when empty — json_encode([]) emits a
    // JSON array, not {}, which breaks any caller expecting a dict here.
    $row['parameters'] = (object) $parameters;

    $refs = db()->prepare('SELECT regulation FROM document_regulatory_refs WHERE document_id = ?');
    $refs->execute([$id]);
    $row['regulatory_references'] = array_column($refs->fetchAll(), 'regulation');

    return $row;
}

function handle_documents(string $method): void {
    $id = $_GET['id'] ?? null;

    if ($method === 'GET') {
        if ($id) {
            $row = document_full($id);
            if (!$row) fail('Document not found', 404);
            out($row);
        }
        if (isset($_GET['q'])) {
            $q = substr((string) $_GET['q'], 0, 200);
            $stmt = db()->prepare('SELECT id, asset_id, doc_type, title,
                    MATCH(title, content) AGAINST (? IN NATURAL LANGUAGE MODE) AS score
                FROM documents WHERE MATCH(title, content) AGAINST (? IN NATURAL LANGUAGE MODE)
                ORDER BY score DESC LIMIT 20');
            // Two distinct placeholders bound to the same value — MySQL's
            // native (non-emulated) prepared statements do not allow the
            // same parameter to be reused twice in one query.
            $stmt->execute([$q, $q]);
            out(['results' => $stmt->fetchAll()]);
        }
        $assetId = $_GET['asset_id'] ?? null;
        if ($assetId) {
            $stmt = db()->prepare('SELECT id, asset_id, doc_type, title, version, personnel_id, ingested_at FROM documents WHERE asset_id = ?');
            $stmt->execute([$assetId]);
        } else {
            $stmt = db()->query('SELECT id, asset_id, doc_type, title, version, personnel_id, ingested_at FROM documents');
        }
        out(['documents' => $stmt->fetchAll()]);
    }

    if ($method === 'POST') {
        $b = body();
        require_fields($b, ['id', 'asset_id', 'doc_type', 'title', 'content']);
        db()->beginTransaction();
        try {
            db()->prepare('INSERT INTO documents (id, asset_id, doc_type, title, content, storage_path, source_format, personnel_id)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)')->execute([
                $b['id'], $b['asset_id'], $b['doc_type'], $b['title'], $b['content'],
                $b['storage_path'] ?? null, $b['source_format'] ?? null, $b['personnel_id'] ?? null,
            ]);
            foreach (($b['parameters'] ?? []) as $key => $value) {
                db()->prepare('INSERT INTO document_parameters (document_id, param_key, param_value, unit) VALUES (?, ?, ?, ?)')
                    ->execute([$b['id'], substr((string) $key, 0, 80), (string) $value, $b['units'][$key] ?? null]);
            }
            foreach (($b['regulatory_references'] ?? []) as $reg) {
                db()->prepare('INSERT INTO document_regulatory_refs (document_id, regulation) VALUES (?, ?)')
                    ->execute([$b['id'], substr((string) $reg, 0, 150)]);
            }
            db()->commit();
        } catch (Throwable $e) {
            db()->rollBack();
            throw $e;
        }
        out(document_full($b['id']), 201);
    }

    fail('Method not allowed', 405);
}

// ---------- Maintenance events ----------

function handle_maintenance_events(string $method): void {
    if ($method === 'GET') {
        $assetId = $_GET['asset_id'] ?? null;
        if ($assetId) {
            $stmt = db()->prepare('SELECT * FROM maintenance_events WHERE asset_id = ? ORDER BY event_date');
            $stmt->execute([$assetId]);
        } else {
            $stmt = db()->query('SELECT * FROM maintenance_events ORDER BY event_date');
        }
        out(['events' => $stmt->fetchAll()]);
    }

    if ($method === 'POST') {
        $b = body();
        require_fields($b, ['asset_id', 'stage', 'event_date', 'description']);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $b['event_date'])) {
            fail('event_date must be in YYYY-MM-DD format', 422);
        }
        db()->prepare('INSERT INTO maintenance_events (asset_id, stage, event_date, description, work_order_ref)
            VALUES (?, ?, ?, ?, ?)')->execute([$b['asset_id'], $b['stage'], $b['event_date'], $b['description'], $b['work_order_ref'] ?? null]);
        out(['id' => db()->lastInsertId()], 201);
    }

    fail('Method not allowed', 405);
}

// ---------- Incidents ----------

function handle_incidents(string $method): void {
    $id = $_GET['id'] ?? null;

    if ($method === 'GET') {
        if ($id) {
            $stmt = db()->prepare('SELECT * FROM incidents WHERE id = ?');
            $stmt->execute([$id]);
            $row = $stmt->fetch();
            if (!$row) fail('Incident not found', 404);
            out($row);
        }
        if (isset($_GET['q'])) {
            $q = substr((string) $_GET['q'], 0, 300);
            $stmt = db()->prepare('SELECT id, asset_id, title, description, root_cause, corrective_action, prevention,
                    MATCH(title, description, root_cause) AGAINST (? IN NATURAL LANGUAGE MODE) AS score
                FROM incidents WHERE MATCH(title, description, root_cause) AGAINST (? IN NATURAL LANGUAGE MODE)
                ORDER BY score DESC LIMIT 10');
            $stmt->execute([$q, $q]);
            out(['results' => $stmt->fetchAll()]);
        }
        $assetId = $_GET['asset_id'] ?? null;
        if ($assetId) {
            $stmt = db()->prepare('SELECT * FROM incidents WHERE asset_id = ? ORDER BY incident_date DESC');
            $stmt->execute([$assetId]);
        } else {
            $stmt = db()->query('SELECT * FROM incidents ORDER BY incident_date DESC');
        }
        out(['incidents' => $stmt->fetchAll()]);
    }

    if ($method === 'POST') {
        $b = body();
        require_fields($b, ['id', 'asset_id', 'incident_date', 'title', 'description']);
        db()->prepare('INSERT INTO incidents (id, asset_id, incident_date, title, description, root_cause, corrective_action, prevention, severity)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')->execute([
            $b['id'], $b['asset_id'], $b['incident_date'], $b['title'], $b['description'],
            $b['root_cause'] ?? null, $b['corrective_action'] ?? null, $b['prevention'] ?? null, $b['severity'] ?? 'minor',
        ]);
        out(['id' => $b['id']], 201);
    }

    if ($method === 'PUT') {
        if (!$id) fail('id required', 400);
        $b = body();
        $allowed = ['root_cause', 'corrective_action', 'prevention', 'severity', 'is_resolved'];
        $sets = [];
        $params = [];
        foreach ($allowed as $f) {
            if (array_key_exists($f, $b)) {
                $sets[] = "$f = ?";
                $params[] = $f === 'is_resolved' ? (int) (bool) $b[$f] : $b[$f];
            }
        }
        if (!$sets) fail('No updatable fields supplied', 400);
        $params[] = $id;
        db()->prepare('UPDATE incidents SET ' . implode(', ', $sets) . ' WHERE id = ?')->execute($params);
        $stmt = db()->prepare('SELECT * FROM incidents WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if (!$row) fail('Incident not found', 404);
        out($row);
    }

    fail('Method not allowed', 405);
}

// ---------- Spare parts ----------

function handle_spare_parts(string $method): void {
    $id = $_GET['id'] ?? null;

    if ($method === 'GET') {
        $assetId = $_GET['asset_id'] ?? null;
        if ($assetId) {
            $stmt = db()->prepare('SELECT id, asset_id, part_no, name, stock FROM spare_parts WHERE asset_id = ?');
            $stmt->execute([$assetId]);
        } else {
            $stmt = db()->query('SELECT id, asset_id, part_no, name, stock FROM spare_parts');
        }
        out(['spare_parts' => $stmt->fetchAll()]);
    }

    if ($method === 'POST') {
        $b = body();
        require_fields($b, ['asset_id', 'part_no', 'name']);
        db()->prepare('INSERT INTO spare_parts (asset_id, part_no, name, stock) VALUES (?, ?, ?, ?)')
            ->execute([$b['asset_id'], $b['part_no'], $b['name'], $b['stock'] ?? 0]);
        out(['id' => db()->lastInsertId()], 201);
    }

    if ($method === 'PUT') {
        if (!$id) fail('id required', 400);
        $b = body();
        require_fields($b, ['stock']);
        db()->prepare('UPDATE spare_parts SET stock = ? WHERE id = ?')->execute([$b['stock'], $id]);
        out(['updated' => true]);
    }

    fail('Method not allowed', 405);
}

// ---------- Compliance rules ----------

function handle_compliance_rules(string $method): void {
    if ($method === 'GET') {
        $type = $_GET['applies_to_type'] ?? null;
        if ($type) {
            $stmt = db()->prepare('SELECT * FROM compliance_rules WHERE applies_to_type = ?');
            $stmt->execute([$type]);
        } else {
            $stmt = db()->query('SELECT * FROM compliance_rules');
        }
        out(['rules' => $stmt->fetchAll()]);
    }

    if ($method === 'POST') {
        $b = body();
        require_fields($b, ['id', 'regulation', 'applies_to_type', 'requirement', 'parameter', 'comparator', 'required_value', 'practiced_from_doc_type']);
        db()->prepare('INSERT INTO compliance_rules (id, regulation, applies_to_type, requirement, parameter, comparator, required_value, practiced_from_doc_type)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)')->execute([
            $b['id'], $b['regulation'], $b['applies_to_type'], $b['requirement'], $b['parameter'], $b['comparator'], $b['required_value'], $b['practiced_from_doc_type'],
        ]);
        out(['id' => $b['id']], 201);
    }

    fail('Method not allowed', 405);
}

// ---------- Personnel ----------

function handle_personnel(string $method): void {
    if ($method === 'GET') {
        out(['personnel' => db()->query('SELECT id, name, role FROM personnel ORDER BY name')->fetchAll()]);
    }

    if ($method === 'POST') {
        $b = body();
        require_fields($b, ['name', 'role']);
        db()->prepare('INSERT INTO personnel (name, role) VALUES (?, ?)')->execute([$b['name'], $b['role']]);
        out(['id' => db()->lastInsertId()], 201);
    }

    fail('Method not allowed', 405);
}

// ---------- Contradictions ----------

function handle_contradictions(string $method): void {
    $id = $_GET['id'] ?? null;

    if ($method === 'GET') {
        $assetId = $_GET['asset_id'] ?? null;
        if ($assetId) {
            $stmt = db()->prepare('SELECT * FROM contradictions WHERE resolved = 0 AND asset_id = ?');
            $stmt->execute([$assetId]);
        } else {
            $stmt = db()->query('SELECT * FROM contradictions WHERE resolved = 0');
        }
        $conflicts = $stmt->fetchAll();
        foreach ($conflicts as &$c) {
            $sources = db()->prepare('SELECT cs.document_id, d.title AS doc_title, d.doc_type, cs.value
                FROM contradiction_sources cs JOIN documents d ON d.id = cs.document_id WHERE cs.contradiction_id = ?');
            $sources->execute([$c['id']]);
            $c['sources'] = $sources->fetchAll();
            $c['resolved'] = (bool) $c['resolved'];
        }
        out(['conflicts' => $conflicts]);
    }

    if ($method === 'POST') {
        $b = body();
        require_fields($b, ['asset_id', 'parameter', 'severity', 'recommendation']);
        db()->beginTransaction();
        try {
            db()->prepare('INSERT INTO contradictions (asset_id, parameter, severity, recommendation) VALUES (?, ?, ?, ?)')
                ->execute([$b['asset_id'], $b['parameter'], $b['severity'], $b['recommendation']]);
            $contradictionId = db()->lastInsertId();
            foreach (($b['sources'] ?? []) as $src) {
                db()->prepare('INSERT INTO contradiction_sources (contradiction_id, document_id, value) VALUES (?, ?, ?)')
                    ->execute([$contradictionId, $src['document_id'], (string) $src['value']]);
            }
            db()->commit();
        } catch (Throwable $e) {
            db()->rollBack();
            throw $e;
        }
        out(['id' => $contradictionId], 201);
    }

    if ($method === 'PUT') {
        if (!$id) fail('id required', 400);
        db()->prepare('UPDATE contradictions SET resolved = 1 WHERE id = ?')->execute([$id]);
        out(['resolved' => true]);
    }

    fail('Method not allowed', 405);
}

// ---------- Audit log (read-only) ----------

function handle_audit_log(string $method): void {
    if ($method !== 'GET') fail('Method not allowed', 405);
    $limit = min((int) ($_GET['limit'] ?? 100), 500);
    // $limit is forced to int above, so direct interpolation here is safe
    // from injection — MySQL's native prepares reject a bound LIMIT param.
    $rows = db()->query("SELECT id, occurred_at, endpoint, http_method, ip_address, status_code, request_summary
        FROM api_audit_log ORDER BY occurred_at DESC LIMIT {$limit}")->fetchAll();
    out(['audit_log' => $rows]);
}

// ---------- Email ----------

// A function, not a top-level const: PHP hoists function DEFINITIONS so
// they're available throughout the file regardless of where they appear,
// but a plain top-level `const X = ...;` is only defined once execution
// linearly reaches that line — and route() gets called well before this
// point in the file. That mismatch is exactly what caused this to fail.
function email_templates(): array {
    return [
        'password_reset' => 'Reset your Plant Brain password',
        'critical_contradiction_alert' => 'Critical document contradiction detected',
        'compliance_gap_alert' => 'Compliance gap detected',
        'onboarding_invite' => 'You have been invited to Plant Brain',
    ];
}

function render_email(string $template, array $data): array {
    switch ($template) {
        case 'password_reset':
            $link = htmlspecialchars($data['reset_link'] ?? '', ENT_QUOTES);
            return [
                "<p>We received a request to reset your Plant Brain password.</p><p><a href=\"{$link}\">Click here to reset your password</a>. This link expires in 30 minutes.</p>",
                "Reset your password: {$link} (expires in 30 minutes).",
            ];
        case 'critical_contradiction_alert':
            $asset = htmlspecialchars($data['asset_name'] ?? '', ENT_QUOTES);
            $param = htmlspecialchars($data['parameter'] ?? '', ENT_QUOTES);
            return [
                "<p><strong>Critical contradiction detected</strong> on {$asset}, parameter: {$param}.</p>",
                "Critical contradiction detected on {$asset}, parameter: {$param}.",
            ];
        case 'compliance_gap_alert':
            $asset = htmlspecialchars($data['asset_name'] ?? '', ENT_QUOTES);
            $count = (int) ($data['gap_count'] ?? 0);
            return [
                "<p><strong>{$count} compliance gap(s)</strong> detected on {$asset}.</p>",
                "{$count} compliance gap(s) detected on {$asset}.",
            ];
        case 'onboarding_invite':
            $link = htmlspecialchars($data['signup_link'] ?? '', ENT_QUOTES);
            $inviter = htmlspecialchars($data['inviter_name'] ?? 'Your manager', ENT_QUOTES);
            return [
                "<p>{$inviter} has invited you to join Plant Brain.</p><p><a href=\"{$link}\">Click here to create your account</a>. This link expires in 12 hours and can only be used once.</p>",
                "{$inviter} has invited you to join Plant Brain: {$link} (expires in 12 hours, single use).",
            ];
        default:
            fail('Unknown email template', 422);
    }
}

function handle_email(string $method): void {
    if ($method !== 'POST') fail('Method not allowed', 405);
    $b = body();
    require_fields($b, ['template', 'to_email']);
    if (!filter_var($b['to_email'], FILTER_VALIDATE_EMAIL)) fail('to_email must be a valid email address', 422);
    if (!isset(email_templates()[$b['template']])) fail('Unknown email template', 422);

    [$html, $text] = render_email($b['template'], $b['data'] ?? []);

    $autoload = __DIR__ . '/vendor/autoload.php';
    if (!is_readable($autoload)) fail('PHPMailer not installed — run composer install in this folder.', 500);
    require_once $autoload;

    try {
        $mail = new PHPMailer\PHPMailer\PHPMailer(true);
        $mail->isSMTP();
        $mail->Host = env('SMTP_HOST');
        $mail->SMTPAuth = true;
        $mail->Username = env('SMTP_USER');
        $mail->Password = env('SMTP_PASS');
        $mail->SMTPSecure = env('SMTP_ENCRYPTION', 'tls');
        $mail->Port = (int) env('SMTP_PORT', '587');
        $mail->setFrom(env('SMTP_FROM_EMAIL'), env('SMTP_FROM_NAME', 'Plant Brain'));
        $mail->addAddress($b['to_email'], $b['to_name'] ?? '');
        $mail->isHTML(true);
        $mail->Subject = email_templates()[$b['template']];
        $mail->Body = $html;
        $mail->AltBody = $text;
        $sent = $mail->send();
        out(['sent' => $sent]);
    } catch (Throwable $e) {
        error_log('Email send failed: ' . $e->getMessage());
        fail('Failed to send email', 502);
    }
}

// ---------- File upload ----------

function handle_upload(string $method): void {
    if ($method !== 'POST') fail('Method not allowed', 405);
    if (empty($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
        fail('No file uploaded, or upload error', 422);
    }

    $uploadDir = __DIR__ . '/uploads';
    if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);

    $ext = pathinfo($_FILES['file']['name'], PATHINFO_EXTENSION);
    $safeName = bin2hex(random_bytes(12)) . ($ext ? ".{$ext}" : '');
    $destPath = "{$uploadDir}/{$safeName}";

    if (!move_uploaded_file($_FILES['file']['tmp_name'], $destPath)) {
        fail('Failed to store file', 500);
    }

    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $dir = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/'); // avoids a doubled "//" when the script lives at the web root
    $publicUrl = "{$scheme}://{$_SERVER['HTTP_HOST']}{$dir}/uploads/{$safeName}";

    out(['file_url' => $publicUrl, 'stored_as' => $safeName], 201);
}