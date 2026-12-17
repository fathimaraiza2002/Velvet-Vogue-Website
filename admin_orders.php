
<?php
session_start();
require_once "db.php";

// Only logged-in administrators can access this page
if (!isset($_SESSION["admin_id"])) {
    header("Location: admin_login.php");
    exit;
}

// Allowed order statuses
$statuses = ["Pending", "Processing", "Shipped", "Delivered", "Cancelled"];

$success = "";
$error = "";

// CSRF protection
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

// Update order status
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $token = $_POST["csrf_token"] ?? "";

    if (!hash_equals($_SESSION["csrf_token"], $token)) {
        die("Invalid request. Please refresh the page.");
    }

    $orderId = filter_input(INPUT_POST, "order_id", FILTER_VALIDATE_INT);
    $newStatus = $_POST["order_status"] ?? "";

    if (!$orderId || !in_array($newStatus, $statuses, true)) {
        $error = "Invalid order or status.";
    } else {
        $stmt = $conn->prepare(
            "UPDATE orders SET order_status = ? WHERE order_id = ?"
        );

        $stmt->bind_param("si", $newStatus, $orderId);

        if ($stmt->execute() && $stmt->affected_rows >= 0) {
            $success = "Order status updated successfully!";
        } else {
            $error = "Unable to update order status.";
        }

        $stmt->close();
    }
}

// Get all orders
$result = $conn->query(
    "SELECT order_id, customer_name, customer_email,
            total_amount, payment_method, order_status, order_date
     FROM orders
     ORDER BY order_date DESC"
);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Orders | Velvet Vogue</title>
    <link rel="stylesheet" href="style.css">
</head>

<body>

<div class="admin-messages-page">

   <header class="admin-header">

    <div class="admin-header-brand">
        <h1>Velvet Vogue</h1>
        <p>Order Management</p>
    </div>

    <div class="admin-header-actions">

        <a href="admin_dashboard.php"
           class="admin-dashboard-header-button">
            Admin Dashboard
        </a>

        <a href="index.php"
           class="admin-back-website">
            Back to Website
        </a>

        <a href="admin_logout.php"
           class="admin-logout">
            Logout
        </a>

    </div>


</header>

    <main class="admin-content">

        <h2>Manage Customer Orders</h2>

        <?php if ($success !== ""): ?>
            <p class="admin-success">
                <?php echo htmlspecialchars($success); ?>
            </p>
        <?php endif; ?>

        <?php if ($error !== ""): ?>
            <p class="admin-error">
                <?php echo htmlspecialchars($error); ?>
            </p>
        <?php endif; ?>

        <?php if ($result && $result->num_rows > 0): ?>

            <?php while ($order = $result->fetch_assoc()): ?>

                <div class="admin-message-card">

                    <div class="admin-message-top">
                        <h3>Order #<?php echo (int)$order["order_id"]; ?></h3>

                        <span class="unread-label">
                            <?php echo htmlspecialchars($order["order_status"]); ?>
                        </span>
                    </div>

                    <p>
                        <strong>Customer:</strong>
                        <?php echo htmlspecialchars($order["customer_name"]); ?>
                    </p>

                    <p>
                        <strong>Email:</strong>
                        <?php echo htmlspecialchars($order["customer_email"]); ?>
                    </p>

                    <p>
                        <strong>Order Date:</strong>
                        <?php echo htmlspecialchars($order["order_date"]); ?>
                    </p>

                    <p>
                        <strong>Payment:</strong>
                        <?php echo htmlspecialchars($order["payment_method"]); ?>
                    </p>

                    <p>
                        <strong>Total:</strong>
                        LKR <?php echo number_format((float)$order["total_amount"], 2); ?>
                    </p>

                    <form method="POST" class="admin-order-form">

                        <input type="hidden" name="csrf_token"
                            value="<?php echo htmlspecialchars($_SESSION["csrf_token"]); ?>">

                        <input type="hidden" name="order_id"
                            value="<?php echo (int)$order["order_id"]; ?>">

                        <label for="status-<?php echo (int)$order["order_id"]; ?>">
                            Update Order Status
                        </label>

                        <select name="order_status"
                            id="status-<?php echo (int)$order["order_id"]; ?>">

                            <?php foreach ($statuses as $status): ?>
                                <option value="<?php echo htmlspecialchars($status); ?>"
                                    <?php echo $order["order_status"] === $status ? "selected" : ""; ?>>
                                    <?php echo htmlspecialchars($status); ?>
                                </option>
                            <?php endforeach; ?>

                        </select>

                        <button type="submit" class="read-button">
                            Update Status
                        </button>

                    </form>

                </div>

            <?php endwhile; ?>

        <?php else: ?>

            <p class="no-admin-messages">No orders have been placed yet.</p>

        <?php endif; ?>

      
    </main>
</div>

</body>
</html>
