<?php
// categories.php

// 1. BẮT ĐẦU SESSION
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// 2. INCLUDE FILE KẾT NỐI CSDL
require_once '../db_connect.php';

// 3. XỬ LÝ FORM SUBMIT (POST) VÀ CÁC ACTION TỪ GET (DELETE)
$form_processed_successfully_cat = false; // Cờ cho POST request
$action_result_message = ''; // Thông báo chung cho các action
$action_result_type = '';

// Xử lý khi nhấn nút "Xóa" (GET request có thể gọi header())
if (isset($_GET['action']) && $_GET['action'] === 'delete' && isset($_GET['id']) && isset($_GET['csrf_token'])) {
    if (!isset($_SESSION['csrf_token']) || $_GET['csrf_token'] !== $_SESSION['csrf_token']) {
        $_SESSION['message'] = 'Lỗi bảo mật CSRF hoặc phiên làm việc đã hết hạn.';
        $_SESSION['message_type'] = 'danger';
    } else {
        $category_id_delete = (int)$_GET['id'];

        // Kiểm tra ràng buộc
        $stmt_check_products = $conn->prepare("SELECT COUNT(*) as count FROM products WHERE category_id = ?");
        $product_count = 0;
        if ($stmt_check_products) {
            $stmt_check_products->bind_param("i", $category_id_delete);
            $stmt_check_products->execute();
            $product_count = $stmt_check_products->get_result()->fetch_assoc()['count'];
            $stmt_check_products->close();
        }

        $stmt_check_children = $conn->prepare("SELECT COUNT(*) as count FROM categories WHERE parent_category_id = ?");
        $children_count = 0;
        if($stmt_check_children){
            $stmt_check_children->bind_param("i", $category_id_delete);
            $stmt_check_children->execute();
            $children_count = $stmt_check_children->get_result()->fetch_assoc()['count'];
            $stmt_check_children->close();
        }

        if ($product_count > 0) {
            $_SESSION['message'] = "Không thể xóa danh mục này vì vẫn còn sản phẩm thuộc danh mục.";
            $_SESSION['message_type'] = "warning";
        } elseif ($children_count > 0) {
            $_SESSION['message'] = "Không thể xóa danh mục này vì vẫn còn danh mục con. Vui lòng xóa hoặc di chuyển các danh mục con trước.";
            $_SESSION['message_type'] = "warning";
        } else {
            $stmt_delete = $conn->prepare("DELETE FROM categories WHERE category_id = ?");
            if ($stmt_delete) {
                $stmt_delete->bind_param("i", $category_id_delete);
                if ($stmt_delete->execute()) {
                    $_SESSION['message'] = "Xóa danh mục thành công!";
                    $_SESSION['message_type'] = "success";
                } else {
                    $_SESSION['message'] = "Lỗi khi xóa danh mục: " . $stmt_delete->error;
                    $_SESSION['message_type'] = "danger";
                    error_log("Execute delete category failed: " . $stmt_delete->error);
                }
                $stmt_delete->close();
            } else {
                $_SESSION['message'] = "Lỗi prepare khi xóa danh mục: " . $conn->error;
                $_SESSION['message_type'] = "danger";
                error_log("Prepare delete category failed: " . $conn->error);
            }
        }
    }
    unset($_SESSION['csrf_token']); // Xóa token sau khi sử dụng
    header("Location: categories.php"); // Chuyển hướng sau khi xử lý delete
    exit();
}


// Khởi tạo các biến cho form (sẽ được gán lại nếu là POST hoặc GET edit)
$edit_mode = false;
$category_id_edit = null;
$category_name_edit = '';
$description_edit = '';
$parent_category_id_edit = null;

// Xử lý form thêm/sửa (POST request)
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    if (!isset($_POST['csrf_token']) || !isset($_SESSION['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        // Gán lỗi vào biến tạm thay vì session để hiển thị ngay trên form
        $action_result_message = 'Lỗi bảo mật CSRF hoặc phiên làm việc đã hết hạn.';
        $action_result_type = 'danger';
    } else {
        $category_name_post = trim($_POST['category_name']);
        $description_post = trim($_POST['description']);
        $parent_id_post = !empty($_POST['parent_category_id']) ? (int)$_POST['parent_category_id'] : null;
        $category_id_hidden = isset($_POST['category_id']) ? (int)$_POST['category_id'] : null; // ID của danh mục đang sửa

        if (empty($category_name_post)) {
            $action_result_message = "Tên danh mục không được để trống.";
            $action_result_type = "danger";
        } else {
            // Kiểm tra tên danh mục tồn tại
            $sql_check_name = "SELECT category_id FROM categories WHERE category_name = ?";
            $params_check = [$category_name_post];
            $types_check = "s";
            if ($category_id_hidden) { // Nếu là edit, loại trừ chính nó
                $sql_check_name .= " AND category_id != ?";
                $params_check[] = $category_id_hidden;
                $types_check .= "i";
            }
            $stmt_check_name = $conn->prepare($sql_check_name);
            $stmt_check_name->bind_param($types_check, ...$params_check);
            $stmt_check_name->execute();
            if ($stmt_check_name->get_result()->num_rows > 0) {
                $action_result_message = "Tên danh mục đã tồn tại.";
                $action_result_type = "danger";
            } else {
                if ($category_id_hidden) { // Chế độ sửa
                    $stmt = $conn->prepare("UPDATE categories SET category_name = ?, description = ?, parent_category_id = ? WHERE category_id = ?");
                    if(!$stmt) { /* lỗi prepare */ $action_result_message = "Lỗi prepare (sửa): ".$conn->error; $action_result_type="danger";}
                    else $stmt->bind_param("ssii", $category_name_post, $description_post, $parent_id_post, $category_id_hidden);
                    $action_msg = "Cập nhật";
                } else { // Chế độ thêm
                    $stmt = $conn->prepare("INSERT INTO categories (category_name, description, parent_category_id) VALUES (?, ?, ?)");
                    if(!$stmt) { /* lỗi prepare */ $action_result_message = "Lỗi prepare (thêm): ".$conn->error; $action_result_type="danger";}
                    else $stmt->bind_param("ssi", $category_name_post, $description_post, $parent_id_post);
                    $action_msg = "Thêm";
                }

                if (isset($stmt) && $stmt->execute()) {
                    $_SESSION['message'] = $action_msg . " danh mục thành công!"; // Dùng session để thông báo sau redirect
                    $_SESSION['message_type'] = "success";
                    $form_processed_successfully_cat = true; // Đánh dấu thành công để chuyển hướng
                } elseif(isset($stmt)) {
                    $action_result_message = "Lỗi khi " . strtolower($action_msg) . " danh mục: " . $stmt->error;
                    $action_result_type = "danger";
                    error_log("Execute failed in categories.php (POST): " . $stmt->error);
                }
                if(isset($stmt)) $stmt->close();
            }
            $stmt_check_name->close();
        }
    }
    // Giữ lại giá trị đã nhập để hiển thị lại form nếu có lỗi và không redirect
    if(!$form_processed_successfully_cat){
        $category_name_edit = $category_name_post ?? '';
        $description_edit = $description_post ?? '';
        $parent_category_id_edit = $parent_id_post ?? null;
        $edit_mode = (bool)$category_id_hidden;
        $category_id_edit = $category_id_hidden;
    }
}

// 4. CHUYỂN HƯỚNG NẾU XỬ LÝ POST THÀNH CÔNG
if ($form_processed_successfully_cat) {
    unset($_SESSION['csrf_token']);
    header("Location: categories.php");
    exit();
}


// 5. SAU KHI LOGIC VÀ CHUYỂN HƯỚNG (NẾU CÓ) ĐÃ XONG, MỚI BẮT ĐẦU OUTPUT HTML
$page_title_for_header = "Quản lý Danh mục Sản phẩm";
$page_title = $page_title_for_header; // Cho header.php sử dụng

require_once 'includes/header.php';


// 6. LẤY DỮ LIỆU CHO FORM (NẾU LÀ GET EDIT, HOẶC POST CÓ LỖI THÌ BIẾN ĐÃ ĐƯỢC GÁN Ở TRÊN)
// Xử lý khi nhấn nút "Sửa" (GET request)
if ($_SERVER["REQUEST_METHOD"] !== "POST" && isset($_GET['action']) && $_GET['action'] === 'edit' && isset($_GET['id'])) {
    $category_id_edit_get = (int)$_GET['id'];
    $stmt_edit_get = $conn->prepare("SELECT * FROM categories WHERE category_id = ?");
    if ($stmt_edit_get) {
        $stmt_edit_get->bind_param("i", $category_id_edit_get);
        $stmt_edit_get->execute();
        $result_edit_get = $stmt_edit_get->get_result();
        if ($cat_data_get = $result_edit_get->fetch_assoc()) {
            $category_name_edit = $cat_data_get['category_name'];
            $description_edit = $cat_data_get['description'];
            $parent_category_id_edit = $cat_data_get['parent_category_id'];
            $category_id_edit = $category_id_edit_get; // Gán ID cho form sửa
            $edit_mode = true;
        } else {
            // Không tìm thấy, set message để hiển thị trên trang (không redirect ở đây)
            $action_result_message = "Không tìm thấy danh mục để sửa.";
            $action_result_type = "danger";
        }
        $stmt_edit_get->close();
    } else {
        $action_result_message = "Lỗi prepare khi tải danh mục sửa: " . $conn->error;
        $action_result_type = "danger";
    }
}

// Lấy danh sách danh mục (cho bảng hiển thị)
$categories = [];
$sql_categories_list = "SELECT c.*, p.category_name as parent_name
                   FROM categories c
                   LEFT JOIN categories p ON c.parent_category_id = p.category_id
                   ORDER BY c.category_name ASC";
$result_categories_list = $conn->query($sql_categories_list);
if ($result_categories_list && $result_categories_list->num_rows > 0) {
    while ($row_list = $result_categories_list->fetch_assoc()) {
        $categories[] = $row_list;
    }
}

// Lấy danh sách danh mục cha tiềm năng (cho dropdown trong form)
$parent_categories_options = [];
$sql_parent_opts = "SELECT category_id, category_name FROM categories ORDER BY category_name ASC";
$result_parent_opts = $conn->query($sql_parent_opts);
if ($result_parent_opts && $result_parent_opts->num_rows > 0) {
    while($row_opts = $result_parent_opts->fetch_assoc()){
        $parent_categories_options[] = $row_opts;
    }
}

// Tạo CSRF token MỚI nếu chưa có
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
?>

<div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
    <h1 class="h2"><?php echo htmlspecialchars($page_title_for_header); ?></h1>
</div>

<?php
// Hiển thị thông báo từ session (sau redirect)
if (isset($_SESSION['message']) && isset($_SESSION['message_type'])) {
    echo '<div class="alert alert-' . ($_SESSION['message_type'] === 'success' ? 'success' : 'danger') . ' alert-dismissible fade show" role="alert">';
    echo htmlspecialchars($_SESSION['message']);
    echo '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>';
    echo '</div>';
    unset($_SESSION['message']);
    unset($_SESSION['message_type']);
}
// Hiển thị thông báo từ action (nếu có lỗi và không redirect)
if ($action_result_message): ?>
    <div class="alert alert-<?php echo $action_result_type === 'success' ? 'success' : 'danger'; ?> alert-dismissible fade show" role="alert">
        <?php echo htmlspecialchars($action_result_message); ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
<?php endif; ?>

<div class="row">
    <!-- Form thêm/sửa danh mục -->
    <div class="col-md-4">
        <div class="card shadow mb-4">
            <div class="card-header py-3">
                <h6 class="m-0 fw-bold text-primary"><?php echo $edit_mode ? 'Sửa Danh mục' : 'Thêm Danh mục mới'; ?></h6>
            </div>
            <div class="card-body">
                <form action="categories.php<?php echo ($edit_mode && $category_id_edit) ? '?action=edit&id='.$category_id_edit : ''; ?>" method="POST">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                    <?php if ($edit_mode && $category_id_edit): ?>
                        <input type="hidden" name="category_id" value="<?php echo $category_id_edit; ?>">
                    <?php endif; ?>

                    <div class="mb-3">
                        <label for="category_name" class="form-label">Tên Danh mục <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="category_name" name="category_name"
                               value="<?php echo htmlspecialchars($category_name_edit); ?>" required>
                    </div>
                    <div class="mb-3">
                        <label for="description" class="form-label">Mô tả</label>
                        <textarea class="form-control" id="description" name="description" rows="3"><?php echo htmlspecialchars($description_edit); ?></textarea>
                    </div>
                    <div class="mb-3">
                        <label for="parent_category_id" class="form-label">Danh mục cha</label>
                        <select class="form-select" id="parent_category_id" name="parent_category_id">
                            <option value="">-- Không có --</option>
                            <?php foreach ($parent_categories_options as $parent_cat): ?>
                                <?php if (!$edit_mode || ($edit_mode && $parent_cat['category_id'] != $category_id_edit)): // Không cho chọn chính nó làm cha ?>
                                <option value="<?php echo $parent_cat['category_id']; ?>"
                                        <?php echo ($parent_category_id_edit == $parent_cat['category_id']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($parent_cat['category_name']); ?>
                                </option>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save me-1"></i> <?php echo $edit_mode ? 'Lưu thay đổi' : 'Thêm Danh mục'; ?>
                    </button>
                    <?php if ($edit_mode): ?>
                        <a href="categories.php" class="btn btn-secondary ms-2">Hủy sửa</a>
                    <?php endif; ?>
                </form>
            </div>
        </div>
    </div>

    <!-- Danh sách danh mục -->
    <div class="col-md-8">
        <div class="card shadow mb-4">
            <div class="card-header py-3">
                <h6 class="m-0 fw-bold text-primary">Danh sách Danh mục</h6>
            </div>
            <div class="card-body">
                <?php if (!empty($categories)): ?>
                    <div class="table-responsive">
                        <table class="table table-bordered table-hover" width="100%" cellspacing="0">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Tên Danh mục</th>
                                    <th>Danh mục cha</th>
                                    <th>Mô tả</th>
                                    <th class="text-center">Hành động</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($categories as $category): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($category['category_id']); ?></td>
                                        <td><?php echo htmlspecialchars($category['category_name']); ?></td>
                                        <td><?php echo htmlspecialchars($category['parent_name'] ?? 'N/A'); ?></td>
                                        <td><?php echo nl2br(htmlspecialchars(substr($category['description'] ?? '', 0, 50))) . (strlen($category['description'] ?? '') > 50 ? '...' : ''); ?></td>
                                        <td class="text-center">
                                            <a href="categories.php?action=edit&id=<?php echo $category['category_id']; ?>" class="btn btn-warning btn-sm" title="Sửa">
                                                <i class="fas fa-edit"></i>
                                            </a>
                                            <a href="categories.php?action=delete&id=<?php echo $category['category_id']; ?>&csrf_token=<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>"
                                               class="btn btn-danger btn-sm" title="Xóa"
                                               onclick="return confirm('Bạn có chắc chắn muốn xóa danh mục này?');">
                                                <i class="fas fa-trash-alt"></i>
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <p class="text-center">Chưa có danh mục nào.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php
if(isset($conn) && $conn) $conn->close(); // Đóng kết nối ở cuối
require_once 'includes/footer.php';
?>