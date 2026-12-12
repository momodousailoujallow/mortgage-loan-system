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

$borrowerId = (int)$_SESSION["user_id"];

$applicationId = filter_input(
    INPUT_GET,
    "id",
    FILTER_VALIDATE_INT
);

if (!$applicationId || $applicationId <= 0) {
    exit("Invalid application ID.");
}

// Generate a security token
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

// Private document storage location
$storageDir = dirname(__DIR__, 3) . "/private/mortgage-documents";

$newPath = null;

// Escape displayed information
function e($value)
{
    return htmlspecialchars(
        (string)($value ?? ""),
        ENT_QUOTES,
        "UTF-8"
    );
}

try {
    require __DIR__ . "/../includes/db.php";

    $isPost = $_SERVER["REQUEST_METHOD"] === "POST";

    if ($isPost) {
        $pdo->beginTransaction();
    }

    // Verify that the borrower belongs to the application
    $sql = "SELECT a.application_id,
                   a.application_status

            FROM mortgage_app.loanapplication AS a

            WHERE a.application_id = :application_id
            AND a.application_status <> 'Draft'

            AND EXISTS (
                SELECT 1
                FROM mortgage_app.submits AS s
                WHERE s.application_id = a.application_id
                AND s.borrower_id = :borrower_id
            )";

    if ($isPost) {
        $sql .= " FOR UPDATE OF a";
    }

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        "application_id" => $applicationId,
        "borrower_id" => $borrowerId
    ]);

    $application = $stmt->fetch();

    if (!$application) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        http_response_code(404);
        exit("Application not found or access denied.");
    }

    // Determine whether documents can be uploaded
    $canUpload = in_array(
        $application["application_status"],
        ["Submitted", "Pending", "Under Review"],
        true
    );

    // Process document upload
    if ($isPost) {

        $token = $_POST["csrf_token"] ?? "";

        if (
            !$canUpload ||
            !is_string($token) ||
            !hash_equals($_SESSION["csrf_token"], $token)
        ) {
            $pdo->rollBack();
            http_response_code(403);
            exit("Invalid upload request.");
        }

        $documentNumber = filter_input(
            INPUT_POST,
            "document_number",
            FILTER_VALIDATE_INT
        );

        $file = $_FILES["document"] ?? null;

        // Validate the uploaded file
        if (
            !$documentNumber ||
            $documentNumber <= 0 ||
            !$file ||
            $file["error"] !== UPLOAD_ERR_OK ||
            !is_string($file["tmp_name"]) ||
            !is_uploaded_file($file["tmp_name"])
        ) {
            $pdo->rollBack();
            exit("Please select a valid PDF document.");
        }

        // Maximum file size: 5 MB
        $fileSize = filesize($file["tmp_name"]);

        if ($fileSize === false || $fileSize > 5 * 1024 * 1024) {
            $pdo->rollBack();
            exit("File exceeds the maximum size of 5 MB.");
        }

        // Check the actual file type
        $finfo = new finfo(FILEINFO_MIME_TYPE);

        if ($finfo->file($file["tmp_name"]) !== "application/pdf") {
            $pdo->rollBack();
            exit("Only PDF documents are allowed.");
        }

        // Ensure the document belongs to the current borrower
        $sql = "SELECT storage_key
                FROM mortgage_app.applicationdocument

                WHERE application_id = :application_id
                AND document_number = :document_number
                AND borrower_id = :borrower_id
                AND status IN ('Requested', 'Rejected')

                FOR UPDATE";

        $stmt = $pdo->prepare($sql);

        $stmt->execute([
            "application_id" => $applicationId,
            "document_number" => $documentNumber,
            "borrower_id" => $borrowerId
        ]);

        $document = $stmt->fetch();

        if (!$document) {
            $pdo->rollBack();
            exit("Document is unavailable for upload.");
        }

        $oldKey = $document["storage_key"];

        // Generate a random filename
        $storageKey = bin2hex(random_bytes(16)) . ".pdf";

        $destination = $storageDir . "/" . $storageKey;

        // Move the PDF into private storage
        if (!move_uploaded_file($file["tmp_name"], $destination)) {
            $pdo->rollBack();
            exit("Unable to save the document.");
        }

        $newPath = $destination;

        // Update only the current borrower's document
        $sql = "UPDATE mortgage_app.applicationdocument

                SET storage_key = :storage_key,
                    status = 'Received',
                    upload_date = CURRENT_DATE

                WHERE application_id = :application_id
                AND document_number = :document_number
                AND borrower_id = :borrower_id";

        $stmt = $pdo->prepare($sql);

        $stmt->execute([
            "storage_key" => $storageKey,
            "application_id" => $applicationId,
            "document_number" => $documentNumber,
            "borrower_id" => $borrowerId
        ]);

        $pdo->commit();

        // Remove the previous file after successful replacement
        if (
            $oldKey &&
            preg_match('/^[a-f0-9]{32}\.pdf$/D', $oldKey) &&
            is_file($storageDir . "/" . $oldKey)
        ) {
            unlink($storageDir . "/" . $oldKey);
        }

        $_SESSION["upload_success"] =
            "Document uploaded successfully!";

        header(
            "Location: application_documents.php?id=" .
                $applicationId
        );

        exit;
    }

    // Retrieve only this borrower's requested documents
    $sql = "SELECT document_number,
                   document_type,
                   status,
                   upload_date,
                   notes

            FROM mortgage_app.applicationdocument

            WHERE application_id = :application_id
            AND borrower_id = :borrower_id

            ORDER BY document_number";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        "application_id" => $applicationId,
        "borrower_id" => $borrowerId
    ]);

    $documents = $stmt->fetchAll();
} catch (Throwable $e) {

    if (isset($pdo) && $pdo->inTransaction()) {

        $pdo->rollBack();

        // Remove the uploaded file if the database update failed
        if ($newPath && is_file($newPath)) {
            unlink($newPath);
        }
    }

    error_log($e->getMessage());

    http_response_code(500);
    exit("Unable to process documents.");
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>My Documents | SailouMortgage</title>

    <link rel="stylesheet" href="../assets/css/style.css">
</head>

<body class="borrower-table-page">

    <main class="borrower-table-card">

        <h2>Documents for Application #<?= (int)$applicationId ?></h2>

        <p>Upload documents requested by your mortgage broker.</p>

        <!-- Display upload confirmation -->
        <?php if (isset($_SESSION["upload_success"])): ?>

            <p class="borrower-success">
                <?= e($_SESSION["upload_success"]) ?>
            </p>

            <?php unset($_SESSION["upload_success"]); ?>

        <?php endif; ?>

        <?php if (empty($documents)): ?>

            <p>No documents have been requested from you yet.</p>

        <?php else: ?>

            <div class="borrower-table-wrapper">

                <table class="borrower-table borrower-document-table">

                    <tr>
                        <th>Document Number</th>
                        <th>Document Type</th>
                        <th>Status</th>
                        <th>Upload Date</th>
                        <th>Broker Notes</th>
                        <th>Action</th>
                    </tr>

                    <?php foreach ($documents as $document): ?>

                        <tr>

                            <td><?= e($document["document_number"]) ?></td>

                            <td><?= e($document["document_type"]) ?></td>

                            <td><?= e($document["status"]) ?></td>

                            <td>
                                <?= e($document["upload_date"] ?? "Not uploaded") ?>
                            </td>

                            <td><?= e($document["notes"] ?? "") ?></td>

                            <td>

                                <?php if (
                                    $canUpload &&
                                    in_array(
                                        $document["status"],
                                        ["Requested", "Rejected"],
                                        true
                                    )
                                ): ?>

                                    <!-- Document upload form -->
                                    <form method="post"
                                        enctype="multipart/form-data"
                                        class="borrower-form borrower-upload-form">

                                        <input type="hidden"
                                            name="csrf_token"
                                            value="<?= e($_SESSION["csrf_token"]) ?>">

                                        <input type="hidden"
                                            name="document_number"
                                            value="<?= (int)$document["document_number"] ?>">

                                        <input type="file"
                                            name="document"
                                            accept="application/pdf"
                                            aria-label="Select PDF document"
                                            required>

                                        <button type="submit"
                                            class="borrower-submit-btn">

                                            Upload PDF

                                        </button>

                                    </form>

                                <?php else: ?>

                                    <?= e($document["status"]) ?>

                                <?php endif; ?>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                </table>

            </div>

        <?php endif; ?>

        <!-- Page navigation -->
        <div class="borrower-page-actions">

            <a href="my_applications.php">Back to My Applications</a>

            <a href="dashboard.php">Back to Dashboard</a>

        </div>

    </main>

</body>

</html>