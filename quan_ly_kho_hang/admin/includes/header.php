<?php
// header.php
if (session_status() == PHP_SESSION_NONE) { // Đảm bảo session đã được khởi tạo
    session_start();
}

// Kiểm tra xem người dùng đã đăng nhập và có đúng vai trò không
// Đây là phần bảo vệ cốt lõi, đảm bảo chỉ Admin mới vào được các trang trong thư mục /admin
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role_name']) || $_SESSION['role_name'] !== 'Admin') {
    // Nếu chưa đăng nhập hoặc sai vai trò, chuyển về trang login (ở thư mục gốc)
    header("Location: ../login.php?error=unauthorized_access"); // Thêm thông báo lỗi cụ thể
    exit();
}

// Lấy thông tin người dùng từ session
$full_name = isset($_SESSION['full_name']) ? htmlspecialchars($_SESSION['full_name']) : 'Admin';
$role_name = isset($_SESSION['role_name']) ? htmlspecialchars($_SESSION['role_name']) : 'Admin'; // Dù đã check nhưng vẫn nên có default
$current_page = basename($_SERVER['PHP_SELF']); // Lấy tên file hiện tại để active menu
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo isset($page_title) ? htmlspecialchars($page_title) : 'Admin Dashboard'; ?> - Quản Lý Kho</title>
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-T3c6CoIi6uLrA9TneNEoa7RxnatzjcDSCmG1MXxSR1GAsXEV/Dwwykc2MPK8M2HN" crossorigin="anonymous">
    <!-- Font Awesome (cho icons) -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" integrity="sha512-DTOQO9RWCH3ppGqcWaEA1BIZOC6xxalwEsw9c2QQeAIftl+Vegovlnee1c9QX4TctnWMn13TZye+giMm8e2LwA==" crossorigin="anonymous" referrerpolicy="no-referrer" />
    <!-- Custom Admin CSS -->
    <link rel="stylesheet" href="assets/css/admin_style.css">
</head>
<body>
    <div class="d-flex" id="wrapper">
        <?php include 'sidebar.php'; // Include sidebar ?>
        <!-- Page Content Wrapper -->
        <div id="page-content-wrapper">
            <nav class="navbar navbar-expand-lg navbar-light bg-light border-bottom">
                <div class="container-fluid">
                    <button class="btn btn-primary btn-sm" id="sidebarToggle"><i class="fas fa-align-left"></i></button>
                    <div class="ms-auto d-flex align-items-center">
                        <span class="navbar-text me-3">
                            <i class="fas fa-user-circle me-1"></i> Chào, <strong><?php echo $full_name; ?></strong> (<?php echo $role_name; ?>)
                        </span>
                        <a href="../logout.php" class="btn btn-outline-danger btn-sm">
                            <i class="fas fa-sign-out-alt"></i> Đăng xuất
                        </a>
                    </div>
                </div>
            </nav>
            <div class="container-fluid p-4"> <!-- Thêm padding cho nội dung chính -->
                <!-- Nơi nội dung chính của từng trang sẽ được hiển thị -->