
<?php
session_start();
require_once "db.php";

// Check admin login
if (!isset($_SESSION["admin_id"])) {
    header("Location: admin_login.php");
    exit;
}

// Create CSRF token
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

// Escape displayed values
function mpEscape($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

// Upload and validate an image
function mpUploadImage($file, $directory) {

    if (
        !isset($file["error"], $file["tmp_name"], $file["size"]) ||
        $file["error"] !== UPLOAD_ERR_OK ||
        !is_uploaded_file($file["tmp_name"]) ||
        $file["size"] > 5 * 1024 * 1024
    ) {
        return false;
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mimeType = $finfo->file($file["tmp_name"]);

    $allowedTypes = [
        "image/jpeg" => "jpg",
        "image/png" => "png",
        "image/webp" => "webp"
    ];

    if (!isset($allowedTypes[$mimeType])) {
        return false;
    }

    if (!is_dir($directory) || !is_writable($directory)) {
        return false;
    }

    $originalName = pathinfo(
        $file["name"] ?? "product",
        PATHINFO_FILENAME
    );

    $safeName = preg_replace(
        "/[^a-zA-Z0-9_-]/",
        "_",
        $originalName
    );

    $safeName = trim($safeName, "_");

    if ($safeName === "") {
        $safeName = "product-image";
    }

    $fileName = $safeName . "_" .
        bin2hex(random_bytes(5)) . "." .
        $allowedTypes[$mimeType];

    if (!move_uploaded_file(
        $file["tmp_name"],
        $directory . $fileName
    )) {
        return false;
    }

    return $fileName;
}

$message = "";
$error = "";

// Handle administrator actions
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // Check CSRF token
    $postedToken = $_POST["csrf_token"] ?? "";

    if (!hash_equals($_SESSION["csrf_token"], $postedToken)) {
        http_response_code(403);
        exit("Invalid request. Please refresh the page and try again.");
    }

    $action = $_POST["action"] ?? "";

    // Activate or deactivate a product
    if ($action === "toggle_status") {

        $productId = filter_var(
            $_POST["product_id"] ?? null,
            FILTER_VALIDATE_INT
        );

        if (!$productId || $productId < 1) {

            $error = "Invalid product selected.";

        } else {

            $statusStmt = $conn->prepare(
                "UPDATE products
                 SET is_active = IF(is_active = 1, 0, 1)
                 WHERE product_id = ?"
            );

            if (!$statusStmt) {

                $error = "Unable to prepare the product status update.";

            } else {

                $statusStmt->bind_param("i", $productId);
                $statusStmt->execute();

                if ($statusStmt->affected_rows > 0) {

                    $statusStmt->close();

                    header("Location: admin_products.php?status_updated=1");
                    exit;
                }

                $statusStmt->close();

                header("Location: admin_products.php?status_updated=0");
                exit;
            }
        }
    }

    // Save product details and existing variants
    if ($action === "save_product") {

        $productId = filter_var(
            $_POST["product_id"] ?? null,
            FILTER_VALIDATE_INT
        );

        $productName = trim($_POST["product_name"] ?? "");

        $categoryId = filter_var(
            $_POST["category_id"] ?? null,
            FILTER_VALIDATE_INT
        );

        $subcategory = trim($_POST["subcategory"] ?? "");
        $description = trim($_POST["description"] ?? "");

        $price = filter_var(
            $_POST["price"] ?? null,
            FILTER_VALIDATE_FLOAT
        );

        $variants = $_POST["variants"] ?? [];
        $newVariants = $_POST["new_variants"] ?? [];

        // Validate product details. A new variant can be added below even
        // when the product does not have any variants saved yet.
        if (
            !$productId || $productId < 1 ||
            $productName === "" ||
            strlen($productName) > 150 ||
            !$categoryId || $categoryId < 1 ||
            strlen($subcategory) > 100 ||
            $price === false || $price <= 0 ||
            !is_array($variants) ||
            !is_array($newVariants) ||
            count($variants) > 100 ||
            count($newVariants) > 100
        ) {
            $error = "Please enter valid product details and check the product variants.";
        }

        // Check selected category
        if ($error === "") {

            $categoryCheck = $conn->prepare(
                "SELECT category_id
                 FROM categories
                 WHERE category_id = ?"
            );

            $categoryCheck->bind_param("i", $categoryId);
            $categoryCheck->execute();

            $categoryResult = $categoryCheck->get_result();

            if ($categoryResult->num_rows !== 1) {
                $error = "Please select a valid category.";
            }

            $categoryCheck->close();
        }

        // Validate existing and newly added variant information
        $validatedVariants = [];
        $validatedNewVariants = [];
        $usedCombinations = [];

        if ($error === "") {

            foreach ($variants as $variantIdKey => $variant) {

                $variantId = filter_var(
                    $variantIdKey,
                    FILTER_VALIDATE_INT
                );

                $colour = trim($variant["colour"] ?? "");
                $size = trim($variant["size"] ?? "");

                $stock = filter_var(
                    $variant["stock_quantity"] ?? null,
                    FILTER_VALIDATE_INT
                );

                if (
                    !$variantId || $variantId < 1 ||
                    $colour === "" ||
                    strlen($colour) > 50 ||
                    $size === "" ||
                    strlen($size) > 30 ||
                    $stock === false ||
                    $stock < 0
                ) {
                    $error = "Check the colour, size and stock quantity for each variant.";
                    break;
                }

                $combination = strtolower($colour) . "|" . strtolower($size);

                if (isset($usedCombinations[$combination])) {
                    $error = "The same colour and size combination cannot be entered twice.";
                    break;
                }

                $usedCombinations[$combination] = true;

                $validatedVariants[] = [
                    "variant_id" => $variantId,
                    "colour" => $colour,
                    "size" => $size,
                    "stock" => $stock
                ];
            }
        }

        // New rows are optional. Completely blank rows are ignored.
        if ($error === "") {

            foreach ($newVariants as $newVariantIndex => $variant) {

                if (!is_array($variant)) {
                    $error = "Check the information entered for each new variant.";
                    break;
                }

                $colour = trim($variant["colour"] ?? "");
                $size = trim($variant["size"] ?? "");
                $stockInput = trim((string)($variant["stock_quantity"] ?? ""));
                $imageError = $_FILES["new_variant_image"]["error"][$newVariantIndex] ?? UPLOAD_ERR_NO_FILE;

                $isBlankRow = (
                    $colour === "" &&
                    $size === "" &&
                    $stockInput === "" &&
                    $imageError === UPLOAD_ERR_NO_FILE
                );

                if ($isBlankRow) {
                    continue;
                }

                $stock = filter_var($stockInput, FILTER_VALIDATE_INT);

                if (
                    $colour === "" ||
                    strlen($colour) > 50 ||
                    $size === "" ||
                    strlen($size) > 30 ||
                    $stock === false ||
                    $stock < 0
                ) {
                    $error = "Enter a colour, size and valid stock quantity for each new variant.";
                    break;
                }

                $combination = strtolower($colour) . "|" . strtolower($size);

                if (isset($usedCombinations[$combination])) {
                    $error = "The same colour and size combination cannot be entered twice.";
                    break;
                }

                $usedCombinations[$combination] = true;

                $validatedNewVariants[] = [
                    "form_index" => (string)$newVariantIndex,
                    "colour" => $colour,
                    "size" => $size,
                    "stock" => $stock
                ];
            }
        }

        if (
            $error === "" &&
            count($validatedVariants) + count($validatedNewVariants) > 100
        ) {
            $error = "A product can have a maximum of 100 variants.";
        }

        if (
            $error === "" &&
            count($validatedVariants) + count($validatedNewVariants) < 1
        ) {
            $error = "Keep at least one existing variant or add a new colour and size variant.";
        }

        $uploadDirectory = __DIR__ . "/images/";
        $newMainImage = null;

        // Upload replacement main image if selected
        if (
            $error === "" &&
            isset($_FILES["main_image"]) &&
            ($_FILES["main_image"]["error"] ?? UPLOAD_ERR_NO_FILE)
                !== UPLOAD_ERR_NO_FILE
        ) {

            $newMainImage = mpUploadImage(
                $_FILES["main_image"],
                $uploadDirectory
            );

            if ($newMainImage === false) {
                $error = "The main image could not be uploaded. Use a JPG, PNG or WebP image up to 5 MB.";
            }
        }

        // Save product and variant changes
        if ($error === "") {

            $conn->begin_transaction();

            try {

                // Read the current main image so a new variant can use it
                // when a separate variant image is not uploaded.
                $currentImageStmt = $conn->prepare(
                    "SELECT main_image FROM products WHERE product_id = ? FOR UPDATE"
                );

                if (!$currentImageStmt) {
                    throw new Exception("Unable to check the current product image.");
                }

                $currentImageStmt->bind_param("i", $productId);
                $currentImageStmt->execute();
                $currentImageResult = $currentImageStmt->get_result();
                $currentProductImageRow = $currentImageResult->fetch_assoc();
                $currentImageStmt->close();

                if (!$currentProductImageRow) {
                    throw new Exception("The selected product could not be found.");
                }

                $defaultVariantImage = $newMainImage !== null
                    ? $newMainImage
                    : (string)$currentProductImageRow["main_image"];

                // Update main product details
                if ($newMainImage !== null) {

                    $productStmt = $conn->prepare(
                        "UPDATE products
                         SET category_id = ?,
                             subcategory = ?,
                             product_name = ?,
                             description = ?,
                             price = ?,
                             main_image = ?
                         WHERE product_id = ?"
                    );

                    if (!$productStmt) {
                        throw new Exception("Unable to prepare product details.");
                    }

                    $productStmt->bind_param(
                        "isssdsi",
                        $categoryId,
                        $subcategory,
                        $productName,
                        $description,
                        $price,
                        $newMainImage,
                        $productId
                    );

                } else {

                    $productStmt = $conn->prepare(
                        "UPDATE products
                         SET category_id = ?,
                             subcategory = ?,
                             product_name = ?,
                             description = ?,
                             price = ?
                         WHERE product_id = ?"
                    );

                    if (!$productStmt) {
                        throw new Exception("Unable to prepare product details.");
                    }

                    $productStmt->bind_param(
                        "isssdi",
                        $categoryId,
                        $subcategory,
                        $productName,
                        $description,
                        $price,
                        $productId
                    );
                }

                $productStmt->execute();
                $productStmt->close();

                // Check that each variant belongs to this product
                $checkVariantStmt = $conn->prepare(
                    "SELECT variant_id
                     FROM product_variants
                     WHERE variant_id = ? AND product_id = ?"
                );

                $updateVariantStmt = $conn->prepare(
                    "UPDATE product_variants
                     SET colour = ?,
                         size = ?,
                         stock_quantity = ?,
                         image_path = COALESCE(?, image_path)
                     WHERE variant_id = ? AND product_id = ?"
                );

                if (!$checkVariantStmt || !$updateVariantStmt) {
                    throw new Exception("Unable to prepare variant updates.");
                }

                foreach ($validatedVariants as $variant) {

                    $variantId = $variant["variant_id"];

                    $checkVariantStmt->bind_param(
                        "ii",
                        $variantId,
                        $productId
                    );

                    $checkVariantStmt->execute();

                    if ($checkVariantStmt->get_result()->num_rows !== 1) {
                        throw new Exception("A product variant could not be verified.");
                    }

                    // Keep the existing variant image unless replaced
                    $newVariantImage = null;

                    if (
                        isset($_FILES["variant_image"]["error"][$variantId]) &&
                        $_FILES["variant_image"]["error"][$variantId] !== UPLOAD_ERR_NO_FILE
                    ) {

                        $variantFile = [
                            "name" => $_FILES["variant_image"]["name"][$variantId] ?? "",
                            "type" => $_FILES["variant_image"]["type"][$variantId] ?? "",
                            "tmp_name" => $_FILES["variant_image"]["tmp_name"][$variantId] ?? "",
                            "error" => $_FILES["variant_image"]["error"][$variantId] ?? UPLOAD_ERR_NO_FILE,
                            "size" => $_FILES["variant_image"]["size"][$variantId] ?? 0
                        ];

                        $newVariantImage = mpUploadImage(
                            $variantFile,
                            $uploadDirectory
                        );

                        if ($newVariantImage === false) {
                            throw new Exception("A variant image could not be uploaded. Use JPG, PNG or WebP up to 5 MB.");
                        }
                    }

                    $colour = $variant["colour"];
                    $size = $variant["size"];
                    $stock = $variant["stock"];

                    $updateVariantStmt->bind_param(
                        "ssisii",
                        $colour,
                        $size,
                        $stock,
                        $newVariantImage,
                        $variantId,
                        $productId
                    );

                    $updateVariantStmt->execute();
                }

                $checkVariantStmt->close();
                $updateVariantStmt->close();

                // Insert any new variants under this same product ID.
                if (count($validatedNewVariants) > 0) {

                    $insertVariantStmt = $conn->prepare(
                        "INSERT INTO product_variants
                            (product_id, colour, size, image_path, stock_quantity)
                         VALUES (?, ?, ?, ?, ?)"
                    );

                    if (!$insertVariantStmt) {
                        throw new Exception("Unable to prepare new product variants.");
                    }

                    foreach ($validatedNewVariants as $newVariant) {

                        $newVariantImage = $defaultVariantImage;
                        $formIndex = $newVariant["form_index"];
                        $newImageError = $_FILES["new_variant_image"]["error"][$formIndex] ?? UPLOAD_ERR_NO_FILE;

                        if ($newImageError !== UPLOAD_ERR_NO_FILE) {

                            $newVariantFile = [
                                "name" => $_FILES["new_variant_image"]["name"][$formIndex] ?? "",
                                "type" => $_FILES["new_variant_image"]["type"][$formIndex] ?? "",
                                "tmp_name" => $_FILES["new_variant_image"]["tmp_name"][$formIndex] ?? "",
                                "error" => $newImageError,
                                "size" => $_FILES["new_variant_image"]["size"][$formIndex] ?? 0
                            ];

                            $uploadedVariantImage = mpUploadImage(
                                $newVariantFile,
                                $uploadDirectory
                            );

                            if ($uploadedVariantImage === false) {
                                throw new Exception("A new variant image could not be uploaded. Use JPG, PNG or WebP up to 5 MB.");
                            }

                            $newVariantImage = $uploadedVariantImage;
                        }

                        if ($newVariantImage === "") {
                            throw new Exception("Upload a main product image or a separate image for the new variant.");
                        }

                        $newColour = $newVariant["colour"];
                        $newSize = $newVariant["size"];
                        $newStock = $newVariant["stock"];

                        $insertVariantStmt->bind_param(
                            "isssi",
                            $productId,
                            $newColour,
                            $newSize,
                            $newVariantImage,
                            $newStock
                        );

                        $insertVariantStmt->execute();
                    }

                    $insertVariantStmt->close();
                }

                $conn->commit();

                header("Location: admin_products.php?updated=1");
                exit;

            } catch (Throwable $e) {

                $conn->rollback();

                error_log("Manage Products update error: " . $e->getMessage());

                $error = "The product could not be updated. Please check the details and try again.";
            }
        }
    }
}

// Display success messages
if (isset($_GET["updated"]) && $_GET["updated"] === "1") {
    $message = "Product details were updated successfully.";
}

if (isset($_GET["status_updated"])) {

    $message = $_GET["status_updated"] === "1"
        ? "Product status was updated successfully."
        : "No product status was changed.";
}

// Load product categories
$categories = [];

$categoryResult = $conn->query(
    "SELECT category_id, category_name
     FROM categories
     ORDER BY category_name ASC"
);

if ($categoryResult) {
    while ($categoryRow = $categoryResult->fetch_assoc()) {
        $categories[] = $categoryRow;
    }
}

// Load selected product for editing
$editProduct = null;
$editVariants = [];

$editId = filter_input(
    INPUT_GET,
    "edit",
    FILTER_VALIDATE_INT
);

if ($editId && $editId > 0) {

    $editStmt = $conn->prepare(
        "SELECT p.product_id,
                p.category_id,
                p.subcategory,
                p.product_name,
                p.description,
                p.price,
                p.main_image,
                p.is_active,
                c.category_name
         FROM products p
         INNER JOIN categories c
            ON p.category_id = c.category_id
         WHERE p.product_id = ?"
    );

    $editStmt->bind_param("i", $editId);
    $editStmt->execute();

    $editProduct = $editStmt->get_result()->fetch_assoc();

    $editStmt->close();

    if ($editProduct) {

        $variantStmt = $conn->prepare(
            "SELECT variant_id,
                    colour,
                    size,
                    image_path,
                    stock_quantity
             FROM product_variants
             WHERE product_id = ?
             ORDER BY colour ASC, size ASC"
        );

        $variantStmt->bind_param("i", $editId);
        $variantStmt->execute();

        $variantResult = $variantStmt->get_result();

        while ($variantRow = $variantResult->fetch_assoc()) {
            $editVariants[] = $variantRow;
        }

        $variantStmt->close();

    } else {

        $error = "The selected product could not be found.";
    }
}

// Search products
$searchText = trim($_GET["search"] ?? "");
$searchLike = "%" . $searchText . "%";

$listStmt = $conn->prepare(
    "SELECT p.product_id,
            p.product_name,
            p.subcategory,
            p.price,
            p.main_image,
            p.is_active,
            c.category_name,
            COUNT(v.variant_id) AS variant_count,
            COALESCE(SUM(v.stock_quantity), 0) AS total_stock
     FROM products p
     INNER JOIN categories c
        ON p.category_id = c.category_id
     LEFT JOIN product_variants v
        ON p.product_id = v.product_id
     WHERE p.product_name LIKE ?
        OR p.subcategory LIKE ?
        OR c.category_name LIKE ?
     GROUP BY p.product_id,
              p.product_name,
              p.subcategory,
              p.price,
              p.main_image,
              p.is_active,
              c.category_name
     ORDER BY p.product_id DESC"
);

$listStmt->bind_param(
    "sss",
    $searchLike,
    $searchLike,
    $searchLike
);

$listStmt->execute();

$productList = $listStmt->get_result();
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Manage Products | Velvet Vogue</title>

    <link rel="stylesheet" href="style.css">

    <!-- Layout correction for the Add New Variant rows -->
    <style>
        .mp-new-variant-card {
            display: grid !important;
            grid-template-columns: minmax(0, 1fr) auto !important;
            align-items: end !important;
            gap: 18px !important;
            width: 100%;
            box-sizing: border-box;
            padding: 18px !important;
        }

        .mp-new-variant-card .mp-variant-fields {
            display: grid !important;
            grid-template-columns: repeat(4, minmax(150px, 1fr)) !important;
            align-items: end;
            gap: 16px !important;
            width: 100%;
            min-width: 0;
        }

        .mp-new-variant-card .mp-field {
            display: flex !important;
            flex-direction: column !important;
            align-items: stretch;
            gap: 7px;
            width: 100%;
            min-width: 0;
            margin: 0;
        }

        .mp-new-variant-card .mp-field label {
            display: block;
            width: 100%;
            line-height: 1.35;
            white-space: normal;
            overflow-wrap: anywhere;
        }

        .mp-new-variant-card .mp-field input:not([type="file"]) {
            display: block;
            width: 100% !important;
            min-width: 0;
            min-height: 44px;
            box-sizing: border-box;
        }

        .mp-new-variant-card .mp-variant-upload input[type="file"] {
            display: block;
            width: 100%;
            max-width: 100%;
            min-width: 0;
            box-sizing: border-box;
            font-size: 13px;
        }

        .mp-new-variant-card .mp-remove-new-variant {
            display: inline-flex !important;
            align-items: center;
            justify-content: center;
            justify-self: end;
            align-self: end;
            width: auto !important;
            min-width: 92px;
            max-width: max-content;
            flex: 0 0 auto;
            white-space: nowrap;
            box-sizing: border-box;
            padding: 12px 18px;
            cursor: pointer;
        }

        @media (max-width: 1000px) {
            .mp-new-variant-card .mp-variant-fields {
                grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
            }
        }

        @media (max-width: 620px) {
            .mp-new-variant-card {
                grid-template-columns: minmax(0, 1fr) !important;
                gap: 14px !important;
            }

            .mp-new-variant-card .mp-variant-fields {
                grid-template-columns: minmax(0, 1fr) !important;
                gap: 13px !important;
            }

            .mp-new-variant-card .mp-remove-new-variant {
                justify-self: start;
            }
        }
    </style>
</head>

<body>

<div class="manage-products-page">
<header class="admin-header">

    <div class="admin-header-brand">
        <h1>Velvet Vogue</h1>
        <p>Product Management</p>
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

    <main class="manage-products-container">

        <!-- Page heading -->
        <div class="manage-products-heading">

            <div>
                <h2>Manage Products</h2>

                <p>
                    View and update the products available in your store.
                </p>
            </div>

            <a href="admin_add_product.php"
               class="mp-primary-button">
                + Add New Product
            </a>

        </div>

        <?php if ($message !== ""): ?>

            <div class="mp-message mp-success">
                <?php echo mpEscape($message); ?>
            </div>

        <?php endif; ?>

        <?php if ($error !== ""): ?>

            <div class="mp-message mp-error">
                <?php echo mpEscape($error); ?>
            </div>

        <?php endif; ?>


        <?php if ($editProduct): ?>

            <!-- EDIT PRODUCT SECTION -->

            <section class="mp-edit-panel">

                <div class="mp-panel-heading">

                    <div>
                        <h3>Edit Product</h3>

                        <p>
                            Update the product information and its existing colour and size options.
                        </p>
                    </div>

                    <a href="admin_products.php"
                       class="mp-secondary-button">
                        Back to Products
                    </a>

                </div>

                <form method="POST"
                      enctype="multipart/form-data"
                      class="mp-edit-form">

                    <input type="hidden"
                           name="csrf_token"
                           value="<?php echo mpEscape($_SESSION["csrf_token"]); ?>">

                    <input type="hidden"
                           name="action"
                           value="save_product">

                    <input type="hidden"
                           name="product_id"
                           value="<?php echo (int)$editProduct["product_id"]; ?>">

                    <!-- Product details -->

                    <div class="mp-form-grid">

                        <div class="mp-field">

                            <label for="product_name">
                                Product Name
                            </label>

                            <input type="text"
                                   id="product_name"
                                   name="product_name"
                                   maxlength="150"
                                   required
                                   value="<?php echo mpEscape($editProduct["product_name"]); ?>">

                        </div>


                        <div class="mp-field">

                            <label for="category_id">
                                Product Category
                            </label>

                            <select id="category_id"
                                    name="category_id"
                                    required>

                                <?php foreach ($categories as $category): ?>

                                    <option value="<?php echo (int)$category["category_id"]; ?>"
                                        <?php echo ((int)$category["category_id"] === (int)$editProduct["category_id"]) ? "selected" : ""; ?>>

                                        <?php echo mpEscape($category["category_name"]); ?>

                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>


                        <div class="mp-field">

                            <label for="subcategory">
                                Clothing Type
                            </label>

                            <input type="text"
                                   id="subcategory"
                                   name="subcategory"
                                   maxlength="100"
                                   value="<?php echo mpEscape($editProduct["subcategory"]); ?>">

                        </div>


                        <div class="mp-field">

                            <label for="price">
                                Price (LKR)
                            </label>

                            <input type="number"
                                   id="price"
                                   name="price"
                                   min="0.01"
                                   step="0.01"
                                   required
                                   value="<?php echo mpEscape($editProduct["price"]); ?>">

                        </div>


                        <div class="mp-field mp-full-width">

                            <label for="description">
                                Product Description
                            </label>

                            <textarea id="description"
                                      name="description"
                                      rows="4"><?php echo mpEscape($editProduct["description"]); ?></textarea>

                        </div>


                        <div class="mp-field mp-full-width">

                            <label>Main Product Image</label>

                            <div class="mp-current-image-row">

                                <img src="images/<?php echo rawurlencode(basename($editProduct["main_image"])); ?>"
                                     alt="Current product image"
                                     class="mp-current-image">

                                <div>

                                    <p class="mp-help-text">
                                        Current image
                                    </p>

                                    <label for="main_image">
                                        Upload a replacement (optional)
                                    </label>

                                    <input type="file"
                                           id="main_image"
                                           name="main_image"
                                           accept="image/jpeg,image/png,image/webp">

                                    <small>
                                        JPG, PNG or WebP. Maximum size: 5 MB.
                                    </small>

                                </div>

                            </div>

                        </div>

                    </div>


                    <!-- Product variants -->

                    <div class="mp-variants-heading">
                        <h3>Colours, Sizes and Stock</h3>
                        <p>Update existing options or add a new colour and size option. For accessories without different sizes, enter "One Size".</p>
                    </div>

                    <?php if (count($editVariants) > 0): ?>
                        <div class="mp-variants-list">
                            <?php foreach ($editVariants as $variant): ?>
                                <div class="mp-variant-card">
                                    <div class="mp-variant-image-wrap">
                                        <img src="images/<?php echo rawurlencode(basename($variant["image_path"])); ?>"
                                             alt="<?php echo mpEscape($variant["colour"]); ?> variant"
                                             class="mp-variant-image">
                                    </div>
                                    <div class="mp-variant-fields">
                                        <div class="mp-field">
                                            <label>Colour</label>
                                            <input type="text"
                                                   name="variants[<?php echo (int)$variant["variant_id"]; ?>][colour]"
                                                   maxlength="50"
                                                   required
                                                   value="<?php echo mpEscape($variant["colour"]); ?>">
                                        </div>
                                        <div class="mp-field">
                                            <label>Size</label>
                                            <input type="text"
                                                   name="variants[<?php echo (int)$variant["variant_id"]; ?>][size]"
                                                   maxlength="30"
                                                   required
                                                   value="<?php echo mpEscape($variant["size"]); ?>">
                                        </div>
                                        <div class="mp-field">
                                            <label>Stock Quantity</label>
                                            <input type="number"
                                                   name="variants[<?php echo (int)$variant["variant_id"]; ?>][stock_quantity]"
                                                   min="0"
                                                   step="1"
                                                   required
                                                   value="<?php echo (int)$variant["stock_quantity"]; ?>">
                                        </div>
                                        <div class="mp-field mp-variant-upload">
                                            <label>Change Variant Image (optional)</label>
                                            <input type="file"
                                                   name="variant_image[<?php echo (int)$variant["variant_id"]; ?>]"
                                                   accept="image/jpeg,image/png,image/webp">
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <p class="mp-empty-message">
                            No colour and size variants have been recorded for this product yet. Add the first variant below.
                        </p>
                    <?php endif; ?>

                    <div class="mp-variants-heading">
                        <h3>Add New Variant</h3>
                        <p>Enter the colour, size and actual stock quantity. The main product image will be used unless you upload a separate variant image.</p>
                    </div>

                    <div id="mp-new-variants-list" class="mp-variants-list">
                        <div class="mp-variant-card mp-new-variant-card">
                            <div class="mp-variant-fields">
                                <div class="mp-field">
                                    <label>Colour</label>
                                    <input type="text" name="new_variants[0][colour]" maxlength="50" placeholder="e.g. Black">
                                </div>
                                <div class="mp-field">
                                    <label>Size</label>
                                    <input type="text" name="new_variants[0][size]" maxlength="30" placeholder="e.g. One Size">
                                </div>
                                <div class="mp-field">
                                    <label>Stock Quantity</label>
                                    <input type="number" name="new_variants[0][stock_quantity]" min="0" step="1" placeholder="Enter stock">
                                </div>
                                <div class="mp-field mp-variant-upload">
                                    <label>Variant Image (optional)</label>
                                    <input type="file" name="new_variant_image[0]" accept="image/jpeg,image/png,image/webp">
                                </div>
                            </div>
                            <button type="button" class="mp-secondary-button mp-remove-new-variant">Remove</button>
                        </div>
                    </div>

                    <button type="button" id="mp-add-variant-row" class="mp-secondary-button">
                        + Add Another Variant
                    </button>

                    <div class="mp-form-actions">

                        <button type="submit"
                                class="mp-primary-button">
                            Save Changes
                        </button>

                        <a href="admin_products.php"
                           class="mp-secondary-button">
                            Cancel
                        </a>

                    </div>

                </form>

            </section>


        <?php else: ?>


            <!-- PRODUCT LIST SECTION -->

            <section class="mp-list-panel">

                <!-- Search form -->

                <form method="GET"
                      action="admin_products.php"
                      class="mp-search-form">

                    <input type="text"
                           name="search"
                           placeholder="Search product name, clothing type or category..."
                           value="<?php echo mpEscape($searchText); ?>">

                    <button type="submit"
                            class="mp-primary-button">
                        Search
                    </button>

                    <?php if ($searchText !== ""): ?>

                        <a href="admin_products.php"
                           class="mp-secondary-button">
                            Clear
                        </a>

                    <?php endif; ?>

                </form>


                <!-- Products table -->

                <div class="mp-table-responsive">

                    <table class="mp-products-table">

                        <thead>

                            <tr>
                                <th>Product</th>
                                <th>Category</th>
                                <th>Price</th>
                                <th>Variants</th>
                                <th>Total Stock</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>

                        </thead>


                        <tbody>

                            <?php if ($productList->num_rows > 0): ?>

                                <?php while ($product = $productList->fetch_assoc()): ?>

                                    <tr>

                                        <td>

                                            <div class="mp-product-cell">

                                                <img src="images/<?php echo rawurlencode(basename($product["main_image"])); ?>"
                                                     alt="<?php echo mpEscape($product["product_name"]); ?>"
                                                     class="mp-product-thumb">

                                                <div>

                                                    <strong>
                                                        <?php echo mpEscape($product["product_name"]); ?>
                                                    </strong>

                                                    <span>
                                                        <?php echo mpEscape($product["subcategory"]); ?>
                                                    </span>

                                                </div>

                                            </div>

                                        </td>


                                        <td>
                                            <?php echo mpEscape($product["category_name"]); ?>
                                        </td>


                                        <td>
                                            LKR <?php echo number_format((float)$product["price"], 2); ?>
                                        </td>


                                        <td>
                                            <?php echo (int)$product["variant_count"]; ?>
                                        </td>


                                        <td>
                                            <?php echo (int)$product["total_stock"]; ?>
                                        </td>


                                        <td>

                                            <?php if ((int)$product["is_active"] === 1): ?>

                                                <span class="mp-status mp-active">
                                                    Active
                                                </span>

                                            <?php else: ?>

                                                <span class="mp-status mp-inactive">
                                                    Hidden
                                                </span>

                                            <?php endif; ?>

                                        </td>


                                        <td>

                                            <div class="mp-action-buttons">

                                                <a href="admin_products.php?edit=<?php echo (int)$product["product_id"]; ?>"
                                                   class="mp-edit-button">
                                                    Edit
                                                </a>


                                                <form method="POST"
                                                      class="mp-status-form"
                                                      onsubmit="return confirm('Are you sure you want to change the visibility of this product?');">

                                                    <input type="hidden"
                                                           name="csrf_token"
                                                           value="<?php echo mpEscape($_SESSION["csrf_token"]); ?>">

                                                    <input type="hidden"
                                                           name="action"
                                                           value="toggle_status">

                                                    <input type="hidden"
                                                           name="product_id"
                                                           value="<?php echo (int)$product["product_id"]; ?>">

                                                    <button type="submit"
                                                            class="mp-toggle-button">

                                                        <?php echo ((int)$product["is_active"] === 1) ? "Deactivate" : "Activate"; ?>

                                                    </button>

                                                </form>

                                            </div>

                                        </td>

                                    </tr>

                                <?php endwhile; ?>

                            <?php else: ?>

                                <tr>

                                    <td colspan="7"
                                        class="mp-no-products">
                                        No products were found.
                                    </td>

                                </tr>

                            <?php endif; ?>

                        </tbody>

                    </table>

                </div>

            </section>

        <?php endif; ?>

    </main>

</div>

<script>
document.addEventListener("DOMContentLoaded", function () {
    const list = document.getElementById("mp-new-variants-list");
    const addButton = document.getElementById("mp-add-variant-row");
    let nextIndex = 1;

    if (!list || !addButton) {
        return;
    }

    addButton.addEventListener("click", function () {
        const row = document.createElement("div");
        row.className = "mp-variant-card mp-new-variant-card";
        row.innerHTML = `
            <div class="mp-variant-fields">
                <div class="mp-field">
                    <label>Colour</label>
                    <input type="text" name="new_variants[${nextIndex}][colour]" maxlength="50" placeholder="e.g. Black">
                </div>
                <div class="mp-field">
                    <label>Size</label>
                    <input type="text" name="new_variants[${nextIndex}][size]" maxlength="30" placeholder="e.g. One Size">
                </div>
                <div class="mp-field">
                    <label>Stock Quantity</label>
                    <input type="number" name="new_variants[${nextIndex}][stock_quantity]" min="0" step="1" placeholder="Enter stock">
                </div>
                <div class="mp-field mp-variant-upload">
                    <label>Variant Image (optional)</label>
                    <input type="file" name="new_variant_image[${nextIndex}]" accept="image/jpeg,image/png,image/webp">
                </div>
            </div>
            <button type="button" class="mp-secondary-button mp-remove-new-variant">Remove</button>
        `;
        list.appendChild(row);
        nextIndex++;
    });

    list.addEventListener("click", function (event) {
        if (event.target.classList.contains("mp-remove-new-variant")) {
            event.target.closest(".mp-new-variant-card").remove();
        }
    });
});
</script>

</body>
</html>

<?php
$listStmt->close();
?>
