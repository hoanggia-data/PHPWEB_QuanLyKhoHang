<?php
// user_action.php
session_start();
require_once '../db_connect.php';

// Bảo vệ CSRF
if (!isset($_GET['csrf_token']) || $_GET['csrf_token'] !== $_SESSION['csrf_token']) {
    $_SESSION['message'] = 'Lỗi bảo mật CSRF hoặc token đã hết hạn.';
    $_SESSION['message_type'] = 'danger';
    header('Location: users.php');
    exit;
}
// Làm mới token sau khi sử dụng (tùy chọn, để tăng cường bảo mật cho mỗi request)
// $_SESSION['csrf_token'] = bin2hex(random_bytes(32));


// Kiểm tra quyền Admin
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role_name']) || $_SESSION['role_name'] !== 'Admin') {
    $_SESSION['message'] = "Bạn không có quyền thực hiện hành động này.";
    $_SESSION['message_type'] = "danger";
    header("Location: ../login.php"); // Hoặc users.php nếu muốn ở lại trang admin
    exit();
}

if (isset($_GET['action']) && isset($_GET['id'])) {
    $action = $_GET['action'];
    $user_id = (int)$_GET['id'];

    // Không cho phép tự thao tác với chính mình
    if ($user_id === $_SESSION['user_id']) {
        $_SESSION['message'] = "Bạn không thể tự thao tác với tài khoản của mình.";
        $_SESSION['message_type'] = "warning";
        header("Location: users.php");
        exit();
    }

    $conn->begin_transaction();
    try {
        if ($action === 'disable' || $action === 'enable') {
            $new_status = ($action === 'enable') ? 1 : 0;
            $stmt = $conn->prepare("UPDATE users SET is_active = ? WHERE user_id = ?");
            if (!$stmt) throw new Exception("Prepare UPDATE user status failed: " . $conn->error);
            $stmt->bind_param("ii", $new_status, $user_id);
            if (!$stmt->execute()) throw new Exception("Execute UPDATE user status failed: " . $stmt->error);
            $stmt->close();
            $_SESSION['message'] = "Người dùng đã được " . ($new_status ? "kích hoạt" : "vô hiệu hóa") . " thành công.";
            $_SESSION['message_type'] = "success";

        } elseif ($action === 'delete') {
            // Cẩn thận với xóa vĩnh viễn
            // 1. Xóa liên kết vai trò trước (do ràng buộc khóa ngoại)
            $stmt_delete_roles = $conn->prepare("DELETE FROM user_roles WHERE user_id = ?");
            if (!$stmt_delete_roles) throw new Exception("Prepare DELETE user_roles failed: " . $conn->error);
            $stmt_delete_roles->bind_param("i", $user_id);
            if (!$stmt_delete_roles->execute()) throw new Exception("Execute DELETE user_roles failed: " . $stmt_delete_roles->error);
            $stmt_delete_roles->close();

            // 2. Xóa người dùng
            $stmt_delete_user = $conn->prepare("DELETE FROM users WHERE user_id = ?");
            if (!$stmt_delete_user) throw new Exception("Prepare DELETE user failed: " . $conn->error);
            $stmt_delete_user->bind_param("i", $user_id);
            if (!$stmt_delete_user->execute()) throw new Exception("Execute DELETE user failed: " . $stmt_delete_user->error);
            $stmt_delete_user->close();

            $_SESSION['message'] = "Người dùng đã được xóa vĩnh viễn.";
            $_SESSION['message_type'] = "success";
        } else {
            $_SESSION['message'] = "Hành động không hợp lệ.";
            $_SESSION['message_type'] = "danger";
        }
        $conn->commit();
    } catch (Exception $e) {
        $conn->rollback();
        $_SESSION['message'] = "Đã có lỗi xảy ra: " . $e->getMessage();
        $_SESSION['message_type'] = "danger";
        error_log("Transaction failed in user_action.php: " . $e->getMessage());
    }

} else {
    $_SESSION['message'] = "Thiếu thông tin hành động hoặc ID người dùng.";
    $_SESSION['message_type'] = "danger";
}

$conn->close();
header("Location: users.php");
exit();
?>