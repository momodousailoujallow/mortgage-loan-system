<?php
// Check whether the signed-in staff account still exists
if (
    session_status() === PHP_SESSION_ACTIVE &&
    isset($_SESSION["user_id"]) &&
    in_array($_SESSION["role"] ?? "", ["admin", "supervisor", "broker"], true)
) {

    $staffSessionStmt = $pdo->prepare(
        "SELECT broker_id FROM mortgage_app.broker
         WHERE broker_id = :staff_id AND role = :staff_role"
    );

    $staffSessionStmt->execute([
        "staff_id" => (int)$_SESSION["user_id"],
        "staff_role" => $_SESSION["role"]
    ]);

    if (!$staffSessionStmt->fetchColumn()) {
        $_SESSION = [];
        session_destroy();
        http_response_code(403);
        exit("Your staff account is no longer available. Please sign in again.");
    }

    $staffSessionStmt->closeCursor();
}
