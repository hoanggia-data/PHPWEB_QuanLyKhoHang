<?php
// shipment_form.php
require_once '../db_connect.php';
require_once 'includes/header.php';

$page_title = "Tạo Phiếu Xuất Kho";
$so_id_from_url = isset($_GET['so_id']) ? (int)$_GET['so_id'] : null;

// Khởi tạo biến
$shipment_number = 'SHP-' . date("YmdHis");
$customer_id_ship_form = null; // Sẽ lấy từ SO nếu có
$warehouse_id_ship_form = null; // Kho xuất hàng, lấy từ SO hoặc chọn
$shipment_date_form = date("Y-m-d\TH:i");
$shipping_address_ship_form = '';
$carrier_name_form = '';
$tracking_number_form = '';
$notes_ship_form = '';
$shipment_items_form = []; // Mảng chứa các item (sản phẩm, SL xuất, lô/vị trí lấy)

// Lấy danh sách SO (Ready to Ship, Partially Shipped), Khách hàng, Kho, Sản phẩm
$pending_sos_ship = []; $sql_psos = "SELECT so_id, so_number, customer_id, warehouse_id, shipping_address FROM sales_orders WHERE status IN ('Ready to Ship', 'Partially Shipped') ORDER BY so_number"; if($res_psos=$conn->query($sql_psos)) while($r=$res_psos->fetch_assoc()) $pending_sos_ship[]=$r;
$customers_ship = []; $sql_c_s = "SELECT customer_id, customer_name, shipping_address FROM customers ORDER BY customer_name"; if($res_c_s=$conn->query($sql_c_s)) while($r=$res_c_s->fetch_assoc()) $customers_ship[]=$r;
$warehouses_ship = []; $sql_w_s = "SELECT warehouse_id, warehouse_name FROM warehouses ORDER BY warehouse_name"; if($res_w_s=$conn->query($sql_w_s)) while($r=$res_w_s->fetch_assoc()) $warehouses_ship[]=$r;

// PRODUCTS JS ARRAY CẦN CÓ TỒN KHO CHI TIẾT THEO LÔ/VỊ TRÍ NẾU QUẢN LÝ CHI TIẾT
// Ví dụ đơn giản: lấy tên, sku, unit
$products_js_array_ship = []; $sql_p_s = "SELECT p.product_id, p.sku, p.product_name, p.unit_of_measure FROM products p ORDER BY p.product_name";
if($res_p_s = $conn->query($sql_p_s)) {
    while($r=$res_p_s->fetch_assoc()) {
        $products_js_array_ship[] = ['id'=>$r['product_id'], 'sku'=>$r['sku'], 'name'=>$r['product_name'], 'unit'=>$r['unit_of_measure']];
    }
}


// Nếu có SO ID từ URL, load thông tin SO và các item còn lại cần xuất
if ($so_id_from_url) {
    $stmt_so_info_ship = $conn->prepare("SELECT customer_id, warehouse_id, shipping_address FROM sales_orders WHERE so_id = ?");
    if($stmt_so_info_ship){
        $stmt_so_info_ship->bind_param("i", $so_id_from_url); $stmt_so_info_ship->execute(); $res_so_info_ship = $stmt_so_info_ship->get_result();
        if($so_info_data_ship = $res_so_info_ship->fetch_assoc()){
            $customer_id_ship_form = $so_info_data_ship['customer_id'];
            $warehouse_id_ship_form = $so_info_data_ship['warehouse_id'];
            $shipping_address_ship_form = $so_info_data_ship['shipping_address'];

            $sql_so_items_rem = "SELECT soi.product_id, p.sku, p.product_name, p.unit_of_measure,
                                       (soi.quantity_ordered - IFNULL(soi.quantity_shipped, 0)) AS quantity_to_ship
                                FROM sales_order_items soi
                                JOIN products p ON soi.product_id = p.product_id
                                WHERE soi.so_id = ? AND (soi.quantity_ordered - IFNULL(soi.quantity_shipped, 0)) > 0";
            $stmt_so_items_ship = $conn->prepare($sql_so_items_rem);
            if($stmt_so_items_ship){
                $stmt_so_items_ship->bind_param("i", $so_id_from_url); $stmt_so_items_ship->execute(); $res_items_ship = $stmt_so_items_ship->get_result();
                while($item_ship = $res_items_ship->fetch_assoc()){
                    $shipment_items_form[] = [
                        'product_id' => $item_ship['product_id'],
                        'sku' => $item_ship['sku'],
                        'product_name' => $item_ship['product_name'],
                        'unit_of_measure' => $item_ship['unit_of_measure'],
                        'quantity_shipped' => $item_ship['quantity_to_ship'], // Mặc định số lượng xuất
                        'location_id_from' => null, // Sẽ chọn sau
                        'lot_number_from' => null    // Sẽ chọn sau
                    ];
                }
                $stmt_so_items_ship->close();
            }
        }
        $stmt_so_info_ship->close();
    }
}


// Xử lý submit form
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) { /* lỗi CSRF */ header("Location: shipments.php"); exit; }

    $shipment_number_post = trim($_POST['shipment_number']);
    $so_id_post_ship = !empty($_POST['so_id']) ? (int)$_POST['so_id'] : null;
    $customer_id_post_ship = !empty($_POST['customer_id']) ? (int)$_POST['customer_id'] : null;
    $warehouse_id_post_ship = (int)$_POST['warehouse_id']; // Kho xuất
    $shipment_date_post = $_POST['shipment_date'];
    $shipping_address_post_ship = trim($_POST['shipping_address']);
    $carrier_name_post = trim($_POST['carrier_name']);
    $tracking_number_post = trim($_POST['tracking_number']);
    $notes_post_ship = trim($_POST['notes']);
    $user_id_session = $_SESSION['user_id'];

    $product_ids_post_ship = $_POST['product_id'] ?? [];
    $quantities_shipped_post = $_POST['quantity_shipped'] ?? [];
    // Quan trọng: Cần lấy location_id và lot_number từ form nếu quản lý chi tiết
    $location_ids_from_post = $_POST['location_id_from'] ?? [];
    $lot_numbers_from_post = $_POST['lot_number_from'] ?? [];


    $errors_ship = [];
    if (empty($shipment_number_post)) $errors_ship[] = "Số Phiếu Xuất không được trống.";
    if (empty($warehouse_id_post_ship)) $errors_ship[] = "Vui lòng chọn kho xuất hàng.";
    if (empty($shipment_date_post)) $errors_ship[] = "Ngày xuất hàng không được trống.";
    if (empty($product_ids_post_ship)) $errors_ship[] = "Vui lòng thêm ít nhất một sản phẩm.";

    // Validate shipment number uniqueness
    $stmt_check_ship_num = $conn->prepare("SELECT shipment_id FROM shipments WHERE shipment_number = ?");
    $stmt_check_ship_num->bind_param("s", $shipment_number_post); $stmt_check_ship_num->execute();
    if($stmt_check_ship_num->get_result()->num_rows > 0) $errors_ship[] = "Số Phiếu Xuất đã tồn tại.";
    $stmt_check_ship_num->close();

    // Validate số lượng xuất và tồn kho
    foreach ($quantities_shipped_post as $key => $qty_shipped_val) {
        $pid_to_ship = (int)($product_ids_post_ship[$key] ?? 0);
        $loc_id_take = isset($location_ids_from_post[$key]) && !empty($location_ids_from_post[$key]) ? (int)$location_ids_from_post[$key] : null;
        $lot_take = isset($lot_numbers_from_post[$key]) && !empty($lot_numbers_from_post[$key]) ? trim($lot_numbers_from_post[$key]) : null;

        if ($pid_to_ship <= 0 || (int)$qty_shipped_val <= 0) {
            $errors_ship[] = "Dữ liệu sản phẩm dòng " . ($key + 1) . " không hợp lệ (SP, SL xuất > 0).";
            break;
        }

        // --- Logic kiểm tra tồn kho chi tiết ---
        // Xây dựng query kiểm tra tồn kho dựa trên product_id, warehouse_id, location_id (nếu có), lot_number (nếu có)
        $sql_check_stock_ship = "SELECT quantity_on_hand FROM inventory
                                 WHERE product_id = ? AND warehouse_id = ? ";
        $params_check_stock = [$pid_to_ship, $warehouse_id_post_ship];
        $types_check_stock = "ii";

        if ($loc_id_take !== null) {
            $sql_check_stock_ship .= " AND location_id = ? ";
            $params_check_stock[] = $loc_id_take;
            $types_check_stock .= "i";
        } else {
             $sql_check_stock_ship .= " AND location_id IS NULL "; // Nếu không chọn vị trí, giả sử tồn kho không theo vị trí
        }

        if ($lot_take !== null) {
            $sql_check_stock_ship .= " AND lot_number = ? ";
            $params_check_stock[] = $lot_take;
            $types_check_stock .= "s";
        } else {
            $sql_check_stock_ship .= " AND lot_number IS NULL "; // Nếu không chọn lô
        }
        // Thêm điều kiện expiry_date nếu cần

        $stmt_cs = $conn->prepare($sql_check_stock_ship);
        if(!$stmt_cs) { $errors_ship[] = "Lỗi prepare kiểm tra tồn kho."; break; }
        $stmt_cs->bind_param($types_check_stock, ...$params_check_stock);
        $stmt_cs->execute();
        $res_cs = $stmt_cs->get_result();
        $available_qty_item = 0;
        if($res_cs->num_rows > 0){
            $available_qty_item = $res_cs->fetch_assoc()['quantity_on_hand'] ?? 0;
        }
        $stmt_cs->close();

        if ((int)$qty_shipped_val > $available_qty_item) {
            $product_name_for_error = "ID ".$pid_to_ship; // Lấy tên SP cho dễ hiểu
            foreach($products_js_array_ship as $p_err) if($p_err['id'] == $pid_to_ship) $product_name_for_error = $p_err['name'];
            $errors_ship[] = "Sản phẩm '" . htmlspecialchars($product_name_for_error) . "'" .
                             ($lot_take ? " lô '".$lot_take."'" : "") .
                             ($loc_id_take ? " tại vị trí ID ".$loc_id_take : "") .
                             " không đủ tồn kho (cần: ".(int)$qty_shipped_val.", còn: ".$available_qty_item.").";
        }
        // --- Kết thúc logic kiểm tra tồn kho chi tiết ---
    }


    if (empty($errors_ship)) {
        $conn->begin_transaction();
        try {
            // 1. Tạo bản ghi shipments
            $stmt_ship_header = $conn->prepare("INSERT INTO shipments (shipment_number, so_id, customer_id, warehouse_id, shipment_date, shipping_address, carrier_name, tracking_number, notes, shipped_by_user_id)
                                                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            if(!$stmt_ship_header) throw new Exception("Prepare INSERT Shipment header failed: ".$conn->error);
            // Nếu có so_id, customer_id có thể lấy từ SO
            $actual_customer_id_ship = $customer_id_post_ship;
            if($so_id_post_ship){
                $stmt_get_so_cust = $conn->prepare("SELECT customer_id FROM sales_orders WHERE so_id=?");
                $stmt_get_so_cust->bind_param("i", $so_id_post_ship); $stmt_get_so_cust->execute();
                $so_cust_res = $stmt_get_so_cust->get_result()->fetch_assoc();
                if($so_cust_res) $actual_customer_id_ship = $so_cust_res['customer_id'];
                $stmt_get_so_cust->close();
            }
            $stmt_ship_header->bind_param("siiisssssi", $shipment_number_post, $so_id_post_ship, $actual_customer_id_ship, $warehouse_id_post_ship, $shipment_date_post, $shipping_address_post_ship, $carrier_name_post, $tracking_number_post, $notes_post_ship, $user_id_session);
            if(!$stmt_ship_header->execute()) throw new Exception("Execute INSERT Shipment header failed: ".$stmt_ship_header->error);
            $current_shipment_id = $conn->insert_id;
            $stmt_ship_header->close();

            // 2. Thêm shipment_items
            $stmt_ship_item = $conn->prepare("INSERT INTO shipment_items (shipment_id, product_id, quantity_shipped, location_id, lot_number) VALUES (?, ?, ?, ?, ?)");
            if(!$stmt_ship_item) throw new Exception("Prepare INSERT Shipment item failed: ".$conn->error);

            // 3. Cập nhật inventory (TRỪ số lượng) và stock_movements
            $stmt_inv_deduct = $conn->prepare("UPDATE inventory SET quantity_on_hand = quantity_on_hand - ?
                                               WHERE product_id = ? AND warehouse_id = ?
                                               AND (location_id = ? OR (? IS NULL AND location_id IS NULL))
                                               AND (lot_number = ? OR (? IS NULL AND lot_number IS NULL))");
            if(!$stmt_inv_deduct) throw new Exception("Prepare DEDUCT Inventory failed: ".$conn->error);

            $stmt_stock_move_ship = $conn->prepare("INSERT INTO stock_movements (product_id, warehouse_id, from_location_id, quantity_changed, movement_type, reference_document_type, reference_document_id, user_id, notes)
                                                   VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
             if(!$stmt_stock_move_ship) throw new Exception("Prepare INSERT Stock Movement (Ship) failed: ".$conn->error);


            for ($i = 0; $i < count($product_ids_post_ship); $i++) {
                $pid_s = (int)$product_ids_post_ship[$i];
                $qty_s = (int)$quantities_shipped_post[$i];
                $loc_id_s_from = isset($location_ids_from_post[$i]) && !empty($location_ids_from_post[$i]) ? (int)$location_ids_from_post[$i] : null;
                $lot_s_from = isset($lot_numbers_from_post[$i]) && !empty($lot_numbers_from_post[$i]) ? trim($lot_numbers_from_post[$i]) : null;

                // Thêm vào Shipment items
                $stmt_ship_item->bind_param("iiiis", $current_shipment_id, $pid_s, $qty_s, $loc_id_s_from, $lot_s_from);
                if(!$stmt_ship_item->execute()) throw new Exception("Execute INSERT Shipment item for product ID $pid_s failed: ".$stmt_ship_item->error);

                // Trừ tồn kho
                $stmt_inv_deduct->bind_param("iiisiss", $qty_s, $pid_s, $warehouse_id_post_ship, $loc_id_s_from, $loc_id_s_from, $lot_s_from, $lot_s_from);
                if(!$stmt_inv_deduct->execute()) throw new Exception("Execute DEDUCT Inventory for product ID $pid_s failed: ".$stmt_inv_deduct->error);
                if($stmt_inv_deduct->affected_rows == 0) throw new Exception("Không tìm thấy bản ghi tồn kho để trừ cho sản phẩm ID $pid_s (lô: $lot_s_from, vị trí: $loc_id_s_from). Số lượng có thể đã thay đổi.");


                // Ghi stock movement
                $movement_type_ship = 'SalesShipment';
                $ref_doc_type_ship = 'Shipment';
                $movement_notes_ship = "Xuất hàng theo Phiếu Xuất #".$shipment_number_post . ($so_id_post_ship ? " (SO #".$conn->query("SELECT so_number FROM sales_orders WHERE so_id=$so_id_post_ship")->fetch_assoc()['so_number'].")" : "");
                $qty_changed_for_movement = -$qty_s; // Số âm
                $stmt_stock_move_ship->bind_param("iiiisssis", $pid_s, $warehouse_id_post_ship, $loc_id_s_from, $qty_changed_for_movement, $movement_type_ship, $ref_doc_type_ship, $current_shipment_id, $user_id_session, $movement_notes_ship);
                if(!$stmt_stock_move_ship->execute()) throw new Exception("Execute INSERT Stock Movement (Ship) for product ID $pid_s failed: ".$stmt_stock_move_ship->error);


                // Nếu có SO, cập nhật quantity_shipped trong sales_order_items
                if ($so_id_post_ship) {
                    $stmt_update_so_item = $conn->prepare("UPDATE sales_order_items SET quantity_shipped = IFNULL(quantity_shipped, 0) + ? WHERE so_id = ? AND product_id = ?");
                     if(!$stmt_update_so_item) throw new Exception("Prepare UPDATE SO Item Qty failed: ".$conn->error);
                    $stmt_update_so_item->bind_param("iii", $qty_s, $so_id_post_ship, $pid_s);
                    if(!$stmt_update_so_item->execute()) throw new Exception("Execute UPDATE SO Item Qty for product ID $pid_s failed: ".$stmt_update_so_item->error);
                    $stmt_update_so_item->close();
                }
            }
            $stmt_ship_item->close();
            $stmt_inv_deduct->close();
            $stmt_stock_move_ship->close();

            // 4. Cập nhật trạng thái SO (nếu có)
            if ($so_id_post_ship) {
                $sql_check_so_ship_completion = "SELECT SUM(quantity_ordered) as total_ordered_so, SUM(IFNULL(quantity_shipped,0)) as total_actually_shipped_so
                                                 FROM sales_order_items WHERE so_id = ?";
                $stmt_check_complete_so_ship = $conn->prepare($sql_check_so_ship_completion);
                $stmt_check_complete_so_ship->bind_param("i", $so_id_post_ship); $stmt_check_complete_so_ship->execute();
                $so_completion_data_ship = $stmt_check_complete_so_ship->get_result()->fetch_assoc();
                $stmt_check_complete_so_ship->close();

                $new_so_status_ship = 'Partially Shipped';
                if ($so_completion_data_ship && $so_completion_data_ship['total_actually_shipped_so'] >= $so_completion_data_ship['total_ordered_so']) {
                    $new_so_status_ship = 'Shipped'; // Hoặc 'Delivered' nếu có quy trình xác nhận giao hàng
                }

                $stmt_update_so_status_ship = $conn->prepare("UPDATE sales_orders SET status = ? WHERE so_id = ?");
                 if(!$stmt_update_so_status_ship) throw new Exception("Prepare UPDATE SO Status (Ship) failed: ".$conn->error);
                $stmt_update_so_status_ship->bind_param("si", $new_so_status_ship, $so_id_post_ship);
                if(!$stmt_update_so_status_ship->execute()) throw new Exception("Execute UPDATE SO Status (Ship) failed: ".$stmt_update_so_status_ship->error);
                $stmt_update_so_status_ship->close();
            }

            $conn->commit();
            $_SESSION['message'] = "Tạo Phiếu Xuất Kho thành công!";
            $_SESSION['message_type'] = "success";
            header("Location: shipment_view.php?id=" . $current_shipment_id);
            exit();

        } catch (Exception $e) {
            $conn->rollback();
            $_SESSION['message'] = "Lỗi khi tạo Phiếu Xuất Kho: " . $e->getMessage();
            $_SESSION['message_type'] = "danger";
            error_log("Shipment Form Error: ".$e->getMessage());
        }
    } else {
        $_SESSION['message'] = "Vui lòng sửa các lỗi sau: <br>" . implode("<br>", $errors_ship);
        $_SESSION['message_type'] = "danger";
    }
    // Giữ lại giá trị đã nhập
    // ...
}

if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
?>
<script>
    const productsDataShip = <?php echo json_encode($products_js_array_ship); ?>;
    const soIdFromUrlShip = <?php echo json_encode($so_id_from_url); ?>;
</script>

<div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
    <h1 class="h2"><?php echo htmlspecialchars($page_title); ?></h1>
    <a href="shipments.php" class="btn btn-outline-secondary"><i class="fas fa-arrow-left me-1"></i> DS Phiếu Xuất Kho</a>
</div>

<?php if (isset($_SESSION['message'])): ?>
<div class="alert alert-<?php echo $_SESSION['message_type'] === 'success' ? 'success' : 'danger'; ?> alert-dismissible fade show" role="alert">
    <?php echo $_SESSION['message']; unset($_SESSION['message']); unset($_SESSION['message_type']); ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
</div>
<?php endif; ?>

<form action="shipment_form.php<?php echo $so_id_from_url ? '?so_id='.$so_id_from_url : ''; ?>" method="POST">
    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
    <div class="card shadow mb-4">
        <div class="card-header py-3"><h6 class="m-0 fw-bold text-primary">Thông tin chung Phiếu Xuất Kho</h6></div>
        <div class="card-body">
            <div class="row">
                <div class="col-md-3 mb-3">
                    <label for="shipment_number" class="form-label">Số Phiếu Xuất <span class="text-danger">*</span></label>
                    <input type="text" class="form-control" id="shipment_number" name="shipment_number" value="<?php echo htmlspecialchars($shipment_number); ?>" required>
                </div>
                <div class="col-md-3 mb-3">
                    <label for="so_id_ship" class="form-label">Theo SO (Nếu có)</label>
                    <select class="form-select" id="so_id_ship" name="so_id">
                        <option value="">-- Chọn SO --</option>
                        <?php foreach($pending_sos_ship as $pso):?>
                        <option value="<?php echo $pso['so_id'];?>" data-customer="<?php echo $pso['customer_id'];?>" data-warehouse="<?php echo $pso['warehouse_id'];?>" data-address="<?php echo htmlspecialchars($pso['shipping_address'] ?? '');?>" <?php echo ($so_id_from_url == $pso['so_id'])?'selected':'';?>>
                            <?php echo htmlspecialchars($pso['so_number']);?>
                        </option>
                        <?php endforeach;?>
                    </select>
                </div>
                <div class="col-md-3 mb-3">
                    <label for="customer_id_ship_form" class="form-label">Khách hàng</label>
                    <select class="form-select" id="customer_id_ship_form" name="customer_id" <?php echo $so_id_from_url ? 'disabled' : ''; ?>>
                        <option value="">-- Chọn Khách hàng (nếu không theo SO) --</option>
                        <?php foreach($customers_ship as $c_s):?><option value="<?php echo $c_s['customer_id'];?>" data-address="<?php echo htmlspecialchars($c_s['shipping_address'] ?? '');?>" <?php echo ($customer_id_ship_form == $c_s['customer_id'])?'selected':'';?>><?php echo htmlspecialchars($c_s['customer_name']);?></option><?php endforeach;?>
                    </select>
                </div>
                 <div class="col-md-3 mb-3">
                    <label for="warehouse_id_ship_form" class="form-label">Kho xuất <span class="text-danger">*</span></label>
                    <select class="form-select" id="warehouse_id_ship_form" name="warehouse_id" required <?php echo $so_id_from_url ? 'disabled' : ''; ?>>
                        <option value="">-- Chọn kho --</option>
                        <?php foreach($warehouses_ship as $w_s):?><option value="<?php echo $w_s['warehouse_id'];?>" <?php echo ($warehouse_id_ship_form == $w_s['warehouse_id'])?'selected':'';?>><?php echo htmlspecialchars($w_s['warehouse_name']);?></option><?php endforeach;?>
                    </select>
                </div>
            </div>
            <div class="row">
                <div class="col-md-4 mb-3">
                    <label for="shipment_date_form" class="form-label">Ngày giờ xuất <span class="text-danger">*</span></label>
                    <input type="datetime-local" class="form-control" id="shipment_date_form" name="shipment_date" value="<?php echo htmlspecialchars($shipment_date_form); ?>" required>
                </div>
                <div class="col-md-8 mb-3">
                    <label for="shipping_address_ship_form" class="form-label">Địa chỉ giao hàng</label>
                    <textarea class="form-control" id="shipping_address_ship_form" name="shipping_address" rows="1"><?php echo htmlspecialchars($shipping_address_ship_form); ?></textarea>
                </div>
            </div>
             <div class="row">
                <div class="col-md-4 mb-3">
                    <label for="carrier_name_form" class="form-label">Đơn vị vận chuyển</label>
                    <input type="text" class="form-control" id="carrier_name_form" name="carrier_name" value="<?php echo htmlspecialchars($carrier_name_form); ?>">
                </div>
                <div class="col-md-4 mb-3">
                    <label for="tracking_number_form" class="form-label">Mã vận đơn</label>
                    <input type="text" class="form-control" id="tracking_number_form" name="tracking_number" value="<?php echo htmlspecialchars($tracking_number_form); ?>">
                </div>
                 <div class="col-md-4 mb-3">
                    <label for="notes_ship_form" class="form-label">Ghi chú</label>
                    <textarea class="form-control" id="notes_ship_form" name="notes" rows="1"><?php echo htmlspecialchars($notes_ship_form); ?></textarea>
                </div>
            </div>
        </div>
    </div>

    <div class="card shadow mb-4">
        <div class="card-header py-3 d-flex flex-row align-items-center justify-content-between">
            <h6 class="m-0 fw-bold text-primary">Chi tiết Sản phẩm Xuất</h6>
            <button type="button" class="btn btn-sm btn-info" id="add-ship-item-btn" <?php echo $so_id_from_url ? 'disabled' : ''; // Disable nếu load từ SO, chỉ cho sửa SL ?>><i class="fas fa-plus me-1"></i> Thêm Sản phẩm</button>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-bordered table-sm" id="ship-items-table">
                    <thead><tr><th>Sản phẩm (SKU) <span class="text-danger">*</span></th><th>SL Xuất <span class="text-danger">*</span></th><th>ĐVT</th><th>Vị trí lấy</th><th>Số Lô lấy</th><th>Tồn kho<br>(Vị trí/Lô)</th><th>Xóa</th></tr></thead>
                    <tbody id="ship-items-tbody">
                        <?php if (!empty($shipment_items_form)): ?>
                            <?php foreach ($shipment_items_form as $item_ship_f): ?>
                            <tr class="ship-item-row">
                                <td>
                                    <select name="product_id[]" class="form-select form-select-sm product-select-ship" required <?php echo $so_id_from_url ? 'disabled' : ''; ?>>
                                        <option value="">-- Chọn SP --</option>
                                        <?php foreach($products_js_array_ship as $p_s_f): ?>
                                        <option value="<?php echo $p_s_f['id']; ?>" data-unit="<?php echo $p_s_f['unit']; ?>" <?php echo ($item_ship_f['product_id'] == $p_s_f['id'])?'selected':'';?>>
                                            <?php echo htmlspecialchars($p_s_f['sku'] . ' - ' . $p_s_f['name']); ?>
                                        </option>
                                        <?php endforeach; ?>
                                    </select>
                                     <?php if ($so_id_from_url): // Giữ lại product_id nếu load từ SO và disable select ?>
                                        <input type="hidden" name="product_id[]" value="<?php echo $item_ship_f['product_id']; ?>">
                                    <?php endif; ?>
                                </td>
                                <td><input type="number" name="quantity_shipped[]" class="form-control form-control-sm quantity-input-ship" value="<?php echo htmlspecialchars($item_ship_f['quantity_shipped']); ?>" min="1" required></td>
                                <td class="unit-display-ship"><?php echo htmlspecialchars($item_ship_f['unit_of_measure']); ?></td>
                                <td><select name="location_id_from[]" class="form-select form-select-sm location-select-ship"><option value="">-- Chọn vị trí --</option></select></td>
                                <td><select name="lot_number_from[]" class="form-select form-select-sm lot-select-ship"><option value="">-- Chọn lô --</option></select></td>
                                <td class="stock-display-ship text-end">0</td>
                                <td>
                                    <?php if (!$so_id_from_url): // Chỉ cho xóa nếu không phải load từ SO ?>
                                    <button type="button" class="btn btn-danger btn-sm remove-ship-item-btn"><i class="fas fa-trash"></i></button>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="mt-3 mb-3">
        <button type="submit" class="btn btn-primary"><i class="fas fa-save me-1"></i> Lưu Phiếu Xuất Kho</button>
    </div>
</form>

<script>
// JavaScript để thêm/xóa dòng, và QUAN TRỌNG: load động các lô/vị trí có tồn kho của sản phẩm đã chọn trong kho đã chọn.
// Đây là phần phức tạp, cần AJAX để query bảng inventory.
document.addEventListener('DOMContentLoaded', function() {
    const tbodyShip = document.getElementById('ship-items-tbody');
    const addBtnShip = document.getElementById('add-ship-item-btn');
    const soSelectShip = document.getElementById('so_id_ship');
    const customerSelectShip = document.getElementById('customer_id_ship_form');
    const warehouseSelectShip = document.getElementById('warehouse_id_ship_form');
    const shippingAddressShip = document.getElementById('shipping_address_ship_form');

    // Tự động chọn Khách hàng, Kho, Địa chỉ nếu chọn SO
    if(soSelectShip){
        soSelectShip.addEventListener('change', function(){
            const selectedSOOption = this.options[this.selectedIndex];
            if(selectedSOOption && selectedSOOption.value){
                customerSelectShip.value = selectedSOOption.dataset.customer;
                customerSelectShip.disabled = true;
                warehouseSelectShip.value = selectedSOOption.dataset.warehouse;
                warehouseSelectShip.disabled = true;
                shippingAddressShip.value = selectedSOOption.dataset.address;
                // Tải lại trang với so_id để load item
                 if (this.value) {
                    window.location.href = `shipment_form.php?so_id=${this.value}`;
                }
            } else {
                customerSelectShip.value = ''; customerSelectShip.disabled = false;
                warehouseSelectShip.value = ''; warehouseSelectShip.disabled = false;
                shippingAddressShip.value = '';
                tbodyShip.innerHTML = ''; // Xóa item
                addBtnShip.disabled = false;
            }
        });
        // Kích hoạt change nếu có SO được chọn sẵn
        if(soSelectShip.value) soSelectShip.dispatchEvent(new Event('change'));
    }
     // Tự động điền địa chỉ khi chọn khách hàng (nếu không theo SO)
    if(customerSelectShip && !soSelectShip.value){
        customerSelectShip.addEventListener('change', function(){
            const selectedCustOption = this.options[this.selectedIndex];
            if(selectedCustOption && selectedCustOption.dataset.address){
                shippingAddressShip.value = selectedCustOption.dataset.address;
            } else {
                 shippingAddressShip.value = '';
            }
        });
    }


    function addRowShip(itemData = null) {
        const newRow = document.createElement('tr');
        newRow.classList.add('ship-item-row');
        // HTML của dòng mới (tương tự GRN nhưng có select cho location_id_from và lot_number_from)
        // ... (điền HTML cho dòng sản phẩm, bao gồm select cho vị trí và lô)
        newRow.innerHTML = `
            <td>
                <select name="product_id[]" class="form-select form-select-sm product-select-ship" required>
                    <option value="">-- Chọn SP --</option>
                    ${productsDataShip.map(p => `<option value="${p.id}" data-unit="${p.unit}">${p.sku} - ${p.name}</option>`).join('')}
                </select>
            </td>
            <td><input type="number" name="quantity_shipped[]" class="form-control form-control-sm quantity-input-ship" value="${itemData ? itemData.quantity_shipped : 1}" min="1" required></td>
            <td class="unit-display-ship">${itemData ? itemData.unit_of_measure : ''}</td>
            <td><select name="location_id_from[]" class="form-select form-select-sm location-select-ship"><option value="">-- Vị trí --</option></select></td>
            <td><select name="lot_number_from[]" class="form-select form-select-sm lot-select-ship"><option value="">-- Số lô --</option></select></td>
            <td class="stock-display-ship text-end">0</td>
            <td><button type="button" class="btn btn-danger btn-sm remove-ship-item-btn"><i class="fas fa-trash"></i></button></td>
        `;
        tbodyShip.appendChild(newRow);

        if(itemData && itemData.product_id){ // Nếu là edit hoặc load từ SO
            const productSelect = newRow.querySelector('.product-select-ship');
            productSelect.value = itemData.product_id;
            productSelect.dispatchEvent(new Event('change')); // Trigger để điền unit và load lô/vị trí
            if(soIdFromUrlShip) productSelect.disabled = true; // Disable nếu load từ SO

            // Cần logic để set giá trị cho location_id_from và lot_number_from nếu itemData có
        }
        attachRowEventListenersShip(newRow);
    }

    function attachRowEventListenersShip(row) {
        const productSelect = row.querySelector('.product-select-ship');
        const unitDisplay = row.querySelector('.unit-display-ship');
        const locationSelect = row.querySelector('.location-select-ship');
        const lotSelect = row.querySelector('.lot-select-ship');
        const stockDisplay = row.querySelector('.stock-display-ship');
        const quantityInput = row.querySelector('.quantity-input-ship');

        productSelect.addEventListener('change', function() {
            const selectedOption = this.options[this.selectedIndex];
            unitDisplay.textContent = (selectedOption && selectedOption.value) ? selectedOption.dataset.unit : '';
            // Khi sản phẩm thay đổi, load lại các vị trí/lô có tồn kho cho sản phẩm này
            loadInventoryDetailsForRow(row);
        });

        // Khi vị trí hoặc lô thay đổi, cập nhật số lượng tồn kho hiển thị
        locationSelect.addEventListener('change', () => updateStockDisplayForRow(row));
        lotSelect.addEventListener('change', () => updateStockDisplayForRow(row));

        row.querySelector('.remove-ship-item-btn').addEventListener('click', function() { row.remove(); });
    }

    // Hàm load các lô/vị trí có tồn kho cho một sản phẩm trong kho đã chọn
    function loadInventoryDetailsForRow(row) {
        const productId = row.querySelector('.product-select-ship').value;
        const warehouseId = warehouseSelectShip.value;
        const locationSelect = row.querySelector('.location-select-ship');
        const lotSelect = row.querySelector('.lot-select-ship');
        const stockDisplay = row.querySelector('.stock-display-ship');

        locationSelect.innerHTML = '<option value="">-- Đang tải VTrí --</option>';
        lotSelect.innerHTML = '<option value="">-- Đang tải Lô --</option>';
        stockDisplay.textContent = '0';

        if (productId && warehouseId) {
            // Cần tạo file ajax_get_inventory_details.php
            fetch(`ajax_get_inventory_details.php?product_id=${productId}&warehouse_id=${warehouseId}`)
                .then(response => response.json())
                .then(data => {
                    locationSelect.innerHTML = '<option value="">-- Chọn vị trí --</option>';
                    lotSelect.innerHTML = '<option value="">-- Chọn lô --</option>';
                    if (data.success && data.details.length > 0) {
                        const uniqueLocations = [...new Set(data.details.map(item => item.location_id))];
                        const uniqueLots = [...new Set(data.details.map(item => item.lot_number))];

                        uniqueLocations.forEach(locId => {
                            if(locId === null) return; // Bỏ qua nếu location_id là null
                            const locDetail = data.details.find(d => d.location_id == locId);
                            const option = document.createElement('option');
                            option.value = locId;
                            option.textContent = locDetail.location_code + (locDetail.location_description ? ` (${locDetail.location_description})` : '');
                            locationSelect.appendChild(option);
                        });
                        uniqueLots.forEach(lotNum => {
                            if(lotNum === null) return; // Bỏ qua nếu lot_number là null
                            const option = document.createElement('option');
                            option.value = lotNum;
                            option.textContent = lotNum;
                            lotSelect.appendChild(option);
                        });
                        // Lưu trữ data.details vào row để dùng cho updateStockDisplayForRow
                        row.dataset.inventoryDetails = JSON.stringify(data.details);
                    } else if (data.success && data.details.length === 0){
                         stockDisplay.textContent = '0 (Hết hàng)';
                    }
                     else { /* No inventory or error */ }
                })
                .catch(error => { console.error('Error fetching inventory details:', error);});
        }
    }

    // Hàm cập nhật số lượng tồn kho hiển thị dựa trên vị trí/lô đã chọn
    function updateStockDisplayForRow(row) {
        const locationId = row.querySelector('.location-select-ship').value;
        const lotNumber = row.querySelector('.lot-select-ship').value;
        const stockDisplay = row.querySelector('.stock-display-ship');
        const inventoryDetails = JSON.parse(row.dataset.inventoryDetails || '[]');
        let currentStock = 0;

        const filteredDetail = inventoryDetails.find(detail =>
            (locationId === "" || detail.location_id == locationId || (locationId !== "" && detail.location_id === null && !inventoryDetails.some(d => d.location_id == locationId))) && // Logic này cần xem lại cho trường hợp null
            (lotNumber === "" || detail.lot_number == lotNumber || (lotNumber !== "" && detail.lot_number === null && !inventoryDetails.some(d => d.lot_number == lotNumber)))
        );

        if (filteredDetail) {
            currentStock = filteredDetail.quantity_on_hand;
        }
        stockDisplay.textContent = currentStock;
        row.querySelector('.quantity-input-ship').max = currentStock; // Set max cho input số lượng
    }

    if(addBtnShip) addBtnShip.addEventListener('click', () => addRowShip());

    document.querySelectorAll('#ship-items-tbody tr').forEach(row => {
        attachRowEventListenersShip(row);
        // Kích hoạt load unit và inventory details cho các dòng đã có
        const selectedProdId = row.querySelector('.product-select-ship').value;
        if(selectedProdId) row.querySelector('.product-select-ship').dispatchEvent(new Event('change'));
    });
});
</script>
<?php
$conn->close();
require_once 'includes/footer.php';
?>