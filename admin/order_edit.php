<?php
$pageTitle = 'Edit Order';
$active = 'orders';
require_once __DIR__ . '/../config.php';
requireOwner();

$orderId = (int)($_GET['id'] ?? 0);
if ($orderId <= 0) {
  setFlash('error', 'Order not found.');
  redirect('orders.php');
}

$returnTo = isset($_GET['return']) && is_string($_GET['return']) ? $_GET['return'] : '';
$returnParts = parse_url($returnTo);
if (
  strlen($returnTo) > 2048
  || !is_array($returnParts)
  || ($returnParts['path'] ?? '') !== 'orders.php'
  || isset($returnParts['scheme'])
  || isset($returnParts['host'])
) {
  $returnTo = 'orders.php?selected=' . $orderId;
} else {
  parse_str($returnParts['query'] ?? '', $returnParams);
  $safeReturnParams = [];
  if (isset($returnParams['tab']) && is_string($returnParams['tab']) && in_array($returnParams['tab'], ['pending', 'arranging', 'ready', 'complete', 'late', 'cancelled'], true)) {
    $safeReturnParams['tab'] = $returnParams['tab'];
  }
  if (isset($returnParams['q']) && is_string($returnParams['q'])) {
    $safeReturnParams['q'] = mb_substr($returnParams['q'], 0, 200);
  }
  if (isset($returnParams['payment']) && is_string($returnParams['payment']) && in_array($returnParams['payment'], ['paid', 'pending'], true)) {
    $safeReturnParams['payment'] = $returnParams['payment'];
  }
  if (isset($returnParams['date']) && is_string($returnParams['date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $returnParams['date'])) {
    $safeReturnParams['date'] = $returnParams['date'];
  }
  if (isset($returnParams['selected']) && is_scalar($returnParams['selected']) && ctype_digit((string)$returnParams['selected'])) {
    $safeReturnParams['selected'] = (int)$returnParams['selected'];
  }
  $returnTo = 'orders.php' . ($safeReturnParams ? '?' . http_build_query($safeReturnParams) : '');
}

$stmt = $pdo->prepare("SELECT o.*, u.full_name, u.email FROM orders o JOIN users u ON u.id=o.user_id WHERE o.id=?");
$stmt->execute([$orderId]);
$order = $stmt->fetch();
if (!$order) {
  setFlash('error', 'Order not found.');
  redirect('orders.php');
}

$stmt = $pdo->prepare("SELECT oi.id, oi.bouquet_id, oi.quantity, oi.price, b.name, b.description, b.image
  FROM order_items oi LEFT JOIN bouquets b ON b.id=oi.bouquet_id WHERE oi.order_id=? ORDER BY oi.id");
$stmt->execute([$orderId]);
$currentItems = $stmt->fetchAll();

$form = [
  'recipient_name' => $order['recipient_name'] ?? '',
  'phone' => $order['phone'] ?? '',
  'pickup_date' => $order['pickup_date'] ?? '',
  'pickup_time' => $order['pickup_time'] ?? '',
  'shipping_address' => $order['shipping_address'] ?? '',
  'gift_note' => $order['gift_note'] ?? '',
  'florist_note' => $order['florist_note'] ?? '',
  'notes' => $order['notes'] ?? '',
  'payment_method' => $order['payment_method'] ?? 'GCash',
  'payment_status' => $order['payment_status'] ?? 'pending',
  'fulfillment_status' => $order['fulfillment_status'] ?? 'pending',
  'reference_number' => $order['reference_number'] ?? '',
  'customization' => $order['customization'] ?? '0.00',
  'downpayment' => $order['downpayment'] ?? '0.00',
];

$errors = [];
$allowedPayments = ['GCash', 'Maya', 'Bank transfer', 'Cash'];
$allowedFulfillmentStatuses = ['pending', 'arranging', 'ready', 'complete', 'late'];
$fulfillmentLabels = [
  'pending' => 'Pending',
  'arranging' => 'Arranging',
  'ready' => 'Ready for Pickup',
  'complete' => 'Order Complete',
  'late' => 'Late Pickup',
];
if (!in_array($form['payment_method'], $allowedPayments, true)) {
  $allowedPayments[] = $form['payment_method'];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  foreach ($form as $key => $value) {
    if (isset($_POST[$key])) {
      if (!is_scalar($_POST[$key])) {
        $errors[] = 'A submitted order field has an invalid value.';
      } else {
        $form[$key] = trim((string)$_POST[$key]);
      }
    }
  }

  if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
    $errors[] = 'Your security token expired. Please reload the form and try again.';
  } elseif (($_POST['action'] ?? '') !== 'update_order') {
    $errors[] = 'Invalid order update request.';
  }

  $recipientName = trim((string)$form['recipient_name']);
  $phone = preg_replace('/\D+/', '', trim((string)$form['phone']));
  $pickupDate = trim((string)$form['pickup_date']);
  $pickupTime = trim((string)$form['pickup_time']);
  $paymentMethod = (string)$form['payment_method'];
  $paymentStatus = (string)$form['payment_status'];
  $fulfillmentStatus = (string)$form['fulfillment_status'];
  if ($order['status'] === 'cancelled') {
    $fulfillmentStatus = $order['fulfillment_status'];
  }
  $referenceNumber = trim((string)$form['reference_number']);
  $customizationInput = (string)$form['customization'];
  $downpaymentInput = (string)$form['downpayment'];
  $shippingAddress = (string)$form['shipping_address'];
  $giftNote = (string)$form['gift_note'];
  $floristNote = (string)$form['florist_note'];
  $orderNotes = (string)$form['notes'];

  if (mb_strlen($recipientName) > 100) $errors[] = 'Recipient name must be 100 characters or fewer.';
  if (strlen($phone) > 11) $errors[] = 'Contact number cannot exceed 11 digits.';
  if ($pickupTime !== '' && mb_strlen($pickupTime) > 50) $errors[] = 'Pickup time must be 50 characters or fewer.';
  if ($pickupDate !== '') {
    $parsedDate = DateTime::createFromFormat('!Y-m-d', $pickupDate);
    $dateErrors = DateTime::getLastErrors();
    $hasDateErrors = is_array($dateErrors) && ($dateErrors['warning_count'] || $dateErrors['error_count']);
    if (!$parsedDate || $hasDateErrors || $parsedDate->format('Y-m-d') !== $pickupDate) {
      $errors[] = 'Enter a valid pickup date.';
    }
  }
  if (!in_array($paymentMethod, $allowedPayments, true) || mb_strlen($paymentMethod) > 50) $errors[] = 'Choose a valid payment method.';
  if (!in_array($paymentStatus, ['pending', 'paid'], true)) $errors[] = 'Choose a valid payment status.';
  if (!in_array($fulfillmentStatus, $allowedFulfillmentStatuses, true)) $errors[] = 'Choose a valid fulfillment status.';
  if (mb_strlen($referenceNumber) > 100) $errors[] = 'Reference number must be 100 characters or fewer.';
  if (!is_numeric($customizationInput) || (float)$customizationInput < 0) $errors[] = 'Customization price must be zero or more.';
  if (!is_numeric($downpaymentInput) || (float)$downpaymentInput < 0) $errors[] = 'Downpayment must be zero or more.';

  if (!$currentItems) $errors[] = 'An order must contain at least one bouquet.';
  $subtotal = array_sum(array_map(
    fn($item) => (int)$item['quantity'] * (float)$item['price'],
    $currentItems
  ));
  $customization = is_numeric($customizationInput) ? (float)$customizationInput : 0;
  $total = $subtotal + $customization;
  $downpayment = is_numeric($downpaymentInput) ? (float)$downpaymentInput : 0;
  if ($total > 99999999.99) $errors[] = 'The order total exceeds the maximum supported amount.';
  if ($downpayment > $total) $errors[] = 'Downpayment cannot be greater than the order total.';

  if (!$errors) {
    try {
      $pdo->beginTransaction();
      $legacyStatus = $order['status'] === 'cancelled'
        ? 'cancelled'
        : ($fulfillmentStatus === 'complete' ? 'completed' : ($fulfillmentStatus === 'pending' ? 'pending' : 'processing'));
      $updateOrder = $pdo->prepare("UPDATE orders SET subtotal=?, customization=?, total=?, downpayment=?, payment_method=?, payment_status=?, fulfillment_status=?, status=?, reference_number=?, pickup_date=?, pickup_time=?, recipient_name=?, gift_note=?, florist_note=?, shipping_address=?, phone=?, notes=? WHERE id=?");
      $updateOrder->execute([
        $subtotal,
        $customization,
        $total,
        $downpayment,
        $paymentMethod,
        $paymentStatus,
        $fulfillmentStatus,
        $legacyStatus,
        $referenceNumber !== '' ? $referenceNumber : null,
        $pickupDate !== '' ? $pickupDate : null,
        $pickupTime,
        $recipientName,
        $giftNote,
        $floristNote,
        $shippingAddress,
        $phone,
        $orderNotes,
        $orderId,
      ]);
      if ($order['payment_status'] !== 'paid' && $paymentStatus === 'paid') {
        createNotification($pdo, (int)$order['user_id'], 'Payment for order #' . $order['order_number'] . ' has been verified.', 'order_complete.php?id=' . $orderId);
      }
      if ($order['status'] !== 'cancelled' && $fulfillmentStatus !== $order['fulfillment_status']) {
        createNotification($pdo, (int)$order['user_id'], 'Your order #' . $order['order_number'] . ' is now ' . ucfirst($fulfillmentStatus) . '.', 'order_complete.php?id=' . $orderId);
      }
      $pdo->commit();
      setFlash('success', 'Order #' . $order['order_number'] . ' updated.');
      redirect($returnTo);
    } catch (PDOException $e) {
      if ($pdo->inTransaction()) $pdo->rollBack();
      error_log('Unable to update order #' . $orderId . ': ' . $e->getMessage());
      $errors[] = 'The order could not be saved. Please try again.';
    }
  }
}

require_once 'header.php';
?>

<div class="admin-page-head order-edit-page-head">
  <div class="admin-title-block">
    <span class="eyebrow">Order management</span>
    <h1>Edit order #<?php echo htmlspecialchars($order['order_number']); ?></h1>
    <p class="desc">Update pickup details, pricing, and payment information.</p>
  </div>
  <a href="<?php echo htmlspecialchars($returnTo); ?>" class="btn btn-outline-green order-edit-back">Back to orders</a>
</div>

<div class="admin-container order-edit-container">
  <?php if ($errors): ?>
    <div class="alert alert-error order-edit-error" role="alert">
      <?php foreach (array_unique($errors) as $error): ?>
        <div><?php echo htmlspecialchars($error); ?></div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <form method="post" class="order-edit-form" id="orderEditForm">
    <?php echo csrfField(); ?>
    <input type="hidden" name="action" value="update_order">
    <input type="hidden" name="id" value="<?php echo $orderId; ?>">

    <section class="settings-card order-edit-card order-edit-summary">
    <div class="order-edit-summary-head">
      <div>
        <span class="order-detail-label">Current order</span>
        <h2>Order #<?php echo htmlspecialchars($order['order_number']); ?></h2>
        <p><?php echo htmlspecialchars($order['full_name']); ?> · Placed <?php echo date('j M Y, g:i a', strtotime($order['created_at'])); ?></p>
      </div>
      <span class="status-pill <?php echo $order['status'] === 'cancelled' ? 'cancelled' : htmlspecialchars($order['fulfillment_status']); ?>">
        <?php echo $order['status'] === 'cancelled' ? 'Cancelled' : ($fulfillmentLabels[$order['fulfillment_status']] ?? 'Pending'); ?>
      </span>
    </div>

    <?php if ($order['status'] === 'cancelled'): ?>
      <div class="order-cancelled-note">This order is cancelled. Restore it from the orders list before changing fulfillment.</div>
    <?php endif; ?>

    <?php if (!empty($currentItems)): ?>
      <?php $summaryItem = $currentItems[0]; ?>
      <div class="order-edit-summary-product">
        <img src="../assets/images/<?php echo htmlspecialchars($summaryItem['image'] ?? ''); ?>" alt="<?php echo htmlspecialchars($summaryItem['name'] ?? 'Bouquet'); ?>">
        <div>
          <h3><?php echo htmlspecialchars($summaryItem['name'] ?? 'Bouquet'); ?></h3>
          <p><?php echo (int)$summaryItem['quantity']; ?> bouquet<?php echo (int)$summaryItem['quantity'] === 1 ? '' : 's'; ?> × ₱<?php echo number_format((float)$summaryItem['price']); ?><?php echo count($currentItems) > 1 ? ' · +' . count($currentItems) - 1 . ' more' : ''; ?></p>
          <?php if (!empty($summaryItem['description'])): ?><p><?php echo htmlspecialchars($summaryItem['description']); ?></p><?php endif; ?>
        </div>
      </div>
    <?php endif; ?>

    <div class="order-edit-summary-grid">
      <div class="order-edit-summary-block">
        <span class="order-edit-summary-label">Payment</span>
        <strong><?php echo htmlspecialchars($order['payment_method']); ?> · <?php echo $order['payment_status'] === 'paid' ? 'Paid' : 'Payment pending'; ?></strong>
        <?php if (!empty($order['reference_number'])): ?><span>Reference: <?php echo htmlspecialchars($order['reference_number']); ?></span><?php endif; ?>
      </div>
      <div class="order-edit-summary-block">
        <span class="order-edit-summary-label">Recipient &amp; pickup</span>
        <strong><?php echo htmlspecialchars($order['recipient_name'] ?: $order['full_name']); ?></strong>
        <span><?php echo $order['pickup_date'] ? date('l, j M', strtotime($order['pickup_date'])) : 'Pickup date to confirm'; ?> · <?php echo htmlspecialchars($order['pickup_time'] ?? ''); ?></span>
        <span><?php echo htmlspecialchars($order['phone'] ?: 'No contact number'); ?></span>
        <?php if (!empty($order['shipping_address'])): ?><span><?php echo htmlspecialchars($order['shipping_address']); ?></span><?php endif; ?>
      </div>
      <div class="order-edit-summary-totals">
        <div><span>Bouquet subtotal</span><strong>₱<?php echo number_format((float)$order['subtotal']); ?></strong></div>
        <div><span>Customization</span><strong>₱<?php echo number_format((float)$order['customization']); ?></strong></div>
        <div class="order-edit-summary-total"><span>Order total · PHP</span><strong>₱<?php echo number_format((float)$order['total']); ?></strong></div>
      </div>
    </div>
    <?php if (!empty($order['gift_note'])): ?>
      <div class="order-edit-summary-note"><strong>Gift note</strong><p>“<?php echo nl2br(htmlspecialchars($order['gift_note'])); ?>”</p></div>
    <?php endif; ?>
    <?php if (!empty($order['florist_note'])): ?>
      <div class="order-edit-summary-note"><strong>Note for florist</strong><p><?php echo nl2br(htmlspecialchars($order['florist_note'])); ?></p></div>
    <?php endif; ?>
    </section>

    <section class="settings-card order-edit-card order-edit-details">
      <div class="order-edit-subsection">
        <div class="card-kicker">Recipient &amp; pickup</div>
        <div class="order-edit-field-grid order-edit-two-up-grid">
          <label class="order-edit-field">
            Recipient name
            <input type="text" name="recipient_name" value="<?php echo htmlspecialchars((string)$form['recipient_name']); ?>" maxlength="100" class="form-control">
          </label>
          <label class="order-edit-field">
            Contact number
            <input type="tel" name="phone" value="<?php echo htmlspecialchars((string)$form['phone']); ?>" maxlength="11" inputmode="numeric" oninput="this.value=this.value.replace(/\D/g,'').slice(0,11)" class="form-control">
          </label>
        </div>
        <div class="order-edit-field-grid order-edit-two-up-grid">
          <label class="order-edit-field">
            Pickup date
            <input type="date" name="pickup_date" value="<?php echo htmlspecialchars((string)$form['pickup_date']); ?>" class="form-control">
          </label>
          <label class="order-edit-field">
            Pickup time
            <input type="text" name="pickup_time" value="<?php echo htmlspecialchars((string)$form['pickup_time']); ?>" maxlength="50" class="form-control">
          </label>
        </div>
        <label class="order-edit-field">
          Pickup address
          <textarea name="shipping_address" rows="3" class="form-control"><?php echo htmlspecialchars((string)$form['shipping_address']); ?></textarea>
        </label>
      </div>

      <div class="order-edit-subsection">
        <div class="card-kicker">Payment &amp; pricing</div>
        <div class="order-edit-field-grid order-edit-two-up-grid">
          <label class="order-edit-field">
            Payment method
            <select name="payment_method" class="form-control">
              <?php foreach ($allowedPayments as $method): ?>
                <option value="<?php echo htmlspecialchars($method); ?>" <?php echo $form['payment_method'] === $method ? 'selected' : ''; ?>><?php echo htmlspecialchars($method); ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <label class="order-edit-field">
            Payment status
            <select name="payment_status" class="form-control">
              <option value="pending" <?php echo $form['payment_status'] === 'pending' ? 'selected' : ''; ?>>Pending</option>
              <option value="paid" <?php echo $form['payment_status'] === 'paid' ? 'selected' : ''; ?>>Paid</option>
            </select>
          </label>
        </div>
        <?php if ($order['status'] !== 'cancelled'): ?>
        <div class="order-edit-field-grid order-edit-two-up-grid">
          <label class="order-edit-field">
            Fulfillment status
            <select name="fulfillment_status" class="form-control">
              <?php foreach ($fulfillmentLabels as $status => $label): ?>
                <option value="<?php echo htmlspecialchars($status); ?>" <?php echo $form['fulfillment_status'] === $status ? 'selected' : ''; ?>><?php echo htmlspecialchars($label); ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <label class="order-edit-field">
            Payment reference
            <input type="text" name="reference_number" value="<?php echo htmlspecialchars((string)$form['reference_number']); ?>" maxlength="100" class="form-control">
          </label>
        </div>
        <?php else: ?>
        <label class="order-edit-field">
          Payment reference
          <input type="text" name="reference_number" value="<?php echo htmlspecialchars((string)$form['reference_number']); ?>" maxlength="100" class="form-control">
        </label>
        <?php endif; ?>
        <div class="order-edit-field-grid order-edit-two-up-grid">
          <label class="order-edit-field">
            Customization price (₱)
            <input type="number" name="customization" value="<?php echo htmlspecialchars((string)$form['customization']); ?>" min="0" max="99999999.99" step="0.01" class="form-control" id="orderCustomization">
          </label>
          <label class="order-edit-field">
            Downpayment (₱)
            <input type="number" name="downpayment" value="<?php echo htmlspecialchars((string)$form['downpayment']); ?>" min="0" max="99999999.99" step="0.01" class="form-control">
          </label>
        </div>
        <div class="order-edit-totals">
          <div><span>Bouquet subtotal</span><strong id="orderSubtotal">₱<?php echo number_format((float)$order['subtotal'], 2); ?></strong></div>
          <div><span>Order total</span><strong id="orderTotal">₱<?php echo number_format((float)$order['total'], 2); ?></strong></div>
        </div>
      </div>

      <div class="order-edit-subsection">
      <div class="card-kicker">Notes</div>
      <div class="order-edit-field-grid">
        <label class="order-edit-field">
          Gift note
          <textarea name="gift_note" rows="3" class="form-control"><?php echo htmlspecialchars((string)$form['gift_note']); ?></textarea>
        </label>
        <label class="order-edit-field">
          Florist note
          <textarea name="florist_note" rows="3" class="form-control"><?php echo htmlspecialchars((string)$form['florist_note']); ?></textarea>
        </label>
      </div>
      <label class="order-edit-field">
        Order notes
        <textarea name="notes" rows="3" class="form-control"><?php echo htmlspecialchars((string)$form['notes']); ?></textarea>
      </label>
      </div>
    </section>

    <div class="order-edit-actions">
      <a href="<?php echo htmlspecialchars($returnTo); ?>" class="btn btn-outline-green">Discard changes</a>
      <button type="submit" class="btn btn-primary">Save order</button>
    </div>
  </form>
</div>

<script>
(function () {
  var currency = new Intl.NumberFormat(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  var subtotal = <?php echo json_encode((float)$order['subtotal']); ?>;
  var customizationInput = document.getElementById('orderCustomization');
  var subtotalOutput = document.getElementById('orderSubtotal');
  var totalOutput = document.getElementById('orderTotal');

  function updateTotals() {
    var customization = Number(customizationInput.value) || 0;
    subtotalOutput.textContent = '₱' + currency.format(subtotal);
    totalOutput.textContent = '₱' + currency.format(subtotal + customization);
  }

  customizationInput.addEventListener('input', updateTotals);
  updateTotals();
})();
</script>

<?php require_once 'footer.php'; ?>
