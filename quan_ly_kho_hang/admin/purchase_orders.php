<?php
$page_title = "Quản lý Đơn Đặt Hàng Mua (PO)";
require_once '../db_connect.php';
require_once 'includes/header.php';

// Xử lý thông báo
$message = ''; $message_type = '';
if (isset($_SESSION['message'])) {
    $message = $_SESSION['message']; $message_type = $_SESSION['message_type'];
    unset($_SESSION['message']); unset($_SESSION['message_type']);
}

// Lọc và tìm kiếm
$search_term = isset($_GET['search']) ? trim($_GET['search']) : '';
$supplier_filter = isset($_GET['supplier_id']) ? (int)$_GET['supplier_id'] : null;
$status_filter = isset($_GET['status']) ? trim($_GET['status']) : '';

// Phân trang
$results_per_page = 10;
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$start_from = ($page - 1) * $results_per_page;

// Xây dựng câu lệnh SQL
$sql_base = "FROM purchase_orders po
             LEFT JOIN suppliers s ON po.supplier_id = s.supplier_id
             LEFT JOIN users u ON po.created_by_user_id = u.user_id
             LEFT JOIN warehouses w ON po.warehouse_id = w.warehouse_id";
$where_clauses = []; $params = []; $param_types = "";

if (!empty($search_term)) {
    $where_clauses[] = "(po.po_number LIKE ? OR s.supplier_name LIKE ?)";
    $params[] = "%".$search_term."%"; $params[] = "%".$search_term."%"; $param_types .= "ss";
}
if ($supplier_filter) {
    $where_clauses[] = "po.supplier_id = ?";
    $params[] = $supplier_filter; $param_types .= "i";
}
if (!empty($status_filter)) {
    $where_clauses[] = "po.status = ?";
    $params[] = $status_filter; $param_types .= "s";
}
$sql_where = !empty($where_clauses) ? " WHERE " . implode(" AND ", $where_clauses) : "";

// Tổng số bản ghi
$sql_total_count = "SELECT COUNT(po.po_id) AS total " . $sql_base . $sql_where;
$stmt_total = $conn->prepare($sql_total_count);
if ($stmt_total && !empty($param_types)) $stmt_total->bind_param($param_types, ...$params);
if ($stmt_total) { $stmt_total->execute(); $total_records = $stmt_total->get_result()->fetch_assoc()['total'] ?? 0; $stmt_total->close(); }
else { $total_records = 0; error_log("Prepare failed for total PO: ".$conn->error); }
$total_pages = ceil($total_records / $results_per_page);

// Lấy danh sách PO
$purchase_orders = [];
$sql_po_list = "SELECT po.*, s.supplier_name, u.username as creator_username, w.warehouse_name
                " . $sql_base . $sql_where . "
                ORDER BY po.order_date DESC, po.po_id DESC
                LIMIT ?, ?";
$current_params = $params; $current_param_types = $param_types;
$current_params[] = $start_from; $current_params[] = $results_per_page; $current_param_types .= "ii";

$stmt_po_list = $conn->prepare($sql_po_list);
if ($stmt_po_list && !empty($current_param_types)) $stmt_po_list->bind_param($current_param_types, ...$current_params);
elseif($stmt_po_list && empty($current_param_types)) $stmt_po_list->bind_param("ii", $start_from, $results_per_page);

if ($stmt_po_list) {
    $stmt_po_list->execute();
    $result_po_list = $stmt_po_list->get_result();
    while ($row = $result_po_list->fetch_assoc()) $purchase_orders[] = $row;
    $stmt_po_list->close();
} else { error_log("Prepare failed for PO list: ".$conn->error); $message="Lỗi tải DS đơn hàng mua."; $message_type="danger";}

// Lấy danh sách NCC và trạng thái để lọc
$suppliers_options = []; $sql_s = "SELECT supplier_id, supplier_name FROM suppliers ORDER BY supplier_name";
if($res_s = $conn->query($sql_s)) while($row=$res_s->fetch_assoc()) $suppliers_options[]=$row;

$status_options = ['Draft', 'Pending Approval', 'Approved', 'Partially Received', 'Received', 'Cancelled'];
?>

<div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
    <h1 class="h2"><?php echo htmlspecialchars($page_title); ?></h1>
    <div class="btn-toolbar mb-2 mb-md-0">
        <a href="purchase_order_form.php?action=add" class="btn btn-success">
            <i class="fas fa-plus me-1"></i> Tạo Đơn Hàng Mua Mới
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
        <form action="purchase_orders.php" method="GET" class="row g-3 align-items-end">
            <div class="col-md-4"><label for="search" class="form-label">Tìm kiếm (Số PO, Tên NCC)</label><input type="text" class="form-control form-control-sm" id="search" name="search" value="<?php echo htmlspecialchars($search_term); ?>"></div>
            <div class="col-md-3"><label for="supplier_id" class="form-label">Nhà cung cấp</label><select class="form-select form-select-sm" id="supplier_id" name="supplier_id"><option value="">-- Tất cả --</option><?php foreach ($suppliers_options as $sup):?><option value="<?php echo $sup['supplier_id']; ?>" <?php echo ($supplier_filter == $sup['supplier_id']) ? 'selected' : ''; ?>><?php echo htmlspecialchars($sup['supplier_name']); ?></option><?php endforeach; ?></select></div>
            <div class="col-md-3"><label for="status" class="form-label">Trạng thái</label><select class="form-select form-select-sm" id="status" name="status"><option value="">-- Tất cả --</option><?php foreach ($status_options as $st):?><option value="<?php echo $st; ?>" <?php echo ($status_filter == $st) ? 'selected' : ''; ?>><?php echo htmlspecialchars(ucfirst(str_replace('_', ' ', $st))); ?></option><?php endforeach; ?></select></div>
            <div class="col-md-2"><button type="submit" class="btn btn-primary btn-sm w-100"><i class="fas fa-filter me-1"></i> Lọc</button></div>
        </form>
    </div>
</div>

<div class="card shadow mb-4">
    <div class="card-header py-3"><h6 class="m-0 fw-bold text-primary">Danh sách Đơn Hàng Mua</h6></div>
    <div class="card-body">
        <?php if (!empty($purchase_orders)): ?>
        <div class="table-responsive">
            <table class="table table-bordered table-hover table-sm" width="100%" cellspacing="0">
                <thead class="table-light">
                    <tr>
                        <th>Số PO</th>
                        <th>Nhà cung cấp</th>
                        <th>Ngày đặt</th>
                        <th>Ngày dự kiến giao</th>
                        <th>Kho nhận</th>
                        <th>Tổng tiền</th>
                        <th>Trạng thái</th>
                        <th>Người tạo</th>
                        <th class="text-center">Hành động</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($purchase_orders as $po): ?>
                    <tr>
                        <td><a href="purchase_order_view.php?id=<?php echo $po['po_id']; ?>"><?php echo htmlspecialchars($po['po_number']); ?></a></td>
                        <td><?php echo htmlspecialchars($po['supplier_name']); ?></td>
                        <td><?php echo date("d/m/Y", strtotime($po['order_date'])); ?></td>
                        <td><?php echo $po['expected_delivery_date'] ? date("d/m/Y", strtotime($po['expected_delivery_date'])) : 'N/A'; ?></td>
                        <td><?php echo htmlspecialchars($po['warehouse_name'] ?? 'N/A'); ?></td>
                        <td class="text-end"><?php echo number_format($po['total_amount'], 0, ',', '.'); ?>đ</td>
                        <td>
                            <span class="badge bg-<?php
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
                        <td><?php echo htmlspecialchars($po['creator_username'] ?? 'N/A'); ?></td>
                        <td class="text-center">
                            <a href="purchase_order_view.php?id=<?php echo $po['po_id']; ?>" class="btn btn-info btn-sm" title="Xem chi tiết"><i class="fas fa-eye"></i></a>
                            <?php if ($po['status'] === 'Draft' || $po['status'] === 'Pending Approval'): ?>
                            <a href="purchase_order_form.php?action=edit&id=<?php echo $po['po_id']; ?>" class="btn btn-warning btn-sm" title="Sửa"><i class="fas fa-edit"></i></a>
                            <?php endif; ?>
                            <?php if ($po['status'] === 'Approved' || $po['status'] === 'Partially Received'): ?>
                                <a href="goods_received_form.php?po_id=<?php echo $po['po_id']; ?>" class="btn btn-success btn-sm" title="Nhận hàng"><i class="fas fa-truck-loading"></i></a>
                            <?php endif; ?>
                            <!-- Thêm nút duyệt, hủy tùy theo logic -->
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <!-- Phân trang -->
        <?php if ($total_pages > 1):
            $query_params_pg = [];
            if (!empty($search_term)) $query_params_pg['search'] = $search_term;
            if ($supplier_filter) $query_params_pg['supplier_id'] = $supplier_filter;
            if (!empty($status_filter)) $query_params_pg['status'] = $status_filter;
            $query_string_pg = http_build_query($query_params_pg);
        ?>
        <nav class="mt-3"><ul class="pagination justify-content-center">
            <?php if ($page > 1): ?><li class="page-item"><a class="page-link" href="?page=<?php echo $page - 1; ?><?php echo $query_string_pg ? '&'.$query_string_pg : ''; ?>">Trước</a></li><?php endif; ?>
            <?php for ($i = 1; $i <= $total_pages; $i++): ?><li class="page-item <?php echo ($i == $page) ? 'active' : ''; ?>"><a class="page-link" href="?page=<?php echo $i; ?><?php echo $query_string_pg ? '&'.$query_string_pg : ''; ?>"><?php echo $i; ?></a></li><?php endfor; ?>
            <?php if ($page < $total_pages): ?><li class="page-item"><a class="page-link" href="?page=<?php echo $page + 1; ?><?php echo $query_string_pg ? '&'.$query_string_pg : ''; ?>">Sau</a></li><?php endif; ?>
        </ul></nav>
        <?php endif; ?>
        <?php else: ?><p class="text-center">Không có đơn hàng mua nào.</p><?php endif; ?>
    </div>
</div>

<?php
$conn->close();
require_once 'includes/footer.php';
?>