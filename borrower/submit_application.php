<?php

session_start();

// Allow logged-in borrowers only
if (
    !isset($_SESSION["user_id"]) ||
    ($_SESSION["role"] ?? "") !== "borrower"
) {
    header("Location: ../login.php?role=borrower");
    exit;
}

// Only accept POST requests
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
    exit("Invalid form submission.");
}

// Get the application and borrower IDs
$applicationId = filter_input(
    INPUT_POST,
    "application_id",
    FILTER_VALIDATE_INT
);

$borrowerId = (int)$_SESSION["user_id"];

if (!$applicationId || $applicationId <= 0) {
    exit("Invalid application ID.");
}

require __DIR__ . "/../includes/db.php";

try {

    // Start a database transaction
    $pdo->beginTransaction();

    // Prevent simultaneous submissions from affecting workload selection
    $pdo->exec(
        "LOCK TABLE mortgage_app.loanapplication
         IN SHARE ROW EXCLUSIVE MODE"
    );

    // Check ownership and confirm the application is a draft
    $sql = "SELECT a.application_id,
                   a.property_id,
                   a.requested_loan_amount,
                   a.expected_closing_date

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

    $application = $stmt->fetch();

    if (!$application) {
        $pdo->rollBack();
        http_response_code(404);
        exit("Draft application not found.");
    }

    // Check that required information has been entered
    if (
        empty($application["property_id"]) ||
        empty($application["requested_loan_amount"]) ||
        empty($application["expected_closing_date"])
    ) {
        $pdo->rollBack();
        exit("Complete all required information before submitting.");
    }

    // Find the supervisor with the fewest active applications
    $sql = "SELECT b.broker_id,
                   COUNT(a.application_id) AS total_applications

            FROM mortgage_app.broker AS b

            LEFT JOIN mortgage_app.loanapplication AS a
                ON b.broker_id = a.supervisor_id
                AND a.application_status IN (
                    'Pending',
                    'Submitted',
                    'Under Review',
                    'Approved'
                )

            WHERE b.role = 'supervisor'

            GROUP BY b.broker_id

            ORDER BY total_applications ASC,
                     b.broker_id ASC

            LIMIT 1";

    $stmt = $pdo->query($sql);
    $supervisor = $stmt->fetch();

    // Ensure a supervisor is available
    if (!$supervisor) {
        $pdo->rollBack();
        exit("No supervisor is currently available. Please try again later.");
    }

    $supervisorId = $supervisor["broker_id"];

    // Submit the application and assign the supervisor
    $sql = "UPDATE mortgage_app.loanapplication

            SET application_status = 'Submitted',
                supervisor_id = :supervisor_id,
                broker_id = :broker_id

            WHERE application_id = :application_id
            AND application_status = 'Draft'";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        "supervisor_id" => $supervisorId,
        "broker_id" => $supervisorId,
        "application_id" => $applicationId
    ]);

    // Confirm that the application was updated
    if ($stmt->rowCount() !== 1) {
        $pdo->rollBack();
        exit("Unable to submit the application.");
    }

    // Save all database changes
    $pdo->commit();
    // Send application submission notifications
try {

    require_once __DIR__ . "/../includes/mailer.php";

    // Retrieve borrower information
    $stmt = $pdo->prepare(
        "SELECT first_name, email
         FROM mortgage_app.borrower
         WHERE borrower_id = :borrower_id"
    );

    $stmt->execute([
        "borrower_id" => $borrowerId
    ]);

    $borrower = $stmt->fetch();

    // Retrieve assigned supervisor information
    $stmt = $pdo->prepare(
        "SELECT first_name, email
         FROM mortgage_app.broker
         WHERE broker_id = :supervisor_id
         AND role = 'supervisor'"
    );

    $stmt->execute([
        "supervisor_id" => $supervisorId
    ]);

    $supervisor = $stmt->fetch();

    // Notify the borrower
    if ($borrower) {

        $subject = "SailouMortgage - Application Submitted";

        $message = "Hello " . $borrower["first_name"] . ",\n\n"
            . "Your mortgage application #"
            . $applicationId
            . " has been submitted successfully.\n\n"
            . "Our mortgage team will review your application "
            . "and contact you if additional information is needed.\n\n"
            . "You can track your application through your dashboard.\n\n"
            . "Best regards,\n"
            . "SailouMortgage";

        sendMortgageEmail(
            $borrower["email"],
            $subject,
            $message
        );
    }

    // Notify the assigned supervisor
    if ($supervisor) {

        $subject = "SailouMortgage - New Application Assigned";

        $message = "Hello " . $supervisor["first_name"] . ",\n\n"
            . "A new mortgage application #"
            . $applicationId
            . " has been assigned to you.\n\n"
            . "Please log in to your supervisor dashboard "
            . "to review the application and assign it to a broker.\n\n"
            . "Best regards,\n"
            . "SailouMortgage";

        sendMortgageEmail(
            $supervisor["email"],
            $subject,
            $message
        );
    }

} catch (Throwable $emailError) {

    // Log email errors without cancelling the application
    error_log($emailError->getMessage());
}

// Store a temporary success message
$_SESSION["success_message"] = "Application #$applicationId submitted successfully!";

// Redirect the borrower
header("Location: my_applications.php");
exit;

} catch (PDOException $e) {

    // Cancel changes if something fails
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log($e->getMessage());

    http_response_code(500);
    exit("Unable to submit application. Please try again.");
}
?>