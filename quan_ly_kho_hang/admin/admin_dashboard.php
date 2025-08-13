<?php
$page_title = "Admin Dashboard"; // Đặt tiêu đề cho trang này
require_once '../db_connect.php'; // Kết nối CSDL, điều chỉnh đường dẫn nếu cần
require_once 'includes/header.php'; // Include header, đã có kiểm tra session

// Lấy một vài số liệu thống kê cơ bản (ví dụ)
$total_users = 0;
$total_products = 0;
$pending_orders = 0;
$low_stock_products = 0;

if ($conn) { // Kiểm tra kết nối trước khi truy vấn
    $sql_users_count = "SELECT COUNT(*) as total_users FROM users WHERE is_active = TRUE";
    $result_users = $conn->query($sql_users_count);
    if ($result_users && $result_users->num_rows > 0) {
        $total_users = $result_users->fetch_assoc()['total_users'];
    }

    $sql_products_count = "SELECT COUNT(*) as total_products FROM products";
    $result_products = $conn->query($sql_products_count);
    if ($result_products && $result_products->num_rows > 0) {
        $total_products = $result_products->fetch_assoc()['total_products'];
    }

    // Giả sử có bảng sales_orders
    $sql_pending_orders = "SELECT COUNT(*) as pending_orders FROM sales_orders WHERE status = 'Pending'";
    $result_pending_orders = $conn->query($sql_pending_orders);
    if ($result_pending_orders && $result_pending_orders->num_rows > 0) {
        $pending_orders = $result_pending_orders->fetch_assoc()['pending_orders'];
    }

    // Đếm sản phẩm sắp hết hàng (tồn kho < mức tồn kho tối thiểu)
    $sql_low_stock = "SELECT COUNT(p.product_id) as low_stock_count
                      FROM products p
                      JOIN inventory i ON p.product_id = i.product_id
                      WHERE i.quantity_on_hand < p.min_stock_level AND p.min_stock_level > 0";
    $result_low_stock = $conn->query($sql_low_stock);
    if ($result_low_stock && $result_low_stock->num_rows > 0) {
        $low_stock_products = $result_low_stock->fetch_assoc()['low_stock_count'];
    }

    // $conn->close(); // Không đóng ở đây nếu còn dùng $conn ở dưới hoặc trong footer
} else {
    // Xử lý lỗi kết nối CSDL nếu cần
    echo "<div class='alert alert-danger'>Không thể kết nối đến cơ sở dữ liệu.</div>";
}
?>

<!-- Phần nội dung chính của trang Dashboard -->
<div class="row">
    <div class="col-lg-12">
        <h1 class="h3 mb-4 text-gray-800">Bảng điều khiển Admin</h1>
    </div>
</div>

<!-- Cards thống kê -->
<div class="row">
    <!-- Card Người Dùng -->
    <div class="col-xl-3 col-md-6 mb-4">
        <div class="card border-start border-primary border-4 shadow h-100 py-2 card-dashboard">
            <div class="card-body">
                <div class="row no-gutters align-items-center">
                    <div class="col">
                        <div class="text-xs fw-bold text-primary text-uppercase mb-1">Người Dùng</div>
                        <div class="h5 mb-0 fw-bold text-gray-800"><?php echo $total_users; ?></div>
                    </div>
                    <div class="col-auto">
                        <i class="fas fa-users fa-2x text-gray-300 card-icon"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Card Sản Phẩm -->
    <div class="col-xl-3 col-md-6 mb-4">
        <div class="card border-start border-success border-4 shadow h-100 py-2 card-dashboard">
            <div class="card-body">
                <div class="row no-gutters align-items-center">
                    <div class="col">
                        <div class="text-xs fw-bold text-success text-uppercase mb-1">Tổng Sản Phẩm</div>
                        <div class="h5 mb-0 fw-bold text-gray-800"><?php echo $total_products; ?></div>
                    </div>
                    <div class="col-auto">
                        <i class="fas fa-box-open fa-2x text-gray-300 card-icon"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Card Đơn Hàng Chờ Xử Lý -->
    <div class="col-xl-3 col-md-6 mb-4">
        <div class="card border-start border-warning border-4 shadow h-100 py-2 card-dashboard">
            <div class="card-body">
                <div class="row no-gutters align-items-center">
                    <div class="col">
                        <div class="text-xs fw-bold text-warning text-uppercase mb-1">Đơn Hàng Chờ</div>
                        <div class="h5 mb-0 fw-bold text-gray-800"><?php echo $pending_orders; ?></div>
                    </div>
                    <div class="col-auto">
                        <i class="fas fa-clipboard-list fa-2x text-gray-300 card-icon"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Card Sản Phẩm Sắp Hết Hàng -->
    <div class="col-xl-3 col-md-6 mb-4">
        <div class="card border-start border-danger border-4 shadow h-100 py-2 card-dashboard">
            <div class="card-body">
                <div class="row no-gutters align-items-center">
                    <div class="col">
                        <div class="text-xs fw-bold text-danger text-uppercase mb-1">Sản Phẩm Sắp Hết</div>
                        <div class="h5 mb-0 fw-bold text-gray-800"><?php echo $low_stock_products; ?></div>
                    </div>
                    <div class="col-auto">
                        <i class="fas fa-exclamation-triangle fa-2x text-gray-300 card-icon"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div> <!-- End Row Cards -->

<!-- Row: Biểu đồ và Hoạt động gần đây -->
<div class="row">
    <div class="col-xl-8 col-lg-7">
        <div class="card shadow mb-4">
            <div class="card-header py-3 d-flex flex-row align-items-center justify-content-between">
                <h6 class="m-0 fw-bold text-primary">Biểu đồ Tăng trưởng Doanh thu (Ví dụ)</h6>
                <div class="dropdown no-arrow">
                    <a class="dropdown-toggle" href="#" role="button" id="dropdownMenuLink" data-bs-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                        <i class="fas fa-ellipsis-v fa-sm fa-fw text-gray-400"></i>
                    </a>
                    <div class="dropdown-menu dropdown-menu-end shadow animated--fade-in" aria-labelledby="dropdownMenuLink">
                        <div class="dropdown-header">Tùy chọn:</div>
                        <a class="dropdown-item" href="#">7 ngày qua</a>
                        <a class="dropdown-item" href="#">30 ngày qua</a>
                        <div class="dropdown-divider"></div>
                        <a class="dropdown-item" href="#">Tùy chỉnh</a>
                    </div>
                </div>
            </div>
            <div class="card-body">
                <div class="chart-area" style="height: 320px;">
                    <!-- Chỗ này có thể nhúng Chart.js hoặc thư viện biểu đồ khác -->
                    <canvas id="myAreaChart"></canvas>
                    <p class="text-center mt-3 small text-muted"><em>(Cần tích hợp Chart.js và dữ liệu thực tế)</em></p>
                </div>
            </div>
        </div>
    </div>

    <div class="col-xl-4 col-lg-5">
        <div class="card shadow mb-4">
            <div class="card-header py-3">
                <h6 class="m-0 fw-bold text-primary">Hoạt Động Gần Đây</h6>
            </div>
            <div class="card-body" style="max-height: 380px; overflow-y: auto;">
                <?php
                // Ví dụ lấy hoạt động gần đây (cần bảng stock_movements hoặc audit_logs)
                $recent_activities = [];
                if ($conn) {
                    $sql_activities = "SELECT sm.movement_type, p.product_name, sm.quantity_changed, sm.movement_date, u.username
                                       FROM stock_movements sm
                                       LEFT JOIN products p ON sm.product_id = p.product_id
                                       LEFT JOIN users u ON sm.user_id = u.user_id
                                       ORDER BY sm.movement_date DESC LIMIT 5";
                    $result_activities = $conn->query($sql_activities);
                    if ($result_activities && $result_activities->num_rows > 0) {
                        while ($row = $result_activities->fetch_assoc()) {
                            $recent_activities[] = $row;
                        }
                    }
                }

                if (!empty($recent_activities)): ?>
                    <ul class="list-group list-group-flush">
                        <?php foreach ($recent_activities as $activity):
                            $action_text = '';
                            $icon_class = 'fas fa-info-circle text-secondary';
                            switch ($activity['movement_type']) {
                                case 'PurchaseReceive':
                                    $action_text = "Nhập kho " . abs($activity['quantity_changed']) . " SP '" . htmlspecialchars($activity['product_name']) . "'";
                                    $icon_class = 'fas fa-arrow-down text-success';
                                    break;
                                case 'SalesShipment':
                                    $action_text = "Xuất kho " . abs($activity['quantity_changed']) . " SP '" . htmlspecialchars($activity['product_name']) . "'";
                                    $icon_class = 'fas fa-arrow-up text-danger';
                                    break;
                                case 'StockTransfer':
                                    $action_text = "Điều chuyển SP '" . htmlspecialchars($activity['product_name']) . "'";
                                    $icon_class = 'fas fa-exchange-alt text-info';
                                    break;
                                case 'AdjustmentIn':
                                     $action_text = "Điều chỉnh tăng " . abs($activity['quantity_changed']) . " SP '" . htmlspecialchars($activity['product_name']) . "'";
                                     $icon_class = 'fas fa-plus-circle text-success';
                                     break;
                                case 'AdjustmentOut':
                                     $action_text = "Điều chỉnh giảm " . abs($activity['quantity_changed']) . " SP '" . htmlspecialchars($activity['product_name']) . "'";
                                     $icon_class = 'fas fa-minus-circle text-danger';
                                     break;
                                default:
                                    $action_text = "Hoạt động: " . htmlspecialchars($activity['movement_type']) . " cho '" . htmlspecialchars($activity['product_name']) . "'";
                            }
                        ?>
                        <li class="list-group-item d-flex justify-content-between align-items-start">
                            <div class="ms-2 me-auto">
                                <div class="fw-bold"><i class="<?php echo $icon_class; ?> me-2"></i><?php echo $action_text; ?></div>
                                <small class="text-muted">
                                    <?php echo htmlspecialchars($activity['username'] ?? 'Hệ thống'); ?> -
                                    <?php echo date("d/m/Y H:i", strtotime($activity['movement_date'])); ?>
                                </small>
                            </div>
                        </li>
                        <?php endforeach; ?>
                    </ul>
                <?php else: ?>
                    <p class="text-muted text-center">Không có hoạt động nào gần đây.</p>
                <?php endif; ?>
                 <?php if($conn) $conn->close(); // Đóng kết nối ở cuối nếu được mở ?>
            </div>
             <div class="card-footer text-center">
                <a href="activity_log.php" class="small">Xem tất cả hoạt động →</a> <!-- Cần tạo trang activity_log.php -->
            </div>
        </div>
    </div>
</div> <!-- End Row Charts & Activities -->

<?php
// Thêm Chart.js nếu bạn muốn sử dụng biểu đồ
// $page_scripts[] = 'https://cdn.jsdelivr.net/npm/chart.js';
// $page_scripts[] = 'assets/js/dashboard-charts.js'; // File JS riêng cho biểu đồ dashboard

require_once 'includes/footer.php'; // Include footer
?>