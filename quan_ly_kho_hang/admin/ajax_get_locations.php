<?php
// ajax_get_locations.php
header('Content-Type: application/json');
require_once '../db_connect.php'; // Điều chỉnh đường dẫn nếu cần

$response = ['success' => false, 'locations' => [], 'message' => ''];

if (isset($_GET['warehouse_id'])) {
    $warehouse_id = (int)$_GET['warehouse_id'];

    if ($conn) {
        $stmt = $conn->prepare("SELECT location_id, location_code, description FROM locations WHERE warehouse_id = ? ORDER BY location_code ASC");
        if ($stmt) {
            $stmt->bind_param("i", $warehouse_id);
            $stmt->execute();
            $result = $stmt->get_result();
            while ($row = $result->fetch_assoc()) {
                $response['locations'][] = $row;
            }
            $response['success'] = true;
            $stmt->close();
        } else {
            $response['message'] = "Prepare statement failed: " . $conn->error;
            error_log("Ajax get locations prepare failed: " . $conn->error);
        }
        $conn->close();
    } else {
        $response['message'] = "Database connection failed.";
    }
} else {
    $response['message'] = "Warehouse ID not provided.";
}

echo json_encode($response);
?>