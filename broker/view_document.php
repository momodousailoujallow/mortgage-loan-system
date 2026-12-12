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

// Generate a security token
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$applicationId = filter_input(
    INPUT_GET,
    "id",
    FILTER_VALIDATE_INT
);

$documentNumber = filter_input(
    INPUT_GET,
    "document",
    FILTER_VALIDATE_INT
);

$mode = $_GET["mode"] ?? "preview";

// Validate the request
if (
    !$applicationId ||
    $applicationId <= 0 ||
    !$documentNumber ||
    $documentNumber <= 0 ||
    !in_array($mode, ["preview", "inline", "download"], true)
) {
    http_response_code(400);
    exit("Invalid document request.");
}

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

    // Retrieve the document and verify staff access
    $sql = "SELECT d.document_type,
               d.storage_key,
               d.status,
               a.broker_id,
               a.application_status

            FROM mortgage_app.applicationdocument AS d

            JOIN mortgage_app.loanapplication AS a
                ON d.application_id = a.application_id

            WHERE d.application_id = :application_id
            AND d.document_number = :document_number
            AND a.application_status <> 'Draft'";

    $params = [
        "application_id" => $applicationId,
        "document_number" => $documentNumber,
        "broker_id" => $brokerId
    ];

    if ($role === "supervisor") {
        $sql .= " AND (a.broker_id = :broker_id
                   OR a.supervisor_id = :supervisor_id)";

        $params["supervisor_id"] = $brokerId;
    } else {
        $sql .= " AND a.broker_id = :broker_id";
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    $document = $stmt->fetch();

    // Check whether a valid uploaded file exists
    if (
        !$document ||
        !$document["storage_key"] ||
        !preg_match(
            '/^[a-f0-9]{32}\.pdf$/D',
            $document["storage_key"]
        )
    ) {
        http_response_code(404);
        exit("Document unavailable or access denied.");
    }

    // Locate the file in private storage
    $storageDir = dirname(__DIR__, 3) .
        "/private/mortgage-documents";

    $filePath = $storageDir . "/" . $document["storage_key"];

    if (!is_file($filePath) || !is_readable($filePath)) {
        http_response_code(404);
        exit("Uploaded document file not found.");
    }

    // Prevent sensitive documents from being cached
    header("Cache-Control: private, no-store");
    header("X-Content-Type-Options: nosniff");
    header("X-Frame-Options: SAMEORIGIN");

    // Display or download the actual PDF
    if ($mode === "inline" || $mode === "download") {

        $fileName = "application-" . $applicationId .
            "-document-" . $documentNumber . ".pdf";

        $disposition = $mode === "download"
            ? "attachment"
            : "inline";

        session_write_close();

        header("Content-Type: application/pdf");

        header(
            'Content-Disposition: ' . $disposition .
                '; filename="' . $fileName . '"'
        );

        readfile($filePath);
        exit;
    }
} catch (PDOException $e) {
    error_log($e->getMessage());
    http_response_code(500);
    exit("Unable to retrieve document.");
}
?>


<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Document Preview | SailouMortgage</title>

    <link rel="stylesheet" href="../assets/css/style.css">
</head>

<body class="broker-table-page">

    <main class="broker-table-card">

        <h2>
            <?= e($document["document_type"]) ?> - Document Preview
        </h2>

        <!-- Document information -->
        <section class="broker-app-section">

            <p>
                <strong>Application:</strong>
                #<?= (int)$applicationId ?>
            </p>

            <p>
                <strong>Document Number:</strong>
                <?= (int)$documentNumber ?>
            </p>

            <p>
                <strong>Status:</strong>
                <?= e($document["status"]) ?>
            </p>

            <!-- Download the document -->
            <a class="broker-download-btn"
                href="view_document.php?id=<?= (int)$applicationId ?>&amp;document=<?= (int)$documentNumber ?>&amp;mode=download">

                Download PDF

            </a>

        </section>

        <!-- Display PDF inside the application -->
        <iframe
            src="view_document.php?id=<?= (int)$applicationId ?>&amp;document=<?= (int)$documentNumber ?>&amp;mode=inline"
            title="Application document preview"
            class="broker-document-preview">
        </iframe>

        <!-- Only the assigned broker can review documents -->
        <?php if (
            $document["status"] === "Received" &&
            (int)$document["broker_id"] === $brokerId &&
            in_array(
                $document["application_status"],
                ["Submitted", "Pending", "Under Review"],
                true
            )
        ): ?>

            <section class="broker-document-section">

                <h3>Review Document</h3>

                <p>Review the uploaded document and record your decision.</p>

                <form action="review_document.php"
                    method="post"
                    class="broker-form broker-review-form"
                    onsubmit="return confirm('Submit document review?');">

                    <!-- Security token -->
                    <input type="hidden"
                        name="csrf_token"
                        value="<?= e($_SESSION["csrf_token"]) ?>">

                    <!-- Document information -->
                    <input type="hidden"
                        name="application_id"
                        value="<?= (int)$applicationId ?>">

                    <input type="hidden"
                        name="document_number"
                        value="<?= (int)$documentNumber ?>">

                    <input type="hidden"
                        name="storage_key"
                        value="<?= e($document["storage_key"]) ?>">

                    <!-- Document decision -->
                    <label for="decision">Document Decision</label>

                    <select name="decision" id="decision" required>

                        <option value="">Select Decision</option>

                        <option value="Verified">Verify Document</option>

                        <option value="Rejected">Reject Document</option>

                    </select>

                    <!-- Review notes -->
                    <label for="notes">Review Notes</label>

                    <textarea name="notes"
                        id="notes"
                        rows="4"
                        maxlength="200"
                        placeholder="Provide a reason if rejecting the document"></textarea>

                    <button type="submit" class="broker-submit-btn">
                        Submit Review
                    </button>

                </form>

            </section>

        <?php endif; ?>

        <!-- Page navigation -->
        <div class="broker-table-actions">

            <a href="application_documents.php?id=<?= (int)$applicationId ?>">
                Back to Documents
            </a>

            <a href="view_application.php?id=<?= (int)$applicationId ?>">
                Back to Application
            </a>

        </div>

    </main>

</body>

</html>