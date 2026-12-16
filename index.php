<?php
session_start();

if (isset($_SESSION['login_success'])) {
    echo "<script>alert('" .
        htmlspecialchars($_SESSION['login_success'], ENT_QUOTES) .
        "');</script>";

    unset($_SESSION['login_success']);
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Velvet Vogue | Clothing Store</title>

    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet"
href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
</head>

<body>

    <!-- Navigation Bar -->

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
            <a href="index.php" class="active">Home</a>
            <a href="shop.php">Shop</a>
            <a href="login.php">Login</a>
            <a href="cart.php">Cart</a>
            <a href="contact.php">Contact</a>
            <a href="order_tracking.php">Track Order</a>
            <a href="register.php" class="account-icon" title="Create Account">
    <i class="fa-solid fa-user-plus"></i>
</a>
        </nav>

    </header>


    <!-- Special Offer Section -->

    <section class="offer">

        <h3>SPECIAL OFFER!</h3>

        <p>Enjoy 10% OFF selected styles</p>

        <a href="shop.php">Shop Now →</a>

    </section>


    <!-- Hero Section -->

    <section class="hero">

        <div class="hero-content">

            <h1>Discover Your Style</h1>

            <p>Trendy clothing for every occasion.</p>

            <a href="shop.php" class="shop-button">
                Shop Now
            </a>

        </div>

        <div class="hero-image">

           <img src="images/Banner image1.jpg"
                 alt="Velvet Vogue Women's Collection">

        </div>

    </section>


    <!-- Our Collections -->

    <section class="collections">

        <h2>Our Collections</h2>

        <div class="collection-container">

            <div class="collection-card">

                <img src="images/women.jpg"
                     alt="Women's Wear">

                <h3>Women's Wear</h3>

            </div>


            <div class="collection-card">

                <img src="images/Men's wear.jpg"
                     alt="Men's Wear">

                <h3>Men's Wear</h3>

            </div>


            <div class="collection-card">

                <img src="images/Accessories.jpg"
                     alt="Accessories">

                <h3>Accessories</h3>

            </div>

        </div>

    </section>


    <!-- New Arrivals -->

    <section class="new-arrivals">

        <h2>New Arrivals</h2>

        <div class="product-container">


<!-- Product 1 -->

<div class="product-card">

    <img src="images/Classic Polo T-shirt black.jpg"
         alt="Classic Polo Shirt">

    <h3>Classic Polo Shirt</h3>

    <p class="price">LKR 3,490</p>

    <button type="button"
        onclick="window.location.href='shop.php?search=Classic%20Polo%20Shirt'">
        View Product
    </button>

</div>


<!-- Product 2 -->

<div class="product-card">

    <img src="images/Floral Midi Dress pink.jpg"
         alt="Floral Midi Dress">

    <h3>Floral Midi Dress</h3>

    <p class="price">LKR 4,990</p>

    <button type="button"
        onclick="window.location.href='shop.php?search=Floral%20Midi%20Dress'">
        View Product
    </button>

</div>


<!-- Product 3 -->

<div class="product-card">

    <img src="images/Causal Hoodie 2.jpg"
         alt="Casual Hoodie">

    <h3>Casual Hoodie</h3>

    <p class="price">LKR 4,490</p>

    <button type="button"
        onclick="window.location.href='shop.php?search=Casual%20Hoodie'">
        View Product
    </button>

</div>


        </div>

    </section>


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


    <!-- JavaScript Connection -->

    <script src="script.js"></script>

</body>

</html>
