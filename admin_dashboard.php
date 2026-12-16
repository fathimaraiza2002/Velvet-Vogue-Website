
<?php
session_start();

// Check admin login
if (!isset($_SESSION["admin_id"])) {
    header("Location: admin_login.php");
    exit;
}

$adminName = $_SESSION["admin_name"] ?? "Admin";
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Admin Dashboard | Velvet Vogue</title>

    <link rel="stylesheet" href="style.css">
</head>

<body>

<div class="admin-dashboard-page">

   <header class="admin-header">

    <div>
        <h1>Velvet Vogue</h1>
        <p>Admin Dashboard</p>
    </div>

    <div class="admin-header-actions">

        <a href="index.php" class="admin-dashboard-header-button">
            Back to Website
        </a>

        <a href="admin_logout.php" class="admin-logout">
            Logout
        </a>

    </div>

</header>

    <main class="admin-dashboard-content">

        <h2>Welcome, <?php echo htmlspecialchars($adminName); ?>!</h2>

        <p class="dashboard-intro">
            Select an option below to manage your store.
        </p>

        <div class="admin-dashboard-grid">

            <a href="admin_add_product.php" class="admin-dashboard-card">
                <div class="dashboard-icon">＋</div>
                <h3>Add Product</h3>
                <p>Add new products, colours, sizes and stock quantities.</p>
            </a>
<a href="admin_products.php" class="admin-dashboard-card">

    <div class="dashboard-icon">🛍️</div>

    <h3>Manage Products</h3>

    <p>
        View, edit and update product details, colours, sizes and stock.
    </p>

</a>
            <a href="admin_messages.php" class="admin-dashboard-card">
                <div class="dashboard-icon">✉</div>
                <h3>Customer Messages</h3>
                <p>View customer enquiries and manage received messages.</p>
            </a>

            <a href="admin_orders.php" class="admin-dashboard-card">
                <div class="dashboard-icon">▣</div>
                <h3>Manage Orders</h3>
                <p>View customer orders and update their order status.</p>
            </a>
            <a href="sales_overview.php" class="admin-dashboard-card">
                <div class="dashboard-icon">📊</div>
                <h3>Sales Overview</h3>
                <p>View total sales, items sold, customers and store performance.</p>
            </a>
        </div>

       

    </main>

</div>

</body>
</html>