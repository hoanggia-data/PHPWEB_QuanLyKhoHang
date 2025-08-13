<?php
$page_title = "Quản lý Người Dùng";
require_once '../db_connect.php'; // Kết nối CSDL
require_once 'includes/header.php'; // Header, đã có kiểm tra session và vai trò Admin

// Xử lý thông báo (nếu có từ các trang khác như user_add.php, user_edit.php)
$message = '';
$message_type = ''; // 'success' hoặc 'danger'
if (isset($_SESSION['message'])) {
    $message = $_SESSION['message'];
    $message_type = $_SESSION['message_type'];
    unset($_SESSION['message']);
    unset($_SESSION['message_type']);
}

// Cấu hình phân trang
$results_per_page = 10; // Số lượng người dùng mỗi trang
if (isset($_GET['page'])) {
    $page = (int)$_GET['page'];
} else {
    $page = 1;
}
$start_from = ($page - 1) * $results_per_page;

// Lấy tổng số người dùng để tính số trang
$sql_total = "SELECT COUNT(*) AS total FROM users";
$result_total = $conn->query($sql_total);
$total_users = 0;
if ($result_total && $result_total->num_rows > 0) {
    $total_users = $result_total->fetch_assoc()['total'];
}
$total_pages = ceil($total_users / $results_per_page);


// Lấy danh sách người dùng với vai trò của họ
$users = [];
$sql_users = "SELECT u.user_id, u.username, u.full_name, u.email, u.is_active, GROUP_CONCAT(r.role_name SEPARATOR ', ') AS roles
              FROM users u
              LEFT JOIN user_roles ur ON u.user_id = ur.user_id
              LEFT JOIN roles r ON ur.role_id = r.role_id
              GROUP BY u.user_id, u.username, u.full_name, u.email, u.is_active
              ORDER BY u.user_id DESC
              LIMIT ?, ?";

$stmt_users = $conn->prepare($sql_users);
if ($stmt_users) {
    $stmt_users->bind_param("ii", $start_from, $results_per_page);
    $stmt_users->execute();
    $result_users = $stmt_users->get_result();
    if ($result_users->num_rows > 0) {
        while ($row = $result_users->fetch_assoc()) {
            $users[] = $row;
        }
    }
    $stmt_users->close();
} else {
    // Xử lý lỗi prepare statement
    error_log("Prepare failed for users list: (" . $conn->errno . ") " . $conn->error);
    $message = "Lỗi khi tải danh sách người dùng.";
    $message_type = 'danger';
}

?>

<div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
    <h1 class="h2"><?php echo htmlspecialchars($page_title); ?></h1>
    <div class="btn-toolbar mb-2 mb-md-0">
        <a href="user_form.php?action=add" class="btn btn-success">
            <i class="fas fa-plus me-1"></i> Thêm người dùng mới
        </a>
    </div>
</div>

<?php if ($message): ?>
    <div class="alert alert-<?php echo $message_type === 'success' ? 'success' : 'danger'; ?> alert-dismissible fade show" role="alert">
        <?php echo htmlspecialchars($message); ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
<?php endif; ?>

<div class="card shadow mb-4">
    <div class="card-header py-3">
        <h6 class="m-0 fw-bold text-primary">Danh sách người dùng</h6>
    </div>
    <div class="card-body">
        <?php if (!empty($users)): ?>
            <div class="table-responsive">
                <table class="table table-bordered table-hover" id="dataTableUsers" width="100%" cellspacing="0">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Tên đăng nhập</th>
                            <th>Họ và Tên</th>
                            <th>Email</th>
                            <th>Vai trò</th>
                            <th>Trạng thái</th>
                            <th class="text-center">Hành động</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($users as $user): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($user['user_id']); ?></td>
                                <td><?php echo htmlspecialchars($user['username']); ?></td>
                                <td><?php echo htmlspecialchars($user['full_name']); ?></td>
                                <td><?php echo htmlspecialchars($user['email']); ?></td>
                                <td><?php echo htmlspecialchars($user['roles'] ? $user['roles'] : 'Chưa có vai trò'); ?></td>
                                <td>
                                    <?php if ($user['is_active']): ?>
                                        <span class="badge bg-success">Hoạt động</span>
                                    <?php else: ?>
                                        <span class="badge bg-danger">Vô hiệu hóa</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center">
                                    <a href="user_form.php?action=edit&id=<?php echo $user['user_id']; ?>" class="btn btn-warning btn-sm" title="Sửa">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                    <?php if ($user['username'] !== $_SESSION['username']): // Không cho phép tự xóa/vô hiệu hóa chính mình ?>
                                        <a href="user_action.php?action=<?php echo $user['is_active'] ? 'disable' : 'enable'; ?>&id=<?php echo $user['user_id']; ?>&csrf_token=<?php echo $_SESSION['csrf_token']; // Thêm CSRF token ?>"
                                           class="btn btn-<?php echo $user['is_active'] ? 'secondary' : 'info'; ?> btn-sm"
                                           title="<?php echo $user['is_active'] ? 'Vô hiệu hóa' : 'Kích hoạt'; ?>"
                                           onclick="return confirm('Bạn có chắc chắn muốn <?php echo $user['is_active'] ? 'vô hiệu hóa' : 'kích hoạt'; ?> người dùng này?');">
                                            <i class="fas <?php echo $user['is_active'] ? 'fa-user-slash' : 'fa-user-check'; ?>"></i>
                                        </a>
                                        <a href="user_action.php?action=delete&id=<?php echo $user['user_id']; ?>&csrf_token=<?php echo $_SESSION['csrf_token']; // Thêm CSRF token ?>"
                                           class="btn btn-danger btn-sm" title="Xóa vĩnh viễn"
                                           onclick="return confirm('CẢNH BÁO: Hành động này sẽ XÓA VĨNH VIỄN người dùng và không thể hoàn tác. Bạn có chắc chắn?');">
                                            <i class="fas fa-trash-alt"></i>
                                        </a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Phân trang -->
            <?php if ($total_pages > 1): ?>
            <nav aria-label="Page navigation">
                <ul class="pagination justify-content-center">
                    <?php if ($page > 1): ?>
                        <li class="page-item"><a class="page-link" href="?page=<?php echo $page - 1; ?>">Trước</a></li>
                    <?php endif; ?>

                    <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                        <li class="page-item <?php echo ($i == $page) ? 'active' : ''; ?>">
                            <a class="page-link" href="?page=<?php echo $i; ?>"><?php echo $i; ?></a>
                        </li>
                    <?php endfor; ?>

                    <?php if ($page < $total_pages): ?>
                        <li class="page-item"><a class="page-link" href="?page=<?php echo $page + 1; ?>">Sau</a></li>
                    <?php endif; ?>
                </ul>
            </nav>
            <?php endif; ?>

        <?php else: ?>
            <p class="text-center">Không tìm thấy người dùng nào.</p>
        <?php endif; ?>
    </div>
</div>

<?php
// Tạo CSRF token nếu chưa có (cần cho các hành động POST/GET thay đổi dữ liệu)
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$conn->close();
require_once 'includes/footer.php';
?>