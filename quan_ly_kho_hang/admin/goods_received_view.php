<?php
// goods_received_view.php
require_once '../db_connect.php';
require_once 'includes/header.php';

$grn_id = isset($_GET['id']) ? (int)$_GET['id'] : null;
if (!$grn_id) { /* lỗi */ header("Location: goods_received.php"); exit(); }

// Lấy thông tin GRN
$grn_data = null;
$stmt_grn_view = $conn->prepare("SELECT grn.*, po.po_number, s.supplier_name, s.address as supplier_address,
                                  w.warehouse_name, u.full_name as receiver_name
                           FROM goods_received_notes grn
                           LEFT JOIN purchase_orders po ON grn.po_id = po.po_id
                           LEFT JOIN suppliers s ON grn.supplier_id = s.supplier_id
                           LEFT JOIN warehouses w ON grn.warehouse_id = w.warehouse_id
                           LEFT JOIN users u ON grn.received_by_user_id = u.user_id
                           WHERE grn.grn_id = ?");
if ($stmt_grn_view) {
    $stmt_grn_view->bind_param("i", $grn_id); $stmt_grn_view->execute(); $result_grn_view = $stmt_grn_view->get_result();
    if ($result_grn_view->num_rows === 1) $grn_data = $result_grn_view->fetch_assoc();
    else { /* lỗi, không tìm thấy GRN */ header("Location: goods_received.php"); exit(); }
    $stmt_grn_view->close();
}

$page_title = "Chi tiết Phiếu Nhập Kho: " . htmlspecialchars($grn_data['grn_number']);

// Lấy GRN items
$grn_items_view = [];
$stmt_items_grn_view = $conn->prepare("SELECT gri.*, p.sku, p.product_name, p.unit_of_measure, loc.location_code
                                      FROM goods_received_note_items gri
                                      JOIN products p ON gri.product_id = p.product_id
                                      LEFT JOIN locations loc ON gri.location_id = loc.location_id
                                      WHERE gri.grn_id = ? ORDER BY gri.grn_item_id");
if($stmt_items_grn_view){
    $stmt_items_grn_view->bind_param("i", $grn_id); $stmt_items_grn_view->execute(); $result_items_grn_view = $stmt_items_grn_view->get_result();
    while($item_row_view = $result_items_grn_view->fetch_assoc()) $grn_items_view[] = $item_row_view;
    $stmt_items_grn_view->close();
}
?>

<div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
    <h1 class="h2"><?php echo $page_title; ?></h1>
    <div>
        <a href="goods_received.php" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left me-1"></i> DS Phiếu Nhập Kho</a>
        <button onclick="window.print();" class="btn btn-light btn-sm"><i class="fas fa-print me-1"></i> In Phiếu Nhập</button>
    </div>
</div>

<div class="container-fluid" id="grn-print-area">
    <div class="card shadow mb-4">
        <div class="card-body">
            <h2 class="text-center mb-4">PHIẾU NHẬP KHO</h2>
            <div class="row mb-3">
                <div class="col-6">
                    <strong>Số phiếu:</strong> <?php echo htmlspecialchars($grn_data['grn_number']); ?><br>
                    <strong>Ngày nhận:</strong> <?php echo date("d/m/Y H:i", strtotime($grn_data['received_date'])); ?><br>
                    <?php if($grn_data['po_number']): ?>
                    <strong>Theo PO số:</strong> <?php echo htmlspecialchars($grn_data['po_number']); ?><br>
                    <?php endif; ?>
                </div>
                <div class="col-6 text-end">
                    <strong>Kho nhận:</strong> <?php echo htmlspecialchars($grn_data['warehouse_name']); ?><br>
                    <strong>Người nhận:</strong> <?php echo htmlspecialchars($grn_data['receiver_name'] ?? 'N/A'); ?><br>
                </div>
            </div>
             <div class="row mb-3">
                <div class="col-12">
                    <strong>Nhà cung cấp:</strong> <?php echo htmlspecialchars($grn_data['supplier_name'] ?? 'N/A'); ?><br>
                    <?php if(isset($grn_data['supplier_address'])): ?>
                    <strong>Địa chỉ NCC:</strong> <?php echo htmlspecialchars($grn_data['supplier_address']); ?><br>
                    <?php endif; ?>
                </div>
            </div>


            <div class="table-responsive">
                <table class="table table-bordered">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Mã SP (SKU)</th>
                            <th>Tên sản phẩm</th>
                            <th>SL Nhận</th>
                            <th>ĐVT</th>
                            <th>Đơn giá</th>
                            <th>Thành tiền</th>
                            <th>Số lô</th>
                            <th>HSD</th>
                            <th>Vị trí cất</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $item_no_grn = 1; $grand_total_grn = 0; ?>
                        <?php foreach ($grn_items_view as $item_view):
                            $subtotal_grn_view = $item_view['quantity_received'] * $item_view['unit_price'];
                            $grand_total_grn += $subtotal_grn_view;
                        ?>
                        <tr>
                            <td><?php echo $item_no_grn++; ?></td>
                            <td><?php echo htmlspecialchars($item_view['sku']); ?></td>
                            <td><?php echo htmlspecialchars($item_view['product_name']); ?></td>
                            <td class="text-center"><?php echo htmlspecialchars($item_view['quantity_received']); ?></td>
                            <td><?php echo htmlspecialchars($item_view['unit_of_measure']); ?></td>
                            <td class="text-end"><?php echo number_format($item_view['unit_price'], 0, ',', '.'); ?>đ</td>
                            <td class="text-end"><?php echo number_format($subtotal_grn_view, 0, ',', '.'); ?>đ</td>
                            <td><?php echo htmlspecialchars($item_view['lot_number'] ?? 'N/A'); ?></td>
                            <td><?php echo $item_view['expiry_date'] ? date("d/m/Y", strtotime($item_view['expiry_date'])) : 'N/A'; ?></td>
                            <td><?php echo htmlspecialchars($item_view['location_code'] ?? 'N/A'); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr>
                            <td colspan="6" class="text-end fw-bold">TỔNG CỘNG TIỀN HÀNG:</td>
                            <td class="text-end fw-bold"><?php echo number_format($grand_total_grn, 0, ',', '.'); ?>đ</td>
                            <td colspan="3"></td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            <?php if(!empty($grn_data['notes'])): ?>
            <div class="row mt-3">
                <div class="col-12">
                    <strong>Ghi chú phiếu nhập:</strong>
                    <p><?php echo nl2br(htmlspecialchars($grn_data['notes'])); ?></p>
                </div>
            </div>
            <?php endif; ?>

            <div class="row mt-5 text-center d-none d-print-block">
                <div class="col-4"><p><strong>Người giao hàng</strong><br>(Ký, họ tên)</p></div>
                <div class="col-4"><p><strong>Thủ kho</strong><br>(Ký, họ tên)</p></div>
                <div class="col-4"><p><strong>Kế toán</strong><br>(Ký, họ tên)</p></div>
            </div>
        </div>
    </div>
</div>
<style> @media print { /* CSS cho in ấn */ } </style>
<?php
$conn->close();
require_once 'includes/footer.php';
?>