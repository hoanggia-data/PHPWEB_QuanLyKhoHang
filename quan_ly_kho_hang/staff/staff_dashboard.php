<?php
// staff/staff_dashboard.php
$page_title = "Bảng điều khiển Nhân viên Kho";
require_once '../db_connect.php';
require_once 'includes/header_staff.php';

// --- Thống kê cho Staff ---
$pos_to_receive_count = 0; // Số PO đang chờ nhận hàng
$sos_to_process_count = 0; // Số SO đang chờ xử lý hoặc đang chuẩn bị
$stock_counts_pending_approval = 0; // Số phiếu kiểm kê chờ duyệt (nếu có quy trình này)

if ($conn) {
    // PO chờ nhận
    $sql_pos_rec = "SELECT COUNT(*) as count FROM purchase_orders WHERE status IN ('Approved', 'Partially Received')";
    $res_pos_rec = $conn->query($sql_pos_rec);
    if ($res_pos_rec) $pos_to_receive_count = $res_pos_rec->fetch_assoc()['count'] ?? 0;

    // SO chờ xử lý/chuẩn bị
    $sql_sos_proc = "SELECT COUNT(*) as count FROM sales_orders WHERE status IN ('Pending', 'Processing')";
    $res_sos_proc = $conn->query($sql_sos_proc);
    if ($res_sos_proc) $sos_to_process_count = $res_sos_proc->fetch_assoc()['count'] ?? 0;

    // (Tùy chọn) Phiếu kiểm kê chờ duyệt
    // $sql_sc_pending = "SELECT COUNT(*) as count FROM stock_takes WHERE status = 'Pending Approval'"; // Giả sử có bảng stock_takes
    // $res_sc_pending = $conn->query($sql_sc_pending);
    // if ($res_sc_pending) $stock_counts_pending_approval = $res_sc_pending->fetch_assoc()['count'] ?? 0;
}

// --- Lấy danh sách công việc cần làm (ví dụ) ---
// Ví dụ: 3 PO gần nhất cần nhận hàng
$tasks_receive = [];
$sql_tasks_rec = "SELECT po.po_id, po.po_number, s.supplier_name, po.expected_delivery_date
                  FROM purchase_orders po
                  LEFT JOIN suppliers s ON po.supplier_id = s.supplier_id
                  WHERE po.status IN ('Approved', 'Partially Received')
                  ORDER BY po.expected_delivery_date ASC, po.po_id ASC LIMIT 3";
$res_tasks_rec = $conn->query($sql_tasks_rec);
if($res_tasks_rec) while($row=$res_tasks_rec->fetch_assoc()) $tasks_receive[] = $row;

// Ví dụ: 3 SO gần nhất cần chuẩn bị hàng
$tasks_pick_pack = [];
$sql_tasks_pp = "SELECT so.so_id, so.so_number, c.customer_name, so.order_date
                 FROM sales_orders so
                 LEFT JOIN customers c ON so.customer_id = c.customer_id
                 WHERE so.status IN ('Pending', 'Processing')
                 ORDER BY so.order_date ASC, so.so_id ASC LIMIT 3";
$res_tasks_pp = $conn->query($sql_tasks_pp);
if($res_tasks_pp) while($row=$res_tasks_pp->fetch_assoc()) $tasks_pick_pack[] = $row;

?>

<div class="row">
    <div class="col-lg-12">
        <h1 class="h3 mb-4 text-gray-800">Bảng điều khiển Công việc Kho</h1>
        <p>Chào mừng <?php echo $full_name_staff; ?>, đây là các công việc đang chờ bạn xử lý.</p>
    </div>
</div>

<!-- Cards Thống kê Công việc -->
<div class="row">
    <div class="col-xl-4 col-md-6 mb-4">
        <div class="card border-start border-success border-4 shadow h-100 py-2">
            <div class="card-body">
                <div class="row no-gutters align-items-center">
                    <div class="col">
                        <div class="text-xs fw-bold text-success text-uppercase mb-1">Đơn Hàng Chờ Nhận</div>
                        <div class="h5 mb-0 fw-bold text-gray-800"><?php echo $pos_to_receive_count; ?></div>
                    </div>
                    <div class="col-auto"><i class="fas fa-parachute-box fa-2x text-gray-300"></i></div> <!-- parachute-box -->
                </div>
            </div>
            <a href="receive_goods.php" class="card-footer text-success small">
                Đến trang Nhận Hàng <i class="fas fa-arrow-circle-right"></i>
            </a>
        </div>
    </div>
    <div class="col-xl-4 col-md-6 mb-4">
        <div class="card border-start border-primary border-4 shadow h-100 py-2">
            <div class="card-body">
                <div class="row no-gutters align-items-center">
                    <div class="col">
                        <div class="text-xs fw-bold text-primary text-uppercase mb-1">Đơn Hàng Cần Chuẩn Bị</div>
                        <div class="h5 mb-0 fw-bold text-gray-800"><?php echo $sos_to_process_count; ?></div>
                    </div>
                    <div class="col-auto"><i class="fas fa-dolly-box fa-2x text-gray-300"></i></div> <!-- dolly-box -->
                </div>
            </div>
            <a href="pick_pack_ship.php" class="card-footer text-primary small">
                Đến trang Chuẩn bị hàng <i class="fas fa-arrow-circle-right"></i>
            </a>
        </div>
    </div>
    <div class="col-xl-4 col-md-6 mb-4">
        <div class="card border-start border-info border-4 shadow h-100 py-2">
            <div class="card-body">
                <div class="row no-gutters align-items-center">
                    <div class="col">
                        <div class="text-xs fw-bold text-info text-uppercase mb-1">Nhiệm vụ Kiểm Kê</div>
                        <div class="h5 mb-0 fw-bold text-gray-800"><?php echo $stock_counts_pending_approval; ?> <small>(chờ duyệt)</small></div>
                    </div>
                    <div class="col-auto"><i class="fas fa-clipboard-list fa-2x text-gray-300"></i></div>
                </div>
            </div>
             <a href="stock_count.php" class="card-footer text-info small">
                Thực hiện Kiểm kê <i class="fas fa-arrow-circle-right"></i>
            </a>
        </div>
    </div>
</div>


<!-- Danh sách Công việc Cần Làm -->
<div class="row">
    <div class="col-lg-6 mb-4">
        <div class="card shadow">
            <div class="card-header py-3"><h6 class="m-0 fw-bold text-success">Đơn Hàng Cần Nhận Gấp</h6></div>
            <div class="card-body" style="min-height: 250px;">
                <?php if (!empty($tasks_receive)): ?>
                <ul class="list-group list-group-flush">
                    <?php foreach($tasks_receive as $task_r): ?>
                    <li class="list-group-item d-flex justify-content-between align-items-center">
                        <div>
                            <strong>PO: <?php echo htmlspecialchars($task_r['po_number']); ?></strong>
                            <small class="d-block text-muted">NCC: <?php echo htmlspecialchars($task_r['supplier_name']); ?>
                            <?php if($task_r['expected_delivery_date']): ?>
                                - Dự kiến: <?php echo date("d/m", strtotime($task_r['expected_delivery_date'])); ?>
                            <?php endif; ?>
                            </small>
                        </div>
                        <a href="../admin/goods_received_form.php?po_id=<?php echo $task_r['po_id']; ?>" class="btn btn-sm btn-success" target="_blank">Nhận hàng</a>
                    </li>
                    <?php endforeach; ?>
                </ul>
                <?php else: ?><p class="text-center text-muted mt-3">Không có đơn hàng nào cần nhận gấp.</p><?php endif; ?>
            </div>
        </div>
    </div>
    <div class="col-lg-6 mb-4">
        <div class="card shadow">
            <div class="card-header py-3"><h6 class="m-0 fw-bold text-primary">Đơn Hàng Cần Chuẩn Bị Gấp</h6></div>
            <div class="card-body" style="min-height: 250px;">
                 <?php if (!empty($tasks_pick_pack)): ?>
                <ul class="list-group list-group-flush">
                    <?php foreach($tasks_pick_pack as $task_p): ?>
                    <li class="list-group-item d-flex justify-content-between align-items-center">
                        <div>
                            <strong>SO: <?php echo htmlspecialchars($task_p['so_number']); ?></strong>
                            <small class="d-block text-muted">Khách: <?php echo htmlspecialchars($task_p['customer_name'] ?? 'Khách lẻ'); ?>
                             - Đặt: <?php echo date("d/m", strtotime($task_p['order_date'])); ?>
                            </small>
                        </div>
                        <!-- Nút này sẽ link đến trang chi tiết xử lý SO cho staff -->
                        <a href="pick_pack_ship.php?so_id=<?php echo $task_p['so_id']; ?>" class="btn btn-sm btn-primary">Xử lý đơn</a>
                    </li>
                    <?php endforeach; ?>
                </ul>
                <?php else: ?><p class="text-center text-muted mt-3">Không có đơn hàng nào cần chuẩn bị gấp.</p><?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php
if(isset($conn) && $conn) $conn->close();
require_once 'includes/footer_staff.php';
?>