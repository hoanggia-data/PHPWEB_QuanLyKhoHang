<?php
// staff/includes/header_staff.php
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// Kiểm tra vai trò WarehouseStaff
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role_name']) || $_SESSION['role_name'] !== 'WarehouseStaff') {
    header("Location: ../login.php?error=unauthorized_staff_access");
    exit();
}

$full_name_staff = isset($_SESSION['full_name']) ? htmlspecialchars($_SESSION['full_name']) : 'Nhân viên Kho';
$role_name_staff = isset($_SESSION['role_name']) ? htmlspecialchars($_SESSION['role_name']) : 'WarehouseStaff';
$current_page_staff = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo isset($page_title) ? htmlspecialchars($page_title) : 'Staff Dashboard'; ?> - Quản Lý Kho</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <link rel="stylesheet" href="assets/css/staff_style.css"> <!-- Hoặc dùng chung admin_style.css -->
</head>
<body>
    <div class="d-flex" id="wrapperStaff">
        <?php include 'sidebar_staff.php'; ?>
        <div id="page-content-wrapper-staff">
            <nav class="navbar navbar-expand-lg navbar-light bg-light border-bottom">
                <div class="container-fluid">
                    <button class="btn btn-primary btn-sm" id="sidebarToggleStaff"><i class="fas fa-align-left"></i></button>
                    <div class="ms-auto d-flex align-items-center">
                        <span class="navbar-text me-3">
                            <i class="fas fa-user me-1"></i> Chào, <strong><?php echo $full_name_staff; ?></strong> (<?php echo $role_name_staff; ?>)
                        </span>
                        <a href="../logout.php" class="btn btn-outline-danger btn-sm">
                            <i class="fas fa-sign-out-alt"></i> Đăng xuất
                        </a>
                    </div>
                </div>
            </nav>
            <div class="container-fluid p-4">