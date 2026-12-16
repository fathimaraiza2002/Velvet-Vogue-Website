
<?php
session_start();
require_once "db.php";

$order = null;
$error = "";
$searched = false;

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $searched = true;

    $orderId = filter_input(INPUT_POST, "order_id", FILTER_VALIDATE_INT);
    $email = trim($_POST["email"] ?? "");

    if (!$orderId || !filter_var($email, FILTER_VALIDATE_EMAIL)) {

        $error = "Please enter a valid order number and email address.";

    } else {

        $stmt = $conn->prepare(
            "SELECT order_id, customer_name, customer_email,
                    total_amount, order_status, order_date
             FROM orders
             WHERE order_id = ? AND customer_email = ?
             LIMIT 1"
        );

        $stmt->bind_param("is", $orderId, $email);
        $stmt->execute();

        $result = $stmt->get_result();

        if ($result->num_rows === 1) {
            $order = $result->fetch_assoc();
        } else {
            $error = "We couldn't find an order matching those details.";
        }

        $stmt->close();
    }
}

$trackingSteps = [
    "Pending",
    "Processing",
    "Shipped",
    "Delivered"
];

$currentStatus = $order["order_status"] ?? "";
$isCancelled = $currentStatus === "Cancelled";
$currentIndex = array_search($currentStatus, $trackingSteps, true);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Track Your Order | Velvet Vogue</title>
    <link rel="stylesheet" href="style.css?v=27">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
</head>

<body>
 

<header class="navbar">

    <div class="logo" style="position: relative;">

    <a href="admin_login.php"
       title="Admin Login"
       style="
           position: absolute;
           left: -45px;
           top: 2px;
           color: white !important;
           font-size: 33px;
           line-height: 1;
           text-decoration: none;
       ">
        <i class="fa-solid fa-circle-user"></i>
    </a>

    <h2>VELVET VOGUE</h2>
    <p>Clothing Store</p>

</div>

    <nav>
        <a href="index.php">Home</a>
        <a href="shop.php">Shop</a>
        <a href="login.php">Login</a>
        <a href="cart.php">Cart</a>
        <a href="contact.php">Contact</a>
        <a href="order_tracking.php" class="active">Track Order</a>
        <a href="register.php" class="account-icon" title="Create Account">
            <i class="fa-solid fa-user-plus"></i>
        </a>
    </nav>

</header>


<div class="tracking-page">

    <div class="tracking-container">

        <h1>Track Your Order</h1>

        <p class="tracking-intro">
            Enter your order number and email address to check your order status.
        </p>

        <form method="POST" class="tracking-form">

            <label for="order_id">Order Number</label>
            <input
                type="number"
                id="order_id"
                name="order_id"
                min="1"
                placeholder="Enter your order number"
                required
            >

            <label for="email">Email Address</label>
            <input
                type="email"
                id="email"
                name="email"
                placeholder="Enter the email used during checkout"
                required
            >

            <button type="submit">Track Order</button>

        </form>

        <?php if ($error !== ""): ?>
            <p class="tracking-error">
                <?php echo htmlspecialchars($error); ?>
            </p>
        <?php endif; ?>

        <?php if ($order): ?>

            <div class="tracking-result">

                <h2>Order #<?php echo (int)$order["order_id"]; ?></h2>

                <p>
                    <strong>Customer:</strong>
                    <?php echo htmlspecialchars($order["customer_name"]); ?>
                </p>

                <p>
                    <strong>Order Date:</strong>
                    <?php echo htmlspecialchars($order["order_date"]); ?>
                </p>

                <p>
                    <strong>Order Total:</strong>
                    LKR <?php echo number_format((float)$order["total_amount"], 2); ?>
                </p>

                <h3>Delivery Progress</h3>

                <?php if ($isCancelled): ?>

                    <p class="tracking-cancelled">
                        This order has been cancelled.
                    </p>

                <?php elseif ($currentIndex === false): ?>

                    <p class="tracking-error">
                        The current order status is not recognised.
                    </p>

                <?php else: ?>

                    <div class="tracking-progress">

                        <?php foreach ($trackingSteps as $index => $step): ?>

                            <div class="tracking-step
                                <?php echo $index <= $currentIndex ? "completed" : ""; ?>">

                                <div class="tracking-circle">
                                    <?php echo $index < $currentIndex ? "✓" : ($index + 1); ?>
                                </div>

                                <span>
                                    <?php echo htmlspecialchars($step); ?>
                                </span>

                            </div>

                        <?php endforeach; ?>

                    </div>

                    <p class="tracking-current">
                        Current Status:
                        <strong><?php echo htmlspecialchars($currentStatus); ?></strong>
                    </p>

                <?php endif; ?>

            </div>

        <?php endif; ?>

        <a href="index.php" class="track-back-home">
    Back to Home
</a>

    </div>

</div>
  <!-- Footer -->

    <footer>

        <div class="footer-content">

            <h2>Velvet Vogue</h2>

            <p>✉ support@velvetvogue.lk</p>

        </div>

        <hr>

        <p class="copyright">
            © <?php echo date("Y"); ?>
            Velvet Vogue. All Rights Reserved.
        </p>

    </footer>

</body>
</html>
