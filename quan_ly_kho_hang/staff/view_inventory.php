<?php
$page_title = "Tra Cứu Tồn Kho";
require_once '../db_connect.php';
require_once 'includes/header_staff.php'; // Header của staff

// Lọc và tìm kiếm
$search_term_view_inv = isset($_GET['search']) ? trim($_GET['search']) : '';
$warehouse_filter_view_inv = isset($_SESSION['assigned_warehouse_id']) ? (int)$_SESSION['assigned_warehouse_id'] : (isset($_GET['warehouse_id']) ? (int)$_GET['warehouse_id'] : null);
$category_filter_view_inv = isset($_GET['category_id']) ? (int)$_GET['category_id'] : null;

// Phân trang (nếu kết quả tìm kiếm có thể nhiều)
$results_per_page_view_inv = 20;
$page_view_inv = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$start_from_view_inv = ($page_view_inv - 1) * $results_per_page_view_inv;

$inventory_data = [];
$total_records_view_inv = 0;

// Chỉ thực hiện truy vấn nếu có điều kiện tìm kiếm hoặc bộ lọc (hoặc nếu muốn hiển thị tất cả ban đầu)
// Trong ví dụ này, chúng ta sẽ yêu cầu ít nhất là có search term hoặc warehouse/category filter
$perform_query = !empty($search_term_view_inv) || !empty($warehouse_filter_view_inv) || !empty($category_filter_view_inv);
// Hoặc nếu muốn hiển thị tất cả khi không có filter: $perform_query = true;

if ($conn && $perform_query) {
    // Câu lệnh này sẽ lấy chi tiết từng bản ghi inventory, sau đó có thể nhóm lại ở PHP nếu cần xem tổng
    $sql_base_view_inv = "FROM inventory inv
                          JOIN products p ON inv.product_id = p.product_id
                          LEFT JOIN categories cat ON p.category_id = cat.category_id
                          LEFT JOIN warehouses w ON inv.warehouse_id = w.warehouse_id
                          LEFT JOIN locations loc ON inv.location_id = loc.location_id";

    $where_clauses_view_inv = ["inv.quantity_on_hand > 0"]; // Chỉ hiển thị sản phẩm có tồn
    $params_view_inv = [];
    $param_types_view_inv = "";

    if (!empty($search_term_view_inv)) {
        $where_clauses_view_inv[] = "(p.sku LIKE ? OR p.product_name LIKE ? OR p.barcode LIKE ?)";
        $search_like = "%" . $search_term_view_inv . "%";
        $params_view_inv[] = $search_like;
        $params_view_inv[] = $search_like;
        $params_view_inv[] = $search_like;
        $param_types_view_inv .= "sss";
    }
    if ($warehouse_filter_view_inv) {
        $where_clauses_view_inv[] = "inv.warehouse_id = ?";
        $params_view_inv[] = $warehouse_filter_view_inv;
        $param_types_view_inv .= "i";
    }
    if ($category_filter_view_inv) {
        $where_clauses_view_inv[] = "p.category_id = ?";
        $params_view_inv[] = $category_filter_view_inv;
        $param_types_view_inv .= "i";
    }

    $sql_where_view_inv = " WHERE " . implode(" AND ", $where_clauses_view_inv);

    // Đếm tổng số bản ghi (theo từng dòng inventory chi tiết)
    $sql_total_count_view_inv = "SELECT COUNT(inv.inventory_id) AS total " . $sql_base_view_inv . $sql_where_view_inv;
    $stmt_total_view_inv = $conn->prepare($sql_total_count_view_inv);
    if ($stmt_total_view_inv && !empty($param_types_view_inv)) {
        $stmt_total_view_inv->bind_param($param_types_view_inv, ...$params_view_inv);
    }
    if ($stmt_total_view_inv) {
        $stmt_total_view_inv->execute();
        $total_records_view_inv = $stmt_total_view_inv->get_result()->fetch_assoc()['total'] ?? 0;
        $stmt_total_view_inv->close();
    } else {
        error_log("Prepare failed for total view inventory count: " . $conn->error);
    }
    $total_pages_view_inv = ceil($total_records_view_inv / $results_per_page_view_inv);


    // Lấy danh sách tồn kho chi tiết
    $sql_inventory_list_view = "SELECT inv.inventory_id, p.sku, p.product_name, p.unit_of_measure, p.image_url,
                                       cat.category_name, w.warehouse_name, loc.location_code,
                                       inv.quantity_on_hand, inv.lot_number, inv.expiry_date
                                " . $sql_base_view_inv . $sql_where_view_inv . "
                                ORDER BY p.product_name ASC, w.warehouse_name ASC, loc.location_code ASC, inv.lot_number ASC
                                LIMIT ?, ?";

    $current_params_view_inv = $params_view_inv;
    $current_param_types_view_inv = $param_types_view_inv;
    $current_params_view_inv[] = $start_from_view_inv;
    $current_params_view_inv[] = $results_per_page_view_inv;
    $current_param_types_view_inv .= "ii";

    $stmt_inv_list_view = $conn->prepare($sql_inventory_list_view);
    if ($stmt_inv_list_view && !empty($current_param_types_view_inv)) {
        $stmt_inv_list_view->bind_param($current_param_types_view_inv, ...$current_params_view_inv);
    } elseif ($stmt_inv_list_view && empty($current_param_types_view_inv)) { // Nếu không có param nào ngoài LIMIT
        $stmt_inv_list_view->bind_param("ii", $start_from_view_inv, $results_per_page_view_inv);
    }


    if ($stmt_inv_list_view) {
        $stmt_inv_list_view->execute();
        $result_inv_list_view = $stmt_inv_list_view->get_result();
        while ($row = $result_inv_list_view->fetch_assoc()) {
            $inventory_data[] = $row;
        }
        $stmt_inv_list_view->close();
    } else {
        error_log("Prepare failed for view inventory list: " . $conn->error);
        // Không set message ở đây vì có thể người dùng chưa search
    }
}

// Lấy danh sách kho và danh mục để lọc
$warehouses_options_view_inv = [];
$sql_w_vi = "SELECT warehouse_id, warehouse_name FROM warehouses ";
if (isset($_SESSION['assigned_warehouse_id'])) {
    $sql_w_vi .= " WHERE warehouse_id = " . (int)$_SESSION['assigned_warehouse_id'];
}
$sql_w_vi .= " ORDER BY warehouse_name";
if($res_w_vi=$conn->query($sql_w_vi)) while($r=$res_w_vi->fetch_assoc()) $warehouses_options_view_inv[]=$r;

$categories_options_view_inv = []; $sql_c_vi = "SELECT category_id, category_name FROM categories ORDER BY category_name"; if($res_c_vi=$conn->query($sql_c_vi)) while($r=$res_c_vi->fetch_assoc()) $categories_options_view_inv[]=$r;
?>

<div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
    <h1 class="h2"><?php echo htmlspecialchars($page_title); ?></h1>
</div>

<?php if (isset($_SESSION['message'])): // Thông báo chung nếu có ?>
<div class="alert alert-<?php echo $_SESSION['message_type'] === 'success' ? 'success' : 'danger'; ?> alert-dismissible fade show" role="alert">
    <?php echo htmlspecialchars($_SESSION['message']); unset($_SESSION['message']); unset($_SESSION['message_type']);?>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
</div>
<?php endif; ?>

<!-- Form Tìm kiếm và Lọc -->
<div class="card shadow mb-4">
    <div class="card-body">
        <form action="view_inventory.php" method="GET" class="row g-3 align-items-end">
            <div class="col-md-4">
                <label for="search_view_inv" class="form-label">Tìm kiếm (SKU, Tên SP, Barcode)</label>
                <input type="text" class="form-control form-control-sm" id="search_view_inv" name="search" value="<?php echo htmlspecialchars($search_term_view_inv); ?>" placeholder="Nhập ít nhất 3 ký tự...">
            </div>
            <div class="col-md-3">
                <label for="warehouse_id_view_inv" class="form-label">Kho</label>
                <select class="form-select form-select-sm" name="warehouse_id" id="warehouse_id_view_inv" <?php echo isset($_SESSION['assigned_warehouse_id']) ? 'disabled' : ''; ?>>
                    <option value="">-- Tất cả kho --</option>
                    <?php foreach ($warehouses_options_view_inv as $wh_vi): ?>
                        <option value="<?php echo $wh_vi['warehouse_id']; ?>" <?php echo ($warehouse_filter_view_inv == $wh_vi['warehouse_id']) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($wh_vi['warehouse_name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if (isset($_SESSION['assigned_warehouse_id'])): ?>
                    <input type="hidden" name="warehouse_id" value="<?php echo (int)$_SESSION['assigned_warehouse_id']; ?>">
                <?php endif; ?>
            </div>
            <div class="col-md-3">
                <label for="category_id_view_inv" class="form-label">Danh mục</label>
                <select class="form-select form-select-sm" name="category_id" id="category_id_view_inv">
                    <option value="">-- Tất cả danh mục --</option>
                    <?php foreach ($categories_options_view_inv as $cat_vi): ?>
                        <option value="<?php echo $cat_vi['category_id']; ?>" <?php echo ($category_filter_view_inv == $cat_vi['category_id']) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($cat_vi['category_name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <button type="submit" class="btn btn-primary btn-sm w-100"><i class="fas fa-search me-1"></i> Tra cứu</button>
            </div>
        </form>
         <?php if (!$perform_query && $_SERVER["REQUEST_METHOD"] == "GET" && !isset($_GET['search']) && !isset($_GET['warehouse_id']) && !isset($_GET['category_id']) ): ?>
            <p class="text-muted mt-3 text-center">Vui lòng nhập điều kiện tìm kiếm hoặc chọn bộ lọc để xem tồn kho.</p>
        <?php endif; ?>
    </div>
</div>


<?php if ($perform_query): ?>
<div class="card shadow mb-4">
    <div class="card-header py-3">
        <h6 class="m-0 fw-bold text-primary">Kết quả Tra Cứu Tồn Kho (<?php echo $total_records_view_inv; ?> dòng chi tiết)</h6>
    </div>
    <div class="card-body">
        <?php if (!empty($inventory_data)): ?>
        <div class="table-responsive">
            <table class="table table-bordered table-hover table-sm" width="100%" cellspacing="0">
                <thead class="table-light">
                    <tr>
                        <th>Ảnh</th>
                        <th>SKU</th>
                        <th>Tên sản phẩm</th>
                        <th>Danh mục</th>
                        <th>Kho</th>
                        <th>Vị trí</th>
                        <th class="text-end">Số lượng tồn</th>
                        <th>ĐVT</th>
                        <th>Số lô</th>
                        <th>Hạn sử dụng</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    // Nhóm theo sản phẩm để tính tổng (nếu muốn)
                    $grouped_inventory = [];
                    foreach ($inventory_data as $item_vi) {
                        $grouped_inventory[$item_vi['product_id']]['details'][] = $item_vi;
                        if (!isset($grouped_inventory[$item_vi['product_id']]['total_stock'])) {
                            $grouped_inventory[$item_vi['product_id']]['total_stock'] = 0;
                            $grouped_inventory[$item_vi['product_id']]['product_name'] = $item_vi['product_name'];
                            $grouped_inventory[$item_vi['product_id']]['sku'] = $item_vi['sku'];
                            $grouped_inventory[$item_vi['product_id']]['unit'] = $item_vi['unit_of_measure'];
                            $grouped_inventory[$item_vi['product_id']]['image_url'] = $item_vi['image_url'];
                        }
                        $grouped_inventory[$item_vi['product_id']]['total_stock'] += $item_vi['quantity_on_hand'];
                    }
                    ?>
                    <?php foreach ($grouped_inventory as $product_id => $product_data_group): ?>
                        <tr class="table-group-header bg-light fw-bold">
                            <td colspan="2">
                                <img src="<?php echo !empty($product_data_group['image_url']) ? '../' . htmlspecialchars($product_data_group['image_url']) : '../assets/images/default_product.png'; ?>"
                                     alt="<?php echo htmlspecialchars($product_data_group['product_name']); ?>" style="width: 30px; height: 30px; object-fit: cover; margin-right: 5px;">
                                <?php echo htmlspecialchars($product_data_group['sku']); ?>
                            </td>
                            <td colspan="3"><?php echo htmlspecialchars($product_data_group['product_name']); ?></td>
                            <td class="text-end" colspan="1">Tổng: <?php echo number_format($product_data_group['total_stock']); ?></td>
                            <td colspan="4"><?php echo htmlspecialchars($product_data_group['unit']); ?></td>
                        </tr>
                        <?php foreach ($product_data_group['details'] as $detail_item): ?>
                        <tr>
                            <td></td> <!-- Cột ảnh để trống cho dòng chi tiết -->
                            <td></td> <!-- Cột SKU để trống -->
                            <td class="ps-4"><small><em>└─ Chi tiết</em></small></td>
                            <td><small><?php echo htmlspecialchars($detail_item['category_name'] ?? 'N/A'); ?></small></td>
                            <td><small><?php echo htmlspecialchars($detail_item['warehouse_name']); ?></small></td>
                            <td><small><?php echo htmlspecialchars($detail_item['location_code'] ?? 'N/A'); ?></small></td>
                            <td class="text-end"><?php echo number_format($detail_item['quantity_on_hand']); ?></td>
                            <td><small><?php echo htmlspecialchars($detail_item['unit_of_measure']); ?></small></td>
                            <td><small><?php echo htmlspecialchars($detail_item['lot_number'] ?? 'N/A'); ?></small></td>
                            <td><small><?php echo $detail_item['expiry_date'] ? date("d/m/Y", strtotime($detail_item['expiry_date'])) : 'N/A'; ?></small></td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <!-- Phân trang -->
        <?php if ($total_pages_view_inv > 1):
            $query_params_pg_view_inv = [];
            if (!empty($search_term_view_inv)) $query_params_pg_view_inv['search'] = $search_term_view_inv;
            if ($warehouse_filter_view_inv && !isset($_SESSION['assigned_warehouse_id'])) $query_params_pg_view_inv['warehouse_id'] = $warehouse_filter_view_inv;
            if ($category_filter_view_inv) $query_params_pg_view_inv['category_id'] = $category_filter_view_inv;
            $query_string_pg_view_inv = http_build_query($query_params_pg_view_inv);
        ?>
        <nav class="mt-3"><ul class="pagination justify-content-center">
            <?php if ($page_view_inv > 1): ?><li class="page-item"><a class="page-link" href="?page=<?php echo $page_view_inv - 1; ?><?php echo $query_string_pg_view_inv ? '&'.$query_string_pg_view_inv : ''; ?>">Trước</a></li><?php endif; ?>
            <?php for ($i = 1; $i <= $total_pages_view_inv; $i++): ?><li class="page-item <?php echo ($i == $page_view_inv) ? 'active' : ''; ?>"><a class="page-link" href="?page=<?php echo $i; ?><?php echo $query_string_pg_view_inv ? '&'.$query_string_pg_view_inv : ''; ?>"><?php echo $i; ?></a></li><?php endfor; ?>
            <?php if ($page_view_inv < $total_pages_view_inv): ?><li class="page-item"><a class="page-link" href="?page=<?php echo $page_view_inv + 1; ?><?php echo $query_string_pg_view_inv ? '&'.$query_string_pg_view_inv : ''; ?>">Sau</a></li><?php endif; ?>
        </ul></nav>
        <?php endif; ?>
        <?php elseif ($perform_query): // Đã tìm kiếm nhưng không có kết quả ?>
            <p class="text-center text-muted">Không tìm thấy sản phẩm nào khớp với điều kiện tra cứu.</p>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>


<?php
if(isset($conn) && $conn) $conn->close();
require_once 'includes/footer_staff.php';
?>