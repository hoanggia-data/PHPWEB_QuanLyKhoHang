<?php
$page_title = "Quản lý Xuất Hàng (Manager)";
require_once '../db_connect.php';
require_once 'includes/header_manager.php'; // Header của manager

// Xử lý thông báo
$message = ''; $message_type = '';
if (isset($_SESSION['message'])) {
    $message = $_SESSION['message']; $message_type = $_SESSION['message_type'];
    unset($_SESSION['message']); unset($_SESSION['message_type']);
}

// --- Thống kê Xuất Hàng ---
$pending_so_count = 0; // SO đang chờ xử lý (Pending)
$ready_to_ship_so_count = 0; // SO sẵn sàng để xuất (Ready to Ship)

if ($conn) {
    // Đếm SO chờ xử lý
    $sql_pending_so_m = "SELECT COUNT(*) as count FROM sales_orders WHERE status = 'Pending'";
    $result_pso_m = $conn->query($sql_pending_so_m);
    if ($result_pso_m) $pending_so_count = $result_pso_m->fetch_assoc()['count'] ?? 0;

    // Đếm SO sẵn sàng xuất
    $sql_ready_so_m = "SELECT COUNT(*) as count FROM sales_orders WHERE status = 'Ready to Ship'";
    $result_rso_m = $conn->query($sql_ready_so_m);
    if ($result_rso_m) $ready_to_ship_so_count = $result_rso_m->fetch_assoc()['count'] ?? 0;
}

// --- Lấy danh sách SO gần đây (ví dụ 5 SO) ---
$recent_sos = [];
$limit_recent_so_m = 5;
$sql_recent_so_m = "SELECT so.so_id, so.so_number, c.customer_name, so.order_date, so.total_amount, so.status
                    FROM sales_orders so
                    LEFT JOIN customers c ON so.customer_id = c.customer_id
                    ORDER BY so.order_date DESC, so.so_id DESC
                    LIMIT ?";
$stmt_recent_so_m = $conn->prepare($sql_recent_so_m);
if ($stmt_recent_so_m) {
    $stmt_recent_so_m->bind_param("i", $limit_recent_so_m);
    $stmt_recent_so_m->execute();
    $result_recent_so_m = $stmt_recent_so_m->get_result();
    while ($row = $result_recent_so_m->fetch_assoc()) {
        $recent_sos[] = $row;
    }
    $stmt_recent_so_m->close();
}

// --- Lấy danh sách Shipments gần đây (ví dụ 5 Shipments) ---
$recent_shipments = [];
$limit_recent_ship_m = 5;
$sql_recent_ship_m = "SELECT sh.shipment_id, sh.shipment_number, so.so_number, c.customer_name, sh.shipment_date, sh.carrier_name, sh.tracking_number
                      FROM shipments sh
                      LEFT JOIN sales_orders so ON sh.so_id = so.so_id
                      LEFT JOIN customers c ON sh.customer_id = c.customer_id -- Hoặc c ON so.customer_id = c.customer_id
                      ORDER BY sh.shipment_date DESC, sh.shipment_id DESC
                      LIMIT ?";
$stmt_recent_ship_m = $conn->prepare($sql_recent_ship_m);
if ($stmt_recent_ship_m) {
    $stmt_recent_ship_m->bind_param("i", $limit_recent_ship_m);
    $stmt_recent_ship_m->execute();
    $result_recent_ship_m = $stmt_recent_ship_m->get_result();
    while ($row = $result_recent_ship_m->fetch_assoc()) {
        $recent_shipments[] = $row;
    }
    $stmt_recent_ship_m->close();
}
?>

<div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
    <h1 class="h2"><?php echo htmlspecialchars($page_title); ?></h1>
    <div class="btn-toolbar mb-2 mb-md-0">
        <a href="../admin/sales_order_form.php?action=add" class="btn btn-success btn-sm me-2">
            <i class="fas fa-plus me-1"></i> Yêu cầu/Tạo SO Mới
        </a>
        <a href="../admin/shipment_form.php" class="btn btn-primary btn-sm">
            <i class="fas fa-shipping-fast me-1"></i> Tạo Phiếu Xuất Kho
        </a>
    </div>
</div>

<?php if ($message): ?>
<div class="alert alert-<?php echo $message_type === 'success' ? 'success' : 'danger'; ?> alert-dismissible fade show" role="alert">
    <?php echo htmlspecialchars($message); ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
</div>
<?php endif; ?>

<!-- Cards Thống kê Xuất Hàng -->
<div class="row">
    <div class="col-xl-6 col-md-6 mb-4">
        <div class="card border-start border-primary border-4 shadow h-100 py-2">
            <div class="card-body">
                <div class="row no-gutters align-items-center">
                    <div class="col">
                        <div class="text-xs fw-bold text-primary text-uppercase mb-1">SO Chờ Xử Lý</div>
                        <div class="h5 mb-0 fw-bold text-gray-800"><?php echo $pending_so_count; ?></div>
                    </div>
                    <div class="col-auto">
                        <i class="fas fa-tasks fa-2x text-gray-300"></i>
                    </div>
                </div>
            </div>
            <a href="../admin/sales_orders.php?status=Pending" class="card-footer text-primary small" target="_blank">
                Xem chi tiết <i class="fas fa-arrow-circle-right"></i>
            </a>
        </div>
    </div>
    <div class="col-xl-6 col-md-6 mb-4">
        <div class="card border-start border-success border-4 shadow h-100 py-2">
            <div class="card-body">
                <div class="row no-gutters align-items-center">
                    <div class="col">
                        <div class="text-xs fw-bold text-success text-uppercase mb-1">SO Sẵn Sàng Xuất</div>
                        <div class="h5 mb-0 fw-bold text-gray-800"><?php echo $ready_to_ship_so_count; ?></div>
                    </div>
                    <div class="col-auto">
                        <i class="fas fa-box-check fa-2x text-gray-300"></i> <!-- Font Awesome 6: fa-box-check -->
                    </div>
                </div>
            </div>
             <a href="../admin/sales_orders.php?status=Ready+to+Ship" class="card-footer text-success small" target="_blank">
                Xem chi tiết <i class="fas fa-arrow-circle-right"></i>
            </a>
        </div>
    </div>
</div>


<!-- Danh sách SO Gần Đây -->
<div class="card shadow mb-4">
    <div class="card-header py-3 d-flex flex-row align-items-center justify-content-between">
        <h6 class="m-0 fw-bold text-primary">Đơn Đặt Hàng Bán Gần Đây</h6>
        <a href="../admin/sales_orders.php" class="btn btn-outline-primary btn-sm" target="_blank">Xem tất cả SO <i class="fas fa-angle-right"></i></a>
    </div>
    <div class="card-body">
        <?php if (!empty($recent_sos)): ?>
        <div class="table-responsive">
            <table class="table table-hover table-sm">
                <thead>
                    <tr>
                        <th>Số SO</th>
                        <th>Khách hàng</th>
                        <th>Ngày đặt</th>
                        <th class="text-end">Tổng tiền</th>
                        <th>Trạng thái</th>
                        <th class="text-center">Hành động</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($recent_sos as $so): ?>
                    <tr>
                        <td><a href="../admin/sales_order_view.php?id=<?php echo $so['so_id']; ?>" target="_blank"><?php echo htmlspecialchars($so['so_number']); ?></a></td>
                        <td><?php echo htmlspecialchars($so['customer_name'] ?? 'Khách lẻ'); ?></td>
                        <td><?php echo date("d/m/Y", strtotime($so['order_date'])); ?></td>
                        <td class="text-end"><?php echo number_format($so['total_amount'], 0, ',', '.'); ?>đ</td>
                        <td>
                            <span class="badge bg-<?php /* ... (logic màu status SO như ở trang SO của admin) ... */
                                switch ($so['status']) {
                                    case 'Pending': echo 'secondary'; break;
                                    case 'Processing': echo 'info'; break;
                                    case 'Ready to Ship': echo 'primary'; break;
                                    case 'Partially Shipped': echo 'warning'; break;
                                    case 'Shipped': echo 'success'; break;
                                    case 'Delivered': echo 'dark'; break;
                                    case 'Cancelled': echo 'danger'; break;
                                    default: echo 'light';
                                }
                            ?>"><?php echo htmlspecialchars(ucfirst(str_replace('_', ' ', $so['status']))); ?></span>
                        </td>
                        <td class="text-center">
                            <a href="../admin/sales_order_view.php?id=<?php echo $so['so_id']; ?>" class="btn btn-outline-info btn-sm" title="Xem chi tiết SO" target="_blank"><i class="fas fa-eye"></i></a>
                            <?php if ($so['status'] === 'Pending'): ?>
                                <!-- Nút "Bắt đầu xử lý" - cần logic cập nhật status SO -->
                                <a href="process_so.php?id=<?php echo $so['so_id']; ?>&action=start_processing" class="btn btn-outline-primary btn-sm" title="Bắt đầu xử lý đơn hàng"><i class="fas fa-play-circle"></i></a>
                            <?php elseif ($so['status'] === 'Processing'): ?>
                                <!-- Nút "Hoàn tất chuẩn bị" - cần logic cập nhật status SO -->
                                <a href="process_so.php?id=<?php echo $so['so_id']; ?>&action=ready_to_ship" class="btn btn-outline-success btn-sm" title="Hoàn tất chuẩn bị, sẵn sàng xuất"><i class="fas fa-check-circle"></i></a>
                            <?php elseif ($so['status'] === 'Ready to Ship' || $so['status'] === 'Partially Shipped'): ?>
                                <a href="../admin/shipment_form.php?so_id=<?php echo $so['so_id']; ?>" class="btn btn-outline-success btn-sm" title="Tạo Phiếu Xuất Kho" target="_blank"><i class="fas fa-shipping-fast"></i></a>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php else: ?><p class="text-center text-muted">Không có đơn hàng bán nào gần đây.</p><?php endif; ?>
    </div>
</div>


<!-- Danh sách Phiếu Xuất Kho Gần Đây -->
<div class="card shadow mb-4">
    <div class="card-header py-3 d-flex flex-row align-items-center justify-content-between">
        <h6 class="m-0 fw-bold text-primary">Phiếu Xuất Kho Gần Đây</h6>
        <a href="../admin/shipments.php" class="btn btn-outline-primary btn-sm" target="_blank">Xem tất cả Phiếu Xuất <i class="fas fa-angle-right"></i></a>
    </div>
    <div class="card-body">
        <?php if (!empty($recent_shipments)): ?>
        <div class="table-responsive">
            <table class="table table-hover table-sm">
                <thead>
                    <tr>
                        <th>Số Phiếu Xuất</th>
                        <th>Số SO</th>
                        <th>Khách hàng</th>
                        <th>Ngày xuất</th>
                        <th>Vận đơn</th>
                        <th class="text-center">Hành động</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($recent_shipments as $ship): ?>
                    <tr>
                        <td><a href="../admin/shipment_view.php?id=<?php echo $ship['shipment_id']; ?>" target="_blank"><?php echo htmlspecialchars($ship['shipment_number']); ?></a></td>
                        <td><?php echo htmlspecialchars($ship['so_number'] ?? 'N/A'); ?></td>
                        <td><?php echo htmlspecialchars($ship['customer_name'] ?? 'N/A'); ?></td>
                        <td><?php echo date("d/m/Y H:i", strtotime($ship['shipment_date'])); ?></td>
                        <td><?php echo htmlspecialchars($ship['tracking_number'] ? $ship['carrier_name'] . ': ' . $ship['tracking_number'] : 'N/A'); ?></td>
                        <td class="text-center">
                            <a href="../admin/shipment_view.php?id=<?php echo $ship['shipment_id']; ?>" class="btn btn-outline-info btn-sm" title="Xem chi tiết Phiếu Xuất" target="_blank"><i class="fas fa-eye"></i></a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php else: ?><p class="text-center text-muted">Không có phiếu xuất kho nào gần đây.</p><?php endif; ?>
    </div>
</div>

<?php
if(isset($conn) && $conn) $conn->close();
require_once 'includes/footer_manager.php';
?>