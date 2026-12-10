<?php
session_start();

// Allow brokers and supervisors only
if (
    !isset($_SESSION["user_id"]) ||
    !in_array(
        $_SESSION["role"] ?? "",
        ["broker", "supervisor"],
        true
    )
) {
    header("Location: ../login.php?role=broker");
    exit;
}

// Accept POST requests only
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    exit("Invalid request method.");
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

// Get the broker and application IDs
$brokerId = (int)$_SESSION["user_id"];

$applicationId = filter_input(
    INPUT_POST,
    "application_id",
    FILTER_VALIDATE_INT
);

// Validate the application ID
if (!$applicationId || $applicationId <= 0) {
    http_response_code(400);
    exit("Invalid application ID.");
}

try {

    // Connect to PostgreSQL
    require __DIR__ . "/../includes/db.php";

    // Close the application only when all requirements are met
    $sql = "UPDATE mortgage_app.loanapplication AS a

            SET application_status = 'Closed',
                actual_closing_date = CURRENT_DATE

            WHERE a.application_id = :application_id

            -- Only the assigned broker can close the application
            AND a.broker_id = :broker_id

            -- Application must already be approved
            AND a.application_status = 'Approved'

            -- Check for a selected loan quote
            AND EXISTS (
                SELECT 1
                FROM mortgage_app.applicationloanproduct AS q
                WHERE q.application_id = a.application_id
                AND q.is_selected = TRUE
            )

            -- Check that all requested documents are verified
            AND NOT EXISTS (
                SELECT 1
                FROM mortgage_app.applicationdocument AS d
                WHERE d.application_id = a.application_id
                AND d.status IS DISTINCT FROM 'Verified'
            )

            RETURNING a.application_id";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        "application_id" => $applicationId,
        "broker_id" => $brokerId
    ]);

    // Check whether the application was closed
    if (!$stmt->fetchColumn()) {
        http_response_code(409);
        exit(
            "Unable to close application. Check its status, "
            . "assigned broker, selected quote and documents."
        );
    }


    // Display a success message after closing
$_SESSION["application_status_message"] =
    "Application closed successfully!";

    // Return to the application page
    header("Location: view_application.php?id=" . $applicationId);
    exit;

} catch (PDOException $e) {

    error_log($e->getMessage());

    http_response_code(500);
    exit("Unable to close the application.");
}
?>