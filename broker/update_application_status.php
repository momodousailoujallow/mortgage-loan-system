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

// Only accept POST requests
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

$currentStatus = $_POST["current_status"] ?? "";
$newStatus = $_POST["new_status"] ?? "";

// Define allowed status transitions
$transitions = [
    "Pending" => ["Under Review"],
    "Submitted" => ["Under Review"],
    "Under Review" => ["Approved", "Denied"]
];

// Validate the requested status change
if (
    !$applicationId ||
    $applicationId <= 0 ||
    !is_string($currentStatus) ||
    !is_string($newStatus) ||
    !isset($transitions[$currentStatus]) ||
    !in_array($newStatus, $transitions[$currentStatus], true)
) {
    http_response_code(400);
    exit("Invalid application status change.");
}

try {
    require __DIR__ . "/../includes/db.php";

    // Update only applications assigned to this broker
    $sql = "UPDATE mortgage_app.loanapplication

            SET application_status = :new_status

            WHERE application_id = :application_id
            AND broker_id = :broker_id
            AND application_status = :current_status";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        "new_status" => $newStatus,
        "application_id" => $applicationId,
        "broker_id" => $brokerId,
        "current_status" => $currentStatus
    ]);

    if ($stmt->rowCount() !== 1) {
        http_response_code(409);
        exit("Application unavailable or its status has changed.");
    }

    require_once __DIR__ . "/../includes/notification_helpers.php";

    // Notify borrowers about the application status change
    $emailSent = notifyApplicationBorrowers(
        $pdo,
        $applicationId,
        "Application Status Updated",

        "The status of your mortgage application #"
            . $applicationId . " has changed.\n\n"

            . "Please log in to your SailouMortgage account "
            . "to view the updated status and any required actions."
    );

    // Store the success message
    $_SESSION["application_status_message"] =
        "Application status updated successfully!";

    if ($emailSent) {

        $_SESSION["application_status_message"] .=
            " Email notification sent.";
    } else {

        $_SESSION["application_status_message"] .=
            " One or more email notifications could not be sent.";
    }

    // Return to the application details
    header("Location: view_application.php?id=" . $applicationId);
    exit;
} catch (PDOException $e) {
    error_log($e->getMessage());
    http_response_code(500);
    exit("Unable to update application status.");
}
