<?php
$pageTitle = 'Dashboard';
$active = 'analytics';
require_once 'header.php';
markLateOrders($pdo);

$totalRevenue = (float)$pdo->query("SELECT COALESCE(SUM(total),0) FROM orders WHERE status <> 'cancelled'")->fetchColumn();
$totalOrders = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE status <> 'cancelled'")->fetchColumn();
$avgOrder = $totalOrders > 0 ? $totalRevenue / $totalOrders : 0;
$pendingCount = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE status <> 'cancelled' AND fulfillment_status='pending'")->fetchColumn();
$completeCount = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE status <> 'cancelled' AND fulfillment_status='complete'")->fetchColumn();

// Revenue by payment method
$payRows = $pdo->query("SELECT payment_method, COALESCE(SUM(total),0) AS revenue, COUNT(*) AS cnt FROM orders WHERE status <> 'cancelled' GROUP BY payment_method")->fetchAll();

// Top bouquets
$topBouquets = $pdo->query("SELECT b.name, COALESCE(SUM(oi.quantity),0) AS qty, COALESCE(SUM(oi.quantity*oi.price),0) AS revenue
  FROM order_items oi JOIN bouquets b ON b.id=oi.bouquet_id JOIN orders o ON o.id=oi.order_id
  WHERE o.status <> 'cancelled' GROUP BY b.id, b.name ORDER BY qty DESC LIMIT 8")->fetchAll();

// Fulfillment distribution
$fulfillMap = ['pending' => 0, 'arranging' => 0, 'ready' => 0, 'complete' => 0, 'cancelled' => 0];
$fulfillRows = $pdo->query("SELECT
    CASE
      WHEN status='cancelled' THEN 'cancelled'
      WHEN status='completed' OR fulfillment_status='complete' THEN 'complete'
      WHEN fulfillment_status IN ('arranging','ready') THEN fulfillment_status
      ELSE 'pending'
    END AS normalized_status,
    COUNT(*) AS cnt
  FROM orders
  GROUP BY normalized_status")->fetchAll();
foreach ($fulfillRows as $r) {
  $fulfillMap[$r['normalized_status']] = (int)$r['cnt'];
}
$fulfillLabels = ['Pending', 'Arranging', 'Ready', 'Complete', 'Cancelled'];

// Daily orders last 14 days
$daily = $pdo->query("SELECT DATE(created_at) AS d, COUNT(*) AS cnt, COALESCE(SUM(total),0) AS rev FROM orders WHERE status <> 'cancelled' AND created_at >= DATE_SUB(CURDATE(), INTERVAL 13 DAY) GROUP BY DATE(created_at) ORDER BY d ASC")->fetchAll();
$labels = [];
$counts = [];
$revs = [];
for ($i = 13; $i >= 0; $i--) {
  $day = date('Y-m-d', strtotime("-$i days"));
  $labels[] = date('j M', strtotime($day));
  $found = false;
  foreach ($daily as $r) {
    if ($r['d'] === $day) { $counts[] = (int)$r['cnt']; $revs[] = (float)$r['rev']; $found = true; break; }
  }
  if (!$found) { $counts[] = 0; $revs[] = 0; }
}
?>
<div class="admin-page-head analytics-page-head">
  <div class="admin-title-block">
    <span class="eyebrow">Shop performance</span>
    <h1>Dashboard</h1>
    <p class="desc">Revenue, orders, and fulfillment insights.</p>
  </div>
  <div class="admin-date"><?php echo date('l, j F Y'); ?></div>
  <a href="analytics_export.php" class="btn btn-outline-green btn-sm" style="margin-left:12px;">Export CSV</a>
</div>

<div class="admin-container analytics-container">
  <div class="analytics-stats-grid">
    <article class="analytics-stat">
      <span class="analytics-stat-label">Total revenue</span>
      <strong class="analytics-stat-value">₱<?php echo number_format($totalRevenue); ?></strong>
    </article>
    <article class="analytics-stat">
      <span class="analytics-stat-label">Total orders</span>
      <strong class="analytics-stat-value"><?php echo $totalOrders; ?></strong>
    </article>
    <article class="analytics-stat">
      <span class="analytics-stat-label">Avg order value</span>
      <strong class="analytics-stat-value">₱<?php echo number_format($avgOrder); ?></strong>
    </article>
    <article class="analytics-stat">
      <span class="analytics-stat-label">Pending</span>
      <strong class="analytics-stat-value"><?php echo $pendingCount; ?></strong>
    </article>
    <article class="analytics-stat">
      <span class="analytics-stat-label">Completed</span>
      <strong class="analytics-stat-value"><?php echo $completeCount; ?></strong>
    </article>
  </div>

  <div class="analytics-chart-grid">
    <section class="admin-card analytics-card analytics-daily-card">
      <div class="analytics-card-heading">
        <h2>Orders &amp; revenue (last 14 days)</h2>
        <p>Daily order count and revenue</p>
      </div>
      <div class="analytics-chart-stage">
        <canvas id="dailyChart" role="img" aria-label="Orders and revenue for the last 14 days"></canvas>
      </div>
    </section>
    <section class="admin-card analytics-card analytics-fulfillment-card">
      <div class="analytics-card-heading">
        <h2>Fulfillment status</h2>
        <p>All orders by status; overdue orders are included with pending</p>
      </div>
      <div class="analytics-chart-stage">
        <canvas id="fulfillChart" role="img" aria-label="Distribution of orders by fulfillment status"></canvas>
      </div>
    </section>
  </div>

  <div class="analytics-data-grid">
    <section class="admin-card analytics-card analytics-table-card">
      <div class="analytics-card-heading"><h2>Revenue by payment method</h2></div>
      <div class="table-wrap">
        <table class="data-table">
        <thead><tr><th>Method</th><th>Orders</th><th>Revenue</th></tr></thead>
        <tbody>
          <?php foreach ($payRows as $r): ?>
          <tr>
            <td><?php echo htmlspecialchars($r['payment_method']); ?></td>
            <td><?php echo (int)$r['cnt']; ?></td>
            <td>₱<?php echo number_format((float)$r['revenue']); ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
        </table>
      </div>
    </section>
    <section class="admin-card analytics-card analytics-table-card">
      <div class="analytics-card-heading"><h2>Top bouquets</h2></div>
      <div class="table-wrap">
        <table class="data-table">
        <thead><tr><th>Bouquet</th><th>Qty</th><th>Revenue</th></tr></thead>
        <tbody>
          <?php foreach ($topBouquets as $b): ?>
          <tr>
            <td><?php echo htmlspecialchars($b['name']); ?></td>
            <td><?php echo (int)$b['qty']; ?></td>
            <td>₱<?php echo number_format((float)$b['revenue']); ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
        </table>
      </div>
    </section>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
(function () {
  var dailyLabels = <?php echo json_encode($labels); ?>;
  var dailyCounts = <?php echo json_encode($counts); ?>;
  var dailyRevs = <?php echo json_encode($revs); ?>;

  new Chart(document.getElementById('dailyChart'), {
    type: 'bar',
    data: {
      labels: dailyLabels,
      datasets: [
        { label: 'Orders', data: dailyCounts, backgroundColor: 'rgba(236,72,153,0.6)', yAxisID: 'y' },
        { label: 'Revenue', data: dailyRevs, type: 'line', borderColor: '#22c55e', yAxisID: 'y1' }
      ]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      plugins: { legend: { labels: { font: { size: 14 }, usePointStyle: true, padding: 18 } } },
      scales: {
        y: { beginAtZero: true, ticks: { precision: 0, font: { size: 13 } } },
        y1: {
          beginAtZero: true,
          position: 'right',
          ticks: { font: { size: 13 }, callback: function (value) { return '₱' + Number(value).toLocaleString(); } }
        },
        x: { ticks: { font: { size: 13 } } }
      }
    }
  });

  var fulfillLabels = <?php echo json_encode($fulfillLabels); ?>;
  var fulfillData = <?php echo json_encode(array_values($fulfillMap)); ?>;
  new Chart(document.getElementById('fulfillChart'), {
    type: 'doughnut',
    data: { labels: fulfillLabels, datasets: [{ data: fulfillData, backgroundColor: ['#fbbf24','#f97316','#2dd4bf','#22c55e','#ef4444'] }] },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      cutout: '58%',
      plugins: { legend: { position: 'bottom', labels: { font: { size: 15 }, usePointStyle: true, padding: 20 } } }
    }
  });
})();
</script>

<?php require_once 'footer.php'; ?>