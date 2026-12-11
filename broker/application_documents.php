<?php
session_start();

// Allow brokers and supervisors only
if (
    !isset($_SESSION["user_id"]) ||
    !in_array($_SESSION["role"] ?? "", ["broker", "supervisor"], true)
) {
    header("Location: ../login.php?role=broker");
    exit;
}

$brokerId = (int)$_SESSION["user_id"];
$role = $_SESSION["role"];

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

$error = "";

// Safely display information
function e($value) {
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

    // Check that the staff member has access to this application
    $sql = "SELECT application_id,
                   broker_id,
                   supervisor_id,
                   application_status

            FROM mortgage_app.loanapplication

            WHERE application_id = :application_id
            AND application_status <> 'Draft'";

    if ($isPost) {
        $sql .= " FOR UPDATE";
    }

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        "application_id" => $applicationId
    ]);

    $application = $stmt->fetch();

    if (
        !$application ||
        (
            (int)$application["broker_id"] !== $brokerId &&
            !(
                $role === "supervisor" &&
                (int)$application["supervisor_id"] === $brokerId
            )
        )
    ) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        http_response_code(404);
        exit("Application not found or access denied.");
    }

    // Only the assigned broker can request documents
    $canRequest =
        (int)$application["broker_id"] === $brokerId &&
        in_array(
            $application["application_status"],
            ["Submitted", "Pending", "Under Review"],
            true
        );

    // Retrieve document types created by the administrator
    $stmt = $pdo->query(
        "SELECT document_type, description
         FROM mortgage_app.document
         ORDER BY document_type"
    );

    $documentTypes = $stmt->fetchAll();

    // Process a new document request
    if ($isPost) {

        $token = $_POST["csrf_token"] ?? "";

        if (
            !$canRequest ||
            !is_string($token) ||
            !hash_equals($_SESSION["csrf_token"], $token)
        ) {
            $pdo->rollBack();
            http_response_code(403);
            exit("Access denied or invalid request.");
        }

        $documentType = $_POST["document_type"] ?? "";

        $availableTypes = array_column(
            $documentTypes,
            "document_type"
        );

        if (
            !is_string($documentType) ||
            !in_array($documentType, $availableTypes, true)
        ) {
            $error = "Select a valid document type.";

            $pdo->rollBack();

        } else {

            // Generate the next document number for this application
            $sql = "SELECT COALESCE(MAX(document_number), 0) + 1

                    FROM mortgage_app.applicationdocument

                    WHERE application_id = :application_id";

            $stmt = $pdo->prepare($sql);

            $stmt->execute([
                "application_id" => $applicationId
            ]);

            $documentNumber = $stmt->fetchColumn();

            // Create the document request
            $sql = "INSERT INTO mortgage_app.applicationdocument
                    (
                        application_id,
                        document_number,
                        document_type,
                        status
                    )
                    VALUES
                    (
                        :application_id,
                        :document_number,
                        :document_type,
                        'Requested'
                    )";

            $stmt = $pdo->prepare($sql);

            $stmt->execute([
                "application_id" => $applicationId,
                "document_number" => $documentNumber,
                "document_type" => $documentType
            ]);

            $pdo->commit();

require_once __DIR__ . "/../includes/notification_helpers.php";

// Notify the borrowers about the requested document
$emailSent = notifyApplicationBorrowers(
    $pdo,
    $applicationId,
    "Document Required",

    "Your mortgage broker has requested a document "
    . "for application #" . $applicationId . ".\n\n"

    . "Please log in to your SailouMortgage account "
    . "to view the requested document and upload it."
);

// Store the success message
$_SESSION["document_success"] =
    "Document requested successfully!";

if ($emailSent) {

    $_SESSION["document_success"] .=
        " Email notification sent.";

} else {

    $_SESSION["document_success"] .=
        " One or more email notifications could not be sent.";
}

            header(
                "Location: application_documents.php?id=" .
                $applicationId
            );

            exit;
        }
    }

    // Retrieve documents belonging to this application
    $sql = "SELECT document_number,
                   document_type,
                   status,
                   upload_date,
                   notes,
                   storage_key

            FROM mortgage_app.applicationdocument

            WHERE application_id = :application_id

            ORDER BY document_number";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        "application_id" => $applicationId
    ]);

    $documents = $stmt->fetchAll();

} catch (PDOException $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log($e->getMessage());

    http_response_code(500);
    exit("Unable to manage application documents.");
}
?>


<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Application Documents | SailouMortgage</title>

    <link rel="stylesheet" href="../assets/css/style.css">
</head>

<body class="broker-table-page">

<main class="broker-table-card">

    <h2>Documents for Application #<?= (int)$applicationId ?></h2>

    <p>Request, view and manage mortgage application documents.</p>

    <!-- Display success message -->
    <?php if (isset($_SESSION["document_success"])): ?>

        <p class="broker-success">
            <?= e($_SESSION["document_success"]) ?>
        </p>

        <?php unset($_SESSION["document_success"]); ?>

    <?php endif; ?>

    <!-- Display errors -->
    <?php if ($error): ?>

        <p class="broker-error"><?= e($error) ?></p>

    <?php endif; ?>

    <!-- Request a document -->
    <?php if ($canRequest): ?>

        <section class="broker-document-section">

            <h3>Request a Document</h3>

            <p>Select a document required from the borrower.</p>

            <form method="post" class="broker-form broker-document-form">

                <!-- Security token -->
                <input type="hidden"
                       name="csrf_token"
                       value="<?= e($_SESSION["csrf_token"]) ?>">

                <label for="document_type">Document Type</label>

                <select name="document_type"
                        id="document_type"
                        required>

                    <option value="">Select Document Type</option>

                    <?php foreach ($documentTypes as $type): ?>

                        <option value="<?= e($type["document_type"]) ?>">

                            <?= e($type["document_type"]) ?>

                        </option>

                    <?php endforeach; ?>

                </select>

                <button type="submit" class="broker-submit-btn">
                    Request Document
                </button>

            </form>

        </section>

    <?php endif; ?>

    <h3>Application Documents</h3>

    <?php if (empty($documents)): ?>

        <p>No documents have been requested yet.</p>

    <?php else: ?>

        <!-- Display application documents -->
        <div class="broker-table-wrapper">

            <table class="broker-table broker-document-table">

                <tr>
                    <th>Document Number</th>
                    <th>Document Type</th>
                    <th>Status</th>
                    <th>Upload Date</th>
                    <th>Notes</th>
                    <th>Action</th>
                </tr>

                <?php foreach ($documents as $document): ?>

                    <tr>

                        <td><?= e($document["document_number"]) ?></td>

                        <td><?= e($document["document_type"]) ?></td>

                        <td><?= e($document["status"]) ?></td>

                        <td>
                            <?= e(
                                $document["upload_date"] ?? "Not uploaded"
                            ) ?>
                        </td>

                        <td><?= e($document["notes"] ?? "") ?></td>

                        <td>

                            <?php if (!empty($document["storage_key"])): ?>

                                <div class="broker-document-actions">

                                    <a href="view_document.php?id=<?= (int)$applicationId ?>&amp;document=<?= (int)$document["document_number"] ?>">
                                        View
                                    </a>

                                    <a href="view_document.php?id=<?= (int)$applicationId ?>&amp;document=<?= (int)$document["document_number"] ?>&amp;mode=download">
                                        Download
                                    </a>

                                </div>

                            <?php else: ?>

                                Awaiting Upload

                            <?php endif; ?>

                        </td>

                    </tr>

                <?php endforeach; ?>

            </table>

        </div>

    <?php endif; ?>

    <!-- Page navigation -->
    <div class="broker-table-actions">

        <a href="view_application.php?id=<?= (int)$applicationId ?>">
            Back to Application
        </a>

        <a href="dashboard.php">
            Back to Dashboard
        </a>

    </div>

</main>

</body>
</html>