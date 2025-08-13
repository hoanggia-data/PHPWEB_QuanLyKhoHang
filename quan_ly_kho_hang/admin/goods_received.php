<?php
$page_title = "Quản lý Phiếu Nhập Kho (GRN)";
require_once '../db_connect.php';
require_once 'includes/header.php';

// Xử lý thông báo
$message = ''; $message_type = '';
if (isset($_SESSION['message'])) {
    $message = $_SESSION['message']; $message_type = $_SESSION['message_type'];
    unset($_SESSION['message']); unset($_SESSION['message_type']);
}

// Lọc và tìm kiếm
$search_term_grn = isset($_GET['search']) ? trim($_GET['search']) : '';
$po_filter_grn = isset($_GET['po_id']) ? (int)$_GET['po_id'] : null; // Lọc theo PO ID
$supplier_filter_grn = isset($_GET['supplier_id']) ? (int)$_GET['supplier_id'] : null;
$warehouse_filter_grn = isset($_GET['warehouse_id']) ? (int)$_GET['warehouse_id'] : null;


// Phân trang
$results_per_page = 10;
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$start_from = ($page - 1) * $results_per_page;

// Xây dựng câu lệnh SQL
$sql_base_grn = "FROM goods_received_notes grn
                 LEFT JOIN purchase_orders po ON grn.po_id = po.po_id
                 LEFT JOIN suppliers s ON grn.supplier_id = s.supplier_id
                 LEFT JOIN warehouses w ON grn.warehouse_id = w.warehouse_id
                 LEFT JOIN users u ON grn.received_by_user_id = u.user_id";
$where_clauses_grn = []; $params_grn = []; $param_types_grn = "";

if (!empty($search_term_grn)) {
    $where_clauses_grn[] = "(grn.grn_number LIKE ? OR po.po_number LIKE ? OR s.supplier_name LIKE ?)";
    $params_grn[] = "%".$search_term_grn."%"; $params_grn[] = "%".$search_term_grn."%"; $params_grn[] = "%".$search_term_grn."%";
    $param_types_grn .= "sss";
}
if ($po_filter_grn) {
    $where_clauses_grn[] = "grn.po_id = ?";
    $params_grn[] = $po_filter_grn; $param_types_grn .= "i";
}
if ($supplier_filter_grn) {
    $where_clauses_grn[] = "grn.supplier_id = ?";
    $params_grn[] = $supplier_filter_grn; $param_types_grn .= "i";
}
if ($warehouse_filter_grn) {
    $where_clauses_grn[] = "grn.warehouse_id = ?";
    $params_grn[] = $warehouse_filter_grn; $param_types_grn .= "i";
}

$sql_where_grn = !empty($where_clauses_grn) ? " WHERE " . implode(" AND ", $where_clauses_grn) : "";

// Tổng số bản ghi
$sql_total_count_grn = "SELECT COUNT(grn.grn_id) AS total " . $sql_base_grn . $sql_where_grn;
$stmt_total_grn = $conn->prepare($sql_total_count_grn);
if ($stmt_total_grn && !empty($param_types_grn)) $stmt_total_grn->bind_param($param_types_grn, ...$params_grn);
if ($stmt_total_grn) { $stmt_total_grn->execute(); $total_records_grn = $stmt_total_grn->get_result()->fetch_assoc()['total'] ?? 0; $stmt_total_grn->close(); }
else { $total_records_grn = 0; error_log("Prepare failed for total GRN: ".$conn->error); }
$total_pages_grn = ceil($total_records_grn / $results_per_page);

// Lấy danh sách GRN
$grn_list = [];
$sql_grn_list = "SELECT grn.*, po.po_number, s.supplier_name, w.warehouse_name, u.username as receiver_username
                " . $sql_base_grn . $sql_where_grn . "
                ORDER BY grn.received_date DESC, grn.grn_id DESC
                LIMIT ?, ?";
$current_params_grn = $params_grn; $current_param_types_grn = $param_types_grn;
$current_params_grn[] = $start_from; $current_params_grn[] = $results_per_page; $current_param_types_grn .= "ii";

$stmt_grn_list = $conn->prepare($sql_grn_list);
if ($stmt_grn_list && !empty($current_param_types_grn)) $stmt_grn_list->bind_param($current_param_types_grn, ...$current_params_grn);
elseif($stmt_grn_list && empty($current_param_types_grn)) $stmt_grn_list->bind_param("ii", $start_from, $results_per_page);

if ($stmt_grn_list) {
    $stmt_grn_list->execute();
    $result_grn_list = $stmt_grn_list->get_result();
    while ($row = $result_grn_list->fetch_assoc()) $grn_list[] = $row;
    $stmt_grn_list->close();
} else { error_log("Prepare failed for GRN list: ".$conn->error); $message="Lỗi tải DS phiếu nhập kho."; $message_type="danger";}

// Lấy danh sách NCC và Kho để lọc
$suppliers_options_grn = []; $sql_s_grn = "SELECT supplier_id, supplier_name FROM suppliers ORDER BY supplier_name"; if($res_s_grn = $conn->query($sql_s_grn)) while($r=$res_s_grn->fetch_assoc()) $suppliers_options_grn[]=$r;
$warehouses_options_grn = []; $sql_w_grn = "SELECT warehouse_id, warehouse_name FROM warehouses ORDER BY warehouse_name"; if($res_w_grn = $conn->query($sql_w_grn)) while($r=$res_w_grn->fetch_assoc()) $warehouses_options_grn[]=$r;
?>

<div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
    <h1 class="h2"><?php echo htmlspecialchars($page_title); ?></h1>
    <div class="btn-toolbar mb-2 mb-md-0">
        <a href="goods_received_form.php" class="btn btn-success">
            <i class="fas fa-plus me-1"></i> Tạo Phiếu Nhập Kho Mới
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
        <form action="goods_received.php" method="GET" class="row g-3 align-items-end">
            <div class="col-md-3"><label for="search_grn" class="form-label">Tìm (Số GRN, PO, NCC)</label><input type="text" class="form-control form-control-sm" id="search_grn" name="search" value="<?php echo htmlspecialchars($search_term_grn); ?>"></div>
            <div class="col-md-3"><label for="po_id_filter_grn" class="form-label">Theo Số PO</label><input type="text" class="form-control form-control-sm" id="po_id_filter_grn" name="po_id" placeholder="Nhập ID PO" value="<?php echo htmlspecialchars($po_filter_grn); ?>"></div>
            <div class="col-md-2"><label for="supplier_id_grn" class="form-label">Nhà cung cấp</label><select class="form-select form-select-sm" name="supplier_id"><option value="">-- Tất cả --</option><?php foreach ($suppliers_options_grn as $s):?><option value="<?php echo $s['supplier_id']; ?>" <?php echo ($supplier_filter_grn == $s['supplier_id'])?'selected':'';?>><?php echo htmlspecialchars($s['supplier_name']);?></option><?php endforeach; ?></select></div>
            <div class="col-md-2"><label for="warehouse_id_grn" class="form-label">Kho</label><select class="form-select form-select-sm" name="warehouse_id"><option value="">-- Tất cả --</option><?php foreach ($warehouses_options_grn as $w):?><option value="<?php echo $w['warehouse_id']; ?>" <?php echo ($warehouse_filter_grn == $w['warehouse_id'])?'selected':'';?>><?php echo htmlspecialchars($w['warehouse_name']);?></option><?php endforeach; ?></select></div>
            <div class="col-md-2"><button type="submit" class="btn btn-primary btn-sm w-100"><i class="fas fa-filter me-1"></i> Lọc</button></div>
        </form>
    </div>
</div>

<div class="card shadow mb-4">
    <div class="card-header py-3"><h6 class="m-0 fw-bold text-primary">Danh sách Phiếu Nhập Kho</h6></div>
    <div class="card-body">
        <?php if (!empty($grn_list)): ?>
        <div class="table-responsive">
            <table class="table table-bordered table-hover table-sm" width="100%" cellspacing="0">
                <thead class="table-light">
                    <tr>
                        <th>Số GRN</th>
                        <th>Số PO (nếu có)</th>
                        <th>Nhà cung cấp</th>
                        <th>Kho nhận</th>
                        <th>Ngày nhận</th>
                        <th>Người nhận</th>
                        <th class="text-center">Hành động</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($grn_list as $grn): ?>
                    <tr>
                        <td><a href="goods_received_view.php?id=<?php echo $grn['grn_id']; ?>"><?php echo htmlspecialchars($grn['grn_number']); ?></a></td>
                        <td><?php echo htmlspecialchars($grn['po_number'] ?? 'N/A'); ?></td>
                        <td><?php echo htmlspecialchars($grn['supplier_name'] ?? 'N/A'); ?></td>
                        <td><?php echo htmlspecialchars($grn['warehouse_name']); ?></td>
                        <td><?php echo date("d/m/Y H:i", strtotime($grn['received_date'])); ?></td>
                        <td><?php echo htmlspecialchars($grn['receiver_username'] ?? 'N/A'); ?></td>
                        <td class="text-center">
                            <a href="goods_received_view.php?id=<?php echo $grn['grn_id']; ?>" class="btn btn-info btn-sm" title="Xem chi tiết"><i class="fas fa-eye"></i></a>
                            <!-- Không cho sửa/xóa GRN sau khi đã tạo để đảm bảo lịch sử (trừ khi có quy trình đặc biệt) -->
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <!-- Phân trang -->
        <?php if ($total_pages_grn > 1):
            // Code phân trang tương tự các trang khác, sử dụng $query_params_grn
        ?>
        <?php endif; ?>
        <?php else: ?><p class="text-center">Không có phiếu nhập kho nào.</p><?php endif; ?>
    </div>
</div>

<?php
$conn->close();
require_once 'includes/footer.php';
?>