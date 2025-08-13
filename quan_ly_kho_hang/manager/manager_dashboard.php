<?php
// manager/manager_dashboard.php
$page_title = "Manager Dashboard"; // Đặt tiêu đề cho trang
require_once '../db_connect.php';   // Kết nối CSDL (điều chỉnh đường dẫn)
require_once 'includes/header_manager.php'; // Include header của manager

// Ví dụ: Lấy một số liệu thống kê kho hàng cho manager
$total_pending_so = 0; // Số đơn hàng bán đang chờ xử lý
$low_stock_items_count = 0; // Số sản phẩm sắp hết hàng
$recent_stock_movements = 5; // Số hoạt động kho gần đây cần hiển thị

if ($conn) {
    // Đếm SO đang chờ xử lý hoặc đang xử lý
    $sql_pending_so = "SELECT COUNT(*) as count FROM sales_orders WHERE status IN ('Pending', 'Processing')";
    $result_ps = $conn->query($sql_pending_so);
    if ($result_ps) $total_pending_so = $result_ps->fetch_assoc()['count'] ?? 0;

    // Đếm sản phẩm sắp hết hàng (tồn kho < mức tồn kho tối thiểu)
    // Cần join inventory và products
    $sql_low_stock = "SELECT COUNT(DISTINCT p.product_id) as count
                      FROM products p
                      JOIN inventory i ON p.product_id = i.product_id
                      WHERE i.quantity_on_hand < p.min_stock_level AND p.min_stock_level > 0
                      GROUP BY p.product_id, p.min_stock_level
                      HAVING SUM(i.quantity_on_hand) < p.min_stock_level"; // Đảm bảo tổng tồn kho < min_stock
    $result_ls = $conn->query($sql_low_stock);
    if($result_ls) $low_stock_items_count = $result_ls->num_rows; // Đếm số dòng trả về (mỗi dòng là 1 SP sắp hết)


    // Lấy các hoạt động kho gần đây (nhập, xuất, điều chỉnh)
    $recent_movements_data = [];
    $sql_recent_mv = "SELECT sm.movement_type, p.product_name, sm.quantity_changed, sm.movement_date, u.username
                      FROM stock_movements sm
                      LEFT JOIN products p ON sm.product_id = p.product_id
                      LEFT JOIN users u ON sm.user_id = u.user_id
                      ORDER BY sm.movement_date DESC LIMIT ?";
    $stmt_rm = $conn->prepare($sql_recent_mv);
    if($stmt_rm){
        $stmt_rm->bind_param("i", $recent_stock_movements);
        $stmt_rm->execute();
        $res_rm = $stmt_rm->get_result();
        while($row_rm = $res_rm->fetch_assoc()){
            $recent_movements_data[] = $row_rm;
        }
        $stmt_rm->close();
    }
}
?>

<!-- Phần nội dung chính của Manager Dashboard -->
<div class="row">
    <div class="col-lg-12">
        <h1 class="h3 mb-4 text-gray-800">Bảng điều khiển Quản lý Kho</h1>
    </div>
</div>

<!-- Cards thống kê -->
<div class="row">
    <!-- Card Đơn hàng bán chờ xử lý -->
    <div class="col-xl-4 col-md-6 mb-4">
        <div class="card border-start border-info border-4 shadow h-100 py-2 card-dashboard-manager">
            <div class="card-body">
                <div class="row no-gutters align-items-center">
                    <div class="col">
                        <div class="text-xs fw-bold text-info text-uppercase mb-1">Đơn hàng bán chờ xử lý</div>
                        <div class="h5 mb-0 fw-bold text-gray-800"><?php echo $total_pending_so; ?></div>
                    </div>
                    <div class="col-auto">
                        <i class="fas fa-file-invoice-dollar fa-2x text-gray-300 card-icon"></i>
                    </div>
                </div>
            </div>
             <a href="sales_orders.php" class="card-footer text-info small">Xem chi tiết <i class="fas fa-arrow-circle-right"></i></a>
        </div>
    </div>

    <!-- Card Sản phẩm sắp hết hàng -->
    <div class="col-xl-4 col-md-6 mb-4">
        <div class="card border-start border-danger border-4 shadow h-100 py-2 card-dashboard-manager">
            <div class="card-body">
                <div class="row no-gutters align-items-center">
                    <div class="col">
                        <div class="text-xs fw-bold text-danger text-uppercase mb-1">Sản phẩm sắp hết hàng</div>
                        <div class="h5 mb-0 fw-bold text-gray-800"><?php echo $low_stock_items_count; ?></div>
                    </div>
                    <div class="col-auto">
                        <i class="fas fa-exclamation-triangle fa-2x text-gray-300 card-icon"></i>
                    </div>
                </div>
            </div>
             <a href="inventory_manager.php?filter=low_stock" class="card-footer text-danger small">Xem chi tiết <i class="fas fa-arrow-circle-right"></i></a>
        </div>
    </div>

    <!-- Card: Số lượng đơn nhập hàng đang chờ (Ví dụ) -->
    <?php
        $pending_po_count = 0;
        if ($conn) {
            $sql_pending_po = "SELECT COUNT(*) as count FROM purchase_orders WHERE status IN ('Pending Approval', 'Approved')";
            $result_ppo = $conn->query($sql_pending_po);
            if ($result_ppo) $pending_po_count = $result_ppo->fetch_assoc()['count'] ?? 0;
        }
    ?>
    <div class="col-xl-4 col-md-6 mb-4">
        <div class="card border-start border-warning border-4 shadow h-100 py-2 card-dashboard-manager">
            <div class="card-body">
                <div class="row no-gutters align-items-center">
                    <div class="col">
                        <div class="text-xs fw-bold text-warning text-uppercase mb-1">Đơn nhập hàng chờ nhận</div>
                        <div class="h5 mb-0 fw-bold text-gray-800"><?php echo $pending_po_count; ?></div>
                    </div>
                    <div class="col-auto">
                        <i class="fas fa-dolly fa-2x text-gray-300 card-icon"></i>
                    </div>
                </div>
            </div>
            <a href="purchase_orders.php" class="card-footer text-warning small">Xem chi tiết <i class="fas fa-arrow-circle-right"></i></a>
        </div>
    </div>
</div> <!-- End Row Cards -->


<!-- Row: Hoạt động kho gần đây và Biểu đồ (ví dụ) -->
<div class="row">
    <div class="col-lg-7 mb-4">
        <div class="card shadow">
            <div class="card-header py-3">
                <h6 class="m-0 fw-bold text-primary">Hoạt Động Kho Gần Đây</h6>
            </div>
            <div class="card-body" style="max-height: 400px; overflow-y: auto;">
                <?php if (!empty($recent_movements_data)): ?>
                    <ul class="list-group list-group-flush">
                        <?php foreach ($recent_movements_data as $activity):
                            $action_text_manager = '';
                            $icon_class_manager = 'fas fa-info-circle text-secondary';
                            $qty_display = abs($activity['quantity_changed']);
                            switch ($activity['movement_type']) {
                                case 'PurchaseReceive': $action_text_manager = "Nhập {$qty_display} SP '" . htmlspecialchars($activity['product_name']) . "'"; $icon_class_manager = 'fas fa-arrow-down text-success'; break;
                                case 'SalesShipment': $action_text_manager = "Xuất {$qty_display} SP '" . htmlspecialchars($activity['product_name']) . "'"; $icon_class_manager = 'fas fa-arrow-up text-danger'; break;
                                case 'StockTransfer': $action_text_manager = "Điều chuyển {$qty_display} SP '" . htmlspecialchars($activity['product_name']) . "'"; $icon_class_manager = 'fas fa-exchange-alt text-info'; break;
                                case 'AdjustmentIn': $action_text_manager = "Điều chỉnh tăng {$qty_display} SP '" . htmlspecialchars($activity['product_name']) . "'"; $icon_class_manager = 'fas fa-plus-circle text-primary'; break;
                                case 'AdjustmentOut': $action_text_manager = "Điều chỉnh giảm {$qty_display} SP '" . htmlspecialchars($activity['product_name']) . "'"; $icon_class_manager = 'fas fa-minus-circle text-warning'; break;
                                default: $action_text_manager = htmlspecialchars($activity['movement_type']) . " {$qty_display} SP '" . htmlspecialchars($activity['product_name']) . "'";
                            }
                        ?>
                        <li class="list-group-item d-flex justify-content-between align-items-start py-2">
                            <div class="ms-2 me-auto">
                                <div class="fw-normal small"><i class="<?php echo $icon_class_manager; ?> me-2"></i><?php echo $action_text_manager; ?></div>
                                <small class="text-muted">
                                    <?php echo htmlspecialchars($activity['username'] ?? 'Hệ thống'); ?> -
                                    <?php echo date("d/m H:i", strtotime($activity['movement_date'])); ?>
                                </small>
                            </div>
                        </li>
                        <?php endforeach; ?>
                    </ul>
                <?php else: ?>
                    <p class="text-muted text-center my-3">Không có hoạt động nào gần đây.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-lg-5 mb-4">
        <div class="card shadow">
            <div class="card-header py-3">
                <h6 class="m-0 fw-bold text-primary">Tình trạng Tồn Kho (Ví dụ)</h6>
            </div>
            <div class="card-body">
                <!-- Chỗ này có thể nhúng biểu đồ tròn về tỷ lệ các nhóm hàng tồn kho, hoặc top 5 sản phẩm tồn nhiều nhất -->
                <canvas id="inventoryStatusChart" style="max-height: 350px;"></canvas>
                <p class="text-center mt-2 small text-muted"><em>(Cần tích hợp Chart.js và dữ liệu thực tế)</em></p>
            </div>
        </div>
    </div>
</div>

<?php
// Thêm Chart.js nếu bạn muốn sử dụng biểu đồ
// $page_scripts_manager[] = 'https://cdn.jsdelivr.net/npm/chart.js';
// $page_scripts_manager[] = 'assets/js/manager-charts.js'; // File JS riêng cho biểu đồ manager

if($conn) $conn->close(); // Đóng kết nối ở cuối
require_once 'includes/footer_manager.php'; // Include footer của manager
?>