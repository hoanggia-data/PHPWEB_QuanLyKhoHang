<?php
$page_title = "Chuẩn bị & Xuất Hàng";
require_once '../db_connect.php';
require_once 'includes/header_staff.php';

// Xử lý thông báo
$message = ''; $message_type = '';
if (isset($_SESSION['message'])) {
    $message = $_SESSION['message']; $message_type = $_SESSION['message_type'];
    unset($_SESSION['message']); unset($_SESSION['message_type']);
}

// Lọc và tìm kiếm
$search_term_so_pps = isset($_GET['search']) ? trim($_GET['search']) : ''; // Tìm theo số SO, tên khách
$warehouse_filter_so_pps = isset($_SESSION['assigned_warehouse_id']) ? (int)$_SESSION['assigned_warehouse_id'] : (isset($_GET['warehouse_id']) ? (int)$_GET['warehouse_id'] : null);
$status_filter_so_pps = isset($_GET['status']) ? $_GET['status'] : 'Pending,Processing'; // Mặc định lấy cả Pending và Processing

// Phân trang
$results_per_page_so_pps = 10;
$page_so_pps = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$start_from_so_pps = ($page_so_pps - 1) * $results_per_page_so_pps;

// Xây dựng câu lệnh SQL
$sql_base_so_pps = "FROM sales_orders so
                    LEFT JOIN customers c ON so.customer_id = c.customer_id
                    LEFT JOIN warehouses w ON so.warehouse_id = w.warehouse_id";

$where_clauses_so_pps = [];
$params_so_pps = [];
$param_types_so_pps = "";

// Xử lý status filter (có thể có nhiều status)
if (!empty($status_filter_so_pps)) {
    $statuses = explode(',', $status_filter_so_pps);
    $status_placeholders = implode(',', array_fill(0, count($statuses), '?'));
    $where_clauses_so_pps[] = "so.status IN (" . $status_placeholders . ")";
    foreach ($statuses as $status_item) {
        $params_so_pps[] = trim($status_item);
        $param_types_so_pps .= "s";
    }
} else { // Nếu không có filter status, mặc định lấy Pending và Processing
    $where_clauses_so_pps[] = "so.status IN (?, ?)";
    $params_so_pps[] = 'Pending'; $params_so_pps[] = 'Processing';
    $param_types_so_pps .= "ss";
}


if (!empty($search_term_so_pps)) {
    $where_clauses_so_pps[] = "(so.so_number LIKE ? OR c.customer_name LIKE ?)";
    $params_so_pps[] = "%" . $search_term_so_pps . "%";
    $params_so_pps[] = "%" . $search_term_so_pps . "%";
    $param_types_so_pps .= "ss";
}
if ($warehouse_filter_so_pps) {
    $where_clauses_so_pps[] = "so.warehouse_id = ?";
    $params_so_pps[] = $warehouse_filter_so_pps;
    $param_types_so_pps .= "i";
}

$sql_where_so_pps = " WHERE " . implode(" AND ", $where_clauses_so_pps);

// Đếm tổng số bản ghi
$sql_total_count_so_pps = "SELECT COUNT(so.so_id) AS total " . $sql_base_so_pps . $sql_where_so_pps;
$stmt_total_so_pps = $conn->prepare($sql_total_count_so_pps);
if ($stmt_total_so_pps && !empty($param_types_so_pps)) {
    $stmt_total_so_pps->bind_param($param_types_so_pps, ...$params_so_pps);
}
if ($stmt_total_so_pps) {
    $stmt_total_so_pps->execute();
    $total_records_so_pps = $stmt_total_so_pps->get_result()->fetch_assoc()['total'] ?? 0;
    $stmt_total_so_pps->close();
} else {
    $total_records_so_pps = 0; error_log("Prepare failed for total SOs PPS: " . $conn->error);
}
$total_pages_so_pps = ceil($total_records_so_pps / $results_per_page_so_pps);

// Lấy danh sách SO
$sales_orders_to_process = [];
$sql_so_list_pps = "SELECT so.so_id, so.so_number, c.customer_name, so.order_date, w.warehouse_name, so.status, so.shipping_address,
                           (SELECT SUM(soi.quantity_ordered) FROM sales_order_items soi WHERE soi.so_id = so.so_id) as total_items_ordered
                    " . $sql_base_so_pps . $sql_where_so_pps . "
                    ORDER BY so.order_date ASC, so.so_id ASC
                    LIMIT ?, ?";

$current_params_so_pps = $params_so_pps;
$current_param_types_so_pps = $param_types_so_pps;
$current_params_so_pps[] = $start_from_so_pps;
$current_params_so_pps[] = $results_per_page_so_pps;
$current_param_types_so_pps .= "ii";

$stmt_so_list_pps = $conn->prepare($sql_so_list_pps);
if ($stmt_so_list_pps && !empty($current_param_types_so_pps)) {
    $stmt_so_list_pps->bind_param($current_param_types_so_pps, ...$current_params_so_pps);
} elseif ($stmt_so_list_pps && empty($current_param_types_so_pps)) {
    $stmt_so_list_pps->bind_param("ii", $start_from_so_pps, $results_per_page_so_pps);
}

if ($stmt_so_list_pps) {
    $stmt_so_list_pps->execute();
    $result_so_list_pps = $stmt_so_list_pps->get_result();
    while ($row = $result_so_list_pps->fetch_assoc()) {
        $sales_orders_to_process[] = $row;
    }
    $stmt_so_list_pps->close();
} else {
    error_log("Prepare failed for SO list PPS: " . $conn->error);
    $message = "Lỗi khi tải danh sách đơn hàng cần xử lý."; $message_type = 'danger';
}

// Lấy danh sách Kho để lọc
$warehouses_options_so_pps = [];
$sql_w_so_pps_opts = "SELECT warehouse_id, warehouse_name FROM warehouses ";
if (isset($_SESSION['assigned_warehouse_id'])) {
    $sql_w_so_pps_opts .= " WHERE warehouse_id = " . (int)$_SESSION['assigned_warehouse_id'];
}
$sql_w_so_pps_opts .= " ORDER BY warehouse_name";
if($res_w_so_pps_opts=$conn->query($sql_w_so_pps_opts)) while($r=$res_w_so_pps_opts->fetch_assoc()) $warehouses_options_so_pps[]=$r;

$status_options_so_pps_select = ['Pending' => 'Chờ xử lý', 'Processing' => 'Đang xử lý', 'Ready to Ship' => 'Sẵn sàng xuất'];
?>

<div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
    <h1 class="h2"><?php echo htmlspecialchars($page_title); ?></h1>
    <!-- Có thể thêm nút "In tất cả Picking List của các đơn đã chọn" -->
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
        <form action="pick_pack_ship.php" method="GET" class="row g-3 align-items-end">
            <div class="col-md-4">
                <label for="search_so_pps" class="form-label">Tìm kiếm (Số SO, Tên Khách)</label>
                <input type="text" class="form-control form-control-sm" id="search_so_pps" name="search" value="<?php echo htmlspecialchars($search_term_so_pps); ?>">
            </div>
            <div class="col-md-3">
                <label for="warehouse_id_so_pps" class="form-label">Kho xuất</label>
                <select class="form-select form-select-sm" id="warehouse_id_so_pps" name="warehouse_id" <?php echo isset($_SESSION['assigned_warehouse_id']) ? 'disabled' : ''; ?>>
                    <option value="">-- Tất cả kho --</option>
                    <?php foreach ($warehouses_options_so_pps as $wh): ?>
                        <option value="<?php echo $wh['warehouse_id']; ?>" <?php echo ($warehouse_filter_so_pps == $wh['warehouse_id']) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($wh['warehouse_name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                 <?php if (isset($_SESSION['assigned_warehouse_id'])): ?>
                    <input type="hidden" name="warehouse_id" value="<?php echo (int)$_SESSION['assigned_warehouse_id']; ?>">
                <?php endif; ?>
            </div>
            <div class="col-md-3">
                <label for="status_so_pps" class="form-label">Trạng thái SO</label>
                <select class="form-select form-select-sm" id="status_so_pps" name="status">
                    <option value="Pending,Processing" <?php echo ($status_filter_so_pps === 'Pending,Processing') ? 'selected' : ''; ?>>Chờ xử lý & Đang xử lý</option>
                    <option value="Pending" <?php echo ($status_filter_so_pps === 'Pending') ? 'selected' : ''; ?>>Chờ xử lý (Pending)</option>
                    <option value="Processing" <?php echo ($status_filter_so_pps === 'Processing') ? 'selected' : ''; ?>>Đang xử lý (Processing)</option>
                    <option value="Ready to Ship" <?php echo ($status_filter_so_pps === 'Ready to Ship') ? 'selected' : ''; ?>>Sẵn sàng xuất</option>
                    <option value="">-- Tất cả --</option>
                </select>
            </div>
            <div class="col-md-2">
                <button type="submit" class="btn btn-primary btn-sm w-100"><i class="fas fa-filter me-1"></i> Lọc</button>
            </div>
        </form>
    </div>
</div>

<div class="card shadow mb-4">
    <div class="card-header py-3">
        <h6 class="m-0 fw-bold text-primary">Danh sách Đơn Hàng Bán Cần Xử Lý</h6>
    </div>
    <div class="card-body">
        <?php if (!empty($sales_orders_to_process)): ?>
        <div class="table-responsive">
            <table class="table table-bordered table-hover table-sm" width="100%" cellspacing="0">
                <thead class="table-light">
                    <tr>
                        <th>Số SO</th>
                        <th>Khách hàng</th>
                        <th>Ngày đặt</th>
                        <th>Kho xuất</th>
                        <th class="text-end">Số loại SP</th>
                        <th>Địa chỉ giao</th>
                        <th>Trạng thái</th>
                        <th class="text-center">Hành động</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($sales_orders_to_process as $so_pps): ?>
                    <tr>
                        <td><a href="../admin/sales_order_view.php?id=<?php echo $so_pps['so_id']; ?>" target="_blank" title="Xem chi tiết SO"><?php echo htmlspecialchars($so_pps['so_number']); ?></a></td>
                        <td><?php echo htmlspecialchars($so_pps['customer_name'] ?? 'Khách lẻ'); ?></td>
                        <td><?php echo date("d/m/Y", strtotime($so_pps['order_date'])); ?></td>
                        <td><?php echo htmlspecialchars($so_pps['warehouse_name']); ?></td>
                        <td class="text-end"><?php echo number_format($so_pps['total_items_ordered']); ?></td>
                        <td><small><?php echo htmlspecialchars($so_pps['shipping_address'] ?? 'N/A'); ?></small></td>
                        <td>
                             <span class="badge bg-<?php /* ... (logic màu status SO) ... */
                                switch ($so_pps['status']) {
                                    case 'Pending': echo 'secondary'; break;
                                    case 'Processing': echo 'info'; break;
                                    case 'Ready to Ship': echo 'primary'; break;
                                    default: echo 'light';
                                }
                            ?>"><?php echo htmlspecialchars(ucfirst(str_replace('_', ' ', $so_pps['status']))); ?></span>
                        </td>
                        <td class="text-center">
                            <button type="button" class="btn btn-outline-primary btn-sm view-items-btn" data-bs-toggle="modal" data-bs-target="#soItemsModal" data-so-id="<?php echo $so_pps['so_id']; ?>" title="Xem sản phẩm cần lấy">
                                <i class="fas fa-list-ul"></i> Lấy hàng
                            </button>
                            <?php if ($so_pps['status'] === 'Pending'): ?>
                                <a href="process_so_action.php?action=start_processing&id=<?php echo $so_pps['so_id']; ?>&csrf_token=<?php echo $_SESSION['csrf_token'] ?? '';?>" class="btn btn-outline-info btn-sm" title="Bắt đầu xử lý" onclick="return confirm('Xác nhận bắt đầu xử lý đơn hàng này?');"><i class="fas fa-play"></i></a>
                            <?php elseif ($so_pps['status'] === 'Processing'): ?>
                                <a href="process_so_action.php?action=ready_to_ship&id=<?php echo $so_pps['so_id']; ?>&csrf_token=<?php echo $_SESSION['csrf_token'] ?? '';?>" class="btn btn-outline-success btn-sm" title="Hoàn tất chuẩn bị" onclick="return confirm('Xác nhận đơn hàng đã được chuẩn bị xong và sẵn sàng xuất?');"><i class="fas fa-check-double"></i></a>
                            <?php elseif ($so_pps['status'] === 'Ready to Ship'): ?>
                                <a href="../admin/shipment_form.php?so_id=<?php echo $so_pps['so_id']; ?>" class="btn btn-success btn-sm" title="Tạo Phiếu Xuất" target="_blank"><i class="fas fa-truck"></i> Xuất</a>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <!-- Phân trang -->
        <?php // Code phân trang tương tự các trang khác, sử dụng $query_params_so_pps ?>
        <?php else: ?><p class="text-center">Không có đơn hàng nào cần xử lý theo bộ lọc hiện tại.</p><?php endif; ?>
    </div>
</div>

<!-- Modal Chi Tiết Sản Phẩm Cần Lấy (Picking List) -->
<div class="modal fade" id="soItemsModal" tabindex="-1" aria-labelledby="soItemsModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="soItemsModalLabel">Chi tiết Sản phẩm Cần Lấy Hàng</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body" id="soItemsModalBody">
        <!-- Nội dung sẽ được load bằng AJAX -->
        <p class="text-center"><i class="fas fa-spinner fa-spin"></i> Đang tải dữ liệu...</p>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Đóng</button>
        <button type="button" class="btn btn-primary" onclick="printPickingList()"><i class="fas fa-print"></i> In Phiếu Lấy Hàng</button>
      </div>
    </div>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const soItemsModal = new bootstrap.Modal(document.getElementById('soItemsModal'));
    const soItemsModalBody = document.getElementById('soItemsModalBody');

    document.querySelectorAll('.view-items-btn').forEach(button => {
        button.addEventListener('click', function () {
            const soId = this.dataset.soId;
            soItemsModalBody.innerHTML = '<p class="text-center"><i class="fas fa-spinner fa-spin"></i> Đang tải dữ liệu...</p>';
            // AJAX call để lấy chi tiết item của SO
            // Cần tạo file: ajax_get_so_items_for_picking.php
            fetch(`ajax_get_so_items_for_picking.php?so_id=${soId}`)
                .then(response => response.json())
                .then(data => {
                    if (data.success && data.items.length > 0) {
                        let html = `<h5 class="mb-3">Đơn hàng: ${data.so_number || 'N/A'}</h5>
                                    <p>Khách hàng: ${data.customer_name || 'Khách lẻ'}</p>
                                    <p>Kho xuất: ${data.warehouse_name || 'N/A'}</p>
                                    <table class="table table-sm table-bordered" id="picking-list-table">
                                        <thead><tr><th>#</th><th>SKU</th><th>Tên sản phẩm</th><th>ĐVT</th><th class="text-end">SL Cần Lấy</th><th>Vị trí (Gợi ý)</th><th>Lô (Gợi ý)</th><th>Đã lấy (SL)</th></tr></thead>
                                        <tbody>`;
                        data.items.forEach((item, index) => {
                            html += `<tr>
                                        <td>${index + 1}</td>
                                        <td>${item.sku}</td>
                                        <td>${item.product_name}</td>
                                        <td>${item.unit_of_measure}</td>
                                        <td class="text-end">${item.quantity_to_pick}</td>
                                        <td>${item.suggested_location || ''}</td>
                                        <td>${item.suggested_lot || ''}</td>
                                        <td><input type="number" class="form-control form-control-sm picked-qty" min="0" max="${item.quantity_to_pick}" style="width:80px;"></td>
                                     </tr>`;
                        });
                        html += `</tbody></table>`;
                        soItemsModalBody.innerHTML = html;
                    } else if(data.success && data.items.length === 0) {
                         soItemsModalBody.innerHTML = '<p class="text-danger">Không có sản phẩm nào trong đơn hàng này hoặc đã xử lý xong.</p>';
                    }
                    else {
                        soItemsModalBody.innerHTML = `<p class="text-danger">Lỗi khi tải chi tiết đơn hàng: ${data.message || 'Unknown error'}</p>`;
                    }
                })
                .catch(error => {
                    console.error('Error fetching SO items:', error);
                    soItemsModalBody.innerHTML = '<p class="text-danger">Lỗi kết nối khi tải chi tiết đơn hàng.</p>';
                });
        });
    });
});

function printPickingList() {
    const modalBody = document.getElementById('soItemsModalBody').cloneNode(true);
    // Loại bỏ input số lượng đã lấy khi in (hoặc giữ lại tùy yêu cầu)
    modalBody.querySelectorAll('.picked-qty').forEach(input => {
        const parentTd = input.parentNode;
        parentTd.textContent = ''; // Hoặc để trống, hoặc hiển thị giá trị đã nhập
        // Hoặc nếu muốn in cả input thì không cần làm gì
    });

    const printWindow = window.open('', '_blank');
    printWindow.document.write('<html><head><title>Phiếu Lấy Hàng</title>');
    printWindow.document.write('<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">'); // Thêm CSS Bootstrap
    printWindow.document.write('<style>body{padding:15px;} table{font-size:0.9rem;} .picked-qty{display:none !important;} @media print{.btn{display:none;}}</style>');
    printWindow.document.write('</head><body>');
    printWindow.document.write('<h3>PHIẾU LẤY HÀNG</h3>');
    printWindow.document.write(modalBody.innerHTML);
    printWindow.document.write('</body></html>');
    printWindow.document.close();
    printWindow.print();
}
</script>
<?php
if(isset($conn) && $conn) $conn->close();
require_once 'includes/footer_staff.php';
?>