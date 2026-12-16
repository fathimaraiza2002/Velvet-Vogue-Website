
<?php
session_start();

require_once __DIR__ . "/db.php";

$errorMessage = "";

// Process login form
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $email = trim($_POST["email"] ?? "");
    $password = $_POST["password"] ?? "";
$emailPattern = '/^[a-z0-9]+(?:[._+-][a-z0-9]+)*@[a-z0-9]+(?:-[a-z0-9]+)*(?:\.[a-z]{2,})+$/';

if (
    strlen($email) < 6 ||
    strlen($email) > 50 ||
    !preg_match($emailPattern, $email) ||
    $password === "" ||
    strlen($password) < 8 ||
    strlen($password) > 30
) {
    $errorMessage = "Please enter a valid email address and password between 8 and 30 characters.";
} else {
        $stmt = $conn->prepare(
            "SELECT customer_id, full_name, email, password_hash
             FROM customer_accounts
             WHERE email = ?
             LIMIT 1"
        );

        if ($stmt) {

            $stmt->bind_param("s", $email);
            $stmt->execute();

            $result = $stmt->get_result();
            $account = $result->fetch_assoc();

            if ($account && password_verify($password, $account["password_hash"])) {

                session_regenerate_id(true);

                $_SESSION["customer_id"] = $account["customer_id"];
                $_SESSION["customer_name"] = $account["full_name"];
                $_SESSION["customer_email"] = $account["email"];

                $_SESSION["login_success"] =
                    "Login successful! Welcome back to Velvet Vogue.";

                $stmt->close();

                header("Location: index.php");
                exit();

            } else {

                $errorMessage = "Incorrect email address or password.";

            }

            $stmt->close();

        } else {

            $errorMessage = "Unable to process your login. Please try again.";

        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Login | Velvet Vogue</title>

    <link rel="stylesheet" href="style.css?v=9">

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
            <a href="login.php"class="active">Login</a>
            <a href="cart.php">Cart</a>
            <a href="contact.php">Contact</a>
            <a href="order_tracking.php">Track Order</a>
            <a href="register.php" class="account-icon" title="Create Account">
    <i class="fa-solid fa-user-plus"></i>
</a>
        </nav>


</header>


<!-- MAIN LOGIN CONTENT -->
<main class="login-main">

    <!-- WELCOME SECTION -->
    <section class="login-welcome">

        <h1>Welcome to Velvet Vogue</h1>

        <p>Sign in to enjoy your shopping experience</p>

    </section>


    <!-- LOGIN FORM -->
    <section class="login-panel">

        <h2>Welcome Back</h2>

        <!-- DISPLAY ERROR MESSAGE -->
        <?php if ($errorMessage !== "") { ?>

            <p class="login-error">
                <?php echo htmlspecialchars($errorMessage); ?>
            </p>

        <?php } ?>


        <form id="loginForm" method="POST" action="login.php" autocomplete="off">

            <!-- EMAIL -->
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


            <!-- PASSWORD -->
            <label for="password">Password</label>

            <div class="password-wrapper">

   <input
    type="password"
    id="password"
    name="password"
    placeholder="Enter your password"
    autocomplete="new-password"
    minlength="8"
    maxlength="30"
    required
>
                <button
                    type="button"
                    id="togglePassword"
                    class="eye-button"
                    aria-label="Show password"
                >
                    <i class="fa-regular fa-eye-slash"></i>
                </button>

            </div>


            <!-- REMEMBER ME AND FORGOT PASSWORD -->
            <div class="login-options">

                <label class="remember-me">
                    <input type="checkbox" name="remember_me" value="1">
                    Remember Me
                </label>

                <a href="forgot_password.php">Forgot Password?</a>

            </div>


            <!-- LOGIN BUTTON -->
            <button type="submit" class="login-submit">
                Login
            </button>

        </form>


        <p class="login-protection">
            Your account information is protected.
        </p>


        <!-- CREATE ACCOUNT -->
        <p class="create-account">
            Don't have an Account?
            <a href="register.php">Create Account</a>
        </p>

    </section>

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


<!-- PASSWORD VISIBILITY -->
<script src="script.js?v=6"></script>


<script>
function showHideLoginPassword() {

    const password = document.getElementById("password");
    const button = document.getElementById("togglePassword");

    if (password.type === "password") {

        password.type = "text";
        button.innerHTML = '<i class="fa-regular fa-eye"></i>';

    } else {

        password.type = "password";
        button.innerHTML = '<i class="fa-regular fa-eye-slash"></i>';

    }
}
</script>

<script>
const emailInput = document.getElementById("email");

emailInput.addEventListener("input", function () {
    this.value = this.value.toLowerCase();
});
</script>
</body>
</html>
