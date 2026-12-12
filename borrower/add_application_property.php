<?php
session_start();

// Allow borrowers only
if (
    !isset($_SESSION["user_id"]) ||
    ($_SESSION["role"] ?? "") !== "borrower"
) {
    header("Location: ../login.php?role=borrower");
    exit;
}

// Validate the application ID
$applicationId = filter_input(
    INPUT_GET,
    "id",
    FILTER_VALIDATE_INT
);

if (!$applicationId || $applicationId <= 0) {
    http_response_code(400);
    exit("Invalid application ID.");
}

// Generate a security token
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$borrowerId = (int)$_SESSION["user_id"];
$errors = [];

// Store form values
$property = [
    "street_address" => "",
    "city" => "",
    "state" => "",
    "zip_code" => "",
    "property_type" => "",
    "estimated_value" => ""
];

// Escape information before displaying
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

    // Make sure this draft belongs to the borrower
    $sql = "SELECT a.application_id
            FROM mortgage_app.loanapplication AS a
            JOIN mortgage_app.submits AS s
                ON a.application_id = s.application_id
            WHERE a.application_id = :application_id
            AND s.borrower_id = :borrower_id
            AND a.application_status = 'Draft'";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        "application_id" => $applicationId,
        "borrower_id" => $borrowerId
    ]);

    if (!$stmt->fetchColumn()) {
        http_response_code(404);
        exit("Draft application not found.");
    }

    if ($_SERVER["REQUEST_METHOD"] === "POST") {

        // Retrieve property information
        foreach ($property as $field => $value) {
            $input = $_POST[$field] ?? "";

            $property[$field] = is_string($input)
                ? trim($input)
                : "";
        }

        // Validate security token
        $token = $_POST["csrf_token"] ?? "";

        if (
            !is_string($token) ||
            !hash_equals($_SESSION["csrf_token"], $token)
        ) {
            $errors[] = "Invalid form submission.";
        }

        // Validate required text fields
        $limits = [
            "street_address" => 255,
            "city" => 255,
            "state" => 100,
            "zip_code" => 20,
            "property_type" => 100
        ];

        foreach ($limits as $field => $maxLength) {

            if (
                $property[$field] === "" ||
                mb_strlen($property[$field]) > $maxLength
            ) {
                $errors[] = "Enter a valid " .
                    str_replace("_", " ", $field) . ".";
            }
        }

        // Validate estimated value
        $value = $property["estimated_value"];

        if (
            !preg_match('/^\d{1,10}(\.\d{1,2})?$/D', $value) ||
            (float)$value <= 0
        ) {
            $errors[] = "Enter a valid positive property value.";
        }

        if (empty($errors)) {

            // Both database changes must succeed together
            $pdo->beginTransaction();

            // Lock the draft and recheck borrower access
            $sql = "SELECT a.application_id
                    FROM mortgage_app.loanapplication AS a
                    JOIN mortgage_app.submits AS s
                        ON a.application_id = s.application_id
                    WHERE a.application_id = :application_id
                    AND s.borrower_id = :borrower_id
                    AND a.application_status = 'Draft'
                    FOR UPDATE OF a";

            $stmt = $pdo->prepare($sql);

            $stmt->execute([
                "application_id" => $applicationId,
                "borrower_id" => $borrowerId
            ]);

            if (!$stmt->fetchColumn()) {
                throw new RuntimeException(
                    "Draft is no longer available."
                );
            }

            // Create a new property record
            $sql = "INSERT INTO mortgage_app.property
                    (
                        street_address, city, state,
                        zip_code, property_type, estimated_value
                    )
                    VALUES
                    (
                        :street_address, :city, :state,
                        :zip_code, :property_type, :estimated_value
                    )
                    RETURNING property_id";

            $stmt = $pdo->prepare($sql);
            $stmt->execute($property);

            $propertyId = (int)$stmt->fetchColumn();

            // Link the property to the draft application
            $sql = "UPDATE mortgage_app.loanapplication
                    SET property_id = :property_id
                    WHERE application_id = :application_id
                    AND application_status = 'Draft'";

            $stmt = $pdo->prepare($sql);

            $stmt->execute([
                "property_id" => $propertyId,
                "application_id" => $applicationId
            ]);

            if ($stmt->rowCount() !== 1) {
                throw new RuntimeException(
                    "Unable to link property."
                );
            }

            // Save both changes
            $pdo->commit();

            // Return to the application review
            header(
                "Location: review_application.php?id=" .
                    $applicationId
            );
            exit;
        }
    }
} catch (Throwable $e) {

    // Undo changes if anything fails
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log($e->getMessage());
    $errors[] = "Unable to save property information.";
}
?>


<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Application Property | SailouMortgage</title>

    <link rel="stylesheet" href="../assets/css/style.css">
</head>

<body class="borrower-form-page">

    <main class="borrower-form-card">

        <h2>Property for Application #<?= (int)$applicationId ?></h2>

        <p>Enter information about the property for your mortgage application.</p>

        <!-- Display validation errors -->
        <?php foreach ($errors as $error): ?>

            <p class="borrower-error"><?= e($error) ?></p>

        <?php endforeach; ?>

        <!-- Property form -->
        <form method="post" class="borrower-form borrower-property-form">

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
                placeholder="Single Family, Condo, etc."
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

            <button type="submit" class="borrower-submit-btn">
                Save Property
            </button>

        </form>

        <!-- Page navigation -->
        <div class="borrower-page-actions">

            <a href="edit_application.php?id=<?= (int)$applicationId ?>">
                Back to Draft
            </a>

        </div>

    </main>

</body>

</html>