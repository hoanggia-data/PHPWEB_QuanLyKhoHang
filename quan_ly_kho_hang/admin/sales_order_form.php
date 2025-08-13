<?php
// sales_order_form.php
require_once '../db_connect.php';
require_once 'includes/header.php';

$action = $_GET['action'] ?? 'add';
$so_id_edit = isset($_GET['id']) ? (int)$_GET['id'] : null;
$page_title = ($action === 'edit' && $so_id_edit) ? "Sửa Đơn Đặt Hàng Bán" : "Tạo Đơn Đặt Hàng Bán Mới";

// Khởi tạo biến cho SO
$so_number = 'SO-' . date("YmdHis");
$customer_id_selected = null;
$warehouse_id_selected_so = null;
$order_date_so = date("Y-m-d");
$status_so_form = 'Pending';
$shipping_address_so = '';
$notes_so_form = '';
$so_items = [];

// Lấy danh sách Khách hàng, Kho, Sản phẩm (có kiểm tra tồn kho khả dụng)
$customers = []; $sql_c = "SELECT customer_id, customer_name, shipping_address FROM customers ORDER BY customer_name"; if($res_c = $conn->query($sql_c)) while($r=$res_c->fetch_assoc()) $customers[]=$r;
$warehouses_so = []; $sql_w_so = "SELECT warehouse_id, warehouse_name FROM warehouses ORDER BY warehouse_name"; if($res_w_so = $conn->query($sql_w_so)) while($r=$res_w_so->fetch_assoc()) $warehouses_so[]=$r;

$products_js_array_so = [];
// Lấy sản phẩm và tổng tồn kho khả dụng (SUM quantity_on_hand từ bảng inventory)
// Cần một kho mặc định hoặc cho phép chọn kho trước khi chọn sản phẩm để biết tồn kho chính xác
// Ví dụ đơn giản: lấy giá bán từ bảng products
$sql_p_so = "SELECT p.product_id, p.sku, p.product_name, p.sale_price, p.unit_of_measure,
                   (SELECT SUM(inv.quantity_on_hand) FROM inventory inv WHERE inv.product_id = p.product_id) as available_stock
            FROM products p
            ORDER BY p.product_name";
if($res_p_so = $conn->query($sql_p_so)) {
    while($r=$res_p_so->fetch_assoc()) {
        $products_js_array_so[] = [
            'id' => $r['product_id'],
            'sku' => $r['sku'],
            'name' => $r['product_name'],
            'price' => $r['sale_price'], // Giá bán
            'unit' => $r['unit_of_measure'],
            'stock' => $r['available_stock'] ?? 0 // Tồn kho khả dụng
        ];
    }
}

if ($action === 'edit' && $so_id_edit) {
    $stmt_so = $conn->prepare("SELECT * FROM sales_orders WHERE so_id = ?");
    if ($stmt_so) {
        $stmt_so->bind_param("i", $so_id_edit); $stmt_so->execute(); $result_so = $stmt_so->get_result();
        if ($result_so->num_rows === 1) {
            $so_data = $result_so->fetch_assoc();
            $so_number = $so_data['so_number'];
            $customer_id_selected = $so_data['customer_id'];
            $warehouse_id_selected_so = $so_data['warehouse_id'];
            $order_date_so = $so_data['order_date'];
            $status_so_form = $so_data['status'];
            $shipping_address_so = $so_data['shipping_address'];
            $notes_so_form = $so_data['notes'];

            // Lấy SO items
            $stmt_items_so = $conn->prepare("SELECT soi.*, p.sku, p.product_name, p.unit_of_measure
                                          FROM sales_order_items soi
                                          JOIN products p ON soi.product_id = p.product_id
                                          WHERE soi.so_id = ? ORDER BY soi.so_item_id");
            if($stmt_items_so){
                $stmt_items_so->bind_param("i", $so_id_edit); $stmt_items_so->execute(); $result_items_so = $stmt_items_so->get_result();
                while($item_row_so = $result_items_so->fetch_assoc()) $so_items[] = $item_row_so;
                $stmt_items_so->close();
            }
        } else { $_SESSION['message'] = "Không tìm thấy SO."; $_SESSION['message_type'] = "danger"; header("Location: sales_orders.php"); exit(); }
        $stmt_so->close();
    }
    // Chỉ cho phép sửa nếu SO ở trạng thái 'Pending' hoặc 'Processing'
    if (!in_array($status_so_form, ['Pending', 'Processing'])) {
        $_SESSION['message'] = "Không thể sửa SO này vì đã ở trạng thái '$status_so_form'.";
        $_SESSION['message_type'] = "warning";
        header("Location: sales_order_view.php?id=" . $so_id_edit);
        exit();
    }
}

// Xử lý submit form
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) { /* lỗi CSRF */ header("Location: sales_orders.php"); exit; }

    $so_number_post = trim($_POST['so_number']);
    $customer_id_post = !empty($_POST['customer_id']) ? (int)$_POST['customer_id'] : null;
    $warehouse_id_post_so = (int)$_POST['warehouse_id'];
    $order_date_post_so = $_POST['order_date'];
    $status_post_so = $_POST['status'];
    $shipping_address_post_so = trim($_POST['shipping_address']);
    $notes_post_so = trim($_POST['notes']);
    $user_id_session = $_SESSION['user_id'];

    $product_ids_post_so = $_POST['product_id'] ?? [];
    $quantities_post_so = $_POST['quantity_ordered'] ?? [];
    $unit_prices_post_so = $_POST['unit_price'] ?? [];
    $discounts_post_so = $_POST['discount_amount'] ?? [];


    $errors_so = [];
    if (empty($so_number_post)) $errors_so[] = "Số SO không được trống.";
    // Không bắt buộc khách hàng, có thể là khách lẻ
    if (empty($warehouse_id_post_so)) $errors_so[] = "Vui lòng chọn kho xuất hàng.";
    if (empty($order_date_post_so)) $errors_so[] = "Ngày đặt hàng không được trống.";
    if (empty($product_ids_post_so)) $errors_so[] = "Vui lòng thêm ít nhất một sản phẩm vào đơn hàng.";

    if ($action === 'add' || ($action === 'edit' && $so_number_post !== $so_number)) {
        $stmt_check_so_num = $conn->prepare("SELECT so_id FROM sales_orders WHERE so_number = ?");
        $stmt_check_so_num->bind_param("s", $so_number_post); $stmt_check_so_num->execute();
        if ($stmt_check_so_num->get_result()->num_rows > 0) $errors_so[] = "Số SO đã tồn tại.";
        $stmt_check_so_num->close();
    }

    $total_amount_calculated_so = 0;
    foreach ($quantities_post_so as $key => $qty) {
        $prod_id_check = $product_ids_post_so[$key] ?? null;
        $unit_price_check = isset($unit_prices_post_so[$key]) ? (float)str_replace(',', '', $unit_prices_post_so[$key]) : -1;
        $discount_check = isset($discounts_post_so[$key]) ? (float)str_replace(',', '', $discounts_post_so[$key]) : 0;

        if (empty($prod_id_check) || (int)$qty <= 0 || $unit_price_check < 0) {
            $errors_so[] = "Dữ liệu sản phẩm dòng " . ($key + 1) . " không hợp lệ (SP, SL > 0, Đơn giá >= 0).";
            break;
        }
        // Kiểm tra tồn kho (quan trọng)
        $product_info_for_stock_check = null;
        foreach($products_js_array_so as $p_stock){
            if($p_stock['id'] == $prod_id_check){
                $product_info_for_stock_check = $p_stock;
                break;
            }
        }
        if($product_info_for_stock_check && (int)$qty > (int)($product_info_for_stock_check['stock'] ?? 0) ){
             // Nếu là edit, cần cộng lại số lượng đã đặt trước đó của sản phẩm này trong SO này để so sánh đúng
            $original_qty_in_this_so_item = 0;
            if($action === 'edit' && $so_id_edit){
                 foreach($so_items as $existing_item){
                     if($existing_item['product_id'] == $prod_id_check){
                         // Giả sử mỗi sản phẩm chỉ xuất hiện 1 lần trong SO item (nếu không cần logic phức tạp hơn)
                         $original_qty_in_this_so_item = $existing_item['quantity_ordered'];
                         break;
                     }
                 }
            }
            if( (int)$qty > ((int)($product_info_for_stock_check['stock'] ?? 0) + $original_qty_in_this_so_item) ){
                 $errors_so[] = "Sản phẩm '" . htmlspecialchars($product_info_for_stock_check['name']) . "' không đủ tồn kho (cần: ".(int)$qty.", còn: ".((int)($product_info_for_stock_check['stock'] ?? 0) + $original_qty_in_this_so_item).").";
            }
        }

        $total_amount_calculated_so += ((int)$qty * $unit_price_check) - $discount_check;
    }

    if (empty($errors_so)) {
        $conn->begin_transaction();
        try {
            if ($action === 'add') {
                $stmt = $conn->prepare("INSERT INTO sales_orders (so_number, customer_id, warehouse_id, order_date, status, shipping_address, notes, total_amount, created_by_user_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
                if(!$stmt) throw new Exception("Prepare INSERT SO failed: ".$conn->error);
                $stmt->bind_param("siissssdi", $so_number_post, $customer_id_post, $warehouse_id_post_so, $order_date_post_so, $status_post_so, $shipping_address_post_so, $notes_post_so, $total_amount_calculated_so, $user_id_session);
                if(!$stmt->execute()) throw new Exception("Execute INSERT SO failed: ".$stmt->error);
                $current_so_id = $conn->insert_id;
                $stmt->close();
                $_SESSION['message'] = "Tạo Đơn Hàng Bán thành công!";
            } elseif ($action === 'edit' && $so_id_edit) {
                $stmt = $conn->prepare("UPDATE sales_orders SET so_number = ?, customer_id = ?, warehouse_id = ?, order_date = ?, status = ?, shipping_address = ?, notes = ?, total_amount = ? WHERE so_id = ?");
                if(!$stmt) throw new Exception("Prepare UPDATE SO failed: ".$conn->error);
                $stmt->bind_param("siissssdi", $so_number_post, $customer_id_post, $warehouse_id_post_so, $order_date_post_so, $status_post_so, $shipping_address_post_so, $notes_post_so, $total_amount_calculated_so, $so_id_edit);
                 if(!$stmt->execute()) throw new Exception("Execute UPDATE SO failed: ".$stmt->error);
                $stmt->close();
                $current_so_id = $so_id_edit;
                $_SESSION['message'] = "Cập nhật Đơn Hàng Bán thành công!";

                $stmt_delete_items_so = $conn->prepare("DELETE FROM sales_order_items WHERE so_id = ?");
                if(!$stmt_delete_items_so) throw new Exception("Prepare DELETE SO items failed: ".$conn->error);
                $stmt_delete_items_so->bind_param("i", $current_so_id);
                if(!$stmt_delete_items_so->execute()) throw new Exception("Execute DELETE SO items failed: ".$stmt_delete_items_so->error);
                $stmt_delete_items_so->close();
            }

            if (isset($current_so_id)) {
                $stmt_item_so = $conn->prepare("INSERT INTO sales_order_items (so_id, product_id, quantity_ordered, unit_price, discount_amount) VALUES (?, ?, ?, ?, ?)");
                if(!$stmt_item_so) throw new Exception("Prepare INSERT SO item failed: ".$conn->error);
                for ($i = 0; $i < count($product_ids_post_so); $i++) {
                    $pid_so = (int)$product_ids_post_so[$i];
                    $qty_ord_so = (int)$quantities_post_so[$i];
                    $price_u_so = (float)str_replace(',', '', $unit_prices_post_so[$i]);
                    $discount_so = isset($discounts_post_so[$i]) ? (float)str_replace(',', '', $discounts_post_so[$i]) : 0.00;
                    $stmt_item_so->bind_param("iiidd", $current_so_id, $pid_so, $qty_ord_so, $price_u_so, $discount_so);
                    if(!$stmt_item_so->execute()) throw new Exception("Execute INSERT SO item failed for product ID $pid_so: ".$stmt_item_so->error);
                }
                $stmt_item_so->close();
            }

            $conn->commit();
            $_SESSION['message_type'] = "success";
            header("Location: sales_order_view.php?id=" . $current_so_id);
            exit();
        } catch (Exception $e) {
            $conn->rollback();
            $_SESSION['message'] = "Lỗi: " . $e->getMessage();
            $_SESSION['message_type'] = "danger";
            error_log("SO Form Error: ".$e->getMessage());
        }
    } else {
        $_SESSION['message'] = "Vui lòng sửa các lỗi sau: <br>" . implode("<br>", $errors_so);
        $_SESSION['message_type'] = "danger";
    }
    // Giữ lại giá trị đã nhập
    $so_number = $so_number_post ?? $so_number;
    $customer_id_selected = $customer_id_post ?? $customer_id_selected;
    // ... (tương tự cho các trường khác và $so_items)
}

if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
?>
<script>
    const productsDataSO = <?php echo json_encode($products_js_array_so); ?>;
</script>

<div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
    <h1 class="h2"><?php echo htmlspecialchars($page_title); ?></h1>
    <a href="sales_orders.php" class="btn btn-outline-secondary"><i class="fas fa-arrow-left me-1"></i> DS Đơn Hàng Bán</a>
</div>

<?php if (isset($_SESSION['message'])): ?>
<div class="alert alert-<?php echo $_SESSION['message_type'] === 'success' ? 'success' : 'danger'; ?> alert-dismissible fade show" role="alert">
    <?php echo $_SESSION['message']; unset($_SESSION['message']); unset($_SESSION['message_type']); ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
</div>
<?php endif; ?>

<form action="sales_order_form.php?action=<?php echo $action; ?><?php echo ($so_id_edit ? '&id='.$so_id_edit : ''); ?>" method="POST">
    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
    <div class="card shadow mb-4">
        <div class="card-header py-3"><h6 class="m-0 fw-bold text-primary">Thông tin chung Đơn Hàng Bán</h6></div>
        <div class="card-body">
            <div class="row">
                <div class="col-md-4 mb-3">
                    <label for="so_number" class="form-label">Số SO <span class="text-danger">*</span></label>
                    <input type="text" class="form-control" id="so_number" name="so_number" value="<?php echo htmlspecialchars($so_number); ?>" required>
                </div>
                <div class="col-md-4 mb-3">
                    <label for="customer_id" class="form-label">Khách hàng</label>
                    <select class="form-select" id="customer_id" name="customer_id">
                        <option value="">-- Khách lẻ --</option>
                        <?php foreach($customers as $c):?><option value="<?php echo $c['customer_id'];?>" data-address="<?php echo htmlspecialchars($c['shipping_address'] ?? '');?>" <?php echo ($customer_id_selected == $c['customer_id'])?'selected':'';?>><?php echo htmlspecialchars($c['customer_name']);?></option><?php endforeach;?>
                    </select>
                </div>
                <div class="col-md-4 mb-3">
                    <label for="warehouse_id_so" class="form-label">Kho xuất hàng <span class="text-danger">*</span></label>
                    <select class="form-select" id="warehouse_id_so" name="warehouse_id" required>
                        <option value="">-- Chọn kho --</option>
                        <?php foreach($warehouses_so as $w):?><option value="<?php echo $w['warehouse_id'];?>" <?php echo ($warehouse_id_selected_so == $w['warehouse_id'])?'selected':'';?>><?php echo htmlspecialchars($w['warehouse_name']);?></option><?php endforeach;?>
                    </select>
                </div>
            </div>
             <div class="row">
                <div class="col-md-4 mb-3">
                    <label for="order_date_so" class="form-label">Ngày đặt hàng <span class="text-danger">*</span></label>
                    <input type="date" class="form-control" id="order_date_so" name="order_date" value="<?php echo htmlspecialchars($order_date_so); ?>" required>
                </div>
                <div class="col-md-4 mb-3">
                    <label for="status_so" class="form-label">Trạng thái</label>
                    <select class="form-select" id="status_so" name="status">
                        <option value="Pending" <?php echo ($status_so_form === 'Pending')?'selected':'';?>>Chờ xử lý (Pending)</option>
                        <option value="Processing" <?php echo ($status_so_form === 'Processing')?'selected':'';?>>Đang xử lý (Processing)</option>
                        <!-- Các trạng thái khác có thể được set tự động -->
                    </select>
                </div>
            </div>
            <div class="mb-3">
                <label for="shipping_address_so" class="form-label">Địa chỉ giao hàng</label>
                <textarea class="form-control" id="shipping_address_so" name="shipping_address" rows="2"><?php echo htmlspecialchars($shipping_address_so); ?></textarea>
            </div>
            <div class="mb-3">
                <label for="notes_so" class="form-label">Ghi chú</label>
                <textarea class="form-control" id="notes_so" name="notes" rows="2"><?php echo htmlspecialchars($notes_so_form); ?></textarea>
            </div>
        </div>
    </div>

    <div class="card shadow mb-4">
        <div class="card-header py-3 d-flex flex-row align-items-center justify-content-between">
            <h6 class="m-0 fw-bold text-primary">Chi tiết Sản phẩm</h6>
            <button type="button" class="btn btn-sm btn-info" id="add-so-item-btn"><i class="fas fa-plus me-1"></i> Thêm Sản phẩm</button>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-bordered" id="so-items-table">
                    <thead><tr><th>Sản phẩm (SKU) <span class="text-danger">*</span></th><th>SL <span class="text-danger">*</span></th><th>ĐVT</th><th>Đơn giá <span class="text-danger">*</span></th><th>Giảm giá</th><th>Thành tiền</th><th>Tồn kho</th><th>Xóa</th></tr></thead>
                    <tbody id="so-items-tbody">
                        <?php if (!empty($so_items)): ?>
                            <?php foreach ($so_items as $item_so): ?>
                            <tr class="so-item-row">
                                <td>
                                    <select name="product_id[]" class="form-select form-select-sm product-select-so" required>
                                        <option value="">-- Chọn SP --</option>
                                        <?php foreach($products_js_array_so as $p_so): ?>
                                        <option value="<?php echo $p_so['id']; ?>" data-price="<?php echo $p_so['price']; ?>" data-unit="<?php echo $p_so['unit']; ?>" data-stock="<?php echo $p_so['stock']; ?>" <?php echo ($item_so['product_id'] == $p_so['id'])?'selected':'';?>>
                                            <?php echo htmlspecialchars($p_so['sku'] . ' - ' . $p_so['name']); ?>
                                        </option>
                                        <?php endforeach; ?>
                                    </select>
                                </td>
                                <td><input type="number" name="quantity_ordered[]" class="form-control form-control-sm quantity-input-so" value="<?php echo htmlspecialchars($item_so['quantity_ordered']); ?>" min="1" required></td>
                                <td class="unit-display-so"><?php echo htmlspecialchars($item_so['unit_of_measure']); ?></td>
                                <td><input type="text" name="unit_price[]" class="form-control form-control-sm price-input-so" value="<?php echo number_format($item_so['unit_price'], 0, '.', ''); ?>" required></td>
                                <td><input type="text" name="discount_amount[]" class="form-control form-control-sm discount-input-so" value="<?php echo number_format($item_so['discount_amount'] ?? 0, 0, '.', ''); ?>"></td>
                                <td class="subtotal-display-so text-end">0</td>
                                <td class="stock-display-so">0</td>
                                <td><button type="button" class="btn btn-danger btn-sm remove-so-item-btn"><i class="fas fa-trash"></i></button></td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                    <tfoot>
                        <tr><td colspan="5" class="text-end fw-bold">Tổng cộng:</td><td id="grand-total-so" class="text-end fw-bold">0</td><td colspan="2"></td></tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </div>
    <div class="mt-3 mb-3">
        <button type="submit" class="btn btn-primary"><i class="fas fa-save me-1"></i> <?php echo ($action === 'edit') ? 'Lưu thay đổi SO' : 'Tạo SO'; ?></button>
    </div>
</form>

<script>
// Tương tự JavaScript của purchase_order_form.php, nhưng điều chỉnh cho SO
// (product-select-so, quantity-input-so, price-input-so, discount-input-so, unit-display-so, subtotal-display-so, stock-display-so, add-so-item-btn, grand-total-so)
document.addEventListener('DOMContentLoaded', function() {
    const tbody = document.getElementById('so-items-tbody');
    const addBtn = document.getElementById('add-so-item-btn');
    const grandTotalEl = document.getElementById('grand-total-so');
    const customerSelect = document.getElementById('customer_id');
    const shippingAddressTextarea = document.getElementById('shipping_address_so');

    if (customerSelect && shippingAddressTextarea) {
        customerSelect.addEventListener('change', function() {
            const selectedOption = this.options[this.selectedIndex];
            if (selectedOption && selectedOption.dataset.address) {
                shippingAddressTextarea.value = selectedOption.dataset.address;
            } else if (!selectedOption.value) { // Khách lẻ
                 shippingAddressTextarea.value = '';
            }
        });
        // Trigger change on load if a customer is pre-selected
        if(customerSelect.value) customerSelect.dispatchEvent(new Event('change'));
    }


    function addRowSO(itemData = null) {
        const newRow = document.createElement('tr');
        newRow.classList.add('so-item-row');
        newRow.innerHTML = `
            <td>
                <select name="product_id[]" class="form-select form-select-sm product-select-so" required>
                    <option value="">-- Chọn SP --</option>
                    ${productsDataSO.map(p => `<option value="${p.id}" data-price="${p.price}" data-unit="${p.unit}" data-stock="${p.stock}">${p.sku} - ${p.name}</option>`).join('')}
                </select>
            </td>
            <td><input type="number" name="quantity_ordered[]" class="form-control form-control-sm quantity-input-so" value="${itemData ? itemData.quantity_ordered : 1}" min="1" required></td>
            <td class="unit-display-so">${itemData ? itemData.unit_of_measure : ''}</td>
            <td><input type="text" name="unit_price[]" class="form-control form-control-sm price-input-so" value="${itemData ? parseFloat(itemData.unit_price).toFixed(0).replace(/\B(?=(\d{3})+(?!\d))/g, ",") : 0}" required></td>
            <td><input type="text" name="discount_amount[]" class="form-control form-control-sm discount-input-so" value="${itemData ? parseFloat(itemData.discount_amount || 0).toFixed(0).replace(/\B(?=(\d{3})+(?!\d))/g, ",") : 0}"></td>
            <td class="subtotal-display-so text-end">0</td>
            <td class="stock-display-so">0</td>
            <td><button type="button" class="btn btn-danger btn-sm remove-so-item-btn"><i class="fas fa-trash"></i></button></td>
        `;
        tbody.appendChild(newRow);
        if(itemData && itemData.product_id){
            const productSelect = newRow.querySelector('.product-select-so');
            productSelect.value = itemData.product_id;
            // Trigger change to populate stock and unit
            productSelect.dispatchEvent(new Event('change'));
        }
        attachRowEventListenersSO(newRow);
        updateTotalsSO();
    }

    function attachRowEventListenersSO(row) {
        const productSelect = row.querySelector('.product-select-so');
        const quantityInput = row.querySelector('.quantity-input-so');
        const priceInput = row.querySelector('.price-input-so');
        const discountInput = row.querySelector('.discount-input-so');
        const unitDisplay = row.querySelector('.unit-display-so');
        const stockDisplay = row.querySelector('.stock-display-so');

        productSelect.addEventListener('change', function() {
            const selectedOption = this.options[this.selectedIndex];
            if (selectedOption && selectedOption.value) {
                priceInput.value = parseFloat(selectedOption.dataset.price).toFixed(0).replace(/\B(?=(\d{3})+(?!\d))/g, ",");
                unitDisplay.textContent = selectedOption.dataset.unit;
                stockDisplay.textContent = selectedOption.dataset.stock;
                quantityInput.max = selectedOption.dataset.stock; // Set max based on stock
            } else {
                priceInput.value = 0;
                unitDisplay.textContent = '';
                stockDisplay.textContent = 0;
                quantityInput.max = '';
            }
            updateRowSubtotalSO(row);
        });

        quantityInput.addEventListener('input', () => {
            const maxStock = parseInt(productSelect.options[productSelect.selectedIndex]?.dataset.stock || 0);
            if (parseInt(quantityInput.value) > maxStock) {
                // quantityInput.value = maxStock; // Hoặc hiển thị cảnh báo
                // alert(`Số lượng đặt (${quantityInput.value}) không thể lớn hơn tồn kho (${maxStock}).`);
            }
            updateRowSubtotalSO(row);
        });
        priceInput.addEventListener('input', () => {
            let value = priceInput.value.replace(/,/g, '');
            if (!isNaN(value) && value.length > 0) priceInput.value = parseFloat(value).toFixed(0).replace(/\B(?=(\d{3})+(?!\d))/g, ",");
            updateRowSubtotalSO(row);
        });
         discountInput.addEventListener('input', () => {
            let value = discountInput.value.replace(/,/g, '');
            if (!isNaN(value) && value.length > 0) discountInput.value = parseFloat(value).toFixed(0).replace(/\B(?=(\d{3})+(?!\d))/g, ",");
            updateRowSubtotalSO(row);
        });

        row.querySelector('.remove-so-item-btn').addEventListener('click', function() {
            row.remove();
            updateTotalsSO();
        });
    }

    function updateRowSubtotalSO(row) {
        const quantity = parseInt(row.querySelector('.quantity-input-so').value) || 0;
        const price = parseFloat(row.querySelector('.price-input-so').value.replace(/,/g, '')) || 0;
        const discount = parseFloat(row.querySelector('.discount-input-so').value.replace(/,/g, '')) || 0;
        const subtotal = (quantity * price) - discount;
        row.querySelector('.subtotal-display-so').textContent = subtotal.toFixed(0).replace(/\B(?=(\d{3})+(?!\d))/g, ",");
        updateTotalsSO();
    }

    function updateTotalsSO() {
        let grandTotal = 0;
        document.querySelectorAll('#so-items-tbody tr').forEach(row => {
            const subtotalText = row.querySelector('.subtotal-display-so').textContent.replace(/,/g, '');
            grandTotal += parseFloat(subtotalText) || 0;
        });
        grandTotalEl.textContent = grandTotal.toFixed(0).replace(/\B(?=(\d{3})+(?!\d))/g, ",");
    }

    addBtn.addEventListener('click', () => addRowSO());

    document.querySelectorAll('#so-items-tbody tr').forEach(row => {
        attachRowEventListenersSO(row);
        updateRowSubtotalSO(row);
    });
    updateTotalsSO();
});
</script>
<?php
$conn->close();
require_once 'includes/footer.php';
?>