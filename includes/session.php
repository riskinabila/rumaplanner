<?php
// =====================================================
// SESSION HELPER - Ruma Planner
// Role: admin | pemilik | client
// =====================================================

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
    session_start();
}

if (!defined('BASE_URL')) require_once __DIR__ . '/config.php';

// Sesi dari versi lama: akun Operator sekarang menggunakan akses Admin.
if (($_SESSION['role'] ?? '') === 'operator') {
    $_SESSION['role'] = 'admin';
}

// ── Wajib ganti password (setelah password direset admin) ──
// Selama flag ini aktif, user hanya boleh membuka halaman ganti password atau logout.
if (!empty($_SESSION['user_id']) && !empty($_SESSION['must_change_pw'])) {
    $__page = basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    if (!in_array($__page, ['ganti-password.php', 'logout.php'], true)) {
        header('Location: ' . BASE_URL . 'ganti-password.php');
        exit();
    }
    unset($__page);
}

// ── Cek Login ──────────────────────────────────────
function isLoggedIn() {
    return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
}
function getRole() {
    return $_SESSION['role'] ?? '';
}
function isAdmin() {
    return isLoggedIn() && getRole() === 'admin';
}
function isPemilik() {
    return isLoggedIn() && getRole() === 'pemilik';
}
function isClient() {
    return isLoggedIn() && getRole() === 'client';
}
// Staff yang memiliki panel: Admin dan Pemilik
function isStaff() {
    return isLoggedIn() && in_array(getRole(), ['admin', 'pemilik']);
}

// ── Halaman utama tiap role ────────────────────────
function roleHomeUrl() {
    return match(getRole()) {
        'admin'    => BASE_URL . 'admin/dashboard.php',
        'pemilik'  => BASE_URL . 'pemilik/dashboard.php',
        'client'   => BASE_URL . 'client/riwayat.php',
        default    => BASE_URL . 'login.php',
    };
}

// Role salah -> kirim ke halaman role-nya sendiri (bukan ke dashboard admin,
// supaya tidak terjadi redirect berulang).
function denyAccess() {
    if (!isLoggedIn()) {
        header('Location: ' . BASE_URL . 'login.php?redirect=' . urlencode($_SERVER['REQUEST_URI'] ?? ''));
        exit();
    }
    setFlash('error', 'Anda tidak memiliki akses ke halaman tersebut.');
    header('Location: ' . roleHomeUrl());
    exit();
}

// ── Require Functions ──────────────────────────────
function requireLogin() {
    if (!isLoggedIn()) {
        header('Location: ' . BASE_URL . 'login.php?redirect=' . urlencode($_SERVER['REQUEST_URI'] ?? ''));
        exit();
    }
}
function requireAdmin()    { if (!isAdmin())    denyAccess(); }
function requirePemilik()  { if (!isPemilik())  denyAccess(); }
function requireStaff()    { if (!isStaff())    denyAccess(); }
function requireClient()   { if (!isClient())   denyAccess(); }

// ── CSRF ───────────────────────────────────────────
function csrfToken() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}
function csrfField() {
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrfToken()) . '">';
}
function verifyCsrf() {
    $token = $_POST['csrf_token'] ?? '';
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}
function requireCsrf() {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !verifyCsrf()) {
        setFlash('error', 'Sesi form tidak valid. Silakan coba lagi.');
        header('Location: ' . ($_SERVER['HTTP_REFERER'] ?? BASE_URL . 'index.php'));
        exit();
    }
}

// ── Flash Messages ─────────────────────────────────
function setFlash($type, $message) {
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}
function getFlash() {
    if (isset($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}
function showFlash() {
    $flash = getFlash();
    if ($flash) {
        $class = match($flash['type']) {
            'success' => 'alert-success',
            'error'   => 'alert-danger',
            'warning' => 'alert-warning',
            default   => 'alert-info',
        };
        echo '<div class="alert ' . $class . ' alert-dismissible fade show" role="alert">
            ' . htmlspecialchars($flash['message']) . '
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>';
    }
}
