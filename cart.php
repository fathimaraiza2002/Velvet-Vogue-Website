
<?php

session_start();
require_once "db.php";

if (!isset($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

/* ==============================
   ADD PRODUCT TO CART
============================== */

if ($_SERVER["REQUEST_METHOD"] === "POST" && ($_POST['action'] ?? '') === 'add') {

    header('Content-Type: application/json');

    $productId = (int)($_POST['product_id'] ?? 0);
    $size = trim($_POST['size'] ?? '');
    $colour = trim($_POST['colour'] ?? '');

    if ($productId <= 0) {
        echo json_encode([
            'success' => false,
            'message' => 'Invalid product.'
        ]);
        exit;
    }

   // Get the selected active product and its category
$stmt = $conn->prepare(
  "SELECT p.product_id, p.product_name, p.price, p.main_image,
        p.subcategory, c.category_name
 FROM products p
 JOIN categories c ON p.category_id = c.category_id
 WHERE p.product_id = ? AND p.is_active = 1
 LIMIT 1"
);

    $stmt->bind_param("i", $productId);
    $stmt->execute();

    $product = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$product) {
        echo json_encode([
            'success' => false,
            'message' => 'This product is not available.'
        ]);
        exit;
    }

    // Check whether this product has size options
    $stmt = $conn->prepare(
        "SELECT COUNT(*) AS total
         FROM product_variants
         WHERE product_id = ?
           AND size IS NOT NULL
           AND size != ''"
    );

    $stmt->bind_param("i", $productId);
    $stmt->execute();

    $sizeCount = (int)$stmt->get_result()->fetch_assoc()['total'];
    $stmt->close();

    // Check whether this product has colour options
    $stmt = $conn->prepare(
        "SELECT COUNT(*) AS total
         FROM product_variants
         WHERE product_id = ?
           AND colour IS NOT NULL
           AND colour != ''"
    );

    $stmt->bind_param("i", $productId);
    $stmt->execute();

    $colourCount = (int)$stmt->get_result()->fetch_assoc()['total'];
    $stmt->close();

  // Accessories do not require customers to select a size
// Only non-footwear accessories use One Size
if (
    $product['category_name'] === 'Accessories' &&
    strtolower(trim($product['subcategory'] ?? '')) !== 'footwear'
) {
    $size = 'One Size';
} elseif ($sizeCount > 0 && $size === '') {
    echo json_encode([
        'success' => false,
        'message' => 'Please select a size first.'
    ]);
    exit;
}
    if ($colourCount > 0 && $colour === '') {
        echo json_encode([
            'success' => false,
            'message' => 'Please select a colour first.'
        ]);
        exit;
    }

    // Check that the selected size and colour belong to this product
    $variantSql = "
        SELECT image_path
        FROM product_variants
        WHERE product_id = ?
    ";

    $types = "i";
    $params = [$productId];

    if ($size !== '') {
        $variantSql .= " AND size = ?";
        $types .= "s";
        $params[] = $size;
    }

    if ($colour !== '') {
        $variantSql .= " AND colour = ?";
        $types .= "s";
        $params[] = $colour;
    }

    $variantSql .= " LIMIT 1";

    $stmt = $conn->prepare($variantSql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();

    $variant = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (($size !== '' || $colour !== '') && !$variant) {
        echo json_encode([
            'success' => false,
            'message' => 'The selected size and colour combination is unavailable.'
        ]);
        exit;
    }

    // Use the selected colour's image when available
    $image = $product['main_image'];

    if (!empty($variant['image_path'])) {
        $image = $variant['image_path'];
    }

    // Each size and colour combination gets its own cart entry
    $cartKey = $productId . '|' . $size . '|' . $colour;

    if (isset($_SESSION['cart'][$cartKey])) {

        $_SESSION['cart'][$cartKey]['quantity']++;

    } else {

        $_SESSION['cart'][$cartKey] = [
            'product_id' => $productId,
            'name' => $product['product_name'],
            'price' => (float)$product['price'],
            'image' => $image,
            'size' => $size,
            'colour' => $colour,
            'quantity' => 1
        ];
    }

    echo json_encode([
        'success' => true,
        'message' => $product['product_name'] . ' has been added to your cart!'
    ]);

    exit;
}


/* ==============================
   UPDATE CART QUANTITY
============================== */

if ($_SERVER["REQUEST_METHOD"] === "POST" && ($_POST['action'] ?? '') === 'update') {

    $cartKey = $_POST['cart_key'] ?? '';
    $change = $_POST['qty_action'] ?? '';

    if (isset($_SESSION['cart'][$cartKey])) {

        if ($change === 'plus') {
            $_SESSION['cart'][$cartKey]['quantity']++;
        }

        if ($change === 'minus') {

            $_SESSION['cart'][$cartKey]['quantity']--;

            if ($_SESSION['cart'][$cartKey]['quantity'] < 1) {
                $_SESSION['cart'][$cartKey]['quantity'] = 1;
            }
        }
    }

    header("Location: cart.php");
    exit;
}


/* ==============================
   REMOVE PRODUCT
============================== */

if ($_SERVER["REQUEST_METHOD"] === "POST" && ($_POST['action'] ?? '') === 'remove') {

    $cartKey = $_POST['cart_key'] ?? '';

    unset($_SESSION['cart'][$cartKey]);

    header("Location: cart.php");
    exit;
}


/* ==============================
   APPLY DISCOUNT CODE
============================== */

$couponMessage = $_SESSION['coupon_message'] ?? '';
unset($_SESSION['coupon_message']);

if ($_SERVER["REQUEST_METHOD"] === "POST" && ($_POST['action'] ?? '') === 'coupon') {

    $coupon = strtoupper(trim($_POST['coupon'] ?? ''));

    if ($coupon === 'VOGUE10') {

        $_SESSION['coupon'] = 'VOGUE10';
        $_SESSION['coupon_message'] = 'Discount code applied successfully!';

    } else {

        unset($_SESSION['coupon']);
        $_SESSION['coupon_message'] = 'Invalid discount code. Please try again.';

    }

    header("Location: cart.php");
    exit;
}


/* ==============================
   REMOVE DISCOUNT
============================== */

if ($_SERVER["REQUEST_METHOD"] === "POST" && ($_POST['action'] ?? '') === 'remove_coupon') {

    unset($_SESSION['coupon']);

    header("Location: cart.php");
    exit;
}


/* ==============================
   CALCULATE CART TOTALS
============================== */

$cartItems = $_SESSION['cart'];

$subtotal = 0;

foreach ($cartItems as $item) {
    $subtotal += $item['price'] * $item['quantity'];
}

// Example delivery charge: LKR 500
$deliveryFee = !empty($cartItems) ? 500 : 0;

// Example discount: VOGUE10 gives 10% off
$discount = 0;

if (!empty($_SESSION['coupon']) && !empty($cartItems)) {
    $discount = $subtotal * 0.10;
}

$total = $subtotal + $deliveryFee - $discount;

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Shopping Cart | Velvet Vogue</title>

    <link rel="stylesheet" href="style.css?v=20">

    <link rel="stylesheet"
    href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

</head>

<body>

<!-- HEADER -->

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
            <a href="cart.php" class="active">Cart</a>
            <a href="contact.php">Contact</a>
            <a href="order_tracking.php">Track Order</a>
            <a href="register.php" class="account-icon" title="Create Account">
    <i class="fa-solid fa-user-plus"></i>
</a>
        </nav>
</header>


<!-- CART PAGE -->

<main class="cart-page">

    <section class="cart-heading">

        <h1>My Shopping Cart</h1>

        <p>Review your selected items before checkout.</p>

    </section>


    <?php if (!empty($cartItems)) { ?>

    <div class="cart-layout">

        <!-- PRODUCT LIST -->

        <section class="cart-products">

            <h2>Your Items (<?php echo count($cartItems); ?>)</h2>

            <?php foreach ($cartItems as $key => $item) { ?>

            <article class="cart-item">

                <div class="cart-product-image">

                    <img
                        src="images/<?php echo htmlspecialchars(basename($item['image'])); ?>"
                        alt="<?php echo htmlspecialchars($item['name']); ?>"
                    >

                </div>

                <div class="cart-product-details">

                    <h3>
                        <?php echo htmlspecialchars($item['name']); ?>
                    </h3>

                    <p class="cart-item-price">
                        LKR <?php echo number_format($item['price'], 2); ?>
                    </p>

                    <?php if ($item['size'] !== '') { ?>

                        <p>Size: <?php echo htmlspecialchars($item['size']); ?></p>

                    <?php } ?>

                    <?php if ($item['colour'] !== '') { ?>

                        <p>Colour: <?php echo htmlspecialchars($item['colour']); ?></p>

                    <?php } ?>


                    <!-- QUANTITY -->

                    <form method="POST" action="cart.php" class="cart-quantity-form">

                        <input type="hidden" name="action" value="update">

                        <input
                            type="hidden"
                            name="cart_key"
                            value="<?php echo htmlspecialchars($key); ?>"
                        >

                        <button type="submit" name="qty_action" value="minus">
                            −
                        </button>

                        <span><?php echo (int)$item['quantity']; ?></span>

                        <button type="submit" name="qty_action" value="plus">
                            +
                        </button>

                    </form>


                    <!-- REMOVE -->

                    <form method="POST" action="cart.php" class="cart-remove-form">

                        <input type="hidden" name="action" value="remove">

                        <input
                            type="hidden"
                            name="cart_key"
                            value="<?php echo htmlspecialchars($key); ?>"
                        >

                        <button type="submit">
                            <i class="fa-regular fa-trash-can"></i>
                            Remove
                        </button>

                    </form>

                </div>


                <!-- ITEM TOTAL -->

                <div class="cart-item-total">

                    <span>Item Total</span>

                    <strong>
                        LKR <?php echo number_format(
                            $item['price'] * $item['quantity'],
                            2
                        ); ?>
                    </strong>

                </div>

            </article>

            <?php } ?>


            <a href="shop.php" class="continue-shopping">
                <i class="fa-solid fa-arrow-left"></i>
                Continue Shopping
            </a>

        </section>


        <!-- ORDER SUMMARY -->

        <aside class="cart-summary">

            <h2>Order Summary</h2>

            <div class="summary-line">

                <span>Subtotal</span>

                <span>LKR <?php echo number_format($subtotal, 2); ?></span>

            </div>


            <div class="summary-line">

                <span>Delivery Charge</span>

                <span>LKR <?php echo number_format($deliveryFee, 2); ?></span>

            </div>


            <!-- DISCOUNT CODE -->

            <div class="cart-coupon">

                <h3>Discount Code</h3>

                <?php if ($couponMessage !== '') { ?>

                    <p class="coupon-message">
                        <?php echo htmlspecialchars($couponMessage); ?>
                    </p>

                <?php } ?>

                <?php if (!empty($_SESSION['coupon'])) { ?>

                    <p>Applied: VOGUE10 (10% discount)</p>

                    <form method="POST" action="cart.php">

                        <input type="hidden" name="action" value="remove_coupon">

                        <button type="submit">Remove Discount</button>

                    </form>

                <?php } else { ?>

                    <form method="POST" action="cart.php">

                        <input type="hidden" name="action" value="coupon">

                        <input
                            type="text"
                            name="coupon"
                            placeholder="Enter discount code"
                            required
                        >

                        <button type="submit">Apply</button>

                    </form>

                    <small>Try the sample code: VOGUE10</small>

                <?php } ?>

            </div>


            <?php if ($discount > 0) { ?>

                <div class="summary-line discount-line">

                    <span>Discount (10%)</span>

                    <span>- LKR <?php echo number_format($discount, 2); ?></span>

                </div>

            <?php } ?>


            <div class="summary-total">

                <span>Total</span>

                <strong>LKR <?php echo number_format($total, 2); ?></strong>

            </div>


            <a href="checkout.php" class="checkout-button">
                Proceed to Checkout
            </a>


            <p class="secure-checkout">
                <i class="fa-solid fa-lock"></i>
                Secure checkout
            </p>

        </aside>

    </div>


    <?php } else { ?>


    <!-- EMPTY CART -->

    <section class="empty-cart">

        <i class="fa-solid fa-bag-shopping"></i>

        <h2>Your Shopping Cart is Empty</h2>

        <p>You haven't added any products to your cart yet.</p>

        <a href="shop.php" class="continue-shopping-button">
            Continue Shopping
        </a>

    </section>


    <?php } ?>

</main>


<!-- FOOTER -->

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
