<?php
// goods_received_form.php

// 1. BẮT ĐẦU SESSION
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// 2. INCLUDE FILE KẾT NỐI CSDL
require_once '../db_connect.php';

// 3. XỬ LÝ FORM SUBMIT (POST)
$form_processed_successfully_grn = false;
$errors_grn_form = []; // Mảng lỗi validation cho form
// Khởi tạo các biến form với giá trị mặc định hoặc từ GET (nếu có po_id)
$page_title = "Tạo Phiếu Nhập Kho (GRN)";
$po_id_from_url = isset($_GET['po_id']) ? (int)$_GET['po_id'] : null;

$grn_number = 'GRN-' . date("YmdHis");
$supplier_id_grn_form = null;
$warehouse_id_grn_form = null;
$received_date_grn_form = date("Y-m-d\TH:i");
$notes_grn_form = '';
$grn_items_for_form = []; // Dùng để hiển thị lại form nếu có lỗi hoặc load từ PO

// Lấy danh sách PO (chưa hoàn thành), NCC, Kho, Sản phẩm (chỉ cần 1 lần)
$pending_pos = []; $sql_ppo = "SELECT po_id, po_number, supplier_id, warehouse_id FROM purchase_orders WHERE status IN ('Approved', 'Partially Received') ORDER BY po_number"; if($res_ppo=$conn->query($sql_ppo)) while($r=$res_ppo->fetch_assoc()) $pending_pos[]=$r;
$suppliers_grn = []; $sql_s_grn = "SELECT supplier_id, supplier_name FROM suppliers ORDER BY supplier_name"; if($res_s_grn=$conn->query($sql_s_grn)) while($r=$res_s_grn->fetch_assoc()) $suppliers_grn[]=$r;
$warehouses_grn = []; $sql_w_grn = "SELECT warehouse_id, warehouse_name FROM warehouses ORDER BY warehouse_name"; if($res_w_grn=$conn->query($sql_w_grn)) while($r=$res_w_grn->fetch_assoc()) $warehouses_grn[]=$r;
$products_js_array_grn = []; $sql_p_grn = "SELECT product_id, sku, product_name, purchase_price, unit_of_measure FROM products ORDER BY product_name"; if($res_p_grn=$conn->query($sql_p_grn)) while($r=$res_p_grn->fetch_assoc()) $products_js_array_grn[] = ['id'=>$r['product_id'], 'sku'=>$r['sku'], 'name'=>$r['product_name'], 'price'=>$r['purchase_price'], 'unit'=>$r['unit_of_measure']];


// Xử lý submit form
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    if (!isset($_POST['csrf_token']) || !isset($_SESSION['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $errors_grn_form[] = 'Lỗi bảo mật CSRF hoặc phiên làm việc đã hết hạn.';
    } else {
        $grn_number_post = trim($_POST['grn_number']);
        $po_id_post = !empty($_POST['po_id']) ? (int)$_POST['po_id'] : null;
        $supplier_id_post_val = !empty($_POST['supplier_id']) ? (int)$_POST['supplier_id'] : null; // Giá trị từ form
        $warehouse_id_post = (int)$_POST['warehouse_id'];
        $received_date_post = $_POST['received_date'];
        $notes_post = trim($_POST['notes']);
        $user_id_session = $_SESSION['user_id'];

        $product_ids_grn_post = $_POST['product_id'] ?? [];
        $quantities_received_grn_post = $_POST['quantity_received'] ?? [];
        $unit_prices_grn_post = $_POST['unit_price'] ?? [];
        $lot_numbers_grn_post = $_POST['lot_number'] ?? [];
        $expiry_dates_grn_post = $_POST['expiry_date'] ?? [];
        $location_ids_grn_post = $_POST['location_id'] ?? [];

        if (empty($grn_number_post)) $errors_grn_form[] = "Số GRN không được để trống.";
        // Nếu có PO, supplier_id sẽ được lấy từ PO. Nếu không có PO, supplier_id từ form là bắt buộc.
        if (!$po_id_post && empty($supplier_id_post_val)) $errors_grn_form[] = "Vui lòng chọn Nhà cung cấp (nếu không nhập theo PO).";
        if (empty($warehouse_id_post)) $errors_grn_form[] = "Vui lòng chọn kho nhận hàng.";
        if (empty($received_date_post)) $errors_grn_form[] = "Ngày nhận hàng không được trống.";
        if (empty($product_ids_grn_post)) $errors_grn_form[] = "Vui lòng thêm ít nhất một sản phẩm.";

        // Validate GRN number uniqueness
        $stmt_check_grn_num = $conn->prepare("SELECT grn_id FROM goods_received_notes WHERE grn_number = ?");
        if($stmt_check_grn_num){
            $stmt_check_grn_num->bind_param("s", $grn_number_post); $stmt_check_grn_num->execute();
            if($stmt_check_grn_num->get_result()->num_rows > 0) $errors_grn_form[] = "Số GRN đã tồn tại.";
            $stmt_check_grn_num->close();
        } else { $errors_grn_form[] = "Lỗi prepare kiểm tra số GRN."; }


        foreach ($quantities_received_grn_post as $key => $qty_rec) {
            if (!isset($product_ids_grn_post[$key]) || empty($product_ids_grn_post[$key]) || (int)$qty_rec <= 0 || !isset($unit_prices_grn_post[$key]) || (float)str_replace(',', '', $unit_prices_grn_post[$key]) < 0) {
                $errors_grn_form[] = "Dữ liệu sản phẩm dòng " . ($key + 1) . " không hợp lệ (SP, SL nhận > 0, Đơn giá >= 0).";
                break;
            }
        }

        if (empty($errors_grn_form)) {
            $conn->begin_transaction();
            try {
                // Xác định supplier_id cuối cùng để lưu
                $actual_supplier_id_to_save = $supplier_id_post_val; // Mặc định lấy từ form
                if($po_id_post){ // Nếu có PO, ưu tiên lấy supplier_id từ PO
                    $stmt_get_po_supp_post = $conn->prepare("SELECT supplier_id FROM purchase_orders WHERE po_id=?");
                    if($stmt_get_po_supp_post){
                        $stmt_get_po_supp_post->bind_param("i", $po_id_post);
                        $stmt_get_po_supp_post->execute();
                        $po_supp_res_post = $stmt_get_po_supp_post->get_result()->fetch_assoc();
                        if($po_supp_res_post && !empty($po_supp_res_post['supplier_id'])) {
                            $actual_supplier_id_to_save = $po_supp_res_post['supplier_id'];
                        } elseif (!$po_supp_res_post) { // Không tìm thấy PO
                             throw new Exception("PO ID không hợp lệ.");
                        }
                        // Nếu PO có supplier_id là NULL thì vẫn dùng $supplier_id_post_val (hiếm khi xảy ra nếu thiết kế tốt)
                        $stmt_get_po_supp_post->close();
                    } else { throw new Exception("Lỗi prepare lấy NCC từ PO."); }
                }
                if(empty($actual_supplier_id_to_save)) throw new Exception("Không xác định được nhà cung cấp.");


                $stmt_grn_header = $conn->prepare("INSERT INTO goods_received_notes (grn_number, po_id, supplier_id, warehouse_id, received_date, notes, received_by_user_id) VALUES (?, ?, ?, ?, ?, ?, ?)");
                if(!$stmt_grn_header) throw new Exception("Prepare INSERT GRN header failed: ".$conn->error);
                $stmt_grn_header->bind_param("siiissi", $grn_number_post, $po_id_post, $actual_supplier_id_to_save, $warehouse_id_post, $received_date_post, $notes_post, $user_id_session);
                if(!$stmt_grn_header->execute()) throw new Exception("Execute INSERT GRN header failed: ".$stmt_grn_header->error);
                $current_grn_id = $conn->insert_id;
                $stmt_grn_header->close();

                // ... (Code xử lý GRN items, inventory, stock_movements, PO status như cũ) ...
                // (Đảm bảo các prepare statement được kiểm tra và đóng đúng cách)
                // 2. Thêm goods_received_note_items
                $stmt_grn_item = $conn->prepare("INSERT INTO goods_received_note_items (grn_id, product_id, quantity_received, unit_price, location_id, lot_number, expiry_date) VALUES (?, ?, ?, ?, ?, ?, ?)");
                if(!$stmt_grn_item) throw new Exception("Prepare INSERT GRN item failed: ".$conn->error);

                // 3. Cập nhật inventory và stock_movements
                $stmt_inv_update = $conn->prepare("INSERT INTO inventory (product_id, warehouse_id, location_id, quantity_on_hand, lot_number, expiry_date)
                                                VALUES (?, ?, ?, ?, ?, ?)
                                                ON DUPLICATE KEY UPDATE quantity_on_hand = quantity_on_hand + VALUES(quantity_on_hand)");
                if(!$stmt_inv_update) throw new Exception("Prepare UPDATE Inventory failed: ".$conn->error);

                $stmt_stock_move = $conn->prepare("INSERT INTO stock_movements (product_id, warehouse_id, to_location_id, quantity_changed, movement_type, reference_document_type, reference_document_id, user_id, notes)
                                                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
                if(!$stmt_stock_move) throw new Exception("Prepare INSERT Stock Movement failed: ".$conn->error);

                for ($i = 0; $i < count($product_ids_grn_post); $i++) {
                    $pid_grn = (int)$product_ids_grn_post[$i];
                    $qty_rec_grn = (int)$quantities_received_grn_post[$i];
                    $price_u_grn = (float)str_replace(',', '', $unit_prices_grn_post[$i]);
                    $lot_grn = !empty($lot_numbers_grn_post[$i]) ? trim($lot_numbers_grn_post[$i]) : null;
                    $exp_grn = !empty($expiry_dates_grn_post[$i]) ? $expiry_dates_grn_post[$i] : null;
                    $loc_id_grn = !empty($location_ids_grn_post[$i]) ? (int)$location_ids_grn_post[$i] : null;

                    $stmt_grn_item->bind_param("iiidiss", $current_grn_id, $pid_grn, $qty_rec_grn, $price_u_grn, $loc_id_grn, $lot_grn, $exp_grn);
                    if(!$stmt_grn_item->execute()) throw new Exception("Execute INSERT GRN item for P:$pid_grn failed: ".$stmt_grn_item->error);

                    $stmt_inv_update->bind_param("iiiiss", $pid_grn, $warehouse_id_post, $loc_id_grn, $qty_rec_grn, $lot_grn, $exp_grn);
                    if(!$stmt_inv_update->execute()) throw new Exception("Execute UPDATE Inventory for P:$pid_grn failed: ".$stmt_inv_update->error);

                    $movement_type = 'PurchaseReceive';
                    $ref_doc_type = 'GRN';
                    $po_number_for_notes = '';
                    if($po_id_post){
                        $stmt_get_po_num = $conn->prepare("SELECT po_number FROM purchase_orders WHERE po_id=?");
                        if($stmt_get_po_num){
                             $stmt_get_po_num->bind_param("i", $po_id_post); $stmt_get_po_num->execute();
                             $res_po_num = $stmt_get_po_num->get_result()->fetch_assoc();
                             if($res_po_num) $po_number_for_notes = $res_po_num['po_number'];
                             $stmt_get_po_num->close();
                        }
                    }
                    $movement_notes = "Nhập hàng theo GRN #".$grn_number_post . ($po_id_post ? " (PO #".$po_number_for_notes.")" : "");
                    $stmt_stock_move->bind_param("iiiisssis", $pid_grn, $warehouse_id_post, $loc_id_grn, $qty_rec_grn, $movement_type, $ref_doc_type, $current_grn_id, $user_id_session, $movement_notes);
                    if(!$stmt_stock_move->execute()) throw new Exception("Execute INSERT Stock Movement for P:$pid_grn failed: ".$stmt_stock_move->error);

                    if ($po_id_post) {
                        $stmt_update_po_item = $conn->prepare("UPDATE purchase_order_items SET quantity_received = IFNULL(quantity_received, 0) + ? WHERE po_id = ? AND product_id = ?");
                        if(!$stmt_update_po_item) throw new Exception("Prepare UPDATE PO Item Qty failed: ".$conn->error);
                        $stmt_update_po_item->bind_param("iii", $qty_rec_grn, $po_id_post, $pid_grn);
                        if(!$stmt_update_po_item->execute()) throw new Exception("Execute UPDATE PO Item Qty for P:$pid_grn failed: ".$stmt_update_po_item->error);
                        $stmt_update_po_item->close();
                    }
                }
                $stmt_grn_item->close();
                $stmt_inv_update->close();
                $stmt_stock_move->close();

                if ($po_id_post) {
                    $sql_check_po_completion = "SELECT SUM(quantity_ordered) as total_ordered, SUM(IFNULL(quantity_received,0)) as total_actually_received FROM purchase_order_items WHERE po_id = ?";
                    $stmt_check_complete = $conn->prepare($sql_check_po_completion);
                    if($stmt_check_complete){
                        $stmt_check_complete->bind_param("i", $po_id_post); $stmt_check_complete->execute();
                        $po_completion_data = $stmt_check_complete->get_result()->fetch_assoc();
                        $stmt_check_complete->close();

                        if ($po_completion_data) {
                            $new_po_status = ($po_completion_data['total_actually_received'] >= $po_completion_data['total_ordered']) ? 'Received' : 'Partially Received';
                            $stmt_update_po_status = $conn->prepare("UPDATE purchase_orders SET status = ? WHERE po_id = ?");
                            if($stmt_update_po_status){
                                $stmt_update_po_status->bind_param("si", $new_po_status, $po_id_post);
                                if(!$stmt_update_po_status->execute()) throw new Exception("Execute UPDATE PO Status failed: ".$stmt_update_po_status->error);
                                $stmt_update_po_status->close();
                            } else { throw new Exception("Prepare UPDATE PO Status failed: ".$conn->error); }
                        }
                    } else { throw new Exception("Prepare check PO completion failed: ".$conn->error); }
                }


                $conn->commit();
                $_SESSION['message'] = "Tạo Phiếu Nhập Kho thành công! Số phiếu: " . htmlspecialchars($grn_number_post);
                $_SESSION['message_type'] = "success";
                $form_processed_successfully_grn = true;

            } catch (Exception $e) {
                $conn->rollback();
                $_SESSION['message'] = "Lỗi khi tạo GRN: " . $e->getMessage();
                $_SESSION['message_type'] = "danger";
                error_log("GRN Form Error: ".$e->getMessage());
            }
        }
    }
    // Sau khi xử lý POST, gán lại các biến để form hiển thị đúng
    $grn_number = $grn_number_post ?? $grn_number;
    $po_id_from_url = $po_id_post ?? $po_id_from_url; // Cập nhật lại po_id_from_url nếu POST thành công hoặc có lỗi
    $supplier_id_grn_form = $supplier_id_post_val ?? $supplier_id_grn_form;
    $warehouse_id_grn_form = $warehouse_id_post ?? $warehouse_id_grn_form;
    $received_date_grn_form = $received_date_post ?? $received_date_grn_form;
    $notes_grn_form = $notes_post ?? $notes_grn_form;
    // Rebuild $grn_items_for_form từ POST data nếu có lỗi để hiển thị lại
    if(!empty($product_ids_grn_post) && !$form_processed_successfully_grn){
        $grn_items_for_form = []; // Reset
        for ($i=0; $i < count($product_ids_grn_post); $i++) {
            $prod_info_grn = null;
            foreach($products_js_array_grn as $p_find) if($p_find['id'] == $product_ids_grn_post[$i]) $prod_info_grn = $p_find;
            $grn_items_for_form[] = [
                'product_id' => $product_ids_grn_post[$i],
                'sku' => $prod_info_grn['sku'] ?? 'N/A',
                'product_name' => $prod_info_grn['name'] ?? 'N/A',
                'unit_of_measure' => $prod_info_grn['unit'] ?? 'N/A',
                'quantity_received' => $quantities_received_grn_post[$i],
                'unit_price' => str_replace(',', '', $unit_prices_grn_post[$i]),
                'lot_number' => $lot_numbers_grn_post[$i] ?? '',
                'expiry_date' => $expiry_dates_grn_post[$i] ?? '',
                'location_id' => $location_ids_grn_post[$i] ?? null
            ];
        }
    }
}


// 4. CHUYỂN HƯỚNG NẾU XỬ LÝ FORM THÀNH CÔNG
if ($form_processed_successfully_grn && isset($current_grn_id)) {
    unset($_SESSION['csrf_token']);
    header("Location: goods_received_view.php?id=" . $current_grn_id);
    exit();
} elseif ($form_processed_successfully_grn) { // Trường hợp không có $current_grn_id (lỗi logic)
    unset($_SESSION['csrf_token']);
    header("Location: goods_received.php"); // Redirect về danh sách chung
    exit();
}

// 5. SAU KHI LOGIC VÀ CHUYỂN HƯỚNG (NẾU CÓ) ĐÃ XONG, MỚI BẮT ĐẦU OUTPUT HTML
// Đặt $page_title cho header.php sử dụng
// $page_title đã được đặt ở đầu file

require_once 'includes/header.php';

// 6. LẤY DỮ LIỆU CHO FORM (NẾU LÀ GET REQUEST VỚI PO_ID, HOẶC POST CÓ LỖI THÌ BIẾN ĐÃ ĐƯỢC GÁN Ở TRÊN)
if ($_SERVER["REQUEST_METHOD"] !== "POST" && $po_id_from_url && empty($grn_items_for_form)) { // Chỉ load từ PO nếu là GET và chưa có item (chưa POST lỗi)
    $stmt_po_info_get = $conn->prepare("SELECT po_number, supplier_id, warehouse_id FROM purchase_orders WHERE po_id = ?");
    if($stmt_po_info_get){
        $stmt_po_info_get->bind_param("i", $po_id_from_url);
        $stmt_po_info_get->execute();
        $res_po_info_get = $stmt_po_info_get->get_result();
        if($po_info_data_get = $res_po_info_get->fetch_assoc()){
            $supplier_id_grn_form = $po_info_data_get['supplier_id'];
            $warehouse_id_grn_form = $po_info_data_get['warehouse_id'];

            $sql_po_items_rem_get = "SELECT poi.product_id, p.sku, p.product_name, p.unit_of_measure,
                                     (poi.quantity_ordered - IFNULL(poi.quantity_received, 0)) AS quantity_to_receive,
                                     poi.unit_price
                                  FROM purchase_order_items poi
                                  JOIN products p ON poi.product_id = p.product_id
                                  WHERE poi.po_id = ? AND (poi.quantity_ordered - IFNULL(poi.quantity_received, 0)) > 0";
            $stmt_po_items_get = $conn->prepare($sql_po_items_rem_get);
            if($stmt_po_items_get){
                $stmt_po_items_get->bind_param("i", $po_id_from_url);
                $stmt_po_items_get->execute();
                $res_items_get = $stmt_po_items_get->get_result();
                $grn_items_for_form = []; // Reset
                while($item_get = $res_items_get->fetch_assoc()){
                    $grn_items_for_form[] = [ // Gán vào biến sẽ dùng để render form
                        'product_id' => $item_get['product_id'],
                        'sku' => $item_get['sku'],
                        'product_name' => $item_get['product_name'],
                        'unit_of_measure' => $item_get['unit_of_measure'],
                        'quantity_received' => $item_get['quantity_to_receive'],
                        'unit_price' => $item_get['unit_price'],
                        'lot_number' => '', 'expiry_date' => '', 'location_id' => null
                    ];
                }
                $stmt_po_items_get->close();
            } else { $errors_grn_form[] = "Lỗi prepare lấy item PO (GET)."; }
        } else {
             $_SESSION['message'] = "Không tìm thấy PO ID: ".$po_id_from_url." hoặc PO không hợp lệ để nhập hàng.";
             $_SESSION['message_type'] = "warning";
             // Không redirect ở đây
        }
        $stmt_po_info_get->close();
    } else { $errors_grn_form[] = "Lỗi prepare lấy thông tin PO (GET)."; }
}


// Tạo CSRF token MỚI nếu chưa có
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
?>
<script>
    // Truyền dữ liệu PHP sang JavaScript (đã có ở đầu file)
    const productsDataGRN = <?php echo json_encode($products_js_array_grn); ?>;
    const poIdFromUrlGRN = <?php echo json_encode($po_id_from_url); // Biến này dùng để kiểm tra trong JS ?>;
</script>

<div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
    <h1 class="h2"><?php echo htmlspecialchars($page_title); ?></h1>
    <a href="goods_received.php" class="btn btn-outline-secondary"><i class="fas fa-arrow-left me-1"></i> DS Phiếu Nhập Kho</a>
</div>

<?php
if (isset($_SESSION['message']) && isset($_SESSION['message_type'])) {
    echo '<div class="alert alert-' . ($_SESSION['message_type'] === 'success' ? 'success' : 'danger') . ' alert-dismissible fade show" role="alert">';
    echo $_SESSION['message'];
    echo '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>';
    echo '</div>';
    unset($_SESSION['message']);
    unset($_SESSION['message_type']);
}
if (!empty($errors_grn_form) && $_SERVER["REQUEST_METHOD"] == "POST") { // Chỉ hiển thị nếu là POST và có lỗi
    echo '<div class="alert alert-danger"><strong>Vui lòng sửa các lỗi sau:</strong><ul>';
    foreach ($errors_grn_form as $error_item_grn) {
        echo '<li>' . htmlspecialchars($error_item_grn) . '</li>';
    }
    echo '</ul></div>';
}
?>

<form action="goods_received_form.php<?php echo $po_id_from_url ? '?po_id='.$po_id_from_url : ''; ?>" method="POST">
    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
    <div class="card shadow mb-4">
        <div class="card-header py-3"><h6 class="m-0 fw-bold text-primary">Thông tin chung Phiếu Nhập Kho</h6></div>
        <div class="card-body">
            <div class="row">
                <div class="col-md-3 mb-3">
                    <label for="grn_number" class="form-label">Số GRN <span class="text-danger">*</span></label>
                    <input type="text" class="form-control" id="grn_number" name="grn_number" value="<?php echo htmlspecialchars($grn_number); ?>" required>
                </div>
                <div class="col-md-3 mb-3">
                    <label for="po_id_grn" class="form-label">Theo PO (Nếu có)</label>
                    <select class="form-select" id="po_id_grn" name="po_id">
                        <option value="">-- Chọn PO --</option>
                        <?php foreach($pending_pos as $ppo):?>
                        <option value="<?php echo $ppo['po_id'];?>" data-supplier="<?php echo $ppo['supplier_id'];?>" data-warehouse="<?php echo $ppo['warehouse_id'];?>" <?php echo ($po_id_from_url == $ppo['po_id'])?'selected':'';?>>
                            <?php echo htmlspecialchars($ppo['po_number']);?>
                        </option>
                        <?php endforeach;?>
                    </select>
                </div>
                <div class="col-md-3 mb-3">
                    <label for="supplier_id_grn_form" class="form-label">Nhà cung cấp <span class="text-danger">*</span></label>
                    <select class="form-select" id="supplier_id_grn_form" name="supplier_id" required <?php echo $po_id_from_url ? 'disabled' : ''; ?>>
                        <option value="">-- Chọn NCC --</option>
                        <?php foreach($suppliers_grn as $s_grn):?><option value="<?php echo $s_grn['supplier_id'];?>" <?php echo ($supplier_id_grn_form == $s_grn['supplier_id'])?'selected':'';?>><?php echo htmlspecialchars($s_grn['supplier_name']);?></option><?php endforeach;?>
                    </select>
                     <?php if ($po_id_from_url && $supplier_id_grn_form): // Nếu load từ PO, gửi lại supplier_id ẩn ?>
                        <input type="hidden" name="supplier_id" value="<?php echo $supplier_id_grn_form; ?>">
                    <?php endif; ?>
                </div>
                 <div class="col-md-3 mb-3">
                    <label for="warehouse_id_grn_form" class="form-label">Kho nhận <span class="text-danger">*</span></label>
                    <select class="form-select" id="warehouse_id_grn_form" name="warehouse_id" required <?php echo $po_id_from_url ? 'disabled' : ''; ?>>
                        <option value="">-- Chọn kho --</option>
                        <?php foreach($warehouses_grn as $w_grn):?><option value="<?php echo $w_grn['warehouse_id'];?>" <?php echo ($warehouse_id_grn_form == $w_grn['warehouse_id'])?'selected':'';?>><?php echo htmlspecialchars($w_grn['warehouse_name']);?></option><?php endforeach;?>
                    </select>
                    <?php if ($po_id_from_url && $warehouse_id_grn_form): // Nếu load từ PO, gửi lại warehouse_id ẩn ?>
                        <input type="hidden" name="warehouse_id" value="<?php echo $warehouse_id_grn_form; ?>">
                    <?php endif; ?>
                </div>
            </div>
            <div class="row">
                <div class="col-md-4 mb-3">
                    <label for="received_date_grn_form" class="form-label">Ngày giờ nhận <span class="text-danger">*</span></label>
                    <input type="datetime-local" class="form-control" id="received_date_grn_form" name="received_date" value="<?php echo htmlspecialchars($received_date_grn_form); ?>" required>
                </div>
                 <div class="col-md-8 mb-3">
                    <label for="notes_grn_form" class="form-label">Ghi chú</label>
                    <textarea class="form-control" id="notes_grn_form" name="notes" rows="1"><?php echo htmlspecialchars($notes_grn_form); ?></textarea>
                </div>
            </div>
        </div>
    </div>

    <div class="card shadow mb-4">
        <div class="card-header py-3 d-flex flex-row align-items-center justify-content-between">
            <h6 class="m-0 fw-bold text-primary">Chi tiết Sản phẩm Nhận</h6>
            <button type="button" class="btn btn-sm btn-info" id="add-grn-item-btn" <?php echo $po_id_from_url ? 'disabled' : ''; // Disable nếu load từ PO ?>><i class="fas fa-plus me-1"></i> Thêm Sản phẩm</button>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-bordered table-sm" id="grn-items-table">
                    <thead><tr><th>Sản phẩm (SKU) <span class="text-danger">*</span></th><th>SL Nhận <span class="text-danger">*</span></th><th>ĐVT</th><th>Đơn giá nhập <span class="text-danger">*</span></th><th>Số Lô</th><th>HSD</th><th>Vị trí cất</th><th>Xóa</th></tr></thead>
                    <tbody id="grn-items-tbody">
                        <?php if (!empty($grn_items_for_form)): ?>
                            <?php foreach ($grn_items_for_form as $item_grn_f): ?>
                            <tr class="grn-item-row" data-product-id="<?php echo htmlspecialchars($item_grn_f['product_id']); ?>">
                                <td>
                                    <select name="product_id[]" class="form-select form-select-sm product-select-grn" required <?php echo $po_id_from_url ? 'disabled' : ''; ?>>
                                        <option value="">-- Chọn SP --</option>
                                        <?php foreach($products_js_array_grn as $p_grn_f): ?>
                                        <option value="<?php echo $p_grn_f['id']; ?>" data-price="<?php echo htmlspecialchars($p_grn_f['price']); ?>" data-unit="<?php echo htmlspecialchars($p_grn_f['unit']); ?>" <?php echo ($item_grn_f['product_id'] == $p_grn_f['id'])?'selected':'';?>>
                                            <?php echo htmlspecialchars($p_grn_f['sku'] . ' - ' . $p_grn_f['name']); ?>
                                        </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <?php if ($po_id_from_url): // Giữ lại product_id nếu load từ PO và disable select ?>
                                        <input type="hidden" name="product_id[]" value="<?php echo htmlspecialchars($item_grn_f['product_id']); ?>">
                                    <?php endif; ?>
                                </td>
                                <td><input type="number" name="quantity_received[]" class="form-control form-control-sm quantity-input-grn" value="<?php echo htmlspecialchars($item_grn_f['quantity_received']); ?>" min="1" required></td>
                                <td class="unit-display-grn"><?php echo htmlspecialchars($item_grn_f['unit_of_measure']); ?></td>
                                <td><input type="text" name="unit_price[]" class="form-control form-control-sm price-input-grn" value="<?php echo number_format($item_grn_f['unit_price'], 0, '.', ''); ?>" required></td>
                                <td><input type="text" name="lot_number[]" class="form-control form-control-sm" value="<?php echo htmlspecialchars($item_grn_f['lot_number']); ?>"></td>
                                <td><input type="date" name="expiry_date[]" class="form-control form-control-sm" value="<?php echo htmlspecialchars($item_grn_f['expiry_date']); ?>"></td>
                                <td><select name="location_id[]" class="form-select form-select-sm location-select-grn"><option value="">-- Chọn vị trí --</option></select></td>
                                <td>
                                    <?php if (!$po_id_from_url): // Chỉ cho xóa nếu không phải load từ PO ?>
                                    <button type="button" class="btn btn-danger btn-sm remove-grn-item-btn"><i class="fas fa-trash"></i></button>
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
        <button type="submit" class="btn btn-primary"><i class="fas fa-save me-1"></i> Lưu Phiếu Nhập Kho</button>
    </div>
</form>

<script>
// JavaScript (giữ nguyên như trước, nhưng có một số điều chỉnh nhỏ)
document.addEventListener('DOMContentLoaded', function() {
    const tbody = document.getElementById('grn-items-tbody');
    const addBtn = document.getElementById('add-grn-item-btn');
    const poSelectGRN = document.getElementById('po_id_grn');
    const supplierSelectGRN = document.getElementById('supplier_id_grn_form');
    const warehouseSelectGRN = document.getElementById('warehouse_id_grn_form');

    // Tự động chọn NCC và Kho nếu chọn PO từ dropdown (và chưa có PO từ URL)
    if(poSelectGRN && !poIdFromUrlGRN){ // Chỉ kích hoạt nếu không có PO từ URL
        poSelectGRN.addEventListener('change', function(){
            const selectedPOOption = this.options[this.selectedIndex];
            if(selectedPOOption && selectedPOOption.value){
                supplierSelectGRN.value = selectedPOOption.dataset.supplier;
                supplierSelectGRN.disabled = true;
                warehouseSelectGRN.value = selectedPOOption.dataset.warehouse; // Cần data-warehouse cho option PO
                warehouseSelectGRN.disabled = true;
                addBtn.disabled = true; // Vô hiệu hóa nút thêm SP khi load từ PO

                // Tải lại trang với po_id để load item (hoặc dùng AJAX)
                window.location.href = `goods_received_form.php?po_id=${this.value}`;
            } else {
                supplierSelectGRN.value = ''; supplierSelectGRN.disabled = false;
                warehouseSelectGRN.value = ''; warehouseSelectGRN.disabled = false;
                tbody.innerHTML = ''; // Xóa item
                addBtn.disabled = false;
            }
        });
    }
    // Nếu đã có po_id_from_url, disable các select tương ứng
    if(poIdFromUrlGRN){
        if(supplierSelectGRN) supplierSelectGRN.disabled = true;
        if(warehouseSelectGRN) warehouseSelectGRN.disabled = true;
        if(addBtn) addBtn.disabled = true;
    }


    function addRowGRN(itemData = null) {
        const newRow = document.createElement('tr');
        newRow.classList.add('grn-item-row');
        newRow.dataset.productId = itemData ? itemData.product_id : '';
        newRow.innerHTML = `
            <td>
                <select name="product_id[]" class="form-select form-select-sm product-select-grn" required ${poIdFromUrlGRN ? 'disabled' : ''}>
                    <option value="">-- Chọn SP --</option>
                    ${productsDataGRN.map(p => `<option value="${p.id}" data-price="${p.price}" data-unit="${p.unit}">${p.sku} - ${p.name}</option>`).join('')}
                </select>
                ${poIdFromUrlGRN && itemData ? `<input type="hidden" name="product_id[]" value="${itemData.product_id}">` : ''}
            </td>
            <td><input type="number" name="quantity_received[]" class="form-control form-control-sm quantity-input-grn" value="${itemData ? itemData.quantity_received : 1}" min="1" required></td>
            <td class="unit-display-grn">${itemData ? itemData.unit_of_measure : ''}</td>
            <td><input type="text" name="unit_price[]" class="form-control form-control-sm price-input-grn" value="${itemData ? parseFloat(itemData.unit_price).toFixed(0).replace(/\B(?=(\d{3})+(?!\d))/g, ",") : 0}" required></td>
            <td><input type="text" name="lot_number[]" class="form-control form-control-sm" value="${itemData ? itemData.lot_number : ''}"></td>
            <td><input type="date" name="expiry_date[]" class="form-control form-control-sm" value="${itemData ? itemData.expiry_date : ''}"></td>
            <td><select name="location_id[]" class="form-select form-select-sm location-select-grn"><option value="">-- Chọn vị trí --</option></select></td>
            <td>
                ${!poIdFromUrlGRN ? '<button type="button" class="btn btn-danger btn-sm remove-grn-item-btn"><i class="fas fa-trash"></i></button>' : ''}
            </td>
        `;
        tbody.appendChild(newRow);
        const productSelectCurrent = newRow.querySelector('.product-select-grn');
        if(itemData && itemData.product_id){
            productSelectCurrent.value = itemData.product_id;
            // productSelectCurrent.dispatchEvent(new Event('change')); // Kích hoạt điền giá, unit
        }
        attachRowEventListenersGRN(newRow);
        loadLocationsForRow(newRow, warehouseSelectGRN.value, itemData ? itemData.location_id : null);
    }

    function attachRowEventListenersGRN(row) {
        const productSelect = row.querySelector('.product-select-grn');
        const priceInput = row.querySelector('.price-input-grn');
        const unitDisplay = row.querySelector('.unit-display-grn');

        productSelect.addEventListener('change', function() {
            const selectedOption = this.options[this.selectedIndex];
            if (selectedOption && selectedOption.value) {
                priceInput.value = parseFloat(selectedOption.dataset.price).toFixed(0).replace(/\B(?=(\d{3})+(?!\d))/g, ",");
                unitDisplay.textContent = selectedOption.dataset.unit;
            } else {
                priceInput.value = 0;
                unitDisplay.textContent = '';
            }
        });
        priceInput.addEventListener('input', () => {
            let value = priceInput.value.replace(/,/g, '');
            if (!isNaN(value) && value.length > 0) priceInput.value = parseFloat(value).toFixed(0).replace(/\B(?=(\d{3})+(?!\d))/g, ",");
        });
        const removeBtn = row.querySelector('.remove-grn-item-btn');
        if(removeBtn) removeBtn.addEventListener('click', function() { row.remove(); });
    }

    function loadLocationsForRow(row, warehouseId, selectedLocationId = null) {
        const locationSelect = row.querySelector('.location-select-grn');
        if(!locationSelect) return; // Nếu không có select (ví dụ khi PO đã disable nút xóa)

        locationSelect.innerHTML = '<option value="">-- Đang tải... --</option>';
        if (warehouseId) {
            fetch(`ajax_get_locations.php?warehouse_id=${warehouseId}`) // File này cần tồn tại
                .then(response => response.json())
                .then(data => {
                    locationSelect.innerHTML = '<option value="">-- Chọn vị trí --</option>';
                    if (data.success && data.locations.length > 0) {
                        data.locations.forEach(loc => {
                            const option = document.createElement('option');
                            option.value = loc.location_id;
                            option.textContent = loc.location_code + (loc.description ? ` (${loc.description})` : '');
                            if (selectedLocationId && loc.location_id == selectedLocationId) {
                                option.selected = true;
                            }
                            locationSelect.appendChild(option);
                        });
                    } else if (data.success && data.locations.length === 0){
                         locationSelect.innerHTML = '<option value="">-- Không có vị trí --</option>';
                    } else {
                         locationSelect.innerHTML = '<option value="">-- Lỗi tải vị trí --</option>';
                         console.error(data.message);
                    }
                })
                .catch(error => { console.error('Error fetching locations:', error); locationSelect.innerHTML = '<option value="">-- Lỗi kết nối --</option>';});
        } else {
            locationSelect.innerHTML = '<option value="">-- Chọn kho trước --</option>';
        }
    }

    if(warehouseSelectGRN){ // Sự kiện thay đổi kho
        warehouseSelectGRN.addEventListener('change', function() {
            const whId = this.value;
            document.querySelectorAll('.grn-item-row').forEach(row => {
                loadLocationsForRow(row, whId);
            });
        });
        // Trigger load location lần đầu cho các dòng đã có (quan trọng)
        if(warehouseSelectGRN.value){
             document.querySelectorAll('.grn-item-row').forEach(row => {
                const preselectedLocationId = row.dataset.locationId; // Giả sử lưu preselected location vào data-attribute
                loadLocationsForRow(row, warehouseSelectGRN.value, preselectedLocationId);
            });
        }
    }


    if(addBtn) addBtn.addEventListener('click', () => addRowGRN());

    // Kích hoạt event cho các dòng đã có (từ PHP khi load từ PO hoặc POST lỗi)
    document.querySelectorAll('#grn-items-tbody tr').forEach(row => {
        attachRowEventListenersGRN(row);
        const productSelectCurrent = row.querySelector('.product-select-grn');
        if(productSelectCurrent.value) productSelectCurrent.dispatchEvent(new Event('change'));
        // Không cần gọi loadLocationsForRow ở đây nữa vì đã có trong attach và sự kiện change của warehouseSelectGRN
    });
});
</script>
<?php
if(isset($conn) && $conn) $conn->close();
require_once 'includes/footer.php';
?>