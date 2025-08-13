<?php
// staff_dashboard.php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role_name'] !== 'WarehouseStaff') {
    header("Location: login.php?error=unauthorized");
    exit();
}
$full_name = htmlspecialchars($_SESSION['full_name']);
$role_name = htmlspecialchars($_SESSION['role_name']);
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Staff Dashboard</title>
    <!-- CSS tương tự -->
</head>
<body>
    <div class="container">
        <h1>Chào mừng, <?php echo $full_name; ?>!</h1>
        <p>Bạn đang đăng nhập với vai trò: <strong><?php echo $role_name; ?></strong>.</p>
        <p>Đây là trang dành cho Nhân viên kho.</p>
         <ul>
            <li><a href="#">Thực hiện Nhập hàng</a></li>
            <li><a href="#">Thực hiện Xuất hàng</a></li>
            <li><a href="#">Kiểm kê hàng hóa</a></li>
        </ul>
        <a href="logout.php" class="logout-btn">Đăng xuất</a>
    </div>
</body>
</html>