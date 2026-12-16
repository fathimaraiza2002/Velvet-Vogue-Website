
<?php
session_start();
require_once "db.php";

// Check whether this order was placed in the current session
$orderId = (int)($_GET['order_id'] ?? 0);
$lastOrderId = (int)($_SESSION['last_order_id'] ?? 0);

if ($orderId <= 0 || $orderId !== $lastOrderId) {
    header("Location: index.php");
    exit;
}

// Retrieve order details
$stmt = $conn->prepare(
    "SELECT order_id, customer_name, customer_email,
            shipping_address, subtotal, delivery_charge, discount_amount,
            total_amount, payment_method, order_status, order_date
     FROM orders
     WHERE order_id = ?
     LIMIT 1"
);

$stmt->bind_param("i", $orderId);
$stmt->execute();

$order = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$order) {
    header("Location: index.php");
    exit;
}

// Retrieve ordered products
$stmt = $conn->prepare(
    "SELECT product_name, selected_colour, selected_size,
            quantity, unit_price
     FROM order_items
     WHERE order_id = ?"
);

$stmt->bind_param("i", $orderId);
$stmt->execute();

$items = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Order Confirmed | Velvet Vogue</title>

    <link rel="stylesheet" href="style.css?v=22">

    <link rel="stylesheet"
        href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

    <style>
        .success-page {
            max-width: 850px;
            margin: 50px auto;
            padding: 25px;
        }

        .success-card {
            background: #fff;
            border: 1px solid #e3d8cc;
            border-radius: 10px;
            padding: 35px;
            text-align: center;
        }

        .success-icon {
            color: #63845d;
            font-size: 55px;
            margin-bottom: 15px;
        }

        .success-card h1 {
            color: #654331;
            margin-bottom: 10px;
        }

        .success-card > p {
            color: #777;
            margin-bottom: 20px;
        }

        .order-number {
            background: #f5f0e8;
            padding: 15px;
            border-radius: 6px;
            margin: 20px 0;
            color: #60402e;
        }

        .success-details {
            text-align: left;
            margin-top: 25px;
        }

        .success-details h2 {
            color: #654331;
            font-size: 19px;
            margin-bottom: 15px;
        }

        .success-item,
        .success-total {
            display: flex;
            justify-content: space-between;
            gap: 15px;
            padding: 12px 0;
            border-bottom: 1px solid #eee5dc;
            color: #493426;
            font-size: 14px;
        }

        .success-total {
            font-weight: bold;
            font-size: 17px;
            border-bottom: none;
            margin-top: 10px;
        }

        .success-address {
            background: #f8f5ef;
            padding: 15px;
            border-radius: 6px;
            margin-top: 20px;
            line-height: 1.7;
            color: #654331;
        }

        .success-button {
            display: inline-block;
            background: #60402e;
            color: white;
            text-decoration: none;
            padding: 13px 30px;
            border-radius: 5px;
            margin-top: 25px;
        }

        .success-button:hover {
            background: #79563f;
        }

        @media (max-width: 600px) {
            .success-page {
                margin: 20px auto;
                padding: 12px;
            }

            .success-card {
                padding: 22px 15px;
            }
        }
    </style>

</head>

<body>

<header class="navbar">

    <div class="logo">
        <h2>VELVET VOGUE</h2>
        <p>Clothing Store</p>
    </div>

    <nav>
        <a href="index.php">Home</a>
        <a href="shop.php">Shop</a>
        <a href="login.php">Login</a>
        <a href="cart.php">Cart</a>
        <a href="contact.php">Contact</a>
    </nav>

</header>

<main class="success-page">

    <section class="success-card">

        <i class="fa-solid fa-circle-check success-icon"></i>

        <h1>Order Placed Successfully!</h1>

        <p>
            Thank you for shopping with Velvet Vogue.
            Your order has been received.
        </p>

        <div class="order-number">
            <strong>Order Number: #<?php echo $order['order_id']; ?></strong>
        </div>

        <div class="success-details">

            <h2>Order Details</h2>

            <?php foreach ($items as $item) { ?>

                <div class="success-item">

                    <span>
                        <?php echo htmlspecialchars($item['product_name']); ?>

                        <?php if (!empty($item['selected_colour'])) { ?>
                            <br>
                            <small>
                                Colour: <?php echo htmlspecialchars($item['selected_colour']); ?>
                            </small>
                        <?php } ?>

                        <?php if (!empty($item['selected_size'])) { ?>
                            <br>
                            <small>
                                Size: <?php echo htmlspecialchars($item['selected_size']); ?>
                            </small>
                        <?php } ?>

                        <br>
                        <small>Quantity: <?php echo (int)$item['quantity']; ?></small>
                    </span>

                    <strong>
                        LKR <?php echo number_format(
                            $item['unit_price'] * $item['quantity'], 2
                        ); ?>
                    </strong>

                </div>

            <?php } ?>

            <div class="success-total">
                <span>Subtotal</span>
                <span>LKR <?php echo number_format($order['subtotal'], 2); ?></span>
            </div>

            <div class="success-total">
                <span>Delivery Charge</span>
                <span>LKR <?php echo number_format($order['delivery_charge'], 2); ?></span>
            </div>
        <?php if ($order['discount_amount'] > 0) { ?>

    <div class="success-total">
        <span>VOGUE10 Discount (10%)</span>
        <span>
            - LKR <?php echo number_format($order['discount_amount'], 2); ?>
        </span>
    </div>

<?php } ?>
            <div class="success-total">
                <span>Total Amount</span>
                <span>LKR <?php echo number_format($order['total_amount'], 2); ?></span>
            </div>

            <div class="success-address">
                <strong>Delivery Address</strong>
                <p><?php echo htmlspecialchars($order['shipping_address']); ?></p>

                <strong>Payment Method:</strong>
                <?php echo htmlspecialchars($order['payment_method']); ?>

                <br>

                <strong>Order Status:</strong>
                <?php echo htmlspecialchars($order['order_status']); ?>
            </div>

        </div>

        <a href="shop.php" class="success-button">
            Continue Shopping
        </a>

    </section>

</main>

<footer>

    <div class="footer-content">
        <h2>Velvet Vogue</h2>
        <p>✉ support@velvetvogue.lk</p>
    </div>

    <hr>

    <p class="copyright">
        &copy; <?php echo date("Y"); ?>
        Velvet Vogue. All Rights Reserved.
    </p>

</footer>

</body>
</html>
