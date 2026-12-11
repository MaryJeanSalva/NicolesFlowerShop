<?php
require_once __DIR__ . '/../config.php';
$pageTitle = isset($pageTitle) ? $pageTitle : SITE_NAME;
$flashError = getFlash('error');
$flashSuccess = getFlash('success');
$cartCount = isset($_SESSION['cart']) ? array_sum(array_column($_SESSION['cart'], 'quantity')) : 0;
$isOwner = !empty($_SESSION['user_role']) && $_SESSION['user_role'] === 'owner';
$currentPage = basename($_SERVER['PHP_SELF']);
$accountHref = isLoggedIn() ? ($isOwner ? 'admin/analytics.php' : 'profile.php') : 'login.php';
$messageLabel = isLoggedIn() ? 'Messages' : 'Inbox';
if (isLoggedIn() && !$isOwner) {
  $messageStmt = $pdo->prepare("SELECT COUNT(*) FROM messages WHERE user_id=? AND sender='owner' AND is_read=0");
  $messageStmt->execute([$_SESSION['user_id']]);
  $messageLabel .= ' (' . (int)$messageStmt->fetchColumn() . ')';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?php echo htmlspecialchars($pageTitle); ?> | <?php echo SITE_NAME; ?></title>
  <script>
    try {
      var savedTheme = localStorage.getItem('nicole-theme');
      if (savedTheme === 'light' || savedTheme === 'dark') {
        document.documentElement.dataset.theme = savedTheme;
      }
    } catch (error) {
      console.error('Unable to read the saved color theme.', error);
    }
  </script>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Playfair+Display:ital,wght@0,400;0,500;0,600;0,700;1,400;1,500&display=swap" rel="stylesheet">
  <link href="assets/css/style.css" rel="stylesheet">
</head>
<body class="site-body">
<a href="#main-content" class="skip-link">Skip to content</a>

<header class="site-header">
  <div class="header-inner">
    <div class="header-left"></div>

    <a class="wordmark" href="index.php" aria-label="<?php echo htmlspecialchars(SITE_NAME); ?> home">
      <span class="line-1">Nicole's</span>
      <span class="line-2">Flowers &amp; Greens</span>
    </a>

    <div class="header-icons">
      <button type="button" class="header-icon header-icon-labeled theme-toggle" data-theme-toggle aria-label="Switch to light mode" title="Switch to light mode" aria-pressed="false">
        <i class="fa-solid fa-sun" aria-hidden="true"></i>
        <span class="header-icon-label">Theme</span>
      </button>
      <a class="header-icon header-icon-labeled header-message-link" href="<?php echo isLoggedIn() ? 'messages.php' : 'contact.php'; ?>" aria-label="<?php echo htmlspecialchars($messageLabel); ?>">
        <i class="fa-regular fa-envelope" aria-hidden="true"></i>
        <span class="header-icon-label"><?php echo htmlspecialchars($messageLabel); ?></span>
      </a>
      <a class="header-icon header-icon-labeled" href="<?php echo $accountHref; ?>" aria-label="Account">
        <span class="account-orb"><i class="fa-regular fa-user"></i></span>
        <span class="header-icon-label">Account</span>
      </a>
    </div>
  </div>

<?php if (isLoggedIn() && !$isOwner): ?>
<nav class="customer-icon-nav" aria-label="Store shortcuts">
  <div class="customer-icon-nav-inner">
    <a class="customer-nav-item <?php echo $currentPage === 'products.php' ? 'active' : ''; ?>" href="products.php" aria-label="Browse bouquets">
      <i class="fa-solid fa-spa" aria-hidden="true"></i>
      <span>Bouquets</span>
    </a>
    <a class="customer-nav-item <?php echo $currentPage === 'orders.php' ? 'active' : ''; ?>" href="orders.php" aria-label="My orders">
      <i class="fa-solid fa-box-open" aria-hidden="true"></i>
      <span>Orders</span>
    </a>
    <a class="customer-nav-item <?php echo $currentPage === 'cart.php' ? 'active' : ''; ?>" href="cart.php" aria-label="Cart">
      <i class="fa-solid fa-bag-shopping" aria-hidden="true"></i>
      <span>Cart (<?php echo (int)$cartCount; ?>)</span>
    </a>
  </div>
</nav>
<?php endif; ?>
</header>

<?php if ($flashError): ?>
<div class="page-shell" style="padding-top:18px;">
  <div class="alert alert-error"><?php echo htmlspecialchars($flashError); ?></div>
</div>
<?php endif; ?>
<?php if ($flashSuccess): ?>
<div class="page-shell" style="padding-top:18px;">
  <div class="alert alert-success"><?php echo htmlspecialchars($flashSuccess); ?></div>
</div>
<?php endif; ?>

<main id="main-content">
