<?php
// purchase_order_form.php
require_once '../db_connect.php';
require_once 'includes/header.php';

$action = $_GET['action'] ?? 'add';
$po_id_edit = isset($_GET['id']) ? (int)$_GET['id'] : null;
$page_title = ($action === 'edit' && $po_id_edit) ? "Sửa Đơn Đặt Hàng Mua" : "Tạo Đơn Đặt Hàng Mua Mới";

// Khởi tạo biến cho PO
$po_number = 'PO-' . date("YmdHis"); // Số PO tự động (có thể tùy chỉnh)
$supplier_id_selected = null;
$warehouse_id_selected = null; // Kho mặc định nếu có
$order_date = date("Y-m-d");
$expected_delivery_date = null;
$status_po = 'Draft';
$notes_po = '';
$po_items = []; // Mảng chứa các item của PO

// Lấy danh sách NCC, Kho, Sản phẩm
$suppliers = []; $sql_s = "SELECT supplier_id, supplier_name FROM suppliers ORDER BY supplier_name"; if($res_s = $conn->query($sql_s)) while($r=$res_s->fetch_assoc()) $suppliers[]=$r;
$warehouses = []; $sql_w = "SELECT warehouse_id, warehouse_name FROM warehouses ORDER BY warehouse_name"; if($res_w = $conn->query($sql_w)) while($r=$res_w->fetch_assoc()) $warehouses[]=$r;
$products_js_array = []; $sql_p = "SELECT product_id, sku, product_name, purchase_price, unit_of_measure FROM products ORDER BY product_name";
if($res_p = $conn->query($sql_p)) {
    while($r=$res_p->fetch_assoc()) {
        $products_js_array[] = [
            'id' => $r['product_id'],
            'sku' => $r['sku'],
            'name' => $r['product_name'],
            'price' => $r['purchase_price'],
            'unit' => $r['unit_of_measure']
        ];
    }
}


if ($action === 'edit' && $po_id_edit) {
    $stmt_po = $conn->prepare("SELECT * FROM purchase_orders WHERE po_id = ?");
    if ($stmt_po) {
        $stmt_po->bind_param("i", $po_id_edit); $stmt_po->execute(); $result_po = $stmt_po->get_result();
        if ($result_po->num_rows === 1) {
            $po_data = $result_po->fetch_assoc();
            $po_number = $po_data['po_number'];
            $supplier_id_selected = $po_data['supplier_id'];
            $warehouse_id_selected = $po_data['warehouse_id'];
            $order_date = $po_data['order_date'];
            $expected_delivery_date = $po_data['expected_delivery_date'];
            $status_po = $po_data['status'];
            $notes_po = $po_data['notes'];

            // Lấy PO items
            $stmt_items = $conn->prepare("SELECT poi.*, p.sku, p.product_name, p.unit_of_measure
                                          FROM purchase_order_items poi
                                          JOIN products p ON poi.product_id = p.product_id
                                          WHERE poi.po_id = ? ORDER BY poi.po_item_id");
            if($stmt_items){
                $stmt_items->bind_param("i", $po_id_edit); $stmt_items->execute(); $result_items = $stmt_items->get_result();
                while($item_row = $result_items->fetch_assoc()) $po_items[] = $item_row;
                $stmt_items->close();
            }
        } else { $_SESSION['message'] = "Không tìm thấy PO."; $_SESSION['message_type'] = "danger"; header("Location: purchase_orders.php"); exit(); }
        $stmt_po->close();
    } else { /* lỗi prepare */ }
    // Chỉ cho phép sửa nếu PO ở trạng thái 'Draft' hoặc 'Pending Approval'
    if (!in_array($status_po, ['Draft', 'Pending Approval'])) {
        $_SESSION['message'] = "Không thể sửa PO này vì đã ở trạng thái '$status_po'.";
        $_SESSION['message_type'] = "warning";
        header("Location: purchase_order_view.php?id=" . $po_id_edit);
        exit();
    }
}


// Xử lý submit form
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) { /* lỗi CSRF */ header("Location: purchase_orders.php"); exit; }

    $po_number_post = trim($_POST['po_number']);
    $supplier_id_post = (int)$_POST['supplier_id'];
    $warehouse_id_post = (int)$_POST['warehouse_id'];
    $order_date_post = $_POST['order_date'];
    $expected_delivery_date_post = !empty($_POST['expected_delivery_date']) ? $_POST['expected_delivery_date'] : null;
    $status_post = $_POST['status']; // Ví dụ: 'Draft', 'Pending Approval'
    $notes_post = trim($_POST['notes']);
    $user_id_session = $_SESSION['user_id'];

    // Lấy item từ form
    $product_ids_post = $_POST['product_id'] ?? [];
    $quantities_post = $_POST['quantity_ordered'] ?? [];
    $unit_prices_post = $_POST['unit_price'] ?? [];

    $errors = [];
    if (empty($po_number_post)) $errors[] = "Số PO không được trống.";
    if (empty($supplier_id_post)) $errors[] = "Vui lòng chọn nhà cung cấp.";
    if (empty($warehouse_id_post)) $errors[] = "Vui lòng chọn kho nhận hàng.";
    if (empty($order_date_post)) $errors[] = "Ngày đặt hàng không được trống.";
    if (empty($product_ids_post)) $errors[] = "Vui lòng thêm ít nhất một sản phẩm vào đơn hàng.";

    // Kiểm tra số PO duy nhất (khi thêm hoặc khi số PO thay đổi)
    if ($action === 'add' || ($action === 'edit' && $po_number_post !== $po_number)) {
        $stmt_check_po = $conn->prepare("SELECT po_id FROM purchase_orders WHERE po_number = ?");
        $stmt_check_po->bind_param("s", $po_number_post); $stmt_check_po->execute();
        if ($stmt_check_po->get_result()->num_rows > 0) $errors[] = "Số PO đã tồn tại.";
        $stmt_check_po->close();
    }

    $total_amount_calculated = 0;
    foreach ($quantities_post as $key => $qty) {
        if (!isset($product_ids_post[$key]) || empty($product_ids_post[$key]) || (int)$qty <= 0 || !isset($unit_prices_post[$key]) || (float)str_replace(',', '', $unit_prices_post[$key]) < 0) {
            $errors[] = "Dữ liệu sản phẩm dòng " . ($key + 1) . " không hợp lệ (SP, SL > 0, Đơn giá >= 0).";
            break;
        }
        $total_amount_calculated += (int)$qty * (float)str_replace(',', '', $unit_prices_post[$key]);
    }


    if (empty($errors)) {
        $conn->begin_transaction();
        try {
            if ($action === 'add') {
                $stmt = $conn->prepare("INSERT INTO purchase_orders (po_number, supplier_id, warehouse_id, order_date, expected_delivery_date, status, notes, total_amount, created_by_user_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
                if(!$stmt) throw new Exception("Prepare INSERT PO failed: ".$conn->error);
                $stmt->bind_param("siisssdsi", $po_number_post, $supplier_id_post, $warehouse_id_post, $order_date_post, $expected_delivery_date_post, $status_post, $notes_post, $total_amount_calculated, $user_id_session);
                if(!$stmt->execute()) throw new Exception("Execute INSERT PO failed: ".$stmt->error);
                $current_po_id = $conn->insert_id;
                $stmt->close();
                $_SESSION['message'] = "Tạo Đơn Hàng Mua thành công!";
            } elseif ($action === 'edit' && $po_id_edit) {
                $stmt = $conn->prepare("UPDATE purchase_orders SET po_number = ?, supplier_id = ?, warehouse_id = ?, order_date = ?, expected_delivery_date = ?, status = ?, notes = ?, total_amount = ? WHERE po_id = ?");
                if(!$stmt) throw new Exception("Prepare UPDATE PO failed: ".$conn->error);
                $stmt->bind_param("siisssdsi", $po_number_post, $supplier_id_post, $warehouse_id_post, $order_date_post, $expected_delivery_date_post, $status_post, $notes_post, $total_amount_calculated, $po_id_edit);
                if(!$stmt->execute()) throw new Exception("Execute UPDATE PO failed: ".$stmt->error);
                $stmt->close();
                $current_po_id = $po_id_edit;
                $_SESSION['message'] = "Cập nhật Đơn Hàng Mua thành công!";

                // Xóa các item cũ trước khi thêm lại (cách đơn giản)
                $stmt_delete_items = $conn->prepare("DELETE FROM purchase_order_items WHERE po_id = ?");
                if(!$stmt_delete_items) throw new Exception("Prepare DELETE PO items failed: ".$conn->error);
                $stmt_delete_items->bind_param("i", $current_po_id);
                if(!$stmt_delete_items->execute()) throw new Exception("Execute DELETE PO items failed: ".$stmt_delete_items->error);
                $stmt_delete_items->close();
            }

            // Thêm/Cập nhật purchase_order_items
            if (isset($current_po_id)) {
                $stmt_item = $conn->prepare("INSERT INTO purchase_order_items (po_id, product_id, quantity_ordered, unit_price) VALUES (?, ?, ?, ?)");
                if(!$stmt_item) throw new Exception("Prepare INSERT PO item failed: ".$conn->error);
                for ($i = 0; $i < count($product_ids_post); $i++) {
                    $pid = (int)$product_ids_post[$i];
                    $qty_ord = (int)$quantities_post[$i];
                    $price_u = (float)str_replace(',', '', $unit_prices_post[$i]);
                    $stmt_item->bind_param("iiid", $current_po_id, $pid, $qty_ord, $price_u);
                    if(!$stmt_item->execute()) throw new Exception("Execute INSERT PO item failed for product ID $pid: ".$stmt_item->error);
                }
                $stmt_item->close();
            }

            $conn->commit();
            $_SESSION['message_type'] = "success";
            header("Location: purchase_order_view.php?id=" . $current_po_id); // Chuyển đến trang xem chi tiết
            exit();
        } catch (Exception $e) {
            $conn->rollback();
            $_SESSION['message'] = "Lỗi: " . $e->getMessage();
            $_SESSION['message_type'] = "danger";
            error_log("PO Form Error: ".$e->getMessage());
        }
    } else {
        $_SESSION['message'] = "Vui lòng sửa các lỗi sau: <br>" . implode("<br>", $errors);
        $_SESSION['message_type'] = "danger";
    }
    // Giữ lại giá trị đã nhập nếu có lỗi
    $po_number = $po_number_post ?? $po_number;
    $supplier_id_selected = $supplier_id_post ?? $supplier_id_selected;
    $warehouse_id_selected = $warehouse_id_post ?? $warehouse_id_selected;
    $order_date = $order_date_post ?? $order_date;
    $expected_delivery_date = $expected_delivery_date_post ?? $expected_delivery_date;
    $status_po = $status_post ?? $status_po;
    $notes_po = $notes_post ?? $notes_po;
    // Rebuild $po_items từ POST data nếu có lỗi để hiển thị lại
    $po_items = [];
    if(!empty($product_ids_post)){
        for ($i=0; $i < count($product_ids_post); $i++) {
            // Cần lấy lại thông tin product_name, sku, unit_of_measure từ $products_js_array
            $prod_info = array_values(array_filter($products_js_array, function($p) use ($product_ids_post, $i){ return $p['id'] == $product_ids_post[$i]; }));
            $po_items[] = [
                'product_id' => $product_ids_post[$i],
                'sku' => $prod_info[0]['sku'] ?? 'N/A',
                'product_name' => $prod_info[0]['name'] ?? 'N/A',
                'unit_of_measure' => $prod_info[0]['unit'] ?? 'N/A',
                'quantity_ordered' => $quantities_post[$i],
                'unit_price' => str_replace(',', '', $unit_prices_post[$i]),
            ];
        }
    }
}

if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
?>
<script>
    const productsData = <?php echo json_encode($products_js_array); ?>;
</script>

<div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
    <h1 class="h2"><?php echo htmlspecialchars($page_title); ?></h1>
    <a href="purchase_orders.php" class="btn btn-outline-secondary"><i class="fas fa-arrow-left me-1"></i> DS Đơn Hàng Mua</a>
</div>

<?php if (isset($_SESSION['message'])): ?>
<div class="alert alert-<?php echo $_SESSION['message_type'] === 'success' ? 'success' : 'danger'; ?> alert-dismissible fade show" role="alert">
    <?php echo $_SESSION['message']; unset($_SESSION['message']); unset($_SESSION['message_type']); ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
</div>
<?php endif; ?>

<form action="purchase_order_form.php?action=<?php echo $action; ?><?php echo ($po_id_edit ? '&id='.$po_id_edit : ''); ?>" method="POST">
    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
    <div class="card shadow mb-4">
        <div class="card-header py-3"><h6 class="m-0 fw-bold text-primary">Thông tin chung Đơn Hàng Mua</h6></div>
        <div class="card-body">
            <div class="row">
                <div class="col-md-4 mb-3">
                    <label for="po_number" class="form-label">Số PO <span class="text-danger">*</span></label>
                    <input type="text" class="form-control" id="po_number" name="po_number" value="<?php echo htmlspecialchars($po_number); ?>" required>
                </div>
                <div class="col-md-4 mb-3">
                    <label for="supplier_id" class="form-label">Nhà cung cấp <span class="text-danger">*</span></label>
                    <select class="form-select" id="supplier_id" name="supplier_id" required>
                        <option value="">-- Chọn NCC --</option>
                        <?php foreach($suppliers as $s):?><option value="<?php echo $s['supplier_id'];?>" <?php echo ($supplier_id_selected == $s['supplier_id'])?'selected':'';?>><?php echo htmlspecialchars($s['supplier_name']);?></option><?php endforeach;?>
                    </select>
                </div>
                <div class="col-md-4 mb-3">
                    <label for="warehouse_id" class="form-label">Kho nhận hàng <span class="text-danger">*</span></label>
                    <select class="form-select" id="warehouse_id" name="warehouse_id" required>
                        <option value="">-- Chọn kho --</option>
                        <?php foreach($warehouses as $w):?><option value="<?php echo $w['warehouse_id'];?>" <?php echo ($warehouse_id_selected == $w['warehouse_id'])?'selected':'';?>><?php echo htmlspecialchars($w['warehouse_name']);?></option><?php endforeach;?>
                    </select>
                </div>
            </div>
            <div class="row">
                <div class="col-md-4 mb-3">
                    <label for="order_date" class="form-label">Ngày đặt hàng <span class="text-danger">*</span></label>
                    <input type="date" class="form-control" id="order_date" name="order_date" value="<?php echo htmlspecialchars($order_date); ?>" required>
                </div>
                <div class="col-md-4 mb-3">
                    <label for="expected_delivery_date" class="form-label">Ngày dự kiến giao</label>
                    <input type="date" class="form-control" id="expected_delivery_date" name="expected_delivery_date" value="<?php echo htmlspecialchars($expected_delivery_date); ?>">
                </div>
                <div class="col-md-4 mb-3">
                    <label for="status" class="form-label">Trạng thái</label>
                    <select class="form-select" id="status" name="status">
                        <option value="Draft" <?php echo ($status_po === 'Draft')?'selected':'';?>>Bản nháp (Draft)</option>
                        <option value="Pending Approval" <?php echo ($status_po === 'Pending Approval')?'selected':'';?>>Chờ duyệt (Pending Approval)</option>
                        <!-- Các trạng thái khác có thể được set tự động hoặc bởi người có quyền -->
                    </select>
                </div>
            </div>
            <div class="mb-3">
                <label for="notes" class="form-label">Ghi chú</label>
                <textarea class="form-control" id="notes" name="notes" rows="2"><?php echo htmlspecialchars($notes_po); ?></textarea>
            </div>
        </div>
    </div>

    <div class="card shadow mb-4">
        <div class="card-header py-3 d-flex flex-row align-items-center justify-content-between">
            <h6 class="m-0 fw-bold text-primary">Chi tiết Sản phẩm</h6>
            <button type="button" class="btn btn-sm btn-info" id="add-po-item-btn"><i class="fas fa-plus me-1"></i> Thêm Sản phẩm</button>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-bordered" id="po-items-table">
                    <thead><tr><th>Sản phẩm (SKU) <span class="text-danger">*</span></th><th>Số lượng <span class="text-danger">*</span></th><th>Đơn giá <span class="text-danger">*</span></th><th>Thành tiền</th><th>ĐVT</th><th>Xóa</th></tr></thead>
                    <tbody id="po-items-tbody">
                        <?php if (!empty($po_items)): ?>
                            <?php foreach ($po_items as $index => $item): ?>
                            <tr class="po-item-row">
                                <td>
                                    <select name="product_id[]" class="form-select form-select-sm product-select" required>
                                        <option value="">-- Chọn SP --</option>
                                        <?php foreach($products_js_array as $p): ?>
                                        <option value="<?php echo $p['id']; ?>" data-price="<?php echo $p['price']; ?>" data-unit="<?php echo $p['unit']; ?>" <?php echo ($item['product_id'] == $p['id'])?'selected':'';?>>
                                            <?php echo htmlspecialchars($p['sku'] . ' - ' . $p['name']); ?>
                                        </option>
                                        <?php endforeach; ?>
                                    </select>
                                </td>
                                <td><input type="number" name="quantity_ordered[]" class="form-control form-control-sm quantity-input" value="<?php echo htmlspecialchars($item['quantity_ordered']); ?>" min="1" required></td>
                                <td><input type="text" name="unit_price[]" class="form-control form-control-sm price-input" value="<?php echo number_format($item['unit_price'], 0, '.', ''); ?>" required></td>
                                <td class="subtotal-display text-end">0</td>
                                <td class="unit-display"><?php echo htmlspecialchars($item['unit_of_measure']); ?></td>
                                <td><button type="button" class="btn btn-danger btn-sm remove-po-item-btn"><i class="fas fa-trash"></i></button></td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                    <tfoot>
                        <tr><td colspan="3" class="text-end fw-bold">Tổng cộng:</td><td id="grand-total" class="text-end fw-bold">0</td><td colspan="2"></td></tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </div>

    <div class="mt-3 mb-3">
        <button type="submit" class="btn btn-primary"><i class="fas fa-save me-1"></i> <?php echo ($action === 'edit') ? 'Lưu thay đổi PO' : 'Tạo PO'; ?></button>
    </div>
</form>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const tbody = document.getElementById('po-items-tbody');
    const addBtn = document.getElementById('add-po-item-btn');
    const grandTotalEl = document.getElementById('grand-total');

    function createProductOption(product, selectedProductId = null) {
        const option = document.createElement('option');
        option.value = product.id;
        option.textContent = `${product.sku} - ${product.name}`;
        option.dataset.price = product.price;
        option.dataset.unit = product.unit;
        if (selectedProductId && product.id == selectedProductId) {
            option.selected = true;
        }
        return option;
    }

    function addRow(itemData = null) {
        const newRow = document.createElement('tr');
        newRow.classList.add('po-item-row');
        newRow.innerHTML = `
            <td>
                <select name="product_id[]" class="form-select form-select-sm product-select" required>
                    <option value="">-- Chọn SP --</option>
                    ${productsData.map(p => `<option value="${p.id}" data-price="${p.price}" data-unit="${p.unit}">${p.sku} - ${p.name}</option>`).join('')}
                </select>
            </td>
            <td><input type="number" name="quantity_ordered[]" class="form-control form-control-sm quantity-input" value="${itemData ? itemData.quantity_ordered : 1}" min="1" required></td>
            <td><input type="text" name="unit_price[]" class="form-control form-control-sm price-input" value="${itemData ? parseFloat(itemData.unit_price).toFixed(0).replace(/\B(?=(\d{3})+(?!\d))/g, ",") : 0}" required></td>
            <td class="subtotal-display text-end">0</td>
            <td class="unit-display">${itemData ? itemData.unit_of_measure : ''}</td>
            <td><button type="button" class="btn btn-danger btn-sm remove-po-item-btn"><i class="fas fa-trash"></i></button></td>
        `;
        tbody.appendChild(newRow);
        if(itemData && itemData.product_id){ // Nếu là edit, chọn đúng product
            const productSelect = newRow.querySelector('.product-select');
            productSelect.value = itemData.product_id;
        }
        attachRowEventListeners(newRow);
        updateTotals();
    }

    function attachRowEventListeners(row) {
        const productSelect = row.querySelector('.product-select');
        const quantityInput = row.querySelector('.quantity-input');
        const priceInput = row.querySelector('.price-input');
        const unitDisplay = row.querySelector('.unit-display');

        productSelect.addEventListener('change', function() {
            const selectedOption = this.options[this.selectedIndex];
            if (selectedOption && selectedOption.value) {
                priceInput.value = parseFloat(selectedOption.dataset.price).toFixed(0).replace(/\B(?=(\d{3})+(?!\d))/g, ",");
                unitDisplay.textContent = selectedOption.dataset.unit;
            } else {
                priceInput.value = 0;
                unitDisplay.textContent = '';
            }
            updateRowSubtotal(row);
        });

        quantityInput.addEventListener('input', () => updateRowSubtotal(row));
        priceInput.addEventListener('input', () => {
            // Format price with commas
            let value = priceInput.value.replace(/,/g, '');
            if (!isNaN(value) && value.length > 0) {
                priceInput.value = parseFloat(value).toFixed(0).replace(/\B(?=(\d{3})+(?!\d))/g, ",");
            }
            updateRowSubtotal(row);
        });

        row.querySelector('.remove-po-item-btn').addEventListener('click', function() {
            row.remove();
            updateTotals();
        });
    }

    function updateRowSubtotal(row) {
        const quantity = parseInt(row.querySelector('.quantity-input').value) || 0;
        const price = parseFloat(row.querySelector('.price-input').value.replace(/,/g, '')) || 0;
        const subtotal = quantity * price;
        row.querySelector('.subtotal-display').textContent = subtotal.toFixed(0).replace(/\B(?=(\d{3})+(?!\d))/g, ",");
        updateTotals();
    }

    function updateTotals() {
        let grandTotal = 0;
        document.querySelectorAll('#po-items-tbody tr').forEach(row => {
            const subtotalText = row.querySelector('.subtotal-display').textContent.replace(/,/g, '');
            grandTotal += parseFloat(subtotalText) || 0;
        });
        grandTotalEl.textContent = grandTotal.toFixed(0).replace(/\B(?=(\d{3})+(?!\d))/g, ",");
    }

    addBtn.addEventListener('click', () => addRow());

    // Initialize existing rows (for edit mode)
    document.querySelectorAll('#po-items-tbody tr').forEach(row => {
        attachRowEventListeners(row);
        updateRowSubtotal(row); // Initial calculation for existing rows
    });
    updateTotals(); // Initial calculation for grand total
});
</script>
<?php
$conn->close();
require_once 'includes/footer.php';
?>