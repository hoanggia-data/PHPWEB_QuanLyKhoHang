<?php
// manager/stock_transfer_form.php
require_once '../db_connect.php';
require_once 'includes/header_manager.php';

$page_title = "Tạo Phiếu Điều Chuyển Kho";

// Lấy danh sách kho, sản phẩm
$warehouses_stf = []; $sql_w_stf = "SELECT warehouse_id, warehouse_name FROM warehouses ORDER BY warehouse_name"; if($res_w_stf=$conn->query($sql_w_stf)) while($r=$res_w_stf->fetch_assoc()) $warehouses_stf[]=$r;
$products_js_array_stf = []; $sql_p_stf = "SELECT product_id, sku, product_name, unit_of_measure FROM products ORDER BY product_name"; if($res_p_stf=$conn->query($sql_p_stf)) while($r=$res_p_stf->fetch_assoc()) $products_js_array_stf[]=['id'=>$r['product_id'],'sku'=>$r['sku'],'name'=>$r['product_name'],'unit'=>$r['unit_of_measure']];

// Khởi tạo biến form
$from_warehouse_id_form = null;
$to_warehouse_id_form = null;
$transfer_date_form = date("Y-m-d\TH:i");
$reason_form = '';
$transfer_items_form = []; // [{product_id, quantity, from_location_id, from_lot_number, to_location_id (tùy chọn)}]

// Xử lý submit form
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    if (!isset($_POST['csrf_token']) || !isset($_SESSION['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) { /* lỗi CSRF */ header("Location: stock_transfer.php"); exit; }

    $from_warehouse_id_post = (int)$_POST['from_warehouse_id'];
    $to_warehouse_id_post = (int)$_POST['to_warehouse_id'];
    $transfer_date_post = $_POST['transfer_date'];
    $reason_post = trim($_POST['reason']);
    $user_id_session = $_SESSION['user_id'];

    $product_ids_stf = $_POST['product_id'] ?? [];
    $quantities_stf = $_POST['quantity'] ?? [];
    $from_location_ids_stf = $_POST['from_location_id'] ?? [];
    $from_lot_numbers_stf = $_POST['from_lot_number'] ?? [];
    $to_location_ids_stf = $_POST['to_location_id'] ?? []; // Vị trí kho nhận (tùy chọn)

    $errors_stf = [];
    if (empty($from_warehouse_id_post)) $errors_stf[] = "Vui lòng chọn kho xuất.";
    if (empty($to_warehouse_id_post)) $errors_stf[] = "Vui lòng chọn kho nhận.";
    if ($from_warehouse_id_post == $to_warehouse_id_post && empty($from_location_ids_stf[0]) && empty($to_location_ids_stf[0])) {
        $errors_stf[] = "Điều chuyển trong cùng một kho yêu cầu chọn vị trí xuất/nhận cụ thể.";
    }
     if ($from_warehouse_id_post == $to_warehouse_id_post && (
        (isset($from_location_ids_stf[0]) && isset($to_location_ids_stf[0]) && $from_location_ids_stf[0] == $to_location_ids_stf[0] && empty($from_location_ids_stf[0])) || // cả hai rỗng
        (isset($from_location_ids_stf[0]) && isset($to_location_ids_stf[0]) && $from_location_ids_stf[0] == $to_location_ids_stf[0] && !empty($from_location_ids_stf[0])) // cả hai giống nhau và không rỗng
     ) && count($product_ids_stf) > 0 ) { // Chỉ check nếu có item
         $errors_stf[] = "Không thể điều chuyển đến cùng một vị trí trong cùng một kho.";
     }

    if (empty($transfer_date_post)) $errors_stf[] = "Ngày điều chuyển không được trống.";
    if (empty($product_ids_stf)) $errors_stf[] = "Vui lòng thêm ít nhất một sản phẩm để điều chuyển.";

    // Validate từng item
    foreach ($quantities_stf as $key => $qty_val) {
        $pid_val = (int)($product_ids_stf[$key] ?? 0);
        $loc_from_val = isset($from_location_ids_stf[$key]) && !empty($from_location_ids_stf[$key]) ? (int)$from_location_ids_stf[$key] : null;
        $lot_from_val = isset($from_lot_numbers_stf[$key]) && !empty($from_lot_numbers_stf[$key]) ? trim($from_lot_numbers_stf[$key]) : null;

        if ($pid_val <= 0 || (int)$qty_val <= 0) {
            $errors_stf[] = "Dữ liệu sản phẩm dòng " . ($key + 1) . " không hợp lệ (SP, SL > 0).";
            break;
        }
        // Kiểm tra tồn kho tại nguồn (kho xuất, vị trí xuất, lô xuất)
        $sql_chk_stk = "SELECT quantity_on_hand FROM inventory
                        WHERE product_id = ? AND warehouse_id = ?
                        AND (location_id = ? OR (? IS NULL AND location_id IS NULL))
                        AND (lot_number = ? OR (? IS NULL AND lot_number IS NULL))";
        $params_chk_stk = [$pid_val, $from_warehouse_id_post, $loc_from_val, $loc_from_val, $lot_from_val, $lot_from_val];
        $types_chk_stk = "iiisss";
        $stmt_cs_stf = $conn->prepare($sql_chk_stk);
        if(!$stmt_cs_stf) {$errors_stf[]="Lỗi prepare check stock."; break;}
        $stmt_cs_stf->bind_param($types_chk_stk, ...$params_chk_stk);
        $stmt_cs_stf->execute();
        $res_cs_stf = $stmt_cs_stf->get_result();
        $avail_qty_stf = 0;
        if($res_cs_stf->num_rows > 0) $avail_qty_stf = $res_cs_stf->fetch_assoc()['quantity_on_hand'] ?? 0;
        $stmt_cs_stf->close();

        if((int)$qty_val > $avail_qty_stf){
            $prod_name_err_stf = "ID ".$pid_val; foreach($products_js_array_stf as $p) if($p['id']==$pid_val) $prod_name_err_stf = $p['name'];
            $errors_stf[] = "SP '".htmlspecialchars($prod_name_err_stf)."' ".($lot_from_val?"lô '".$lot_from_val."'":"") . ($loc_from_val?" tại vị trí ID ".$loc_from_val:"") ." không đủ tồn kho (cần: ".(int)$qty_val.", còn: ".$avail_qty_stf.").";
        }
    }


    if (empty($errors_stf)) {
        $conn->begin_transaction();
        try {
            // Tạo một reference_id chung cho cặp giao dịch Out và In (nếu không dùng bảng stock_transfers)
            // Có thể dùng một UUID hoặc một số tự tăng từ một sequence/bảng khác.
            // Hoặc đơn giản là dùng timestamp + random để tạo reference.
            // $transfer_reference_id = "ST-" . time() . rand(100,999);
            // Nếu dùng bảng stock_transfers thì $current_transfer_id sẽ là reference.
            // Giả sử chúng ta tự tạo một ID tham chiếu (nếu không dùng bảng stock_transfers)
            // Trong ví dụ này, chúng ta sẽ dùng một ID giả định là `movement_id` của bản ghi OUT làm tham chiếu cho bản ghi IN (cần đảm bảo tính duy nhất)
            // HOẶC, tốt hơn là thêm một cột `transfer_group_id` (VARCHAR) vào `stock_movements` để nhóm các lần điều chuyển.

            $transfer_group_id = uniqid('STF-'); // Tạo ID nhóm điều chuyển duy nhất


            // Câu lệnh chuẩn bị
            $stmt_inv_update_stf = $conn->prepare("UPDATE inventory SET quantity_on_hand = quantity_on_hand + ?
                                                   WHERE product_id = ? AND warehouse_id = ?
                                                   AND (location_id = ? OR (? IS NULL AND location_id IS NULL))
                                                   AND (lot_number = ? OR (? IS NULL AND lot_number IS NULL))");
            if(!$stmt_inv_update_stf) throw new Exception("Prepare INV update failed: ".$conn->error);

            $stmt_inv_insert_stf = $conn->prepare("INSERT INTO inventory (product_id, warehouse_id, location_id, quantity_on_hand, lot_number, expiry_date)
                                                   VALUES (?, ?, ?, ?, ?, (SELECT expiry_date FROM inventory WHERE product_id=? AND warehouse_id=? AND (lot_number=? OR (? IS NULL AND lot_number IS NULL)) LIMIT 1) )"); // Lấy HSD từ nguồn
            if(!$stmt_inv_insert_stf) throw new Exception("Prepare INV insert failed: ".$conn->error);


            $stmt_stock_move_stf = $conn->prepare("INSERT INTO stock_movements
                                                  (product_id, warehouse_id, from_location_id, to_location_id, quantity_changed, movement_type, notes, user_id, reference_document_id, reference_document_type)
                                                  VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"); // Thêm reference_document_id (transfer_group_id) và type
            if(!$stmt_stock_move_stf) throw new Exception("Prepare Stock Move failed: ".$conn->error);
            $ref_doc_type_stf = "StockTransfer";


            for ($i = 0; $i < count($product_ids_stf); $i++) {
                $pid = (int)$product_ids_stf[$i];
                $qty = (int)$quantities_stf[$i];
                $from_loc_id = isset($from_location_ids_stf[$i]) && !empty($from_location_ids_stf[$i]) ? (int)$from_location_ids_stf[$i] : null;
                $from_lot = isset($from_lot_numbers_stf[$i]) && !empty($from_lot_numbers_stf[$i]) ? trim($from_lot_numbers_stf[$i]) : null;
                $to_loc_id = isset($to_location_ids_stf[$i]) && !empty($to_location_ids_stf[$i]) ? (int)$to_location_ids_stf[$i] : null;

                // 1. TRỪ TỒN KHO XUẤT
                $qty_deduct = -$qty;
                $stmt_inv_update_stf->bind_param("iiisiss", $qty_deduct, $pid, $from_warehouse_id_post, $from_loc_id, $from_loc_id, $from_lot, $from_lot);
                if(!$stmt_inv_update_stf->execute()) throw new Exception("Execute DEDUCT INV for P:$pid L:$from_lot failed: ".$stmt_inv_update_stf->error);
                if($stmt_inv_update_stf->affected_rows == 0) throw new Exception("Không tìm thấy tồn kho để trừ cho P:$pid L:$from_lot tại kho xuất.");

                // Ghi StockTransferOut
                $notes_out = "Xuất điều chuyển đến kho ID: $to_warehouse_id_post. " . $reason_post;
                $stmt_stock_move_stf->bind_param("iiiiisssis", $pid, $from_warehouse_id_post, $from_loc_id, null, $qty_deduct, 'StockTransferOut', $notes_out, $user_id_session, $transfer_group_id, $ref_doc_type_stf);
                if(!$stmt_stock_move_stf->execute()) throw new Exception("Execute StockTransferOut for P:$pid failed: ".$stmt_stock_move_stf->error);
                // $out_movement_id = $conn->insert_id; // Có thể dùng ID này làm reference cho IN


                // 2. CỘNG TỒN KHO NHẬN
                // Kiểm tra xem kho nhận đã có sản phẩm/lô/vị trí này chưa
                $sql_find_inv_to = "SELECT inventory_id FROM inventory WHERE product_id = ? AND warehouse_id = ? AND (location_id = ? OR (? IS NULL AND location_id IS NULL)) AND (lot_number = ? OR (? IS NULL AND lot_number IS NULL))";
                $stmt_find_to = $conn->prepare($sql_find_inv_to);
                $stmt_find_to->bind_param("iiisiss", $pid, $to_warehouse_id_post, $to_loc_id, $to_loc_id, $from_lot, $from_lot); // Dùng from_lot cho kho nhận
                $stmt_find_to->execute();
                $res_find_to = $stmt_find_to->get_result();
                $inv_to_exists = $res_find_to->num_rows > 0;
                $stmt_find_to->close();

                if($inv_to_exists){
                    $qty_add = $qty;
                    $stmt_inv_update_stf->bind_param("iiisiss", $qty_add, $pid, $to_warehouse_id_post, $to_loc_id, $to_loc_id, $from_lot, $from_lot); // Dùng from_lot
                    if(!$stmt_inv_update_stf->execute()) throw new Exception("Execute ADD INV (update) for P:$pid L:$from_lot failed: ".$stmt_inv_update_stf->error);
                } else {
                    // expiry_date sẽ được lấy từ nguồn bằng subquery trong $stmt_inv_insert_stf
                    $stmt_inv_insert_stf->bind_param("iiiisiss", $pid, $to_warehouse_id_post, $to_loc_id, $qty, $from_lot, $pid, $from_warehouse_id_post, $from_lot, $from_lot);
                    if(!$stmt_inv_insert_stf->execute()) throw new Exception("Execute ADD INV (insert) for P:$pid L:$from_lot failed: ".$stmt_inv_insert_stf->error);
                }

                // Ghi StockTransferIn
                $notes_in = "Nhập điều chuyển từ kho ID: $from_warehouse_id_post. " . $reason_post;
                $stmt_stock_move_stf->bind_param("iiiiisssis", $pid, $to_warehouse_id_post, null, $to_loc_id, $qty, 'StockTransferIn', $notes_in, $user_id_session, $transfer_group_id, $ref_doc_type_stf);
                if(!$stmt_stock_move_stf->execute()) throw new Exception("Execute StockTransferIn for P:$pid failed: ".$stmt_stock_move_stf->error);
            }
            $stmt_inv_update_stf->close();
            $stmt_inv_insert_stf->close();
            $stmt_stock_move_stf->close();

            $conn->commit();
            $_SESSION['message'] = "Điều chuyển kho thành công! Mã tham chiếu: " . $transfer_group_id;
            $_SESSION['message_type'] = "success";
            header("Location: stock_transfer.php"); // Hoặc xem chi tiết phiếu nếu có
            exit();

        } catch (Exception $e) {
            $conn->rollback();
            $_SESSION['message'] = "Lỗi khi điều chuyển kho: " . $e->getMessage();
            $_SESSION['message_type'] = "danger";
            error_log("Stock Transfer Form Error: ".$e->getMessage());
        }
    } else {
        $_SESSION['message'] = "Vui lòng sửa các lỗi sau: <br>" . implode("<br>", $errors_stf);
        $_SESSION['message_type'] = "danger";
    }
    // Giữ lại giá trị nếu có lỗi
    $from_warehouse_id_form = $from_warehouse_id_post;
    // ... (tương tự cho các trường khác và $transfer_items_form)
}

if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
?>
<script>
    const productsDataSTF = <?php echo json_encode($products_js_array_stf); ?>;
</script>

<div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
    <h1 class="h2"><?php echo htmlspecialchars($page_title); ?></h1>
    <a href="stock_transfer.php" class="btn btn-outline-secondary"><i class="fas fa-arrow-left me-1"></i> Lịch sử Điều Chuyển</a>
</div>

<?php if (isset($_SESSION['message'])): ?>
<div class="alert alert-<?php echo $_SESSION['message_type'] === 'success' ? 'success' : 'danger'; ?> alert-dismissible fade show" role="alert">
    <?php echo $_SESSION['message']; unset($_SESSION['message']); unset($_SESSION['message_type']); ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
</div>
<?php endif; ?>

<form action="stock_transfer_form.php" method="POST">
    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
    <div class="card shadow mb-4">
        <div class="card-header py-3"><h6 class="m-0 fw-bold text-primary">Thông tin Phiếu Điều Chuyển</h6></div>
        <div class="card-body">
            <div class="row">
                <div class="col-md-3 mb-3">
                    <label for="from_warehouse_id" class="form-label">Từ Kho <span class="text-danger">*</span></label>
                    <select class="form-select" id="from_warehouse_id" name="from_warehouse_id" required>
                        <option value="">-- Chọn kho xuất --</option>
                        <?php foreach($warehouses_stf as $w):?><option value="<?php echo $w['warehouse_id'];?>" <?php echo ($from_warehouse_id_form == $w['warehouse_id'])?'selected':'';?>><?php echo htmlspecialchars($w['warehouse_name']);?></option><?php endforeach;?>
                    </select>
                </div>
                <div class="col-md-3 mb-3">
                    <label for="to_warehouse_id" class="form-label">Đến Kho <span class="text-danger">*</span></label>
                    <select class="form-select" id="to_warehouse_id" name="to_warehouse_id" required>
                        <option value="">-- Chọn kho nhận --</option>
                        <?php foreach($warehouses_stf as $w):?><option value="<?php echo $w['warehouse_id'];?>" <?php echo ($to_warehouse_id_form == $w['warehouse_id'])?'selected':'';?>><?php echo htmlspecialchars($w['warehouse_name']);?></option><?php endforeach;?>
                    </select>
                </div>
                <div class="col-md-3 mb-3">
                    <label for="transfer_date" class="form-label">Ngày giờ điều chuyển <span class="text-danger">*</span></label>
                    <input type="datetime-local" class="form-control" id="transfer_date" name="transfer_date" value="<?php echo htmlspecialchars($transfer_date_form); ?>" required>
                </div>
                 <div class="col-md-3 mb-3">
                    <label for="reason" class="form-label">Lý do</label>
                    <input type="text" class="form-control" id="reason" name="reason" value="<?php echo htmlspecialchars($reason_form); ?>">
                </div>
            </div>
        </div>
    </div>

    <div class="card shadow mb-4">
        <div class="card-header py-3 d-flex flex-row align-items-center justify-content-between">
            <h6 class="m-0 fw-bold text-primary">Chi tiết Sản phẩm Điều Chuyển</h6>
            <button type="button" class="btn btn-sm btn-info" id="add-stf-item-btn"><i class="fas fa-plus me-1"></i> Thêm Sản phẩm</button>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-bordered table-sm" id="stf-items-table">
                    <thead><tr><th>Sản phẩm (SKU) <span class="text-danger">*</span></th><th>SL Chuyển <span class="text-danger">*</span></th><th>ĐVT</th><th>Từ Vị trí</th><th>Từ Lô</th><th>Tồn (Nguồn)</th><th>Đến Vị trí (Kho nhận)</th><th>Xóa</th></tr></thead>
                    <tbody id="stf-items-tbody">
                        <?php // Các dòng item sẽ được thêm bằng JavaScript ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="mt-3 mb-3">
        <button type="submit" class="btn btn-primary"><i class="fas fa-random me-1"></i> Thực hiện Điều Chuyển</button>
    </div>
</form>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const tbodySTF = document.getElementById('stf-items-tbody');
    const addBtnSTF = document.getElementById('add-stf-item-btn');
    const fromWarehouseSelectSTF = document.getElementById('from_warehouse_id');
    // const toWarehouseSelectSTF = document.getElementById('to_warehouse_id'); // Kho nhận

    function addRowSTF(itemData = null) {
        const newRow = document.createElement('tr');
        newRow.classList.add('stf-item-row');
        newRow.innerHTML = `
            <td>
                <select name="product_id[]" class="form-select form-select-sm product-select-stf" required>
                    <option value="">-- Chọn SP --</option>
                    ${productsDataSTF.map(p => `<option value="${p.id}" data-unit="${p.unit}">${p.sku} - ${p.name}</option>`).join('')}
                </select>
            </td>
            <td><input type="number" name="quantity[]" class="form-control form-control-sm quantity-input-stf" value="${itemData ? itemData.quantity : 1}" min="1" required></td>
            <td class="unit-display-stf">${itemData ? itemData.unit_of_measure : ''}</td>
            <td><select name="from_location_id[]" class="form-select form-select-sm from-location-select-stf"><option value="">-- Vị trí nguồn --</option></select></td>
            <td><select name="from_lot_number[]" class="form-select form-select-sm from-lot-select-stf"><option value="">-- Lô nguồn --</option></select></td>
            <td class="stock-display-stf text-end">0</td>
            <td><select name="to_location_id[]" class="form-select form-select-sm to-location-select-stf"><option value="">-- Vị trí đích --</option></select></td>
            <td><button type="button" class="btn btn-danger btn-sm remove-stf-item-btn"><i class="fas fa-trash"></i></button></td>
        `;
        tbodySTF.appendChild(newRow);
        attachRowEventListenersSTF(newRow);
        // Nếu edit mode, cần điền dữ liệu và load lại
        if(itemData && itemData.product_id){
            const productSelect = newRow.querySelector('.product-select-stf');
            productSelect.value = itemData.product_id;
            productSelect.dispatchEvent(new Event('change'));
            // Cần logic để gán from_location_id, from_lot_number, to_location_id nếu có
        } else {
             // Load Vị trí/Lô cho kho xuất và kho nhận ban đầu
            loadInventoryDetailsForRowSTF(newRow, fromWarehouseSelectSTF.value, null, 'from');
            // loadLocationsForWarehouse(newRow.querySelector('.to-location-select-stf'), toWarehouseSelectSTF.value); // Tạm thời chưa load cho kho nhận
        }
    }

    function attachRowEventListenersSTF(row) {
        const productSelect = row.querySelector('.product-select-stf');
        const unitDisplay = row.querySelector('.unit-display-stf');
        const fromLocationSelect = row.querySelector('.from-location-select-stf');
        const fromLotSelect = row.querySelector('.from-lot-select-stf');
        const toLocationSelect = row.querySelector('.to-location-select-stf'); // Select cho vị trí kho nhận

        productSelect.addEventListener('change', function() {
            const selectedOption = this.options[this.selectedIndex];
            unitDisplay.textContent = (selectedOption && selectedOption.value) ? selectedOption.dataset.unit : '';
            loadInventoryDetailsForRowSTF(row, fromWarehouseSelectSTF.value, this.value, 'from');
        });

        fromLocationSelect.addEventListener('change', () => updateStockDisplayForRowSTF(row));
        fromLotSelect.addEventListener('change', () => updateStockDisplayForRowSTF(row));

        row.querySelector('.remove-stf-item-btn').addEventListener('click', function() { row.remove(); });

        // Load vị trí cho kho nhận khi kho nhận thay đổi (nếu cần thiết)
        // Hoặc load khi kho xuất thay đổi để đảm bảo to_location_select được cập nhật nếu kho xuất = kho nhận
        // fromWarehouseSelectSTF.addEventListener('change', () => loadLocationsForWarehouse(toLocationSelect, toWarehouseSelectSTF.value));
        // toWarehouseSelectSTF.addEventListener('change', () => loadLocationsForWarehouse(toLocationSelect, toWarehouseSelectSTF.value));
    }

    // Load các lô/vị trí có tồn kho cho sản phẩm tại KHO XUẤT
    function loadInventoryDetailsForRowSTF(row, warehouseId, productId, type = 'from') {
        const locationSelect = row.querySelector(type === 'from' ? '.from-location-select-stf' : '.to-location-select-stf');
        const lotSelect = row.querySelector(type === 'from' ? '.from-lot-select-stf' : null); // Chỉ có lot cho kho nguồn
        const stockDisplay = row.querySelector(type === 'from' ? '.stock-display-stf' : null); // Chỉ có stock cho kho nguồn

        if(locationSelect) locationSelect.innerHTML = '<option value="">-- Đang tải VTrí --</option>';
        if(lotSelect) lotSelect.innerHTML = '<option value="">-- Đang tải Lô --</option>';
        if(stockDisplay) stockDisplay.textContent = '0';

        if (productId && warehouseId) {
            fetch(`../admin/ajax_get_inventory_details.php?product_id=${productId}&warehouse_id=${warehouseId}`) // Dùng lại AJAX của admin
                .then(response => response.json())
                .then(data => {
                    if(locationSelect) locationSelect.innerHTML = '<option value="">-- Chọn vị trí --</option>';
                    if(lotSelect) lotSelect.innerHTML = '<option value="">-- Chọn lô --</option>';

                    if (data.success && data.details.length > 0) {
                        const uniqueLocations = [];
                        const uniqueLots = [];
                        const locationMap = new Map();
                        const lotMap = new Map();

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

                        if(locationSelect){
                            uniqueLocations.forEach(loc => {
                                const option = document.createElement('option');
                                option.value = loc.id; option.textContent = loc.text;
                                locationSelect.appendChild(option);
                            });
                        }
                        if(lotSelect){
                             uniqueLots.forEach(lot => {
                                const option = document.createElement('option');
                                option.value = lot.id; option.textContent = lot.text;
                                lotSelect.appendChild(option);
                            });
                        }
                        row.dataset.inventoryDetailsStf = JSON.stringify(data.details); // Lưu chi tiết để lấy tồn kho
                        updateStockDisplayForRowSTF(row); // Cập nhật tồn kho ban đầu
                    } else if (data.success && data.details.length === 0 && stockDisplay){
                         stockDisplay.textContent = '0 (Hết)';
                    }
                })
                .catch(error => { console.error('Error fetching STF inventory details:', error);});
        }
    }

    function updateStockDisplayForRowSTF(row) {
        const locationId = row.querySelector('.from-location-select-stf').value;
        const lotNumber = row.querySelector('.from-lot-select-stf').value;
        const stockDisplay = row.querySelector('.stock-display-stf');
        const inventoryDetails = JSON.parse(row.dataset.inventoryDetailsStf || '[]');
        let currentStock = 0;

        const filteredDetail = inventoryDetails.find(detail =>
            (locationId === "" || detail.location_id == locationId) &&
            (lotNumber === "" || detail.lot_number == lotNumber)
        );
        // Nếu chỉ chọn 1 trong 2 (ví dụ chỉ chọn lô), thì cần SUM tồn của lô đó trên các vị trí
        // Logic này cần phức tạp hơn nếu muốn chính xác
        if (filteredDetail) {
            currentStock = filteredDetail.quantity_on_hand;
        } else if (locationId === "" && lotNumber !== "") { // Chỉ chọn lô
            currentStock = inventoryDetails.filter(d => d.lot_number == lotNumber).reduce((sum, item) => sum + parseInt(item.quantity_on_hand), 0);
        } else if (lotNumber === "" && locationId !== "") { // Chỉ chọn vị trí
             currentStock = inventoryDetails.filter(d => d.location_id == locationId).reduce((sum, item) => sum + parseInt(item.quantity_on_hand), 0);
        } else if (locationId === "" && lotNumber === "") { // Không chọn gì, SUM tất cả
             currentStock = inventoryDetails.reduce((sum, item) => sum + parseInt(item.quantity_on_hand), 0);
        }


        stockDisplay.textContent = currentStock;
        row.querySelector('.quantity-input-stf').max = currentStock;
    }

    // Khi kho xuất thay đổi, load lại vị trí/lô cho tất cả các dòng
    if(fromWarehouseSelectSTF){
        fromWarehouseSelectSTF.addEventListener('change', function(){
            const whId = this.value;
            document.querySelectorAll('.stf-item-row').forEach(row => {
                const prodId = row.querySelector('.product-select-stf').value;
                if(prodId) loadInventoryDetailsForRowSTF(row, whId, prodId, 'from');
            });
        });
    }
    // Tương tự cho kho nhận nếu bạn muốn load vị trí cho kho nhận
    // const toWarehouseSelectSTF = document.getElementById('to_warehouse_id');
    // if(toWarehouseSelectSTF){
    //     toWarehouseSelectSTF.addEventListener('change', function(){
    //         const whId = this.value;
    //         document.querySelectorAll('.stf-item-row').forEach(row => {
    //              loadLocationsForWarehouse(row.querySelector('.to-location-select-stf'), whId);
    //         });
    //     });
    // }
    // function loadLocationsForWarehouse(selectElement, warehouseId) {
    //     selectElement.innerHTML = '<option value="">-- Đang tải VTrí --</option>';
    //     if (warehouseId) {
    //         fetch(`../admin/ajax_get_locations.php?warehouse_id=${warehouseId}`)
    //             .then(response => response.json()).then(data => { /* ... populate select ... */ });
    //     }
    // }


    if(addBtnSTF) addBtnSTF.addEventListener('click', () => addRowSTF());
    // Add một dòng mặc định khi tải trang
    // addRowSTF();
});
</script>
<?php
if(isset($conn) && $conn) $conn->close();
require_once 'includes/footer_manager.php';
?>