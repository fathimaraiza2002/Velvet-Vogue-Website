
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

// Handle message actions
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $token = $_POST["csrf_token"] ?? "";

    if (!hash_equals($_SESSION["csrf_token"], $token)) {
        die("Invalid request. Please refresh the page.");
    }

    $messageId = filter_input(INPUT_POST, "message_id", FILTER_VALIDATE_INT);
    $action = $_POST["action"] ?? "";

    if ($messageId && $action === "read") {

        $stmt = $conn->prepare(
            "UPDATE contact_messages SET is_read = 1 WHERE message_id = ?"
        );
        $stmt->bind_param("i", $messageId);
        $stmt->execute();
        $stmt->close();

        $message = "Message marked as read.";

    } elseif ($messageId && $action === "delete") {

        $stmt = $conn->prepare(
            "DELETE FROM contact_messages WHERE message_id = ?"
        );
        $stmt->bind_param("i", $messageId);
        $stmt->execute();
        $stmt->close();

        $message = "Message deleted successfully.";
    }
}

// Get all customer messages
$result = $conn->query(
    "SELECT * FROM contact_messages ORDER BY submitted_at DESC"
);

$totalMessages = $result->num_rows;

$unreadResult = $conn->query(
    "SELECT COUNT(*) AS unread_count
     FROM contact_messages WHERE is_read = 0"
);

$unreadCount = $unreadResult->fetch_assoc()["unread_count"];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Customer Messages | Velvet Vogue</title>

    <link rel="stylesheet" href="style.css">
</head>

<body>

<div class="admin-messages-page">

  <header class="admin-header">

    <div class="admin-header-brand">
        <h1>Velvet Vogue</h1>
        <p>Customer Message Management</p>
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



    <h2>Customer Messages</h2>

        <div class="admin-statistics">

            <div class="admin-stat-card">
                <h3><?php echo $totalMessages; ?></h3>
                <p>Total Messages</p>
            </div>

            <div class="admin-stat-card">
                <h3><?php echo $unreadCount; ?></h3>
                <p>Unread Messages</p>
            </div>

        </div>

        <?php if ($message !== ""): ?>
            <p class="admin-success">
                <?php echo htmlspecialchars($message); ?>
            </p>
        <?php endif; ?>

        <?php if ($totalMessages > 0): ?>

            <div class="admin-message-list">

                <?php while ($row = $result->fetch_assoc()): ?>

                    <div class="admin-message-card">

                        <div class="admin-message-top">

                            <h3>
                                <?php echo htmlspecialchars($row["subject"]); ?>
                            </h3>

                            <?php if ($row["is_read"] == 0): ?>
                                <span class="unread-label">Unread</span>
                            <?php else: ?>
                                <span class="read-label">Read</span>
                            <?php endif; ?>

                        </div>

                        <p>
                            <strong>Name:</strong>
                            <?php echo htmlspecialchars($row["customer_name"]); ?>
                        </p>

                        <p>
                            <strong>Email:</strong>
                            <?php echo htmlspecialchars($row["customer_email"]); ?>
                        </p>

                        <p>
                            <strong>Date:</strong>
                            <?php echo htmlspecialchars($row["submitted_at"]); ?>
                        </p>

                        <div class="admin-message-text">
                            <?php echo nl2br(htmlspecialchars($row["message"])); ?>
                        </div>

                        <div class="admin-message-actions">

                            <?php if ($row["is_read"] == 0): ?>

                                <form method="POST">
                                    <input type="hidden" name="csrf_token"
                                        value="<?php echo htmlspecialchars($_SESSION["csrf_token"]); ?>">

                                    <input type="hidden" name="message_id"
                                        value="<?php echo (int)$row["message_id"]; ?>">

                                    <input type="hidden" name="action" value="read">

                                    <button type="submit" class="read-button">
                                        Mark as Read
                                    </button>
                                </form>

                            <?php endif; ?>

                            <form method="POST"
                                onsubmit="return confirm('Are you sure you want to delete this message?');">

                                <input type="hidden" name="csrf_token"
                                    value="<?php echo htmlspecialchars($_SESSION["csrf_token"]); ?>">

                                <input type="hidden" name="message_id"
                                    value="<?php echo (int)$row["message_id"]; ?>">

                                <input type="hidden" name="action" value="delete">

                                <button type="submit" class="delete-button">
                                    Delete
                                </button>

                            </form>

                        </div>

                    </div>

                <?php endwhile; ?>

            </div>

        <?php else: ?>

            <p class="no-admin-messages">
                No customer messages have been received yet.
            </p>

        <?php endif; ?>

       

    </main>

</div>

</body>
</html>
