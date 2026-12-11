<?php
$pageTitle = 'My Orders';
require_once 'config.php';
requireLogin();
markLateOrders($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
    setFlash('error', 'Your security token expired. Please reload and try again.');
  } elseif (($_POST['action'] ?? '') !== 'cancel_order') {
    setFlash('error', 'Invalid order action.');
  } else {
    $orderId = (int)($_POST['order_id'] ?? 0);
    $stmt = $pdo->prepare("SELECT order_number, status, fulfillment_status FROM orders WHERE id=? AND user_id=?");
    $stmt->execute([$orderId, $_SESSION['user_id']]);
    $orderToCancel = $stmt->fetch();

    if (!$orderToCancel) {
      setFlash('error', 'Order not found.');
    } elseif (
      $orderToCancel['status'] === 'cancelled'
      || $orderToCancel['status'] === 'completed'
      || $orderToCancel['fulfillment_status'] === 'complete'
    ) {
      setFlash('error', 'Only orders that are not complete or already cancelled can be cancelled.');
    } else {
      try {
        $stmt = $pdo->prepare("UPDATE orders SET status='cancelled' WHERE id=? AND user_id=? AND COALESCE(status, '') NOT IN ('cancelled', 'completed') AND COALESCE(fulfillment_status, '') <> 'complete'");
        $stmt->execute([$orderId, $_SESSION['user_id']]);
        if ($stmt->rowCount() === 1) {
          setFlash('success', 'Order #' . $orderToCancel['order_number'] . ' has been cancelled.');
        } else {
          setFlash('error', 'The order status changed and it could not be cancelled. Please refresh and try again.');
        }
      } catch (PDOException $e) {
        error_log('Unable to cancel order #' . $orderId . ': ' . $e->getMessage());
        setFlash('error', 'The order could not be cancelled. Please try again.');
      }
    }
  }
  redirect('orders.php');
}

$stmt = $pdo->prepare("SELECT o.*,
    (SELECT b.name FROM order_items oi JOIN bouquets b ON b.id=oi.bouquet_id WHERE oi.order_id=o.id ORDER BY oi.id LIMIT 1) AS bouquet_name,
    (SELECT COALESCE(SUM(oi.quantity),0) FROM order_items oi WHERE oi.order_id=o.id) AS bouquet_qty
  FROM orders o
  WHERE o.user_id=?
  ORDER BY o.created_at DESC, o.id DESC");
$stmt->execute([$_SESSION['user_id']]);
$orders = $stmt->fetchAll();

$statusLabels = [
  'pending' => 'Pending',
  'arranging' => 'Arranging',
  'ready' => 'Ready for pickup',
  'complete' => 'Order complete',
  'late' => 'Late pickup',
  'cancelled' => 'Cancelled',
];
?>

<?php require_once 'includes/header.php'; ?>
<div class="page-shell">
  <div class="page-intro">
    <span class="eyebrow">Your flowers, remembered</span>
    <h1>My orders</h1>
    <p>Every thoughtful gesture in one place. Revisit a receipt, check your pickup schedule, or message us about a bouquet.</p>
  </div>

  <?php if (empty($orders)): ?>
    <div class="cart-empty">
      <i class="fa-solid fa-box-open"></i>
      <h2>No orders yet</h2>
      <a href="products.php" class="btn btn-primary">Shop fresh flowers</a>
    </div>
  <?php else: ?>
    <div class="order-history">
      <?php foreach ($orders as $order): ?>
      <?php
        $fulfillment = $order['status'] === 'cancelled' ? 'cancelled' : ($order['fulfillment_status'] ?? 'pending');
        $fulfillment = isset($statusLabels[$fulfillment]) ? $fulfillment : 'pending';
        $canCancel = $order['status'] !== 'cancelled'
          && $order['status'] !== 'completed'
          && $fulfillment !== 'complete';
      ?>
      <article class="order-history-card">
        <div class="order-history-main">
          <div class="order-history-kicker">
            <span>Order #<?php echo htmlspecialchars($order['order_number']); ?></span>
            <span><?php echo date('j M Y', strtotime($order['created_at'])); ?></span>
          </div>
          <h2><?php echo htmlspecialchars($order['bouquet_name'] ?? 'Your bouquet'); ?></h2>
          <p class="order-history-meta">
            <?php echo (int)$order['bouquet_qty']; ?> bouquet<?php echo (int)$order['bouquet_qty'] === 1 ? '' : 's'; ?>
            <?php if (!empty($order['pickup_date'])): ?>
              · Pickup <?php echo date('j M', strtotime($order['pickup_date'])); ?> · <?php echo htmlspecialchars($order['pickup_time']); ?>
            <?php endif; ?>
          </p>
          <div class="order-history-badges">
            <span class="status-pill <?php echo $order['payment_status'] === 'paid' ? 'paid' : 'pending'; ?>"><?php echo $order['payment_status'] === 'paid' ? 'Paid' : 'Payment pending'; ?></span>
            <span class="status-pill <?php echo $fulfillment; ?>"><?php echo $statusLabels[$fulfillment]; ?></span>
          </div>
        </div>

        <div class="order-history-side">
          <span class="order-history-label">Order total</span>
          <strong>₱<?php echo number_format((float)$order['total']); ?></strong>
          <a href="order_complete.php?id=<?php echo (int)$order['id']; ?>" class="btn btn-outline-green btn-sm">View receipt <i class="fa-solid fa-arrow-right"></i></a>
          <?php if ($canCancel): ?>
            <form method="post" class="order-cancel-form" onsubmit="return confirm('Cancel this order? Paid orders are not refunded');">
              <?php echo csrfField(); ?>
              <input type="hidden" name="action" value="cancel_order">
              <input type="hidden" name="order_id" value="<?php echo (int)$order['id']; ?>">
              <button type="submit" class="btn btn-danger btn-sm">Cancel order</button>
            </form>
          <?php endif; ?>
        </div>
      </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>

<?php require_once 'includes/footer.php'; ?>
