<?php
$page_title = "Quản lý Sản phẩm";
require_once '../db_connect.php';
require_once 'includes/header.php'; // Header, đã có kiểm tra session và vai trò Admin

// Xử lý thông báo (nếu có từ các trang khác)
$message = '';
$message_type = ''; // 'success' hoặc 'danger'
if (isset($_SESSION['message'])) {
    $message = $_SESSION['message'];
    $message_type = $_SESSION['message_type'];
    unset($_SESSION['message']);
    unset($_SESSION['message_type']);
}

// Cấu hình phân trang
$results_per_page = 10;
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$start_from = ($page - 1) * $results_per_page;

// Lấy tổng số sản phẩm
$sql_total = "SELECT COUNT(*) AS total FROM products";
$result_total = $conn->query($sql_total);
$total_products = 0;
if ($result_total && $result_total->num_rows > 0) {
    $total_products = $result_total->fetch_assoc()['total'];
}
$total_pages = ceil($total_products / $results_per_page);

// Lấy danh sách sản phẩm
$products = [];
// Lấy thêm tên danh mục và nhà cung cấp, và tổng số lượng tồn kho (nếu có bảng inventory)
$sql_products = "SELECT p.*, c.category_name, s.supplier_name,
                        (SELECT SUM(inv.quantity_on_hand) FROM inventory inv WHERE inv.product_id = p.product_id) as total_stock
                 FROM products p
                 LEFT JOIN categories c ON p.category_id = c.category_id
                 LEFT JOIN suppliers s ON p.supplier_id = s.supplier_id
                 ORDER BY p.product_id DESC
                 LIMIT ?, ?";

$stmt_products = $conn->prepare($sql_products);
if ($stmt_products) {
    $stmt_products->bind_param("ii", $start_from, $results_per_page);
    $stmt_products->execute();
    $result_products = $stmt_products->get_result();
    if ($result_products->num_rows > 0) {
        while ($row = $result_products->fetch_assoc()) {
            $products[] = $row;
        }
    }
    $stmt_products->close();
} else {
    error_log("Prepare failed for products list: (" . $conn->errno . ") " . $conn->error);
    $message = "Lỗi khi tải danh sách sản phẩm.";
    $message_type = 'danger';
}

?>

<div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
    <h1 class="h2"><?php echo htmlspecialchars($page_title); ?></h1>
    <div class="btn-toolbar mb-2 mb-md-0">
        <a href="product_form.php?action=add" class="btn btn-success">
            <i class="fas fa-plus me-1"></i> Thêm sản phẩm mới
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
        <h6 class="m-0 fw-bold text-primary">Danh sách sản phẩm</h6>
    </div>
    <div class="card-body">
        <?php if (!empty($products)): ?>
            <div class="table-responsive">
                <table class="table table-bordered table-hover" id="dataTableProducts" width="100%" cellspacing="0">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>SKU</th>
                            <th>Ảnh</th>
                            <th>Tên sản phẩm</th>
                            <th>Danh mục</th>
                            <th>Nhà cung cấp</th>
                            <th>Giá nhập</th>
                            <th>Giá bán</th>
                            <th>Tồn kho</th>
                            <th class="text-center">Hành động</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($products as $product): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($product['product_id']); ?></td>
                                <td><?php echo htmlspecialchars($product['sku']); ?></td>
                                <td>
                                    <?php if (!empty($product['image_url'])): ?>
                                        <img src="<?php echo htmlspecialchars($product['image_url']); // Cần đảm bảo đường dẫn ảnh đúng ?>" alt="<?php echo htmlspecialchars($product['product_name']); ?>" style="width: 50px; height: 50px; object-fit: cover;">
                                    <?php else: ?>
                                        <img src="../assets/images/default_product.png" alt="No image" style="width: 50px; height: 50px; object-fit: cover;"> <!-- Ảnh mặc định -->
                                    <?php endif; ?>
                                </td>
                                <td><?php echo htmlspecialchars($product['product_name']); ?></td>
                                <td><?php echo htmlspecialchars($product['category_name'] ?? 'N/A'); ?></td>
                                <td><?php echo htmlspecialchars($product['supplier_name'] ?? 'N/A'); ?></td>
                                <td><?php echo number_format($product['purchase_price'], 0, ',', '.'); ?>đ</td>
                                <td><?php echo number_format($product['sale_price'], 0, ',', '.'); ?>đ</td>
                                <td><?php echo htmlspecialchars($product['total_stock'] ?? 0); ?> <?php echo htmlspecialchars($product['unit_of_measure']);?></td>
                                <td class="text-center">
                                    <a href="product_form.php?action=edit&id=<?php echo $product['product_id']; ?>" class="btn btn-warning btn-sm" title="Sửa">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                    <a href="product_action.php?action=delete&id=<?php echo $product['product_id']; ?>&csrf_token=<?php echo $_SESSION['csrf_token']; // Thêm CSRF token ?>"
                                       class="btn btn-danger btn-sm" title="Xóa"
                                       onclick="return confirm('Bạn có chắc chắn muốn xóa sản phẩm này? Hành động này có thể không thể hoàn tác nếu sản phẩm đã có giao dịch.');">
                                        <i class="fas fa-trash-alt"></i>
                                    </a>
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
            <p class="text-center">Không tìm thấy sản phẩm nào.</p>
        <?php endif; ?>
    </div>
</div>

<?php
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$conn->close();
require_once 'includes/footer.php';
?>