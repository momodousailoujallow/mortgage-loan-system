<?php
// Start or resume a PHP session
session_start();

// Connect to our PostgreSQL database
require __DIR__ . "/includes/db.php";

$errors = [];

// We are implementing borrower login first
$isBroker = ($_GET["role"] ?? "") === "broker";

// Generate a security token for the form
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}


// Process staff login (admin, supervisor, broker)
if ($_SERVER["REQUEST_METHOD"] === "POST" && $isBroker) {

    $email = strtolower(trim($_POST["email"] ?? ""));
    $password = $_POST["password"] ?? "";

    // Validate the security token
    if (!hash_equals(
        $_SESSION["csrf_token"],
        $_POST["csrf_token"] ?? ""
    )) {
        $errors[] = "Invalid form submission.";
    } elseif ($email === "" || $password === "") {
        $errors[] = "Email and password are required.";
    } else {
        try {
            // Find the staff account in the broker table
            $sql = "SELECT broker_id, first_name, password_hash, role
                    FROM mortgage_app.broker
                    WHERE email = :email
                    LIMIT 1";

            $stmt = $pdo->prepare($sql);
            $stmt->execute(["email" => $email]);

            $staff = $stmt->fetch();

            // Verify the password
            if ($staff && password_verify(
                $password,
                $staff["password_hash"]
            )) {

                // Check the staff member's role

                if (in_array($staff["role"], ["admin", "supervisor", "broker"], true)) {

                    // Create a new session ID after login
                    session_regenerate_id(true);

                    // Save the logged-in staff information
                    $_SESSION["user_id"] = $staff["broker_id"];
                    $_SESSION["first_name"] = $staff["first_name"];
                    $_SESSION["role"] = $staff["role"];

                    // Send administrator to Admin Dashboard
                    if ($staff["role"] === "admin") {
                        header("Location: admin/dashboard.php");
                    } else {
                        // Brokers and supervisors share a dashboard
                        header("Location: broker/dashboard.php");
                    }

                    exit;
                } else {
                    $errors[] = "Invalid staff role.";
                }
            } else {
                $errors[] = "Invalid email or password.";
            }
        } catch (PDOException $e) {
            error_log($e->getMessage());
            $errors[] = "Unable to log in. Please try again.";
        }
    }
}


// Process the borrower login form
if ($_SERVER["REQUEST_METHOD"] === "POST" && !$isBroker) {

    $email = strtolower(trim($_POST["email"] ?? ""));
    $password = $_POST["password"] ?? "";

    // Check the form token
    if (!hash_equals(
        $_SESSION["csrf_token"],
        $_POST["csrf_token"] ?? ""
    )) {
        $errors[] = "Invalid form submission.";
    } elseif ($email === "" || $password === "") {
        $errors[] = "Email and password are required.";
    } else {
        try {
            // Find borrower by email
            $sql = "SELECT borrower_id, first_name, password_hash
                    FROM mortgage_app.borrower
                    WHERE email = :email
                    LIMIT 1";

            $stmt = $pdo->prepare($sql);

            $stmt->execute([
                "email" => $email
            ]);

            $borrower = $stmt->fetch();

            // Check borrower and password
            if (
                $borrower &&
                password_verify(
                    $password,
                    $borrower["password_hash"]
                )
            ) {

                // Create a new session ID
                session_regenerate_id(true);

                // Store borrower information
                $_SESSION["user_id"] = $borrower["borrower_id"];
                $_SESSION["first_name"] = $borrower["first_name"];
                $_SESSION["role"] = "borrower";

                // Open borrower dashboard
                header("Location: borrower/dashboard.php");
                exit;
            } else {
                $errors[] = "Invalid email or password.";
            }
        } catch (PDOException $e) {
            error_log($e->getMessage());
            $errors[] = "Unable to log in. Please try again.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport"
        content="width=device-width, initial-scale=1.0">

    <title>Login | SailouMortagage</title>

    <link rel="stylesheet" href="assets/css/style.css">
</head>

<body>

    <header>
        <nav class="navbar">

            <a href="index.php" class="logo">
                SailouMortagage
            </a>

            <div class="nav-links">
                <a href="index.php">Home</a>
                <a href="register.php">Register</a>
            </div>

        </nav>
    </header>

    <main class="auth-container">
        <div class="auth-card">


            <?php if ($isBroker): ?>

                <h1>Staff Login</h1>

                <p>
                    Login as an administrator, supervisor, or broker.
                </p>

                <!-- Display login errors -->
                <?php foreach ($errors as $error): ?>
                    <p style="color: red;">
                        <?= htmlspecialchars($error, ENT_QUOTES, "UTF-8") ?>
                    </p>
                <?php endforeach; ?>

                <!-- Staff Login Form -->
                <form action="login.php?role=broker" method="post">

                    <!-- Security token -->
                    <input type="hidden" name="csrf_token"
                        value="<?= htmlspecialchars(
                                    $_SESSION["csrf_token"],
                                    ENT_QUOTES,
                                    "UTF-8"
                                ) ?>">

                    <label for="email">Email Address</label>
                    <input type="email" id="email" name="email" required>

                    <label for="password">Password</label>
                    <input type="password" id="password"
                        name="password" required>

                    <button type="submit" class="auth-btn">
                        Staff Login
                    </button>

                </form>
                <!-- Staff password recovery -->
                <p>
                    <a href="forgot_password.php?role=broker">
                        Forgot Password?
                    </a>
                </p>


                <p>
                    <a href="login.php?role=borrower">
                        Go to Borrower Login
                    </a>
                </p>

            <?php else: ?>

                <h1>Borrower Login</h1>

                <p>
                    Sign in to access your mortgage dashboard.
                </p>

                <!-- Display login errors -->
                <?php foreach ($errors as $error): ?>
                    <p style="color: red;">
                        <?= htmlspecialchars(
                            $error,
                            ENT_QUOTES,
                            "UTF-8"
                        ) ?>
                    </p>
                <?php endforeach; ?>

                <!-- Login Form -->
                <form action="login.php?role=borrower" method="post">

                    <input type="hidden" name="csrf_token"
                        value="<?= htmlspecialchars(
                                    $_SESSION["csrf_token"],
                                    ENT_QUOTES,
                                    "UTF-8"
                                ) ?>">

                    <label for="email">Email Address</label>
                    <input type="email"
                        id="email"
                        name="email"
                        required>

                    <label for="password">Password</label>
                    <input type="password"
                        id="password"
                        name="password"
                        required>

                    <button type="submit" class="auth-btn">
                        Login as Borrower
                    </button>

                </form>
                <!-- Borrower password recovery -->
                <p>
                    <a href="forgot_password.php?role=borrower">
                        Forgot Password?
                    </a>
                </p>

                <p>
                    Don't have an account?
                    <a href="register.php">Register here</a>
                </p>

                <p>
                    Are you a broker?
                    <a href="login.php?role=broker">Broker Login</a>
                </p>

            <?php endif; ?>

        </div>
    </main>

</body>

</html>