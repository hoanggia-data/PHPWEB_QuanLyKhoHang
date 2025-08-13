<?php
// suppliers.php

// 1. BẮT ĐẦU SESSION
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// 2. INCLUDE FILE KẾT NỐI CSDL
require_once '../db_connect.php';

// 3. XỬ LÝ FORM SUBMIT (POST) VÀ CÁC ACTION TỪ GET (DELETE)
$form_processed_successfully_sup = false;
$action_result_message_sup = '';
$action_result_type_sup = '';

// Xử lý khi nhấn nút "Xóa" nhà cung cấp
if (isset($_GET['action']) && $_GET['action'] === 'delete_supplier' && isset($_GET['id']) && isset($_GET['csrf_token'])) {
    if (!isset($_SESSION['csrf_token']) || $_GET['csrf_token'] !== $_SESSION['csrf_token']) {
        $_SESSION['message'] = 'Lỗi bảo mật CSRF hoặc phiên làm việc đã hết hạn.';
        $_SESSION['message_type'] = 'danger';
    } else {
        $supplier_id_delete = (int)$_GET['id'];

        // Kiểm tra ràng buộc (ví dụ: có sản phẩm nào thuộc NCC này không)
        $stmt_check_products_sup = $conn->prepare("SELECT COUNT(*) as count FROM products WHERE supplier_id = ?");
        $product_count_sup = 0;
        if($stmt_check_products_sup){
            $stmt_check_products_sup->bind_param("i", $supplier_id_delete);
            $stmt_check_products_sup->execute();
            $product_count_sup = $stmt_check_products_sup->get_result()->fetch_assoc()['count'];
            $stmt_check_products_sup->close();
        }
        // Bạn có thể thêm kiểm tra trong purchase_orders nếu cần

        if ($product_count_sup > 0) {
            $_SESSION['message'] = "Không thể xóa nhà cung cấp này vì vẫn còn sản phẩm được cung cấp bởi họ.";
            $_SESSION['message_type'] = "warning";
        } else {
            $stmt_delete_sup = $conn->prepare("DELETE FROM suppliers WHERE supplier_id = ?");
            if ($stmt_delete_sup) {
                $stmt_delete_sup->bind_param("i", $supplier_id_delete);
                if ($stmt_delete_sup->execute()) {
                    $_SESSION['message'] = "Xóa nhà cung cấp thành công!";
                    $_SESSION['message_type'] = "success";
                } else {
                    $_SESSION['message'] = "Lỗi khi xóa nhà cung cấp: " . $stmt_delete_sup->error;
                    $_SESSION['message_type'] = "danger";
                    error_log("Execute delete supplier failed: " . $stmt_delete_sup->error);
                }
                $stmt_delete_sup->close();
            } else {
                 $_SESSION['message'] = "Lỗi prepare khi xóa nhà cung cấp: " . $conn->error;
                 $_SESSION['message_type'] = "danger";
                 error_log("Prepare delete supplier failed: " . $conn->error);
            }
        }
    }
    unset($_SESSION['csrf_token']);
    header("Location: suppliers.php");
    exit();
}

// Khởi tạo các biến cho form
$edit_mode_supplier = false;
$supplier_id_edit = null;
$supplier_name_edit = '';
$contact_person_edit = '';
$email_edit = '';
$phone_number_edit = '';
$address_edit = '';

// Xử lý form thêm/sửa nhà cung cấp (POST request)
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    if (!isset($_POST['csrf_token']) || !isset($_SESSION['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $action_result_message_sup = 'Lỗi bảo mật CSRF hoặc phiên làm việc đã hết hạn.';
        $action_result_type_sup = 'danger';
    } else {
        $supplier_name_post = trim($_POST['supplier_name']);
        $contact_person_post = trim($_POST['contact_person']);
        $email_input_post = trim($_POST['email']); // Giữ lại giá trị gốc để hiển thị nếu không hợp lệ
        $email_post_valid = filter_var($email_input_post, FILTER_VALIDATE_EMAIL);
        $phone_number_post = trim($_POST['phone_number']);
        $address_post = trim($_POST['address']);
        $supplier_id_hidden = isset($_POST['supplier_id']) ? (int)$_POST['supplier_id'] : null;

        $errors_supplier_form = []; // Đổi tên mảng lỗi để tránh xung đột
        if (empty($supplier_name_post)) {
            $errors_supplier_form[] = "Tên nhà cung cấp không được để trống.";
        }
        if (!empty($email_input_post) && !$email_post_valid) {
            $errors_supplier_form[] = "Địa chỉ email không hợp lệ.";
        }
        // Email hợp lệ sẽ được gán vào $email_to_save
        $email_to_save = $email_post_valid ? $email_post_valid : null; // Nếu email không hợp lệ hoặc trống, lưu null

        // Kiểm tra tên NCC tồn tại
        if (empty($errors_supplier_form)) {
            $sql_check_name_sup_form = "SELECT supplier_id FROM suppliers WHERE supplier_name = ?";
            $params_check_sup_form = [$supplier_name_post];
            $types_check_sup_form = "s";
            if ($supplier_id_hidden) {
                $sql_check_name_sup_form .= " AND supplier_id != ?";
                $params_check_sup_form[] = $supplier_id_hidden;
                $types_check_sup_form .= "i";
            }
            $stmt_check_name_sup_form = $conn->prepare($sql_check_name_sup_form);
            if($stmt_check_name_sup_form){
                $stmt_check_name_sup_form->bind_param($types_check_sup_form, ...$params_check_sup_form);
                $stmt_check_name_sup_form->execute();
                if ($stmt_check_name_sup_form->get_result()->num_rows > 0) {
                    $errors_supplier_form[] = "Tên nhà cung cấp đã tồn tại.";
                }
                $stmt_check_name_sup_form->close();
            } else { $errors_supplier_form[] = "Lỗi prepare kiểm tra tên NCC.";}
        }


        if (empty($errors_supplier_form)) {
            if ($supplier_id_hidden) { // Chế độ sửa
                $stmt = $conn->prepare("UPDATE suppliers SET supplier_name = ?, contact_person = ?, email = ?, phone_number = ?, address = ? WHERE supplier_id = ?");
                if(!$stmt){ /* lỗi prepare */ $action_result_message_sup = "Lỗi prepare (sửa NCC): ".$conn->error; $action_result_type_sup="danger";}
                else $stmt->bind_param("sssssi", $supplier_name_post, $contact_person_post, $email_to_save, $phone_number_post, $address_post, $supplier_id_hidden);
                $action_msg_sup_form = "Cập nhật";
            } else { // Chế độ thêm
                $stmt = $conn->prepare("INSERT INTO suppliers (supplier_name, contact_person, email, phone_number, address) VALUES (?, ?, ?, ?, ?)");
                if(!$stmt){ /* lỗi prepare */ $action_result_message_sup = "Lỗi prepare (thêm NCC): ".$conn->error; $action_result_type_sup="danger";}
                else $stmt->bind_param("sssss", $supplier_name_post, $contact_person_post, $email_to_save, $phone_number_post, $address_post);
                $action_msg_sup_form = "Thêm";
            }

            if (isset($stmt) && $stmt->execute()) {
                $_SESSION['message'] = $action_msg_sup_form . " nhà cung cấp thành công!";
                $_SESSION['message_type'] = "success";
                $form_processed_successfully_sup = true;
            } elseif(isset($stmt)) {
                $action_result_message_sup = "Lỗi khi " . strtolower($action_msg_sup_form) . " nhà cung cấp: " . $stmt->error;
                $action_result_type_sup = "danger";
                error_log("Execute failed in suppliers.php (POST): " . $stmt->error);
            }
            if(isset($stmt)) $stmt->close();
        } else {
            // Gán lại message nếu có lỗi validation
            $action_result_message_sup = "Vui lòng sửa các lỗi sau: <br>" . implode("<br>", $errors_supplier_form);
            $action_result_type_sup = "danger";
        }
    }
    // Giữ lại giá trị đã nhập để hiển thị lại form nếu có lỗi và không redirect
    if(!$form_processed_successfully_sup){
        $supplier_name_edit = $supplier_name_post ?? '';
        $contact_person_edit = $contact_person_post ?? '';
        $email_edit = $email_input_post ?? ''; // Giữ giá trị gốc người dùng nhập
        $phone_number_edit = $phone_number_post ?? '';
        $address_edit = $address_post ?? '';
        $edit_mode_supplier = (bool)$supplier_id_hidden;
        $supplier_id_edit = $supplier_id_hidden;
    }
}

// 4. CHUYỂN HƯỚNG NẾU XỬ LÝ POST THÀNH CÔNG
if ($form_processed_successfully_sup) {
    unset($_SESSION['csrf_token']);
    header("Location: suppliers.php");
    exit();
}

// 5. SAU KHI LOGIC VÀ CHUYỂN HƯỚNG (NẾU CÓ) ĐÃ XONG, MỚI BẮT ĐẦU OUTPUT HTML
$page_title_for_header_sup = "Quản lý Nhà Cung Cấp";
$page_title = $page_title_for_header_sup;

require_once 'includes/header.php';

// 6. LẤY DỮ LIỆU CHO FORM (NẾU LÀ GET EDIT, HOẶC POST CÓ LỖI THÌ BIẾN ĐÃ ĐƯỢC GÁN Ở TRÊN)
// Xử lý khi nhấn nút "Sửa" nhà cung cấp (GET request)
if ($_SERVER["REQUEST_METHOD"] !== "POST" && isset($_GET['action']) && $_GET['action'] === 'edit_supplier' && isset($_GET['id'])) {
    $supplier_id_edit_get = (int)$_GET['id'];
    $stmt_edit_sup_get = $conn->prepare("SELECT * FROM suppliers WHERE supplier_id = ?");
    if ($stmt_edit_sup_get) {
        $stmt_edit_sup_get->bind_param("i", $supplier_id_edit_get);
        $stmt_edit_sup_get->execute();
        $result_edit_sup_get = $stmt_edit_sup_get->get_result();
        if ($sup_data_get = $result_edit_sup_get->fetch_assoc()) {
            $supplier_name_edit = $sup_data_get['supplier_name'];
            $contact_person_edit = $sup_data_get['contact_person'];
            $email_edit = $sup_data_get['email'];
            $phone_number_edit = $sup_data_get['phone_number'];
            $address_edit = $sup_data_get['address'];
            $supplier_id_edit = $supplier_id_edit_get; // Gán ID cho form sửa
            $edit_mode_supplier = true;
        } else {
            $action_result_message_sup = "Không tìm thấy nhà cung cấp để sửa.";
            $action_result_type_sup = "danger";
        }
        $stmt_edit_sup_get->close();
    } else {
        $action_result_message_sup = "Lỗi prepare khi tải nhà cung cấp sửa: " . $conn->error;
        $action_result_type_sup = "danger";
    }
}

// Lấy danh sách nhà cung cấp (cho bảng hiển thị)
$suppliers = [];
$sql_suppliers_list = "SELECT * FROM suppliers ORDER BY supplier_name ASC";
$result_suppliers_list = $conn->query($sql_suppliers_list);
if ($result_suppliers_list && $result_suppliers_list->num_rows > 0) {
    while ($row_sup_list = $result_suppliers_list->fetch_assoc()) {
        $suppliers[] = $row_sup_list;
    }
}

// Tạo CSRF token MỚI nếu chưa có
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
?>

<div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
    <h1 class="h2"><?php echo htmlspecialchars($page_title_for_header_sup); ?></h1>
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
if ($action_result_message_sup): ?>
    <div class="alert alert-<?php echo $action_result_type_sup === 'success' ? 'success' : 'danger'; ?> alert-dismissible fade show" role="alert">
        <?php echo $action_result_message_sup; // Message này có thể chứa HTML (<br>) nên không dùng htmlspecialchars ở đây ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
<?php endif; ?>

<div class="row">
    <!-- Form thêm/sửa nhà cung cấp -->
    <div class="col-md-4">
        <div class="card shadow mb-4">
            <div class="card-header py-3">
                <h6 class="m-0 fw-bold text-primary"><?php echo $edit_mode_supplier ? 'Sửa Nhà Cung Cấp' : 'Thêm Nhà Cung Cấp mới'; ?></h6>
            </div>
            <div class="card-body">
                <form action="suppliers.php<?php echo ($edit_mode_supplier && $supplier_id_edit) ? '?action=edit_supplier&id='.$supplier_id_edit : ''; ?>" method="POST">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                    <?php if ($edit_mode_supplier && $supplier_id_edit): ?>
                        <input type="hidden" name="supplier_id" value="<?php echo $supplier_id_edit; ?>">
                    <?php endif; ?>

                    <div class="mb-3">
                        <label for="supplier_name" class="form-label">Tên Nhà Cung Cấp <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="supplier_name" name="supplier_name"
                               value="<?php echo htmlspecialchars($supplier_name_edit); ?>" required>
                    </div>
                    <div class="mb-3">
                        <label for="contact_person" class="form-label">Người liên hệ</label>
                        <input type="text" class="form-control" id="contact_person" name="contact_person"
                               value="<?php echo htmlspecialchars($contact_person_edit); ?>">
                    </div>
                    <div class="mb-3">
                        <label for="email" class="form-label">Email</label>
                        <input type="text" class="form-control" id="email" name="email"
                               value="<?php echo htmlspecialchars($email_edit); ?>">
                    </div>
                     <div class="mb-3">
                        <label for="phone_number" class="form-label">Số điện thoại</label>
                        <input type="text" class="form-control" id="phone_number" name="phone_number"
                               value="<?php echo htmlspecialchars($phone_number_edit); ?>">
                    </div>
                    <div class="mb-3">
                        <label for="address" class="form-label">Địa chỉ</label>
                        <textarea class="form-control" id="address" name="address" rows="3"><?php echo htmlspecialchars($address_edit); ?></textarea>
                    </div>

                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save me-1"></i> <?php echo $edit_mode_supplier ? 'Lưu thay đổi' : 'Thêm NCC'; ?>
                    </button>
                    <?php if ($edit_mode_supplier): ?>
                        <a href="suppliers.php" class="btn btn-secondary ms-2">Hủy sửa</a>
                    <?php endif; ?>
                </form>
            </div>
        </div>
    </div>

    <!-- Danh sách nhà cung cấp -->
    <div class="col-md-8">
        <div class="card shadow mb-4">
            <div class="card-header py-3">
                <h6 class="m-0 fw-bold text-primary">Danh sách Nhà Cung Cấp</h6>
            </div>
            <div class="card-body">
                <?php if (!empty($suppliers)): ?>
                    <div class="table-responsive">
                        <table class="table table-bordered table-hover" width="100%" cellspacing="0">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Tên NCC</th>
                                    <th>Người liên hệ</th>
                                    <th>Email</th>
                                    <th>Điện thoại</th>
                                    <th>Địa chỉ</th>
                                    <th class="text-center">Hành động</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($suppliers as $supplier_item): // Đổi tên biến để tránh xung đột ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($supplier_item['supplier_id']); ?></td>
                                        <td><?php echo htmlspecialchars($supplier_item['supplier_name']); ?></td>
                                        <td><?php echo htmlspecialchars($supplier_item['contact_person'] ?? 'N/A'); ?></td>
                                        <td><?php echo htmlspecialchars($supplier_item['email'] ?? 'N/A'); ?></td>
                                        <td><?php echo htmlspecialchars($supplier_item['phone_number'] ?? 'N/A'); ?></td>
                                        <td><?php echo nl2br(htmlspecialchars(substr($supplier_item['address'] ?? '', 0, 50))) . (strlen($supplier_item['address'] ?? '') > 50 ? '...' : ''); ?></td>
                                        <td class="text-center">
                                            <a href="suppliers.php?action=edit_supplier&id=<?php echo $supplier_item['supplier_id']; ?>" class="btn btn-warning btn-sm" title="Sửa">
                                                <i class="fas fa-edit"></i>
                                            </a>
                                            <a href="suppliers.php?action=delete_supplier&id=<?php echo $supplier_item['supplier_id']; ?>&csrf_token=<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>"
                                               class="btn btn-danger btn-sm" title="Xóa"
                                               onclick="return confirm('Bạn có chắc chắn muốn xóa nhà cung cấp này?');">
                                                <i class="fas fa-trash-alt"></i>
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <p class="text-center">Chưa có nhà cung cấp nào.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php
if(isset($conn) && $conn) $conn->close();
require_once 'includes/footer.php';
?>