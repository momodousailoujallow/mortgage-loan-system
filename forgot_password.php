<?php
session_start();

require_once __DIR__ . "/includes/db.php";
require_once __DIR__ . "/includes/mailer.php";

// Retrieve the email configuration
$config = require dirname(__DIR__, 2)
    . "/private/mortgage-mail.php";

$error = "";
$message = "";

// Identify the account type
$isBroker = ($_GET["role"] ?? "") === "broker";

$table = $isBroker ? "broker" : "borrower";
$role = $isBroker ? "broker" : "borrower";

// Generate a security token
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

// Process the password reset request
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $email = strtolower(trim($_POST["email"] ?? ""));

    if (!hash_equals(
        $_SESSION["csrf_token"],
        $_POST["csrf_token"] ?? ""
    )) {
        $error = "Invalid form submission.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

        $error = "Please enter a valid email address.";
    } elseif (
        time() - ($_SESSION["last_reset_request"] ?? 0) < 15
    ) {

        $error = "Please wait before trying again.";
    } else {

        $_SESSION["last_reset_request"] = time();

        try {

            // Generate and hash the reset token
            $token = bin2hex(random_bytes(32));
            $tokenHash = hash("sha256", $token);

            // Save the token and its expiration time
            // Limit repeated requests for the same account
            $sql = "UPDATE mortgage_app.$table

                    SET reset_token_hash = :token_hash,
                        reset_token_expires_at =
                            CURRENT_TIMESTAMP + INTERVAL '30 minutes'

                    WHERE email = :email

                    AND (
                        reset_token_expires_at IS NULL
                        OR reset_token_expires_at <=
                            CURRENT_TIMESTAMP + INTERVAL '25 minutes'
                    )

                    RETURNING email";

            $stmt = $pdo->prepare($sql);

            $stmt->execute([
                "token_hash" => $tokenHash,
                "email" => $email
            ]);

            $account = $stmt->fetch();

            if ($account) {

                // Create the password reset link
                $resetLink = rtrim($config["base_url"], "/")
                    . "/reset_password.php?role="
                    . $role
                    . "&token="
                    . $token;

                // Prepare the email
                $subject = "SailouMortgage - Password Reset";

                $body = "Hello,\n\n"
                    . "We received a request to reset your "
                    . "SailouMortgage password.\n\n"
                    . "Open the following link:\n"
                    . $resetLink . "\n\n"
                    . "This link expires in 30 minutes.\n\n"
                    . "If you did not request this change, "
                    . "please ignore this email.\n\n"
                    . "Best regards,\n"
                    . "SailouMortgage";

                // Send the password reset email
                sendMortgageEmail(
                    $account["email"],
                    $subject,
                    $body
                );
            }
        } catch (Throwable $e) {

            error_log($e->getMessage());
        }

        // Do not reveal whether an account exists
        $message = "If the email address is registered, "
            . "you will receive a password reset link.";
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">

    <meta name="viewport"
        content="width=device-width, initial-scale=1.0">

    <title>Forgot Password | SailouMortgage</title>

    <link rel="stylesheet" href="assets/css/style.css">
</head>

<body>

    <header>
        <nav class="navbar">

            <a href="index.php" class="logo">
                SailouMortgage
            </a>

            <div class="nav-links">
                <a href="index.php">Home</a>
                <a href="login.php?role=<?= $role ?>">Login</a>
            </div>

        </nav>
    </header>

    <main class="auth-container">

        <div class="auth-card">

            <h1>Forgot Password</h1>

            <p>
                Enter your registered email address to receive
                a password reset link.
            </p>

            <!-- Display error message -->
            <?php if ($error): ?>

                <p style="color:red;">
                    <?= htmlspecialchars($error) ?>
                </p>

            <?php endif; ?>

            <!-- Display confirmation message -->
            <?php if ($message): ?>

                <p style="color:green;">
                    <?= htmlspecialchars($message) ?>
                </p>

            <?php endif; ?>

            <!-- Password reset request form -->
            <form method="post"
                action="forgot_password.php?role=<?= $role ?>">

                <input type="hidden"
                    name="csrf_token"
                    value="<?= htmlspecialchars(
                                $_SESSION["csrf_token"]
                            ) ?>">

                <label for="email">Email Address</label>

                <input type="email"
                    id="email"
                    name="email"
                    required>

                <button type="submit" class="auth-btn">
                    Send Reset Link
                </button>

            </form>

            <p>
                <a href="login.php?role=<?= $role ?>">
                    Back to Login
                </a>
            </p>

        </div>

    </main>

</body>

</html>