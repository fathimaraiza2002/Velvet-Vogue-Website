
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

$message = "";
$error = "";

// Get categories
$categoryQuery = $conn->query(
    "SELECT category_id, category_name
     FROM categories
     ORDER BY category_name ASC"
);

if (!$categoryQuery) {
    die("Unable to load product categories.");
}


// Image upload function
function uploadProductImage($file, $directory) {

    if (
        !isset($file["error"]) ||
        $file["error"] !== UPLOAD_ERR_OK ||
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

    // Check whether the same image already exists
    $newHash = hash_file("sha256", $file["tmp_name"]);

    foreach (glob($directory . "*") as $existingFile) {

        if (
            is_file($existingFile) &&
            hash_file("sha256", $existingFile) === $newHash
        ) {
            return basename($existingFile);
        }
    }

    // Keep the original image filename
    $originalName = pathinfo(
        $file["name"],
        PATHINFO_FILENAME
    );

    $safeName = preg_replace(
        "/[^a-zA-Z0-9_-]/",
        "_",
        $originalName
    );

    $extension = $allowedTypes[$mimeType];
    $fileName = $safeName . "." . $extension;

    $counter = 1;

    // Avoid overwriting another image
    while (file_exists($directory . $fileName)) {

        $fileName = $safeName . "_" . $counter . "." . $extension;
        $counter++;
    }

    if (!move_uploaded_file(
        $file["tmp_name"],
        $directory . $fileName
    )) {
        return false;
    }

    return $fileName;
}

// Handle form submission
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // Check CSRF token
    $token = $_POST["csrf_token"] ?? "";

    if (!hash_equals($_SESSION["csrf_token"], $token)) {
        die("Invalid request. Please refresh the page.");
    }

    // Get product details
    $productName = trim($_POST["product_name"] ?? "");
    $categoryId = filter_input(INPUT_POST, "category_id", FILTER_VALIDATE_INT);
    $subcategory = trim($_POST["subcategory"] ?? "");
    $price = filter_input(INPUT_POST, "price", FILTER_VALIDATE_FLOAT);
    $description = trim($_POST["description"] ?? "");
    $sizeGuide = trim($_POST["size_guide"] ?? "");

    // Get colour and size information
    $variants = $_POST["variants"] ?? [];

    if (
        $productName === "" ||
        strlen($productName) > 150 ||
        !$categoryId ||
        $price === false ||
        $price <= 0 ||
        !is_array($variants) ||
        count($variants) === 0 ||
        count($variants) > 30
    ) {
        $error = "Please enter valid product details and at least one colour.";
    }
    // Allowed measurement charts
$allowedSizeGuides = [
    "",
    "floral-midi",
    "maxi-dress",
    "summer-dress",
    "womens-shirt",
    "mens-tshirt",
    "mens-hoodie",
    "formal-shirt",
    "boys-shirt",
    "handbag"
];

if (
    $error === "" &&
    !in_array($sizeGuide, $allowedSizeGuides, true)
) {
    $error = "Please select a valid size guide.";
}

    // Check the selected category
    $categoryName = "";

    if ($error === "") {

        $categoryCheck = $conn->prepare(
            "SELECT category_name
             FROM categories
             WHERE category_id = ?"
        );

        $categoryCheck->bind_param("i", $categoryId);
        $categoryCheck->execute();

        $categoryResult = $categoryCheck->get_result();

        if ($categoryResult->num_rows !== 1) {
            $error = "Please select a valid category.";
        } else {
            $categoryName = $categoryResult->fetch_assoc()["category_name"];
        }

        $categoryCheck->close();
    }

  // Set allowed sizes based on category and product type
if ($categoryName === "Accessories" && strtolower($subcategory) === "footwear") {
    $allowedSizes = ["36", "37", "38", "39", "40", "41"];
} elseif ($categoryName === "Accessories") {
    $allowedSizes = ["One Size"];
} else {
    $allowedSizes = ["XS", "S", "M", "L", "XL"];
}
    // Validate all colour and size combinations
    $validatedVariants = [];
    $usedCombinations = [];

    if ($error === "") {

        foreach ($variants as $index => $variant) {

            $colour = trim($variant["colour"] ?? "");
            $selectedSizes = $variant["sizes"] ?? [];
            $stockDetails = $variant["stock"] ?? [];

            if (
                $colour === "" ||
                strlen($colour) > 50 ||
                !is_array($selectedSizes) ||
                count($selectedSizes) === 0 ||
                !is_array($stockDetails)
            ) {
                $error = "Enter a colour and select at least one size for every colour.";
                break;
            }

            foreach ($selectedSizes as $size) {

                if (!in_array($size, $allowedSizes, true)) {
                    $error = "An invalid size was selected.";
                    break 2;
                }

                $stock = filter_var(
                    $stockDetails[$size] ?? null,
                    FILTER_VALIDATE_INT
                );

                if ($stock === false || $stock < 0) {
                    $error = "Please enter a valid stock quantity for every selected size.";
                    break 2;
                }

                $combination = strtolower($colour) . "|" . $size;

                if (isset($usedCombinations[$combination])) {
                    $error = "Duplicate colour and size combinations are not allowed.";
                    break 2;
                }

                $usedCombinations[$combination] = true;

                $validatedVariants[] = [
                    "index" => $index,
                    "colour" => $colour,
                    "size" => $size,
                    "stock" => $stock
                ];
            }
        }
    }

    // Check the images folder
    $uploadDirectory = __DIR__ . "/images/";
    $mainImage = "";

    if ($error === "") {

        if (!is_dir($uploadDirectory)) {
            $error = "The images folder could not be found.";
        } else {

            $mainImage = uploadProductImage(
                $_FILES["main_image"] ?? [],
                $uploadDirectory
            );

            if ($mainImage === false) {
                $error = "Please upload a valid JPG, PNG or WebP main image (maximum 5 MB).";
            }
        }
    }

    // Save product and variants
    if ($error === "") {

        $conn->begin_transaction();

        try {

           // Insert main product including measurement chart
$stmt = $conn->prepare(
    "INSERT INTO products
    (category_id, subcategory, product_name,
     description, price, main_image, size_guide)
    VALUES (?, ?, ?, ?, ?, ?, ?)"
);

$stmt->bind_param(
    "isssdss",
    $categoryId,
    $subcategory,
    $productName,
    $description,
    $price,
    $mainImage,
    $sizeGuide
);

            $stmt->execute();

            $productId = $conn->insert_id;

            $stmt->close();

           
// Prepare variant insertion
$variantStmt = $conn->prepare(
    "INSERT INTO product_variants
    (product_id, colour, size, image_path, stock_quantity)
    VALUES (?, ?, ?, ?, ?)"
);

// Upload each colour image only ONCE
$variantImages = [];
$variantIndexes = [];

foreach ($validatedVariants as $variant) {
    $variantIndexes[$variant["index"]] = true;
}

foreach (array_keys($variantIndexes) as $index) {

    // Use main image if no separate colour image is uploaded
    $variantImage = $mainImage;

    if (
        isset($_FILES["variant_image"]["error"][$index]) &&
        $_FILES["variant_image"]["error"][$index] !== UPLOAD_ERR_NO_FILE
    ) {

        $variantFile = [
            "name" => $_FILES["variant_image"]["name"][$index],
            "type" => $_FILES["variant_image"]["type"][$index],
            "tmp_name" => $_FILES["variant_image"]["tmp_name"][$index],
            "error" => $_FILES["variant_image"]["error"][$index],
            "size" => $_FILES["variant_image"]["size"][$index]
        ];

        $uploadedImage = uploadProductImage(
            $variantFile,
            $uploadDirectory
        );

        if ($uploadedImage === false) {
            throw new Exception("Invalid colour image.");
        }

        $variantImage = $uploadedImage;
    }

    $variantImages[$index] = $variantImage;
}

// Save every colour and size combination
foreach ($validatedVariants as $variant) {

    $colour = $variant["colour"];
    $size = $variant["size"];
    $stock = $variant["stock"];

    $index = $variant["index"];

    // Reuse the image belonging to this colour
    $variantImage = $variantImages[$index] ?? $mainImage;

    $variantStmt->bind_param(
        "isssi",
        $productId,
        $colour,
        $size,
        $variantImage,
        $stock
    );

    $variantStmt->execute();
}

$variantStmt->close();


            

            // Save all records together
            $conn->commit();

            $message = "Product and all selected sizes were added successfully!";

        } catch (Throwable $e) {

            $conn->rollback();

            $error = "Unable to save the product. Please check your details and try again.";
        }
    }

    // Reload categories
    $categoryQuery = $conn->query(
        "SELECT category_id, category_name
         FROM categories
         ORDER BY category_name ASC"
    );
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Add New Product | Velvet Vogue</title>

    <link rel="stylesheet" href="style.css">
</head>

<body>

<div class="admin-add-product-page">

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
    <main class="admin-content">

    
        <h2>Add New Product</h2>

        <p>Enter the product details below to add a new item to the store.</p>

        <?php if ($error !== ""): ?>
            <p class="admin-error">
                <?php echo htmlspecialchars($error); ?>
            </p>
        <?php endif; ?>

        <?php if ($message !== ""): ?>
            <p class="admin-success">
                <?php echo htmlspecialchars($message); ?>
            </p>
        <?php endif; ?>

        <form method="POST" enctype="multipart/form-data">

            <input type="hidden" name="csrf_token"
                   value="<?php echo htmlspecialchars($_SESSION["csrf_token"]); ?>">

            <label for="product_name">Product Name</label>
            <input type="text" id="product_name" name="product_name"
                   maxlength="150" required>

            <label for="category_id">Product Category</label>

          <select id="category_id" name="category_id" required>

                <option value="">Select a category</option>

                <?php while ($category = $categoryQuery->fetch_assoc()): ?>

                    <option value="<?php echo (int)$category["category_id"]; ?>">
                        <?php echo htmlspecialchars($category["category_name"]); ?>
                    </option>

                <?php endwhile; ?>

            </select>

            <label for="subcategory">Clothing Type</label>

            <input type="text" id="subcategory" name="subcategory"
                   maxlength="100" placeholder="Example: Casual Dress">
<!-- Size Guide -->

<label for="size_guide">Size Guide</label>

<select id="size_guide" name="size_guide">
<option value="">No Size Guide</option>

    <option value="floral-midi">Floral Midi Dress</option>

    <option value="maxi-dress">Elegant Maxi Dress</option>

    <option value="summer-dress">Casual Summer Dress</option>

    <option value="womens-shirt">Women's Classic Shirt</option>

    <option value="mens-tshirt">Men's T-Shirt / Polo Shirt</option>

    <option value="mens-hoodie">Men's Hoodie</option>

    <option value="formal-shirt">Men's Formal Shirt</option>

    <option value="boys-shirt">Boys' Shirt</option>

    <option value="handbag">Handbag</option>

</select>
            <label for="price">Price (LKR)</label>

            <input type="number" id="price" name="price"
                   min="0.01" step="0.01" required>

            <label for="description">Product Description</label>

            <textarea id="description" name="description" rows="4"></textarea>

            <label for="main_image">Main Product Image</label>

            <input type="file" id="main_image" name="main_image"
                   accept="image/jpeg,image/png,image/webp" required>

            <h3>Product Variants</h3>

           <p>Add each colour and select its available sizes and stock quantities.</p>

          
<div id="variant-container"></div>

<button type="button" id="add-variant-button"
        onclick="addColour()">
    + Add Another Colour
</button>


        

            <button type="submit">
                Add Product
            </button>

        </form>


    </main>

</div>


<script>

let colourCount = 0;

function getSizes() {

    const category = document.getElementById("category_id");

    const selectedCategory =
        category.options[category.selectedIndex].text.trim();

    const productType = document
        .getElementById("subcategory")
        .value.trim()
        .toLowerCase();

    if (selectedCategory === "Accessories") {

        if (productType === "footwear") {
            return ["36", "37", "38", "39", "40", "41"];
        }

        return ["One Size"];
    }

    return ["XS", "S", "M", "L", "XL"];
}


function addColour() {

    const sizes = getSizes();

    const index = colourCount++;

    const container = document.getElementById("variant-container");

    const group = document.createElement("div");

    group.className = "variant-row";

    let sizeHTML = "";

    sizes.forEach(size => {

        sizeHTML += `
            <div class="size-stock-row">

                <label>
                    <input type="checkbox"
                           name="variants[${index}][sizes][]"
                           value="${size}"
                           onchange="toggleStock(this)">
                    ${size}
                </label>

                <input type="number"
                       name="variants[${index}][stock][${size}]"
                       min="0"
                       value="0"
                       placeholder="Stock quantity"
                       disabled
                       required>

            </div>
        `;
    });

    group.innerHTML = `
        <h4>Colour ${index + 1}</h4>

        <label>Colour Name</label>

        <input type="text"
               name="variants[${index}][colour]"
               maxlength="50"
               placeholder="Example: Black"
               required>

        <label>Available Sizes</label>

        <div class="variant-size-list">
            ${sizeHTML}
        </div>

        <label>Colour Image (Optional)</label>

        <input type="file"
               name="variant_image[${index}]"
               accept="image/jpeg,image/png,image/webp">

        <button type="button"
                class="remove-variant"
                onclick="removeColour(this)">
            Remove Colour
        </button>
    `;

    container.appendChild(group);
}

function toggleStock(checkbox) {

    const stockInput = checkbox
        .closest(".size-stock-row")
        .querySelector('input[type="number"]');

    stockInput.disabled = !checkbox.checked;

    stockInput.required = checkbox.checked;
}

function removeColour(button) {

    const container = document.getElementById("variant-container");

    if (container.children.length === 1) {
        alert("At least one colour is required.");
        return;
    }

    button.closest(".variant-row").remove();
}

function refreshSizes() {

    document.getElementById("variant-container").innerHTML = "";

    colourCount = 0;

    addColour();
}

document.getElementById("category_id").addEventListener(
    "change",
    refreshSizes
);

document.getElementById("subcategory").addEventListener(
    "input",
    refreshSizes
);

// Add the first colour when the page loads
addColour();

</script>

</body>
</html>
