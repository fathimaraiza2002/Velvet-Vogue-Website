
<?php
session_start();
require_once "db.php";

if (empty($_SESSION['cart'])) {
    header("Location: cart.php");
    exit;
}

$cartItems = $_SESSION['cart'];
$deliveryFee = 500;
$subtotal = 0;
$errors = [];

foreach ($cartItems as $item) {
    $subtotal += (float)$item['price'] * (int)$item['quantity'];
}

$total = $subtotal + $deliveryFee;

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $customerName = trim($_POST['customer_name'] ?? '');
 $customerEmail = strtolower(trim($_POST['customer_email'] ?? ''));
$phone = trim($_POST['phone'] ?? '');
    $street = trim($_POST['street'] ?? '');
    $city = trim($_POST['city'] ?? '');
    $province = trim($_POST['province'] ?? '');
    $postalCode = trim($_POST['postal_code'] ?? '');
    $paymentMethod = $_POST['payment_method'] ?? '';

    $validPayments = ['Cash on Delivery', 'Card Payment'];

    if ($customerName === '') {
        $errors[] = "Please enter your full name.";
    }

    if (!filter_var($customerEmail, FILTER_VALIDATE_EMAIL)) {
    $errors[] = "Please enter a valid email address.";
}

if (!preg_match('/^[0-9]{10}$/', $phone)) {
    $errors[] = "Phone number must contain exactly 10 digits.";
}
    if ($street === '' || $city === '' || $province === '' || $postalCode === '') {
        $errors[] = "Please complete your delivery address.";
    }

    if (!in_array($paymentMethod, $validPayments, true)) {
        $errors[] = "Please select a valid payment method.";
    }

    if (empty($errors)) {

        $shippingAddress = $street . ', ' . $city . ', ' .
                           $province . ', ' . $postalCode;

        $userId = isset($_SESSION['user_id'])
            ? (int)$_SESSION['user_id']
            : null;

        try {

            $conn->begin_transaction();

            // Save the main order
            $orderSql = "INSERT INTO orders
                (user_id, customer_name, customer_email, phone,
                 shipping_address, subtotal, delivery_charge,
                 total_amount, payment_method, order_status)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'Pending')";

            $stmt = $conn->prepare($orderSql);

            $stmt->bind_param(
                "issssddds",
                $userId,
                $customerName,
                $customerEmail,
                $phone,
                $shippingAddress,
                $subtotal,
                $deliveryFee,
                $total,
                $paymentMethod
            );

            $stmt->execute();

            $orderId = $conn->insert_id;
            $stmt->close();

            // Prepare the order item insertion
            $itemSql = "INSERT INTO order_items
                (order_id, product_id, variant_id, product_name,
                 selected_colour, selected_size, quantity, unit_price)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)";

            $itemStmt = $conn->prepare($itemSql);

            foreach ($cartItems as $item) {

                $productId = (int)$item['product_id'];
                $productName = $item['name'];
                $selectedColour = $item['colour'] ?? '';
                $selectedSize = $item['size'] ?? '';
                $quantity = (int)$item['quantity'];
                $unitPrice = (float)$item['price'];

                // Find the matching product variant
                $variantId = null;

                $variantSql = "SELECT variant_id
                    FROM product_variants
                    WHERE product_id = ?";

                $variantTypes = "i";
                $variantParams = [$productId];

                if ($selectedColour !== '') {
                    $variantSql .= " AND colour = ?";
                    $variantTypes .= "s";
                    $variantParams[] = $selectedColour;
                }

                if ($selectedSize !== '') {
                    $variantSql .= " AND size = ?";
                    $variantTypes .= "s";
                    $variantParams[] = $selectedSize;
                }

                $variantSql .= " LIMIT 1";

                $variantStmt = $conn->prepare($variantSql);
                $variantStmt->bind_param(
                    $variantTypes,
                    ...$variantParams
                );
                $variantStmt->execute();

                $variantResult = $variantStmt->get_result()->fetch_assoc();

                if ($variantResult) {
                    $variantId = (int)$variantResult['variant_id'];
                }

                $variantStmt->close();

                $itemStmt->bind_param(
                    "iiisssid",
                    $orderId,
                    $productId,
                    $variantId,
                    $productName,
                    $selectedColour,
                    $selectedSize,
                    $quantity,
                    $unitPrice
                );

                $itemStmt->execute();
            }

            $itemStmt->close();

            $conn->commit();

            // Clear cart after successful order placement
            $_SESSION['cart'] = [];
            unset($_SESSION['coupon']);
            $_SESSION['last_order_id'] = $orderId;

            header("Location: order_success.php?order_id=" . $orderId);
            exit;

        } catch (Throwable $e) {

            $conn->rollback();

            error_log("Checkout error: " . $e->getMessage());

            $errors[] = "We could not place your order. Please try again.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Checkout | Velvet Vogue</title>

    <link rel="stylesheet" href="style.css?v=21">

    <link rel="stylesheet"
        href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

    <style>
        .cvv-input-wrapper {
            position: relative;
            width: 100%;
        }

        .cvv-input-wrapper input {
            width: 100%;
            box-sizing: border-box;
            padding-right: 44px;
        }

        .cvv-input-wrapper input::-ms-reveal,
        .cvv-input-wrapper input::-ms-clear {
            display: none;
        }

        .cvv-input-wrapper .cvv-toggle {
            position: absolute;
            top: 50%;
            right: 12px;
            transform: translateY(-50%);
            display: flex;
            align-items: center;
            justify-content: center;
            border: 0;
            background: transparent;
            padding: 5px;
            color: #79513f;
            cursor: pointer;
            z-index: 2;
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
            <a href="cart.php" class="active">Cart</a>
            <a href="contact.php">Contact</a>
            <a href="order_tracking.php">Track Order</a>
            <a href="register.php" class="account-icon" title="Create Account">
    <i class="fa-solid fa-user-plus"></i>
</a>
        </nav>

</header>

<main class="checkout-page">

    <section class="checkout-heading">
        <h1>Checkout</h1>
        <p>Complete your details to place your order.</p>
    </section>

    <?php if (!empty($errors)) { ?>
        <div class="checkout-errors">
            <?php foreach ($errors as $error) { ?>
                <p><?php echo htmlspecialchars($error); ?></p>
            <?php } ?>
        </div>
    <?php } ?>

    <div class="checkout-layout">

       <form method="POST" action="checkout.php"
      class="checkout-form" id="checkout-form">

            <section class="checkout-card">

                <h2>Customer Information</h2>

                <label for="customer_name">Full Name</label>
                <input
                    type="text"
                    id="customer_name"
                    name="customer_name"
                    placeholder="Enter your full name"
                    value="<?php echo htmlspecialchars($_POST['customer_name'] ?? ''); ?>"
                    required
                >

                <label for="customer_email">Email Address</label>
                <input
    type="email"
    id="customer_email"
    name="customer_email"
    placeholder="Enter your email address"
    value="<?php echo htmlspecialchars($_POST['customer_email'] ?? ''); ?>"
    maxlength="254"
    oninput="this.value = this.value.toLowerCase();"
    required
>

                <label for="phone">Phone Number</label>
            <input
    type="text"
    id="phone"
    name="phone"
    placeholder="Enter your 10-digit phone number"
    value="<?php echo htmlspecialchars($_POST['phone'] ?? ''); ?>"
    inputmode="numeric"
    maxlength="10"
    minlength="10"
    pattern="[0-9]{10}"
    oninput="this.value = this.value.replace(/[^0-9]/g, '').slice(0, 10);"
    required
>
            </section>

            <section class="checkout-card">

                <h2>Delivery Address</h2>

                <label for="street">Street Address</label>
                <input
                    type="text"
                    id="street"
                    name="street"
                    placeholder="Enter your street address"
                    value="<?php echo htmlspecialchars($_POST['street'] ?? ''); ?>"
                    required
                >

                <div class="checkout-two-columns">

                    <div>
                        <label for="city">City</label>
                        <input
                            type="text"
                            id="city"
                            name="city"
                            placeholder="Enter your city"
                            value="<?php echo htmlspecialchars($_POST['city'] ?? ''); ?>"
                            required
                        >
                    </div>

                    <div>
                        
<label for="province">Province</label>

<select id="province" name="province" required>
    <option value="">Select your province</option>

    <?php
    $provinces = [
        'Western',
        'Central',
        'Southern',
        'Northern',
        'Eastern',
        'North Western',
        'North Central',
        'Uva',
        'Sabaragamuwa'
    ];
    

    foreach ($provinces as $provinceOption) {
        $selected = ($_POST['province'] ?? '') === $provinceOption
            ? 'selected'
            : '';

        echo '<option value="' . htmlspecialchars($provinceOption) . '" '
            . $selected . '>'
            . htmlspecialchars($provinceOption) . ' Province</option>';
    }
    ?>
</select>

                    </div>

                </div>

               <label for="postal_code">Postal Code</label>
<input
    type="text"
    id="postal_code"
    name="postal_code"
    placeholder="Enter your 5-digit postal code"
    value="<?php echo htmlspecialchars($_POST['postal_code'] ?? ''); ?>"
    maxlength="5"
    minlength="5"
    pattern="[0-9]{5}"
    inputmode="numeric"
    oninput="this.value = this.value.replace(/[^0-9]/g, '').slice(0, 5);"
    required
>
            </section>

            <section class="checkout-card">

                <h2>Payment Method</h2>

                <label class="payment-option">
                    <input
                        type="radio"
                        name="payment_method"
                        value="Cash on Delivery"
                        <?php echo (!isset($_POST['payment_method']) ||
                            $_POST['payment_method'] === 'Cash on Delivery')
                            ? 'checked' : ''; ?>
                    >
                    <span>
                        <strong>Cash on Delivery</strong>
                        <small>Pay when your order is delivered.</small>
                    </span>
                </label>

                <label class="payment-option">
                    <input
                        type="radio"
                        name="payment_method"
                        value="Card Payment"
                        <?php echo (($_POST['payment_method'] ?? '') === 'Card Payment')
                            ? 'checked' : ''; ?>
                    >
                    <span>
                        <strong>Credit / Debit Card</strong>
                        <small>Card payment option (gateway integration required).</small>
                    </span>
                </label>

<div class="card-details" id="cardDetails">

    <h3>Card Details</h3>
<label for="card_type">Card Type</label>

<select id="card_type" name="card_type">
    <option value="">Select Card Type</option>
    <option value="Visa">Visa</option>
    <option value="Mastercard">Mastercard</option>
    <option value="American Express">American Express</option>
    <option value="Discover">Discover</option>
</select>
    <label for="cardholder">Cardholder Name</label>
    <input type="text" id="cardholder"
           placeholder="Name on card">

    <label for="cardnumber">Card Number</label>
    <input type="text" id="cardnumber"
           placeholder="XXXX XXXX XXXX XXXX"
           maxlength="19" inputmode="numeric">

    <div class="checkout-two-columns">

        <div>
            <label for="expiry">Expiry Date</label>
            <input type="text" id="expiry"
                   placeholder="MM/YY" maxlength="5">
        </div>

        <div>
            <label for="cvv">CVV</label>

            <div class="cvv-input-wrapper">
                <input
                    type="password"
                    id="cvv"
                    placeholder="XXX"
                    maxlength="4"
                    inputmode="numeric"
                    autocomplete="off"
                >

                <button
                    type="button"
                    id="toggleCVV"
                    class="cvv-toggle"
                    aria-label="Show CVV"
                >
                    <i class="fa-solid fa-eye"></i>
                </button>
            </div>
        </div>

    </div>

    <p class="card-demo-note">
        Demonstration only. No real card payment is processed.
    </p>

</div>


            </section>
<a href="cart.php" class="back-to-cart-button">
    <i class="fa-solid fa-arrow-left"></i>
    Back to Cart
</a>


        </form>

        <aside class="checkout-summary">

            <h2>Order Summary</h2>

            <?php foreach ($cartItems as $item) { ?>

                <div class="checkout-summary-item">
                    <span>
                        <?php echo htmlspecialchars($item['name']); ?>
                        × <?php echo (int)$item['quantity']; ?>
                    </span>

                    <span>
                        LKR <?php echo number_format(
                            $item['price'] * $item['quantity'], 2
                        ); ?>
                    </span>
                </div>

            <?php } ?>

            <div class="checkout-summary-line">
                <span>Subtotal</span>
                <span>LKR <?php echo number_format($subtotal, 2); ?></span>
            </div>

            <div class="checkout-summary-line">
                <span>Delivery Charge</span>
                <span>LKR <?php echo number_format($deliveryFee, 2); ?></span>
            </div>

            <div class="checkout-summary-total">
                <strong>Total</strong>
                <strong>LKR <?php echo number_format($total, 2); ?></strong>
            </div>

            <button
                type="submit"
                form="checkout-form"
                class="place-order-button"
                onclick="document.querySelector('.checkout-form').requestSubmit();"
            >
                Place Order
            </button>

            <p class="secure-checkout">
                <i class="fa-solid fa-lock"></i>
                Your order details are securely submitted.
            </p>

        </aside>

    </div>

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
<script>
const paymentOptions = document.querySelectorAll(
    'input[name="payment_method"]'
);

const cardDetails = document.getElementById("cardDetails");

function updatePaymentDetails() {
    const selected = document.querySelector(
        'input[name="payment_method"]:checked'
    );

    cardDetails.style.display =
        selected && selected.value === "Card Payment"
        ? "block"
        : "none";
}

paymentOptions.forEach(option => {
    option.addEventListener("change", updatePaymentDetails);
});

updatePaymentDetails();

const cvvInput = document.getElementById("cvv");
const toggleCVV = document.getElementById("toggleCVV");

toggleCVV.addEventListener("click", function () {

    if (cvvInput.type === "password") {
        // Show CVV: closed-eye icon means the digits are visible.
        cvvInput.type = "text";
        toggleCVV.innerHTML = '<i class="fa-solid fa-eye"></i>';
        toggleCVV.setAttribute("aria-label", "Hide CVV");
    } else {
        // Hide CVV: open-eye icon means the digits are hidden.
        cvvInput.type = "password";
        toggleCVV.innerHTML = '<i class="fa-solid fa-eye-slash"></i>';
        toggleCVV.setAttribute("aria-label", "Show CVV");
    }
});
</script>
</body>
</html>
