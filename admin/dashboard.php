<?php
$pageTitle = 'Overview';
$active = 'dashboard';
require_once 'header.php';
markLateOrders($pdo);

$totalOrders = (int)$pdo->query("SELECT COUNT(*) FROM orders")->fetchColumn();
$totalRevenue = (float)$pdo->query("SELECT COALESCE(SUM(total),0) FROM orders WHERE status <> 'cancelled'")->fetchColumn();
$totalCustomers = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='customer'")->fetchColumn();
$totalBouquets = (int)$pdo->query("SELECT COUNT(*) FROM bouquets WHERE status='active'")->fetchColumn();
$pickupToday = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE status <> 'cancelled' AND pickup_date=CURDATE()")->fetchColumn();

$stmt = $pdo->query("SELECT o.*, u.full_name,
    (SELECT b.name FROM order_items oi JOIN bouquets b ON b.id=oi.bouquet_id WHERE oi.order_id=o.id ORDER BY oi.id LIMIT 1) AS bouquet_name
  FROM orders o JOIN users u ON o.user_id=u.id
  WHERE o.status <> 'cancelled'
  ORDER BY o.created_at DESC, o.id DESC LIMIT 6");
$recentOrders = $stmt->fetchAll();

$statusLabels = [
  'pending' => 'Pending',
  'arranging' => 'Arranging',
  'ready' => 'Ready for Pickup',
  'complete' => 'Order Complete',
  'late' => 'Late Pickup',
];
?>

<div class="admin-page-head dashboard-page-head">
  <div class="admin-title-block">
    <span class="eyebrow">A thoughtful shop, at a glance</span>
    <h1>Shop overview</h1>
    <p class="desc">Keep an eye on today's orders, your catalog, and the customers you bloom for.</p>
  </div>
  <div class="admin-date"><?php echo date('l, j F Y'); ?></div>
</div>

<div class="admin-container dashboard-container">
  <div class="dashboard-stats-grid">
    <section class="dashboard-stat">
      <div class="dashboard-stat-heading"><span>Total orders</span><span class="dashboard-stat-icon"><i class="fa-solid fa-box-open" aria-hidden="true"></i></span></div>
      <strong class="dashboard-stat-value"><?php echo $totalOrders; ?></strong>
      <span class="dashboard-stat-caption">All recorded orders</span>
    </section>
    <section class="dashboard-stat">
      <div class="dashboard-stat-heading"><span>Total revenue</span><span class="dashboard-stat-icon"><i class="fa-solid fa-coins" aria-hidden="true"></i></span></div>
      <strong class="dashboard-stat-value">₱<?php echo number_format($totalRevenue); ?></strong>
      <span class="dashboard-stat-caption">Excluding cancelled orders</span>
    </section>
    <section class="dashboard-stat">
      <div class="dashboard-stat-heading"><span>Pickup today</span><span class="dashboard-stat-icon"><i class="fa-solid fa-calendar-day" aria-hidden="true"></i></span></div>
      <strong class="dashboard-stat-value"><?php echo $pickupToday; ?></strong>
      <span class="dashboard-stat-caption">Scheduled for collection</span>
    </section>
    <section class="dashboard-stat">
      <div class="dashboard-stat-heading"><span>Available bouquets</span><span class="dashboard-stat-icon"><i class="fa-solid fa-seedling" aria-hidden="true"></i></span></div>
      <strong class="dashboard-stat-value"><?php echo $totalBouquets; ?></strong>
      <span class="dashboard-stat-caption">Active in your catalog</span>
    </section>
  </div>

  <div class="dashboard-layout">
    <section class="orders-panel dashboard-orders">
      <div class="dashboard-panel-head">
        <h2>Recent orders</h2>
        <a href="orders.php" class="btn-edit">View all orders</a>
      </div>
      <div class="table-wrap">
        <table class="data-table orders-table">
          <thead>
            <tr>
              <th>Order ID</th>
              <th>Customer</th>
              <th>Bouquet</th>
              <th>Amount</th>
              <th>Fulfillment</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($recentOrders as $o): ?>
            <?php
              $fulfillClass = isset($statusLabels[$o['fulfillment_status']]) ? $o['fulfillment_status'] : 'pending';
              $fulfillLabel = $statusLabels[$fulfillClass];
            ?>
            <tr onclick="window.location.href='orders.php?selected=<?php echo (int)$o['id']; ?>'">
              <td><a class="order-id" href="orders.php?selected=<?php echo (int)$o['id']; ?>">#<?php echo htmlspecialchars($o['order_number']); ?></a></td>
              <td>
                <span class="cell-strong"><?php echo htmlspecialchars($o['full_name']); ?></span>
                <div class="cell-muted"><?php echo date('j M, g:i a', strtotime($o['created_at'])); ?></div>
              </td>
              <td class="cell-strong"><?php echo htmlspecialchars($o['bouquet_name'] ?? '—'); ?></td>
              <td class="order-amount">₱<?php echo number_format((float)$o['total']); ?></td>
              <td><span class="status-badge <?php echo htmlspecialchars($fulfillClass); ?>"><?php echo $fulfillLabel; ?></span></td>
            </tr>
            <?php endforeach; ?>
            <?php if (empty($recentOrders)): ?>
              <tr><td colspan="5" class="table-empty">No orders yet.</td></tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </section>

  </div>
</div>

<?php require_once 'footer.php'; ?>
