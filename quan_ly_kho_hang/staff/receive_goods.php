<?php
$page_title = "Nhận Hàng Vào Kho";
require_once '../db_connect.php'; // Kết nối CSDL
require_once 'includes/header_staff.php'; // Header của staff

// Xử lý thông báo (nếu có từ các trang khác)
$message = ''; $message_type = '';
if (isset($_SESSION['message'])) {
    $message = $_SESSION['message']; $message_type = $_SESSION['message_type'];
    unset($_SESSION['message']); unset($_SESSION['message_type']);
}

// Lọc và tìm kiếm (ví dụ cơ bản)
$search_term_po_receive = isset($_GET['search']) ? trim($_GET['search']) : ''; // Tìm theo số PO, tên NCC
$supplier_filter_po_receive = isset($_GET['supplier_id']) ? (int)$_GET['supplier_id'] : null;
$warehouse_filter_po_receive = isset($_SESSION['assigned_warehouse_id']) ? (int)$_SESSION['assigned_warehouse_id'] : (isset($_GET['warehouse_id']) ? (int)$_GET['warehouse_id'] : null);
// Giả sử nhân viên được gán cho một kho cụ thể, lưu trong session['assigned_warehouse_id']
// Hoặc nếu là admin/manager thì có thể chọn kho


// Phân trang
$results_per_page_po_receive = 10;
$page_po_receive = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$start_from_po_receive = ($page_po_receive - 1) * $results_per_page_po_receive;

// Xây dựng câu lệnh SQL để lấy các PO đang chờ nhận hoặc nhận một phần
$sql_base_po_receive = "FROM purchase_orders po
                        LEFT JOIN suppliers s ON po.supplier_id = s.supplier_id
                        LEFT JOIN warehouses w ON po.warehouse_id = w.warehouse_id";

$where_clauses_po_receive = ["po.status IN ('Approved', 'Partially Received')"]; // Chỉ lấy PO đã duyệt hoặc đang nhận dở
$params_po_receive = [];
$param_types_po_receive = "";

if (!empty($search_term_po_receive)) {
    $where_clauses_po_receive[] = "(po.po_number LIKE ? OR s.supplier_name LIKE ?)";
    $params_po_receive[] = "%" . $search_term_po_receive . "%";
    $params_po_receive[] = "%" . $search_term_po_receive . "%";
    $param_types_po_receive .= "ss";
}
if ($supplier_filter_po_receive) {
    $where_clauses_po_receive[] = "po.supplier_id = ?";
    $params_po_receive[] = $supplier_filter_po_receive;
    $param_types_po_receive .= "i";
}
if ($warehouse_filter_po_receive) {
    $where_clauses_po_receive[] = "po.warehouse_id = ?";
    $params_po_receive[] = $warehouse_filter_po_receive;
    $param_types_po_receive .= "i";
}


$sql_where_po_receive = " WHERE " . implode(" AND ", $where_clauses_po_receive);

// Đếm tổng số bản ghi
$sql_total_count_po_receive = "SELECT COUNT(po.po_id) AS total " . $sql_base_po_receive . $sql_where_po_receive;
$stmt_total_po_receive = $conn->prepare($sql_total_count_po_receive);
if ($stmt_total_po_receive && !empty($param_types_po_receive)) {
    $stmt_total_po_receive->bind_param($param_types_po_receive, ...$params_po_receive);
}
if ($stmt_total_po_receive) {
    $stmt_total_po_receive->execute();
    $total_records_po_receive = $stmt_total_po_receive->get_result()->fetch_assoc()['total'] ?? 0;
    $stmt_total_po_receive->close();
} else {
    $total_records_po_receive = 0;
    error_log("Prepare failed for total POs to receive: " . $conn->error);
}
$total_pages_po_receive = ceil($total_records_po_receive / $results_per_page_po_receive);


// Lấy danh sách PO
$purchase_orders_to_receive = [];
$sql_po_list_receive = "SELECT po.po_id, po.po_number, s.supplier_name, po.order_date, po.expected_delivery_date, w.warehouse_name, po.status,
                               (SELECT SUM(poi.quantity_ordered) FROM purchase_order_items poi WHERE poi.po_id = po.po_id) as total_qty_ordered,
                               (SELECT SUM(IFNULL(poi.quantity_received, 0)) FROM purchase_order_items poi WHERE poi.po_id = po.po_id) as total_qty_received
                        " . $sql_base_po_receive . $sql_where_po_receive . "
                        ORDER BY po.expected_delivery_date ASC, po.order_date ASC
                        LIMIT ?, ?";

$current_params_po_receive = $params_po_receive;
$current_param_types_po_receive = $param_types_po_receive;
$current_params_po_receive[] = $start_from_po_receive;
$current_params_po_receive[] = $results_per_page_po_receive;
$current_param_types_po_receive .= "ii";

$stmt_po_list_receive = $conn->prepare($sql_po_list_receive);
if ($stmt_po_list_receive && !empty($current_param_types_po_receive)) {
    $stmt_po_list_receive->bind_param($current_param_types_po_receive, ...$current_params_po_receive);
} elseif ($stmt_po_list_receive && empty($current_param_types_po_receive)) {
    $stmt_po_list_receive->bind_param("ii", $start_from_po_receive, $results_per_page_po_receive);
}

if ($stmt_po_list_receive) {
    $stmt_po_list_receive->execute();
    $result_po_list_receive = $stmt_po_list_receive->get_result();
    while ($row = $result_po_list_receive->fetch_assoc()) {
        $purchase_orders_to_receive[] = $row;
    }
    $stmt_po_list_receive->close();
} else {
    error_log("Prepare failed for PO list to receive: " . $conn->error);
    $message = "Lỗi khi tải danh sách đơn hàng cần nhập.";
    $message_type = 'danger';
}

// Lấy danh sách NCC và Kho để lọc (chỉ hiển thị kho được gán nếu có)
$suppliers_options_po_rec = [];
$sql_s_po_rec = "SELECT supplier_id, supplier_name FROM suppliers ORDER BY supplier_name";
if($res_s_po_rec = $conn->query($sql_s_po_rec)) while($r=$res_s_po_rec->fetch_assoc()) $suppliers_options_po_rec[]=$r;

$warehouses_options_po_rec = [];
$sql_w_po_rec = "SELECT warehouse_id, warehouse_name FROM warehouses ";
if (isset($_SESSION['assigned_warehouse_id'])) { // Nếu nhân viên được gán kho
    $sql_w_po_rec .= " WHERE warehouse_id = " . (int)$_SESSION['assigned_warehouse_id'];
}
$sql_w_po_rec .= " ORDER BY warehouse_name";
if($res_w_po_rec=$conn->query($sql_w_po_rec)) while($r=$res_w_po_rec->fetch_assoc()) $warehouses_options_po_rec[]=$r;

?>

<div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
    <h1 class="h2"><?php echo htmlspecialchars($page_title); ?></h1>
    <div class="btn-toolbar mb-2 mb-md-0">
        <a href="../admin/goods_received_form.php" class="btn btn-primary btn-sm" title="Nhập hàng không theo PO">
            <i class="fas fa-plus me-1"></i> Nhập lẻ (Không PO)
        </a>
    </div>
</div>

<?php if ($message): ?>
<div class="alert alert-<?php echo $message_type === 'success' ? 'success' : 'danger'; ?> alert-dismissible fade show" role="alert">
    <?php echo htmlspecialchars($message); ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
</div>
<?php endif; ?>

<!-- Form lọc -->
<div class="card shadow mb-4">
    <div class="card-body">
        <form action="receive_goods.php" method="GET" class="row g-3 align-items-end">
            <div class="col-md-4">
                <label for="search_po_receive" class="form-label">Tìm kiếm (Số PO, Tên NCC)</label>
                <input type="text" class="form-control form-control-sm" id="search_po_receive" name="search" value="<?php echo htmlspecialchars($search_term_po_receive); ?>">
            </div>
            <div class="col-md-3">
                <label for="supplier_id_po_receive" class="form-label">Nhà cung cấp</label>
                <select class="form-select form-select-sm" id="supplier_id_po_receive" name="supplier_id">
                    <option value="">-- Tất cả NCC --</option>
                    <?php foreach ($suppliers_options_po_rec as $sup): ?>
                        <option value="<?php echo $sup['supplier_id']; ?>" <?php echo ($supplier_filter_po_receive == $sup['supplier_id']) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($sup['supplier_name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label for="warehouse_id_po_receive" class="form-label">Kho nhận</label>
                <select class="form-select form-select-sm" id="warehouse_id_po_receive" name="warehouse_id" <?php echo isset($_SESSION['assigned_warehouse_id']) ? 'disabled' : ''; ?>>
                    <option value="">-- Tất cả kho --</option>
                    <?php foreach ($warehouses_options_po_rec as $wh): ?>
                        <option value="<?php echo $wh['warehouse_id']; ?>" <?php echo ($warehouse_filter_po_receive == $wh['warehouse_id']) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($wh['warehouse_name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                 <?php if (isset($_SESSION['assigned_warehouse_id'])): ?>
                    <input type="hidden" name="warehouse_id" value="<?php echo (int)$_SESSION['assigned_warehouse_id']; ?>">
                <?php endif; ?>
            </div>
            <div class="col-md-2">
                <button type="submit" class="btn btn-primary btn-sm w-100"><i class="fas fa-filter me-1"></i> Lọc</button>
            </div>
        </form>
    </div>
</div>

<div class="card shadow mb-4">
    <div class="card-header py-3">
        <h6 class="m-0 fw-bold text-primary">Danh sách Đơn Hàng Mua Chờ Nhận</h6>
    </div>
    <div class="card-body">
        <?php if (!empty($purchase_orders_to_receive)): ?>
        <div class="table-responsive">
            <table class="table table-bordered table-hover table-sm" width="100%" cellspacing="0">
                <thead class="table-light">
                    <tr>
                        <th>Số PO</th>
                        <th>Nhà cung cấp</th>
                        <th>Ngày đặt</th>
                        <th>Ngày dự kiến giao</th>
                        <th>Kho nhận</th>
                        <th class="text-end">SL Đặt</th>
                        <th class="text-end">SL Đã Nhận</th>
                        <th>Trạng thái PO</th>
                        <th class="text-center">Hành động</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($purchase_orders_to_receive as $po_rec):
                        $qty_remaining = $po_rec['total_qty_ordered'] - $po_rec['total_qty_received'];
                    ?>
                    <tr class="<?php echo ($po_rec['expected_delivery_date'] && $po_rec['expected_delivery_date'] < date('Y-m-d') && $qty_remaining > 0) ? 'table-danger' : ''; // Trễ hạn ?>">
                        <td><a href="../admin/purchase_order_view.php?id=<?php echo $po_rec['po_id']; ?>" target="_blank"><?php echo htmlspecialchars($po_rec['po_number']); ?></a></td>
                        <td><?php echo htmlspecialchars($po_rec['supplier_name']); ?></td>
                        <td><?php echo date("d/m/Y", strtotime($po_rec['order_date'])); ?></td>
                        <td><?php echo $po_rec['expected_delivery_date'] ? date("d/m/Y", strtotime($po_rec['expected_delivery_date'])) : 'N/A'; ?></td>
                        <td><?php echo htmlspecialchars($po_rec['warehouse_name']); ?></td>
                        <td class="text-end"><?php echo number_format($po_rec['total_qty_ordered']); ?></td>
                        <td class="text-end"><?php echo number_format($po_rec['total_qty_received']); ?></td>
                        <td>
                            <span class="badge bg-<?php
                                switch ($po_rec['status']) {
                                    case 'Approved': echo 'primary'; break;
                                    case 'Partially Received': echo 'warning'; break;
                                    default: echo 'secondary';
                                }
                            ?>"><?php echo htmlspecialchars(ucfirst(str_replace('_', ' ', $po_rec['status']))); ?></span>
                        </td>
                        <td class="text-center">
                            <?php if ($qty_remaining > 0): ?>
                            <a href="../admin/goods_received_form.php?po_id=<?php echo $po_rec['po_id']; ?>" class="btn btn-success btn-sm" title="Nhận hàng cho PO này">
                                <i class="fas fa-truck-loading me-1"></i> Nhận hàng
                            </a>
                            <?php else: ?>
                                <span class="text-muted small">Đã nhận đủ</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <!-- Phân trang -->
        <?php if ($total_pages_po_receive > 1):
            $query_params_pg_po_rec = [];
            if (!empty($search_term_po_receive)) $query_params_pg_po_rec['search'] = $search_term_po_receive;
            if ($supplier_filter_po_receive) $query_params_pg_po_rec['supplier_id'] = $supplier_filter_po_receive;
            if ($warehouse_filter_po_receive && !isset($_SESSION['assigned_warehouse_id'])) $query_params_pg_po_rec['warehouse_id'] = $warehouse_filter_po_receive; // Chỉ thêm nếu không phải kho gán cứng
            $query_string_pg_po_rec = http_build_query($query_params_pg_po_rec);
        ?>
        <nav class="mt-3"><ul class="pagination justify-content-center">
            <?php if ($page_po_receive > 1): ?><li class="page-item"><a class="page-link" href="?page=<?php echo $page_po_receive - 1; ?><?php echo $query_string_pg_po_rec ? '&'.$query_string_pg_po_rec : ''; ?>">Trước</a></li><?php endif; ?>
            <?php for ($i = 1; $i <= $total_pages_po_receive; $i++): ?><li class="page-item <?php echo ($i == $page_po_receive) ? 'active' : ''; ?>"><a class="page-link" href="?page=<?php echo $i; ?><?php echo $query_string_pg_po_rec ? '&'.$query_string_pg_po_rec : ''; ?>"><?php echo $i; ?></a></li><?php endfor; ?>
            <?php if ($page_po_receive < $total_pages_po_receive): ?><li class="page-item"><a class="page-link" href="?page=<?php echo $page_po_receive + 1; ?><?php echo $query_string_pg_po_rec ? '&'.$query_string_pg_po_rec : ''; ?>">Sau</a></li><?php endif; ?>
        </ul></nav>
        <?php endif; ?>
        <?php else: ?><p class="text-center">Không có đơn hàng mua nào đang chờ nhận.</p><?php endif; ?>
    </div>
</div>

<?php
if(isset($conn) && $conn) $conn->close();
require_once 'includes/footer_staff.php';
?>