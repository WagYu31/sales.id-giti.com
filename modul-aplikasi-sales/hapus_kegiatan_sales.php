<?php
/**
 * hapus_kegiatan_sales.php - Modul Aplikasi Sales
 * Handler AJAX untuk menghapus kegiatan sales (soft delete)
 */
include_once __DIR__ . "/conn.php";
include_once __DIR__ . "/session.php";

header('Content-Type: text/plain; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo "Invalid request method";
    exit();
}

$id = isset($_POST['id']) ? intval($_POST['id']) : 0;

if ($id <= 0) {
    echo "ID tidak valid";
    exit();
}

$conn->begin_transaction();

try {
    // 1. Soft delete kegiatan_sales
    $stmtKs = $conn->prepare("UPDATE kegiatan_sales SET deleted_at = NOW() WHERE id = ?");
    if (!$stmtKs) {
        throw new Exception("Prepare kegiatan_sales gagal: " . $conn->error);
    }
    $stmtKs->bind_param("i", $id);
    if (!$stmtKs->execute()) {
        throw new Exception("Update kegiatan_sales gagal: " . $stmtKs->error);
    }
    $stmtKs->close();

    // 2. Soft delete team_kegiatan_sales
    $stmtTeam = $conn->prepare("UPDATE team_kegiatan_sales SET deleted_at = NOW() WHERE id_kegiatan_sales = ?");
    if (!$stmtTeam) {
        throw new Exception("Prepare team_kegiatan_sales gagal: " . $conn->error);
    }
    $stmtTeam->bind_param("i", $id);
    if (!$stmtTeam->execute()) {
        throw new Exception("Update team_kegiatan_sales gagal: " . $stmtTeam->error);
    }
    $stmtTeam->close();

    $conn->commit();
    echo "success";
} catch (Exception $e) {
    $conn->rollback();
    echo "error: " . $e->getMessage();
}
?>
