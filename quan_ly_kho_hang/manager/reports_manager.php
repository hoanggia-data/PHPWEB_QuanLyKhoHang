<?php
$page_title = "Báo cáo Kho (Manager)";
require_once '../db_connect.php';
require_once 'includes/header_manager.php';

// --- Các tham số lọc chung cho báo cáo (ví dụ: khoảng thời gian) ---
$date_from_report = isset($_GET['date_from']) ? $_GET['date_from'] : date('Y-m-01'); // Mặc định từ đầu tháng
$date_to_report = isset($_GET['date_to']) ? $_GET['date_to'] : date('Y-m-d');     // Mặc định đến ngày hiện tại
$warehouse_filter_report = isset($_GET['warehouse_id']) ? (int)$_GET['warehouse_id'] : null;

// Lấy danh sách kho để lọc
$warehouses_options_report = [];
$sql_w_r = "SELECT warehouse_id, warehouse_name FROM warehouses ORDER BY warehouse_name";
if($res_w_r=$conn->query($sql_w_r)) while($r=$res_w_r->fetch_assoc()) $warehouses_options_report[]=$r;


// --- Dữ liệu cho Báo cáo Tồn Kho Hiện Tại ---
$inventory_overview = [
    'total_value' => 0,
    'total_items_in_stock' => 0, // Tổng số dòng inventory có quantity > 0
    'low_stock_products_count' => 0,
    'out_of_stock_products_count' => 0,
];
$top_stocked_products = []; // Top 5 sản phẩm tồn nhiều nhất
$low_stock_products_list = []; // Danh sách sản phẩm sắp hết

if ($conn) {
    // Tổng giá trị tồn kho (cần giá nhập trong bảng inventory hoặc join products)
    // Ví dụ: SUM(inv.quantity_on_hand * p.purchase_price)
    $sql_total_inv_value = "SELECT SUM(inv.quantity_on_hand * IFNULL(p.purchase_price, 0)) as total_value
                            FROM inventory inv
                            JOIN products p ON inv.product_id = p.product_id
                            WHERE inv.quantity_on_hand > 0"
                            . ($warehouse_filter_report ? " AND inv.warehouse_id = ?" : "");
    $stmt_val = $conn->prepare($sql_total_inv_value);
    if($stmt_val){
        if($warehouse_filter_report) $stmt_val->bind_param("i", $warehouse_filter_report);
        $stmt_val->execute();
        $res_val = $stmt_val->get_result()->fetch_assoc();
        $inventory_overview['total_value'] = $res_val['total_value'] ?? 0;
        $stmt_val->close();
    }


    $sql_total_items_stock = "SELECT COUNT(DISTINCT product_id) as total_items
                              FROM inventory
                              WHERE quantity_on_hand > 0"
                              . ($warehouse_filter_report ? " AND warehouse_id = ?" : "");
    $stmt_tis = $conn->prepare($sql_total_items_stock);
    if($stmt_tis){
        if($warehouse_filter_report) $stmt_tis->bind_param("i", $warehouse_filter_report);
        $stmt_tis->execute();
        $inventory_overview['total_items_in_stock'] = $stmt_tis->get_result()->fetch_assoc()['total_items'] ?? 0;
        $stmt_tis->close();
    }


    // Sản phẩm sắp hết hàng
    $sql_low_stock_report = "SELECT p.product_id, p.sku, p.product_name, p.unit_of_measure, p.min_stock_level,
                                    SUM(inv.quantity_on_hand) as current_stock
                             FROM products p
                             JOIN inventory inv ON p.product_id = inv.product_id
                             WHERE p.min_stock_level > 0 "
                             . ($warehouse_filter_report ? " AND inv.warehouse_id = ?" : "") .
                            " GROUP BY p.product_id, p.sku, p.product_name, p.unit_of_measure, p.min_stock_level
                             HAVING SUM(inv.quantity_on_hand) < p.min_stock_level AND SUM(inv.quantity_on_hand) > 0
                             ORDER BY (p.min_stock_level - SUM(inv.quantity_on_hand)) DESC LIMIT 10"; // Top 10 sắp hết nhiều nhất
    $stmt_ls = $conn->prepare($sql_low_stock_report);
     if($stmt_ls){
        if($warehouse_filter_report) $stmt_ls->bind_param("i", $warehouse_filter_report);
        $stmt_ls->execute();
        $res_ls = $stmt_ls->get_result();
        while($row_ls = $res_ls->fetch_assoc()) $low_stock_products_list[] = $row_ls;
        $inventory_overview['low_stock_products_count'] = count($low_stock_products_list); // Hoặc query COUNT riêng
        $stmt_ls->close();
    }


    // Sản phẩm hết hàng
    $sql_out_of_stock = "SELECT COUNT(DISTINCT p.product_id) as count
                         FROM products p
                         LEFT JOIN inventory inv ON p.product_id = inv.product_id ". ($warehouse_filter_report ? " AND inv.warehouse_id = ?" : "") ."
                         GROUP BY p.product_id
                         HAVING IFNULL(SUM(inv.quantity_on_hand), 0) <= 0";
    $stmt_oos = $conn->prepare($sql_out_of_stock);
    if($stmt_oos){
        if($warehouse_filter_report) $stmt_oos->bind_param("i", $warehouse_filter_report);
        $stmt_oos->execute();
        // Đếm số dòng trả về
        $stmt_oos->store_result();
        $inventory_overview['out_of_stock_products_count'] = $stmt_oos->num_rows;
        $stmt_oos->close();
    }


    // Top 5 sản phẩm tồn nhiều nhất
    $sql_top_stock = "SELECT p.product_id, p.sku, p.product_name, p.unit_of_measure, SUM(inv.quantity_on_hand) as total_stock
                      FROM products p
                      JOIN inventory inv ON p.product_id = inv.product_id
                      WHERE inv.quantity_on_hand > 0 "
                      . ($warehouse_filter_report ? " AND inv.warehouse_id = ?" : "") .
                     " GROUP BY p.product_id, p.sku, p.product_name, p.unit_of_measure
                      ORDER BY total_stock DESC LIMIT 5";
    $stmt_ts = $conn->prepare($sql_top_stock);
    if($stmt_ts){
        if($warehouse_filter_report) $stmt_ts->bind_param("i", $warehouse_filter_report);
        $stmt_ts->execute();
        $res_ts = $stmt_ts->get_result();
        while($row_ts = $res_ts->fetch_assoc()) $top_stocked_products[] = $row_ts;
        $stmt_ts->close();
    }
}

// --- Dữ liệu cho Báo cáo Nhập/Xuất trong kỳ ---
$inbound_summary = ['total_received_qty' => 0, 'total_received_value' => 0];
$outbound_summary = ['total_shipped_qty' => 0, 'total_shipped_value' => 0]; // Cần giá vốn hoặc giá bán

if ($conn) {
    // Nhập kho
    $sql_inbound = "SELECT SUM(gri.quantity_received) as total_qty, SUM(gri.quantity_received * gri.unit_price) as total_value
                    FROM goods_received_note_items gri
                    JOIN goods_received_notes grn ON gri.grn_id = grn.grn_id
                    WHERE DATE(grn.received_date) BETWEEN ? AND ? "
                    . ($warehouse_filter_report ? " AND grn.warehouse_id = ?" : "");
    $stmt_in = $conn->prepare($sql_inbound);
    if($stmt_in){
        $params_in = [$date_from_report, $date_to_report];
        $types_in = "ss";
        if($warehouse_filter_report) { $params_in[] = $warehouse_filter_report; $types_in .= "i"; }
        $stmt_in->bind_param($types_in, ...$params_in);
        $stmt_in->execute();
        $res_in = $stmt_in->get_result()->fetch_assoc();
        $inbound_summary['total_received_qty'] = $res_in['total_qty'] ?? 0;
        $inbound_summary['total_received_value'] = $res_in['total_value'] ?? 0;
        $stmt_in->close();
    }

    // Xuất kho (giả sử lấy giá bán từ sales_order_items)
    $sql_outbound = "SELECT SUM(shi.quantity_shipped) as total_qty,
                            SUM(shi.quantity_shipped * soi.unit_price) as total_value_at_sale_price -- Hoặc giá vốn nếu có
                     FROM shipment_items shi
                     JOIN shipments sh ON shi.shipment_id = sh.shipment_id
                     LEFT JOIN sales_order_items soi ON (sh.so_id = soi.so_id AND shi.product_id = soi.product_id) -- Join để lấy giá bán
                     WHERE DATE(sh.shipment_date) BETWEEN ? AND ? "
                     . ($warehouse_filter_report ? " AND sh.warehouse_id = ?" : "");
    $stmt_out = $conn->prepare($sql_outbound);
     if($stmt_out){
        $params_out = [$date_from_report, $date_to_report];
        $types_out = "ss";
        if($warehouse_filter_report) { $params_out[] = $warehouse_filter_report; $types_out .= "i"; }
        $stmt_out->bind_param($types_out, ...$params_out);
        $stmt_out->execute();
        $res_out = $stmt_out->get_result()->fetch_assoc();
        $outbound_summary['total_shipped_qty'] = $res_out['total_qty'] ?? 0;
        $outbound_summary['total_shipped_value'] = $res_out['total_value_at_sale_price'] ?? 0;
        $stmt_out->close();
    }
}
?>

<div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
    <h1 class="h2"><?php echo htmlspecialchars($page_title); ?></h1>
    <!-- Nút Export Excel/PDF có thể thêm ở đây -->
</div>

<!-- Form Lọc Chung -->
<div class="card shadow mb-4">
    <div class="card-body">
        <form action="reports_manager.php" method="GET" class="row g-3 align-items-end">
            <div class="col-md-3">
                <label for="date_from_report" class="form-label">Từ ngày</label>
                <input type="date" class="form-control form-control-sm" id="date_from_report" name="date_from" value="<?php echo htmlspecialchars($date_from_report); ?>">
            </div>
            <div class="col-md-3">
                <label for="date_to_report" class="form-label">Đến ngày</label>
                <input type="date" class="form-control form-control-sm" id="date_to_report" name="date_to" value="<?php echo htmlspecialchars($date_to_report); ?>">
            </div>
            <div class="col-md-3">
                <label for="warehouse_id_report" class="form-label">Kho</label>
                <select class="form-select form-select-sm" name="warehouse_id" id="warehouse_id_report">
                    <option value="">-- Tất cả kho --</option>
                    <?php foreach ($warehouses_options_report as $wh_r): ?>
                        <option value="<?php echo $wh_r['warehouse_id']; ?>" <?php echo ($warehouse_filter_report == $wh_r['warehouse_id']) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($wh_r['warehouse_name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <button type="submit" class="btn btn-primary btn-sm w-100"><i class="fas fa-sync-alt me-1"></i> Xem Báo Cáo</button>
            </div>
             <div class="col-md-1">
                <a href="reports_manager.php" class="btn btn-outline-secondary btn-sm w-100" title="Reset bộ lọc"><i class="fas fa-times"></i></a>
            </div>
        </form>
    </div>
</div>

<!-- Nav tabs -->
<ul class="nav nav-tabs mb-3" id="reportTabs" role="tablist">
  <li class="nav-item" role="presentation">
    <button class="nav-link active" id="inventory-overview-tab" data-bs-toggle="tab" data-bs-target="#inventory-overview" type="button" role="tab" aria-controls="inventory-overview" aria-selected="true">Tổng quan Tồn Kho</button>
  </li>
  <li class="nav-item" role="presentation">
    <button class="nav-link" id="inbound-outbound-tab" data-bs-toggle="tab" data-bs-target="#inbound-outbound" type="button" role="tab" aria-controls="inbound-outbound" aria-selected="false">Nhập/Xuất Trong Kỳ</button>
  </li>
  <li class="nav-item" role="presentation">
    <button class="nav-link" id="low-stock-tab" data-bs-toggle="tab" data-bs-target="#low-stock" type="button" role="tab" aria-controls="low-stock" aria-selected="false">Sản phẩm Sắp Hết Hàng</button>
  </li>
  <!-- Thêm các tab khác nếu cần -->
</ul>

<!-- Tab panes -->
<div class="tab-content" id="reportTabsContent">
    <!-- Tab Tổng quan Tồn Kho -->
    <div class="tab-pane fade show active" id="inventory-overview" role="tabpanel" aria-labelledby="inventory-overview-tab">
        <div class="row">
            <div class="col-md-3 mb-4">
                <div class="card text-white bg-primary h-100">
                    <div class="card-body">
                        <div class="card-title h5">Tổng Giá Trị Tồn Kho</div>
                        <h3 class="display-6"><?php echo number_format($inventory_overview['total_value'], 0, ',', '.'); ?>đ</h3>
                    </div>
                </div>
            </div>
            <div class="col-md-3 mb-4">
                <div class="card text-white bg-info h-100">
                    <div class="card-body">
                        <div class="card-title h5">Tổng Mặt Hàng Có Tồn</div>
                        <h3 class="display-6"><?php echo number_format($inventory_overview['total_items_in_stock']); ?></h3>
                    </div>
                </div>
            </div>
            <div class="col-md-3 mb-4">
                <div class="card text-dark bg-warning h-100">
                     <div class="card-body">
                        <div class="card-title h5">SP Sắp Hết Hàng</div>
                        <h3 class="display-6"><?php echo number_format($inventory_overview['low_stock_products_count']); ?></h3>
                    </div>
                </div>
            </div>
            <div class="col-md-3 mb-4">
                <div class="card text-white bg-danger h-100">
                     <div class="card-body">
                        <div class="card-title h5">SP Hết Hàng</div>
                        <h3 class="display-6"><?php echo number_format($inventory_overview['out_of_stock_products_count']); ?></h3>
                    </div>
                </div>
            </div>
        </div>

        <div class="card shadow mb-4">
            <div class="card-header py-3"><h6 class="m-0 fw-bold text-primary">Top 5 Sản Phẩm Tồn Nhiều Nhất</h6></div>
            <div class="card-body">
                <?php if(!empty($top_stocked_products)): ?>
                <ul class="list-group list-group-flush">
                    <?php foreach($top_stocked_products as $tsp): ?>
                    <li class="list-group-item d-flex justify-content-between align-items-center">
                        <?php echo htmlspecialchars($tsp['sku'] . ' - ' . $tsp['product_name']); ?>
                        <span class="badge bg-success rounded-pill"><?php echo number_format($tsp['total_stock']) . ' ' . htmlspecialchars($tsp['unit_of_measure']); ?></span>
                    </li>
                    <?php endforeach; ?>
                </ul>
                <?php else: ?><p class="text-muted">Không có dữ liệu.</p><?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Tab Nhập/Xuất Trong Kỳ -->
    <div class="tab-pane fade" id="inbound-outbound" role="tabpanel" aria-labelledby="inbound-outbound-tab">
        <h5>Báo cáo Nhập/Xuất từ <?php echo date("d/m/Y", strtotime($date_from_report)); ?> đến <?php echo date("d/m/Y", strtotime($date_to_report)); ?></h5>
        <?php if($warehouse_filter_report && isset($warehouses_options_report)):
            $filtered_wh_name = '';
            foreach($warehouses_options_report as $wh_r_f) if($wh_r_f['warehouse_id'] == $warehouse_filter_report) $filtered_wh_name = $wh_r_f['warehouse_name'];
            if($filtered_wh_name) echo "<p><strong>Kho:</strong> " . htmlspecialchars($filtered_wh_name) . "</p>";
        endif; ?>

        <div class="row mt-3">
            <div class="col-md-6">
                <div class="card">
                    <div class="card-header bg-success text-white">Tổng Quan Nhập Kho</div>
                    <div class="card-body">
                        <p><strong>Tổng số lượng nhập:</strong> <?php echo number_format($inbound_summary['total_received_qty']); ?></p>
                        <p><strong>Tổng giá trị nhập:</strong> <?php echo number_format($inbound_summary['total_received_value'], 0, ',', '.'); ?>đ</p>
                        <!-- Thêm biểu đồ hoặc bảng chi tiết ở đây nếu muốn -->
                    </div>
                </div>
            </div>
            <div class="col-md-6">
                 <div class="card">
                    <div class="card-header bg-danger text-white">Tổng Quan Xuất Kho</div>
                    <div class="card-body">
                        <p><strong>Tổng số lượng xuất:</strong> <?php echo number_format($outbound_summary['total_shipped_qty']); ?></p>
                        <p><strong>Tổng giá trị xuất (theo giá bán):</strong> <?php echo number_format($outbound_summary['total_shipped_value'], 0, ',', '.'); ?>đ</p>
                        <!-- Thêm biểu đồ hoặc bảng chi tiết ở đây nếu muốn -->
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Tab Sản phẩm sắp hết hàng -->
    <div class="tab-pane fade" id="low-stock" role="tabpanel" aria-labelledby="low-stock-tab">
        <h5>Danh sách Sản phẩm Sắp Hết Hàng (Dưới mức Min)</h5>
        <?php if($warehouse_filter_report && isset($warehouses_options_report)): /* Hiển thị tên kho nếu lọc */ endif; ?>
        <?php if (!empty($low_stock_products_list)): ?>
        <div class="table-responsive mt-3">
            <table class="table table-sm table-hover table-bordered">
                <thead class="table-light">
                    <tr>
                        <th>SKU</th>
                        <th>Tên sản phẩm</th>
                        <th class="text-end">Tồn hiện tại</th>
                        <th class="text-end">Tồn Min</th>
                        <th>ĐVT</th>
                        <th class="text-end">Cần nhập thêm</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($low_stock_products_list as $lsp):
                        $needed_qty = $lsp['min_stock_level'] - $lsp['current_stock'];
                    ?>
                    <tr>
                        <td><?php echo htmlspecialchars($lsp['sku']); ?></td>
                        <td><a href="../admin/inventory.php?search=<?php echo urlencode($lsp['sku']); ?>" target="_blank"><?php echo htmlspecialchars($lsp['product_name']); ?></a></td>
                        <td class="text-end text-warning fw-bold"><?php echo number_format($lsp['current_stock']); ?></td>
                        <td class="text-end"><?php echo number_format($lsp['min_stock_level']); ?></td>
                        <td><?php echo htmlspecialchars($lsp['unit_of_measure']); ?></td>
                        <td class="text-end text-danger fw-bold"><?php echo number_format($needed_qty); ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php else: ?>
            <p class="text-muted mt-3">Không có sản phẩm nào sắp hết hàng theo bộ lọc hiện tại.</p>
        <?php endif; ?>
    </div>
</div>


<?php
if(isset($conn) && $conn) $conn->close();
require_once 'includes/footer_manager.php';
?>