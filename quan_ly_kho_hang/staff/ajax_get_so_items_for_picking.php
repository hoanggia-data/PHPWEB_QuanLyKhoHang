<?php
// staff/ajax_get_so_items_for_picking.php
header('Content-Type: application/json');
session_start(); // Cần session để kiểm tra login/role nếu cần
require_once '../db_connect.php';

$response = ['success' => false, 'items' => [], 'so_number' => '', 'customer_name' => '', 'warehouse_name' => '', 'message' => ''];

// Kiểm tra quyền Staff (ví dụ)
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role_name']) || $_SESSION['role_name'] !== 'WarehouseStaff') {
    $response['message'] = "Không có quyền truy cập.";
    echo json_encode($response);
    exit();
}

if (isset($_GET['so_id'])) {
    $so_id = (int)$_GET['so_id'];

    if ($conn) {
        // Lấy thông tin SO cơ bản
        $stmt_so_header = $conn->prepare("SELECT so.so_number, c.customer_name, w.warehouse_name
                                          FROM sales_orders so
                                          LEFT JOIN customers c ON so.customer_id = c.customer_id
                                          LEFT JOIN warehouses w ON so.warehouse_id = w.warehouse_id
                                          WHERE so.so_id = ?");
        if ($stmt_so_header) {
            $stmt_so_header->bind_param("i", $so_id);
            $stmt_so_header->execute();
            $res_so_header = $stmt_so_header->get_result();
            if ($so_header_data = $res_so_header->fetch_assoc()) {
                $response['so_number'] = $so_header_data['so_number'];
                $response['customer_name'] = $so_header_data['customer_name'] ?? 'Khách lẻ';
                $response['warehouse_name'] = $so_header_data['warehouse_name'];
            }
            $stmt_so_header->close();
        }


        // Lấy chi tiết các item cần lấy hàng (số lượng còn lại)
        // QUAN TRỌNG: Cần lấy thêm gợi ý vị trí/lô từ bảng inventory để hỗ trợ picking
        $sql_items = "SELECT
                        soi.product_id,
                        p.sku,
                        p.product_name,
                        p.unit_of_measure,
                        (soi.quantity_ordered - IFNULL(soi.quantity_shipped, 0)) AS quantity_to_pick,
                        GROUP_CONCAT(DISTINCT inv.location_id SEPARATOR ', ') as location_ids, -- Lấy tất cả ID vị trí có hàng
                        GROUP_CONCAT(DISTINCT loc.location_code SEPARATOR ', ') as suggested_location, -- Các vị trí có hàng
                        GROUP_CONCAT(DISTINCT inv.lot_number SEPARATOR ', ') as suggested_lot -- Các lô có hàng
                      FROM sales_order_items soi
                      JOIN products p ON soi.product_id = p.product_id
                      LEFT JOIN inventory inv ON p.product_id = inv.product_id AND inv.quantity_on_hand > 0 AND inv.warehouse_id = (SELECT warehouse_id FROM sales_orders WHERE so_id = ?)
                      LEFT JOIN locations loc ON inv.location_id = loc.location_id
                      WHERE soi.so_id = ? AND (soi.quantity_ordered - IFNULL(soi.quantity_shipped, 0)) > 0
                      GROUP BY soi.product_id, p.sku, p.product_name, p.unit_of_measure, soi.quantity_ordered, soi.quantity_shipped
                      ORDER BY p.product_name ASC";
        
        $stmt = $conn->prepare($sql_items);
        if ($stmt) {
            $stmt->bind_param("ii", $so_id, $so_id); // $so_id được dùng 2 lần trong subquery và WHERE chính
            $stmt->execute();
            $result = $stmt->get_result();
            while ($row = $result->fetch_assoc()) {
                $response['items'][] = $row;
            }
            $response['success'] = true;
            $stmt->close();
        } else {
            $response['message'] = "Lỗi prepare lấy chi tiết sản phẩm: " . $conn->error;
            error_log("Ajax get SO items prepare failed: " . $conn->error);
        }
        $conn->close();
    } else {
        $response['message'] = "Lỗi kết nối CSDL.";
    }
} else {
    $response['message'] = "SO ID không được cung cấp.";
}

echo json_encode($response);
?>