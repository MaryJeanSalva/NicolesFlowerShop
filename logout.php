<?php
require_once 'config.php';
$cart = $_SESSION['cart'] ?? [];
$cartNotes = $_SESSION['cart_notes'] ?? null;

$_SESSION = [];
if ($cart) {
  $_SESSION['cart'] = $cart;
}
if ($cartNotes !== null) {
  $_SESSION['cart_notes'] = $cartNotes;
}

session_regenerate_id(true);
redirect('login.php');
