<?php
// user_form.php

// 1. BẮT ĐẦU SESSION (NẾU CẦN THIẾT VÀ CHƯA CÓ TRONG header.php SAU NÀY)
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// 2. INCLUDE FILE KẾT NỐI CSDL
require_once '../db_connect.php';

// 3. TOÀN BỘ LOGIC XỬ LÝ FORM SUBMIT (BAO GỒM header())
$form_processed_successfully = false;
$errors = [];
$username = ''; $full_name = ''; $email = ''; $is_active = true; $user_role_ids = []; $action = $_GET['action'] ?? 'add';

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $action_post = $_POST['action_type'] ?? $action;

    $username = trim($_POST['username'] ?? '');
    $full_name = trim($_POST['full_name'] ?? '');
    $email = trim($_POST['email'] ?? ''); // Sẽ validate sau
    $password_post = $_POST['password'] ?? ''; // Để trống nếu không muốn thay đổi khi edit
    $confirm_password_post = $_POST['confirm_password'] ?? '';
    $is_active = isset($_POST['is_active']);
    $user_role_ids_post = $_POST['roles'] ?? []; // Lưu vào biến tạm thời

    // --- Validate CSRF token ---
    if (!isset($_POST['csrf_token']) || !isset($_SESSION['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $errors[] = 'Lỗi bảo mật CSRF hoặc phiên làm việc đã hết hạn. Vui lòng thử lại.';
    } else {
        // --- Validate dữ liệu ---
        if (empty($username)) { $errors[] = "Tên đăng nhập không được để trống."; }
        if (empty($full_name)) { $errors[] = "Họ và tên không được để trống."; }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { $errors[] = "Địa chỉ email không hợp lệ."; }

        $user_id_for_check = null;
        if ($action_post === 'edit' && isset($_POST['user_id'])) {
            $user_id_for_check = (int)$_POST['user_id'];
        }

        // Kiểm tra username tồn tại (chỉ khi thêm mới, vì username là readonly khi edit)
        if ($action_post === 'add') {
            $stmt_check_username = $conn->prepare("SELECT user_id FROM users WHERE username = ?");
            if ($stmt_check_username) {
                $stmt_check_username->bind_param("s", $username);
                $stmt_check_username->execute();
                if ($stmt_check_username->get_result()->num_rows > 0) {
                    $errors[] = "Tên đăng nhập đã tồn tại.";
                }
                $stmt_check_username->close();
            } else { $errors[] = "Lỗi prepare kiểm tra username."; }
        }

        // Kiểm tra email tồn tại (trừ chính user đó khi edit)
        $sql_check_email = "SELECT user_id FROM users WHERE email = ?";
        $params_check_email = [$email];
        $types_check_email = "s";
        if ($action_post === 'edit' && $user_id_for_check) {
            $sql_check_email .= " AND user_id != ?";
            $params_check_email[] = $user_id_for_check;
            $types_check_email .= "i";
        }
        $stmt_check_email = $conn->prepare($sql_check_email);
        if ($stmt_check_email) {
            $stmt_check_email->bind_param($types_check_email, ...$params_check_email);
            $stmt_check_email->execute();
            if ($stmt_check_email->get_result()->num_rows > 0) {
                $errors[] = "Địa chỉ email đã được sử dụng.";
            }
            $stmt_check_email->close();
        } else { $errors[] = "Lỗi prepare kiểm tra email."; }


        if ($action_post === 'add' && empty($password_post)) {
            $errors[] = "Mật khẩu không được để trống khi thêm mới.";
        }
        if (!empty($password_post) && $password_post !== $confirm_password_post) {
            $errors[] = "Mật khẩu và xác nhận mật khẩu không khớp.";
        }
        if (empty($user_role_ids_post)) { // Kiểm tra biến tạm
            $errors[] = "Vui lòng chọn ít nhất một vai trò cho người dùng.";
        }
    }


    if (empty($errors)) {
        $conn->begin_transaction();
        try {
            if ($action_post === 'add') {
                $hashed_password = password_hash($password_post, PASSWORD_DEFAULT);
                $stmt_insert = $conn->prepare("INSERT INTO users (username, password_hash, full_name, email, is_active) VALUES (?, ?, ?, ?, ?)");
                if (!$stmt_insert) throw new Exception("Prepare INSERT user failed: " . $conn->error);
                $is_active_int = $is_active ? 1 : 0;
                $stmt_insert->bind_param("ssssi", $username, $hashed_password, $full_name, $email, $is_active_int);
                if (!$stmt_insert->execute()) throw new Exception("Execute INSERT user failed: " . $stmt_insert->error);
                $current_user_id = $conn->insert_id;
                $stmt_insert->close();
                $_SESSION['message'] = "Thêm người dùng thành công!";

            } elseif ($action_post === 'edit' && $user_id_for_check) {
                $sql_update_user = "UPDATE users SET full_name = ?, email = ?, is_active = ?";
                $params_types_update = "ssi";
                $is_active_int_update = $is_active ? 1 : 0;
                $params_values_update = [$full_name, $email, $is_active_int_update];

                if (!empty($password_post)) {
                    $hashed_password_update = password_hash($password_post, PASSWORD_DEFAULT);
                    $sql_update_user .= ", password_hash = ?";
                    $params_types_update .= "s";
                    $params_values_update[] = $hashed_password_update;
                }
                $sql_update_user .= " WHERE user_id = ?";
                $params_types_update .= "i";
                $params_values_update[] = $user_id_for_check;

                $stmt_update = $conn->prepare($sql_update_user);
                if (!$stmt_update) throw new Exception("Prepare UPDATE user failed: " . $conn->error);
                $stmt_update->bind_param($params_types_update, ...$params_values_update);
                if (!$stmt_update->execute()) throw new Exception("Execute UPDATE user failed: " . $stmt_update->error);
                $stmt_update->close();
                $current_user_id = $user_id_for_check;
                $_SESSION['message'] = "Cập nhật thông tin người dùng thành công!";
            }

            // Cập nhật vai trò người dùng (áp dụng cho cả add và edit)
            if (isset($current_user_id)) {
                // 1. Xóa tất cả vai trò cũ của user này
                $stmt_delete_roles = $conn->prepare("DELETE FROM user_roles WHERE user_id = ?");
                if (!$stmt_delete_roles) throw new Exception("Prepare DELETE user_roles failed: " . $conn->error);
                $stmt_delete_roles->bind_param("i", $current_user_id);
                if (!$stmt_delete_roles->execute()) throw new Exception("Execute DELETE user_roles failed: " . $stmt_delete_roles->error);
                $stmt_delete_roles->close();

                // 2. Thêm các vai trò mới được chọn (từ $user_role_ids_post)
                if (!empty($user_role_ids_post)) {
                    $stmt_insert_role = $conn->prepare("INSERT INTO user_roles (user_id, role_id) VALUES (?, ?)");
                    if (!$stmt_insert_role) throw new Exception("Prepare INSERT user_roles failed: " . $conn->error);
                    foreach ($user_role_ids_post as $role_id) {
                        $role_id_int = (int)$role_id;
                        $stmt_insert_role->bind_param("ii", $current_user_id, $role_id_int);
                        if (!$stmt_insert_role->execute()) throw new Exception("Execute INSERT user_roles for role $role_id_int failed: " . $stmt_insert_role->error);
                    }
                    $stmt_insert_role->close();
                }
            }

            $conn->commit();
            $_SESSION['message_type'] = "success";
            $form_processed_successfully = true;

        } catch (Exception $e) {
            $conn->rollback();
            $_SESSION['message'] = "Đã có lỗi CSDL xảy ra: " . $e->getMessage();
            $_SESSION['message_type'] = "danger";
            error_log("Transaction failed in user_form.php: " . $e->getMessage());
        }
    }
    // Sau khi xử lý POST, gán $user_role_ids từ $user_role_ids_post để form hiển thị đúng
    $user_role_ids = $user_role_ids_post;
}

// 4. CHUYỂN HƯỚNG NẾU XỬ LÝ FORM THÀNH CÔNG
if ($form_processed_successfully) {
    unset($_SESSION['csrf_token']); // Xóa token sau khi sử dụng thành công
    header("Location: users.php");
    exit();
}

// 5. SAU KHI LOGIC VÀ CHUYỂN HƯỚNG (NẾU CÓ) ĐÃ XONG, MỚI BẮT ĐẦU OUTPUT HTML
$page_title_display = ($action === 'edit' && (isset($_GET['id']) || isset($_POST['user_id']))) ? "Sửa thông tin Người dùng" : "Thêm Người dùng mới";
$page_title = $page_title_display;

require_once 'includes/header.php';

// 6. LẤY DỮ LIỆU ĐỂ HIỂN THỊ FORM (NẾU LÀ GET REQUEST CHO EDIT, HOẶC NẾU POST CÓ LỖI)
// (Các biến $username, $full_name, $email, $is_active đã được gán giá trị từ POST nếu là POST request)
if ($_SERVER["REQUEST_METHOD"] !== "POST" && $action === 'edit' && isset($_GET['id'])) {
    $user_id_get_edit = (int)$_GET['id'];
    $stmt_get_user = $conn->prepare("SELECT username, full_name, email, is_active FROM users WHERE user_id = ?");
    if ($stmt_get_user) {
        $stmt_get_user->bind_param("i", $user_id_get_edit);
        $stmt_get_user->execute();
        $result_user_data = $stmt_get_user->get_result();
        if ($user_data_row = $result_user_data->fetch_assoc()) {
            $username = $user_data_row['username'];
            $full_name = $user_data_row['full_name'];
            $email = $user_data_row['email'];
            $is_active = (bool)$user_data_row['is_active'];

            // Lấy vai trò hiện tại của người dùng này
            $stmt_get_roles = $conn->prepare("SELECT role_id FROM user_roles WHERE user_id = ?");
            if($stmt_get_roles){
                $stmt_get_roles->bind_param("i", $user_id_get_edit);
                $stmt_get_roles->execute();
                $result_roles_data = $stmt_get_roles->get_result();
                $user_role_ids = []; // Reset trước khi gán
                while($role_row = $result_roles_data->fetch_assoc()){
                    $user_role_ids[] = $role_row['role_id'];
                }
                $stmt_get_roles->close();
            } else { /* Lỗi prepare lấy roles */ }
        } else {
            // Không tìm thấy user, set message và chuyển hướng ở đây thì phải set $form_processed_successfully = true;
            $_SESSION['message'] = "Không tìm thấy người dùng với ID: " . $user_id_get_edit;
            $_SESSION['message_type'] = "danger";
            // Để tránh lỗi header, không chuyển hướng trực tiếp ở đây nếu header.php đã được include.
            // Tốt hơn là chỉ hiển thị thông báo lỗi trên form.
            // Nếu muốn chuyển hướng, phải làm trước khi include header.php
        }
        $stmt_get_user->close();
    } else { /* Lỗi prepare lấy user data */ }
}

// Lấy danh sách tất cả các vai trò có sẵn để hiển thị trong form
$all_roles = [];
$sql_all_roles_query = "SELECT role_id, role_name FROM roles ORDER BY role_name ASC";
$result_all_roles_query = $conn->query($sql_all_roles_query);
if ($result_all_roles_query && $result_all_roles_query->num_rows > 0) {
    while ($role_item = $result_all_roles_query->fetch_assoc()) {
        $all_roles[] = $role_item;
    }
}

// Tạo CSRF token MỚI nếu chưa có
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
?>

<!-- BẮT ĐẦU HTML CỦA TRANG -->
<div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
    <h1 class="h2"><?php echo htmlspecialchars($page_title_display); ?></h1>
    <div class="btn-toolbar mb-2 mb-md-0">
        <a href="users.php" class="btn btn-outline-secondary">
            <i class="fas fa-arrow-left me-1"></i> Quay lại danh sách
        </a>
    </div>
</div>

<?php
// Hiển thị thông báo lỗi từ session (do lỗi CSDL hoặc lỗi chung)
if (isset($_SESSION['message']) && isset($_SESSION['message_type'])) {
    echo '<div class="alert alert-' . ($_SESSION['message_type'] === 'success' ? 'success' : 'danger') . ' alert-dismissible fade show" role="alert">';
    echo $_SESSION['message'];
    echo '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>';
    echo '</div>';
    unset($_SESSION['message']);
    unset($_SESSION['message_type']);
}

// Hiển thị lỗi validation (từ mảng $errors)
if (!empty($errors) && $_SERVER["REQUEST_METHOD"] == "POST") {
    echo '<div class="alert alert-danger"><strong>Vui lòng sửa các lỗi sau:</strong><ul>';
    foreach ($errors as $error) {
        echo '<li>' . htmlspecialchars($error) . '</li>';
    }
    echo '</ul></div>';
}
?>

<div class="card shadow mb-4">
    <div class="card-header py-3">
        <h6 class="m-0 fw-bold text-primary">Thông tin người dùng</h6>
    </div>
    <div class="card-body">
        <form action="user_form.php?action=<?php echo $action; ?><?php echo (($action === 'edit' && isset($_GET['id'])) ? '&id='.(int)$_GET['id'] : (isset($_POST['user_id']) ? '&id='.(int)$_POST['user_id'] : '')); ?>" method="POST">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
            <input type="hidden" name="action_type" value="<?php echo htmlspecialchars($action); ?>">
            <?php if ($action === 'edit' && (isset($_GET['id']) || isset($_POST['user_id']))): ?>
                <input type="hidden" name="user_id" value="<?php echo htmlspecialchars(isset($_GET['id']) ? (int)$_GET['id'] : (int)($_POST['user_id'] ?? '')); ?>">
            <?php endif; ?>

            <div class="row">
                <div class="col-md-6 mb-3">
                    <label for="username" class="form-label">Tên đăng nhập <span class="text-danger">*</span></label>
                    <input type="text" class="form-control" id="username" name="username" value="<?php echo htmlspecialchars($username); ?>" required <?php echo ($action === 'edit') ? 'readonly' : ''; ?>>
                    <?php if ($action === 'edit'): ?>
                        <small class="form-text text-muted">Tên đăng nhập không thể thay đổi.</small>
                    <?php endif; ?>
                </div>
                <div class="col-md-6 mb-3">
                    <label for="full_name" class="form-label">Họ và Tên <span class="text-danger">*</span></label>
                    <input type="text" class="form-control" id="full_name" name="full_name" value="<?php echo htmlspecialchars($full_name); ?>" required>
                </div>
            </div>
            <div class="mb-3">
                <label for="email" class="form-label">Email <span class="text-danger">*</span></label>
                <input type="email" class="form-control" id="email" name="email" value="<?php echo htmlspecialchars($email); ?>" required>
            </div>
            <div class="row">
                <div class="col-md-6 mb-3">
                    <label for="password" class="form-label">Mật khẩu <?php if ($action === 'add') echo '<span class="text-danger">*</span>'; ?></label>
                    <input type="password" class="form-control" id="password" name="password" <?php if ($action === 'add') echo 'required'; ?>>
                    <?php if ($action === 'edit'): ?>
                        <small class="form-text text-muted">Để trống nếu không muốn thay đổi mật khẩu.</small>
                    <?php endif; ?>
                </div>
                <div class="col-md-6 mb-3">
                    <label for="confirm_password" class="form-label">Xác nhận mật khẩu <?php if ($action === 'add' || (!empty($_POST['password']) && $action === 'edit')) echo '<span class="text-danger">*</span>'; ?></label>
                    <input type="password" class="form-control" id="confirm_password" name="confirm_password" <?php if ($action === 'add' || (!empty($_POST['password']) && $action === 'edit')) echo 'required'; ?>>
                </div>
            </div>
            <div class="mb-3">
                <label class="form-label">Vai trò <span class="text-danger">*</span></label>
                <?php if (!empty($all_roles)): ?>
                    <div>
                        <?php foreach ($all_roles as $role): ?>
                            <div class="form-check form-check-inline">
                                <input class="form-check-input" type="checkbox" name="roles[]" id="role_<?php echo $role['role_id']; ?>"
                                       value="<?php echo $role['role_id']; ?>" <?php echo in_array($role['role_id'], $user_role_ids) ? 'checked' : ''; ?>>
                                <label class="form-check-label" for="role_<?php echo $role['role_id']; ?>">
                                    <?php echo htmlspecialchars($role['role_name']); ?>
                                </label>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p class="text-danger">Chưa có vai trò nào được định nghĩa trong hệ thống. Vui lòng thêm vai trò trước khi thêm người dùng.</p>
                <?php endif; ?>
            </div>
            <div class="form-check mb-3">
                <input class="form-check-input" type="checkbox" id="is_active" name="is_active" value="1" <?php echo $is_active ? 'checked' : ''; ?>>
                <label class="form-check-label" for="is_active">
                    Kích hoạt tài khoản
                </label>
            </div>

            <button type="submit" class="btn btn-primary">
                <i class="fas fa-save me-1"></i> <?php echo ($action === 'edit') ? 'Lưu thay đổi' : 'Thêm người dùng'; ?>
            </button>
        </form>
    </div>
</div>

<?php
if(isset($conn) && $conn) $conn->close();
require_once 'includes/footer.php';
?>