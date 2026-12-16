
<?php
session_start();
require_once "db.php";

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $email = trim($_POST["email"] ?? "");
    $password = $_POST["password"] ?? "";

    $stmt = $conn->prepare(
        "SELECT admin_id, admin_name, password_hash
         FROM admin_accounts
         WHERE admin_email = ?
         LIMIT 1"
    );

    $stmt->bind_param("s", $email);
    $stmt->execute();

    $result = $stmt->get_result();

    if ($result->num_rows === 1) {

        $admin = $result->fetch_assoc();

        if (password_verify($password, $admin["password_hash"])) {

            session_regenerate_id(true);

            $_SESSION["admin_id"] = $admin["admin_id"];
            $_SESSION["admin_name"] = $admin["admin_name"];

            header("Location: admin_dashboard.php");
            exit;

        } else {
            $error = "Incorrect email or password.";
        }

    } else {
        $error = "Incorrect email or password.";
    }

    $stmt->close();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Login | Velvet Vogue</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>

<div class="admin-login-container">
    <div class="admin-login-box">

        <h1>Velvet Vogue</h1>
        <h2>Admin Login</h2>
        <p>Sign in to manage customer messages.</p>

        <?php if ($error !== ""): ?>
            <p class="admin-error">
                <?php echo htmlspecialchars($error); ?>
            </p>
        <?php endif; ?>

        <form method="POST" action="">

            <label for="email">Email Address</label>
            <input type="email" id="email" name="email"
                   placeholder="Enter admin email" required>

            <label for="password">Password</label>
            <input type="password" id="password" name="password"
                   placeholder="Enter password" required>

            <button type="submit">Login</button>

        </form>

        <a href="index.php">Back to Home</a>

    </div>
</div>

</body>
</html>
