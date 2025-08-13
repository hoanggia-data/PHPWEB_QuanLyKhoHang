<?php
session_start(); // Bắt đầu session ở đầu file
require_once 'db_connect.php'; // Kết nối CSDL

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $username = trim($_POST['username']);
    $password = $_POST['password'];

    if (empty($username) || empty($password)) {
        header("Location: login.php?error=empty_fields");
        exit();
    }

    // Sử dụng prepared statement để tránh SQL Injection
    $sql = "SELECT u.user_id, u.username, u.password_hash, u.full_name, r.role_name
            FROM users u
            INNER JOIN user_roles ur ON u.user_id = ur.user_id
            INNER JOIN roles r ON ur.role_id = r.role_id
            WHERE u.username = ? AND u.is_active = TRUE"; // Chỉ cho phép user active

    $stmt = $conn->prepare($sql);
    if ($stmt === false) {
        // Lỗi prepare statement
        error_log("Prepare failed: (" . $conn->errno . ") " . $conn->error);
        header("Location: login.php?error=db_error");
        exit();
    }

    $stmt->bind_param("s", $username);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 1) {
        $user = $result->fetch_assoc();

        // Kiểm tra mật khẩu (Giả sử bạn đã hash mật khẩu khi tạo user)
        // Ví dụ: password_hash("123456", PASSWORD_DEFAULT)
        // Khi đăng ký user, bạn cần hash mật khẩu:
        // $hashed_password = password_hash($plain_password, PASSWORD_DEFAULT);
        // Sau đó lưu $hashed_password vào CSDL.
        if (password_verify($password, $user['password_hash'])) {
            // Mật khẩu đúng
            $_SESSION['user_id'] = $user['user_id'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['full_name'] = $user['full_name'];
            $_SESSION['role_name'] = $user['role_name'];

            // Điều hướng dựa trên vai trò
            switch ($user['role_name']) {
                case 'Admin':
                    header("Location: admin/admin_dashboard.php");
                    exit();
                case 'WarehouseManager':
                    header("Location: manager/manager_dashboard.php");
                    exit();
                case 'WarehouseStaff':
                    header("Location: staff/staff_dashboard.php");
                    exit();
                default:
                    // Vai trò không được hỗ trợ hoặc không xác định
                    session_unset(); // Xóa session vừa tạo
                    session_destroy();
                    header("Location: login.php?error=unknown_role");
                    exit();
            }
        } else {
            // Sai mật khẩu
            header("Location: login.php?error=invalid_credentials");
            exit();
        }
    } else {
        // Không tìm thấy user hoặc user có nhiều hơn 1 vai trò (nếu thiết kế cho phép)
        // Hoặc user không có vai trò nào được gán (join thất bại)
        header("Location: login.php?error=invalid_credentials"); // Hoặc error=no_role
        exit();
    }

    $stmt->close();
} else {
    // Nếu không phải POST request, chuyển về trang login
    header("Location: login.php");
    exit();
}

$conn->close();
?>