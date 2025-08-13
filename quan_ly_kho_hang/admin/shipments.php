<?php
$page_title = "Quản lý Phiếu Xuất Kho";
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
$so_filter = isset($_GET['so_id']) ? (int)$_GET['so_id'] : null; // Lọc theo SO ID (nếu người dùng nhập trực tiếp ID)
$customer_filter = isset($_GET['customer_id']) ? (int)$_GET['customer_id'] : null;
$warehouse_filter = isset($_GET['warehouse_id']) ? (int)$_GET['warehouse_id'] : null;
// Thêm bộ lọc theo ngày nếu cần

// Phân trang
$results_per_page = 10;
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$start_from = ($page - 1) * $results_per_page;

// Xây dựng câu lệnh SQL
$sql_base = "FROM shipments sh
             LEFT JOIN sales_orders so ON sh.so_id = so.so_id
             LEFT JOIN customers c ON sh.customer_id = c.customer_id  -- Hoặc c ON so.customer_id = c.customer_id nếu customer_id chỉ có ở SO
             LEFT JOIN warehouses w ON sh.warehouse_id = w.warehouse_id
             LEFT JOIN users u ON sh.shipped_by_user_id = u.user_id";
$where_clauses = []; $params = []; $param_types = "";

if (!empty($search_term)) {
    $where_clauses[] = "(sh.shipment_number LIKE ? OR so.so_number LIKE ? OR c.customer_name LIKE ? OR sh.tracking_number LIKE ?)";
    $params[] = "%".$search_term."%"; $params[] = "%".$search_term."%"; $params[] = "%".$search_term."%"; $params[] = "%".$search_term."%";
    $param_types .= "ssss";
}
if ($so_filter) { // Tìm SO theo ID
    $stmt_find_so = $conn->prepare("SELECT so_id FROM sales_orders WHERE so_id = ? OR so_number LIKE ?");
    $search_so_like = "%".$so_filter."%"; // Dùng so_filter như một phần của so_number
    if ($stmt_find_so) {
        $stmt_find_so->bind_param("is", $so_filter, $search_so_like);
        $stmt_find_so->execute();
        $res_so_id = $stmt_find_so->get_result()->fetch_assoc();
        if ($res_so_id) {
            $where_clauses[] = "sh.so_id = ?";
            $params[] = $res_so_id['so_id']; $param_types .= "i";
        } else {
             $where_clauses[] = "1 = 0"; // No SO found, return no results
        }
        $stmt_find_so->close();
    }
}
if ($customer_filter) {
    $where_clauses[] = "sh.customer_id = ?"; // Giả sử shipment có customer_id
    $params[] = $customer_filter; $param_types .= "i";
}
if ($warehouse_filter) {
    $where_clauses[] = "sh.warehouse_id = ?";
    $params[] = $warehouse_filter; $param_types .= "i";
}
$sql_where = !empty($where_clauses) ? " WHERE " . implode(" AND ", $where_clauses) : "";

// Tổng số bản ghi
$sql_total_count = "SELECT COUNT(sh.shipment_id) AS total " . $sql_base . $sql_where;
$stmt_total = $conn->prepare($sql_total_count);
if ($stmt_total && !empty($param_types)) $stmt_total->bind_param($param_types, ...$params);
if ($stmt_total) { $stmt_total->execute(); $total_records = $stmt_total->get_result()->fetch_assoc()['total'] ?? 0; $stmt_total->close(); }
else { $total_records = 0; error_log("Prepare failed for total shipments: ".$conn->error); }
$total_pages = ceil($total_records / $results_per_page);

// Lấy danh sách Shipments
$shipments_list = [];
$sql_ship_list = "SELECT sh.*, so.so_number, c.customer_name, w.warehouse_name, u.username as shipper_username
                 " . $sql_base . $sql_where . "
                 ORDER BY sh.shipment_date DESC, sh.shipment_id DESC
                 LIMIT ?, ?";
$current_params = $params; $current_param_types = $param_types;
$current_params[] = $start_from; $current_params[] = $results_per_page; $current_param_types .= "ii";

$stmt_ship_list = $conn->prepare($sql_ship_list);
if ($stmt_ship_list && !empty($current_param_types)) $stmt_ship_list->bind_param($current_param_types, ...$current_params);
elseif($stmt_ship_list && empty($current_param_types)) $stmt_ship_list->bind_param("ii", $start_from, $results_per_page);

if ($stmt_ship_list) {
    $stmt_ship_list->execute();
    $result_ship_list = $stmt_ship_list->get_result();
    while ($row = $result_ship_list->fetch_assoc()) $shipments_list[] = $row;
    $stmt_ship_list->close();
} else { error_log("Prepare failed for shipment list: ".$conn->error); $message="Lỗi tải DS phiếu xuất kho."; $message_type="danger";}

// Lấy danh sách Khách hàng và Kho để lọc
$customers_options_ship = []; $sql_c_ship = "SELECT customer_id, customer_name FROM customers ORDER BY customer_name"; if($res_c_ship = $conn->query($sql_c_ship)) while($r=$res_c_ship->fetch_assoc()) $customers_options_ship[]=$r;
$warehouses_options_ship = []; $sql_w_ship = "SELECT warehouse_id, warehouse_name FROM warehouses ORDER BY warehouse_name"; if($res_w_ship = $conn->query($sql_w_ship)) while($r=$res_w_ship->fetch_assoc()) $warehouses_options_ship[]=$r;
?>

<div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
    <h1 class="h2"><?php echo htmlspecialchars($page_title); ?></h1>
    <div class="btn-toolbar mb-2 mb-md-0">
        <a href="shipment_form.php" class="btn btn-success">
            <i class="fas fa-plus me-1"></i> Tạo Phiếu Xuất Kho Mới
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
        <form action="shipments.php" method="GET" class="row g-3 align-items-end">
            <div class="col-md-3"><label for="search_ship" class="form-label">Tìm (Số PX, SO, Khách, Vận đơn)</label><input type="text" class="form-control form-control-sm" id="search_ship" name="search" value="<?php echo htmlspecialchars($search_term); ?>"></div>
            <div class="col-md-3"><label for="so_id_filter_ship" class="form-label">Theo Số SO (ID hoặc số SO)</label><input type="text" class="form-control form-control-sm" id="so_id_filter_ship" name="so_id" placeholder="Nhập ID SO hoặc Số SO" value="<?php echo htmlspecialchars($so_filter); ?>"></div>
            <div class="col-md-2"><label for="customer_id_ship" class="form-label">Khách hàng</label><select class="form-select form-select-sm" name="customer_id"><option value="">-- Tất cả --</option><?php foreach ($customers_options_ship as $c):?><option value="<?php echo $c['customer_id']; ?>" <?php echo ($customer_filter == $c['customer_id'])?'selected':'';?>><?php echo htmlspecialchars($c['customer_name']);?></option><?php endforeach; ?></select></div>
            <div class="col-md-2"><label for="warehouse_id_ship" class="form-label">Kho xuất</label><select class="form-select form-select-sm" name="warehouse_id"><option value="">-- Tất cả --</option><?php foreach ($warehouses_options_ship as $w):?><option value="<?php echo $w['warehouse_id']; ?>" <?php echo ($warehouse_filter == $w['warehouse_id'])?'selected':'';?>><?php echo htmlspecialchars($w['warehouse_name']);?></option><?php endforeach; ?></select></div>
            <div class="col-md-2"><button type="submit" class="btn btn-primary btn-sm w-100"><i class="fas fa-filter me-1"></i> Lọc</button></div>
        </form>
    </div>
</div>

<div class="card shadow mb-4">
    <div class="card-header py-3"><h6 class="m-0 fw-bold text-primary">Danh sách Phiếu Xuất Kho</h6></div>
    <div class="card-body">
        <?php if (!empty($shipments_list)): ?>
        <div class="table-responsive">
            <table class="table table-bordered table-hover table-sm" width="100%" cellspacing="0">
                <thead class="table-light">
                    <tr>
                        <th>Số Phiếu Xuất</th>
                        <th>Số SO (nếu có)</th>
                        <th>Khách hàng</th>
                        <th>Kho xuất</th>
                        <th>Ngày xuất</th>
                        <th>Người xuất</th>
                        <th>ĐV Vận chuyển</th>
                        <th>Mã Vận đơn</th>
                        <th class="text-center">Hành động</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($shipments_list as $ship): ?>
                    <tr>
                        <td><a href="shipment_view.php?id=<?php echo $ship['shipment_id']; ?>"><?php echo htmlspecialchars($ship['shipment_number']); ?></a></td>
                        <td><?php echo htmlspecialchars($ship['so_number'] ?? 'N/A'); ?></td>
                        <td><?php echo htmlspecialchars($ship['customer_name'] ?? 'N/A'); ?></td>
                        <td><?php echo htmlspecialchars($ship['warehouse_name']); ?></td>
                        <td><?php echo date("d/m/Y H:i", strtotime($ship['shipment_date'])); ?></td>
                        <td><?php echo htmlspecialchars($ship['shipper_username'] ?? 'N/A'); ?></td>
                        <td><?php echo htmlspecialchars($ship['carrier_name'] ?? 'N/A'); ?></td>
                        <td><?php echo htmlspecialchars($ship['tracking_number'] ?? 'N/A'); ?></td>
                        <td class="text-center">
                            <a href="shipment_view.php?id=<?php echo $ship['shipment_id']; ?>" class="btn btn-info btn-sm" title="Xem chi tiết"><i class="fas fa-eye"></i></a>
                            <!-- Thông thường không cho sửa/xóa Phiếu Xuất để đảm bảo lịch sử.
                                 Nếu cần hủy, nên có quy trình riêng và cập nhật trạng thái. -->
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <!-- Phân trang -->
        <?php if ($total_pages > 1):
            $query_params_pg_ship = [];
            if (!empty($search_term)) $query_params_pg_ship['search'] = $search_term;
            if ($so_filter) $query_params_pg_ship['so_id'] = $so_filter;
            if ($customer_filter) $query_params_pg_ship['customer_id'] = $customer_filter;
            if ($warehouse_filter) $query_params_pg_ship['warehouse_id'] = $warehouse_filter;
            $query_string_pg_ship = http_build_query($query_params_pg_ship);
        ?>
        <nav class="mt-3"><ul class="pagination justify-content-center">
            <?php if ($page > 1): ?><li class="page-item"><a class="page-link" href="?page=<?php echo $page - 1; ?><?php echo $query_string_pg_ship ? '&'.$query_string_pg_ship : ''; ?>">Trước</a></li><?php endif; ?>
            <?php for ($i = 1; $i <= $total_pages; $i++): ?><li class="page-item <?php echo ($i == $page) ? 'active' : ''; ?>"><a class="page-link" href="?page=<?php echo $i; ?><?php echo $query_string_pg_ship ? '&'.$query_string_pg_ship : ''; ?>"><?php echo $i; ?></a></li><?php endfor; ?>
            <?php if ($page < $total_pages): ?><li class="page-item"><a class="page-link" href="?page=<?php echo $page + 1; ?><?php echo $query_string_pg_ship ? '&'.$query_string_pg_ship : ''; ?>">Sau</a></li><?php endif; ?>
        </ul></nav>
        <?php endif; ?>
        <?php else: ?><p class="text-center">Không có phiếu xuất kho nào.</p><?php endif; ?>
    </div>
</div>

<?php
$conn->close();
require_once 'includes/footer.php';
?>