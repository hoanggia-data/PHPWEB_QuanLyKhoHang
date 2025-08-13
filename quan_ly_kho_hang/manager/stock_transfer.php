<?php
$page_title = "Lịch sử Điều Chuyển Kho";
require_once '../db_connect.php';
require_once 'includes/header_manager.php';

// Xử lý thông báo
$message = ''; $message_type = '';
if (isset($_SESSION['message'])) {
    $message = $_SESSION['message']; $message_type = $_SESSION['message_type'];
    unset($_SESSION['message']); unset($_SESSION['message_type']);
}

// Lọc và tìm kiếm (ví dụ cơ bản)
$search_term_st = isset($_GET['search']) ? trim($_GET['search']) : ''; // Tìm theo sản phẩm
$from_warehouse_filter_st = isset($_GET['from_warehouse_id']) ? (int)$_GET['from_warehouse_id'] : null;
$to_warehouse_filter_st = isset($_GET['to_warehouse_id']) ? (int)$_GET['to_warehouse_id'] : null;
$date_from_st = isset($_GET['date_from']) ? $_GET['date_from'] : '';
$date_to_st = isset($_GET['date_to']) ? $_GET['date_to'] : '';


// Phân trang
$results_per_page_st = 15;
$page_st = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$start_from_st = ($page_st - 1) * $results_per_page_st;

// Xây dựng câu lệnh SQL
// Chúng ta sẽ tìm các cặp StockTransferOut và StockTransferIn có cùng reference_document_id (nếu bạn thiết kế vậy)
// Hoặc đơn giản là hiển thị tất cả các movement_type = 'StockTransferOut' hoặc 'StockTransferIn'
// Ví dụ này hiển thị từng dòng movement
$sql_base_st = "FROM stock_movements sm
                LEFT JOIN products p ON sm.product_id = p.product_id
                LEFT JOIN warehouses w_from ON (sm.movement_type = 'StockTransferOut' AND sm.warehouse_id = w_from.warehouse_id)
                LEFT JOIN warehouses w_to ON (sm.movement_type = 'StockTransferIn' AND sm.warehouse_id = w_to.warehouse_id)
                LEFT JOIN locations loc_from ON sm.from_location_id = loc_from.location_id
                LEFT JOIN locations loc_to ON sm.to_location_id = loc_to.location_id
                LEFT JOIN users u ON sm.user_id = u.user_id";

$where_clauses_st = ["(sm.movement_type = 'StockTransferOut' OR sm.movement_type = 'StockTransferIn')"]; // Chỉ lấy các giao dịch điều chuyển
$params_st = []; $param_types_st = "";

if (!empty($search_term_st)) {
    $where_clauses_st[] = "(p.sku LIKE ? OR p.product_name LIKE ?)";
    $params_st[] = "%".$search_term_st."%"; $params_st[] = "%".$search_term_st."%"; $param_types_st .= "ss";
}
if ($from_warehouse_filter_st) { // Lọc kho xuất (cho StockTransferOut)
    $where_clauses_st[] = "(sm.movement_type = 'StockTransferOut' AND sm.warehouse_id = ?)";
    $params_st[] = $from_warehouse_filter_st; $param_types_st .= "i";
}
if ($to_warehouse_filter_st) { // Lọc kho nhận (cho StockTransferIn)
     $where_clauses_st[] = "(sm.movement_type = 'StockTransferIn' AND sm.warehouse_id = ?)";
    $params_st[] = $to_warehouse_filter_st; $param_types_st .= "i";
}
if (!empty($date_from_st)) {
    $where_clauses_st[] = "DATE(sm.movement_date) >= ?";
    $params_st[] = $date_from_st; $param_types_st .= "s";
}
if (!empty($date_to_st)) {
    $where_clauses_st[] = "DATE(sm.movement_date) <= ?";
    $params_st[] = $date_to_st; $param_types_st .= "s";
}

$sql_where_st = " WHERE " . implode(" AND ", $where_clauses_st);

// Tổng số bản ghi
$sql_total_count_st = "SELECT COUNT(sm.movement_id) AS total " . $sql_base_st . $sql_where_st;
$stmt_total_st = $conn->prepare($sql_total_count_st);
if ($stmt_total_st && !empty($param_types_st)) $stmt_total_st->bind_param($param_types_st, ...$params_st);
if ($stmt_total_st) { $stmt_total_st->execute(); $total_records_st = $stmt_total_st->get_result()->fetch_assoc()['total'] ?? 0; $stmt_total_st->close(); }
else { $total_records_st = 0; error_log("Prepare failed for total stock transfers: ".$conn->error); }
$total_pages_st = ceil($total_records_st / $results_per_page_st);

// Lấy danh sách
$stock_transfers_history = [];
$sql_st_list = "SELECT sm.*, p.sku, p.product_name, p.unit_of_measure,
                       w_from.warehouse_name as from_warehouse_name,
                       w_to.warehouse_name as to_warehouse_name,
                       loc_from.location_code as from_location_code,
                       loc_to.location_code as to_location_code,
                       u.username as performed_by_username
                " . $sql_base_st . $sql_where_st . "
                ORDER BY sm.movement_date DESC, sm.movement_id DESC
                LIMIT ?, ?";
$current_params_st = $params_st; $current_param_types_st = $param_types_st;
$current_params_st[] = $start_from_st; $current_params_st[] = $results_per_page_st; $current_param_types_st .= "ii";

$stmt_st_list = $conn->prepare($sql_st_list);
if ($stmt_st_list && !empty($current_param_types_st)) $stmt_st_list->bind_param($current_param_types_st, ...$current_params_st);
elseif($stmt_st_list && empty($current_param_types_st)) $stmt_st_list->bind_param("ii", $start_from_st, $results_per_page_st);

if ($stmt_st_list) {
    $stmt_st_list->execute();
    $result_st_list = $stmt_st_list->get_result();
    while ($row = $result_st_list->fetch_assoc()) $stock_transfers_history[] = $row;
    $stmt_st_list->close();
} else { error_log("Prepare failed for stock transfer list: ".$conn->error); $message="Lỗi tải lịch sử điều chuyển."; $message_type="danger";}

// Lấy danh sách kho để lọc
$warehouses_options_st = []; $sql_w_st_opts = "SELECT warehouse_id, warehouse_name FROM warehouses ORDER BY warehouse_name"; if($res_w_st_opts=$conn->query($sql_w_st_opts)) while($r=$res_w_st_opts->fetch_assoc()) $warehouses_options_st[]=$r;
?>

<div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
    <h1 class="h2"><?php echo htmlspecialchars($page_title); ?></h1>
    <div class="btn-toolbar mb-2 mb-md-0">
        <a href="stock_transfer_form.php" class="btn btn-primary">
            <i class="fas fa-plus me-1"></i> Tạo Phiếu Điều Chuyển Mới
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
        <form action="stock_transfer.php" method="GET" class="row g-3 align-items-end">
            <div class="col-md-3"><label class="form-label">Tìm SP (SKU, Tên)</label><input type="text" class="form-control form-control-sm" name="search" value="<?php echo htmlspecialchars($search_term_st); ?>"></div>
            <div class="col-md-2"><label class="form-label">Từ kho</label><select class="form-select form-select-sm" name="from_warehouse_id"><option value="">-- Tất cả --</option><?php foreach($warehouses_options_st as $w):?><option value="<?php echo $w['warehouse_id'];?>" <?php echo ($from_warehouse_filter_st == $w['warehouse_id'])?'selected':'';?>><?php echo htmlspecialchars($w['warehouse_name']);?></option><?php endforeach;?></select></div>
            <div class="col-md-2"><label class="form-label">Đến kho</label><select class="form-select form-select-sm" name="to_warehouse_id"><option value="">-- Tất cả --</option><?php foreach($warehouses_options_st as $w):?><option value="<?php echo $w['warehouse_id'];?>" <?php echo ($to_warehouse_filter_st == $w['warehouse_id'])?'selected':'';?>><?php echo htmlspecialchars($w['warehouse_name']);?></option><?php endforeach;?></select></div>
            <div class="col-md-2"><label class="form-label">Từ ngày</label><input type="date" class="form-control form-control-sm" name="date_from" value="<?php echo htmlspecialchars($date_from_st); ?>"></div>
            <div class="col-md-2"><label class="form-label">Đến ngày</label><input type="date" class="form-control form-control-sm" name="date_to" value="<?php echo htmlspecialchars($date_to_st); ?>"></div>
            <div class="col-md-1"><button type="submit" class="btn btn-primary btn-sm w-100"><i class="fas fa-filter"></i></button></div>
        </form>
    </div>
</div>

<div class="card shadow mb-4">
    <div class="card-header py-3"><h6 class="m-0 fw-bold text-primary">Lịch sử Điều Chuyển Kho</h6></div>
    <div class="card-body">
        <?php if (!empty($stock_transfers_history)): ?>
        <div class="table-responsive">
            <table class="table table-bordered table-hover table-sm" width="100%" cellspacing="0">
                <thead class="table-light">
                    <tr>
                        <th>Ngày giờ</th>
                        <th>Sản phẩm (SKU)</th>
                        <th>Loại</th>
                        <th>Từ kho/vị trí</th>
                        <th>Đến kho/vị trí</th>
                        <th class="text-end">Số lượng</th>
                        <th>ĐVT</th>
                        <th>Lô</th>
                        <th>Người thực hiện</th>
                        <th>Ghi chú/Tham chiếu</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($stock_transfers_history as $st_item):
                        $is_out = ($st_item['movement_type'] === 'StockTransferOut');
                    ?>
                    <tr class="<?php echo $is_out ? 'table-warning' : 'table-success'; ?>">
                        <td><?php echo date("d/m/Y H:i", strtotime($st_item['movement_date'])); ?></td>
                        <td><?php echo htmlspecialchars($st_item['sku'] . ' - ' . $st_item['product_name']); ?></td>
                        <td><?php echo $is_out ? 'Xuất điều chuyển' : 'Nhập điều chuyển'; ?></td>
                        <td><?php echo htmlspecialchars($is_out ? ($st_item['from_warehouse_name'] ?? 'N/A') . ($st_item['from_location_code'] ? '/'.$st_item['from_location_code'] : '') : '-'); ?></td>
                        <td><?php echo htmlspecialchars(!$is_out ? ($st_item['to_warehouse_name'] ?? 'N/A') . ($st_item['to_location_code'] ? '/'.$st_item['to_location_code'] : '') : '-'); ?></td>
                        <td class="text-end fw-bold"><?php echo number_format(abs($st_item['quantity_changed'])); ?></td>
                        <td><?php echo htmlspecialchars($st_item['unit_of_measure']); ?></td>
                        <td><?php echo htmlspecialchars($is_out ? $st_item['lot_number'] : ($st_item['lot_number'] ?? 'N/A')); // Lot number có thể giống nhau khi chuyển ?></td>
                        <td><?php echo htmlspecialchars($st_item['performed_by_username'] ?? 'N/A'); ?></td>
                        <td><small><?php echo htmlspecialchars($st_item['notes'] ?? ($st_item['reference_document_id'] ? 'Ref: '.$st_item['reference_document_id'] : '')); ?></small></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <!-- Phân trang -->
        <?php // Code phân trang tương tự các trang khác, sử dụng $query_params_st ?>
        <?php else: ?><p class="text-center">Không có lịch sử điều chuyển nào khớp.</p><?php endif; ?>
    </div>
</div>

<?php
if(isset($conn) && $conn) $conn->close();
require_once 'includes/footer_manager.php';
?>