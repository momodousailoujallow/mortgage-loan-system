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

// Check the property ID from the URL
$propertyId = filter_input(
    INPUT_GET,
    "id",
    FILTER_VALIDATE_INT
);

if (!$propertyId || $propertyId <= 0) {
    http_response_code(400);
    exit("Invalid property ID.");
}

// Generate a security token
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$errors = [];
$success = ($_GET["updated"] ?? "") === "1";

// Escape values before displaying them
function e($value)
{
    return htmlspecialchars(
        (string)($value ?? ""),
        ENT_QUOTES,
        "UTF-8"
    );
}

try {
    // Connect to PostgreSQL
    require __DIR__ . "/../includes/db.php";

    // Retrieve the selected property
    $sql = "SELECT property_id, street_address,
                   city, state, zip_code,
                   property_type, estimated_value
            FROM mortgage_app.property
            WHERE property_id = :property_id";

    $stmt = $pdo->prepare($sql);
    $stmt->execute(["property_id" => $propertyId]);

    $property = $stmt->fetch();

    if (!$property) {
        http_response_code(404);
        exit("Property not found.");
    }

    if ($_SERVER["REQUEST_METHOD"] === "POST") {

        // Check the security token
        $token = $_POST["csrf_token"] ?? "";

        if (
            !is_string($token) ||
            !hash_equals($_SESSION["csrf_token"], $token)
        ) {
            $errors[] = "Invalid form submission.";
        }

        // Retrieve the updated property information
        $fields = [
            "street_address" => 255,
            "city" => 255,
            "state" => 100,
            "zip_code" => 20,
            "property_type" => 100
        ];

        foreach ($fields as $field => $maxLength) {
            $input = $_POST[$field] ?? "";
            $property[$field] = is_string($input) ? trim($input) : "";

            if ($property[$field] === "") {
                $errors[] = str_replace("_", " ", $field) . " is required.";
            } elseif (mb_strlen($property[$field]) > $maxLength) {
                $errors[] = str_replace("_", " ", $field) . " is too long.";
            }
        }

        // Validate the estimated property value
        $input = $_POST["estimated_value"] ?? "";
        $value = is_string($input) ? trim($input) : "";
        $property["estimated_value"] = $value;

        if (
            !preg_match('/^\d{1,10}(\.\d{1,2})?$/D', $value) ||
            (float)$value <= 0
        ) {
            $errors[] = "Enter a valid property value greater than zero.";
        }

        if (empty($errors)) {

            // Update the existing property
            $sql = "UPDATE mortgage_app.property
                    SET street_address = :street_address,
                        city = :city,
                        state = :state,
                        zip_code = :zip_code,
                        property_type = :property_type,
                        estimated_value = :estimated_value
                    WHERE property_id = :property_id";

            $stmt = $pdo->prepare($sql);

            $stmt->execute([
                "street_address" => $property["street_address"],
                "city" => $property["city"],
                "state" => $property["state"],
                "zip_code" => $property["zip_code"],
                "property_type" => $property["property_type"],
                "estimated_value" => $property["estimated_value"],
                "property_id" => $propertyId
            ]);

            // Redirect to prevent duplicate form submissions
            header(
                "Location: edit_property.php?id=" .
                    $propertyId . "&updated=1"
            );
            exit;
        }
    }
} catch (PDOException $e) {
    error_log($e->getMessage());
    http_response_code(500);
    exit("Unable to load or update property.");
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Edit Property | SailouMortgage</title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>

<body class="admin-form-page">

    <main class="admin-form-card">

        <h2>Edit Property</h2>

        <p>Update the selected property's information.</p>

        <!-- Display errors -->
        <?php foreach ($errors as $error): ?>

            <p class="admin-error"><?= e($error) ?></p>

        <?php endforeach; ?>

        <!-- Display success message -->
        <?php if ($success): ?>

            <p class="admin-success">
                Property updated successfully!
            </p>

        <?php endif; ?>

        <!-- Edit property form -->
        <form method="post" class="admin-form admin-property-form">

            <!-- Security token -->
            <input type="hidden"
                name="csrf_token"
                value="<?= e($_SESSION["csrf_token"]) ?>">

            <label for="street_address">Street Address</label>

            <input type="text"
                id="street_address"
                name="street_address"
                maxlength="255"
                value="<?= e($property["street_address"]) ?>"
                required>

            <label for="city">City</label>

            <input type="text"
                id="city"
                name="city"
                maxlength="255"
                value="<?= e($property["city"]) ?>"
                required>

            <label for="state">State</label>

            <input type="text"
                id="state"
                name="state"
                maxlength="100"
                value="<?= e($property["state"]) ?>"
                required>

            <label for="zip_code">ZIP Code</label>

            <input type="text"
                id="zip_code"
                name="zip_code"
                maxlength="20"
                value="<?= e($property["zip_code"]) ?>"
                required>

            <label for="property_type">Property Type</label>

            <input type="text"
                id="property_type"
                name="property_type"
                maxlength="100"
                value="<?= e($property["property_type"]) ?>"
                required>

            <label for="estimated_value">Estimated Value ($)</label>

            <input type="number"
                id="estimated_value"
                name="estimated_value"
                min="0.01"
                max="9999999999.99"
                step="0.01"
                value="<?= e($property["estimated_value"]) ?>"
                required>

            <button type="submit" class="admin-submit-btn">
                Save Changes
            </button>

        </form>

        <a href="view_properties.php" class="admin-back-btn">
            Back to Properties
        </a>

    </main>

</body>

</html>