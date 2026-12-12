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

// Store the form values
$property = [
    "street_address" => "",
    "city" => "",
    "state" => "",
    "zip_code" => "",
    "property_type" => "",
    "estimated_value" => ""
];

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // Retrieve and trim the form information
    foreach ($property as $field => $value) {
        $input = $_POST[$field] ?? "";
        $property[$field] = is_string($input) ? trim($input) : "";
    }

    // Validate the security token
    $token = $_POST["csrf_token"] ?? "";

    if (
        !is_string($token) ||
        !hash_equals($_SESSION["csrf_token"], $token)
    ) {
        $errors[] = "Invalid form submission.";
    }

    // Validate required property information
    $limits = [
        "street_address" => 255,
        "city" => 255,
        "state" => 100,
        "zip_code" => 20,
        "property_type" => 100
    ];

    foreach ($limits as $field => $maxLength) {
        if ($property[$field] === "") {
            $errors[] = str_replace("_", " ", $field) . " is required.";
        } elseif (mb_strlen($property[$field]) > $maxLength) {
            $errors[] = str_replace("_", " ", $field) . " is too long.";
        }
    }

    // Value must be positive and have at most 2 decimal places
    $value = $property["estimated_value"];

    if (
        !preg_match('/^\d{1,10}(\.\d{1,2})?$/D', $value) ||
        (float)$value <= 0
    ) {
        $errors[] = "Enter a valid property value greater than zero.";
    }

    if (empty($errors)) {
        try {
            // Connect to PostgreSQL
            require __DIR__ . "/../includes/db.php";

            // Insert the property
            $sql = "INSERT INTO mortgage_app.property
                    (
                        street_address,
                        city,
                        state,
                        zip_code,
                        property_type,
                        estimated_value
                    )
                    VALUES
                    (
                        :street_address,
                        :city,
                        :state,
                        :zip_code,
                        :property_type,
                        :estimated_value
                    )";

            $stmt = $pdo->prepare($sql);

            $stmt->execute($property);

            $success = "Property added successfully!";

            // Clear the form after saving
            $property = array_fill_keys(array_keys($property), "");
        } catch (PDOException $e) {
            error_log($e->getMessage());
            $errors[] = "Unable to add property.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Add Property | SailouMortgage</title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>

<body class="admin-form-page">

    <main class="admin-form-card">

        <h2>Add Property</h2>

        <p>Enter the property information below.</p>

        <!-- Display validation errors -->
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

        <!-- Property form -->
        <form method="post" class="admin-form admin-property-form">

            <!-- Security token -->
            <input type="hidden" name="csrf_token"
                value="<?= htmlspecialchars(
                            $_SESSION["csrf_token"],
                            ENT_QUOTES,
                            "UTF-8"
                        ) ?>">

            <label for="street_address">Street Address</label>

            <input type="text"
                id="street_address"
                name="street_address"
                maxlength="255"
                value="<?= htmlspecialchars(
                            $property["street_address"],
                            ENT_QUOTES,
                            "UTF-8"
                        ) ?>"
                required>

            <label for="city">City</label>

            <input type="text"
                id="city"
                name="city"
                maxlength="255"
                value="<?= htmlspecialchars(
                            $property["city"],
                            ENT_QUOTES,
                            "UTF-8"
                        ) ?>"
                required>

            <label for="state">State</label>

            <input type="text"
                id="state"
                name="state"
                maxlength="100"
                value="<?= htmlspecialchars(
                            $property["state"],
                            ENT_QUOTES,
                            "UTF-8"
                        ) ?>"
                required>

            <label for="zip_code">ZIP Code</label>

            <input type="text"
                id="zip_code"
                name="zip_code"
                maxlength="20"
                value="<?= htmlspecialchars(
                            $property["zip_code"],
                            ENT_QUOTES,
                            "UTF-8"
                        ) ?>"
                required>

            <label for="property_type">Property Type</label>

            <input type="text"
                id="property_type"
                name="property_type"
                maxlength="100"
                placeholder="Single Family, Condo, etc."
                value="<?= htmlspecialchars(
                            $property["property_type"],
                            ENT_QUOTES,
                            "UTF-8"
                        ) ?>"
                required>

            <label for="estimated_value">Estimated Value ($)</label>

            <input type="number"
                id="estimated_value"
                name="estimated_value"
                min="0.01"
                max="9999999999.99"
                step="0.01"
                value="<?= htmlspecialchars(
                            $property["estimated_value"],
                            ENT_QUOTES,
                            "UTF-8"
                        ) ?>"
                required>

            <button type="submit" class="admin-submit-btn">
                Add Property
            </button>

        </form>

        <a href="dashboard.php" class="admin-back-btn">
            Back to Dashboard
        </a>

    </main>

</body>

</html>