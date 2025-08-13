<?php
// shipment_view.php
require_once '../db_connect.php';
require_once 'includes/header.php';

$shipment_id = isset($_GET['id']) ? (int)$_GET['id'] : null;
if (!$shipment_id) { /* lỗi */ header("Location: shipments.php"); exit(); }

// Lấy thông tin Shipment
$ship_data = null;
$stmt_ship_view = $conn->prepare("SELECT sh.*, so.so_number, c.customer_name, c.shipping_address as customer_shipping_address,
                                  w.warehouse_name, u.full_name as shipper_name
                           FROM shipments sh
                           LEFT JOIN sales_orders so ON sh.so_id = so.so_id
                           LEFT JOIN customers c ON sh.customer_id = c.customer_id
                           LEFT JOIN warehouses w ON sh.warehouse_id = w.warehouse_id
                           LEFT JOIN users u ON sh.shipped_by_user_id = u.user_id
                           WHERE sh.shipment_id = ?");
if ($stmt_ship_view) {
    $stmt_ship_view->bind_param("i", $shipment_id); $stmt_ship_view->execute(); $result_ship_view = $stmt_ship_view->get_result();
    if ($result_ship_view->num_rows === 1) $ship_data = $result_ship_view->fetch_assoc();
    else { /* lỗi, không tìm thấy Shipment */ header("Location: shipments.php"); exit(); }
    $stmt_ship_view->close();
}

$page_title = "Chi tiết Phiếu Xuất Kho: " . htmlspecialchars($ship_data['shipment_number']);

// Lấy Shipment items
$ship_items_view = [];
$stmt_items_ship_view = $conn->prepare("SELECT shi.*, p.sku, p.product_name, p.unit_of_measure, loc.location_code
                                      FROM shipment_items shi
                                      JOIN products p ON shi.product_id = p.product_id
                                      LEFT JOIN locations loc ON shi.location_id = loc.location_id -- Vị trí lấy hàng
                                      WHERE shi.shipment_id = ? ORDER BY shi.shipment_item_id");
if($stmt_items_ship_view){
    $stmt_items_ship_view->bind_param("i", $shipment_id); $stmt_items_ship_view->execute(); $result_items_ship_view = $stmt_items_ship_view->get_result();
    while($item_row_view = $result_items_ship_view->fetch_assoc()) $ship_items_view[] = $item_row_view;
    $stmt_items_ship_view->close();
}
?>

<div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
    <h1 class="h2"><?php echo $page_title; ?></h1>
    <div>
        <a href="shipments.php" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left me-1"></i> DS Phiếu Xuất Kho</a>
        <button onclick="window.print();" class="btn btn-light btn-sm"><i class="fas fa-print me-1"></i> In Phiếu Xuất</button>
    </div>
</div>

<div class="container-fluid" id="shipment-print-area">
    <div class="card shadow mb-4">
        <div class="card-body">
            <h2 class="text-center mb-4">PHIẾU XUẤT KHO</h2>
            <div class="row mb-3">
                <div class="col-6">
                    <strong>Số phiếu:</strong> <?php echo htmlspecialchars($ship_data['shipment_number']); ?><br>
                    <strong>Ngày xuất:</strong> <?php echo date("d/m/Y H:i", strtotime($ship_data['shipment_date'])); ?><br>
                    <?php if($ship_data['so_number']): ?>
                    <strong>Theo SO số:</strong> <?php echo htmlspecialchars($ship_data['so_number']); ?><br>
                    <?php endif; ?>
                     <strong>Kho xuất:</strong> <?php echo htmlspecialchars($ship_data['warehouse_name']); ?><br>
                </div>
                <div class="col-6 text-end">
                    <strong>Khách hàng:</strong> <?php echo htmlspecialchars($ship_data['customer_name'] ?? 'N/A'); ?><br>
                    <strong>Địa chỉ giao:</strong> <?php echo htmlspecialchars($ship_data['shipping_address'] ? $ship_data['shipping_address'] : ($ship_data['customer_shipping_address'] ?? 'N/A')); ?><br>
                    <strong>Người xuất:</strong> <?php echo htmlspecialchars($ship_data['shipper_name'] ?? 'N/A'); ?><br>
                </div>
            </div>
            <?php if($ship_data['carrier_name'] || $ship_data['tracking_number']): ?>
            <div class="row mb-3">
                <div class="col-12">
                    <strong>Thông tin vận chuyển:</strong><br>
                    <?php if($ship_data['carrier_name']): ?>Đơn vị VC: <?php echo htmlspecialchars($ship_data['carrier_name']); ?><br><?php endif; ?>
                    <?php if($ship_data['tracking_number']): ?>Mã vận đơn: <?php echo htmlspecialchars($ship_data['tracking_number']); ?><?php endif; ?>
                </div>
            </div>
            <?php endif; ?>


            <div class="table-responsive">
                <table class="table table-bordered">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Mã SP (SKU)</th>
                            <th>Tên sản phẩm</th>
                            <th>SL Xuất</th>
                            <th>ĐVT</th>
                            <th>Vị trí lấy</th>
                            <th>Số lô lấy</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $item_no_ship = 1; ?>
                        <?php foreach ($ship_items_view as $item_s_view): ?>
                        <tr>
                            <td><?php echo $item_no_ship++; ?></td>
                            <td><?php echo htmlspecialchars($item_s_view['sku']); ?></td>
                            <td><?php echo htmlspecialchars($item_s_view['product_name']); ?></td>
                            <td class="text-center"><?php echo htmlspecialchars($item_s_view['quantity_shipped']); ?></td>
                            <td><?php echo htmlspecialchars($item_s_view['unit_of_measure']); ?></td>
                            <td><?php echo htmlspecialchars($item_s_view['location_code'] ?? 'N/A'); ?></td>
                            <td><?php echo htmlspecialchars($item_s_view['lot_number'] ?? 'N/A'); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?php if(!empty($ship_data['notes'])): ?>
            <div class="row mt-3">
                <div class="col-12">
                    <strong>Ghi chú phiếu xuất:</strong>
                    <p><?php echo nl2br(htmlspecialchars($ship_data['notes'])); ?></p>
                </div>
            </div>
            <?php endif; ?>

            <div class="row mt-5 text-center d-none d-print-block">
                <div class="col-4"><p><strong>Người nhận hàng</strong><br>(Ký, họ tên)</p></div>
                <div class="col-4"><p><strong>Thủ kho</strong><br>(Ký, họ tên)</p></div>
                <div class="col-4"><p><strong>Người lập phiếu</strong><br>(Ký, họ tên)</p></div>
            </div>
        </div>
    </div>
</div>
<style> @media print { /* CSS cho in ấn */ } </style>
<?php
$conn->close();
require_once 'includes/footer.php';
?>