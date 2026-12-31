<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/session.php';
if (!isLoggedIn()) { header('Location: ' . BASE_URL . 'login.php'); exit(); }
// Kompatibilitas akun lama: role Operator dialihkan ke Admin.
if (getRole() === 'operator') { $_SESSION['role'] = 'admin'; }
if (getRole() === 'admin') { header('Location: ' . BASE_URL . 'admin/booking-detail.php?id=' . (int)($_GET['id'] ?? 0)); exit(); }
header('Location: ' . roleHomeUrl()); exit();
