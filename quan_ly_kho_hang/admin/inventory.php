<?php
$page_title = "Quản lý Tồn Kho";
require_once '../db_connect.php';
require_once 'includes/header.php';

// Xử lý thông báo
$message = '';
$message_type = '';
if (isset($_SESSION['message'])) {
    $message = $_SESSION['message'];
    $message_type = $_SESSION['message_type'];
    unset($_SESSION['message']);
    unset($_SESSION['message_type']);
}

// Lọc và tìm kiếm (ví dụ cơ bản)
$search_term = isset($_GET['search']) ? trim($_GET['search']) : '';
$warehouse_filter = isset($_GET['warehouse_id']) ? (int)$_GET['warehouse_id'] : null;
$category_filter = isset($_GET['category_id']) ? (int)$_GET['category_id'] : null;

// Cấu hình phân trang
$results_per_page = 15;
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$start_from = ($page - 1) * $results_per_page;

// Xây dựng câu lệnh SQL với các điều kiện lọc
$sql_base = "FROM products p
             LEFT JOIN categories cat ON p.category_id = cat.category_id
             LEFT JOIN inventory inv ON p.product_id = inv.product_id
             LEFT JOIN warehouses w ON inv.warehouse_id = w.warehouse_id
             LEFT JOIN locations loc ON inv.location_id = loc.location_id";

$where_clauses = [];
$params = [];
$param_types = "";

if (!empty($search_term)) {
    $where_clauses[] = "(p.sku LIKE ? OR p.product_name LIKE ?)";
    $params[] = "%" . $search_term . "%";
    $params[] = "%" . $search_term . "%";
    $param_types .= "ss";
}
if ($warehouse_filter) {
    $where_clauses[] = "inv.warehouse_id = ?";
    $params[] = $warehouse_filter;
    $param_types .= "i";
}
if ($category_filter) {
    $where_clauses[] = "p.category_id = ?";
    $params[] = $category_filter;
    $param_types .= "i";
}

$sql_where = "";
if (!empty($where_clauses)) {
    $sql_where = " WHERE " . implode(" AND ", $where_clauses);
}

// Lấy tổng số bản ghi (có thể cần tối ưu cho CSDL lớn)
// Đối với bảng inventory, một sản phẩm có thể có nhiều dòng (theo lô, vị trí)
// Nên chúng ta có thể group by product_id để đếm số sản phẩm duy nhất có tồn kho
$sql_total_count = "SELECT COUNT(DISTINCT p.product_id) AS total ";
$sql_total = $sql_total_count . $sql_base . $sql_where;

$stmt_total = $conn->prepare($sql_total);
if ($stmt_total && !empty($param_types)) {
    $stmt_total->bind_param($param_types, ...$params);
}
if ($stmt_total) {
    $stmt_total->execute();
    $total_records = $stmt_total->get_result()->fetch_assoc()['total'] ?? 0;
    $stmt_total->close();
} else {
    $total_records = 0;
    error_log("Prepare failed for total count inventory: " . $conn->error);
}
$total_pages = ceil($total_records / $results_per_page);


// Lấy danh sách tồn kho chi tiết (có thể group nếu muốn xem tổng)
// Ở đây hiển thị mỗi dòng inventory (nếu sản phẩm có nhiều lô/vị trí)
$inventory_items = [];
$sql_inventory = "SELECT p.product_id, p.sku, p.product_name, p.unit_of_measure,
                         cat.category_name,
                         w.warehouse_name,
                         loc.location_code,
                         inv.quantity_on_hand, inv.lot_number, inv.expiry_date, inv.inventory_id
                  " . $sql_base . $sql_where . "
                  ORDER BY p.product_name ASC, inv.lot_number ASC
                  LIMIT ?, ?";

$stmt_inventory = $conn->prepare($sql_inventory);
$current_params = $params; // Sao chép params để thêm limit
$current_param_types = $param_types;

$current_params[] = $start_from;
$current_params[] = $results_per_page;
$current_param_types .= "ii";

if ($stmt_inventory && !empty($current_param_types)) {
    $stmt_inventory->bind_param($current_param_types, ...$current_params);
} elseif ($stmt_inventory && empty($current_param_types)){ // No filters, only limit
     $stmt_inventory->bind_param("ii", $start_from, $results_per_page);
}


if ($stmt_inventory) {
    $stmt_inventory->execute();
    $result_inventory = $stmt_inventory->get_result();
    if ($result_inventory->num_rows > 0) {
        while ($row = $result_inventory->fetch_assoc()) {
            $inventory_items[] = $row;
        }
    }
    $stmt_inventory->close();
} else {
    error_log("Prepare failed for inventory list: " . $conn->error);
    $message = "Lỗi khi tải danh sách tồn kho.";
    $message_type = 'danger';
}

// Lấy danh sách kho và danh mục để lọc
$warehouses_options = [];
$sql_warehouses = "SELECT warehouse_id, warehouse_name FROM warehouses ORDER BY warehouse_name";
$result_warehouses = $conn->query($sql_warehouses);
if ($result_warehouses) while ($row = $result_warehouses->fetch_assoc()) $warehouses_options[] = $row;

$categories_options = [];
$sql_categories = "SELECT category_id, category_name FROM categories ORDER BY category_name";
$result_categories = $conn->query($sql_categories);
if ($result_categories) while ($row = $result_categories->fetch_assoc()) $categories_options[] = $row;

?>

<div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
    <h1 class="h2"><?php echo htmlspecialchars($page_title); ?></h1>
    <div class="btn-toolbar mb-2 mb-md-0">
        <a href="inventory_adjustment_form.php" class="btn btn-warning">
            <i class="fas fa-exchange-alt me-1"></i> Điều chỉnh Tồn Kho
        </a>
        <!-- Có thể thêm nút Xuất Excel -->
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
    <div class="card-header py-3">
        <h6 class="m-0 fw-bold text-primary">Bộ lọc Tồn Kho</h6>
    </div>
    <div class="card-body">
        <form action="inventory.php" method="GET" class="row g-3 align-items-end">
            <div class="col-md-4">
                <label for="search" class="form-label">Tìm kiếm (SKU, Tên SP)</label>
                <input type="text" class="form-control form-control-sm" id="search" name="search" value="<?php echo htmlspecialchars($search_term); ?>">
            </div>
            <div class="col-md-3">
                <label for="warehouse_id" class="form-label">Kho</label>
                <select class="form-select form-select-sm" id="warehouse_id" name="warehouse_id">
                    <option value="">-- Tất cả kho --</option>
                    <?php foreach ($warehouses_options as $wh): ?>
                        <option value="<?php echo $wh['warehouse_id']; ?>" <?php echo ($warehouse_filter == $wh['warehouse_id']) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($wh['warehouse_name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label for="category_id" class="form-label">Danh mục</label>
                <select class="form-select form-select-sm" id="category_id" name="category_id">
                    <option value="">-- Tất cả danh mục --</option>
                    <?php foreach ($categories_options as $cat): ?>
                        <option value="<?php echo $cat['category_id']; ?>" <?php echo ($category_filter == $cat['category_id']) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($cat['category_name']); ?>
                        </option>
                    <?php endforeach; ?>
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
        <h6 class="m-0 fw-bold text-primary">Chi tiết Tồn Kho</h6>
    </div>
    <div class="card-body">
        <?php if (!empty($inventory_items)): ?>
            <div class="table-responsive">
                <table class="table table-bordered table-hover table-sm" id="dataTableInventory" width="100%" cellspacing="0">
                    <thead class="table-light">
                        <tr>
                            <th>ID Tồn</th>
                            <th>SKU</th>
                            <th>Tên sản phẩm</th>
                            <th>Danh mục</th>
                            <th>Kho</th>
                            <th>Vị trí</th>
                            <th>Số lượng</th>
                            <th>ĐVT</th>
                            <th>Số lô</th>
                            <th>Hạn sử dụng</th>
                            <!-- <th>Hành động</th> -->
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($inventory_items as $item): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($item['inventory_id']); ?></td>
                                <td><?php echo htmlspecialchars($item['sku']); ?></td>
                                <td><?php echo htmlspecialchars($item['product_name']); ?></td>
                                <td><?php echo htmlspecialchars($item['category_name'] ?? 'N/A'); ?></td>
                                <td><?php echo htmlspecialchars($item['warehouse_name'] ?? 'N/A'); ?></td>
                                <td><?php echo htmlspecialchars($item['location_code'] ?? 'N/A'); ?></td>
                                <td class="text-end fw-bold <?php echo ($item['quantity_on_hand'] <= 0) ? 'text-danger' : ''; ?>">
                                    <?php echo number_format($item['quantity_on_hand']); ?>
                                </td>
                                <td><?php echo htmlspecialchars($item['unit_of_measure']); ?></td>
                                <td><?php echo htmlspecialchars($item['lot_number'] ?? 'N/A'); ?></td>
                                <td><?php echo $item['expiry_date'] ? date("d/m/Y", strtotime($item['expiry_date'])) : 'N/A'; ?></td>
                                <!-- <td class="text-center">
                                    <button class="btn btn-outline-info btn-sm" title="Xem chi tiết Lịch sử" onclick="viewHistory(<?php echo $item['product_id']; ?>)">
                                        <i class="fas fa-history"></i>
                                    </button>
                                </td> -->
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Phân trang -->
            <?php if ($total_pages > 1): ?>
            <nav aria-label="Page navigation">
                <ul class="pagination justify-content-center mt-3">
                    <?php
                    // Xây dựng query string cho phân trang, giữ lại các bộ lọc hiện tại
                    $query_params = [];
                    if (!empty($search_term)) $query_params['search'] = $search_term;
                    if ($warehouse_filter) $query_params['warehouse_id'] = $warehouse_filter;
                    if ($category_filter) $query_params['category_id'] = $category_filter;
                    $query_string = http_build_query($query_params);
                    ?>

                    <?php if ($page > 1): ?>
                        <li class="page-item"><a class="page-link" href="?page=<?php echo $page - 1; ?><?php echo $query_string ? '&'.$query_string : ''; ?>">Trước</a></li>
                    <?php endif; ?>
                    <?php
                        $num_links = 2; // Số link ở mỗi bên của trang hiện tại
                        $start_loop = max(1, $page - $num_links);
                        $end_loop = min($total_pages, $page + $num_links);

                        if ($start_loop > 1) {
                            echo '<li class="page-item"><a class="page-link" href="?page=1'.($query_string ? '&'.$query_string : '').'">1</a></li>';
                            if ($start_loop > 2) {
                                echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                            }
                        }

                        for ($i = $start_loop; $i <= $end_loop; $i++):
                    ?>
                        <li class="page-item <?php echo ($i == $page) ? 'active' : ''; ?>">
                            <a class="page-link" href="?page=<?php echo $i; ?><?php echo $query_string ? '&'.$query_string : ''; ?>"><?php echo $i; ?></a>
                        </li>
                    <?php
                        endfor;

                        if ($end_loop < $total_pages) {
                            if ($end_loop < $total_pages - 1) {
                                echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                            }
                            echo '<li class="page-item"><a class="page-link" href="?page='.$total_pages.($query_string ? '&'.$query_string : '').'">'.$total_pages.'</a></li>';
                        }
                    ?>
                    <?php if ($page < $total_pages): ?>
                        <li class="page-item"><a class="page-link" href="?page=<?php echo $page + 1; ?><?php echo $query_string ? '&'.$query_string : ''; ?>">Sau</a></li>
                    <?php endif; ?>
                </ul>
            </nav>
            <?php endif; ?>

        <?php else: ?>
            <p class="text-center">Không tìm thấy dữ liệu tồn kho nào khớp với bộ lọc.</p>
        <?php endif; ?>
    </div>
</div>

<?php
$conn->close();
require_once 'includes/footer.php';
?>