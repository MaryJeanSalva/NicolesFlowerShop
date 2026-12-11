<?php
$pageTitle = 'Set New Password';
require_once 'includes/header.php';

$token = trim((string)($_GET['token'] ?? $_POST['token'] ?? ''));
$error = '';
$valid = false;
$reset = null;
if ($token !== '') {
  $tokenHash = hash('sha256', $token);
  $stmt = $pdo->prepare("SELECT id, user_id FROM password_resets WHERE token_hash=? AND used=0 AND expires_at > NOW()");
  $stmt->execute([$tokenHash]);
  $reset = $stmt->fetch();
  if ($reset) { $valid = true; }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $valid) {
  if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
    $error = 'Invalid security token.';
  } else {
    $password = $_POST['password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';
    if (strlen($password) < 6) {
      $error = 'Password must be at least 6 characters.';
    } elseif ($password !== $confirm) {
      $error = 'Passwords do not match.';
    } else {
      try {
        $pdo->beginTransaction();
        $currentPassword = $pdo->prepare("SELECT password FROM users WHERE id=? FOR UPDATE");
        $currentPassword->execute([$reset['user_id']]);
        $currentPasswordHash = $currentPassword->fetchColumn();
        if (!is_string($currentPasswordHash) || $currentPasswordHash === '') {
          $pdo->rollBack();
          $error = 'Unable to verify your current password. Please try again.';
        } elseif (password_verify($password, $currentPasswordHash)) {
          $pdo->rollBack();
          $error = 'The new password must be different from your current password.';
        } else {
          $hash = password_hash($password, PASSWORD_DEFAULT);
          $consume = $pdo->prepare("UPDATE password_resets SET used=1 WHERE id=? AND used=0 AND expires_at > NOW()");
          $consume->execute([$reset['id']]);
          if ($consume->rowCount() !== 1) {
            $pdo->rollBack();
            $valid = false;
            $error = 'This reset link is invalid or expired.';
          } else {
            $pdo->prepare("UPDATE users SET password=? WHERE id=?")->execute([$hash, $reset['user_id']]);
            $pdo->commit();
            setFlash('success', 'Password updated. Please log in.');
            redirect('login.php');
          }
        }
      } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
          $pdo->rollBack();
        }
        error_log('Unable to reset account password: ' . $e->getMessage());
        $error = 'Unable to update your password. Please try again.';
      }
    }
  }
}
?>
<div class="page-shell password-reset-page">
  <section class="password-reset-card">
    <span class="password-reset-icon"><i class="fa-solid fa-lock" aria-hidden="true"></i></span>
    <div class="page-intro">
      <span class="eyebrow">Account recovery</span>
      <h1>Set new password</h1>
      <p>Choose a new password to secure your account.</p>
    </div>
    <?php if ($error && $valid): ?>
      <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
    <?php endif; ?>
    <?php if (!$valid): ?>
      <div class="alert alert-error"><?php echo htmlspecialchars($error ?: 'This reset link is invalid or expired.'); ?></div>
    <?php else: ?>
      <form method="post" class="password-reset-form">
        <?php echo csrfField(); ?>
        <input type="hidden" name="token" value="<?php echo htmlspecialchars($token, ENT_QUOTES); ?>">
        <div class="form-group">
          <label class="form-label" for="password">New password</label>
          <input type="password" id="password" name="password" class="form-control" required>
        </div>
        <div class="form-group">
          <label class="form-label" for="confirm_password">Confirm password</label>
          <input type="password" id="confirm_password" name="confirm_password" class="form-control" required>
        </div>
        <button type="submit" class="btn btn-primary btn-block">Update password</button>
      </form>
    <?php endif; ?>
    <a class="password-reset-back" href="login.php"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Back to sign in</a>
  </section>
</div>
<?php require_once 'includes/footer.php'; ?>
