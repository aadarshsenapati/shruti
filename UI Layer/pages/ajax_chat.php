<?php
declare(strict_types=1);
require_once __DIR__ . '/../config.php';
require_login();

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed.']);
    exit;
}

$body = json_decode(file_get_contents('php://input'), true) ?? [];
$question = trim((string) ($body['question'] ?? ''));
$assetId = $body['asset_id'] ?? null;

if ($question === '') {
    http_response_code(422);
    echo json_encode(['error' => 'Question is required.']);
    exit;
}

try {
    $result = call_fastapi('POST', '/api/copilot/ask', [], ['question' => $question, 'asset_id' => $assetId]);
    log_activity('asked_copilot', $assetId ? 'asset' : null, $assetId, substr($question, 0, 200));
    echo json_encode($result);
} catch (Throwable $ex) {
    http_response_code(502);
    echo json_encode(['error' => $ex->getMessage()]);
}
