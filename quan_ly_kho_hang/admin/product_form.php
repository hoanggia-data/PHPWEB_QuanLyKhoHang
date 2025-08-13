<?php
// product_form.php

// 1. BẮT ĐẦU SESSION (NẾU CẦN THIẾT)
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// 2. INCLUDE FILE KẾT NỐI CSDL
require_once '../db_connect.php';

// 3. TOÀN BỘ LOGIC XỬ LÝ FORM SUBMIT (BAO GỒM header())
$form_processed_successfully_prod = false;
$errors_prod = []; // Đổi tên mảng lỗi để tránh xung đột nếu có file khác dùng $errors
$action = $_GET['action'] ?? 'add'; // Xác định action ban đầu từ GET

// Khởi tạo các biến form với giá trị mặc định
$sku = ''; $product_name = ''; $description = ''; $category_id = null; $supplier_id = null;
$unit_of_measure = 'Cái'; $purchase_price = 0.00; $sale_price = 0.00; $image_url = '';
$min_stock_level = 0; $max_stock_level = 0; $barcode = ''; $weight_kg = null; $dimensions_cm = '';
$product_id_edit_for_post = null; // Sẽ lấy từ hidden input khi POST edit

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // Lấy action_type từ hidden input để biết là add hay edit khi POST
    $action_post_prod = $_POST['action_type_prod'] ?? $action;
    $product_id_edit_for_post = isset($_POST['product_id']) ? (int)$_POST['product_id'] : null;

    // Gán lại các giá trị từ POST để hiển thị lại nếu có lỗi
    $sku = trim($_POST['sku'] ?? '');
    $product_name = trim($_POST['product_name'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $category_id = !empty($_POST['category_id']) ? (int)$_POST['category_id'] : null;
    $supplier_id = !empty($_POST['supplier_id']) ? (int)$_POST['supplier_id'] : null;
    $unit_of_measure = trim($_POST['unit_of_measure'] ?? 'Cái');
    $purchase_price = isset($_POST['purchase_price']) ? (float)str_replace(',', '', $_POST['purchase_price']) : 0.00;
    $sale_price = isset($_POST['sale_price']) ? (float)str_replace(',', '', $_POST['sale_price']) : 0.00;
    $min_stock_level = isset($_POST['min_stock_level']) ? (int)$_POST['min_stock_level'] : 0;
    $max_stock_level = isset($_POST['max_stock_level']) ? (int)$_POST['max_stock_level'] : 0;
    $barcode = trim($_POST['barcode'] ?? '');
    $weight_kg = !empty($_POST['weight_kg']) ? (float)$_POST['weight_kg'] : null;
    $dimensions_cm = trim($_POST['dimensions_cm'] ?? '');
    $current_image_url = $_POST['current_image_url'] ?? ''; // Ảnh hiện tại nếu có


    // --- Validate CSRF token ---
    if (!isset($_POST['csrf_token']) || !isset($_SESSION['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $errors_prod[] = 'Lỗi bảo mật CSRF hoặc phiên làm việc đã hết hạn. Vui lòng thử lại.';
    } else {
        // --- Validate dữ liệu ---
        if (empty($sku)) $errors_prod[] = "SKU không được để trống.";
        if (empty($product_name)) $errors_prod[] = "Tên sản phẩm không được để trống.";
        if (empty($unit_of_measure)) $errors_prod[] = "Đơn vị tính không được để trống.";
        if ($purchase_price < 0) $errors_prod[] = "Giá nhập không hợp lệ.";
        if ($sale_price < 0) $errors_prod[] = "Giá bán không hợp lệ.";
        if ($min_stock_level < 0) $errors_prod[] = "Mức tồn kho tối thiểu không hợp lệ.";
        if ($max_stock_level < 0) $errors_prod[] = "Mức tồn kho tối đa không hợp lệ.";
        if ($max_stock_level > 0 && $min_stock_level > $max_stock_level) {
            $errors_prod[] = "Mức tồn kho tối đa phải lớn hơn hoặc bằng mức tồn kho tối thiểu.";
        }

        // Kiểm tra SKU tồn tại (chỉ khi thêm mới hoặc SKU thay đổi khi sửa)
        $sql_check_sku = "SELECT product_id FROM products WHERE sku = ?";
        $params_check_sku = [$sku];
        $types_check_sku = "s";
        if ($action_post_prod === 'edit' && $product_id_edit_for_post) {
            // Lấy SKU cũ từ DB để so sánh, nếu SKU không đổi thì không cần check
            $stmt_get_old_sku = $conn->prepare("SELECT sku FROM products WHERE product_id = ?");
            $old_sku_db = null;
            if ($stmt_get_old_sku) {
                $stmt_get_old_sku->bind_param("i", $product_id_edit_for_post);
                $stmt_get_old_sku->execute();
                $res_old_sku = $stmt_get_old_sku->get_result();
                if($row_old_sku = $res_old_sku->fetch_assoc()) {
                    $old_sku_db = $row_old_sku['sku'];
                }
                $stmt_get_old_sku->close();
            }
            if ($sku === $old_sku_db) { // SKU không đổi, không cần check
                $sql_check_sku = ""; // Bỏ qua kiểm tra
            } else { // SKU thay đổi, cần check và loại trừ chính nó
                $sql_check_sku .= " AND product_id != ?";
                $params_check_sku[] = $product_id_edit_for_post;
                $types_check_sku .= "i";
            }
        }

        if (!empty($sql_check_sku) && empty($errors_prod)) { // Chỉ check DB nếu validation cơ bản OK và có query
            $stmt_check_sku_run = $conn->prepare($sql_check_sku);
            if($stmt_check_sku_run){
                $stmt_check_sku_run->bind_param($types_check_sku, ...$params_check_sku);
                $stmt_check_sku_run->execute();
                if ($stmt_check_sku_run->get_result()->num_rows > 0) {
                    $errors_prod[] = "SKU \"".htmlspecialchars($sku)."\" đã tồn tại.";
                }
                $stmt_check_sku_run->close();
            } else { $errors_prod[] = "Lỗi prepare kiểm tra SKU."; }
        }
    }

    // Xử lý upload ảnh (chỉ khi không có lỗi validation trước đó)
    $uploaded_image_url_final = $current_image_url; // Mặc định giữ ảnh cũ
    if (empty($errors_prod) && isset($_FILES['image_file']) && $_FILES['image_file']['error'] == UPLOAD_ERR_OK) {
        $target_dir = "../uploads/products/";
        if (!is_dir($target_dir)) {
            if (!mkdir($target_dir, 0775, true)) { // Nên dùng 0775 hoặc 0755
                 $errors_prod[] = "Không thể tạo thư mục upload.";
            }
        }

        if (empty($errors_prod)) { // Check lại errors_prod sau khi mkdir
            $image_name = time() . "_" . basename(preg_replace("/[^a-zA-Z0-9.\-\_]/", "_", $_FILES["image_file"]["name"])); // Sanitize filename
            $target_file = $target_dir . $image_name;
            $imageFileType = strtolower(pathinfo($target_file, PATHINFO_EXTENSION));
            $allowed_types = array("jpg", "jpeg", "png", "gif");

            if (!in_array($imageFileType, $allowed_types)) {
                $errors_prod[] = "Chỉ cho phép file ảnh JPG, JPEG, PNG, GIF.";
            } elseif ($_FILES["image_file"]["size"] > 2000000) { // 2MB
                $errors_prod[] = "Kích thước file quá lớn (tối đa 2MB).";
            } else {
                if (move_uploaded_file($_FILES["image_file"]["tmp_name"], $target_file)) {
                    $uploaded_image_url_final = "uploads/products/" . $image_name;
                    if (!empty($current_image_url) && $current_image_url !== $uploaded_image_url_final && file_exists("../" . $current_image_url)) {
                        @unlink("../" . $current_image_url); // @ để tránh warning nếu file không tồn tại
                    }
                } else {
                    $errors_prod[] = "Lỗi khi upload file ảnh. Kiểm tra quyền ghi thư mục uploads.";
                }
            }
        }
    }


    if (empty($errors_prod)) {
        $conn->begin_transaction();
        try {
            if ($action_post_prod === 'add') {
                $sql = "INSERT INTO products (sku, product_name, description, category_id, supplier_id, unit_of_measure, purchase_price, sale_price, image_url, min_stock_level, max_stock_level, barcode, weight_kg, dimensions_cm)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
                $stmt = $conn->prepare($sql);
                if (!$stmt) throw new Exception("Prepare INSERT product failed: " . $conn->error);
                $stmt->bind_param("sssiisddsiisds", $sku, $product_name, $description, $category_id, $supplier_id, $unit_of_measure, $purchase_price, $sale_price, $uploaded_image_url_final, $min_stock_level, $max_stock_level, $barcode, $weight_kg, $dimensions_cm);
            } elseif ($action_post_prod === 'edit' && $product_id_edit_for_post) {
                $sql = "UPDATE products SET sku = ?, product_name = ?, description = ?, category_id = ?, supplier_id = ?, unit_of_measure = ?, purchase_price = ?, sale_price = ?, image_url = ?, min_stock_level = ?, max_stock_level = ?, barcode = ?, weight_kg = ?, dimensions_cm = ?
                        WHERE product_id = ?";
                $stmt = $conn->prepare($sql);
                if (!$stmt) throw new Exception("Prepare UPDATE product failed: " . $conn->error);
                $stmt->bind_param("sssiisddsiisdsi", $sku, $product_name, $description, $category_id, $supplier_id, $unit_of_measure, $purchase_price, $sale_price, $uploaded_image_url_final, $min_stock_level, $max_stock_level, $barcode, $weight_kg, $dimensions_cm, $product_id_edit_for_post);
            }

            if (isset($stmt)) {
                if (!$stmt->execute()) {
                    throw new Exception("Execute " . ($action_post_prod === 'add' ? "INSERT" : "UPDATE") . " product failed: " . $stmt->error);
                }
                $stmt->close();
                $_SESSION['message'] = ($action_post_prod === 'add' ? "Thêm" : "Cập nhật") . " sản phẩm thành công!";
                $_SESSION['message_type'] = "success";
                $form_processed_successfully_prod = true;
            } else {
                 throw new Exception("Statement không được khởi tạo.");
            }

            $conn->commit();

        } catch (Exception $e) {
            $conn->rollback();
            $_SESSION['message'] = "Đã có lỗi CSDL xảy ra: " . $e->getMessage();
            $_SESSION['message_type'] = "danger";
            error_log("Product Form DB Error: " . $e->getMessage());
        }
    }
    // Sau khi xử lý POST, gán $image_url = $uploaded_image_url_final để form hiển thị đúng ảnh (nếu có upload)
    $image_url = $uploaded_image_url_final;
}

// 4. CHUYỂN HƯỚNG NẾU XỬ LÝ FORM THÀNH CÔNG
if ($form_processed_successfully_prod) {
    unset($_SESSION['csrf_token']);
    header("Location: products.php");
    exit();
}

// 5. SAU KHI LOGIC VÀ CHUYỂN HƯỚNG (NẾU CÓ) ĐÃ XONG, MỚI BẮT ĐẦU OUTPUT HTML
$page_title_display_prod = ($action === 'edit' && (isset($_GET['id']) || isset($_POST['product_id']))) ? "Sửa thông tin Sản phẩm" : "Thêm Sản phẩm mới";
$page_title = $page_title_display_prod; // Cho header.php sử dụng

require_once 'includes/header.php';

// 6. LẤY DỮ LIỆU ĐỂ HIỂN THỊ FORM (NẾU LÀ GET REQUEST CHO EDIT, HOẶC NẾU POST CÓ LỖI)
if ($_SERVER["REQUEST_METHOD"] !== "POST" && $action === 'edit' && isset($_GET['id'])) {
    $product_id_get_edit = (int)$_GET['id'];
    $stmt_get_prod = $conn->prepare("SELECT * FROM products WHERE product_id = ?");
    if ($stmt_get_prod) {
        $stmt_get_prod->bind_param("i", $product_id_get_edit);
        $stmt_get_prod->execute();
        $result_prod_data = $stmt_get_prod->get_result();
        if ($prod_data_row = $result_prod_data->fetch_assoc()) {
            $sku = $prod_data_row['sku'];
            $product_name = $prod_data_row['product_name'];
            $description = $prod_data_row['description'];
            $category_id = $prod_data_row['category_id'];
            $supplier_id = $prod_data_row['supplier_id'];
            $unit_of_measure = $prod_data_row['unit_of_measure'];
            $purchase_price = $prod_data_row['purchase_price'];
            $sale_price = $prod_data_row['sale_price'];
            $image_url = $prod_data_row['image_url'];
            $min_stock_level = $prod_data_row['min_stock_level'];
            $max_stock_level = $prod_data_row['max_stock_level'];
            $barcode = $prod_data_row['barcode'];
            $weight_kg = $prod_data_row['weight_kg'];
            $dimensions_cm = $prod_data_row['dimensions_cm'];
        } else {
            $_SESSION['message'] = "Không tìm thấy sản phẩm với ID: " . $product_id_get_edit;
            $_SESSION['message_type'] = "danger";
            // Không chuyển hướng ở đây nữa vì header.php đã được include
        }
        $stmt_get_prod->close();
    } else { $errors_prod[] = "Lỗi khi tải dữ liệu sản phẩm để sửa."; }
}

// Lấy danh sách danh mục và nhà cung cấp (đã có ở đầu file, nhưng để ở đây cho rõ ràng là cần cho form)
$categories = [];
$sql_categories = "SELECT category_id, category_name FROM categories ORDER BY category_name";
$result_categories = $conn->query($sql_categories);
if ($result_categories && $result_categories->num_rows > 0) {
    while ($row = $result_categories->fetch_assoc()) {
        $categories[] = $row;
    }
}

$suppliers = [];
$sql_suppliers = "SELECT supplier_id, supplier_name FROM suppliers ORDER BY supplier_name";
$result_suppliers = $conn->query($sql_suppliers);
if ($result_suppliers && $result_suppliers->num_rows > 0) {
    while ($row = $result_suppliers->fetch_assoc()) {
        $suppliers[] = $row;
    }
}


// Tạo CSRF token MỚI nếu chưa có
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
?>

<!-- BẮT ĐẦU HTML CỦA TRANG -->
<div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
    <h1 class="h2"><?php echo htmlspecialchars($page_title_display_prod); ?></h1>
    <div class="btn-toolbar mb-2 mb-md-0">
        <a href="products.php" class="btn btn-outline-secondary">
            <i class="fas fa-arrow-left me-1"></i> Quay lại danh sách
        </a>
    </div>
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
if (!empty($errors_prod) && $_SERVER["REQUEST_METHOD"] == "POST") {
    echo '<div class="alert alert-danger"><strong>Vui lòng sửa các lỗi sau:</strong><ul>';
    foreach ($errors_prod as $error_item) { // Đổi tên biến để tránh xung đột
        echo '<li>' . htmlspecialchars($error_item) . '</li>';
    }
    echo '</ul></div>';
}
?>

<div class="card shadow mb-4">
    <div class="card-header py-3">
        <h6 class="m-0 fw-bold text-primary">Thông tin sản phẩm</h6>
    </div>
    <div class="card-body">
        <form action="product_form.php?action=<?php echo $action; ?><?php echo (($action === 'edit' && isset($_GET['id'])) ? '&id='.(int)$_GET['id'] : (isset($_POST['product_id']) ? '&id='.(int)$_POST['product_id'] : '')); ?>" method="POST" enctype="multipart/form-data">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
            <input type="hidden" name="action_type_prod" value="<?php echo htmlspecialchars($action); ?>"> <!-- Gửi lại action -->
            <?php if ($action === 'edit' && (isset($_GET['id']) || isset($_POST['product_id']))): ?>
                <input type="hidden" name="product_id" value="<?php echo htmlspecialchars(isset($_GET['id']) ? (int)$_GET['id'] : (int)($_POST['product_id'] ?? '')); ?>">
            <?php endif; ?>
            <input type="hidden" name="current_image_url" value="<?php echo htmlspecialchars($image_url); ?>">

            <div class="row">
                <div class="col-md-4 mb-3">
                    <label for="sku" class="form-label">SKU <span class="text-danger">*</span></label>
                    <input type="text" class="form-control" id="sku" name="sku" value="<?php echo htmlspecialchars($sku); ?>" required>
                </div>
                <div class="col-md-8 mb-3">
                    <label for="product_name" class="form-label">Tên sản phẩm <span class="text-danger">*</span></label>
                    <input type="text" class="form-control" id="product_name" name="product_name" value="<?php echo htmlspecialchars($product_name); ?>" required>
                </div>
            </div>

            <div class="mb-3">
                <label for="description" class="form-label">Mô tả</label>
                <textarea class="form-control" id="description" name="description" rows="3"><?php echo htmlspecialchars($description); ?></textarea>
            </div>

            <div class="row">
                <div class="col-md-6 mb-3">
                    <label for="category_id" class="form-label">Danh mục</label>
                    <select class="form-select" id="category_id" name="category_id">
                        <option value="">-- Chọn danh mục --</option>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?php echo $cat['category_id']; ?>" <?php echo ($category_id == $cat['category_id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($cat['category_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6 mb-3">
                    <label for="supplier_id" class="form-label">Nhà cung cấp</label>
                    <select class="form-select" id="supplier_id" name="supplier_id">
                        <option value="">-- Chọn nhà cung cấp --</option>
                         <?php foreach ($suppliers as $sup): ?>
                            <option value="<?php echo $sup['supplier_id']; ?>" <?php echo ($supplier_id == $sup['supplier_id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($sup['supplier_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="row">
                <div class="col-md-4 mb-3">
                    <label for="unit_of_measure" class="form-label">Đơn vị tính <span class="text-danger">*</span></label>
                    <input type="text" class="form-control" id="unit_of_measure" name="unit_of_measure" value="<?php echo htmlspecialchars($unit_of_measure); ?>" required>
                </div>
                <div class="col-md-4 mb-3">
                    <label for="purchase_price" class="form-label">Giá nhập</label>
                    <input type="text" class="form-control" id="purchase_price" name="purchase_price" value="<?php echo number_format($purchase_price, 0, '.', ''); // Hiển thị không có dấu phẩy khi nhập ?>">
                </div>
                <div class="col-md-4 mb-3">
                    <label for="sale_price" class="form-label">Giá bán</label>
                    <input type="text" class="form-control" id="sale_price" name="sale_price" value="<?php echo number_format($sale_price, 0, '.', ''); // Hiển thị không có dấu phẩy khi nhập ?>">
                </div>
            </div>

             <div class="row">
                <div class="col-md-6 mb-3">
                    <label for="min_stock_level" class="form-label">Tồn kho tối thiểu</label>
                    <input type="number" class="form-control" id="min_stock_level" name="min_stock_level" value="<?php echo htmlspecialchars($min_stock_level); ?>" min="0">
                </div>
                <div class="col-md-6 mb-3">
                    <label for="max_stock_level" class="form-label">Tồn kho tối đa</label>
                    <input type="number" class="form-control" id="max_stock_level" name="max_stock_level" value="<?php echo htmlspecialchars($max_stock_level); ?>" min="0">
                </div>
            </div>

            <div class="row">
                <div class="col-md-6 mb-3">
                    <label for="barcode" class="form-label">Mã vạch (Barcode)</label>
                    <input type="text" class="form-control" id="barcode" name="barcode" value="<?php echo htmlspecialchars($barcode); ?>">
                </div>
                 <div class="col-md-3 mb-3">
                    <label for="weight_kg" class="form-label">Cân nặng (kg)</label>
                    <input type="number" step="0.001" class="form-control" id="weight_kg" name="weight_kg" value="<?php echo htmlspecialchars($weight_kg ?? ''); ?>" min="0">
                </div>
                <div class="col-md-3 mb-3">
                    <label for="dimensions_cm" class="form-label">Kích thước (cm, DxRxC)</label>
                    <input type="text" class="form-control" id="dimensions_cm" name="dimensions_cm" value="<?php echo htmlspecialchars($dimensions_cm); ?>" placeholder="e.g., 20x10x5">
                </div>
            </div>

            <div class="mb-3">
                <label for="image_file" class="form-label">Ảnh sản phẩm</label>
                <input class="form-control" type="file" id="image_file" name="image_file" accept="image/png, image/jpeg, image/gif">
                <?php if ($action === 'edit' && !empty($image_url)): ?>
                    <small class="form-text text-muted">Ảnh hiện tại:</small><br>
                    <img src="../<?php echo htmlspecialchars($image_url); ?>" alt="Product Image" style="max-width: 150px; max-height: 150px; margin-top: 10px; border:1px solid #ddd;">
                <?php endif; ?>
            </div>

            <button type="submit" class="btn btn-primary">
                <i class="fas fa-save me-1"></i> <?php echo ($action === 'edit') ? 'Lưu thay đổi' : 'Thêm sản phẩm'; ?>
            </button>
        </form>
    </div>
</div>

<?php
if(isset($conn) && $conn) $conn->close();
require_once 'includes/footer.php';
?>