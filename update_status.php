<?php
require_once 'includes/db.php';
require_once 'includes/lead_source_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_SESSION['user_id'])) {
    header('Content-Type: application/json');
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Akses sesi tidak valid.']);
    exit;
}

header('Content-Type: application/json');

$customer_id = $_POST['customer_id'] ?? 0;
$status_type = $_POST['status_type'] ?? '';
$status_value = $_POST['status_value'] ?? 'N';
$acc_boss_note = $_POST['acc_boss_note'] ?? null;
$user_role = $_SESSION['role'];
$user_id = $_SESSION['user_id'];

$allowed_columns = ['deal', 'kandidat', 'potensial', 'acc_boss', 'lost_deal', 'sumber_leads', 'tidak_aktif'];
if (empty($customer_id) || !in_array($status_type, $allowed_columns)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Permintaan tidak valid (parameter salah).']);
    exit;
}

if ($status_type === 'sumber_leads') {
    loewix_ensure_sumber_leads_column($conn);
    $status_value = loewix_normalize_sumber_leads($_POST['status_value'] ?? '');
} elseif ($status_type === 'tidak_aktif') {
    loewix_ensure_sumber_leads_column($conn);
    $status_value = (strtoupper(trim((string)$status_value)) === 'Y') ? 'Y' : 'N';
}

// if ($status_type === 'acc_boss' && $user_role !== 'superadmin') {
//      http_response_code(403);
//      echo json_encode(['success' => false, 'message' => 'Hanya Superadmin yang dapat mengubah status Deal.']);
//      exit;
// }

$stmt_check = $conn->prepare("SELECT sales_id FROM customers WHERE id = ? AND deleted_at IS NULL");
$stmt_check->bind_param("i", $customer_id);
$stmt_check->execute();
$customer = $stmt_check->get_result()->fetch_assoc();
$stmt_check->close();

if (!$customer) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'Customer tidak ditemukan.']);
    exit;
}

if ($user_role === 'sales' && $user_id != $customer['sales_id'] && $status_type !== 'acc_boss') {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Anda tidak memiliki izin untuk mengubah customer ini.']);
    exit;
}

if ($status_type === 'sumber_leads' && $status_value === null) {
    $sql = "UPDATE customers SET sumber_leads = NULL WHERE id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('i', $customer_id);
} else {
    $sql_update_parts = ["{$status_type} = ?"];
    $params_update = [$status_value];
    $types_update = 's';

    if ($status_type === 'acc_boss') {
        if ($status_value === 'Y') {
            $sql_update_parts[] = "acc_boss_note = ?";
            $params_update[] = $acc_boss_note;
            $types_update .= 's';
        } else {
            $sql_update_parts[] = "acc_boss_note = NULL";
        }
    }

    $params_update[] = $customer_id;
    $types_update .= 'i';

    $sql = "UPDATE customers SET " . implode(', ', $sql_update_parts) . " WHERE id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types_update, ...$params_update);
}

if ($stmt->execute()) {
    if ($status_type === 'sumber_leads') {
        unset($_SESSION['sumber_leads_cache']);
        echo json_encode([
            'success' => true,
            'message' => 'Sumber leads berhasil diperbarui.',
            'value'   => $status_value ?? '',
            'style'   => loewix_lead_source_style($status_value),
        ]);
    } elseif ($status_type === 'tidak_aktif') {
        echo json_encode([
            'success' => true,
            'message' => ($status_value === 'Y') ? 'Customer ditandai Tidak Aktif.' : 'Customer dikembalikan ke status Aktif.',
            'value'   => $status_value,
        ]);
    } else {
        echo json_encode(['success' => true, 'message' => 'Status berhasil diperbarui.']);
    }
} else {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Gagal memperbarui status di database.']);
}
$stmt->close();
?>