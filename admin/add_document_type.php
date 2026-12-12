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

$documentType = "";
$description = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // Retrieve the form information
    $typeInput = $_POST["document_type"] ?? "";
    $descriptionInput = $_POST["description"] ?? "";

    $documentType = is_string($typeInput)
        ? strtoupper(trim($typeInput))
        : "";

    $description = is_string($descriptionInput)
        ? trim($descriptionInput)
        : "";

    // Validate the security token
    $token = $_POST["csrf_token"] ?? "";

    if (
        !is_string($token) ||
        !hash_equals($_SESSION["csrf_token"], $token)
    ) {
        $errors[] = "Invalid form submission.";
    }

    // Validate document type
    if (
        $documentType === "" ||
        mb_strlen($documentType) > 50
    ) {
        $errors[] = "Document type must contain 1 to 50 characters.";
    }

    // Validate document description
    if (
        $description === "" ||
        mb_strlen($description) > 255
    ) {
        $errors[] = "Description must contain 1 to 255 characters.";
    }

    if (empty($errors)) {
        try {

            // Connect to PostgreSQL
            require __DIR__ . "/../includes/db.php";

            // Insert the new document type
            $sql = "INSERT INTO mortgage_app.document
                    (document_type, description)
                    VALUES
                    (:document_type, :description)";

            $stmt = $pdo->prepare($sql);

            $stmt->execute([
                "document_type" => $documentType,
                "description" => $description
            ]);

            $success = "Document type added successfully!";

            // Clear the form after saving
            $documentType = "";
            $description = "";
        } catch (PDOException $e) {

            // Document types must be unique
            if ($e->getCode() === "23505") {
                $errors[] = "This document type already exists.";
            } else {
                error_log($e->getMessage());
                $errors[] = "Unable to add document type.";
            }
        }
    }
}

// Escape values before displaying them
function e($value)
{
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        "UTF-8"
    );
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Add Document Type | SailouMortgage</title>

    <link rel="stylesheet" href="../assets/css/style.css">
</head>

<body class="admin-form-page">

    <main class="admin-form-card">

        <h2>Add Document Type</h2>

        <p>Register a document type required for mortgage applications.</p>

        <!-- Display validation errors -->
        <?php foreach ($errors as $error): ?>

            <p class="admin-error"><?= e($error) ?></p>

        <?php endforeach; ?>

        <!-- Display success message -->
        <?php if ($success): ?>

            <p class="admin-success"><?= e($success) ?></p>

        <?php endif; ?>

        <!-- Document type form -->
        <form method="post" class="admin-form admin-document-form">

            <!-- Security token -->
            <input type="hidden"
                name="csrf_token"
                value="<?= e($_SESSION["csrf_token"]) ?>">

            <!-- Document type -->
            <label for="document_type">Document Type</label>

            <input type="text"
                id="document_type"
                name="document_type"
                maxlength="50"
                placeholder="W2, ID, BANK"
                value="<?= e($documentType) ?>"
                required>

            <!-- Document description -->
            <label for="description">Description</label>

            <input type="text"
                id="description"
                name="description"
                maxlength="255"
                placeholder="Description of the required document"
                value="<?= e($description) ?>"
                required>

            <button type="submit" class="admin-submit-btn">
                Add Document Type
            </button>

        </form>

        <!-- Page navigation -->
        <p>
            <a href="view_document_types.php" class="admin-back-btn">
                View Document Types
            </a>
        </p>

        <a href="dashboard.php" class="admin-back-btn">
            Back to Dashboard
        </a>

    </main>

</body>

</html>