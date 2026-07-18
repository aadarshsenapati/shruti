<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';

if (current_user() !== null) {
    header('Location: pages/dashboard.php');
    exit;
}

$message = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = filter_var(trim($_POST['email'] ?? ''), FILTER_VALIDATE_EMAIL);

    // Always show the same message whether or not the email exists, so
    // this form can't be used to enumerate registered accounts.
    $message = 'If that email is registered, a reset link has been sent.';

    if ($email) {
        $stmt = db()->prepare('SELECT id, name FROM users WHERE email = ? AND is_active = 1');
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if ($user) {
            $rawToken = bin2hex(random_bytes(32));
            $tokenHash = hash('sha256', $rawToken);
            db()->prepare('INSERT INTO password_resets (user_id, token_hash, expires_at) VALUES (?, ?, NOW() + INTERVAL 30 MINUTE)')
                ->execute([$user['id'], $tokenHash]);

            $resetLink = rtrim(env('APP_BASE_URL'), '/') . '/reset_password.php?token=' . $rawToken;

            $ch = curl_init('https://cartify.aadarshsenapati.in/mail_api.php');

        $emailMessage = "Hello {$user['name']},\n\n";
        $emailMessage .= "You requested a password reset for your Plant Brain account.\n\n";
        $emailMessage .= "Click the link below to reset your password:\n\n";
        $emailMessage .= $resetLink . "\n\n";
        $emailMessage .= "This link will expire in 30 minutes.\n\n";
        $emailMessage .= "If you did not request this, please ignore this email.";
        
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => [
                'email' => $email,
                'subject' => 'Reset your Plant Brain password',
                'message' => $emailMessage
            ],
            CURLOPT_TIMEOUT => 20,
        ]);
        
        $response = curl_exec($ch);
        curl_close($ch);
            log_activity('requested_password_reset');
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Reset password — Plant Brain</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@500;600;700&family=IBM+Plex+Mono:wght@400;500;600&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/css/style.css"></head>
<body>
<div class="login-wrap">
  <div class="card">
  <div class="card-header"> <h2>Plant <span>Brain</span></h2> </div>
  <div class="card-body">
    <h2 style="padding: 5px 0 25px 0;">Reset your password</h2>
    <?php if ($message): ?><div class="alert alert-success"><?= e($message) ?></div><?php endif; ?>
    <form method="POST" action="forgot_password.php">
      <div class="form-group"><label>Email</label><input type="email" name="email" required autofocus></div>
      <button type="submit" class="btn">Send reset link</button>
    </form>
   
  </div>
  <div class="card-footer"> <p style="margin-top:14px;"><a href="login.php">Back to log in</a></p></div>
  </div>
</div>
</body></html>
