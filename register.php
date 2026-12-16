
<?php
session_start();
require_once "db.php";

$error = "";
$success = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $full_name = trim($_POST["full_name"] ?? "");
    $email = strtolower(trim($_POST["email"] ?? ""));
    $password = $_POST["password"] ?? "";
    $confirm_password = $_POST["confirm_password"] ?? "";

    // Calculate password length
    $password_length = function_exists("mb_strlen")
        ? mb_strlen($password, "UTF-8")
        : strlen($password);

    if ($full_name === "" || $email === "" ||
        $password === "" || $confirm_password === "") {

        $error = "Please complete all fields.";

    } elseif (strlen($email) > 29) {

        $error = "Email address must be less than 30 characters.";

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

        $error = "Please enter a valid email address.";

    } elseif ($password_length < 8 || $password_length > 16) {

        $error = "Password must contain between 8 and 16 characters.";

    } elseif ($password !== $confirm_password) {

        $error = "Passwords do not match.";

    } else {

        // Check whether the email is already registered
   $check = $conn->prepare(
    "SELECT customer_id
     FROM customer_accounts
     WHERE LOWER(TRIM(email)) = ?
     LIMIT 1"
);
        if ($check) {
            $check->bind_param("s", $email);
            $check->execute();
            $check->store_result();

            if ($check->num_rows > 0) {

                $error = "This email address is already registered.";

            } else {

                // Securely hash the password
                $password_hash = password_hash(
                    $password,
                    PASSWORD_DEFAULT
                );

                $insert = $conn->prepare(
                    "INSERT INTO customer_accounts
                    (full_name, email, password_hash)
                    VALUES (?, ?, ?)"
                );

                if ($insert) {
                    $insert->bind_param(
                        "sss",
                        $full_name,
                        $email,
                        $password_hash
                    );

                    if ($insert->execute()) {
                        $success = "Your account has been created successfully.";
                    } else {
                        $error = "Registration failed. Please try again.";
                    }

                    $insert->close();

                } else {
                    $error = "Unable to process registration. Please try again.";
                }
            }

            $check->close();

        } else {
            $error = "Unable to process registration. Please try again.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Create Account | Velvet Vogue</title>

    <link rel="stylesheet" href="style.css?v=13">
    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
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
        <a href="order_tracking.php">Track Order</a>
        <a href="register.php" class="account-icon active" title="Create Account">
            <i class="fa-solid fa-user-plus"></i>
        </a>
    </nav>

</header>

<main class="register-main">

    <section class="register-welcome">
        <h1>Join Velvet Vogue</h1>
        <p>Create your account and enjoy shopping with us.</p>
    </section>

    <section class="register-panel">

        <h2>Create Your Account</h2>

        <p class="register-description">
            Enter your details below to register.
        </p>

        <?php if ($error !== ""): ?>
            <p class="register-error">
                <?php echo htmlspecialchars($error); ?>
            </p>
        <?php endif; ?>

        <?php if ($success !== ""): ?>

            <p class="register-success">
                <?php echo htmlspecialchars($success); ?>
                <a href="login.php">Go to Login</a>
            </p>

        <?php else: ?>

            <form method="POST" action="register.php" id="registerForm">

                <label for="full_name">Full Name</label>
                <input
                    type="text"
                    id="full_name"
                    name="full_name"
                    placeholder="Enter your full name"
                    value="<?php echo htmlspecialchars($_POST["full_name"] ?? ""); ?>"
                    required
                >

                <label for="email">Email Address</label>
<input
    type="email"
    id="email"
    name="email"
    placeholder="Enter your email address"
    value="<?php echo htmlspecialchars(strtolower(trim($_POST["email"] ?? ""))); ?>"
    maxlength="29"
    required
    autocomplete="email"
    autocapitalize="none"
    spellcheck="false"
>

                <label for="password">Password</label>

                <div class="register-password">
                    <input
                        type="password"
                        id="password"
                        name="password"
                        placeholder="Create a password"
                        minlength="8"
                        maxlength="16"
                        required
                        autocomplete="new-password"
                    >

                    <button type="button"
                            class="register-toggle"
                            data-target="password"
                            aria-label="Show password">
                        <i class="fa-regular fa-eye-slash"></i>
                    </button>
                </div>

                <label for="confirmPassword">Confirm Password</label>

                <div class="register-password">
                    <input
                        type="password"
                        id="confirmPassword"
                        name="confirm_password"
                        placeholder="Enter your password again"
                        minlength="8"
                        maxlength="16"
                        required
                        autocomplete="new-password"
                    >

                    <button type="button"
                            class="register-toggle"
                            data-target="confirmPassword"
                            aria-label="Show confirm password">
                        <i class="fa-regular fa-eye-slash"></i>
                    </button>
                </div>

                <button type="submit" class="register-submit">
                    Create Account
                </button>

            </form>

            <p class="register-login">
                Already have an account?
                <a href="login.php">Login here</a>
            </p>

        <?php endif; ?>

    </section>

</main>

<footer class="site-footer">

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

<script src="script.js?v=10"></script>

<!-- Confirm Password Validation -->
<script>
const password = document.getElementById("password");
const confirmPassword = document.getElementById("confirmPassword");
const registerForm = document.getElementById("registerForm");

function validateConfirmPassword() {

    if (confirmPassword.value !== password.value) {
        confirmPassword.setCustomValidity("Passwords do not match.");
    } else {
        confirmPassword.setCustomValidity("");
    }
}

password.addEventListener("input", validateConfirmPassword);
confirmPassword.addEventListener("input", validateConfirmPassword);

registerForm.addEventListener("submit", function(event) {
    validateConfirmPassword();

    if (!registerForm.checkValidity()) {
        event.preventDefault();
        registerForm.reportValidity();
    }
});
</script>
<script>
const emailInput = document.getElementById("email");

emailInput.addEventListener("input", function () {
    this.value = this.value.toLowerCase();
});
</script>
<script>
document.addEventListener("DOMContentLoaded", function () {
    const accountIcon = document.querySelector(".account-icon");

    if (!accountIcon) return;

    const currentPage = window.location.pathname.toLowerCase();

    if (currentPage.includes("register.php")) {
        accountIcon.classList.add("selected");
    }
});
</script>
</body>
</html>
