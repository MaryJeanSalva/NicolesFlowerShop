<?php
$pageTitle = 'Customer Orders';
$active = 'orders';
require_once __DIR__ . '/../config.php';
requireOwner();

$tab = $_GET['tab'] ?? 'all';
$q = trim($_GET['q'] ?? '');
$dateFilter = trim($_GET['date'] ?? '');
$validTabs = ['all', 'pending', 'arranging', 'ready', 'complete', 'late', 'cancelled'];
if (!in_array($tab, $validTabs, true)) {
  $tab = 'all';
}

$preserveQuery = function (array $overrides = []) use ($tab, $q, $dateFilter): string {
  $query = array_filter([
    'tab' => $tab,
    'q' => $q,
    'date' => $dateFilter,
  ], fn($v) => $v !== '' && $v !== 'all');
  foreach ($overrides as $key => $value) {
    if ($value === null || $value === '' || $value === 'all') {
      unset($query[$key]);
    } else {
      $query[$key] = $value;
    }
  }
  return 'orders.php' . ($query ? '?' . http_build_query($query) : '');
};

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verifyCsrf($_POST['csrf_token'] ?? '')) {
  $id = (int)($_POST['id'] ?? 0);
  $action = $_POST['action'] ?? '';

  if ($id && $action === 'customization') {
    $customization = max(0, (float)($_POST['customization'] ?? 0));
    $stmt = $pdo->prepare("SELECT subtotal, status FROM orders WHERE id=?");
    $stmt->execute([$id]);
    $orderToUpdate = $stmt->fetch();
    if (!$orderToUpdate) {
      setFlash('error', 'Order not found.');
    } elseif ($orderToUpdate['status'] === 'cancelled') {
      setFlash('error', 'Cancelled orders cannot be edited until they are restored.');
    } else {
      $orderSubtotal = (float)$orderToUpdate['subtotal'];
      $pdo->prepare("UPDATE orders SET customization=?, total=? WHERE id=?")
        ->execute([$customization, $orderSubtotal + $customization, $id]);
      setFlash('success', 'Customization price saved.');
    }
  } elseif ($id && $action === 'mark_paid') {
    $stmt = $pdo->prepare("SELECT user_id, order_number, status FROM orders WHERE id=?");
    $stmt->execute([$id]);
    $o = $stmt->fetch();
    if (!$o) {
      setFlash('error', 'Order not found.');
    } elseif ($o['status'] === 'cancelled') {
      setFlash('error', 'Cancelled orders cannot be updated until they are restored.');
    } else {
      $pdo->prepare("UPDATE orders SET payment_status='paid' WHERE id=?")->execute([$id]);
      createNotification($pdo, (int)$o['user_id'], 'Payment for order #' . $o['order_number'] . ' has been verified.', 'order_complete.php?id=' . $id);
      setFlash('success', 'Payment marked as paid.');
    }
  } elseif ($id && $action === 'status') {
    $newStatus = $_POST['fulfillment_status'] ?? 'pending';
    if (!in_array($newStatus, ['pending', 'arranging', 'ready', 'complete', 'late'], true)) {
      $newStatus = 'pending';
    }
    if (!empty($_POST['make_ready'])) {
      $newStatus = 'ready';
    }
    $stmt = $pdo->prepare("SELECT user_id, order_number, status FROM orders WHERE id=?");
    $stmt->execute([$id]);
    $o = $stmt->fetch();
    if (!$o) {
      setFlash('error', 'Order not found.');
    } elseif ($o['status'] === 'cancelled') {
      setFlash('error', 'Cancelled orders cannot be updated until they are restored.');
    } else {
      $legacy = $newStatus === 'complete' ? 'completed' : ($newStatus === 'pending' ? 'pending' : 'processing');
      $pdo->prepare("UPDATE orders SET fulfillment_status=?, status=? WHERE id=?")
        ->execute([$newStatus, $legacy, $id]);
      createNotification($pdo, (int)$o['user_id'], 'Your order #' . $o['order_number'] . ' is now ' . ucfirst($newStatus) . '.', 'order_complete.php?id=' . $id);
      setFlash('success', 'Order status updated.');
    }
  }
  redirect($preserveQuery(['selected' => $id ?: null]));
}

require_once 'header.php';
markLateOrders($pdo);

$counts = ['all' => 0, 'pending' => 0, 'arranging' => 0, 'ready' => 0, 'complete' => 0, 'late' => 0, 'cancelled' => 0];
foreach ($pdo->query("SELECT fulfillment_status, COUNT(*) AS n FROM orders WHERE status <> 'cancelled' GROUP BY fulfillment_status") as $row) {
  $counts[$row['fulfillment_status']] = (int)$row['n'];
  $counts['all'] += (int)$row['n'];
}
$counts['cancelled'] = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE status='cancelled'")->fetchColumn();
$counts['all'] += $counts['cancelled'];

$where = [];
$params = [];
if ($tab === 'cancelled') {
  $where[] = "o.status = 'cancelled'";
} elseif ($tab !== 'all') {
  $where[] = "o.status <> 'cancelled'";
  $where[] = "o.fulfillment_status = ?";
  $params[] = $tab;
}
if ($q !== '') {
  $where[] = "(o.order_number LIKE ? OR u.full_name LIKE ? OR EXISTS (
      SELECT 1 FROM order_items oi2 JOIN bouquets b2 ON b2.id=oi2.bouquet_id
      WHERE oi2.order_id=o.id AND b2.name LIKE ?))";
  $params[] = '%' . $q . '%';
  $params[] = '%' . $q . '%';
  $params[] = '%' . $q . '%';
}
if ($dateFilter !== '' && strtotime($dateFilter) !== false) {
  $where[] = "o.pickup_date = ?";
  $params[] = $dateFilter;
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$stmt = $pdo->prepare("SELECT o.*, u.full_name, u.email, u.phone,
    (SELECT b.name FROM order_items oi JOIN bouquets b ON b.id=oi.bouquet_id WHERE oi.order_id=o.id ORDER BY oi.id LIMIT 1) AS bouquet_name,
    (SELECT COALESCE(SUM(oi.quantity),0) FROM order_items oi WHERE oi.order_id=o.id) AS bouquet_qty
  FROM orders o JOIN users u ON o.user_id=u.id
  $whereSql
  ORDER BY o.created_at DESC, o.id DESC");
$stmt->execute($params);
$orders = $stmt->fetchAll();
$filteredTotal = array_sum(array_map(
  fn($o) => $o['status'] === 'cancelled' ? 0 : (float)$o['total'],
  $orders
));

$pickupToday = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE status <> 'cancelled' AND pickup_date=CURDATE()")->fetchColumn();
$awaiting = $counts['pending'] + $counts['arranging'];

$statusLabels = [
  'pending' => 'Pending',
  'arranging' => 'Arranging',
  'ready' => 'Ready for Pickup',
  'complete' => 'Order Complete',
  'late' => 'Late Pickup',
  'cancelled' => 'Cancelled',
];
?>

<div class="admin-page-head orders-page-head">
  <div class="admin-title-block">
    <span class="eyebrow">A thoughtful delivery, every time</span>
    <h1>Customer orders</h1>
    <p class="desc">From the first stem to their doorstep. Keep every order beautifully on track.</p>
  </div>
  <div class="admin-date"><?php echo date('l, j F Y'); ?></div>
</div>

<div class="admin-container orders-container">
  <div class="orders-stats-grid">
    <article class="analytics-stat">
      <span class="analytics-stat-label">Total orders</span>
      <strong class="analytics-stat-value"><?php echo $counts['all']; ?></strong>
    </article>
    <article class="analytics-stat">
      <span class="analytics-stat-label">Pickup today</span>
      <strong class="analytics-stat-value"><?php echo $pickupToday; ?></strong>
    </article>
    <article class="analytics-stat">
      <span class="analytics-stat-label">Awaiting fulfillment</span>
      <strong class="analytics-stat-value"><?php echo $awaiting; ?></strong>
    </article>
  </div>

  <div class="orders-layout">
    <section class="orders-panel">
      <div class="tabs-row">
        <?php foreach (['all' => 'All orders', 'pending' => 'Pending', 'arranging' => 'Arranging', 'ready' => 'Ready', 'complete' => 'Complete', 'cancelled' => 'Cancelled'] as $key => $label): ?>
          <a class="tab-link <?php echo $tab === $key ? 'active' : ''; ?>" href="<?php echo htmlspecialchars($preserveQuery(['tab' => $key === 'all' ? null : $key, 'selected' => null])); ?>">
            <?php echo $label; ?> <span class="count"><?php echo $counts[$key]; ?></span>
          </a>
        <?php endforeach; ?>
      </div>

      <form class="orders-filters" method="get" action="orders.php">
        <input type="hidden" name="tab" value="<?php echo htmlspecialchars($tab); ?>">
        <div class="admin-search">
          <i class="fa-solid fa-magnifying-glass"></i>
          <input type="search" name="q" placeholder="Search order ID, customer or bouquet" value="<?php echo htmlspecialchars($q); ?>">
        </div>
        <input type="date" name="date" class="form-control orders-date" value="<?php echo htmlspecialchars($dateFilter); ?>" aria-label="Filter by pickup date">
      </form>

      <div class="table-wrap">
        <table class="data-table orders-table">
          <thead>
            <tr>
              <th>Order ID</th>
              <th>Customer</th>
              <th>Bouquet</th>
              <th>Delivery date</th>
              <th>Amount</th>
              <th>Payment</th>
              <th>Fulfillment</th>
              <th><?php if ($tab === 'all'): ?>Actions<?php else: ?><span class="visually-hidden">Actions</span><?php endif; ?></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($orders as $o): ?>
            <?php
              $editUrl = 'order_edit.php?id=' . (int)$o['id'] . '&return=' . rawurlencode($preserveQuery());
              $pillClass = $o['payment_status'] === 'paid' ? 'paid' : 'pending';
              $fulfillClass = isset($statusLabels[$o['fulfillment_status']]) ? $o['fulfillment_status'] : 'pending';
              $fulfillLabel = $statusLabels[$fulfillClass];
            ?>
            <tr<?php echo $o['status'] === 'cancelled' ? '' : ' onclick="window.location.href=\'' . htmlspecialchars($editUrl, ENT_QUOTES) . '\'"'; ?>>
              <td>
                <?php if ($o['status'] === 'cancelled'): ?>
                  <span class="order-id">#<?php echo htmlspecialchars($o['order_number']); ?></span>
                <?php else: ?>
                  <a class="order-id" href="<?php echo htmlspecialchars($editUrl); ?>">#<?php echo htmlspecialchars($o['order_number']); ?></a>
                <?php endif; ?>
                <div class="cell-muted">Online order</div>
              </td>
              <td>
                <span class="cell-strong"><?php echo htmlspecialchars($o['full_name']); ?></span>
                <div class="cell-muted"><?php echo date('j M, g:i a', strtotime($o['created_at'])); ?></div>
              </td>
              <td>
                <span class="cell-strong"><?php echo htmlspecialchars($o['bouquet_name'] ?? '—'); ?></span>
                <div class="cell-muted"><?php echo (int)$o['bouquet_qty']; ?> bouquet<?php echo (int)$o['bouquet_qty'] === 1 ? '' : 's'; ?></div>
              </td>
              <td>
                <span class="cell-strong"><?php echo $o['pickup_date'] ? date('j M Y', strtotime($o['pickup_date'])) : '—'; ?></span>
                <div class="cell-muted"><?php echo htmlspecialchars($o['pickup_time'] ?? ''); ?></div>
              </td>
              <td><span class="order-amount">₱<?php echo number_format((float)$o['total']); ?></span></td>
              <td><span class="status-pill <?php echo $pillClass; ?>"><?php echo $o['payment_status'] === 'paid' ? 'Paid' : 'Pending'; ?></span></td>
              <td><span class="status-badge <?php echo $o['status'] === 'cancelled' ? 'cancelled' : htmlspecialchars($fulfillClass); ?>"><?php echo $o['status'] === 'cancelled' ? 'Cancelled' : $fulfillLabel; ?></span></td>
              <td class="order-row-actions" onclick="event.stopPropagation();">
                <?php if ($tab === 'all' && $o['status'] !== 'cancelled' && $o['fulfillment_status'] !== 'complete'): ?>
                  <a class="btn-edit" href="<?php echo htmlspecialchars($editUrl); ?>">Edit</a>
                <?php endif; ?>
              </td>
            </tr>
            <?php endforeach; ?>
            <?php if (empty($orders)): ?>
            <tr><td colspan="8" class="table-empty">No orders match these filters.</td></tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>

      <div class="sample-note">
        <span>Showing <?php echo count($orders); ?> order<?php echo count($orders) === 1 ? '' : 's'; ?></span>
        <span>Total order value <strong>₱<?php echo number_format($filteredTotal); ?></strong> · PHP</span>
      </div>
    </section>

  </div>
</div>

<?php require_once 'footer.php'; ?>
