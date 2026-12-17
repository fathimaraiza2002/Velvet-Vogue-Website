<?php
session_start();

// Check admin login
if (!isset($_SESSION["admin_id"])) {
    header("Location: admin_login.php");
    exit;
}

require_once "db.php";

$adminName = $_SESSION["admin_name"] ?? "Admin";

// Escape values before displaying them on the page.
function vvSalesEscape($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// Run a prepared query using the selected date range.
function vvSalesQuery($conn, string $sql, string $startDateTime, string $endDateTime)
{
    $stmt = $conn->prepare($sql);

    if (!$stmt) {
        return false;
    }

    $stmt->bind_param("ss", $startDateTime, $endDateTime);

    if (!$stmt->execute()) {
        $stmt->close();
        return false;
    }

    $result = $stmt->get_result();
    $stmt->close();

    return $result;
}

// Set the reporting period.
$today = date('Y-m-d');
$period = $_GET['period'] ?? 'month';

$allowedPeriods = ['today', 'week', 'month', 'year', 'custom'];

if (!in_array($period, $allowedPeriods, true)) {
    $period = 'month';
}

switch ($period) {

    case 'today':
        $startDate = $today;
        $endDate = $today;
        break;

    case 'week':
        $startDate = date('Y-m-d', strtotime('monday this week'));
        $endDate = $today;
        break;

    case 'year':
        $startDate = date('Y-01-01');
        $endDate = $today;
        break;

    case 'custom':
        $startDate = $_GET['start_date'] ?? date('Y-m-01');
        $endDate = $_GET['end_date'] ?? $today;

        $validStart = DateTime::createFromFormat('!Y-m-d', $startDate);
        $validEnd = DateTime::createFromFormat('!Y-m-d', $endDate);

        if (
            !$validStart ||
            $validStart->format('Y-m-d') !== $startDate ||
            !$validEnd ||
            $validEnd->format('Y-m-d') !== $endDate ||
            $startDate > $endDate ||
            $endDate > $today
        ) {
            $startDate = date('Y-m-01');
            $endDate = $today;
            $period = 'month';
        }
        break;

    case 'month':
    default:
        $startDate = date('Y-m-01');
        $endDate = $today;
        $period = 'month';
        break;
}

$startDateTime = $startDate . ' 00:00:00';
$endDateTime = $endDate . ' 23:59:59';

// 1. Calculate total sales and delivered orders.
$salesResult = vvSalesQuery(
    $conn,
    "SELECT
        COALESCE(SUM(total_amount), 0) AS total_sales,
        COUNT(*) AS delivered_orders
     FROM orders
     WHERE LOWER(TRIM(order_status)) = 'delivered'
       AND order_date BETWEEN ? AND ?",
    $startDateTime,
    $endDateTime
);

$salesData = $salesResult ? $salesResult->fetch_assoc() : [];

$totalSales = (float)($salesData['total_sales'] ?? 0);
$deliveredOrders = (int)($salesData['delivered_orders'] ?? 0);


// 2. Calculate the total quantity of items sold.
$itemsResult = vvSalesQuery(
    $conn,
    "SELECT
        COALESCE(SUM(oi.quantity), 0) AS total_items
     FROM order_items oi
     INNER JOIN orders o ON o.order_id = oi.order_id
     WHERE LOWER(TRIM(o.order_status)) = 'delivered'
       AND o.order_date BETWEEN ? AND ?",
    $startDateTime,
    $endDateTime
);

$itemsData = $itemsResult ? $itemsResult->fetch_assoc() : [];

$totalItems = (int)($itemsData['total_items'] ?? 0);


// 3. Calculate order and customer counts.
$orderCountResult = vvSalesQuery(
    $conn,
    "SELECT
        COUNT(*) AS total_orders,

        COUNT(DISTINCT NULLIF(TRIM(customer_email), ''))
        AS total_customers,

        SUM(
            CASE
                WHEN LOWER(TRIM(order_status))
                IN ('pending', 'processing')
                THEN 1 ELSE 0
            END
        ) AS in_progress_orders,

        SUM(
            CASE
                WHEN LOWER(TRIM(order_status)) = 'shipped'
                THEN 1 ELSE 0
            END
        ) AS shipped_orders,

        SUM(
            CASE
                WHEN LOWER(TRIM(order_status))
                IN ('cancelled', 'canceled')
                THEN 1 ELSE 0
            END
        ) AS cancelled_orders

     FROM orders
     WHERE order_date BETWEEN ? AND ?",
    $startDateTime,
    $endDateTime
);

$orderData = $orderCountResult
    ? $orderCountResult->fetch_assoc()
    : [];

$totalOrders = (int)($orderData['total_orders'] ?? 0);
$totalCustomers = (int)($orderData['total_customers'] ?? 0);
$inProgressOrders = (int)($orderData['in_progress_orders'] ?? 0);
$shippedOrders = (int)($orderData['shipped_orders'] ?? 0);
$cancelledOrders = (int)($orderData['cancelled_orders'] ?? 0);


// 4. Prepare the sales trend chart.
$daysInRange = (int)(
    (strtotime($endDate) - strtotime($startDate)) / 86400
) + 1;

$groupExpression = $daysInRange <= 62
    ? "DATE(order_date)"
    : "DATE_FORMAT(order_date, '%Y-%m')";

$chartResult = vvSalesQuery(
    $conn,
    "SELECT
        $groupExpression AS sales_period,
        COALESCE(SUM(total_amount), 0) AS period_sales
     FROM orders
     WHERE LOWER(TRIM(order_status)) = 'delivered'
       AND order_date BETWEEN ? AND ?
     GROUP BY sales_period
     ORDER BY sales_period ASC",
    $startDateTime,
    $endDateTime
);

$chartLabels = [];
$chartValues = [];

if ($chartResult) {
    while ($chartRow = $chartResult->fetch_assoc()) {

        if ($daysInRange <= 62) {
            $chartLabels[] = date(
                'd M',
                strtotime($chartRow['sales_period'])
            );
        } else {
            $chartLabels[] = date(
                'M Y',
                strtotime($chartRow['sales_period'] . '-01')
            );
        }

        $chartValues[] = (float)$chartRow['period_sales'];
    }
}


// 5. Find the five best-selling products.
$topProductsResult = vvSalesQuery(
    $conn,
    "SELECT
        oi.product_name,
        COALESCE(SUM(oi.quantity), 0) AS items_sold
     FROM order_items oi
     INNER JOIN orders o ON o.order_id = oi.order_id
     WHERE LOWER(TRIM(o.order_status)) = 'delivered'
       AND o.order_date BETWEEN ? AND ?
     GROUP BY oi.product_name
     ORDER BY items_sold DESC, oi.product_name ASC
     LIMIT 5",
    $startDateTime,
    $endDateTime
);

$topProducts = [];

if ($topProductsResult) {
    while ($productRow = $topProductsResult->fetch_assoc()) {
        $topProducts[] = $productRow;
    }
}


// 6. Calculate items sold in each product category.
$categoryResult = vvSalesQuery(
    $conn,
    "SELECT
        COALESCE(c.category_name, 'Other') AS category_name,
        COALESCE(SUM(oi.quantity), 0) AS items_sold
     FROM order_items oi
     INNER JOIN orders o ON o.order_id = oi.order_id
     LEFT JOIN products p ON p.product_id = oi.product_id
     LEFT JOIN categories c ON c.category_id = p.category_id
     WHERE LOWER(TRIM(o.order_status)) = 'delivered'
       AND o.order_date BETWEEN ? AND ?
     GROUP BY c.category_name
     ORDER BY items_sold DESC",
    $startDateTime,
    $endDateTime
);

$categoryRows = [];

if ($categoryResult) {
    while ($categoryRow = $categoryResult->fetch_assoc()) {
        $categoryRows[] = $categoryRow;
    }
}


// 7. Get the eight most recent orders.
$recentOrdersResult = vvSalesQuery(
    $conn,
    "SELECT
        order_id,
        customer_name,
        total_amount,
        order_status,
        order_date
     FROM orders
     WHERE order_date BETWEEN ? AND ?
     ORDER BY order_date DESC, order_id DESC
     LIMIT 8",
    $startDateTime,
    $endDateTime
);

$recentOrders = [];

if ($recentOrdersResult) {
    while ($orderRow = $recentOrdersResult->fetch_assoc()) {
        $recentOrders[] = $orderRow;
    }
}


// Prepare chart information for JavaScript.
$chartLabelsJson = json_encode(
    $chartLabels,
    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
);

$chartValuesJson = json_encode(
    $chartValues,
    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
);

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Sales Overview | Velvet Vogue</title>

    <link rel="stylesheet" href="style.css">

    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

    <style>

        .sales-page {
            min-height: 100vh;
            padding: 30px;
            background: #f6f2ed;
            color: #3f3029;
        }

        .sales-container {
            max-width: 1250px;
            margin: 0 auto;
        }

        .sales-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 20px;
            margin-bottom: 25px;
        }

        .sales-header h1 {
            margin: 0 0 6px;
            color: #76513e;
        }

        .sales-header p {
            margin: 0;
            color: #796b62;
        }

        .sales-actions {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }

        .sales-link {
            display: inline-block;
            padding: 10px 16px;
            border-radius: 6px;
            background: #76513e;
            color: #fff;
            text-decoration: none;
        }

        .sales-link.secondary {
            background: #e8ddd3;
            color: #543a2d;
        }

        .sales-filter {
            display: flex;
            align-items: end;
            flex-wrap: wrap;
            gap: 12px;
            margin-bottom: 22px;
            padding: 17px;
            background: #fff;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(50,30,20,.06);
        }

        .sales-filter label {
            display: flex;
            flex-direction: column;
            gap: 5px;
            color: #67564c;
            font-size: 13px;
        }

        .sales-filter select,
        .sales-filter input {
            min-height: 39px;
            padding: 8px 10px;
            border: 1px solid #d8c9bd;
            border-radius: 5px;
            background: #fff;
            color: #3f3029;
        }

        .sales-filter button {
            min-height: 39px;
            padding: 8px 18px;
            border: 0;
            border-radius: 5px;
            background: #76513e;
            color: #fff;
            cursor: pointer;
        }

        .date-fields {
            display: contents;
        }

        .sales-cards {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 16px;
            margin-bottom: 22px;
        }

        .sales-card {
            padding: 20px;
            border-radius: 10px;
            background: #fff;
            box-shadow: 0 2px 10px rgba(50,30,20,.06);
            border-left: 4px solid #9a7158;
        }

        .sales-card .card-label {
            margin: 0 0 9px;
            color: #786b62;
            font-size: 14px;
        }

        .sales-card .card-value {
            margin: 0;
            color: #4c3529;
            font-size: 27px;
            font-weight: 700;
            overflow-wrap: anywhere;
        }

        .sales-card .card-note {
            margin: 7px 0 0;
            color: #94857b;
            font-size: 12px;
        }

        .sales-panels {
            display: grid;
            grid-template-columns: 1.5fr 1fr;
            gap: 18px;
            margin-bottom: 20px;
        }

        .sales-panel {
            min-width: 0;
            padding: 20px;
            border-radius: 10px;
            background: #fff;
            box-shadow: 0 2px 10px rgba(50,30,20,.06);
        }

        .sales-panel h2 {
            margin: 0 0 17px;
            color: #76513e;
            font-size: 19px;
        }

        .chart-wrap {
            position: relative;
            height: 300px;
        }

        .sales-table-wrap {
            overflow-x: auto;
        }

        .sales-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 14px;
        }

        .sales-table th,
        .sales-table td {
            padding: 12px 10px;
            border-bottom: 1px solid #eee6df;
            text-align: left;
            white-space: nowrap;
        }

        .sales-table th {
            color: #76513e;
            background: #faf7f4;
        }

        .sales-empty {
            padding: 18px 0;
            color: #8a7c72;
            text-align: center;
        }

        .status-pill {
            display: inline-block;
            padding: 5px 9px;
            border-radius: 20px;
            background: #eee7e1;
            color: #664a39;
            font-size: 12px;
        }

        .status-pill.delivered {
            background: #e2f1e7;
            color: #28633a;
        }

        .status-pill.cancelled {
            background: #f8e4e2;
            color: #9a3830;
        }

        .product-rank {
            display: flex;
            justify-content: space-between;
            gap: 12px;
            padding: 12px 0;
            border-bottom: 1px solid #eee6df;
        }

        .product-rank:last-child {
            border-bottom: 0;
        }

        .product-rank strong {
            color: #4c3529;
        }

        .product-rank span {
            color: #806b5d;
            white-space: nowrap;
        }

        .sales-note {
            margin: 0 0 20px;
            padding: 12px 15px;
            border-left: 4px solid #b68c6d;
            border-radius: 5px;
            background: #fffaf5;
            color: #69594e;
            font-size: 13px;
        }

        @media (max-width: 850px) {
            .sales-cards {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .sales-panels {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 560px) {
            .sales-page {
                padding: 16px;
            }

            .sales-header {
                align-items: flex-start;
                flex-direction: column;
            }

            .sales-cards {
                grid-template-columns: 1fr;
            }

            .sales-filter {
                align-items: stretch;
                flex-direction: column;
            }

            .sales-filter label,
            .sales-filter select,
            .sales-filter input,
            .sales-filter button {
                width: 100%;
                box-sizing: border-box;
            }
        }

    </style>
</head>

<body>
<div class="sales-page">

    <!-- Same header style as Customer Messages -->
<header class="admin-header">

    <div class="admin-header-brand">
        <h1>Velvet Vogue</h1>
        <p>Sales Overview</p>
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

    <main class="sales-container">

        <p class="sales-intro">
            Welcome,
            <?php echo vvSalesEscape($adminName); ?>.
            Here's your store performance.
        </p>

        <!-- Keep your existing Date filter here -->

    

        <!-- Date filter -->
        <form method="GET" class="sales-filter">

            <label>
                Reporting period

                <select name="period" id="periodSelect">

                    <option value="today"
                        <?php echo $period === 'today' ? 'selected' : ''; ?>>
                        Today
                    </option>

                    <option value="week"
                        <?php echo $period === 'week' ? 'selected' : ''; ?>>
                        This Week
                    </option>

                    <option value="month"
                        <?php echo $period === 'month' ? 'selected' : ''; ?>>
                        This Month
                    </option>

                    <option value="year"
                        <?php echo $period === 'year' ? 'selected' : ''; ?>>
                        This Year
                    </option>

                    <option value="custom"
                        <?php echo $period === 'custom' ? 'selected' : ''; ?>>
                        Custom Range
                    </option>

                </select>
            </label>


            <div class="date-fields"
                 id="customDateFields"
                 style="<?php echo $period === 'custom'
                    ? 'display:contents;'
                    : 'display:none;'; ?>">

                <label>
                    From

                    <input
                        type="date"
                        name="start_date"
                        value="<?php echo vvSalesEscape($startDate); ?>"
                        max="<?php echo vvSalesEscape($today); ?>">
                </label>

                <label>
                    To

                    <input
                        type="date"
                        name="end_date"
                        value="<?php echo vvSalesEscape($endDate); ?>"
                        max="<?php echo vvSalesEscape($today); ?>">
                </label>

            </div>

            <button type="submit">
                Apply Filter
            </button>

        </form>


        <!-- Explanation of the sales calculation -->
        <p class="sales-note">
            Sales revenue and items sold are calculated from
            <strong>Delivered</strong> orders only.
            Other order statuses are shown separately.
            Customer count means unique customer email addresses
            with orders during the selected period.
        </p>


        <!-- Summary cards -->
        <section class="sales-cards">

            <article class="sales-card">
                <p class="card-label">Total Sales</p>

                <p class="card-value">
                    LKR <?php echo number_format($totalSales, 2); ?>
                </p>

                <p class="card-note">
                    Delivered order values
                </p>
            </article>


            <article class="sales-card">
                <p class="card-label">Items Sold</p>

                <p class="card-value">
                    <?php echo number_format($totalItems); ?>
                </p>

                <p class="card-note">
                    Quantity in delivered orders
                </p>
            </article>


            <article class="sales-card">
                <p class="card-label">Total Orders</p>

                <p class="card-value">
                    <?php echo number_format($totalOrders); ?>
                </p>

                <p class="card-note">
                    All order statuses
                </p>
            </article>


            <article class="sales-card">
                <p class="card-label">Customers</p>

                <p class="card-value">
                    <?php echo number_format($totalCustomers); ?>
                </p>

                <p class="card-note">
                    Unique customer email addresses
                </p>
            </article>


            <article class="sales-card">
                <p class="card-label">Orders in Progress</p>

                <p class="card-value">
                    <?php echo number_format($inProgressOrders); ?>
                </p>

                <p class="card-note">
                    Pending and processing
                </p>
            </article>


            <article class="sales-card">
                <p class="card-label">Shipped Orders</p>

                <p class="card-value">
                    <?php echo number_format($shippedOrders); ?>
                </p>

                <p class="card-note">
                    Orders on the way to customers
                </p>
            </article>


            <article class="sales-card">
                <p class="card-label">Delivered Orders</p>

                <p class="card-value">
                    <?php echo number_format($deliveredOrders); ?>
                </p>

                <p class="card-note">
                    Completed orders in this period
                </p>
            </article>


            <article class="sales-card">
                <p class="card-label">Cancelled Orders</p>

                <p class="card-value">
                    <?php echo number_format($cancelledOrders); ?>
                </p>

                <p class="card-note">
                    Cancelled in this period
                </p>
            </article>

        </section>


        <!-- Sales trend and best-selling products -->
        <section class="sales-panels">

            <div class="sales-panel">

                <h2>Sales Trend</h2>

                <div class="chart-wrap">
                    <canvas id="salesChart"></canvas>
                </div>

                <?php if (empty($chartValues)) { ?>
                    <p class="sales-empty">
                        No delivered sales were recorded for this period.
                    </p>
                <?php } ?>

            </div>


            <div class="sales-panel">

                <h2>Best-Selling Products</h2>

                <?php if ($topProducts) { ?>

                    <?php foreach ($topProducts as $index => $product) { ?>

                        <div class="product-rank">

                            <strong>
                                <?php
                                echo ($index + 1) . '. ' .
                                    vvSalesEscape($product['product_name']);
                                ?>
                            </strong>

                            <span>
                                <?php
                                echo number_format(
                                    (int)$product['items_sold']
                                );
                                ?>
                                sold
                            </span>

                        </div>

                    <?php } ?>

                <?php } else { ?>

                    <p class="sales-empty">
                        No delivered product sales for this period.
                    </p>

                <?php } ?>

            </div>

        </section>


        <!-- Category sales and reporting period -->
        <section class="sales-panels">

            <div class="sales-panel">

                <h2>Items Sold by Category</h2>

                <?php if ($categoryRows) { ?>

                    <div class="sales-table-wrap">

                        <table class="sales-table">

                            <thead>
                                <tr>
                                    <th>Category</th>
                                    <th>Items Sold</th>
                                </tr>
                            </thead>

                            <tbody>

                                <?php foreach ($categoryRows as $categoryRow) { ?>

                                    <tr>

                                        <td>
                                            <?php
                                            echo vvSalesEscape(
                                                $categoryRow['category_name']
                                            );
                                            ?>
                                        </td>

                                        <td>
                                            <?php
                                            echo number_format(
                                                (int)$categoryRow['items_sold']
                                            );
                                            ?>
                                        </td>

                                    </tr>

                                <?php } ?>

                            </tbody>

                        </table>

                    </div>

                <?php } else { ?>

                    <p class="sales-empty">
                        No category sales to display for this period.
                    </p>

                <?php } ?>

            </div>


            <div class="sales-panel">

                <h2>Reporting Period</h2>

                <p>
                    <strong>From:</strong>
                    <?php echo date('d M Y', strtotime($startDate)); ?>
                </p>

                <p>
                    <strong>To:</strong>
                    <?php echo date('d M Y', strtotime($endDate)); ?>
                </p>

                <p>
                    <strong>Revenue basis:</strong>
                    Delivered orders
                </p>

                <p>
                    <strong>Currency:</strong>
                    Sri Lankan Rupees (LKR)
                </p>

            </div>

        </section>


        <!-- Recent orders -->
        <section class="sales-panel">

            <h2>Recent Orders</h2>

            <div class="sales-table-wrap">

                <table class="sales-table">

                    <thead>
                        <tr>
                            <th>Order ID</th>
                            <th>Customer</th>
                            <th>Order Date</th>
                            <th>Amount</th>
                            <th>Status</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php if ($recentOrders) { ?>

                            <?php foreach ($recentOrders as $recentOrder) {

                                $statusClass = strtolower(
                                    trim($recentOrder['order_status'] ?? '')
                                );

                            ?>

                                <tr>

                                    <td>
                                        #<?php
                                        echo (int)$recentOrder['order_id'];
                                        ?>
                                    </td>

                                    <td>
                                        <?php
                                        echo vvSalesEscape(
                                            $recentOrder['customer_name']
                                        );
                                        ?>
                                    </td>

                                    <td>
                                        <?php
                                        echo $recentOrder['order_date']
                                            ? date(
                                                'd M Y',
                                                strtotime($recentOrder['order_date'])
                                            )
                                            : '—';
                                        ?>
                                    </td>

                                    <td>
                                        LKR <?php
                                        echo number_format(
                                            (float)$recentOrder['total_amount'],
                                            2
                                        );
                                        ?>
                                    </td>

                                    <td>

                                        <span class="status-pill <?php
                                            echo $statusClass === 'delivered'
                                                ? 'delivered'
                                                : (
                                                    in_array(
                                                        $statusClass,
                                                        ['cancelled', 'canceled'],
                                                        true
                                                    )
                                                    ? 'cancelled'
                                                    : ''
                                                );
                                        ?>">

                                            <?php
                                            echo vvSalesEscape(
                                                $recentOrder['order_status']
                                            );
                                            ?>

                                        </span>

                                    </td>

                                </tr>

                            <?php } ?>

                        <?php } else { ?>

                            <tr>
                                <td colspan="5" class="sales-empty">
                                    No orders found for this period.
                                </td>
                            </tr>

                        <?php } ?>

                    </tbody>

                </table>

            </div>

        </section>

    </main>

</div>


<!-- JavaScript for date filter and sales chart -->
<script>

const periodSelect = document.getElementById('periodSelect');
const customDateFields = document.getElementById('customDateFields');

periodSelect.addEventListener('change', function () {

    customDateFields.style.display =
        this.value === 'custom' ? 'contents' : 'none';

});


const salesLabels = <?php echo $chartLabelsJson ?: '[]'; ?>;
const salesValues = <?php echo $chartValuesJson ?: '[]'; ?>;

const salesCanvas = document.getElementById('salesChart');

if (salesCanvas && typeof Chart !== 'undefined') {

    new Chart(salesCanvas, {

        type: 'line',

        data: {

            labels: salesLabels,

            datasets: [{

                label: 'Sales (LKR)',

                data: salesValues,

                borderColor: '#8b6048',

                backgroundColor: 'rgba(139, 96, 72, 0.16)',

                borderWidth: 2,

                fill: true,

                tension: 0.3

            }]

        },

        options: {

            responsive: true,

            maintainAspectRatio: false,

            plugins: {
                legend: {
                    display: false
                }
            },

            scales: {

                y: {
                    beginAtZero: true,

                    ticks: {
                        callback: value =>
                            'LKR ' + Number(value).toLocaleString()
                    }
                }

            }

        }

    });

}

</script>

</body>
</html>