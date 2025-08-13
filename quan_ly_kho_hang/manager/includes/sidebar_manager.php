<?php
// manager/includes/sidebar_manager.php
// Biến $current_page_manager được định nghĩa trong header_manager.php
$menu_items_manager = [
    'manager_dashboard.php' => ['icon' => 'fas fa-tachometer-alt', 'text' => 'Dashboard Kho'],
    'inventory_manager.php' => ['icon' => 'fas fa-boxes', 'text' => 'Quản lý Tồn Kho'],
    'inbound_operations.php' => ['icon' => 'fas fa-truck-ramp-box', 'text' => 'Quản lý Nhập Hàng'], // Có thể link đến trang PO/GRN của admin nhưng với quyền giới hạn, hoặc trang riêng
    'outbound_operations.php' => ['icon' => 'fas fa-shipping-fast', 'text' => 'Quản lý Xuất Hàng'], // Tương tự
    'stock_transfer.php' => ['icon' => 'fas fa-random', 'text' => 'Điều chuyển Kho'],
    'reports_manager.php' => ['icon' => 'fas fa-file-alt', 'text' => 'Báo cáo Kho']
    // Manager có thể không có quyền quản lý người dùng, sản phẩm (master data), cấu hình hệ thống
];
?>
<!-- Sidebar Manager -->
<div class="bg-dark border-end" id="sidebar-wrapper-manager">
    <div class="sidebar-heading bg-dark text-white text-center py-3">
        <i class="fas fa-tasks me-2"></i><strong>QL Kho - Manager</strong>
    </div>
    <div class="list-group list-group-flush">
        <?php foreach ($menu_items_manager as $url => $item): ?>
            <a href="<?php echo $url; ?>" class="list-group-item list-group-item-action list-group-item-dark p-3 <?php echo ($current_page_manager == $url) ? 'active' : ''; ?>">
                <i class="<?php echo $item['icon']; ?> me-2"></i><?php echo $item['text']; ?>
            </a>
        <?php endforeach; ?>
    </div>
</div>
<!-- /#sidebar-wrapper-manager -->