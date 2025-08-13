<?php
$page_title = "Quản lý Đơn Đặt Hàng Bán (SO)";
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
$customer_filter = isset($_GET['customer_id']) ? (int)$_GET['customer_id'] : null;
$status_filter_so = isset($_GET['status']) ? trim($_GET['status']) : '';

// Phân trang
$results_per_page = 10;
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$start_from = ($page - 1) * $results_per_page;

// Xây dựng câu lệnh SQL
$sql_base_so = "FROM sales_orders so
                LEFT JOIN customers c ON so.customer_id = c.customer_id
                LEFT JOIN users u ON so.created_by_user_id = u.user_id
                LEFT JOIN warehouses w ON so.warehouse_id = w.warehouse_id";
$where_clauses_so = []; $params_so = []; $param_types_so = "";

if (!empty($search_term)) {
    $where_clauses_so[] = "(so.so_number LIKE ? OR c.customer_name LIKE ?)";
    $params_so[] = "%".$search_term."%"; $params_so[] = "%".$search_term."%"; $param_types_so .= "ss";
}
if ($customer_filter) {
    $where_clauses_so[] = "so.customer_id = ?";
    $params_so[] = $customer_filter; $param_types_so .= "i";
}
if (!empty($status_filter_so)) {
    $where_clauses_so[] = "so.status = ?";
    $params_so[] = $status_filter_so; $param_types_so .= "s";
}
$sql_where_so = !empty($where_clauses_so) ? " WHERE " . implode(" AND ", $where_clauses_so) : "";

// Tổng số bản ghi
$sql_total_count_so = "SELECT COUNT(so.so_id) AS total " . $sql_base_so . $sql_where_so;
$stmt_total_so = $conn->prepare($sql_total_count_so);
if ($stmt_total_so && !empty($param_types_so)) $stmt_total_so->bind_param($param_types_so, ...$params_so);
if ($stmt_total_so) { $stmt_total_so->execute(); $total_records_so = $stmt_total_so->get_result()->fetch_assoc()['total'] ?? 0; $stmt_total_so->close(); }
else { $total_records_so = 0; error_log("Prepare failed for total SO: ".$conn->error); }
$total_pages_so = ceil($total_records_so / $results_per_page);

// Lấy danh sách SO
$sales_orders = [];
$sql_so_list = "SELECT so.*, c.customer_name, u.username as creator_username, w.warehouse_name
                " . $sql_base_so . $sql_where_so . "
                ORDER BY so.order_date DESC, so.so_id DESC
                LIMIT ?, ?";
$current_params_so = $params_so; $current_param_types_so = $param_types_so;
$current_params_so[] = $start_from; $current_params_so[] = $results_per_page; $current_param_types_so .= "ii";

$stmt_so_list = $conn->prepare($sql_so_list);
if ($stmt_so_list && !empty($current_param_types_so)) $stmt_so_list->bind_param($current_param_types_so, ...$current_params_so);
elseif($stmt_so_list && empty($current_param_types_so)) $stmt_so_list->bind_param("ii", $start_from, $results_per_page);

if ($stmt_so_list) {
    $stmt_so_list->execute();
    $result_so_list = $stmt_so_list->get_result();
    while ($row = $result_so_list->fetch_assoc()) $sales_orders[] = $row;
    $stmt_so_list->close();
} else { error_log("Prepare failed for SO list: ".$conn->error); $message="Lỗi tải DS đơn hàng bán."; $message_type="danger";}

// Lấy danh sách Khách hàng và trạng thái để lọc
$customers_options = []; $sql_cust = "SELECT customer_id, customer_name FROM customers ORDER BY customer_name"; if($res_cust = $conn->query($sql_cust)) while($row=$res_cust->fetch_assoc()) $customers_options[]=$row;
$status_options_so = ['Pending', 'Processing', 'Ready to Ship', 'Partially Shipped', 'Shipped', 'Delivered', 'Cancelled'];
?>

<div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
    <h1 class="h2"><?php echo htmlspecialchars($page_title); ?></h1>
    <div class="btn-toolbar mb-2 mb-md-0">
        <a href="sales_order_form.php?action=add" class="btn btn-success">
            <i class="fas fa-plus me-1"></i> Tạo Đơn Hàng Bán Mới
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
        <form action="sales_orders.php" method="GET" class="row g-3 align-items-end">
            <div class="col-md-4"><label for="search" class="form-label">Tìm kiếm (Số SO, Tên Khách)</label><input type="text" class="form-control form-control-sm" id="search" name="search" value="<?php echo htmlspecialchars($search_term); ?>"></div>
            <div class="col-md-3"><label for="customer_id" class="form-label">Khách hàng</label><select class="form-select form-select-sm" id="customer_id" name="customer_id"><option value="">-- Tất cả --</option><?php foreach ($customers_options as $cust):?><option value="<?php echo $cust['customer_id']; ?>" <?php echo ($customer_filter == $cust['customer_id']) ? 'selected' : ''; ?>><?php echo htmlspecialchars($cust['customer_name']); ?></option><?php endforeach; ?></select></div>
            <div class="col-md-3"><label for="status" class="form-label">Trạng thái</label><select class="form-select form-select-sm" id="status" name="status"><option value="">-- Tất cả --</option><?php foreach ($status_options_so as $st):?><option value="<?php echo $st; ?>" <?php echo ($status_filter_so == $st) ? 'selected' : ''; ?>><?php echo htmlspecialchars(ucfirst(str_replace('_', ' ', $st))); ?></option><?php endforeach; ?></select></div>
            <div class="col-md-2"><button type="submit" class="btn btn-primary btn-sm w-100"><i class="fas fa-filter me-1"></i> Lọc</button></div>
        </form>
    </div>
</div>

<div class="card shadow mb-4">
    <div class="card-header py-3"><h6 class="m-0 fw-bold text-primary">Danh sách Đơn Hàng Bán</h6></div>
    <div class="card-body">
        <?php if (!empty($sales_orders)): ?>
        <div class="table-responsive">
            <table class="table table-bordered table-hover table-sm" width="100%" cellspacing="0">
                <thead class="table-light">
                    <tr>
                        <th>Số SO</th>
                        <th>Khách hàng</th>
                        <th>Ngày đặt</th>
                        <th>Kho xuất</th>
                        <th>Tổng tiền</th>
                        <th>Trạng thái</th>
                        <th>Người tạo</th>
                        <th class="text-center">Hành động</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($sales_orders as $so): ?>
                    <tr>
                        <td><a href="sales_order_view.php?id=<?php echo $so['so_id']; ?>"><?php echo htmlspecialchars($so['so_number']); ?></a></td>
                        <td><?php echo htmlspecialchars($so['customer_name'] ?? 'Khách lẻ'); ?></td>
                        <td><?php echo date("d/m/Y", strtotime($so['order_date'])); ?></td>
                        <td><?php echo htmlspecialchars($so['warehouse_name'] ?? 'N/A'); ?></td>
                        <td class="text-end"><?php echo number_format($so['total_amount'], 0, ',', '.'); ?>đ</td>
                        <td>
                            <span class="badge bg-<?php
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
                        <td><?php echo htmlspecialchars($so['creator_username'] ?? 'N/A'); ?></td>
                        <td class="text-center">
                            <a href="sales_order_view.php?id=<?php echo $so['so_id']; ?>" class="btn btn-info btn-sm" title="Xem chi tiết"><i class="fas fa-eye"></i></a>
                            <?php if (in_array($so['status'], ['Pending', 'Processing'])): ?>
                            <a href="sales_order_form.php?action=edit&id=<?php echo $so['so_id']; ?>" class="btn btn-warning btn-sm" title="Sửa"><i class="fas fa-edit"></i></a>
                            <?php endif; ?>
                            <?php if ($so['status'] === 'Ready to Ship' || $so['status'] === 'Partially Shipped'): ?>
                                <a href="shipment_form.php?so_id=<?php echo $so['so_id']; ?>" class="btn btn-success btn-sm" title="Tạo Phiếu Xuất Kho"><i class="fas fa-shipping-fast"></i></a>
                            <?php endif; ?>
                            <!-- Thêm nút xử lý, hủy tùy theo logic -->
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <!-- Phân trang -->
        <?php if ($total_pages_so > 1):
            $query_params_pg_so = [];
            if (!empty($search_term)) $query_params_pg_so['search'] = $search_term;
            if ($customer_filter) $query_params_pg_so['customer_id'] = $customer_filter;
            if (!empty($status_filter_so)) $query_params_pg_so['status'] = $status_filter_so;
            $query_string_pg_so = http_build_query($query_params_pg_so);
        ?>
        <nav class="mt-3"><ul class="pagination justify-content-center">
            <?php if ($page > 1): ?><li class="page-item"><a class="page-link" href="?page=<?php echo $page - 1; ?><?php echo $query_string_pg_so ? '&'.$query_string_pg_so : ''; ?>">Trước</a></li><?php endif; ?>
            <?php for ($i = 1; $i <= $total_pages_so; $i++): ?><li class="page-item <?php echo ($i == $page) ? 'active' : ''; ?>"><a class="page-link" href="?page=<?php echo $i; ?><?php echo $query_string_pg_so ? '&'.$query_string_pg_so : ''; ?>"><?php echo $i; ?></a></li><?php endfor; ?>
            <?php if ($page < $total_pages_so): ?><li class="page-item"><a class="page-link" href="?page=<?php echo $page + 1; ?><?php echo $query_string_pg_so ? '&'.$query_string_pg_so : ''; ?>">Sau</a></li><?php endif; ?>
        </ul></nav>
        <?php endif; ?>
        <?php else: ?><p class="text-center">Không có đơn hàng bán nào.</p><?php endif; ?>
    </div>
</div>

<?php
$conn->close();
require_once 'includes/footer.php';
?>