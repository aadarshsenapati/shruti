<?php
$pageTitle = 'AI Chat';
$active = 'chat';
require __DIR__ . '/../includes/header.php';
$assetId = $_GET['asset_id'] ?? '';
?>
<h1>Expert knowledge copilot</h1>
<p class="text-muted">Answers are retrieval-only from ingested documents, with source citations and a confidence score. If there isn't enough evidence, it will say so instead of guessing.</p>
<?php if ($assetId): ?><p class="text-muted">Scoped to asset: <strong><?= e($assetId) ?></strong> — <a href="/pages/chat.php">clear scope</a></p><?php endif; ?>

<div class="card">
  <div id="chat-window" class="chat-window"></div>
  <div style="display:flex;gap:10px;">
    <input type="text" id="chat-input" placeholder="e.g. What is the lubrication interval for Pump P-101?">
    <button class="btn" id="chat-send">Send</button>
  </div>
</div>

<script>
const ASSET_ID = <?= json_encode($assetId ?: null) ?>;

function appendMessage(role, html) {
  const win = document.getElementById('chat-window');
  const div = document.createElement('div');
  div.className = 'chat-msg ' + role;
  div.innerHTML = html;
  win.appendChild(div);
  win.scrollTop = win.scrollHeight;
}

async function sendMessage() {
  const input = document.getElementById('chat-input');
  const question = input.value.trim();
  if (!question) return;
  appendMessage('user', question.replace(/</g, '&lt;'));
  input.value = '';
  appendMessage('bot', '<em>Thinking… (can take a while on a cold start)</em>');

  try {
    const resp = await fetch('/pages/ajax_chat.php', {
      method: 'POST',
      headers: {'Content-Type': 'application/json'},
      body: JSON.stringify({question, asset_id: ASSET_ID}),
    });
    const data = await resp.json();
    document.getElementById('chat-window').lastChild.remove();

    if (data.error) {
      appendMessage('bot', 'Error: ' + data.error.replace(/</g, '&lt;'));
      return;
    }

    let sourcesHtml = '';
    if (data.sources && data.sources.length) {
      sourcesHtml = '<div class="chat-sources">Sources: '
        + data.sources.map(s => s.document_title).join(', ') + ' — confidence: ' + data.confidence + '</div>';
    }
    appendMessage('bot', data.answer.replace(/</g, '&lt;') + sourcesHtml);
  } catch (err) {
    document.getElementById('chat-window').lastChild.remove();
    appendMessage('bot', 'Error: could not reach the server.');
  }
}

document.getElementById('chat-send').addEventListener('click', sendMessage);
document.getElementById('chat-input').addEventListener('keydown', (e) => { if (e.key === 'Enter') sendMessage(); });
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
