<?php
// staff/includes/sidebar_staff.php
// Biến $current_page_staff được định nghĩa trong header_staff.php
$menu_items_staff = [
    'staff_dashboard.php' => ['icon' => 'fas fa-tachometer-alt', 'text' => 'Bảng điều khiển'],
    'receive_goods.php' => ['icon' => 'fas fa-box-arrow-in-down', 'text' => 'Nhận Hàng Vào Kho'], // FontAwesome 6: box-arrow-in-down
    'pick_pack_ship.php' => ['icon' => 'fas fa-boxes-packing', 'text' => 'Chuẩn bị & Xuất Hàng'], // FontAwesome 6: boxes-packing
    'stock_count.php' => ['icon' => 'fas fa-clipboard-check', 'text' => 'Kiểm Kê Kho'],
    // Nhân viên có thể có link để xem tồn kho (nhưng có thể không phải là trang quản lý chi tiết như của Manager)
    'view_inventory.php' => ['icon' => 'fas fa-search', 'text' => 'Tra Cứu Tồn Kho'], // Trang đơn giản để search
];
?>
<div class="bg-dark border-end" id="sidebar-wrapper-staff">
    <div class="sidebar-heading bg-dark text-white text-center py-3">
        <i class="fas fa-people-carry-box me-2"></i><strong>NV Kho</strong> <!-- FontAwesome 6: people-carry-box -->
    </div>
    <div class="list-group list-group-flush">
        <?php foreach ($menu_items_staff as $url => $item): ?>
            <a href="<?php echo $url; ?>" class="list-group-item list-group-item-action list-group-item-dark p-3 <?php echo ($current_page_staff == $url) ? 'active' : ''; ?>">
                <i class="<?php echo $item['icon']; ?> me-2"></i><?php echo $item['text']; ?>
            </a>
        <?php endforeach; ?>
    </div>
</div>