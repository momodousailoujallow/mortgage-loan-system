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

    // Check staff access to the application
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

    // Only assigned staff can request documents
    $canRequest =
        (int)$application["broker_id"] === $brokerId &&
        in_array(
            $application["application_status"],
            ["Submitted", "Pending", "Under Review"],
            true
        );

    // Retrieve available document types
    $stmt = $pdo->query(
        "SELECT document_type, description
         FROM mortgage_app.document
         ORDER BY document_type"
    );

    $documentTypes = $stmt->fetchAll();

    // Retrieve borrowers participating in the application
    $stmt = $pdo->prepare(
        "SELECT b.borrower_id,
                b.first_name,
                b.last_name,
                b.email,

                CASE WHEN s.is_primary
                    THEN 'Primary Borrower'
                    ELSE 'Co-Borrower'
                END AS borrower_role

         FROM mortgage_app.borrower AS b

         JOIN mortgage_app.submits AS s
             ON b.borrower_id = s.borrower_id

         WHERE s.application_id = :application_id

         ORDER BY s.is_primary DESC, b.first_name"
    );

    $stmt->execute([
        "application_id" => $applicationId
    ]);

    $applicationBorrowers = $stmt->fetchAll();

    // Process a document request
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

        // Retrieve the selected document type
        $documentType = $_POST["document_type"] ?? "";

        // Retrieve the selected borrower
        $documentBorrowerId = filter_input(
            INPUT_POST,
            "borrower_id",
            FILTER_VALIDATE_INT
        );

        $selectedBorrower = null;

        // Ensure the selected borrower belongs to the application
        foreach ($applicationBorrowers as $borrower) {

            if ((int)$borrower["borrower_id"] === $documentBorrowerId) {

                $selectedBorrower = $borrower;
                break;
            }
        }

        if (!$selectedBorrower) {

            $pdo->rollBack();

            http_response_code(400);
            exit("Select a valid borrower for this application.");
        }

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

            // Generate the next document number
            $sql = "SELECT COALESCE(MAX(document_number), 0) + 1

                    FROM mortgage_app.applicationdocument

                    WHERE application_id = :application_id";

            $stmt = $pdo->prepare($sql);

            $stmt->execute([
                "application_id" => $applicationId
            ]);

            $documentNumber = $stmt->fetchColumn();

            // Request a document from the selected borrower
            $sql = "INSERT INTO mortgage_app.applicationdocument
                    (
                        application_id,
                        document_number,
                        document_type,
                        borrower_id,
                        status
                    )

                    VALUES
                    (
                        :application_id,
                        :document_number,
                        :document_type,
                        :borrower_id,
                        'Requested'
                    )";

            $stmt = $pdo->prepare($sql);

            $stmt->execute([
                "application_id" => $applicationId,
                "document_number" => $documentNumber,
                "document_type" => $documentType,
                "borrower_id" => $documentBorrowerId
            ]);

            // Save the document request
            $pdo->commit();

            // Notify only the selected borrower
            $emailSent = false;

            try {

                require_once __DIR__ . "/../includes/mailer.php";

                $subject = "SailouMortgage - Document Required";

                $message = "Hello "
                    . $selectedBorrower["first_name"] . ",\n\n"

                    . "Your mortgage broker has requested the following "
                    . "document for application #" . $applicationId . ":\n\n"

                    . $documentType . "\n\n"

                    . "Please log in to your SailouMortgage account "
                    . "to upload the required document.\n\n"

                    . "Best regards,\n"
                    . "SailouMortgage";

                $emailSent = sendMortgageEmail(
                    $selectedBorrower["email"],
                    $subject,
                    $message
                );
            } catch (Throwable $emailError) {

                error_log($emailError->getMessage());
            }

            // Store the success message
            $_SESSION["document_success"] =
                "Document requested successfully!";

            if ($emailSent) {

                $_SESSION["document_success"] .=
                    " Email notification sent.";
            } else {

                $_SESSION["document_success"] .=
                    " Email notification could not be sent.";
            }

            header(
                "Location: application_documents.php?id=" .
                    $applicationId
            );

            exit;
        }
    }

    // Retrieve documents and their owners
    $sql = "SELECT d.document_number,
                   d.document_type,
                   d.status,
                   d.upload_date,
                   d.notes,
                   d.storage_key,
                   b.first_name,
                   b.last_name

            FROM mortgage_app.applicationdocument AS d

            JOIN mortgage_app.borrower AS b
                ON d.borrower_id = b.borrower_id

            WHERE d.application_id = :application_id

            ORDER BY d.document_number";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        "application_id" => $applicationId
    ]);

    $documents = $stmt->fetchAll();
} catch (PDOException $e) {

    if (isset($pdo) && $pdo->inTransaction()) {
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

    <meta name="viewport"
        content="width=device-width, initial-scale=1.0">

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

                <p>Select a borrower and the required document.</p>

                <form method="post"
                    class="broker-form broker-document-form">

                    <input type="hidden"
                        name="csrf_token"
                        value="<?= e($_SESSION["csrf_token"]) ?>">

                    <!-- Select the borrower -->
                    <label for="borrower_id">
                        Request Document From
                    </label>

                    <select id="borrower_id"
                        name="borrower_id"
                        required>

                        <option value="">Select Borrower</option>

                        <?php foreach ($applicationBorrowers as $borrower): ?>

                            <option value="<?= (int)$borrower["borrower_id"] ?>">

                                <?= e(
                                    $borrower["first_name"] . " " .
                                        $borrower["last_name"]
                                ) ?>

                                - <?= e($borrower["borrower_role"]) ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                    <!-- Select document type -->
                    <label for="document_type">
                        Document Type
                    </label>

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

            <div class="broker-table-wrapper">

                <table class="broker-table broker-document-table">

                    <tr>
                        <th>Document Number</th>
                        <th>Document Type</th>
                        <th>Borrower</th>
                        <th>Status</th>
                        <th>Upload Date</th>
                        <th>Notes</th>
                        <th>Action</th>
                    </tr>

                    <?php foreach ($documents as $document): ?>

                        <tr>

                            <td><?= e($document["document_number"]) ?></td>

                            <td><?= e($document["document_type"]) ?></td>

                            <td>
                                <?= e(
                                    $document["first_name"] . " " .
                                        $document["last_name"]
                                ) ?>
                            </td>

                            <td><?= e($document["status"]) ?></td>

                            <td>
                                <?= e($document["upload_date"] ?? "Not uploaded") ?>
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