<?php
// ajax_get_inventory_details.php
header('Content-Type: application/json');
require_once '../db_connect.php';

$response = ['success' => false, 'details' => [], 'message' => ''];

if (isset($_GET['product_id']) && isset($_GET['warehouse_id'])) {
    $product_id = (int)$_GET['product_id'];
    $warehouse_id = (int)$_GET['warehouse_id'];

    if ($conn) {
        // Lấy tất cả các bản ghi inventory có tồn kho > 0 cho sản phẩm và kho đó
        // Bao gồm location_code và location_description nếu có
        $sql = "SELECT inv.inventory_id, inv.lot_number, inv.expiry_date, inv.quantity_on_hand,
                       inv.location_id, loc.location_code, loc.description as location_description
                FROM inventory inv
                LEFT JOIN locations loc ON inv.location_id = loc.location_id
                WHERE inv.product_id = ? AND inv.warehouse_id = ? AND inv.quantity_on_hand > 0
                ORDER BY inv.expiry_date ASC, inv.lot_number ASC, loc.location_code ASC"; // Ưu tiên HSD gần nhất, rồi lô cũ, rồi vị trí
        
        $stmt = $conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param("ii", $product_id, $warehouse_id);
            $stmt->execute();
            $result = $stmt->get_result();
            while ($row = $result->fetch_assoc()) {
                $response['details'][] = $row;
            }
            $response['success'] = true;
            $stmt->close();
        } else {
            $response['message'] = "Prepare statement failed: " . $conn->error;
            error_log("Ajax get inventory details prepare failed: " . $conn->error);
        }
        $conn->close();
    } else {
        $response['message'] = "Database connection failed.";
    }
} else {
    $response['message'] = "Product ID hoặc Warehouse ID không được cung cấp.";
}

echo json_encode($response);
?>