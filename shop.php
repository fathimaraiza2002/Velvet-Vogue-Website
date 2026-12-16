
<?php
require_once "db.php";

// Read the selected search and filter options
$search = trim($_GET['search'] ?? '');
$category = trim($_GET['category'] ?? '');
$subcategory = trim($_GET['subcategory'] ?? '');
$size = trim($_GET['size'] ?? '');
$sort = trim($_GET['sort'] ?? '');

// Allow only the three main collections
$allowedCategories = [
    "Women's Wear",
    "Men's Wear",
    "Accessories"
];

if (!in_array($category, $allowedCategories, true)) {
    $category = '';
}

// Allow only the two price sorting options
if (!in_array($sort, ['low-high', 'high-low'], true)) {
    $sort = '';
}

// Display three products at a time
$productsPerPage = 3;
$currentPage = max(1, (int)($_GET['page'] ?? 1));

// Build the product filters
$where = " WHERE p.is_active = 1";

if ($search !== '') {
    $safeSearch = $conn->real_escape_string($search);
    $where .= " AND p.product_name LIKE '%$safeSearch%'";
}

if ($category !== '') {
    $safeCategory = $conn->real_escape_string($category);
    $where .= " AND c.category_name = '$safeCategory'";
}

if ($subcategory !== '') {
    $safeSubcategory = $conn->real_escape_string($subcategory);
    $where .= " AND p.subcategory = '$safeSubcategory'";
}

if ($size !== '') {
    $safeSize = $conn->real_escape_string($size);

    $where .= " AND EXISTS (
        SELECT 1
        FROM product_variants v
        WHERE v.product_id = p.product_id
          AND v.size = '$safeSize'
    )";
}

// Count products matching the filters
$countSql = "
    SELECT COUNT(*) AS total
    FROM products p
    INNER JOIN categories c
        ON p.category_id = c.category_id
    $where
";

$countResult = $conn->query($countSql);
$totalProducts = (int)$countResult->fetch_assoc()['total'];

// Calculate the page count
$totalPages = max(1, (int)ceil($totalProducts / $productsPerPage));
$currentPage = min($currentPage, $totalPages);

$offset = ($currentPage - 1) * $productsPerPage;

// Set the price order

if ($sort === 'low-high') {

    $orderBy = "p.price ASC";

} elseif ($sort === 'high-low') {

    $orderBy = "p.price DESC";

} elseif ($category === '') {

    // Mix the three collections on the All page
    $orderBy = "
        CASE p.product_name

            WHEN 'Floral Midi Dress' THEN 1
            WHEN 'Classic Polo Shirt' THEN 2
            WHEN 'Pearl Necklace' THEN 3

            WHEN 'Elegant Maxi Dress' THEN 4
            WHEN 'Casual Hoodie' THEN 5
            WHEN 'Classic Ring' THEN 6

            WHEN 'Casual Summer Dress' THEN 7
            WHEN 'Formal Shirt' THEN 8
            WHEN 'Charm Bracelet' THEN 9

            ELSE 10

        END";

} else {

    $orderBy = "p.product_id ASC";

}


// Get the products for the current page
$productSql = "
    SELECT p.*, c.category_name
    FROM products p
    INNER JOIN categories c
        ON p.category_id = c.category_id
    $where
    ORDER BY $orderBy
    LIMIT $productsPerPage OFFSET $offset
";

$productResult = $conn->query($productSql);

// Get subcategories for the Clothing Type dropdown
$subcategorySql = "
    SELECT DISTINCT p.subcategory
    FROM products p
    INNER JOIN categories c
        ON p.category_id = c.category_id
    WHERE p.is_active = 1
      AND p.subcategory IS NOT NULL
      AND p.subcategory != ''
";

if ($category !== '') {
    $safeCategory = $conn->real_escape_string($category);
    $subcategorySql .= " AND c.category_name = '$safeCategory'";
}

$subcategorySql .= " ORDER BY p.subcategory";

$subcategoryResult = $conn->query($subcategorySql);

// Keep filters when moving between pages
$paginationParams = $_GET;
unset($paginationParams['page']);

// Prepare the category navigation links
$categoryLinks = [
    'All' => '',
    "Women's Wear" => "Women's Wear",
    "Men's Wear" => "Men's Wear",
    'Accessories' => 'Accessories'
];

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Shop Our Collection | Velvet Vogue</title>

    <link rel="stylesheet" href="style.css?v=5">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
</head>

<body>


<!-- Navigation bar -->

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
        <a href="shop.php" class="active">Shop</a>
        <a href="login.php">Login</a>
        <a href="cart.php">Cart</a>
        <a href="contact.php">Contact</a>
        <a href="order_tracking.php">Track Order</a>
        <a href="register.php" class="account-icon" title="Create Account">
            <i class="fa-solid fa-user-plus"></i>
        </a>
    </nav>

</header>



<main class="shop-container">

    <!-- Shop heading -->

    <section class="shop-heading">

        <h1>Shop Our Collection</h1>

        <p>Explore our latest clothing styles.</p>

    </section>


    <!-- Search bar -->
<!-- Search bar -->

<form method="GET" action="shop.php" class="search-form">

    <input
        type="hidden"
        name="category"
        value="<?php echo htmlspecialchars($category); ?>"
    >

    <div class="search-box">

        <input
            type="text"
            name="search"
            class="search-input"
            placeholder="Search for clothing..."
            value="<?php echo htmlspecialchars($search); ?>"
        >

        <button type="submit" class="search-button" aria-label="Search">
            <i class="fa-solid fa-magnifying-glass"></i>
        </button>

    </div>

</form>


    <!-- Main category navigation -->

    <div class="category-navigation">

        <?php foreach ($categoryLinks as $label => $categoryValue) {

            $tabParams = $_GET;

            unset($tabParams['page']);
            unset($tabParams['subcategory']);

            if ($categoryValue === '') {
                unset($tabParams['category']);
            } else {
                $tabParams['category'] = $categoryValue;
            }

            $tabUrl = 'shop.php?' . http_build_query($tabParams);

            $isActive = ($category === $categoryValue);
        ?>

            <a
                href="<?php echo htmlspecialchars($tabUrl); ?>"
                class="<?php echo $isActive ? 'active' : ''; ?>"
            >
                <?php echo htmlspecialchars($label); ?>
            </a>

        <?php } ?>

    </div>


    <!-- Filters -->

    <form method="GET" action="shop.php" class="filter-form">

        <input
            type="hidden"
            name="category"
            value="<?php echo htmlspecialchars($category); ?>"
        >

        <input
            type="hidden"
            name="search"
            value="<?php echo htmlspecialchars($search); ?>"
        >


        <!-- Size filter -->

        <select name="size" aria-label="Filter by size"
        onchange="this.form.submit()">

            <option value="">Size</option>

            <?php
            $sizes = ['XS', 'S', 'M', 'L', 'XL'];

            foreach ($sizes as $availableSize) {
            ?>

                <option
                    value="<?php echo $availableSize; ?>"
                    <?php if ($size === $availableSize) echo 'selected'; ?>
                >
                    <?php echo $availableSize; ?>
                </option>

            <?php } ?>

        </select>


        <!-- Price sorting -->

        <select name="sort" aria-label="Sort by price"
        onchange="this.form.submit()">

            <option value="">Price Range</option>

            <option
                value="low-high"
                <?php if ($sort === 'low-high') echo 'selected'; ?>
            >
                Lowest to Highest
            </option>

            <option
                value="high-low"
                <?php if ($sort === 'high-low') echo 'selected'; ?>
            >
                Highest to Lowest
            </option>

        </select>


        <!-- Clothing type / subcategory -->

       <select name="subcategory" aria-label="Filter by clothing type"
        onchange="this.form.submit()">

            <option value="">Clothing Type</option>

            <?php while ($sub = $subcategoryResult->fetch_assoc()) { ?>

                <option
                    value="<?php echo htmlspecialchars($sub['subcategory']); ?>"
                    <?php
                    if ($subcategory === $sub['subcategory']) {
                        echo 'selected';
                    }
                    ?>
                >
                    <?php echo htmlspecialchars($sub['subcategory']); ?>
                </option>

            <?php } ?>

        </select>


        <button type="submit" class="filter-button">
            Apply
        </button>

        <a href="shop.php" class="clear-button">
            Clear
        </a>

    </form>


    <!-- Product information -->

    <p class="product-count">

        <?php if ($totalProducts > 0) { ?>

            Showing <?php echo $offset + 1; ?> -
            <?php echo min($offset + $productsPerPage, $totalProducts); ?>
            of <?php echo $totalProducts; ?> products

        <?php } else { ?>

            No products found

        <?php } ?>

    </p>


    <!-- Product cards -->

    <section class="product-grid">

        <?php if ($productResult && $productResult->num_rows > 0) { ?>

            <?php while ($product = $productResult->fetch_assoc()) { ?>

                <?php

                $productId = (int)$product['product_id'];

             
// Get the available sizes in the correct order
$sizeQuery = $conn->query("
    SELECT DISTINCT size
    FROM product_variants
    WHERE product_id = $productId
      AND size IS NOT NULL
      AND size != ''
    ORDER BY
        CASE
            WHEN size REGEXP '^[0-9]+$' THEN 0
            ELSE 1
        END,
        CASE
            WHEN size REGEXP '^[0-9]+$'
            THEN CAST(size AS UNSIGNED)
        END ASC,
        FIELD(size, 'XS', 'S', 'M', 'L', 'XL')
");


                // Get the available colours and their image names
                $colourQuery = $conn->query("
                    SELECT colour, MIN(image_path) AS image_path
                    FROM product_variants
                    WHERE product_id = $productId
                      AND colour IS NOT NULL
                      AND colour != ''
                    GROUP BY colour
                    ORDER BY colour
                ");

              
$swatchColours = [
    'black'       => '#111111',
    'brown' => '#8B4513',
    'navy blue'   => '#272B70',
    'blue'        => '#647DE5',
    'light blue'  => '#87CEEB',
    'powder blue' => '#ADD8E6',
    'pink'        => '#E34BB6',
    'cream'       => '#D9D78B',
    'beige'       => '#D6C2A0',
    'grey'        => '#808080',
    'olive'       => '#6C8247',
    'maroon'      => '#762B3D',
    'red'         => '#C83232',
    'green'       => '#478052',
    'white' => '#FFFFFF',
    'ivory' => '#FFFFF0',
    'dusty pink'   => '#D8A0A8',
'forest green' => '#355E3B',
'light brown'  => '#C49A6C',

    // Jewellery colours
    'gold'        => '#D4AF37',
    'silver'      => '#C0C0C0',
    'rose gold'   => '#B76E79',
    'pearl white' => '#F5F0E6'
];

                

                ?>

                <article class="product-card">

                    <!-- Product image -->

                    <div class="product-image">

                        <img
                            src="images/<?php echo htmlspecialchars($product['main_image']); ?>"
                            alt="<?php echo htmlspecialchars($product['product_name']); ?>"
                        >

                    </div>


                    <!-- Product information -->

                    <div class="product-details">

                        <p class="product-category">
                            <?php echo htmlspecialchars($product['category_name']); ?>
                        </p>

                        <h3>
                            <?php echo htmlspecialchars($product['product_name']); ?>
                        </h3>

                        <p class="product-price">
                            LKR <?php echo number_format($product['price'], 0); ?>
                        </p>

                        <!-- Product description -->
<?php if (!empty($product['description'])) { ?>
    <p class="product-description">
        <?php echo htmlspecialchars($product['description']); ?>
    </p>
<?php } ?>
                        <!-- Available sizes -->

                            
<?php if (
    (
        $product['category_name'] !== 'Accessories'
        || strtolower(trim($product['subcategory'] ?? '')) === 'footwear'
    )
    && $sizeQuery
    && $sizeQuery->num_rows > 0
) { ?>


                            <p class="option-heading">Available Sizes</p>

                            <div class="size-options">

                                <?php while ($sizeRow = $sizeQuery->fetch_assoc()) { ?>

                                    <button
                                        type="button"
                                        class="size-option"
                                        data-size="<?php echo htmlspecialchars($sizeRow['size']); ?>"
                                    >
                                        <?php echo htmlspecialchars($sizeRow['size']); ?>
                                    </button>

                                <?php } ?>

                            </div>

                        <?php } ?>


                        
<!-- AVAILABLE COLOURS -->

<?php if ($colourQuery && $colourQuery->num_rows > 0) { ?>

    <p class="option-heading">Available Colours</p>

    <div class="colour-options">

        <?php while ($colourRow = $colourQuery->fetch_assoc()) {

            $colourName = trim($colourRow['colour']);

            $colourKey = strtolower($colourName);

            $colourHex = $swatchColours[$colourKey] ?? '#C9B49F';

        ?>

            <button
                type="button"
                class="colour-option"
                title="<?php echo htmlspecialchars($colourName); ?>"
                data-colour="<?php echo htmlspecialchars($colourName); ?>"
                data-image="<?php echo htmlspecialchars($colourRow['image_path']); ?>"
                aria-label="<?php echo htmlspecialchars($colourName); ?>"
            >

                <span
                    class="colour-dot"
                    style="background-color: <?php echo $colourHex; ?> !important;"
                ></span>

                <span class="colour-label">
                    <?php echo htmlspecialchars($colourName); ?>
                </span>

            </button>

        <?php } ?>

    </div>

<?php } ?>

<?php
$isDress = stripos(
    (string)($product['subcategory'] ?? ''),
    'dress'
) !== false;
?>

<?php
$productName = strtolower($product['product_name'] ?? '');
$subcategoryName = strtolower($product['subcategory'] ?? '');

$isDress = strpos($subcategoryName, 'dress') !== false;

$isWomensClassicShirt =
    stripos($product['category_name'], "women") !== false &&
    strpos($productName, 'classic shirt') !== false;
?>


<?php
$productName = strtolower(trim($product['product_name'] ?? ''));
$categoryName = strtolower(trim($product['category_name'] ?? ''));

$isWomen = strpos($categoryName, 'women') !== false;
$isMen = strpos($categoryName, 'men') !== false && !$isWomen;
$isAccessories = strpos($categoryName, 'accessories') !== false;

$guideType = '';

// WOMEN'S WEAR
if ($isWomen) {

    if (strpos($productName, 'floral midi dress') !== false) {
        $guideType = 'floral-midi';
    }
    elseif (strpos($productName, 'elegant maxi dress') !== false) {
        $guideType = 'maxi-dress';
    }
    elseif (strpos($productName, 'casual summer dress') !== false) {
        $guideType = 'summer-dress';
    }
    elseif (strpos($productName, 'classic shirt') !== false) {
        $guideType = 'womens-shirt';
    }

}

// MEN'S WEAR
elseif ($isMen) {

    if (strpos($productName, 'boys') !== false &&
        strpos($productName, 'shirt') !== false) {
        $guideType = 'boys-shirt';
    }
    elseif (strpos($productName, 'formal shirt') !== false) {
        $guideType = 'formal-shirt';
    }
    elseif (strpos($productName, 'hoodie') !== false) {
        $guideType = 'mens-hoodie';
    }
    elseif (strpos($productName, 'polo') !== false ||
            strpos($productName, 't-shirt') !== false ||
            strpos($productName, 'tshirt') !== false) {
        $guideType = 'mens-tshirt';
    }

}
// ACCESSORIES
elseif ($isAccessories && strpos($productName, 'handbag') !== false) {
    $guideType = 'handbag';
}
?>


<?php if ($guideType !== '') { ?>

    <button
        type="button"
        class="size-guide-button"
        data-guide="<?php echo htmlspecialchars($guideType); ?>"
        onclick="openSizeGuide(this)">

        View Size Measurements

    </button>

<?php } ?>


                        <!-- Add to Cart -->

                        
<button
    type="button"
    class="add-to-cart"
    onclick="addToCart(this)"
    data-product-id="<?php echo (int)$product['product_id']; ?>"
    data-product-name="<?php echo htmlspecialchars($product['product_name'], ENT_QUOTES); ?>"
    data-price="<?php echo (float)$product['price']; ?>"
>
    Add to Cart
</button>


                    </div>

                </article>

            <?php } ?>

        <?php } else { ?>

            <div class="empty-message">

                <h3>No products found</h3>

                <p>Try another category or search for a different product.</p>

            </div>

        <?php } ?>

    </section>


    <!-- Previous and Next buttons -->

    <?php if ($totalPages > 1) { ?>

        <div class="pagination">

            <?php if ($currentPage > 1) {

                $previousParams = $paginationParams;
                $previousParams['page'] = $currentPage - 1;

                $previousUrl = 'shop.php?' . http_build_query($previousParams);

            ?>

                <a href="<?php echo htmlspecialchars($previousUrl); ?>">
                    Previous
                </a>

            <?php } ?>


            <span>
                Page <?php echo $currentPage; ?>
                of <?php echo $totalPages; ?>
            </span>


            <?php if ($currentPage < $totalPages) {

                $nextParams = $paginationParams;
                $nextParams['page'] = $currentPage + 1;

                $nextUrl = 'shop.php?' . http_build_query($nextParams);

            ?>

                <a href="<?php echo htmlspecialchars($nextUrl); ?>">
                    Next
                </a>

            <?php } ?>

        </div>

    <?php } ?>

</main>


<!-- Footer -->


<footer class="site-footer">

    <div style="display: flex; justify-content: space-between; align-items: center; width: 100%;">

        <h2 style="margin: 0; font-family: Georgia, serif; font-style: italic;">
            Velvet Vogue
        </h2>

        <p style="margin: 0; text-align: right;">
            ✉ support@velvetvogue.lk
        </p>

    </div>

    <hr>

    <p class="copyright">
        &copy; <?php echo date("Y"); ?>
        Velvet Vogue. All Rights Reserved.
    </p>

</footer>

<div id="sizeGuideModal" class="size-guide-modal">

    <div class="size-guide-content">

        <button type="button"
                class="size-guide-close"
                onclick="closeSizeGuide()">
            &times;
        </button>

        <!-- HANDBAG SIZE GUIDE -->
        <div id="handbagGuide" class="size-guide-section" style="display:none;">

            <h2>Handbag Size Guide</h2>
            <p class="size-guide-note">Handbag measurements in centimetres (cm).</p>

            <div class="size-guide-table-wrapper">
                <table class="size-guide-table">
                    <thead>
                        <tr>
                            <th>Measurement</th>
                            <th>Size (cm)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr><td>Width</td><td>30</td></tr>
                        <tr><td>Height</td><td>23</td></tr>
                        <tr><td>Depth</td><td>12</td></tr>
                        <tr><td>Handle Drop</td><td>12</td></tr>
                        <tr><td>Shoulder Strap Length</td><td>110–125</td></tr>
                    </tbody>
                </table>
            </div>

            <!-- HANDBAG INSTRUCTIONS ONLY -->
            <div class="measurement-help">
                <p><strong>Width:</strong> Measure across the front of the handbag.</p>
                <p><strong>Height:</strong> Measure from the bottom to the top of the bag.</p>
                <p><strong>Depth:</strong> Measure across the side of the handbag.</p>
                <p><strong>Handle Drop:</strong> Measure from the top of the handle to the top of the bag.</p>
                <p><strong>Shoulder Strap Length:</strong> Measure the full length of the shoulder strap.</p>
            </div>

        </div>

       

        <!-- 1. FLORAL MIDI DRESS -->
        <div id="floralMidiGuide" class="size-guide-section" style="display:none;">

            <h2>Floral Midi Dress Size Guide</h2>
            <p class="size-guide-note">Measurements in centimetres (cm).</p>

            <div class="size-guide-table-wrapper">
                <table class="size-guide-table">
                    <thead>
                        <tr>
                            <th>Size</th>
                            <th>Bust</th>
                            <th>Waist</th>
                            <th>Hips</th>
                            <th>Dress Length</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr><td>XS</td><td>78–82</td><td>60–64</td><td>86–90</td><td>110</td></tr>
                        <tr><td>S</td><td>83–87</td><td>65–69</td><td>91–95</td><td>112</td></tr>
                        <tr><td>M</td><td>88–92</td><td>70–74</td><td>96–100</td><td>114</td></tr>
                        <tr><td>L</td><td>93–97</td><td>75–79</td><td>101–105</td><td>116</td></tr>
                        <tr><td>XL</td><td>98–103</td><td>80–85</td><td>106–111</td><td>118</td></tr>
                    </tbody>
                </table>
            </div>
        </div>


        <!-- 2. ELEGANT MAXI DRESS -->
        <div id="maxiDressGuide" class="size-guide-section" style="display:none;">

            <h2>Elegant Maxi Dress Size Guide</h2>
            <p class="size-guide-note">Measurements in centimetres (cm).</p>

            <div class="size-guide-table-wrapper">
                <table class="size-guide-table">
                    <thead>
                        <tr>
                            <th>Size</th>
                            <th>Bust</th>
                            <th>Waist</th>
                            <th>Hips</th>
                            <th>Dress Length</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr><td>XS</td><td>78–82</td><td>60–64</td><td>86–90</td><td>135</td></tr>
                        <tr><td>S</td><td>83–87</td><td>65–69</td><td>91–95</td><td>137</td></tr>
                        <tr><td>M</td><td>88–92</td><td>70–74</td><td>96–100</td><td>139</td></tr>
                        <tr><td>L</td><td>93–97</td><td>75–79</td><td>101–105</td><td>141</td></tr>
                        <tr><td>XL</td><td>98–103</td><td>80–85</td><td>106–111</td><td>143</td></tr>
                    </tbody>
                </table>
            </div>
        </div>


        <!-- 3. CASUAL SUMMER DRESS -->
        <div id="summerDressGuide" class="size-guide-section" style="display:none;">

            <h2>Casual Summer Dress Size Guide</h2>
            <p class="size-guide-note">Measurements in centimetres (cm).</p>

            <div class="size-guide-table-wrapper">
                <table class="size-guide-table">
                    <thead>
                        <tr>
                            <th>Size</th>
                            <th>Bust</th>
                            <th>Waist</th>
                            <th>Hips</th>
                            <th>Dress Length</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr><td>XS</td><td>78–82</td><td>60–64</td><td>86–90</td><td>110</td></tr>
                        <tr><td>S</td><td>83–87</td><td>65–69</td><td>91–95</td><td>112</td></tr>
                        <tr><td>M</td><td>88–92</td><td>70–74</td><td>96–100</td><td>114</td></tr>
                        <tr><td>L</td><td>93–97</td><td>75–79</td><td>101–105</td><td>116</td></tr>
                        <tr><td>XL</td><td>98–103</td><td>80–85</td><td>106–111</td><td>118</td></tr>
                    </tbody>
                </table>
            </div>
        </div>


        <!-- 4. WOMEN'S CLASSIC SHIRT -->
        <div id="womensShirtGuide" class="size-guide-section" style="display:none;">

            <h2>Women's Classic Shirt Size Guide</h2>
            <p class="size-guide-note">Measurements in centimetres (cm).</p>

            <div class="size-guide-table-wrapper">
                <table class="size-guide-table">
                    <thead>
                        <tr>
                            <th>Size</th>
                            <th>Bust</th>
                            <th>Shoulder</th>
                            <th>Sleeve Length</th>
                            <th>Shirt Length</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr><td>XS</td><td>82</td><td>35</td><td>57</td><td>60</td></tr>
                        <tr><td>S</td><td>86</td><td>36</td><td>58</td><td>62</td></tr>
                        <tr><td>M</td><td>92</td><td>38</td><td>59</td><td>64</td></tr>
                        <tr><td>L</td><td>98</td><td>40</td><td>60</td><td>66</td></tr>
                        <tr><td>XL</td><td>104</td><td>42</td><td>61</td><td>68</td></tr>
                    </tbody>
                </table>
            </div>
        </div>


        <!-- 5. MEN'S POLO / T-SHIRT -->
        <div id="mensTshirtGuide" class="size-guide-section" style="display:none;">

            <h2>Men's T-Shirt / Polo Shirt Size Guide</h2>
            <p class="size-guide-note">Measurements in centimetres (cm).</p>

            <div class="size-guide-table-wrapper">
                <table class="size-guide-table">
                    <thead>
                        <tr>
                            <th>Size</th>
                            <th>Chest</th>
                            <th>Shoulder</th>
                            <th>Sleeve Length</th>
                            <th>Shirt Length</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr><td>S</td><td>92</td><td>42</td><td>20</td><td>68</td></tr>
                        <tr><td>M</td><td>98</td><td>44</td><td>21</td><td>70</td></tr>
                        <tr><td>L</td><td>104</td><td>46</td><td>22</td><td>72</td></tr>
                        <tr><td>XL</td><td>110</td><td>48</td><td>23</td><td>74</td></tr>
                    </tbody>
                </table>
            </div>
        </div>


        <!-- 6. MEN'S HOODIE -->
        <div id="mensHoodieGuide" class="size-guide-section" style="display:none;">

            <h2>Men's Hoodie Size Guide</h2>
            <p class="size-guide-note">Measurements in centimetres (cm).</p>

            <div class="size-guide-table-wrapper">
                <table class="size-guide-table">
                    <thead>
                        <tr>
                            <th>Size</th>
                            <th>Chest</th>
                            <th>Shoulder</th>
                            <th>Sleeve Length</th>
                            <th>Hoodie Length</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr><td>S</td><td>106</td><td>46</td><td>61</td><td>66</td></tr>
                        <tr><td>M</td><td>112</td><td>48</td><td>62</td><td>68</td></tr>
                        <tr><td>L</td><td>118</td><td>50</td><td>63</td><td>70</td></tr>
                        <tr><td>XL</td><td>124</td><td>52</td><td>64</td><td>72</td></tr>
                    </tbody>
                </table>
            </div>
        </div>


        <!-- 7. MEN'S FORMAL SHIRT -->
        <div id="mensFormalGuide" class="size-guide-section" style="display:none;">

            <h2>Men's Formal Shirt Size Guide</h2>
            <p class="size-guide-note">Measurements in centimetres (cm).</p>

            <div class="size-guide-table-wrapper">
                <table class="size-guide-table">
                    <thead>
                        <tr>
                            <th>Size</th>
                            <th>Chest</th>
                            <th>Shoulder</th>
                            <th>Sleeve Length</th>
                            <th>Shirt Length</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr><td>S</td><td>96</td><td>43</td><td>60</td><td>70</td></tr>
                        <tr><td>M</td><td>102</td><td>45</td><td>61</td><td>72</td></tr>
                        <tr><td>L</td><td>108</td><td>47</td><td>62</td><td>74</td></tr>
                        <tr><td>XL</td><td>114</td><td>49</td><td>63</td><td>76</td></tr>
                    </tbody>
                </table>
            </div>
        </div>


        <!-- 8. BOYS' SHIRT -->
        <div id="boysShirtGuide" class="size-guide-section" style="display:none;">

            <h2>Boys' Shirt Size Guide</h2>
            <p class="size-guide-note">Measurements in centimetres (cm).</p>

            <div class="size-guide-table-wrapper">
                <table class="size-guide-table">
                    <thead>
                        <tr>
                            <th>Size</th>
                            <th>Chest</th>
                            <th>Shoulder</th>
                            <th>Sleeve Length</th>
                            <th>Shirt Length</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr><td>XS</td><td>66</td><td>29</td><td>40</td><td>46</td></tr>
                        <tr><td>S</td><td>70</td><td>31</td><td>43</td><td>50</td></tr>
                        <tr><td>M</td><td>74</td><td>33</td><td>46</td><td>54</td></tr>
                        <tr><td>L</td><td>78</td><td>35</td><td>49</td><td>58</td></tr>
                        <tr><td>XL</td><td>84</td><td>37</td><td>52</td><td>62</td></tr>
                    </tbody>
                </table>
            </div>
        </div>


      

        <!-- CLOTHING INSTRUCTIONS ONLY -->
        <div class="measurement-help" id="clothingMeasurementHelp">
            <p><strong>Bust / Chest:</strong> Measure around the fullest part of the chest.</p>
            <p><strong>Waist:</strong> Measure around the narrowest part of the waist.</p>
            <p><strong>Hips:</strong> Measure around the fullest part of the hips.</p>
            <p><strong>Shoulder:</strong> Measure from one shoulder seam to the other.</p>
            <p><strong>Sleeve Length:</strong> Measure from the shoulder seam to the sleeve end.</p>
            <p><strong>Dress / Shirt Length:</strong> Measure from the highest shoulder point to the bottom hem.</p>
        </div>

    </div>
</div>



<script src="script.js?v=10"></script>
<script>
function openSizeGuide(button) {

    const modal = document.getElementById("sizeGuideModal");

    const guideIds = {
        "floral-midi": "floralMidiGuide",
        "maxi-dress": "maxiDressGuide",
        "summer-dress": "summerDressGuide",
        "womens-shirt": "womensShirtGuide",
        "mens-tshirt": "mensTshirtGuide",
        "mens-hoodie": "mensHoodieGuide",
        "formal-shirt": "mensFormalGuide",
        "boys-shirt": "boysShirtGuide",
        "handbag": "handbagGuide"
    };

    const selectedGuide = button.dataset.guide;

    document.querySelectorAll(".size-guide-section").forEach(section => {
        section.style.display = "none";
    });

    const clothingHelp = document.getElementById("clothingMeasurementHelp");

    if (clothingHelp) {
        clothingHelp.style.display =
            selectedGuide === "handbag" ? "none" : "block";
    }

    const selectedSection = document.getElementById(guideIds[selectedGuide]);

    if (selectedSection) {
        selectedSection.style.display = "block";
        modal.classList.add("show");
    }
}

function closeSizeGuide() {
    document.getElementById("sizeGuideModal").classList.remove("show");
}

document.addEventListener("click", function(event) {

    const modal = document.getElementById("sizeGuideModal");

    if (event.target === modal) {
        closeSizeGuide();
    }

});


</script>

</body>
</html>
