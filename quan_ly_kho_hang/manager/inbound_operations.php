<?php
$page_title = "Quản lý Nhập Hàng (Manager)";
require_once '../db_connect.php';
require_once 'includes/header_manager.php'; // Header của manager

// Xử lý thông báo
$message = ''; $message_type = '';
if (isset($_SESSION['message'])) {
    $message = $_SESSION['message']; $message_type = $_SESSION['message_type'];
    unset($_SESSION['message']); unset($_SESSION['message_type']);
}

// --- Thống kê Nhập Hàng ---
$pending_approval_po_count = 0;
$approved_po_not_received_count = 0; // PO đã duyệt nhưng chưa nhận hoặc mới nhận một phần

if ($conn) {
    // Đếm PO chờ duyệt
    $sql_pending_po = "SELECT COUNT(*) as count FROM purchase_orders WHERE status = 'Pending Approval'";
    $result_ppo = $conn->query($sql_pending_po);
    if ($result_ppo) $pending_approval_po_count = $result_ppo->fetch_assoc()['count'] ?? 0;

    // Đếm PO đã duyệt, chờ nhận hàng
    $sql_approved_po = "SELECT COUNT(*) as count FROM purchase_orders WHERE status IN ('Approved', 'Partially Received')";
    $result_apo = $conn->query($sql_approved_po);
    if ($result_apo) $approved_po_not_received_count = $result_apo->fetch_assoc()['count'] ?? 0;
}

// --- Lấy danh sách PO gần đây (ví dụ 5 PO) ---
$recent_pos = [];
$limit_recent_po = 5;
$sql_recent_po = "SELECT po.po_id, po.po_number, s.supplier_name, po.order_date, po.total_amount, po.status
                  FROM purchase_orders po
                  LEFT JOIN suppliers s ON po.supplier_id = s.supplier_id
                  ORDER BY po.order_date DESC, po.po_id DESC
                  LIMIT ?";
$stmt_recent_po = $conn->prepare($sql_recent_po);
if ($stmt_recent_po) {
    $stmt_recent_po->bind_param("i", $limit_recent_po);
    $stmt_recent_po->execute();
    $result_recent_po = $stmt_recent_po->get_result();
    while ($row = $result_recent_po->fetch_assoc()) {
        $recent_pos[] = $row;
    }
    $stmt_recent_po->close();
}

// --- Lấy danh sách GRN gần đây (ví dụ 5 GRN) ---
$recent_grns = [];
$limit_recent_grn = 5;
$sql_recent_grn = "SELECT grn.grn_id, grn.grn_number, po.po_number, s.supplier_name, grn.received_date, w.warehouse_name
                   FROM goods_received_notes grn
                   LEFT JOIN purchase_orders po ON grn.po_id = po.po_id
                   LEFT JOIN suppliers s ON grn.supplier_id = s.supplier_id
                   LEFT JOIN warehouses w ON grn.warehouse_id = w.warehouse_id
                   ORDER BY grn.received_date DESC, grn.grn_id DESC
                   LIMIT ?";
$stmt_recent_grn = $conn->prepare($sql_recent_grn);
if ($stmt_recent_grn) {
    $stmt_recent_grn->bind_param("i", $limit_recent_grn);
    $stmt_recent_grn->execute();
    $result_recent_grn = $stmt_recent_grn->get_result();
    while ($row = $result_recent_grn->fetch_assoc()) {
        $recent_grns[] = $row;
    }
    $stmt_recent_grn->close();
}
?>

<div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
    <h1 class="h2"><?php echo htmlspecialchars($page_title); ?></h1>
    <div class="btn-toolbar mb-2 mb-md-0">
        <!-- Nút này có thể link đến một form yêu cầu PO, hoặc nếu Manager có quyền tạo PO nháp thì link đến form PO của admin -->
        <a href="../admin/purchase_order_form.php?action=add" class="btn btn-success btn-sm me-2">
            <i class="fas fa-plus me-1"></i> Yêu cầu/Tạo PO Mới
        </a>
        <a href="../admin/goods_received_form.php" class="btn btn-primary btn-sm">
            <i class="fas fa-truck-loading me-1"></i> Tạo Phiếu Nhập Kho (GRN)
        </a>
    </div>
</div>

<?php if ($message): ?>
<div class="alert alert-<?php echo $message_type === 'success' ? 'success' : 'danger'; ?> alert-dismissible fade show" role="alert">
    <?php echo htmlspecialchars($message); ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
</div>
<?php endif; ?>

<!-- Cards Thống kê Nhập Hàng -->
<div class="row">
    <div class="col-xl-6 col-md-6 mb-4">
        <div class="card border-start border-warning border-4 shadow h-100 py-2">
            <div class="card-body">
                <div class="row no-gutters align-items-center">
                    <div class="col">
                        <div class="text-xs fw-bold text-warning text-uppercase mb-1">PO Chờ Duyệt</div>
                        <div class="h5 mb-0 fw-bold text-gray-800"><?php echo $pending_approval_po_count; ?></div>
                    </div>
                    <div class="col-auto">
                        <i class="fas fa-file-signature fa-2x text-gray-300"></i>
                    </div>
                </div>
            </div>
            <a href="../admin/purchase_orders.php?status=Pending+Approval" class="card-footer text-warning small" target="_blank">
                Xem chi tiết <i class="fas fa-arrow-circle-right"></i>
            </a>
        </div>
    </div>
    <div class="col-xl-6 col-md-6 mb-4">
        <div class="card border-start border-info border-4 shadow h-100 py-2">
            <div class="card-body">
                <div class="row no-gutters align-items-center">
                    <div class="col">
                        <div class="text-xs fw-bold text-info text-uppercase mb-1">PO Chờ Nhận Hàng</div>
                        <div class="h5 mb-0 fw-bold text-gray-800"><?php echo $approved_po_not_received_count; ?></div>
                    </div>
                    <div class="col-auto">
                        <i class="fas fa-hourglass-half fa-2x text-gray-300"></i>
                    </div>
                </div>
            </div>
             <a href="../admin/purchase_orders.php?status=Approved" class="card-footer text-info small" target="_blank"> <!-- Hoặc cả Partially Received -->
                Xem chi tiết <i class="fas fa-arrow-circle-right"></i>
            </a>
        </div>
    </div>
</div>


<!-- Danh sách PO Gần Đây -->
<div class="card shadow mb-4">
    <div class="card-header py-3 d-flex flex-row align-items-center justify-content-between">
        <h6 class="m-0 fw-bold text-primary">Đơn Đặt Hàng Mua Gần Đây</h6>
        <a href="../admin/purchase_orders.php" class="btn btn-outline-primary btn-sm" target="_blank">Xem tất cả PO <i class="fas fa-angle-right"></i></a>
    </div>
    <div class="card-body">
        <?php if (!empty($recent_pos)): ?>
        <div class="table-responsive">
            <table class="table table-hover table-sm">
                <thead>
                    <tr>
                        <th>Số PO</th>
                        <th>Nhà cung cấp</th>
                        <th>Ngày đặt</th>
                        <th class="text-end">Tổng tiền</th>
                        <th>Trạng thái</th>
                        <th class="text-center">Hành động</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($recent_pos as $po): ?>
                    <tr>
                        <td><a href="../admin/purchase_order_view.php?id=<?php echo $po['po_id']; ?>" target="_blank"><?php echo htmlspecialchars($po['po_number']); ?></a></td>
                        <td><?php echo htmlspecialchars($po['supplier_name']); ?></td>
                        <td><?php echo date("d/m/Y", strtotime($po['order_date'])); ?></td>
                        <td class="text-end"><?php echo number_format($po['total_amount'], 0, ',', '.'); ?>đ</td>
                        <td>
                            <span class="badge bg-<?php /* ... (logic màu status PO như ở trang PO của admin) ... */
                                switch ($po['status']) {
                                    case 'Draft': echo 'secondary'; break;
                                    case 'Pending Approval': echo 'info'; break;
                                    case 'Approved': echo 'primary'; break;
                                    case 'Partially Received': echo 'warning'; break;
                                    case 'Received': echo 'success'; break;
                                    case 'Cancelled': echo 'danger'; break;
                                    default: echo 'light';
                                }
                            ?>"><?php echo htmlspecialchars(ucfirst(str_replace('_', ' ', $po['status']))); ?></span>
                        </td>
                        <td class="text-center">
                            <a href="../admin/purchase_order_view.php?id=<?php echo $po['po_id']; ?>" class="btn btn-outline-info btn-sm" title="Xem chi tiết PO" target="_blank"><i class="fas fa-eye"></i></a>
                            <?php if ($po['status'] === 'Approved' || $po['status'] === 'Partially Received'): ?>
                                <a href="../admin/goods_received_form.php?po_id=<?php echo $po['po_id']; ?>" class="btn btn-outline-success btn-sm" title="Nhận hàng cho PO này" target="_blank"><i class="fas fa-truck-loading"></i></a>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php else: ?><p class="text-center text-muted">Không có đơn hàng mua nào gần đây.</p><?php endif; ?>
    </div>
</div>


<!-- Danh sách GRN Gần Đây -->
<div class="card shadow mb-4">
    <div class="card-header py-3 d-flex flex-row align-items-center justify-content-between">
        <h6 class="m-0 fw-bold text-primary">Phiếu Nhập Kho Gần Đây</h6>
        <a href="../admin/goods_received.php" class="btn btn-outline-primary btn-sm" target="_blank">Xem tất cả GRN <i class="fas fa-angle-right"></i></a>
    </div>
    <div class="card-body">
        <?php if (!empty($recent_grns)): ?>
        <div class="table-responsive">
            <table class="table table-hover table-sm">
                <thead>
                    <tr>
                        <th>Số GRN</th>
                        <th>Số PO</th>
                        <th>Nhà cung cấp</th>
                        <th>Kho nhận</th>
                        <th>Ngày nhận</th>
                        <th class="text-center">Hành động</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($recent_grns as $grn): ?>
                    <tr>
                        <td><a href="../admin/goods_received_view.php?id=<?php echo $grn['grn_id']; ?>" target="_blank"><?php echo htmlspecialchars($grn['grn_number']); ?></a></td>
                        <td><?php echo htmlspecialchars($grn['po_number'] ?? 'N/A'); ?></td>
                        <td><?php echo htmlspecialchars($grn['supplier_name'] ?? 'N/A'); ?></td>
                        <td><?php echo htmlspecialchars($grn['warehouse_name']); ?></td>
                        <td><?php echo date("d/m/Y H:i", strtotime($grn['received_date'])); ?></td>
                        <td class="text-center">
                            <a href="../admin/goods_received_view.php?id=<?php echo $grn['grn_id']; ?>" class="btn btn-outline-info btn-sm" title="Xem chi tiết GRN" target="_blank"><i class="fas fa-eye"></i></a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php else: ?><p class="text-center text-muted">Không có phiếu nhập kho nào gần đây.</p><?php endif; ?>
    </div>
</div>

<?php
if(isset($conn) && $conn) $conn->close();
require_once 'includes/footer_manager.php';
?>