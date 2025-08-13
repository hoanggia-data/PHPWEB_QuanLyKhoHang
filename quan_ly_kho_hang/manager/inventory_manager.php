<?php
$page_title = "Quản lý Tồn Kho (Manager)";
require_once '../db_connect.php'; // Kết nối CSDL
require_once 'includes/header_manager.php'; // Header của manager

// Xử lý thông báo
$message = ''; $message_type = '';
if (isset($_SESSION['message'])) {
    $message = $_SESSION['message']; $message_type = $_SESSION['message_type'];
    unset($_SESSION['message']); unset($_SESSION['message_type']);
}

// Lọc và tìm kiếm
$search_term_inv_manager = isset($_GET['search']) ? trim($_GET['search']) : '';
$warehouse_filter_inv_manager = isset($_GET['warehouse_id']) ? (int)$_GET['warehouse_id'] : null;
$category_filter_inv_manager = isset($_GET['category_id']) ? (int)$_GET['category_id'] : null;
$stock_status_filter = isset($_GET['stock_status']) ? trim($_GET['stock_status']) : ''; // Ví dụ: 'low_stock', 'over_stock', 'normal'

// Phân trang
$results_per_page_inv_manager = 15;
$page_inv_manager = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$start_from_inv_manager = ($page_inv_manager - 1) * $results_per_page_inv_manager;

// Xây dựng câu lệnh SQL để lấy tổng tồn kho theo sản phẩm
$sql_select_inv_manager = "SELECT
                                p.product_id, p.sku, p.product_name, p.unit_of_measure, p.min_stock_level, p.max_stock_level,
                                p.image_url,
                                cat.category_name,
                                SUM(inv.quantity_on_hand) as total_quantity_on_hand,
                                GROUP_CONCAT(DISTINCT w.warehouse_name ORDER BY w.warehouse_name SEPARATOR ', ') as warehouses_with_stock
                           FROM products p
                           LEFT JOIN categories cat ON p.category_id = cat.category_id
                           LEFT JOIN inventory inv ON p.product_id = inv.product_id
                           LEFT JOIN warehouses w ON inv.warehouse_id = w.warehouse_id";

$where_clauses_inv_manager = [];
$params_inv_manager = [];
$param_types_inv_manager = "";
$having_clauses_inv_manager = []; // Dùng cho điều kiện sau GROUP BY (ví dụ: low_stock)


if (!empty($search_term_inv_manager)) {
    $where_clauses_inv_manager[] = "(p.sku LIKE ? OR p.product_name LIKE ?)";
    $params_inv_manager[] = "%" . $search_term_inv_manager . "%";
    $params_inv_manager[] = "%" . $search_term_inv_manager . "%";
    $param_types_inv_manager .= "ss";
}
if ($warehouse_filter_inv_manager) {
    // Lọc sản phẩm có tồn kho TẠI KHO ĐÓ
    // Cách 1: Join phức tạp hơn hoặc subquery. Cách 2 (đơn giản hơn cho hiển thị): lọc sau khi đã lấy tổng
    // Tạm thời, chúng ta sẽ lọc warehouse_id trực tiếp trên bảng inventory,
    // điều này có nghĩa là SUM(quantity_on_hand) sẽ chỉ tính cho kho đó.
    $where_clauses_inv_manager[] = "inv.warehouse_id = ?";
    $params_inv_manager[] = $warehouse_filter_inv_manager;
    $param_types_inv_manager .= "i";
}
if ($category_filter_inv_manager) {
    $where_clauses_inv_manager[] = "p.category_id = ?";
    $params_inv_manager[] = $category_filter_inv_manager;
    $param_types_inv_manager .= "i";
}

$sql_where_inv_manager = "";
if (!empty($where_clauses_inv_manager)) {
    $sql_where_inv_manager = " WHERE " . implode(" AND ", $where_clauses_inv_manager);
}

$sql_group_by_inv_manager = " GROUP BY p.product_id, p.sku, p.product_name, p.unit_of_measure, p.min_stock_level, p.max_stock_level, p.image_url, cat.category_name";

// Xử lý bộ lọc trạng thái tồn kho (SAU GROUP BY)
if ($stock_status_filter === 'low_stock') {
    $having_clauses_inv_manager[] = "SUM(inv.quantity_on_hand) < p.min_stock_level AND p.min_stock_level > 0";
} elseif ($stock_status_filter === 'over_stock' && $conn->query("SELECT COUNT(*) FROM products WHERE max_stock_level > 0")->fetch_row()[0] > 0) { // Chỉ áp dụng nếu có SP đặt max_stock_level
    $having_clauses_inv_manager[] = "SUM(inv.quantity_on_hand) > p.max_stock_level AND p.max_stock_level > 0";
} elseif ($stock_status_filter === 'out_of_stock') {
     $having_clauses_inv_manager[] = "SUM(inv.quantity_on_hand) <= 0 OR SUM(inv.quantity_on_hand) IS NULL";
}


$sql_having_inv_manager = "";
if (!empty($having_clauses_inv_manager)) {
    $sql_having_inv_manager = " HAVING " . implode(" AND ", $having_clauses_inv_manager);
}

// Đếm tổng số sản phẩm (sau khi group và having)
// Đây là phần phức tạp, để đơn giản, có thể bỏ qua đếm chính xác total_pages khi có HAVING phức tạp
// Hoặc thực hiện một query con để đếm.
// Tạm thời: Đếm dựa trên query chính không có LIMIT, rồi mới áp dụng LIMIT
$sql_count_query_manager = "SELECT COUNT(*) as total FROM (" . $sql_select_inv_manager . $sql_where_inv_manager . $sql_group_by_inv_manager . $sql_having_inv_manager . ") AS subquery";
$stmt_total_inv_manager = $conn->prepare($sql_count_query_manager);
if ($stmt_total_inv_manager && !empty($param_types_inv_manager)) { // Bind params cho phần WHERE
    $stmt_total_inv_manager->bind_param($param_types_inv_manager, ...$params_inv_manager);
}
if ($stmt_total_inv_manager) {
    $stmt_total_inv_manager->execute();
    $total_records_inv_manager = $stmt_total_inv_manager->get_result()->fetch_assoc()['total'] ?? 0;
    $stmt_total_inv_manager->close();
} else {
    $total_records_inv_manager = 0;
    error_log("Prepare failed for total inventory manager count: " . $conn->error);
}
$total_pages_inv_manager = ceil($total_records_inv_manager / $results_per_page_inv_manager);


// Lấy danh sách tồn kho tổng hợp
$inventory_summary = [];
$sql_inventory_list_manager = $sql_select_inv_manager . $sql_where_inv_manager . $sql_group_by_inv_manager . $sql_having_inv_manager . " ORDER BY p.product_name ASC LIMIT ?, ?";

$current_params_inv_manager = $params_inv_manager;
$current_param_types_inv_manager = $param_types_inv_manager;
$current_params_inv_manager[] = $start_from_inv_manager;
$current_params_inv_manager[] = $results_per_page_inv_manager;
$current_param_types_inv_manager .= "ii";

$stmt_inv_list_manager = $conn->prepare($sql_inventory_list_manager);
if ($stmt_inv_list_manager && !empty($current_param_types_inv_manager)) {
    $stmt_inv_list_manager->bind_param($current_param_types_inv_manager, ...$current_params_inv_manager);
} elseif ($stmt_inv_list_manager && empty($current_param_types_inv_manager)){
     $stmt_inv_list_manager->bind_param("ii", $start_from_inv_manager, $results_per_page_inv_manager);
}

if ($stmt_inv_list_manager) {
    $stmt_inv_list_manager->execute();
    $result_inv_list_manager = $stmt_inv_list_manager->get_result();
    while ($row = $result_inv_list_manager->fetch_assoc()) {
        $inventory_summary[] = $row;
    }
    $stmt_inv_list_manager->close();
} else {
    error_log("Prepare failed for inventory manager list: " . $conn->error);
    $message = "Lỗi khi tải danh sách tồn kho."; $message_type = 'danger';
}

// Lấy danh sách kho và danh mục để lọc
$warehouses_options_inv_m = []; $sql_w_im = "SELECT warehouse_id, warehouse_name FROM warehouses ORDER BY warehouse_name"; if($res_w_im=$conn->query($sql_w_im)) while($r=$res_w_im->fetch_assoc()) $warehouses_options_inv_m[]=$r;
$categories_options_inv_m = []; $sql_c_im = "SELECT category_id, category_name FROM categories ORDER BY category_name"; if($res_c_im=$conn->query($sql_c_im)) while($r=$res_c_im->fetch_assoc()) $categories_options_inv_m[]=$r;
$stock_status_options = [
    '' => '-- Tất cả trạng thái --',
    'low_stock' => 'Sắp hết hàng (Dưới mức Min)',
    'over_stock' => 'Tồn kho nhiều (Trên mức Max)',
    'out_of_stock' => 'Hết hàng',
    'normal' => 'Bình thường' // 'normal' sẽ cần logic phức tạp hơn để loại trừ các case trên
];

?>

<div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
    <h1 class="h2"><?php echo htmlspecialchars($page_title); ?></h1>
    <div class="btn-toolbar mb-2 mb-md-0">
        <a href="../admin/inventory_adjustment_form.php" class="btn btn-warning btn-sm me-2"> <!-- Link đến form điều chỉnh của admin -->
            <i class="fas fa-exchange-alt me-1"></i> Điều chỉnh Tồn Kho
        </a>
        <a href="stock_transfer_form.php" class="btn btn-info btn-sm"> <!-- Cần tạo trang này -->
            <i class="fas fa-random me-1"></i> Tạo Phiếu Điều Chuyển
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
        <form action="inventory_manager.php" method="GET" class="row g-3 align-items-end">
            <div class="col-md-3"><label for="search_inv_m" class="form-label">Tìm kiếm (SKU, Tên SP)</label><input type="text" class="form-control form-control-sm" id="search_inv_m" name="search" value="<?php echo htmlspecialchars($search_term_inv_manager); ?>"></div>
            <div class="col-md-2"><label for="warehouse_id_inv_m" class="form-label">Kho</label><select class="form-select form-select-sm" name="warehouse_id"><option value="">-- Tất cả kho --</option><?php foreach($warehouses_options_inv_m as $w):?><option value="<?php echo $w['warehouse_id'];?>" <?php echo ($warehouse_filter_inv_manager == $w['warehouse_id'])?'selected':'';?>><?php echo htmlspecialchars($w['warehouse_name']);?></option><?php endforeach;?></select></div>
            <div class="col-md-2"><label for="category_id_inv_m" class="form-label">Danh mục</label><select class="form-select form-select-sm" name="category_id"><option value="">-- Tất cả DM --</option><?php foreach($categories_options_inv_m as $c):?><option value="<?php echo $c['category_id'];?>" <?php echo ($category_filter_inv_manager == $c['category_id'])?'selected':'';?>><?php echo htmlspecialchars($c['category_name']);?></option><?php endforeach;?></select></div>
            <div class="col-md-3"><label for="stock_status_filter" class="form-label">Trạng thái tồn kho</label><select class="form-select form-select-sm" name="stock_status"><?php foreach($stock_status_options as $val => $text):?><option value="<?php echo $val;?>" <?php echo ($stock_status_filter == $val)?'selected':'';?>><?php echo htmlspecialchars($text);?></option><?php endforeach;?></select></div>
            <div class="col-md-2"><button type="submit" class="btn btn-primary btn-sm w-100"><i class="fas fa-filter me-1"></i> Lọc</button></div>
        </form>
    </div>
</div>

<div class="card shadow mb-4">
    <div class="card-header py-3"><h6 class="m-0 fw-bold text-primary">Bảng Tổng Hợp Tồn Kho</h6></div>
    <div class="card-body">
        <?php if (!empty($inventory_summary)): ?>
        <div class="table-responsive">
            <table class="table table-bordered table-hover table-sm" width="100%" cellspacing="0">
                <thead class="table-light">
                    <tr>
                        <th>Ảnh</th>
                        <th>SKU</th>
                        <th>Tên sản phẩm</th>
                        <th>Danh mục</th>
                        <th class="text-end">Tổng tồn</th>
                        <th>ĐVT</th>
                        <th class="text-end">Tồn Min</th>
                        <th class="text-end">Tồn Max</th>
                        <th>Kho có hàng</th>
                        <th class="text-center">Trạng thái</th>
                        <th class="text-center">Hành động</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($inventory_summary as $item):
                        $total_stock_item = (int)($item['total_quantity_on_hand'] ?? 0);
                        $min_stock = (int)$item['min_stock_level'];
                        $max_stock = (int)$item['max_stock_level'];
                        $status_text = 'Bình thường'; $status_class = 'bg-light text-dark';

                        if ($total_stock_item <= 0) {
                            $status_text = 'Hết hàng'; $status_class = 'bg-danger';
                        } elseif ($min_stock > 0 && $total_stock_item < $min_stock) {
                            $status_text = 'Sắp hết'; $status_class = 'bg-warning text-dark';
                        } elseif ($max_stock > 0 && $total_stock_item > $max_stock) {
                            $status_text = 'Tồn nhiều'; $status_class = 'bg-info text-dark';
                        }
                    ?>
                    <tr>
                        <td>
                            <img src="<?php echo !empty($item['image_url']) ? '../' . htmlspecialchars($item['image_url']) : '../assets/images/default_product.png'; ?>"
                                 alt="<?php echo htmlspecialchars($item['product_name']); ?>" style="width: 40px; height: 40px; object-fit: cover;">
                        </td>
                        <td><?php echo htmlspecialchars($item['sku']); ?></td>
                        <td>
                            <a href="../admin/inventory.php?search=<?php echo urlencode($item['sku']); ?>" target="_blank" title="Xem chi tiết tồn kho của SP này">
                                <?php echo htmlspecialchars($item['product_name']); ?>
                            </a>
                        </td>
                        <td><?php echo htmlspecialchars($item['category_name'] ?? 'N/A'); ?></td>
                        <td class="text-end fw-bold <?php echo $total_stock_item <= 0 ? 'text-danger' : ($min_stock > 0 && $total_stock_item < $min_stock ? 'text-warning' : ''); ?>">
                            <?php echo number_format($total_stock_item); ?>
                        </td>
                        <td><?php echo htmlspecialchars($item['unit_of_measure']); ?></td>
                        <td class="text-end"><?php echo $min_stock > 0 ? number_format($min_stock) : '-'; ?></td>
                        <td class="text-end"><?php echo $max_stock > 0 ? number_format($max_stock) : '-'; ?></td>
                        <td><small><?php echo htmlspecialchars($item['warehouses_with_stock'] ?? 'Chưa có'); ?></small></td>
                        <td class="text-center"><span class="badge <?php echo $status_class; ?>"><?php echo $status_text; ?></span></td>
                        <td class="text-center">
                            <a href="../admin/product_form.php?action=edit&id=<?php echo $item['product_id']; ?>" class="btn btn-outline-secondary btn-sm" title="Sửa thông tin SP">
                                <i class="fas fa-pencil-alt"></i>
                            </a>
                            <a href="../admin/inventory.php?search=<?php echo urlencode($item['sku']); ?>" class="btn btn-outline-info btn-sm" title="Xem chi tiết tồn kho">
                                <i class="fas fa-eye"></i>
                            </a>
                            <!-- Nút xem lịch sử, tạo yêu cầu điều chuyển/kiểm kê -->
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <!-- Phân trang -->
        <?php if ($total_pages_inv_manager > 1):
            $query_params_pg_inv_m = [];
            if (!empty($search_term_inv_manager)) $query_params_pg_inv_m['search'] = $search_term_inv_manager;
            if ($warehouse_filter_inv_manager) $query_params_pg_inv_m['warehouse_id'] = $warehouse_filter_inv_manager;
            if ($category_filter_inv_manager) $query_params_pg_inv_m['category_id'] = $category_filter_inv_manager;
            if (!empty($stock_status_filter)) $query_params_pg_inv_m['stock_status'] = $stock_status_filter;
            $query_string_pg_inv_m = http_build_query($query_params_pg_inv_m);
        ?>
        <nav class="mt-3"><ul class="pagination justify-content-center">
            <?php if ($page_inv_manager > 1): ?><li class="page-item"><a class="page-link" href="?page=<?php echo $page_inv_manager - 1; ?><?php echo $query_string_pg_inv_m ? '&'.$query_string_pg_inv_m : ''; ?>">Trước</a></li><?php endif; ?>
            <?php for ($i = 1; $i <= $total_pages_inv_manager; $i++): ?><li class="page-item <?php echo ($i == $page_inv_manager) ? 'active' : ''; ?>"><a class="page-link" href="?page=<?php echo $i; ?><?php echo $query_string_pg_inv_m ? '&'.$query_string_pg_inv_m : ''; ?>"><?php echo $i; ?></a></li><?php endfor; ?>
            <?php if ($page_inv_manager < $total_pages_inv_manager): ?><li class="page-item"><a class="page-link" href="?page=<?php echo $page_inv_manager + 1; ?><?php echo $query_string_pg_inv_m ? '&'.$query_string_pg_inv_m : ''; ?>">Sau</a></li><?php endif; ?>
        </ul></nav>
        <?php endif; ?>
        <?php else: ?><p class="text-center">Không có dữ liệu tồn kho nào khớp với bộ lọc.</p><?php endif; ?>
    </div>
</div>

<?php
if(isset($conn) && $conn) $conn->close();
require_once 'includes/footer_manager.php';
?>