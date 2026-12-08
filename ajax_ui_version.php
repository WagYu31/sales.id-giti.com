<?php
/**
 * ajax_ui_version.php
 * Endpoint eksklusif WaGYUA5 untuk mengganti tampilan global seluruh user:
 * - version        : v1 (Sales V1 Lama) | v2 (Sales V2 Accurate)
 * - navbar_version : v1 (Navbar V1 Putih Modern) | v2 (Navbar V2 Accurate Navy)
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Sesi login tidak valid. Silakan login ulang.']);
    exit();
}

require_once __DIR__ . '/includes/ui_version_helper.php';

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $meta = loewix_get_ui_version_meta();
    echo json_encode([
        'success'        => true,
        'version'        => $meta['version'],
        'navbar_version' => $meta['navbar_version'],
        'can_switch'     => loewix_is_version_controller(),
        'updated_by'     => $meta['updated_by'] ?? 'WaGYUA5',
        'updated_at'     => $meta['updated_at'] ?? null,
    ]);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Metode tidak diizinkan.']);
    exit();
}

if (!loewix_is_version_controller()) {
    http_response_code(403);
    echo json_encode([
        'success' => false,
        'message' => 'Akses ditolak: Hanya WaGYUA5 yang berwenang mengubah versi tampilan Sales & Navbar.',
    ]);
    exit();
}

$targetVer = isset($_POST['version']) ? strtolower(trim((string)$_POST['version'])) : null;
$targetNav = isset($_POST['navbar_version']) ? strtolower(trim((string)$_POST['navbar_version'])) : null;

if ($targetVer !== null && !in_array($targetVer, ['v1', 'v2'], true)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Nilai version tidak valid. Gunakan v1 atau v2.']);
    exit();
}
if ($targetNav !== null && !in_array($targetNav, ['v1', 'v2'], true)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Nilai navbar_version tidak valid. Gunakan v1 atau v2.']);
    exit();
}
if ($targetVer === null && $targetNav === null) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Parameter version atau navbar_version harus diisi.']);
    exit();
}

$actor = trim((string)($_SESSION['nama_lengkap'] ?? $_SESSION['nama'] ?? 'WaGYUA5'));
$res = loewix_set_ui_settings($targetVer, $targetNav, $actor);

if (!$res['saved']) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Gagal menyimpan status versi di server (cek izin tulis direktori includes/ atau /tmp).',
    ]);
    exit();
}

echo json_encode([
    'success'        => true,
    'version'        => $res['meta']['version'],
    'navbar_version' => $res['meta']['navbar_version'],
    'meta'           => $res['meta'],
]);
