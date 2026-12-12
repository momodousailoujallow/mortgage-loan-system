<?php
session_start();

// Protect the reset token
header("Referrer-Policy: no-referrer");
header("Cache-Control: no-store");

require_once __DIR__ . "/includes/db.php";
require_once __DIR__ . "/includes/mailer.php";

$error = "";
$success = "";
$validToken = false;

// Identify the account type
$isBroker = ($_GET["role"] ?? "") === "broker";

$table = $isBroker ? "broker" : "borrower";
$role = $isBroker ? "broker" : "borrower";

// Follow the existing password requirements
$minimumLength = $isBroker ? 12 : 8;

// Retrieve the reset token
$token = $_POST["token"] ?? $_GET["token"] ?? "";

// Generate a security token
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

// Validate the reset token format
if (
    !is_string($token) ||
    !preg_match('/^[a-f0-9]{64}$/D', $token)
) {

    $error = "Invalid password reset link.";
} else {

    try {

        // Hash the token for database comparison
        $tokenHash = hash("sha256", $token);

        // Check whether the token exists and has not expired
        $sql = "SELECT email
                FROM mortgage_app.$table

                WHERE reset_token_hash = :token_hash

                AND reset_token_expires_at >
                    CURRENT_TIMESTAMP

                LIMIT 1";

        $stmt = $pdo->prepare($sql);

        $stmt->execute([
            "token_hash" => $tokenHash
        ]);

        $account = $stmt->fetch();

        if (!$account) {

            $error = "This reset link is invalid or has expired.";
        } else {

            $validToken = true;

            // Process the new password
            if ($_SERVER["REQUEST_METHOD"] === "POST") {

                $password = $_POST["password"] ?? "";

                $confirmPassword =
                    $_POST["confirm_password"] ?? "";

                // Validate the form
                if (!hash_equals(
                    $_SESSION["csrf_token"],
                    $_POST["csrf_token"] ?? ""
                )) {

                    $error = "Invalid form submission.";
                } elseif (strlen($password) < $minimumLength) {

                    $error = "Password must contain at least "
                        . $minimumLength . " characters.";
                } elseif (
                    strlen($password) > 72 ||
                    strpos($password, "\0") !== false
                ) {

                    $error = "Please enter a valid password "
                        . "of no more than 72 bytes.";
                } elseif ($password !== $confirmPassword) {

                    $error = "Passwords do not match.";
                } else {

                    // Hash the new password
                    $passwordHash = password_hash(
                        $password,
                        PASSWORD_DEFAULT
                    );

                    // Update the password and remove the token
                    $sql = "UPDATE mortgage_app.$table

                            SET password_hash = :password_hash,
                                reset_token_hash = NULL,
                                reset_token_expires_at = NULL

                            WHERE reset_token_hash = :token_hash

                            AND reset_token_expires_at >
                                CURRENT_TIMESTAMP

                            RETURNING email";

                    $stmt = $pdo->prepare($sql);

                    $stmt->execute([
                        "password_hash" => $passwordHash,
                        "token_hash" => $tokenHash
                    ]);

                    $updatedAccount = $stmt->fetch();

                    if ($updatedAccount) {

                        $validToken = false;

                        $success = "Password reset successfully! "
                            . "You can now log in.";

                        // Notify the account owner
                        $subject = "SailouMortgage - Password Changed";

                        $body = "Hello,\n\n"
                            . "Your SailouMortgage password "
                            . "has been reset successfully.\n\n"
                            . "If you did not make this change, "
                            . "please contact our support team.\n\n"
                            . "Best regards,\n"
                            . "SailouMortgage";

                        try {
                            sendMortgageEmail(
                                $updatedAccount["email"],
                                $subject,
                                $body
                            );
                        } catch (Throwable $e) {
                            error_log($e->getMessage());
                        }
                    } else {

                        $validToken = false;
                        $error = "This reset link has expired.";
                    }
                }
            }
        }
    } catch (PDOException $e) {

        error_log($e->getMessage());
        $error = "Unable to reset your password.";
        $validToken = false;
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
        content="width=device-width, initial-scale=1.0">

    <meta name="referrer" content="no-referrer">

    <title>Reset Password | SailouMortgage</title>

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
            </div>

        </nav>
    </header>

    <main class="auth-container">

        <div class="auth-card">

            <h1>Reset Password</h1>

            <!-- Display messages -->
            <?php if ($error): ?>

                <p style="color:red;">
                    <?= htmlspecialchars($error) ?>
                </p>

            <?php endif; ?>

            <?php if ($success): ?>

                <p style="color:green;">
                    <?= htmlspecialchars($success) ?>
                </p>

            <?php endif; ?>

            <?php if ($validToken): ?>

                <p>Create a new password for your account.</p>

                <!-- New password form -->
                <form method="post"
                    action="reset_password.php?role=<?= $role ?>">

                    <input type="hidden"
                        name="csrf_token"
                        value="<?= htmlspecialchars(
                                    $_SESSION["csrf_token"]
                                ) ?>">

                    <input type="hidden"
                        name="token"
                        value="<?= htmlspecialchars($token) ?>">

                    <label for="password">New Password</label>

                    <input type="password"
                        id="password"
                        name="password"
                        minlength="<?= $minimumLength ?>"
                        autocomplete="new-password"
                        required>

                    <label for="confirm_password">
                        Confirm New Password
                    </label>

                    <input type="password"
                        id="confirm_password"
                        name="confirm_password"
                        minlength="<?= $minimumLength ?>"
                        autocomplete="new-password"
                        required>

                    <button type="submit" class="auth-btn">
                        Reset Password
                    </button>

                </form>

            <?php elseif (!$success): ?>

                <p>
                    <a href="forgot_password.php?role=<?= $role ?>">
                        Request a New Reset Link
                    </a>
                </p>

            <?php endif; ?>

            <p>
                <a href="login.php?role=<?= $role ?>">
                    Back to Login
                </a>
            </p>

        </div>

    </main>

</body>

</html>