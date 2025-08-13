<?php
$page_title = "Thực Hiện Kiểm Kê Kho";
require_once '../db_connect.php';
require_once 'includes/header_staff.php';

// Xử lý thông báo
$message = ''; $message_type = '';
if (isset($_SESSION['message_stock_count'])) { // Dùng session key riêng
    $message = $_SESSION['message_stock_count']; $message_type = $_SESSION['message_stock_count_type'];
    unset($_SESSION['message_stock_count']); unset($_SESSION['message_stock_count_type']);
}

// Lấy danh sách kho (nhân viên có thể được gán cho 1 kho)
$warehouses_sc = [];
$sql_w_sc = "SELECT warehouse_id, warehouse_name FROM warehouses ";
$assigned_warehouse_id_sc = isset($_SESSION['assigned_warehouse_id']) ? (int)$_SESSION['assigned_warehouse_id'] : null;
if ($assigned_warehouse_id_sc) {
    $sql_w_sc .= " WHERE warehouse_id = " . $assigned_warehouse_id_sc;
}
$sql_w_sc .= " ORDER BY warehouse_name";
if($res_w_sc=$conn->query($sql_w_sc)) while($r=$res_w_sc->fetch_assoc()) $warehouses_sc[]=$r;

// Khởi tạo biến form
$selected_warehouse_id_sc = $assigned_warehouse_id_sc ?? ($_POST['warehouse_id'] ?? ($warehouses_sc[0]['warehouse_id'] ?? null) ); // Ưu tiên kho gán, rồi POST, rồi kho đầu tiên
$counted_items_sc = []; // [{product_id, location_id, lot_number, counted_quantity}]

// Xử lý submit form kiểm kê
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['submit_stock_count'])) {
    if (!isset($_POST['csrf_token']) || !isset($_SESSION['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $_SESSION['message_stock_count'] = 'Lỗi bảo mật CSRF.';
        $_SESSION['message_stock_count_type'] = 'danger';
        header("Location: stock_count.php"); exit;
    }

    $warehouse_id_post_sc = (int)$_POST['warehouse_id'];
    $product_ids_sc_post = $_POST['product_id'] ?? [];
    $location_ids_sc_post = $_POST['location_id'] ?? []; // ID vị trí đã đếm
    $lot_numbers_sc_post = $_POST['lot_number'] ?? [];   // Số lô đã đếm
    $counted_quantities_sc_post = $_POST['counted_quantity'] ?? [];
    $user_id_session_sc = $_SESSION['user_id'];
    $current_datetime_sc = date("Y-m-d H:i:s");

    $errors_sc_form = [];
    if (empty($warehouse_id_post_sc)) $errors_sc_form[] = "Vui lòng chọn kho kiểm kê.";
    if (empty($product_ids_sc_post)) $errors_sc_form[] = "Vui lòng thêm ít nhất một sản phẩm đã kiểm kê.";

    foreach ($counted_quantities_sc_post as $key => $counted_qty) {
        if (!isset($product_ids_sc_post[$key]) || empty($product_ids_sc_post[$key]) || !is_numeric($counted_qty) || (int)$counted_qty < 0) {
            $errors_sc_form[] = "Dữ liệu sản phẩm dòng " . ($key + 1) . " không hợp lệ (SP, SL đếm >= 0).";
            break;
        }
    }

    if (empty($errors_sc_form)) {
        $conn->begin_transaction();
        try {
            // Ở đây, thay vì trực tiếp điều chỉnh inventory, chúng ta sẽ lưu vào một bảng tạm
            // hoặc một bảng "stock_count_entries" để Manager duyệt.
            // Ví dụ: Lưu vào bảng `stock_count_items` (nếu có session kiểm kê)
            // Hoặc đơn giản là ghi log lại và chờ Manager xử lý.

            // TẠM THỜI: Chúng ta sẽ chỉ ghi nhận và thông báo. Việc điều chỉnh thực sự cần quy trình duyệt.
            // Nếu muốn điều chỉnh ngay (không khuyến khích cho staff tự làm):
            // 1. Lấy system_quantity từ bảng inventory cho từng product/location/lot
            // 2. Tính variance = counted_quantity - system_quantity
            // 3. Nếu variance != 0:
            //    a. UPDATE inventory SET quantity_on_hand = counted_quantity (hoặc = quantity_on_hand + variance)
            //    b. INSERT vào stock_movements (AdjustmentIn/Out hoặc StockTake)

            // Ví dụ đơn giản: Ghi vào một bảng tạm `pending_stock_adjustments`
            // CREATE TABLE pending_stock_adjustments (
            //    id INT AUTO_INCREMENT PRIMARY KEY,
            //    warehouse_id INT NOT NULL, product_id INT NOT NULL,
            //    location_id INT NULL, lot_number VARCHAR(50) NULL,
            //    system_quantity INT NOT NULL, counted_quantity INT NOT NULL,
            //    counted_by_user_id INT, counted_at DATETIME,
            //    status ENUM('Pending', 'Approved', 'Rejected') DEFAULT 'Pending',
            //    approved_by_user_id INT NULL, approved_at DATETIME NULL,
            //    FOREIGN KEY (warehouse_id) REFERENCES warehouses(warehouse_id),
            //    FOREIGN KEY (product_id) REFERENCES products(product_id),
            //    FOREIGN KEY (location_id) REFERENCES locations(location_id),
            //    FOREIGN KEY (counted_by_user_id) REFERENCES users(user_id),
            //    FOREIGN KEY (approved_by_user_id) REFERENCES users(user_id)
            // );

            $stmt_pending_adj = $conn->prepare("INSERT INTO pending_stock_adjustments
                (warehouse_id, product_id, location_id, lot_number, system_quantity, counted_quantity, counted_by_user_id, counted_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
            if(!$stmt_pending_adj) throw new Exception("Prepare pending adjustment failed: ".$conn->error);

            $items_recorded = 0;
            for ($i = 0; $i < count($product_ids_sc_post); $i++) {
                $pid_sc = (int)$product_ids_sc_post[$i];
                $loc_id_sc = !empty($location_ids_sc_post[$i]) ? (int)$location_ids_sc_post[$i] : null;
                $lot_sc = !empty($lot_numbers_sc_post[$i]) ? trim($lot_numbers_sc_post[$i]) : null;
                $counted_qty_sc = (int)$counted_quantities_sc_post[$i];

                // Lấy system quantity hiện tại
                $sql_get_sys_qty = "SELECT quantity_on_hand FROM inventory
                                    WHERE product_id = ? AND warehouse_id = ?
                                    AND (location_id = ? OR (? IS NULL AND location_id IS NULL))
                                    AND (lot_number = ? OR (? IS NULL AND lot_number IS NULL))";
                $stmt_sys_qty = $conn->prepare($sql_get_sys_qty);
                if(!$stmt_sys_qty) throw new Exception("Prepare get system qty failed: ".$conn->error);
                $stmt_sys_qty->bind_param("iiisiss", $pid_sc, $warehouse_id_post_sc, $loc_id_sc, $loc_id_sc, $lot_sc, $lot_sc);
                $stmt_sys_qty->execute();
                $res_sys_qty = $stmt_sys_qty->get_result();
                $system_qty_sc = 0;
                if($row_sys_qty = $res_sys_qty->fetch_assoc()){
                    $system_qty_sc = $row_sys_qty['quantity_on_hand'] ?? 0;
                }
                $stmt_sys_qty->close();

                // Chỉ ghi nếu có chênh lệch hoặc nếu muốn ghi nhận cả những mục không chênh lệch
                 // if ($system_qty_sc != $counted_qty_sc) { // Hoặc luôn ghi
                    $stmt_pending_adj->bind_param("iiisiiis", $warehouse_id_post_sc, $pid_sc, $loc_id_sc, $lot_sc, $system_qty_sc, $counted_qty_sc, $user_id_session_sc, $current_datetime_sc);
                    if(!$stmt_pending_adj->execute()){
                        throw new Exception("Execute insert pending adjustment for P:$pid_sc failed: ".$stmt_pending_adj->error);
                    }
                    $items_recorded++;
                 // }
            }
            $stmt_pending_adj->close();

            $conn->commit();
            $_SESSION['message_stock_count'] = "Đã ghi nhận kết quả kiểm kê cho " . $items_recorded . " mục. Chờ Manager duyệt điều chỉnh.";
            $_SESSION['message_stock_count_type'] = "success";
            $form_processed_successfully_grn = true; // Dùng cờ của GRN cho tiện

        } catch (Exception $e) {
            $conn->rollback();
            $_SESSION['message_stock_count'] = "Lỗi khi ghi nhận kiểm kê: " . $e->getMessage();
            $_SESSION['message_stock_count_type'] = "danger";
            error_log("Stock Count Form Error: ".$e->getMessage());
        }
    } else {
        $_SESSION['message_stock_count'] = "Vui lòng sửa các lỗi sau: <br>" . implode("<br>", $errors_sc_form);
        $_SESSION['message_stock_count_type'] = "danger";
    }
    // Sau khi xử lý POST, gán lại các biến để form hiển thị đúng (nếu không redirect)
    $selected_warehouse_id_sc = $warehouse_id_post_sc;
    // $counted_items_sc sẽ được rebuild từ POST data nếu có lỗi
    if(!empty($product_ids_sc_post) && !$form_processed_successfully_grn){
        $counted_items_sc = [];
        for ($i=0; $i < count($product_ids_sc_post); $i++) {
            $counted_items_sc[] = [
                'product_id' => $product_ids_sc_post[$i],
                'location_id' => $location_ids_sc_post[$i] ?? null,
                'lot_number' => $lot_numbers_sc_post[$i] ?? null,
                'counted_quantity' => $counted_quantities_sc_post[$i]
            ];
        }
    }
}

// 4. CHUYỂN HƯỚNG NẾU XỬ LÝ FORM THÀNH CÔNG
if ($form_processed_successfully_grn) { // Dùng cờ của GRN
    unset($_SESSION['csrf_token']);
    header("Location: stock_count.php"); // Tải lại trang để xóa form và hiển thị message
    exit();
}


// 5. SAU KHI LOGIC VÀ CHUYỂN HƯỚNG (NẾU CÓ) ĐÃ XONG, MỚI BẮT ĐẦU OUTPUT HTML
// $page_title đã được đặt ở đầu file

require_once 'includes/header_staff.php';

// Lấy danh sách sản phẩm cho dropdown (hoặc dùng AJAX search)
$products_for_select_sc = [];
$sql_p_sc = "SELECT p.product_id, p.sku, p.product_name, p.unit_of_measure
             FROM products p ";
if ($selected_warehouse_id_sc) { // Chỉ lấy SP có tồn kho trong kho đã chọn để gợi ý
    $sql_p_sc .= " JOIN inventory inv ON p.product_id = inv.product_id AND inv.warehouse_id = " . (int)$selected_warehouse_id_sc . " AND inv.quantity_on_hand IS NOT NULL ";
}
$sql_p_sc .= " GROUP BY p.product_id ORDER BY p.product_name ASC";

if($res_p_sc=$conn->query($sql_p_sc)) while($r=$res_p_sc->fetch_assoc()) $products_for_select_sc[] = ['id'=>$r['product_id'],'sku'=>$r['sku'],'name'=>$r['product_name'],'unit'=>$r['unit_of_measure']];


// Tạo CSRF token MỚI nếu chưa có
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
?>
<script>
    const productsDataSC = <?php echo json_encode($products_for_select_sc); ?>;
    const selectedWarehouseIdSC = <?php echo json_encode($selected_warehouse_id_sc); ?>;
</script>

<div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
    <h1 class="h2"><?php echo htmlspecialchars($page_title); ?></h1>
    <!-- Có thể thêm nút Xem Lịch Sử Kiểm Kê (link đến trang của Manager) -->
</div>

<?php
if ($message): ?>
<div class="alert alert-<?php echo $message_type === 'success' ? 'success' : 'danger'; ?> alert-dismissible fade show" role="alert">
    <?php echo $message; // Message này có thể chứa HTML ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
</div>
<?php endif; ?>

<form action="stock_count.php" method="POST">
    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
    <div class="card shadow mb-4">
        <div class="card-header py-3">
            <h6 class="m-0 fw-bold text-primary">Thông tin Kiểm Kê</h6>
        </div>
        <div class="card-body">
            <div class="row">
                <div class="col-md-4 mb-3">
                    <label for="warehouse_id_sc" class="form-label">Kho kiểm kê <span class="text-danger">*</span></label>
                    <select class="form-select" id="warehouse_id_sc" name="warehouse_id" required <?php echo $assigned_warehouse_id_sc ? 'disabled' : ''; ?>>
                        <option value="">-- Chọn kho --</option>
                        <?php foreach($warehouses_sc as $wh_sc):?>
                        <option value="<?php echo $wh_sc['warehouse_id'];?>" <?php echo ($selected_warehouse_id_sc == $wh_sc['warehouse_id'])?'selected':'';?>>
                            <?php echo htmlspecialchars($wh_sc['warehouse_name']);?>
                        </option>
                        <?php endforeach;?>
                    </select>
                    <?php if ($assigned_warehouse_id_sc): ?>
                        <input type="hidden" name="warehouse_id" value="<?php echo $assigned_warehouse_id_sc; ?>">
                    <?php endif; ?>
                </div>
                <div class="col-md-4 mb-3">
                    <label for="count_date_sc" class="form-label">Ngày giờ kiểm kê</label>
                    <input type="datetime-local" class="form-control" id="count_date_sc" value="<?php echo date("Y-m-d\TH:i"); ?>" readonly>
                </div>
                <div class="col-md-4 mb-3">
                    <label for="counted_by_sc" class="form-label">Người kiểm kê</label>
                    <input type="text" class="form-control" id="counted_by_sc" value="<?php echo htmlspecialchars($_SESSION['full_name']); ?>" readonly>
                </div>
            </div>
        </div>
    </div>

    <div class="card shadow mb-4">
        <div class="card-header py-3 d-flex flex-row align-items-center justify-content-between">
            <h6 class="m-0 fw-bold text-primary">Chi tiết Sản phẩm Kiểm Kê</h6>
            <button type="button" class="btn btn-sm btn-info" id="add-sc-item-btn"><i class="fas fa-plus me-1"></i> Thêm dòng</button>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-bordered table-sm" id="sc-items-table">
                    <thead>
                        <tr>
                            <th style="width:30%;">Sản phẩm (SKU) <span class="text-danger">*</span></th>
                            <th style="width:15%;">Vị trí (Nguồn)</th>
                            <th style="width:15%;">Số Lô (Nguồn)</th>
                            <th style="width:10%;" class="text-end">SL Hệ thống</th>
                            <th style="width:10%;">SL Đếm được <span class="text-danger">*</span></th>
                            <th style="width:10%;">ĐVT</th>
                            <th style="width:5%;">Xóa</th>
                        </tr>
                    </thead>
                    <tbody id="sc-items-tbody">
                        <?php if (!empty($counted_items_sc)): // Hiển thị lại nếu POST có lỗi ?>
                            <?php foreach ($counted_items_sc as $item_sc_f): ?>
                            <tr class="sc-item-row">
                                <td>
                                    <select name="product_id[]" class="form-select form-select-sm product-select-sc" required>
                                        <option value="">-- Chọn SP --</option>
                                        <?php foreach($products_for_select_sc as $p_sc_f): ?>
                                        <option value="<?php echo $p_sc_f['id']; ?>" data-unit="<?php echo htmlspecialchars($p_sc_f['unit']); ?>" <?php echo ($item_sc_f['product_id'] == $p_sc_f['id'])?'selected':'';?>>
                                            <?php echo htmlspecialchars($p_sc_f['sku'] . ' - ' . $p_sc_f['name']); ?>
                                        </option>
                                        <?php endforeach; ?>
                                    </select>
                                </td>
                                <td><select name="location_id[]" class="form-select form-select-sm location-select-sc"><option value="">-- Vị trí --</option></select></td>
                                <td><select name="lot_number[]" class="form-select form-select-sm lot-select-sc"><option value="">-- Số lô --</option></select></td>
                                <td class="system-qty-display-sc text-end">0</td>
                                <td><input type="number" name="counted_quantity[]" class="form-control form-control-sm counted-quantity-sc" value="<?php echo htmlspecialchars($item_sc_f['counted_quantity']); ?>" min="0" required></td>
                                <td class="unit-display-sc"><?php /* Lấy từ product select */ ?></td>
                                <td><button type="button" class="btn btn-danger btn-sm remove-sc-item-btn"><i class="fas fa-trash"></i></button></td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="mt-3 mb-3">
        <button type="submit" name="submit_stock_count" class="btn btn-primary"><i class="fas fa-check-circle me-1"></i> Gửi Kết Quả Kiểm Kê</button>
    </div>
</form>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const tbodySC = document.getElementById('sc-items-tbody');
    const addBtnSC = document.getElementById('add-sc-item-btn');
    const warehouseSelectSC = document.getElementById('warehouse_id_sc');

    function addRowSC(itemData = null) {
        const newRow = document.createElement('tr');
        newRow.classList.add('sc-item-row');
        newRow.innerHTML = `
            <td>
                <select name="product_id[]" class="form-select form-select-sm product-select-sc" required>
                    <option value="">-- Chọn SP --</option>
                    ${productsDataSC.map(p => `<option value="${p.id}" data-unit="${p.unit}">${p.sku} - ${p.name}</option>`).join('')}
                </select>
            </td>
            <td><select name="location_id[]" class="form-select form-select-sm location-select-sc"><option value="">-- Vị trí --</option></select></td>
            <td><select name="lot_number[]" class="form-select form-select-sm lot-select-sc"><option value="">-- Số lô --</option></select></td>
            <td class="system-qty-display-sc text-end">0</td>
            <td><input type="number" name="counted_quantity[]" class="form-control form-control-sm counted-quantity-sc" value="${itemData ? itemData.counted_quantity : 0}" min="0" required></td>
            <td class="unit-display-sc">${itemData ? itemData.unit_of_measure : ''}</td>
            <td><button type="button" class="btn btn-danger btn-sm remove-sc-item-btn"><i class="fas fa-trash"></i></button></td>
        `;
        tbodySC.appendChild(newRow);
        attachRowEventListenersSC(newRow);
        if (itemData && itemData.product_id) {
            const productSelect = newRow.querySelector('.product-select-sc');
            productSelect.value = itemData.product_id;
            productSelect.dispatchEvent(new Event('change')); // Kích hoạt load unit và inventory details
            // Cần logic để gán lại location_id và lot_number từ itemData sau khi load
        } else if (warehouseSelectSC.value){ // Nếu không có itemData, thử load cho sản phẩm đầu tiên nếu có
             loadInventoryDetailsForRowSC(newRow);
        }
    }

    function attachRowEventListenersSC(row) {
        const productSelect = row.querySelector('.product-select-sc');
        const unitDisplay = row.querySelector('.unit-display-sc');
        const locationSelect = row.querySelector('.location-select-sc');
        const lotSelect = row.querySelector('.lot-select-sc');

        productSelect.addEventListener('change', function() {
            const selectedOption = this.options[this.selectedIndex];
            unitDisplay.textContent = (selectedOption && selectedOption.value) ? selectedOption.dataset.unit : '';
            loadInventoryDetailsForRowSC(row);
        });

        locationSelect.addEventListener('change', () => updateSystemQtyDisplayForRowSC(row));
        lotSelect.addEventListener('change', () => updateSystemQtyDisplayForRowSC(row));

        row.querySelector('.remove-sc-item-btn').addEventListener('click', function() { row.remove(); });
    }

    function loadInventoryDetailsForRowSC(row) {
        const productId = row.querySelector('.product-select-sc').value;
        const warehouseId = warehouseSelectSC.value;
        const locationSelect = row.querySelector('.location-select-sc');
        const lotSelect = row.querySelector('.lot-select-sc');
        const systemQtyDisplay = row.querySelector('.system-qty-display-sc');

        locationSelect.innerHTML = '<option value="">-- Đang tải VTrí --</option>';
        lotSelect.innerHTML = '<option value="">-- Đang tải Lô --</option>';
        systemQtyDisplay.textContent = '0';
        row.dataset.inventoryDetailsSc = '[]'; // Reset

        if (productId && warehouseId) {
            fetch(`../admin/ajax_get_inventory_details.php?product_id=${productId}&warehouse_id=${warehouseId}`)
                .then(response => response.json())
                .then(data => {
                    locationSelect.innerHTML = '<option value="">-- Tất cả vị trí --</option>'; // Cho phép không chọn để lấy tổng
                    lotSelect.innerHTML = '<option value="">-- Tất cả lô --</option>'; // Cho phép không chọn
                    if (data.success && data.details.length > 0) {
                        const uniqueLocations = []; const locationMap = new Map();
                        const uniqueLots = []; const lotMap = new Map();

                        data.details.forEach(item => {
                            if (item.location_id !== null && !locationMap.has(item.location_id)) {
                                locationMap.set(item.location_id, item.location_code + (item.location_description ? ` (${item.location_description})` : ''));
                                uniqueLocations.push({id: item.location_id, text: locationMap.get(item.location_id)});
                            }
                            if (item.lot_number !== null && !lotMap.has(item.lot_number)) {
                                lotMap.set(item.lot_number, item.lot_number);
                                uniqueLots.push({id: item.lot_number, text: item.lot_number});
                            }
                        });
                        uniqueLocations.forEach(loc => { const o = document.createElement('option'); o.value = loc.id; o.textContent = loc.text; locationSelect.appendChild(o); });
                        uniqueLots.forEach(lot => { const o = document.createElement('option'); o.value = lot.id; o.textContent = lot.text; lotSelect.appendChild(o); });
                        row.dataset.inventoryDetailsSc = JSON.stringify(data.details);
                    }
                    updateSystemQtyDisplayForRowSC(row); // Cập nhật số lượng hệ thống
                })
                .catch(error => console.error('Error fetching SC inventory details:', error));
        }
    }

    function updateSystemQtyDisplayForRowSC(row) {
        const locationId = row.querySelector('.location-select-sc').value;
        const lotNumber = row.querySelector('.lot-select-sc').value;
        const systemQtyDisplay = row.querySelector('.system-qty-display-sc');
        const inventoryDetails = JSON.parse(row.dataset.inventoryDetailsSc || '[]');
        let currentSystemStock = 0;

        if(inventoryDetails.length > 0){
            inventoryDetails.forEach(detail => {
                const matchLocation = (locationId === "" || detail.location_id == locationId);
                const matchLot = (lotNumber === "" || detail.lot_number == lotNumber);
                if (matchLocation && matchLot) {
                    currentSystemStock += parseInt(detail.quantity_on_hand);
                }
            });
        }
        systemQtyDisplay.textContent = currentSystemStock;
    }

    if(warehouseSelectSC){ // Khi kho thay đổi, load lại chi tiết cho tất cả các dòng
        warehouseSelectSC.addEventListener('change', function(){
            document.querySelectorAll('.sc-item-row').forEach(row => {
                loadInventoryDetailsForRowSC(row);
            });
             // Cập nhật danh sách sản phẩm cho dropdown nếu cần (chỉ SP có trong kho mới)
            // (Logic này có thể phức tạp hơn, cần gọi AJAX để lấy lại productsDataSC)
        });
    }

    if(addBtnSC) addBtnSC.addEventListener('click', () => addRowSC());

    // Kích hoạt cho các dòng đã có (nếu POST lỗi và hiển thị lại)
    document.querySelectorAll('#sc-items-tbody tr.sc-item-row').forEach(row => {
        attachRowEventListenersSC(row);
        const productSelectCurrent = row.querySelector('.product-select-sc');
        if(productSelectCurrent.value) productSelectCurrent.dispatchEvent(new Event('change'));
        // Cần logic để gán lại giá trị location_id và lot_number đã chọn trước đó (nếu có)
        // và sau đó gọi updateSystemQtyDisplayForRowSC(row);
    });
});
</script>
<?php
if(isset($conn) && $conn) $conn->close();
require_once 'includes/footer_staff.php';
?>