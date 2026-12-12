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

// Accept POST requests only
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    exit("Invalid request.");
}

// Validate the security token
$token = $_POST["csrf_token"] ?? "";

if (
    empty($_SESSION["csrf_token"]) ||
    !is_string($token) ||
    !hash_equals($_SESSION["csrf_token"], $token)
) {
    http_response_code(403);
    exit("Invalid security token.");
}

$brokerId = (int)$_SESSION["user_id"];

$applicationId = filter_input(
    INPUT_POST,
    "application_id",
    FILTER_VALIDATE_INT
);

$documentNumber = filter_input(
    INPUT_POST,
    "document_number",
    FILTER_VALIDATE_INT
);

$decision = $_POST["decision"] ?? "";
$notes = $_POST["notes"] ?? "";
$storageKey = $_POST["storage_key"] ?? "";

// Validate the submitted information
if (
    !$applicationId ||
    $applicationId <= 0 ||
    !$documentNumber ||
    $documentNumber <= 0 ||
    !in_array($decision, ["Verified", "Rejected"], true) ||
    !is_string($notes) ||
    !is_string($storageKey)
) {
    http_response_code(400);
    exit("Invalid document review.");
}

$notes = trim($notes);

// Require a reason when rejecting a document
if ($decision === "Rejected" && $notes === "") {
    exit("Please provide a reason for rejecting the document.");
}

if (mb_strlen($notes) > 200) {
    exit("Notes must not exceed 200 characters.");
}

try {
    require __DIR__ . "/../includes/db.php";

    $pdo->beginTransaction();

    // Verify that this application is assigned to the broker
    $sql = "SELECT application_id
            FROM mortgage_app.loanapplication

            WHERE application_id = :application_id
            AND broker_id = :broker_id
            AND application_status IN (
                'Submitted', 'Pending', 'Under Review'
            )

            FOR UPDATE";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        "application_id" => $applicationId,
        "broker_id" => $brokerId
    ]);

    if (!$stmt->fetch()) {
        $pdo->rollBack();
        http_response_code(403);
        exit("You cannot review this document.");
    }

    // Update only the received document that was reviewed
    $sql = "UPDATE mortgage_app.applicationdocument

            SET status = :decision,
                notes = :notes

            WHERE application_id = :application_id
            AND document_number = :document_number
            AND storage_key = :storage_key
            AND status = 'Received'";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        "decision" => $decision,
        "notes" => $notes,
        "application_id" => $applicationId,
        "document_number" => $documentNumber,
        "storage_key" => $storageKey
    ]);

    if ($stmt->rowCount() !== 1) {
        $pdo->rollBack();
        exit("Document unavailable or already reviewed.");
    }

    $pdo->commit();

    // Store the review result
    $_SESSION["document_success"] =
        "Document marked as " . $decision . " successfully!";

    // Notify borrowers when a document is rejected
    if ($decision === "Rejected") {

        require_once __DIR__ . "/../includes/notification_helpers.php";

        $emailSent = notifyApplicationBorrowers(
            $pdo,
            $applicationId,
            "Document Requires Attention",

            "A document submitted for mortgage application #"
                . $applicationId . " requires your attention.\n\n"

                . "Please log in to your account to review "
                . "the broker's notes and upload a replacement document."
        );

        if ($emailSent) {

            $_SESSION["document_success"] .=
                " Email notification sent.";
        } else {

            $_SESSION["document_success"] .=
                " One or more email notifications could not be sent.";
        }
    }

    header(
        "Location: application_documents.php?id=" .
            $applicationId
    );

    exit;
} catch (PDOException $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log($e->getMessage());

    http_response_code(500);
    exit("Unable to review document.");
}
