
<?php
session_start();
require_once "db.php";

$successMessage = "";
$errors = [];

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $subject = trim($_POST['subject'] ?? '');
    $message = trim($_POST['message'] ?? '');

    if ($name === '') {
        $errors[] = "Please enter your full name.";
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Please enter a valid email address.";
    }

    if ($subject === '') {
        $errors[] = "Please enter a subject.";
    }

    if ($message === '') {
        $errors[] = "Please enter your message.";
    }

    if (empty($errors)) {

        $stmt = $conn->prepare(
            "INSERT INTO contact_messages
            (customer_name, customer_email, subject, message)
            VALUES (?, ?, ?, ?)"
        );

        $stmt->bind_param("ssss", $name, $email, $subject, $message);

        if ($stmt->execute()) {
            $successMessage = "Thank you! Your message has been sent successfully.";
        } else {
            $errors[] = "Unable to send your message. Please try again.";
        }

        $stmt->close();
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Contact Us | Velvet Vogue</title>

    <link rel="stylesheet" href="style.css?v=25">

    <link rel="stylesheet"
        href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
</head>

<body>

<!-- NAVIGATION -->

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
            <a href="contact.php"class="active">Contact</a>
            <a href="order_tracking.php">Track Order</a>
            <a href="register.php" class="account-icon" title="Create Account">
    <i class="fa-solid fa-user-plus"></i>
</a>
        </nav>

</header>


<!-- CONTACT PAGE -->

<main class="contact-page">

    <section class="contact-heading">

        <h1>Contact Us</h1>

        <p>We'd love to hear from you. Get in touch with our team.</p>

    </section>


    <?php if (!empty($successMessage)) { ?>

        <div class="contact-success">
            <i class="fa-solid fa-circle-check"></i>
            <?php echo htmlspecialchars($successMessage); ?>
        </div>

    <?php } ?>


    <?php if (!empty($errors)) { ?>

        <div class="contact-errors">

            <?php foreach ($errors as $error) { ?>
                <p><?php echo htmlspecialchars($error); ?></p>
            <?php } ?>

        </div>

    <?php } ?>


    <div class="contact-layout">

        <!-- MESSAGE FORM -->

        <section class="contact-form-card">

            <h2>Send Us a Message</h2>

            <form method="POST" action="contact.php">

                <label for="name">Full Name</label>

                <input
                    type="text"
                    id="name"
                    name="name"
                    placeholder="Enter your full name"
                    value="<?php echo htmlspecialchars($_POST['name'] ?? ''); ?>"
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

                <label for="subject">Subject</label>

                <input
                    type="text"
                    id="subject"
                    name="subject"
                    placeholder="Enter the subject"
                    value="<?php echo htmlspecialchars($_POST['subject'] ?? ''); ?>"
                    required
                >

                <label for="message">Message</label>

                <textarea
                    id="message"
                    name="message"
                    rows="5"
                    placeholder="Write your message here..."
                    required
                ><?php echo htmlspecialchars($_POST['message'] ?? ''); ?></textarea>

                <button type="submit" class="contact-submit-button">
                    Send Message
                </button>

            </form>

        </section>


        <!-- CONTACT INFORMATION -->

        <aside class="contact-information">

            <h2>Contact Information</h2>

            <div class="contact-info-item">

                <i class="fa-regular fa-envelope"></i>

                <div>
                    <strong>Email Address</strong>
                    <p>support@velvetvogue.lk</p>
                </div>

            </div>


            <div class="contact-info-item">

                <i class="fa-solid fa-phone"></i>

                <div>
                    <strong>Phone Number</strong>
                    <p>0763245985</p>
                </div>

            </div>


            <div class="contact-info-item">

                <i class="fa-solid fa-location-dot"></i>

                <div>
                    <strong>Location</strong>
                    <p>Sri Lanka</p>
                </div>

            </div>


            <div class="contact-info-item">

                <i class="fa-regular fa-clock"></i>

                <div>
                    <strong>Business Hours</strong>
                    <p>Monday - Saturday: 9 AM - 6 PM</p>
                </div>

            </div>

        </aside>

    </div>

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
<script>
const emailInput = document.getElementById("email");

emailInput.addEventListener("input", function () {
    this.value = this.value.toLowerCase();
});
</script>
</body>
</html>
