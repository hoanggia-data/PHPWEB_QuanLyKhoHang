<?php
$page_title = "Điều chỉnh Tồn Kho";
require_once '../db_connect.php';
require_once 'includes/header.php';

$products_options = [];
$sql_products = "SELECT product_id, sku, product_name FROM products ORDER BY product_name";
$result_products = $conn->query($sql_products);
if ($result_products) while ($row = $result_products->fetch_assoc()) $products_options[] = $row;

$warehouses_options = [];
$sql_warehouses = "SELECT warehouse_id, warehouse_name FROM warehouses ORDER BY warehouse_name";
$result_warehouses = $conn->query($sql_warehouses);
if ($result_warehouses) while ($row = $result_warehouses->fetch_assoc()) $warehouses_options[] = $row;

// Xử lý form
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $_SESSION['message'] = 'Lỗi bảo mật CSRF.';
        $_SESSION['message_type'] = 'danger';
        header("Location: inventory_adjustment_form.php");
        exit;
    }

    $product_id_post = (int)$_POST['product_id'];
    $warehouse_id_post = (int)$_POST['warehouse_id'];
    $location_id_post = !empty($_POST['location_id']) ? (int)$_POST['location_id'] : null; // Cần Ajax để load location theo warehouse
    $quantity_changed_post = (int)$_POST['quantity_changed'];
    $adjustment_type_post = $_POST['adjustment_type']; // 'AdjustmentIn' hoặc 'AdjustmentOut'
    $reason_post = trim($_POST['reason']);
    $lot_number_post = !empty($_POST['lot_number']) ? trim($_POST['lot_number']) : null;
    $expiry_date_post = !empty($_POST['expiry_date']) ? $_POST['expiry_date'] : null;

    $errors = [];
    if (empty($product_id_post)) $errors[] = "Vui lòng chọn sản phẩm.";
    if (empty($warehouse_id_post)) $errors[] = "Vui lòng chọn kho.";
    if ($quantity_changed_post == 0) $errors[] = "Số lượng điều chỉnh phải khác 0.";
    if (empty($reason_post)) $errors[] = "Vui lòng nhập lý do điều chỉnh.";
    if ($adjustment_type_post === 'AdjustmentOut' && $quantity_changed_post > 0) {
        $quantity_changed_post = -$quantity_changed_post; // Chuyển thành số âm cho giảm
    }
     if ($adjustment_type_post === 'AdjustmentIn' && $quantity_changed_post < 0) {
        $errors[] = "Điều chỉnh tăng không thể có số lượng âm.";
    }


    if (empty($errors)) {
        $conn->begin_transaction();
        try {
            // 1. Cập nhật bảng inventory
            // Tìm bản ghi inventory phù hợp (product, warehouse, location, lot)
            // Nếu chưa có thì tạo mới (đặc biệt khi AdjustmentIn)
            // Nếu có thì cập nhật quantity_on_hand

            $sql_find_inv = "SELECT inventory_id, quantity_on_hand FROM inventory
                             WHERE product_id = ? AND warehouse_id = ?
                             AND (location_id = ? OR (? IS NULL AND location_id IS NULL))
                             AND (lot_number = ? OR (? IS NULL AND lot_number IS NULL))";
                             // AND (expiry_date = ? OR (? IS NULL AND expiry_date IS NULL))"; // Hạn sử dụng có thể phức tạp hơn

            $stmt_find = $conn->prepare($sql_find_inv);
            if(!$stmt_find) throw new Exception("Prepare find inventory failed: ".$conn->error);
            $stmt_find->bind_param("iiissss", $product_id_post, $warehouse_id_post, $location_id_post, $location_id_post, $lot_number_post, $lot_number_post);
            $stmt_find->execute();
            $result_find = $stmt_find->get_result();
            $inventory_record = $result_find->fetch_assoc();
            $stmt_find->close();

            if ($inventory_record) { // Bản ghi tồn tại -> cập nhật
                $inventory_id_update = $inventory_record['inventory_id'];
                $new_quantity = $inventory_record['quantity_on_hand'] + $quantity_changed_post;
                if ($new_quantity < 0 && $adjustment_type_post === 'AdjustmentOut') {
                     throw new Exception("Số lượng tồn kho không đủ để thực hiện điều chỉnh giảm.");
                }

                $stmt_update_inv = $conn->prepare("UPDATE inventory SET quantity_on_hand = ? WHERE inventory_id = ?");
                if(!$stmt_update_inv) throw new Exception("Prepare update inventory failed: ".$conn->error);
                $stmt_update_inv->bind_param("ii", $new_quantity, $inventory_id_update);
                if(!$stmt_update_inv->execute()) throw new Exception("Execute update inventory failed: ".$stmt_update_inv->error);
                $stmt_update_inv->close();

            } else { // Chưa có bản ghi -> chỉ cho phép nếu là AdjustmentIn
                if ($adjustment_type_post === 'AdjustmentIn' && $quantity_changed_post > 0) {
                    $stmt_insert_inv = $conn->prepare("INSERT INTO inventory (product_id, warehouse_id, location_id, quantity_on_hand, lot_number, expiry_date) VALUES (?, ?, ?, ?, ?, ?)");
                    if(!$stmt_insert_inv) throw new Exception("Prepare insert inventory failed: ".$conn->error);
                    $stmt_insert_inv->bind_param("iiiiss", $product_id_post, $warehouse_id_post, $location_id_post, $quantity_changed_post, $lot_number_post, $expiry_date_post);
                     if(!$stmt_insert_inv->execute()) throw new Exception("Execute insert inventory failed: ".$stmt_insert_inv->error);
                    $stmt_insert_inv->close();
                } else {
                    throw new Exception("Không tìm thấy bản ghi tồn kho để điều chỉnh giảm, hoặc điều chỉnh tăng với số lượng không hợp lệ.");
                }
            }


            // 2. Ghi vào stock_movements
            $stmt_movement = $conn->prepare("INSERT INTO stock_movements (product_id, warehouse_id, to_location_id, quantity_changed, movement_type, notes, user_id)
                                             VALUES (?, ?, ?, ?, ?, ?, ?)");
            if(!$stmt_movement) throw new Exception("Prepare stock movement failed: ".$conn->error);
            $user_id_session = $_SESSION['user_id'];
            $stmt_movement->bind_param("iiiissi", $product_id_post, $warehouse_id_post, $location_id_post, $quantity_changed_post, $adjustment_type_post, $reason_post, $user_id_session);
            if(!$stmt_movement->execute()) throw new Exception("Execute stock movement failed: ".$stmt_movement->error);
            $stmt_movement->close();

            $conn->commit();
            $_SESSION['message'] = "Điều chỉnh tồn kho thành công!";
            $_SESSION['message_type'] = "success";
            header("Location: inventory.php");
            exit();

        } catch (Exception $e) {
            $conn->rollback();
            $_SESSION['message'] = "Lỗi khi điều chỉnh tồn kho: " . $e->getMessage();
            $_SESSION['message_type'] = "danger";
            error_log("Inventory adjustment failed: " . $e->getMessage());
        }
    } else {
        $_SESSION['message'] = "Vui lòng sửa các lỗi sau: <br>" . implode("<br>", $errors);
        $_SESSION['message_type'] = "danger";
    }
}


if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
?>

<div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
    <h1 class="h2"><?php echo htmlspecialchars($page_title); ?></h1>
     <div class="btn-toolbar mb-2 mb-md-0">
        <a href="inventory.php" class="btn btn-outline-secondary">
            <i class="fas fa-arrow-left me-1"></i> Quay lại danh sách tồn kho
        </a>
    </div>
</div>

<?php if (isset($_SESSION['message'])): ?>
    <div class="alert alert-<?php echo $_SESSION['message_type'] === 'success' ? 'success' : 'danger'; ?> alert-dismissible fade show" role="alert">
        <?php echo $_SESSION['message']; unset($_SESSION['message']); unset($_SESSION['message_type']); ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
<?php endif; ?>

<div class="card shadow mb-4">
    <div class="card-header py-3">
        <h6 class="m-0 fw-bold text-primary">Form Điều Chỉnh Tồn Kho</h6>
    </div>
    <div class="card-body">
        <form action="inventory_adjustment_form.php" method="POST">
            <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">

            <div class="row">
                <div class="col-md-6 mb-3">
                    <label for="product_id" class="form-label">Sản phẩm <span class="text-danger">*</span></label>
                    <select class="form-select" id="product_id" name="product_id" required>
                        <option value="">-- Chọn sản phẩm --</option>
                        <?php foreach ($products_options as $prod): ?>
                            <option value="<?php echo $prod['product_id']; ?>">
                                <?php echo htmlspecialchars($prod['sku'] . ' - ' . $prod['product_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6 mb-3">
                    <label for="warehouse_id" class="form-label">Kho <span class="text-danger">*</span></label>
                    <select class="form-select" id="warehouse_id" name="warehouse_id" required>
                        <option value="">-- Chọn kho --</option>
                         <?php foreach ($warehouses_options as $wh): ?>
                            <option value="<?php echo $wh['warehouse_id']; ?>">
                                <?php echo htmlspecialchars($wh['warehouse_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="row">
                <div class="col-md-6 mb-3">
                    <label for="location_id" class="form-label">Vị trí (Nếu có)</label>
                    <select class="form-select" id="location_id" name="location_id">
                        <option value="">-- Chọn vị trí (tải theo kho) --</option>
                        <!-- Cần AJAX để load vị trí dựa trên kho đã chọn -->
                    </select>
                    <small class="form-text text-muted">Để trống nếu không quản lý theo vị trí cụ thể cho sản phẩm này.</small>
                </div>
                 <div class="col-md-3 mb-3">
                    <label for="lot_number" class="form-label">Số lô (Nếu có)</label>
                    <input type="text" class="form-control" id="lot_number" name="lot_number">
                </div>
                <div class="col-md-3 mb-3">
                    <label for="expiry_date" class="form-label">Hạn sử dụng (Nếu có)</label>
                    <input type="date" class="form-control" id="expiry_date" name="expiry_date">
                </div>
            </div>

            <div class="row">
                <div class="col-md-6 mb-3">
                    <label for="adjustment_type" class="form-label">Loại điều chỉnh <span class="text-danger">*</span></label>
                    <select class="form-select" id="adjustment_type" name="adjustment_type" required>
                        <option value="AdjustmentIn">Tăng tồn kho (Nhập điều chỉnh)</option>
                        <option value="AdjustmentOut">Giảm tồn kho (Xuất điều chỉnh)</option>
                    </select>
                </div>
                <div class="col-md-6 mb-3">
                    <label for="quantity_changed" class="form-label">Số lượng điều chỉnh (nhập số dương) <span class="text-danger">*</span></label>
                    <input type="number" class="form-control" id="quantity_changed" name="quantity_changed" min="1" required>
                </div>
            </div>

            <div class="mb-3">
                <label for="reason" class="form-label">Lý do điều chỉnh <span class="text-danger">*</span></label>
                <textarea class="form-control" id="reason" name="reason" rows="3" required></textarea>
            </div>

            <button type="submit" class="btn btn-primary">
                <i class="fas fa-check-circle me-1"></i> Xác nhận Điều chỉnh
            </button>
        </form>
    </div>
</div>
<!-- Script AJAX để load vị trí theo kho -->
<script>
document.addEventListener('DOMContentLoaded', function () {
    const warehouseSelect = document.getElementById('warehouse_id');
    const locationSelect = document.getElementById('location_id');

    if(warehouseSelect && locationSelect) {
        warehouseSelect.addEventListener('change', function () {
            const warehouseId = this.value;
            locationSelect.innerHTML = '<option value="">-- Đang tải vị trí... --</option>'; // Xóa các option cũ

            if (warehouseId) {
                fetch(`ajax_get_locations.php?warehouse_id=${warehouseId}`) // Cần tạo file ajax_get_locations.php
                    .then(response => response.json())
                    .then(data => {
                        locationSelect.innerHTML = '<option value="">-- Chọn vị trí (nếu có) --</option>';
                        if (data.success && data.locations.length > 0) {
                            data.locations.forEach(location => {
                                const option = document.createElement('option');
                                option.value = location.location_id;
                                option.textContent = location.location_code + (location.description ? ' - ' + location.description : '');
                                locationSelect.appendChild(option);
                            });
                        } else if (!data.success) {
                             locationSelect.innerHTML = '<option value="">-- Lỗi tải vị trí --</option>';
                             console.error(data.message);
                        } else {
                            locationSelect.innerHTML = '<option value="">-- Không có vị trí nào cho kho này --</option>';
                        }
                    })
                    .catch(error => {
                        console.error('Error fetching locations:', error);
                        locationSelect.innerHTML = '<option value="">-- Lỗi kết nối --</option>';
                    });
            } else {
                locationSelect.innerHTML = '<option value="">-- Chọn vị trí (tải theo kho) --</option>';
            }
        });
    }
});
</script>

<?php
$conn->close();
require_once 'includes/footer.php';
?>