<?php
// purchase_order_view.php
require_once '../db_connect.php';
require_once 'includes/header.php';

$po_id = isset($_GET['id']) ? (int)$_GET['id'] : null;
if (!$po_id) {
    $_SESSION['message'] = "ID Đơn hàng mua không hợp lệ.";
    $_SESSION['message_type'] = "danger";
    header("Location: purchase_orders.php");
    exit();
}

// Lấy thông tin PO
$po_data = null;
$stmt_po = $conn->prepare("SELECT po.*, s.supplier_name, s.address as supplier_address, s.email as supplier_email, s.phone_number as supplier_phone,
                                  w.warehouse_name, u.full_name as creator_name
                           FROM purchase_orders po
                           LEFT JOIN suppliers s ON po.supplier_id = s.supplier_id
                           LEFT JOIN warehouses w ON po.warehouse_id = w.warehouse_id
                           LEFT JOIN users u ON po.created_by_user_id = u.user_id
                           WHERE po.po_id = ?");
if ($stmt_po) {
    $stmt_po->bind_param("i", $po_id); $stmt_po->execute(); $result_po = $stmt_po->get_result();
    if ($result_po->num_rows === 1) $po_data = $result_po->fetch_assoc();
    else { $_SESSION['message'] = "Không tìm thấy Đơn hàng mua."; $_SESSION['message_type'] = "danger"; header("Location: purchase_orders.php"); exit(); }
    $stmt_po->close();
} else { /* lỗi prepare */ }

$page_title = "Chi tiết Đơn Hàng Mua: " . htmlspecialchars($po_data['po_number']);

// Lấy PO items
$po_items = [];
$stmt_items = $conn->prepare("SELECT poi.*, p.sku, p.product_name, p.unit_of_measure
                              FROM purchase_order_items poi
                              JOIN products p ON poi.product_id = p.product_id
                              WHERE poi.po_id = ? ORDER BY poi.po_item_id");
if($stmt_items){
    $stmt_items->bind_param("i", $po_id); $stmt_items->execute(); $result_items = $stmt_items->get_result();
    while($item_row = $result_items->fetch_assoc()) $po_items[] = $item_row;
    $stmt_items->close();
}
?>

<div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
    <h1 class="h2"><?php echo $page_title; ?></h1>
    <div>
        <a href="purchase_orders.php" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left me-1"></i> DS Đơn Hàng Mua</a>
        <?php if (in_array($po_data['status'], ['Draft', 'Pending Approval'])): ?>
        <a href="purchase_order_form.php?action=edit&id=<?php echo $po_id; ?>" class="btn btn-warning btn-sm"><i class="fas fa-edit me-1"></i> Sửa PO</a>
        <?php endif; ?>
        <?php if (in_array($po_data['status'], ['Approved', 'Partially Received'])): ?>
        <a href="goods_received_form.php?po_id=<?php echo $po_id; ?>" class="btn btn-success btn-sm"><i class="fas fa-truck-loading me-1"></i> Nhận Hàng</a>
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

<div class="container-fluid" id="po-print-area">
    <div class="card shadow mb-4">
        <div class="card-body">
            <div class="row mb-4">
                <div class="col-sm-6">
                    <h5 class="mb-3">Từ:</h5>
                    <h3 class="text-dark mb-1">Tên Công Ty/Cửa Hàng Của Bạn</h3>
                    <div>Địa chỉ của bạn</div>
                    <div>Email: emailcuaban@example.com</div>
                    <div>Điện thoại: (123) 456-7890</div>
                </div>
                <div class="col-sm-6 text-sm-end">
                    <h5 class="mb-3">Đến:</h5>
                    <h3 class="text-dark mb-1"><?php echo htmlspecialchars($po_data['supplier_name']); ?></h3>
                    <div><?php echo htmlspecialchars($po_data['supplier_address'] ?? 'Chưa có địa chỉ'); ?></div>
                    <div>Email: <?php echo htmlspecialchars($po_data['supplier_email'] ?? 'N/A'); ?></div>
                    <div>Điện thoại: <?php echo htmlspecialchars($po_data['supplier_phone'] ?? 'N/A'); ?></div>
                </div>
            </div>

            <div class="row mb-4">
                <div class="col-sm-6">
                    <h5 class="mb-1"><strong>Số PO:</strong> <?php echo htmlspecialchars($po_data['po_number']); ?></h5>
                    <div><strong>Ngày đặt hàng:</strong> <?php echo date("d/m/Y", strtotime($po_data['order_date'])); ?></div>
                    <div><strong>Ngày dự kiến giao:</strong> <?php echo $po_data['expected_delivery_date'] ? date("d/m/Y", strtotime($po_data['expected_delivery_date'])) : 'N/A'; ?></div>
                </div>
                <div class="col-sm-6 text-sm-end">
                    <div><strong>Kho nhận hàng:</strong> <?php echo htmlspecialchars($po_data['warehouse_name']); ?></div>
                    <div><strong>Trạng thái:</strong> <span class="badge bg-primary"><?php echo htmlspecialchars(ucfirst(str_replace('_', ' ', $po_data['status']))); ?></span></div>
                    <div><strong>Người tạo:</strong> <?php echo htmlspecialchars($po_data['creator_name'] ?? 'N/A'); ?></div>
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
                            <th class="right">Thành tiền</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $item_no = 1; $grand_total = 0; ?>
                        <?php foreach ($po_items as $item):
                            $subtotal = $item['quantity_ordered'] * $item['unit_price'];
                            $grand_total += $subtotal;
                        ?>
                        <tr>
                            <td class="center"><?php echo $item_no++; ?></td>
                            <td class="left strong"><?php echo htmlspecialchars($item['sku'] . ' - ' . $item['product_name']); ?></td>
                            <td class="center"><?php echo htmlspecialchars($item['quantity_ordered'] . ' ' . $item['unit_of_measure']); ?></td>
                            <td class="right"><?php echo number_format($item['unit_price'], 0, ',', '.'); ?>đ</td>
                            <td class="right"><?php echo number_format($subtotal, 0, ',', '.'); ?>đ</td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr>
                            <td colspan="4" class="text-end border-0"><strong>TỔNG CỘNG</strong></td>
                            <td class="text-end border-0"><strong><?php echo number_format($grand_total, 0, ',', '.'); ?>đ</strong></td>
                        </tr>
                         <?php if($po_data['total_amount'] != $grand_total): // So sánh tổng tính toán với tổng đã lưu, có thể có chiết khấu/phí khác ?>
                        <tr>
                            <td colspan="4" class="text-end border-0 text-muted"><small>(Tổng đã lưu)</small></td>
                            <td class="text-end border-0 text-muted"><small><?php echo number_format($po_data['total_amount'], 0, ',', '.'); ?>đ</small></td>
                        </tr>
                        <?php endif; ?>
                    </tfoot>
                </table>
            </div>

            <?php if(!empty($po_data['notes'])): ?>
            <div class="row mt-4">
                <div class="col-12">
                    <h6>Ghi chú:</h6>
                    <p><?php echo nl2br(htmlspecialchars($po_data['notes'])); ?></p>
                </div>
            </div>
            <?php endif; ?>

            <div class="row mt-5 text-center d-none d-print-block"> <!-- Chỉ hiển thị khi in -->
                <div class="col-6">
                    <p>_________________________</p>
                    <p><strong>Người đặt hàng</strong></p>
                </div>
                 <div class="col-6">
                    <p>_________________________</p>
                    <p><strong>Nhà cung cấp</strong></p>
                </div>
            </div>
        </div>
    </div>
</div>
<style> /* CSS cho in ấn */
    @media print {
        body * { visibility: hidden; }
        #po-print-area, #po-print-area * { visibility: visible; }
        #po-print-area { position: absolute; left: 0; top: 0; width: 100%; }
        .btn, .alert, .d-flex.justify-content-between, #sidebar-wrapper, .navbar { display: none !important; }
        .card { box-shadow: none !important; border: 1px solid #dee2e6 !important;}
    }
</style>
<?php
$conn->close();
require_once 'includes/footer.php';
?>