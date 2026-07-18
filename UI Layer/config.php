<?php
declare(strict_types=1);

// Harden the session cookie before starting the session.
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => (bool) ($_SERVER['HTTPS'] ?? false),
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

error_reporting(E_ALL);
ini_set('display_errors', '0');

function env(string $key, $default = null) {
    static $loaded = null;
    if ($loaded === null) {
        $loaded = [];
        $path = __DIR__ . '/.env';
        if (is_readable($path)) {
            foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
                $line = trim($line);
                if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) continue;
                [$k, $v] = explode('=', $line, 2);
                $loaded[trim($k)] = trim($v);
            }
        }
    }
    return $loaded[$key] ?? $default;
}

function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $pdo = new PDO(
            "mysql:host=" . env('DB_HOST', 'localhost') . ";dbname=" . env('DB_NAME', 'plantbrain') . ";charset=utf8mb4",
            env('DB_USER'), env('DB_PASS'),
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
        );
    }
    return $pdo;
}

/**
 * Direct connection to bmezdlbk_core (plant data), used ONLY for
 * pure-retrieval reads that have no business logic attached — asset
 * lists, document lists, spare parts, maintenance timelines, incident
 * lists, personnel, compliance rules. Skips two network hops (FastAPI
 * -> DB API -> MySQL becomes UI -> MySQL directly), which matters for
 * pages hit often.
 *
 * Deliberately NOT used for anything involving computed logic —
 * contradiction detection, compliance gap evaluation, safety scoring,
 * RCA, insights, the dashboard, knowledge graph, or search. That logic
 * lives once, in the FastAPI layer; duplicating it here in PHP would
 * mean two implementations that can silently drift apart. If a page
 * needs *interpretation* of the data, not just the data itself, it goes
 * through FastAPI. If it's a plain SELECT, it comes here.
 *
 * SECURITY NOTE: the MySQL user for this connection should have
 * READ-ONLY (SELECT-only) grants on bmezdlbk_core — create one
 * specifically for this if you're currently tempted to reuse the DB
 * API's full-access credentials. This connection should structurally be
 * incapable of writing, not just conventionally never asked to.
 */
function core_db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $user = env('CORE_DB_USER');
        if ($user === null || $user === '') {
            // Without this check, PDO silently passes null through to the
            // MySQL driver, which connects as the anonymous user and fails
            // with a cryptic "Access denied for user ''@'localhost'" — this
            // says directly what's actually missing instead.
            throw new RuntimeException(
                'CORE_DB_USER is not set in .env. This app now reads plant data directly '
                . 'from bmezdlbk_core for speed — add CORE_DB_HOST, CORE_DB_NAME, CORE_DB_USER, '
                . 'and CORE_DB_PASS to your .env file. See .env.sample for the exact keys.'
            );
        }
        $pdo = new PDO(
            "mysql:host=" . env('CORE_DB_HOST', env('DB_HOST', 'localhost')) . ";dbname=" . env('CORE_DB_NAME', 'bmezdlbk_core') . ";charset=utf8mb4",
            $user, env('CORE_DB_PASS'),
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
        );
    }
    return $pdo;
}

// ---------------------------------------------------------------------
// Direct-read helpers against bmezdlbk_core — see core_db() above for
// when to use these vs. call_fastapi(). Each mirrors the exact field
// shape the DB API/FastAPI already return, so templates don't care
// which path supplied the data.
// ---------------------------------------------------------------------

function core_list_assets(): array {
    return core_db()->query('SELECT id, name, type, manufacturer, location FROM assets ORDER BY name')->fetchAll();
}

function core_get_asset(string $id): ?array {
    $stmt = core_db()->prepare('SELECT * FROM assets WHERE id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (!$row) return null;

    $hazards = core_db()->prepare('SELECT hazard FROM asset_chemical_hazards WHERE asset_id = ?');
    $hazards->execute([$id]);
    $row['chemical_hazards'] = array_column($hazards->fetchAll(), 'hazard');

    $nearby = core_db()->prepare('SELECT equipment FROM asset_nearby_equipment WHERE asset_id = ?');
    $nearby->execute([$id]);
    $row['nearby_equipment'] = array_column($nearby->fetchAll(), 'equipment');

    $row['hot_work_permit_required'] = (bool) $row['hot_work_permit_required'];
    $row['loto_required'] = (bool) $row['loto_required'];
    return $row;
}

function core_list_documents(string $assetId): array {
    $stmt = core_db()->prepare('SELECT id, asset_id, doc_type, title, version, personnel_id, ingested_at FROM documents WHERE asset_id = ? ORDER BY ingested_at DESC');
    $stmt->execute([$assetId]);
    return $stmt->fetchAll();
}

function core_list_spare_parts(string $assetId): array {
    $stmt = core_db()->prepare('SELECT id, asset_id, part_no, name, stock FROM spare_parts WHERE asset_id = ?');
    $stmt->execute([$assetId]);
    return $stmt->fetchAll();
}

const MAINTENANCE_WARN_STAGES = ['Oil Leak', 'Failure', 'Pressure Excursion', 'Valve Wear', 'Scale Buildup'];

function core_list_maintenance_events(string $assetId): array {
    $stmt = core_db()->prepare('SELECT * FROM maintenance_events WHERE asset_id = ? ORDER BY event_date');
    $stmt->execute([$assetId]);
    $events = $stmt->fetchAll();
    foreach ($events as &$e) {
        $e['is_warning'] = in_array($e['stage'], MAINTENANCE_WARN_STAGES, true);
    }
    return $events;
}

function core_list_incidents(string $assetId): array {
    $stmt = core_db()->prepare('SELECT * FROM incidents WHERE asset_id = ? ORDER BY incident_date DESC');
    $stmt->execute([$assetId]);
    return $stmt->fetchAll();
}

function core_list_personnel(): array {
    return core_db()->query('SELECT id, name, role FROM personnel ORDER BY name')->fetchAll();
}

function core_list_compliance_rules(?string $appliesToType = null): array {
    if ($appliesToType) {
        $stmt = core_db()->prepare('SELECT * FROM compliance_rules WHERE applies_to_type = ?');
        $stmt->execute([$appliesToType]);
        return $stmt->fetchAll();
    }
    return core_db()->query('SELECT * FROM compliance_rules ORDER BY applies_to_type, regulation')->fetchAll();
}



class FastApiException extends RuntimeException {}

/**
 * Calls the FastAPI layer. $method: GET/POST/PUT. $body: array, JSON-encoded automatically.
 * Long timeout (65s) on purpose — Render's free tier sleeps after 15 minutes
 * idle and takes 30-60s to wake on the next request. A short timeout here
 * would misreport a cold start as a real failure.
 */
function call_fastapi(string $method, string $path, array $query = [], ?array $body = null): array {
    $url = rtrim(env('FASTAPI_BASE_URL'), '/') . '/' . ltrim($path, '/');
    if ($query) $url .= '?' . http_build_query($query);

    $ch = curl_init($url);
    $headers = ['X-API-Key: ' . env('API_KEY')];
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_TIMEOUT => 65,
        CURLOPT_CONNECTTIMEOUT => 15,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_USERAGENT => 'PlantBrainUI/1.0 (+server-to-server)',
    ];
    if ($body !== null) {
        $headers[] = 'Content-Type: application/json';
        $opts[CURLOPT_POSTFIELDS] = json_encode($body);
    }
    $opts[CURLOPT_HTTPHEADER] = $headers;
    curl_setopt_array($ch, $opts);

    $response = curl_exec($ch);
    if ($response === false) {
        $error = curl_error($ch);
        curl_close($ch);
        throw new FastApiException("Could not reach the AI service: {$error}");
    }
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $decoded = json_decode($response, true);
    if ($decoded === null && $response !== 'null') {
        // Non-JSON body — a WAF page, an HTML error page, a redirect that
        // wasn't followed, etc. Surface something debuggable instead of
        // silently treating it as an empty array.
        throw new FastApiException(
            "AI service returned an unexpected response (status {$status}): " . substr($response, 0, 200)
        );
    }
    $decoded = $decoded ?? [];

    if ($status >= 400) {
        throw new FastApiException($decoded['error'] ?? "AI service returned HTTP {$status}");
    }
    return $decoded;
}

function current_user(): ?array {
    return $_SESSION['user'] ?? null;
}

function require_login(): void {
    if (current_user() === null) {
        header('Location: /login.php');
        exit;
    }
}

// ---------------------------------------------------------------------
// HR hierarchy — separate from the plant `role` column entirely. Rank is
// purely numeric so "can X manage Y" is just an integer comparison.
// ---------------------------------------------------------------------
const HR_RANK = [
    'employee' => 0,
    'intern_hr' => 1,
    'jr_hr' => 2, 'jr_manager' => 2,
    'sr_hr' => 3, 'sr_manager' => 3,
    'c_suite' => 4,
    'admin' => 5,
];

function hr_rank(string $hrRole): int {
    return HR_RANK[$hrRole] ?? 0;
}

function is_hr_or_manager(string $hrRole): bool {
    return in_array($hrRole, ['intern_hr', 'jr_hr', 'sr_hr', 'jr_manager', 'sr_manager'], true);
}

/** True if $actor outranks $targetHrRole strictly — used to gate edit/delete
 * and onboarding-code generation, never allows editing same-or-higher rank. */
function outranks(array $actor, string $targetHrRole): bool {
    return hr_rank($actor['hr_role']) > hr_rank($targetHrRole);
}

function require_hr_rank(int $minRank): void {
    $user = current_user();
    if ($user === null || hr_rank($user['hr_role']) < $minRank) {
        http_response_code(403);
        require __DIR__ . '/includes/header.php';
        echo '<div class="alert alert-error">You do not have permission to view this page.</div>';
        require __DIR__ . '/includes/footer.php';
        exit;
    }
}

/** Which hr_roles the current user is allowed to onboard via a reference
 * code. Admin doesn't use this path at all (see admin_users.php). */
const HR_TRACK = ['intern_hr', 'jr_hr', 'sr_hr'];
const MANAGER_TRACK = ['jr_manager', 'sr_manager'];

/** Roles the actor is allowed to onboard: always 'employee' for any HR/
 * manager level and above, plus any strictly-lower rank within their own
 * track (HR track stays in HR track, Manager track stays in Manager
 * track) so a Sr HR can't onboard a Jr Manager, for example. C-suite is
 * the one exception — it can onboard anywhere below itself in both tracks. */
function onboardable_roles(array $actor): array {
    $rank = hr_rank($actor['hr_role']);

    if ($actor['hr_role'] === 'c_suite') {
        return ['employee', 'intern_hr', 'jr_hr', 'sr_hr', 'jr_manager', 'sr_manager'];
    }

    if (!is_hr_or_manager($actor['hr_role'])) {
        return [];
    }

    $track = in_array($actor['hr_role'], HR_TRACK, true) ? HR_TRACK : MANAGER_TRACK;
    $lowerInTrack = array_filter($track, fn($r) => hr_rank($r) < $rank);

    return array_values(array_unique(array_merge(['employee'], $lowerInTrack)));
}

function generate_reference_code(): string {
    return strtoupper(bin2hex(random_bytes(6))); // 12 hex chars
}

/** Best-effort activity logging — wrapped so a logging failure can never
 * break the actual page (same lesson learned from the DB API's audit log
 * earlier in this project). */
function log_activity(string $action, ?string $targetType = null, ?string $targetId = null, ?string $details = null): void {
    $user = current_user();
    if ($user === null) return;
    try {
        db()->prepare('INSERT INTO activity_log (user_id, action, target_type, target_id, details) VALUES (?, ?, ?, ?, ?)')
            ->execute([$user['id'], $action, $targetType, $targetId, $details]);
    } catch (Throwable $ex) {
        error_log('Activity log failed (non-fatal): ' . $ex->getMessage());
    }
}

function e(?string $value): string {
    return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
}

/** Consistent error banner across every page, with a cold-start hint since
 * Render's free tier can take 30-60s to wake up after being idle. */
function error_banner(Throwable $ex): string {
    $msg = e($ex->getMessage());
    $hint = '';
    if ($ex instanceof FastApiException && (str_contains($ex->getMessage(), 'Could not reach') || str_contains($ex->getMessage(), 'timed out'))) {
        $hint = '<br><small>If the AI service has been idle for a while, it can take 30-60 seconds to wake up on the free tier — try again in a moment.</small>';
    }
    return "<div class=\"alert alert-error\">{$msg}{$hint}</div>";
}
