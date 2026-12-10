<?php

use PHPMailer\PHPMailer\PHPMailer;

// Load PHPMailer
require_once __DIR__ . "/../vendor/autoload.php";

// Send mortgage-related emails
function sendMortgageEmail($recipient, $subject, $message) {

    try {

        // Load private email configuration
        $config = require dirname(__DIR__, 3) .
                  "/private/mortgage-mail.php";

        $mail = new PHPMailer(true);

        // Configure SMTP
        $mail->isSMTP();

        $mail->Host = $config["host"];

        $mail->SMTPAuth = true;

        $mail->Username = $config["username"];

        $mail->Password = $config["password"];

        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;

        $mail->Port = $config["port"];

        $mail->Timeout = 15;

        $mail->CharSet = "UTF-8";

        // Set sender information
        $mail->setFrom(
            $config["username"],
            $config["sender_name"]
        );

        // Set recipient
        $mail->addAddress($recipient);

        // Email content
        $mail->isHTML(false);

        $mail->Subject = $subject;

        $mail->Body = $message;

        // Send email
        $mail->send();

        return true;

    } catch (Throwable $e) {

        error_log("Email error: " . $e->getMessage());

        return false;

    }
}