<?php

// Send a workflow notification
function sendWorkflowEmail($email, $firstName, $subject, $message) {

    try {

        require_once __DIR__ . "/mailer.php";

        // Validate the recipient
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            error_log("Notification failed: Invalid recipient email.");
            return false;
        }

        // Prepare the email message
        $body = "Hello " . $firstName . ",\n\n"
            . $message . "\n\n"
            . "Best regards,\n"
            . "SailouMortgage";

        // Send the email
        $sent = sendMortgageEmail(
            $email,
            "SailouMortgage - " . $subject,
            $body
        );

        if (!$sent) {
            error_log("Email notification failed: " . $subject);
            return false;
        }

        return true;

    } catch (Throwable $e) {

        error_log($e->getMessage());
        return false;
    }
}

// Notify a broker assigned by a supervisor
function notifyAssignedBroker(
    $pdo,
    $brokerId,
    $supervisorId,
    $subject,
    $message
) {

    try {

        // Retrieve the assigned broker
        $sql = "SELECT first_name, email
                FROM mortgage_app.broker
                WHERE broker_id = :broker_id
                AND supervisor_id = :supervisor_id
                AND role = 'broker'";

        $stmt = $pdo->prepare($sql);

        $stmt->execute([
            "broker_id" => $brokerId,
            "supervisor_id" => $supervisorId
        ]);

        $broker = $stmt->fetch();

        if (!$broker) {
            return false;
        }

        return sendWorkflowEmail(
            $broker["email"],
            $broker["first_name"],
            $subject,
            $message
        );

    } catch (Throwable $e) {

        error_log($e->getMessage());
        return false;
    }
}

// Notify borrowers connected to an application
function notifyApplicationBorrowers(
    $pdo,
    $applicationId,
    $subject,
    $message
) {

    try {

        // Retrieve all borrowers for this application
        $sql = "SELECT DISTINCT
                    b.borrower_id,
                    b.first_name,
                    b.email

                FROM mortgage_app.borrower AS b

                JOIN mortgage_app.submits AS s
                    ON b.borrower_id = s.borrower_id

                WHERE s.application_id = :application_id";

        $stmt = $pdo->prepare($sql);

        $stmt->execute([
            "application_id" => $applicationId
        ]);

        $borrowers = $stmt->fetchAll();

        if (empty($borrowers)) {
            return false;
        }

        $allSent = true;

        // Notify each borrower
        foreach ($borrowers as $borrower) {

            $sent = sendWorkflowEmail(
                $borrower["email"],
                $borrower["first_name"],
                $subject,
                $message
            );

            if (!$sent) {
                $allSent = false;
            }
        }

        return $allSent;

    } catch (Throwable $e) {

        error_log($e->getMessage());
        return false;
    }
}