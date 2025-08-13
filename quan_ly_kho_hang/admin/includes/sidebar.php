<?php
// sidebar.php
// Biến $current_page được định nghĩa trong header.php
$menu_items = [
    'admin_dashboard.php' => ['icon' => 'fas fa-tachometer-alt', 'text' => 'Dashboard'],
    'users.php' => ['icon' => 'fas fa-users-cog', 'text' => 'Quản lý Người Dùng'],
    '#productManagement' => [
        'icon' => 'fas fa-box-open', 'text' => 'Quản lý Sản Phẩm', 'is_dropdown' => true,
        'submenu' => [
            'products.php' => 'Sản phẩm',
            'categories.php' => 'Danh mục',
            'suppliers.php' => 'Nhà cung cấp',
        ]
    ],
    'inventory.php' => ['icon' => 'fas fa-pallet', 'text' => 'Quản lý Tồn Kho'],
    '#purchaseManagement' => [
        'icon' => 'fas fa-dolly-flatbed', 'text' => 'Quản lý Nhập Hàng', 'is_dropdown' => true,
        'submenu' => [
            'purchase_orders.php' => 'Đơn đặt hàng mua',
            'goods_received.php' => 'Phiếu nhập kho',
        ]
    ],
     '#salesManagement' => [
        'icon' => 'fas fa-truck-loading', 'text' => 'Quản lý Xuất Hàng', 'is_dropdown' => true,
        'submenu' => [
            'sales_orders.php' => 'Đơn đặt hàng bán',
            'shipments.php' => 'Phiếu xuất kho',
        ]
    ],
    'reports.php' => ['icon' => 'fas fa-chart-pie', 'text' => 'Báo cáo Thống kê'],
    'settings.php' => ['icon' => 'fas fa-cogs', 'text' => 'Cấu hình Hệ thống']
];
?>
<!-- Sidebar -->
<div class="bg-dark border-end" id="sidebar-wrapper">
    <div class="sidebar-heading bg-dark text-white text-center py-3">
        <i class="fas fa-warehouse me-2"></i><strong>QL Kho</strong>
    </div>
    <div class="list-group list-group-flush">
        <?php foreach ($menu_items as $url => $item): ?>
            <?php if (isset($item['is_dropdown']) && $item['is_dropdown']): ?>
                <?php
                $is_parent_active = false;
                foreach ($item['submenu'] as $sub_url => $sub_text) {
                    if ($current_page == $sub_url) {
                        $is_parent_active = true;
                        break;
                    }
                }
                ?>
                <a class="list-group-item list-group-item-action list-group-item-dark p-3 <?php echo $is_parent_active ? 'active' : ''; ?>"
                   data-bs-toggle="collapse" href="<?php echo $url; ?>" role="button" aria-expanded="<?php echo $is_parent_active ? 'true' : 'false'; ?>" aria-controls="<?php echo ltrim($url, '#'); ?>">
                    <i class="<?php echo $item['icon']; ?> me-2"></i><?php echo $item['text']; ?>
                    <i class="fas fa-chevron-down float-end mt-1"></i>
                </a>
                <div class="collapse <?php echo $is_parent_active ? 'show' : ''; ?>" id="<?php echo ltrim($url, '#'); ?>">
                    <div class="list-group list-group-flush">
                        <?php foreach ($item['submenu'] as $sub_url => $sub_text): ?>
                            <a href="<?php echo $sub_url; ?>" class="list-group-item list-group-item-action list-group-item-dark ps-5 py-2 <?php echo ($current_page == $sub_url) ? 'active-submenu' : ''; ?>">
                                <?php echo $sub_text; ?>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php else: ?>
                <a href="<?php echo $url; ?>" class="list-group-item list-group-item-action list-group-item-dark p-3 <?php echo ($current_page == $url) ? 'active' : ''; ?>">
                    <i class="<?php echo $item['icon']; ?> me-2"></i><?php echo $item['text']; ?>
                </a>
            <?php endif; ?>
        <?php endforeach; ?>
    </div>
</div>
<!-- /#sidebar-wrapper -->