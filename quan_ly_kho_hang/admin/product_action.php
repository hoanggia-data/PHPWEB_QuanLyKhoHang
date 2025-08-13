<?php
// product_action.php
session_start();
require_once '../db_connect.php';

// Bảo vệ CSRF
if (!isset($_GET['csrf_token']) || $_GET['csrf_token'] !== $_SESSION['csrf_token']) {
    $_SESSION['message'] = 'Lỗi bảo mật CSRF hoặc token đã hết hạn.';
    $_SESSION['message_type'] = 'danger';
    header('Location: products.php');
    exit;
}

// Kiểm tra quyền Admin
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role_name']) || $_SESSION['role_name'] !== 'Admin') {
    $_SESSION['message'] = "Bạn không có quyền thực hiện hành động này.";
    $_SESSION['message_type'] = "danger";
    header("Location: ../login.php");
    exit();
}

if (isset($_GET['action']) && $_GET['action'] === 'delete' && isset($_GET['id'])) {
    $product_id = (int)$_GET['id'];

    // Kiểm tra xem sản phẩm có tồn tại trong các bảng giao dịch không (ví dụ: purchase_order_items, sales_order_items, inventory, stock_movements)
    // Nếu có, có thể không cho xóa hoặc chỉ đánh dấu là "ngừng kinh doanh"
    // Ví dụ đơn giản: Kiểm tra trong inventory
    $can_delete = true;
    $stmt_check_inventory = $conn->prepare("SELECT COUNT(*) as count FROM inventory WHERE product_id = ? AND quantity_on_hand > 0");
    if ($stmt_check_inventory) {
        $stmt_check_inventory->bind_param("i", $product_id);
        $stmt_check_inventory->execute();
        $result_check = $stmt_check_inventory->get_result()->fetch_assoc();
        if ($result_check['count'] > 0) {
            $can_delete = false;
            $_SESSION['message'] = "Không thể xóa sản phẩm này vì vẫn còn tồn kho. Vui lòng xử lý tồn kho trước.";
            $_SESSION['message_type'] = "warning";
        }
        $stmt_check_inventory->close();
    } else {
         $_SESSION['message'] = "Lỗi khi kiểm tra ràng buộc sản phẩm.";
         $_SESSION['message_type'] = "danger";
         $can_delete = false; // An toàn là không cho xóa
    }

    // Kiểm tra trong sales_order_items (ví dụ)
    if ($can_delete) {
        $stmt_check_sales = $conn->prepare("SELECT COUNT(*) as count FROM sales_order_items WHERE product_id = ?");
        if($stmt_check_sales) {
            $stmt_check_sales->bind_param("i", $product_id);
            $stmt_check_sales->execute();
            $result_check_sales = $stmt_check_sales->get_result()->fetch_assoc();
            if ($result_check_sales['count'] > 0) {
                $can_delete = false;
                $_SESSION['message'] = "Không thể xóa sản phẩm này vì đã tồn tại trong đơn hàng bán.";
                $_SESSION['message_type'] = "warning";
            }
            $stmt_check_sales->close();
        } else {
             $_SESSION['message'] = "Lỗi khi kiểm tra ràng buộc sản phẩm trong đơn hàng.";
             $_SESSION['message_type'] = "danger";
             $can_delete = false;
        }
    }
    // Bạn nên thêm các kiểm tra ràng buộc khác tương tự


    if ($can_delete) {
        $conn->begin_transaction();
        try {
            // Lấy URL ảnh để xóa file
            $image_to_delete = '';
            $stmt_get_image = $conn->prepare("SELECT image_url FROM products WHERE product_id = ?");
            if ($stmt_get_image) {
                $stmt_get_image->bind_param("i", $product_id);
                $stmt_get_image->execute();
                $result_image = $stmt_get_image->get_result();
                if ($result_image->num_rows > 0) {
                    $image_to_delete = $result_image->fetch_assoc()['image_url'];
                }
                $stmt_get_image->close();
            }

            // Xóa các bản ghi liên quan trước (ví dụ: inventory) nếu cần và nếu CSDL không tự CASCADE DELETE
            // Ví dụ: Xóa khỏi bảng inventory (nếu bạn muốn xóa sạch)
            // $stmt_delete_inv = $conn->prepare("DELETE FROM inventory WHERE product_id = ?");
            // $stmt_delete_inv->bind_param("i", $product_id);
            // $stmt_delete_inv->execute();
            // $stmt_delete_inv->close();
            // Tương tự cho các bảng khác như stock_movements, purchase_order_items, sales_order_items
            // Tuy nhiên, việc xóa các bản ghi lịch sử thường không được khuyến khích.
            // Thay vào đó, bạn có thể thêm một cột `is_deleted` hoặc `status` cho sản phẩm.

            // Xóa sản phẩm
            $stmt_delete_product = $conn->prepare("DELETE FROM products WHERE product_id = ?");
            if (!$stmt_delete_product) throw new Exception("Prepare DELETE product failed: " . $conn->error);
            $stmt_delete_product->bind_param("i", $product_id);
            if (!$stmt_delete_product->execute()) throw new Exception("Execute DELETE product failed: " . $stmt_delete_product->error);

            if ($stmt_delete_product->affected_rows > 0) {
                // Xóa file ảnh nếu có
                if (!empty($image_to_delete) && file_exists("../" . $image_to_delete)) {
                    unlink("../" . $image_to_delete);
                }
                $_SESSION['message'] = "Sản phẩm đã được xóa thành công.";
                $_SESSION['message_type'] = "success";
            } else {
                throw new Exception("Không tìm thấy sản phẩm để xóa hoặc sản phẩm đã bị xóa.");
            }
            $stmt_delete_product->close();
            $conn->commit();
        } catch (Exception $e) {
            $conn->rollback();
            $_SESSION['message'] = "Đã có lỗi xảy ra khi xóa sản phẩm: " . $e->getMessage();
            $_SESSION['message_type'] = "danger";
            error_log("Transaction failed in product_action.php: " . $e->getMessage());
        }
    }
} else {
    $_SESSION['message'] = "Hành động không hợp lệ hoặc thiếu thông tin.";
    $_SESSION['message_type'] = "danger";
}

$conn->close();
header("Location: products.php");
exit();
?>