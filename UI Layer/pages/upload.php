<?php
$pageTitle = 'Upload document';
$active = 'upload';
require __DIR__ . '/../includes/header.php';

$error = null;
$result = null;

try {
    $assets = call_fastapi('GET', '/api/assets')['assets'] ?? [];
} catch (Throwable $ex) {
    $assets = [];
    $error = $ex->getMessage();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $assetId = $_POST['asset_id'] ?? '';
    $title = trim($_POST['title'] ?? '');

    if (empty($_FILES['document']['tmp_name']) || $_FILES['document']['error'] !== UPLOAD_ERR_OK) {
        $error = 'Please choose a file to upload.';
    } elseif ($assetId === '' || $title === '') {
        $error = 'Asset and title are required.';
    } else {
        $url = rtrim(env('FASTAPI_BASE_URL'), '/') . '/api/ingestion/upload';
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => ['X-API-Key: ' . env('API_KEY')],
            CURLOPT_POSTFIELDS => [
                'asset_id' => $assetId,
                'title' => $title,
                'file' => new CURLFile($_FILES['document']['tmp_name'], $_FILES['document']['type'], $_FILES['document']['name']),
            ],
            CURLOPT_TIMEOUT => 120, // OCR + embedding can be slow, especially on a cold instance
            CURLOPT_CONNECTTIMEOUT => 15,
        ]);
        $response = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $decoded = json_decode((string) $response, true);
        if ($response === false || $decoded === null) {
            $error = 'Upload failed: no valid response from the AI service.';
        } elseif ($status >= 400) {
            $error = $decoded['error'] ?? "Upload failed (HTTP {$status}).";
        } else {
            $result = $decoded;
            log_activity('uploaded_document', 'document', $result['document_id'] ?? null, "Asset: {$assetId}, title: {$title}");
        }
    }
}
?>
<h1>Upload document</h1>
<p class="text-muted">PDF, scanned PDF (auto-OCR), or image. The document is classified, parameters are extracted, and it's indexed for the AI chat automatically.</p>

<?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>

<?php if ($result): ?>
  <div class="alert alert-success">
    Ingested as <strong><?= e($result['classification']) ?></strong>, <?= (int) $result['chunks_indexed'] ?> chunk(s) indexed for search.
    <?php if (!empty($result['extracted_parameters'])): ?><br>Extracted parameters: <?= e(json_encode($result['extracted_parameters'])) ?><?php endif; ?>
    <?php if (!empty($result['regulatory_references_found'])): ?><br>Regulatory references found: <?= e(implode(', ', $result['regulatory_references_found'])) ?><?php endif; ?>
    <?php if (!empty($result['locations_found'])): ?><br>Locations found: <?= e(implode(', ', $result['locations_found'])) ?><?php endif; ?>
  </div>
<?php endif; ?>

<div class="card">
<div class="card-body">
  <form method="POST" action="/pages/upload.php" enctype="multipart/form-data">
    <div class="form-group">
      <label>Asset</label>
      <select name="asset_id" required>
        <option value="">Select an asset</option>
        <?php foreach ($assets as $a): ?>
          <option value="<?= e($a['id']) ?>" <?= ($_GET['asset_id'] ?? '') === $a['id'] ? 'selected' : '' ?>><?= e($a['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="form-group"><label>Document title</label><input type="text" name="title" required maxlength="255"></div>
    <div class="form-group"><label>File (PDF, PNG, JPG)</label><input type="file" name="document" accept=".pdf,.png,.jpg,.jpeg" required></div>
    <button type="submit" class="btn">Upload &amp; ingest</button>
  </form>
</div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
