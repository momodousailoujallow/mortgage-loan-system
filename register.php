<?php

// Start a session
session_start();

// Create arrays and variables for messages
$errors = [];
$success = $_SESSION["registration_success"] ?? "";
unset($_SESSION["registration_success"]);

// Create a security token for our form
if (!isset($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

// Check whether the form was submitted
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // Retrieve information from the form
    $firstName = trim($_POST["first_name"] ?? "");
    $lastName = trim($_POST["last_name"] ?? "");
    $email = strtolower(trim($_POST["email"] ?? ""));
    $phone = trim($_POST["phone"] ?? "");
    $dob = $_POST["date_of_birth"] ?? "";
    $employment = $_POST["employment_status"] ?? "";
    $password = $_POST["password"] ?? "";
    $confirmPassword = $_POST["confirm_password"] ?? "";

    // Validate the form submission
    if (!hash_equals(
        $_SESSION["csrf_token"],
        $_POST["csrf_token"] ?? ""
    )) {
        $errors[] = "Invalid form submission.";
    }

    if ($firstName === "" || $lastName === "") {
        $errors[] = "First name and last name are required.";
    }

    if (strlen($firstName) > 50 || strlen($lastName) > 50) {
        $errors[] = "Names must be 50 characters or fewer.";
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Please enter a valid email address.";
    }

    if (strlen($email) > 150) {
        $errors[] = "Email address is too long.";
    }

    if (strlen($password) < 8) {
        $errors[] = "Password must be at least 8 characters.";
    }

    if ($password !== $confirmPassword) {
        $errors[] = "Passwords do not match.";
    }

    if ($dob !== "") {
        $date = DateTime::createFromFormat("!Y-m-d", $dob);

        if (!$date || $date->format("Y-m-d") !== $dob) {
            $errors[] = "Enter a valid date of birth.";
        }
    }

    // Only save when there are no validation errors
    if (empty($errors)) {

        // Hash the password before storing it
        $hashedPassword = password_hash(
            $password,
            PASSWORD_DEFAULT
        );

        try {

            // Connect to PostgreSQL
            require __DIR__ . "/includes/db.php";

            // Prepare SQL INSERT statement
            $sql = "INSERT INTO mortgage_app.borrower
                    (first_name, last_name, email, phone,
                     date_of_birth, employment_status, password_hash)
                    VALUES
                    (:first_name, :last_name, :email, :phone,
                     :dob, :employment, :password_hash)";

            $stmt = $pdo->prepare($sql);

            // Execute the statement
            $stmt->execute([
                "first_name" => $firstName,
                "last_name" => $lastName,
                "email" => $email,
                "phone" => $phone ?: null,
                "dob" => $dob ?: null,
                "employment" => $employment ?: null,
                "password_hash" => $hashedPassword
            ]);

            // Save confirmation and reload the page
            $_SESSION["registration_success"] =
                "Registration successful! You can now log in.";

            header("Location: register.php");
            exit;
        } catch (PDOException $e) {

            if ($e->getCode() === "23505") {
                $errors[] = "This email is already registered.";
            } else {
                error_log($e->getMessage());
                $errors[] = "Unable to register. Please try again.";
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

    <title>Borrower Registration | SailouMortagage</title>

    <link rel="stylesheet" href="assets/css/style.css">
</head>

<body>

    <!-- Header -->
    <header>
        <nav class="navbar">

            <a href="index.php" class="logo">
                SailouMortagage
            </a>

            <div class="nav-links">
                <a href="index.php">Home</a>
                <a href="login.php?role=borrower">Login</a>
            </div>

        </nav>
    </header>

    <!-- Registration Section -->
    <main class="auth-container">

        <div class="auth-card">

            <h1>Borrower Registration</h1>

            <p>Create an account to apply for a mortgage loan.</p>

            <!-- Display validation errors -->
            <?php foreach ($errors as $error): ?>
                <p style="color: red;">
                    <?= htmlspecialchars($error, ENT_QUOTES, "UTF-8") ?>
                </p>
            <?php endforeach; ?>

            <!-- Display successful registration -->
            <?php if ($success): ?>
                <p style="color: green;">
                    <?= htmlspecialchars($success, ENT_QUOTES, "UTF-8") ?>
                </p>
            <?php endif; ?>

            <!-- Registration Form -->
            <form action="register.php" method="post">
                <!-- CSRF Token -->
                <input type="hidden"
                    name="csrf_token"
                    value="<?= htmlspecialchars($_SESSION["csrf_token"]) ?>">
                <!-- First Name -->
                <label for="first_name">First Name</label>
                <input type="text"
                    id="first_name"
                    name="first_name"
                    required>

                <!-- Last Name -->
                <label for="last_name">Last Name</label>
                <input type="text"
                    id="last_name"
                    name="last_name"
                    required>

                <!-- Email -->
                <label for="email">Email Address</label>
                <input type="email"
                    id="email"
                    name="email"
                    required>

                <!-- Phone -->
                <label for="phone">Phone Number</label>
                <input type="tel"
                    id="phone"
                    name="phone">

                <!-- Date of Birth -->
                <label for="date_of_birth">Date of Birth</label>
                <input type="date"
                    id="date_of_birth"
                    name="date_of_birth">

                <!-- Employment Status -->
                <label for="employment_status">
                    Employment Status
                </label>

                <select id="employment_status"
                    name="employment_status">
                    <option value="">Select Status</option>
                    <option value="Employed">Employed</option>
                    <option value="Self-Employed">Self-Employed</option>
                    <option value="Unemployed">Unemployed</option>
                    <option value="Retired">Retired</option>
                </select>

                <!-- Password -->
                <label for="password">Password</label>
                <input type="password"
                    id="password"
                    name="password"
                    minlength="8"
                    required>

                <!-- Confirm Password -->
                <label for="confirm_password">
                    Confirm Password
                </label>
                <input type="password"
                    id="confirm_password"
                    name="confirm_password"
                    required>

                <!-- Submit -->
                <button type="submit" class="auth-btn">
                    Create Account
                </button>

            </form>

            <p>
                Already have an account?
                <a href="login.php?role=borrower">Login here</a>
            </p>

        </div>

    </main>

</body>

</html>