<?php
session_start();

// Allow administrators only
if (
    !isset($_SESSION["user_id"]) ||
    ($_SESSION["role"] ?? "") !== "admin"
) {
    header("Location: ../login.php?role=broker");
    exit;
}

// Generate a security token
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$errors = [];
$success = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // Retrieve the form information
    $firstName = trim($_POST["first_name"] ?? "");
    $lastName = trim($_POST["last_name"] ?? "");
    $email = strtolower(trim($_POST["email"] ?? ""));
    $password = $_POST["password"] ?? "";
    $role = $_POST["role"] ?? "";
    $hireDate = is_string($_POST["hire_date"] ?? null) ? trim($_POST["hire_date"]) : "";

    // Validate the form
    if (!hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"] ?? "")) {
        $errors[] = "Invalid form submission.";
    }

    if ($firstName === "" || $lastName === "") {
        $errors[] = "First and last name are required.";
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Invalid email address.";
    }

    if (strlen($password) < 12) {
        $errors[] = "Password must be at least 12 characters.";
    }

    if (!in_array($role, ["broker", "supervisor"], true)) {
        $errors[] = "Invalid broker role.";
    }
    $date = DateTime::createFromFormat("!Y-m-d", $hireDate);
    if (
        !$date || $date->format("Y-m-d") !== $hireDate ||
        $date > new DateTime("today")
    ) {
        $errors[] = "Enter a valid hire date.";
    }

    if (empty($errors)) {
        try {
            // Connect to PostgreSQL
            require __DIR__ . "/../includes/db.php";

            // Hash the password
            $passwordHash = password_hash($password, PASSWORD_DEFAULT);

            // Insert the new broker
            $sql = "INSERT INTO mortgage_app.broker
                    (first_name, last_name, email, password_hash, hire_date, role)
                    VALUES
                    (:first_name, :last_name, :email, :password_hash, :hire_date, :role)";

            $stmt = $pdo->prepare($sql);

            $stmt->execute([
                "first_name" => $firstName,
                "last_name" => $lastName,
                "email" => $email,
                "password_hash" => $passwordHash,
                "hire_date" => $hireDate,
                "role" => $role
            ]);

            $success = "Broker account created successfully!";
        } catch (PDOException $e) {
            if ($e->getCode() === "23505") {
                $errors[] = "This email is already registered.";
            } else {
                error_log($e->getMessage());
                $errors[] = "Unable to create broker account.";
            }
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

    <title>Create Broker Account | SailouMortgage</title>

    <link rel="stylesheet" href="../assets/css/style.css">
</head>

<body class="admin-form-page">

    <main class="admin-form-card">

        <h1>Create Staff Account</h1>

        <p>Register a new broker or supervisor.</p>

        <!-- Display errors -->
        <?php foreach ($errors as $error): ?>

            <p class="admin-error">
                <?= htmlspecialchars($error, ENT_QUOTES, "UTF-8") ?>
            </p>

        <?php endforeach; ?>

        <!-- Display success message -->
        <?php if ($success): ?>

            <p class="admin-success">
                <?= htmlspecialchars($success, ENT_QUOTES, "UTF-8") ?>
            </p>

        <?php endif; ?>

        <form method="post" class="admin-form admin-broker-form">

            <!-- Security token -->
            <input type="hidden" name="csrf_token"
                value="<?= htmlspecialchars($_SESSION["csrf_token"], ENT_QUOTES, "UTF-8") ?>">

            <label for="first_name">First Name</label>
            <input type="text" id="first_name"
                name="first_name" required>

            <label for="last_name">Last Name</label>
            <input type="text" id="last_name"
                name="last_name" required>

            <label for="email">Email Address</label>
            <input type="email" id="email"
                name="email" required>

            <label for="password">Password</label>
            <input type="password" id="password"
                name="password" minlength="12"
                autocomplete="new-password" required>

            <small>Password must contain at least 12 characters.</small>

            <!-- Staff Hire Date -->
            <label for="hire_date">Hire Date</label>

            <input type="date"
                id="hire_date"
                name="hire_date"
                max="<?= date("Y-m-d") ?>"
                required>


            <label for="role">Staff Role</label>

            <select name="role" id="role" required>
                <option value="broker">Broker</option>
                <option value="supervisor">Broker Supervisor</option>
            </select>

            <button type="submit" class="admin-submit-btn">
                Create Account
            </button>

        </form>

        <a href="dashboard.php" class="admin-back-btn">
            Back to Dashboard
        </a>

    </main>

</body>

</html>