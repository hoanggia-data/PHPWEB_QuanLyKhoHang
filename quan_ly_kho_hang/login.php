<?php
session_start(); // Bắt đầu session

// Nếu đã đăng nhập, chuyển hướng đến dashboard tương ứng
if (isset($_SESSION['user_id']) && isset($_SESSION['role_name'])) {
    switch ($_SESSION['role_name']) {
        case 'Admin':
            header("Location: admin/admin_dashboard.php");
            exit();
        case 'WarehouseManager':
            header("Location:manager/manager_dashboard.php");
            exit();
        case 'WarehouseStaff':
            header("Location: staff/staff_dashboard.php");
            exit();
        default:
            // Có thể có trường hợp vai trò không xác định, xử lý ở đây
            header("Location: login.php?error=unknown_role"); // Hoặc một trang lỗi chung
            exit();
    }
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Đăng nhập - Quản Lý Kho</title>
    <style>
        body { font-family: sans-serif; display: flex; justify-content: center; align-items: center; min-height: 100vh; background-color: #f4f4f4; margin: 0; }
        .login-container { background-color: #fff; padding: 30px; border-radius: 8px; box-shadow: 0 0 15px rgba(0,0,0,0.1); width: 320px; }
        h2 { text-align: center; color: #333; margin-bottom: 20px; }
        .input-group { margin-bottom: 15px; }
        .input-group label { display: block; margin-bottom: 5px; color: #555; }
        .input-group input { width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 4px; box-sizing: border-box; }
        button { width: 100%; padding: 10px; background-color: #007bff; color: white; border: none; border-radius: 4px; cursor: pointer; font-size: 16px; }
        button:hover { background-color: #0056b3; }
        .error-message { background-color: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; padding: 10px; border-radius: 4px; margin-bottom: 15px; text-align: center; }
    </style>
</head>
<body>
    <div class="login-container">
        <h2>Đăng Nhập Hệ Thống</h2>
        <?php
        if (isset($_GET['error'])) {
            $error_message = '';
            switch ($_GET['error']) {
                case 'invalid_credentials':
                    $error_message = "Tên đăng nhập hoặc mật khẩu không đúng.";
                    break;
                case 'empty_fields':
                    $error_message = "Vui lòng nhập đầy đủ tên đăng nhập và mật khẩu.";
                    break;
                case 'no_role':
                    $error_message = "Người dùng không có vai trò được gán.";
                    break;
                case 'unknown_role':
                    $error_message = "Vai trò không xác định, không thể đăng nhập.";
                    break;
                default:
                    $error_message = "Đã có lỗi xảy ra. Vui lòng thử lại.";
            }
            echo '<div class="error-message">' . htmlspecialchars($error_message) . '</div>';
        }
        if (isset($_GET['logged_out'])) {
            echo '<div style="background-color: #d4edda; color: #155724; border: 1px solid #c3e6cb; padding: 10px; border-radius: 4px; margin-bottom: 15px; text-align: center;">Bạn đã đăng xuất thành công.</div>';
        }
        ?>
        <form action="login_process.php" method="POST">
            <div class="input-group">
                <label for="username">Tên đăng nhập:</label>
                <input type="text" id="username" name="username" required>
            </div>
            <div class="input-group">
                <label for="password">Mật khẩu:</label>
                <input type="password" id="password" name="password" required>
            </div>
            <button type="submit">Đăng nhập</button>
        </form>
    </div>
</body>
</html>