<?php
// sales_order_view.php
require_once '../db_connect.php';
require_once 'includes/header.php';

$so_id = isset($_GET['id']) ? (int)$_GET['id'] : null;
if (!$so_id) { /* lỗi */ header("Location: sales_orders.php"); exit(); }

// Lấy thông tin SO
$so_data = null;
$stmt_so_view = $conn->prepare("SELECT so.*, c.customer_name, c.billing_address as customer_billing_address, c.email as customer_email, c.phone_number as customer_phone,
                                  w.warehouse_name, u.full_name as creator_name
                           FROM sales_orders so
                           LEFT JOIN customers c ON so.customer_id = c.customer_id
                           LEFT JOIN warehouses w ON so.warehouse_id = w.warehouse_id
                           LEFT JOIN users u ON so.created_by_user_id = u.user_id
                           WHERE so.so_id = ?");
if ($stmt_so_view) {
    $stmt_so_view->bind_param("i", $so_id); $stmt_so_view->execute(); $result_so_view = $stmt_so_view->get_result();
    if ($result_so_view->num_rows === 1) $so_data = $result_so_view->fetch_assoc();
    else { /* lỗi, không tìm thấy SO */ header("Location: sales_orders.php"); exit(); }
    $stmt_so_view->close();
}

$page_title = "Chi tiết Đơn Hàng Bán: " . htmlspecialchars($so_data['so_number']);

// Lấy SO items
$so_items_view = [];
$stmt_items_view = $conn->prepare("SELECT soi.*, p.sku, p.product_name, p.unit_of_measure
                              FROM sales_order_items soi
                              JOIN products p ON soi.product_id = p.product_id
                              WHERE soi.so_id = ? ORDER BY soi.so_item_id");
if($stmt_items_view){
    $stmt_items_view->bind_param("i", $so_id); $stmt_items_view->execute(); $result_items_view = $stmt_items_view->get_result();
    while($item_row_view = $result_items_view->fetch_assoc()) $so_items_view[] = $item_row_view;
    $stmt_items_view->close();
}
?>

<div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
    <h1 class="h2"><?php echo $page_title; ?></h1>
    <div>
        <a href="sales_orders.php" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left me-1"></i> DS Đơn Hàng Bán</a>
        <?php if (in_array($so_data['status'], ['Pending', 'Processing'])): ?>
        <a href="sales_order_form.php?action=edit&id=<?php echo $so_id; ?>" class="btn btn-warning btn-sm"><i class="fas fa-edit me-1"></i> Sửa SO</a>
        <?php endif; ?>
        <?php if (in_array($so_data['status'], ['Ready to Ship', 'Partially Shipped'])): ?>
        <a href="shipment_form.php?so_id=<?php echo $so_id; ?>" class="btn btn-success btn-sm"><i class="fas fa-shipping-fast me-1"></i> Tạo Phiếu Xuất</a>
        <?php endif; ?>
         <button onclick="window.print();" class="btn btn-light btn-sm"><i class="fas fa-print me-1"></i> In Đơn Hàng</button>
    </div>
</div>

<?php if (isset($_SESSION['message'])): ?>
<div class="alert alert-<?php echo $_SESSION['message_type'] === 'success' ? 'success' : 'danger'; ?> alert-dismissible fade show" role="alert">
    <?php echo $_SESSION['message']; unset($_SESSION['message']); unset($_SESSION['message_type']); ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
</div>
<?php endif; ?>

<div class="container-fluid" id="so-print-area">
    <div class="card shadow mb-4">
        <div class="card-body">
            <div class="row mb-4">
                <div class="col-sm-6">
                    <h5 class="mb-3">Từ (Bên bán):</h5>
                    <h3 class="text-dark mb-1">Tên Công Ty/Cửa Hàng Của Bạn</h3>
                    <div>Địa chỉ của bạn</div>
                    <div>Email: emailcuaban@example.com</div>
                    <div>Điện thoại: (123) 456-7890</div>
                </div>
                <div class="col-sm-6 text-sm-end">
                    <h5 class="mb-3">Đến (Khách hàng):</h5>
                    <h3 class="text-dark mb-1"><?php echo htmlspecialchars($so_data['customer_name'] ?? 'Khách lẻ'); ?></h3>
                    <div><?php echo htmlspecialchars($so_data['shipping_address'] ? $so_data['shipping_address'] : ($so_data['customer_billing_address'] ?? 'Chưa có địa chỉ')); ?></div>
                    <div>Email: <?php echo htmlspecialchars($so_data['customer_email'] ?? 'N/A'); ?></div>
                    <div>Điện thoại: <?php echo htmlspecialchars($so_data['customer_phone'] ?? 'N/A'); ?></div>
                </div>
            </div>

            <div class="row mb-4">
                <div class="col-sm-6">
                    <h5 class="mb-1"><strong>Số SO:</strong> <?php echo htmlspecialchars($so_data['so_number']); ?></h5>
                    <div><strong>Ngày đặt hàng:</strong> <?php echo date("d/m/Y", strtotime($so_data['order_date'])); ?></div>
                </div>
                <div class="col-sm-6 text-sm-end">
                    <div><strong>Kho xuất hàng:</strong> <?php echo htmlspecialchars($so_data['warehouse_name']); ?></div>
                    <div><strong>Trạng thái:</strong> <span class="badge bg-primary"><?php echo htmlspecialchars(ucfirst(str_replace('_', ' ', $so_data['status']))); ?></span></div>
                    <div><strong>Người tạo:</strong> <?php echo htmlspecialchars($so_data['creator_name'] ?? 'N/A'); ?></div>
                </div>
            </div>

            <div class="table-responsive-sm">
                <table class="table table-striped table-bordered">
                    <thead>
                        <tr>
                            <th class="center">#</th>
                            <th>Sản phẩm (SKU)</th>
                            <th class="center">Số lượng</th>
                            <th class="right">Đơn giá</th>
                            <th class="right">Giảm giá</th>
                            <th class="right">Thành tiền</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $item_no_so = 1; $grand_total_so_view = 0; ?>
                        <?php foreach ($so_items_view as $item_view):
                            $subtotal_view = ($item_view['quantity_ordered'] * $item_view['unit_price']) - $item_view['discount_amount'];
                            $grand_total_so_view += $subtotal_view;
                        ?>
                        <tr>
                            <td class="center"><?php echo $item_no_so++; ?></td>
                            <td class="left strong"><?php echo htmlspecialchars($item_view['sku'] . ' - ' . $item_view['product_name']); ?></td>
                            <td class="center"><?php echo htmlspecialchars($item_view['quantity_ordered'] . ' ' . $item_view['unit_of_measure']); ?></td>
                            <td class="right"><?php echo number_format($item_view['unit_price'], 0, ',', '.'); ?>đ</td>
                            <td class="right"><?php echo number_format($item_view['discount_amount'], 0, ',', '.'); ?>đ</td>
                            <td class="right"><?php echo number_format($subtotal_view, 0, ',', '.'); ?>đ</td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr>
                            <td colspan="5" class="text-end border-0"><strong>TỔNG CỘNG</strong></td>
                            <td class="text-end border-0"><strong><?php echo number_format($grand_total_so_view, 0, ',', '.'); ?>đ</strong></td>
                        </tr>
                        <?php if($so_data['total_amount'] != $grand_total_so_view): ?>
                        <tr>
                            <td colspan="5" class="text-end border-0 text-muted"><small>(Tổng đã lưu)</small></td>
                            <td class="text-end border-0 text-muted"><small><?php echo number_format($so_data['total_amount'], 0, ',', '.'); ?>đ</small></td>
                        </tr>
                        <?php endif; ?>
                    </tfoot>
                </table>
            </div>

            <?php if(!empty($so_data['notes'])): ?>
            <div class="row mt-4">
                <div class="col-12">
                    <h6>Ghi chú:</h6>
                    <p><?php echo nl2br(htmlspecialchars($so_data['notes'])); ?></p>
                </div>
            </div>
            <?php endif; ?>
             <div class="row mt-5 text-center d-none d-print-block">
                <div class="col-6">
                    <p>_________________________</p>
                    <p><strong>Khách hàng</strong></p> <p>(Ký, ghi rõ họ tên)</p>
                </div>
                 <div class="col-6">
                    <p>_________________________</p>
                    <p><strong>Người bán</strong></p> <p>(Ký, ghi rõ họ tên)</p>
                </div>
            </div>
        </div>
    </div>
</div>
<style> /* CSS cho in ấn (giống PO) */
    @media print {
        body * { visibility: hidden; }
        #so-print-area, #so-print-area * { visibility: visible; }
        #so-print-area { position: absolute; left: 0; top: 0; width: 100%; }
        .btn, .alert, .d-flex.justify-content-between, #sidebar-wrapper, .navbar { display: none !important; }
        .card { box-shadow: none !important; border: 1px solid #dee2e6 !important;}
    }
</style>
<?php
$conn->close();
require_once 'includes/footer.php';
?>