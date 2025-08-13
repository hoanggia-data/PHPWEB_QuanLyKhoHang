<?php
// staff/process_so_action.php
session_start();
require_once '../db_connect.php';

// Kiểm tra quyền Staff
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role_name']) || $_SESSION['role_name'] !== 'WarehouseStaff') {
    $_SESSION['message'] = "Bạn không có quyền thực hiện hành động này.";
    $_SESSION['message_type'] = "danger";
    header("Location: pick_pack_ship.php"); // Hoặc login.php
    exit();
}

// CSRF Check
if (!isset($_GET['csrf_token']) || !isset($_SESSION['csrf_token']) || $_GET['csrf_token'] !== $_SESSION['csrf_token']) {
    $_SESSION['message'] = 'Lỗi bảo mật CSRF.';
    $_SESSION['message_type'] = 'danger';
    header('Location: pick_pack_ship.php');
    exit;
}
// Unset token sau khi dùng (hoặc có thể dùng 1 token cho cả session rồi clear khi logout)
// unset($_SESSION['csrf_token']);


if (isset($_GET['action']) && isset($_GET['id'])) {
    $so_id = (int)$_GET['id'];
    $action = $_GET['action'];
    $new_status = '';
    $success_message = '';

    // Lấy trạng thái hiện tại của SO
    $stmt_current_status = $conn->prepare("SELECT status FROM sales_orders WHERE so_id = ?");
    $current_so_status = null;
    if($stmt_current_status){
        $stmt_current_status->bind_param("i", $so_id);
        $stmt_current_status->execute();
        $res_status = $stmt_current_status->get_result();
        if($row_status = $res_status->fetch_assoc()){
            $current_so_status = $row_status['status'];
        }
        $stmt_current_status->close();
    }

    if(!$current_so_status){
        $_SESSION['message'] = "Không tìm thấy đơn hàng SO ID: " . $so_id;
        $_SESSION['message_type'] = "danger";
        header("Location: pick_pack_ship.php");
        exit();
    }


    if ($action === 'start_processing' && $current_so_status === 'Pending') {
        $new_status = 'Processing';
        $success_message = "Đơn hàng SO ID: $so_id đã được chuyển sang trạng thái 'Đang xử lý'.";
    } elseif ($action === 'ready_to_ship' && $current_so_status === 'Processing') {
        $new_status = 'Ready to Ship';
        $success_message = "Đơn hàng SO ID: $so_id đã được chuyển sang trạng thái 'Sẵn sàng xuất'.";
    } else {
        $_SESSION['message'] = "Hành động không hợp lệ hoặc trạng thái đơn hàng không phù hợp.";
        $_SESSION['message_type'] = "warning";
        header("Location: pick_pack_ship.php");
        exit();
    }

    if (!empty($new_status)) {
        $stmt_update = $conn->prepare("UPDATE sales_orders SET status = ? WHERE so_id = ?");
        if ($stmt_update) {
            $stmt_update->bind_param("si", $new_status, $so_id);
            if ($stmt_update->execute()) {
                $_SESSION['message'] = $success_message;
                $_SESSION['message_type'] = "success";
                // Ghi log hành động nếu cần
            } else {
                $_SESSION['message'] = "Lỗi khi cập nhật trạng thái đơn hàng: " . $stmt_update->error;
                $_SESSION['message_type'] = "danger";
            }
            $stmt_update->close();
        } else {
            $_SESSION['message'] = "Lỗi prepare cập nhật trạng thái: " . $conn->error;
            $_SESSION['message_type'] = "danger";
        }
    }
} else {
    $_SESSION['message'] = "Thiếu thông tin hành động hoặc ID đơn hàng.";
    $_SESSION['message_type'] = "danger";
}

if(isset($conn) && $conn) $conn->close();
header("Location: pick_pack_ship.php");
exit();
?>