<?php
// manager/includes/header_manager.php
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// Kiểm tra xem người dùng đã đăng nhập và có đúng vai trò WarehouseManager không
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role_name']) || $_SESSION['role_name'] !== 'WarehouseManager') {
    header("Location: ../login.php?error=unauthorized_manager_access"); // Chuyển về login ở thư mục gốc
    exit();
}

$full_name = isset($_SESSION['full_name']) ? htmlspecialchars($_SESSION['full_name']) : 'Quản lý Kho';
$role_name = isset($_SESSION['role_name']) ? htmlspecialchars($_SESSION['role_name']) : 'WarehouseManager';
$current_page_manager = basename($_SERVER['PHP_SELF']); // Lấy tên file hiện tại
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo isset($page_title) ? htmlspecialchars($page_title) : 'Manager Dashboard'; ?> - Quản Lý Kho</title>
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <!-- Custom Manager CSS (nếu có) -->
    <link rel="stylesheet" href="assets/css/manager_style.css"> <!-- Điều chỉnh đường dẫn nếu cần -->
</head>
<body>
    <div class="d-flex" id="wrapperManager">
        <?php include 'sidebar_manager.php'; // Include sidebar của manager ?>
        <!-- Page Content Wrapper -->
        <div id="page-content-wrapper-manager">
            <nav class="navbar navbar-expand-lg navbar-light bg-light border-bottom">
                <div class="container-fluid">
                    <button class="btn btn-primary btn-sm" id="sidebarToggleManager"><i class="fas fa-align-left"></i></button>
                    <div class="ms-auto d-flex align-items-center">
                        <span class="navbar-text me-3">
                            <i class="fas fa-user-tie me-1"></i> Chào, <strong><?php echo $full_name; ?></strong> (<?php echo $role_name; ?>)
                        </span>
                        <a href="../logout.php" class="btn btn-outline-danger btn-sm">
                            <i class="fas fa-sign-out-alt"></i> Đăng xuất
                        </a>
                    </div>
                </div>
            </nav>
            <div class="container-fluid p-4">
                <!-- Nội dung chính của từng trang manager sẽ được hiển thị -->