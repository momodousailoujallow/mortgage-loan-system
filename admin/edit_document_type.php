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

// Get the document type from the URL
$typeInput = $_GET["type"] ?? "";
$documentType = is_string($typeInput)
    ? trim($typeInput)
    : "";

if ($documentType === "" || mb_strlen($documentType) > 50) {
    http_response_code(400);
    exit("Invalid document type.");
}

// Generate a security token
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$errors = [];
$success = ($_GET["updated"] ?? "") === "1";

// Escape information before displaying it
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

    // Retrieve the selected document type
    $sql = "SELECT document_type, description
            FROM mortgage_app.document
            WHERE document_type = :document_type";

    $stmt = $pdo->prepare($sql);
    $stmt->execute(["document_type" => $documentType]);

    $document = $stmt->fetch();

    if (!$document) {
        http_response_code(404);
        exit("Document type not found.");
    }

    if ($_SERVER["REQUEST_METHOD"] === "POST") {

        // Validate the security token
        $token = $_POST["csrf_token"] ?? "";

        if (
            !is_string($token) ||
            !hash_equals($_SESSION["csrf_token"], $token)
        ) {
            $errors[] = "Invalid form submission.";
        }

        // Retrieve the updated description
        $input = $_POST["description"] ?? "";
        $description = is_string($input) ? trim($input) : "";

        $document["description"] = $description;

        // Validate the description
        if (
            $description === "" ||
            mb_strlen($description) > 255
        ) {
            $errors[] = "Description must contain 1 to 255 characters.";
        }

        if (empty($errors)) {

            // Update only the document description
            $sql = "UPDATE mortgage_app.document
                    SET description = :description
                    WHERE document_type = :document_type";

            $stmt = $pdo->prepare($sql);

            $stmt->execute([
                "description" => $description,
                "document_type" => $documentType
            ]);

            // Redirect to prevent duplicate submissions
            header(
                "Location: edit_document_type.php?type=" .
                    rawurlencode($documentType) .
                    "&updated=1"
            );
            exit;
        }
    }
} catch (PDOException $e) {
    error_log($e->getMessage());
    http_response_code(500);
    exit("Unable to load or update document type.");
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Edit Document Type | SailouMortgage</title>

    <link rel="stylesheet" href="../assets/css/style.css">
</head>

<body class="admin-form-page">

    <main class="admin-form-card">

        <h2>Edit Document Type</h2>

        <p>Update the description of an existing document type.</p>

        <!-- Display validation errors -->
        <?php foreach ($errors as $error): ?>

            <p class="admin-error"><?= e($error) ?></p>

        <?php endforeach; ?>

        <!-- Display success message -->
        <?php if ($success): ?>

            <p class="admin-success">
                Document description updated successfully!
            </p>

        <?php endif; ?>

        <!-- Edit document type form -->
        <form method="post" class="admin-form admin-document-form">

            <!-- Security token -->
            <input type="hidden"
                name="csrf_token"
                value="<?= e($_SESSION["csrf_token"]) ?>">

            <!-- Primary key cannot be edited -->
            <label for="document_type">Document Type</label>

            <input type="text"
                id="document_type"
                value="<?= e($document["document_type"]) ?>"
                readonly>

            <!-- Editable description -->
            <label for="description">Description</label>

            <input type="text"
                id="description"
                name="description"
                maxlength="255"
                value="<?= e($document["description"]) ?>"
                required>

            <button type="submit" class="admin-submit-btn">
                Save Changes
            </button>

        </form>

        <!-- Page navigation -->
        <a href="view_document_types.php" class="admin-back-btn">
            Back to Document Types
        </a>

    </main>

</body>

</html>