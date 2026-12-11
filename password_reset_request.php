<?php
$pageTitle = 'Reset Password';
require_once 'includes/header.php';

$resetLink = '';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
    $error = 'Invalid security token.';
  } else {
    $email = trim($_POST['email'] ?? '');
    $stmt = $pdo->prepare("SELECT id FROM users WHERE email=?");
    $stmt->execute([$email]);
    $user = $stmt->fetch();
    if ($user) {
      $token = bin2hex(random_bytes(32));
      $tokenHash = hash('sha256', $token);
      $expires = date('Y-m-d H:i:s', strtotime('+1 hour'));
      $pdo->prepare("DELETE FROM password_resets WHERE user_id=?")->execute([$user['id']]);
      $pdo->prepare("INSERT INTO password_resets (user_id, token_hash, expires_at) VALUES (?,?,?)")
        ->execute([$user['id'], $tokenHash, $expires]);
      $resetLink = 'reset_password.php?token=' . rawurlencode($token);
    } else {
      $error = 'Account does not exist.';
    }
  }
}
?>
<div class="page-shell password-reset-page">
  <section class="password-reset-card">
    <span class="password-reset-icon"><i class="fa-solid fa-key" aria-hidden="true"></i></span>
    <div class="page-intro">
      <span class="eyebrow">Account recovery</span>
      <h1>Reset password</h1>
      <p>Enter your email and we’ll prepare a secure link to reset your password.</p>
    </div>
    <?php if ($error): ?>
      <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
    <?php endif; ?>
    <?php if ($resetLink): ?>
      <section class="reset-link-panel" aria-live="polite">
        <div class="reset-link-heading">
          <span class="reset-link-icon"><i class="fa-solid fa-circle-check" aria-hidden="true"></i></span>
          <div>
            <h2>Reset link ready</h2>
            <p>This demo link is single-use and expires in one hour.</p>
          </div>
        </div>
        <span class="reset-link-label">Your reset link</span>
        <a class="reset-link-url" href="<?php echo htmlspecialchars($resetLink, ENT_QUOTES); ?>"><?php echo htmlspecialchars($resetLink); ?></a>
        <a class="btn btn-primary btn-block" href="<?php echo htmlspecialchars($resetLink, ENT_QUOTES); ?>">Continue to set new password</a>
      </section>
    <?php endif; ?>
    <?php if (!$resetLink): ?>
      <form method="post" class="password-reset-form">
        <?php echo csrfField(); ?>
        <div class="form-group">
          <label class="form-label" for="email">Email address</label>
          <input type="email" id="email" name="email" class="form-control" required>
        </div>
        <button type="submit" class="btn btn-primary btn-block">Generate reset link</button>
      </form>
    <?php endif; ?>
    <a class="password-reset-back" href="login.php"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Back to sign in</a>
  </section>
</div>
<?php require_once 'includes/footer.php'; ?>
