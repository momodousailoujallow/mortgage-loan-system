<?php

// Get the logged-in user's information
$userId = (int)$_SESSION["user_id"];
$userRole = $_SESSION["role"];

$dashboardStats = [];
$statsError = "";

// Queries depend on the user's role
$queries = [];

if ($userRole === "supervisor") {

    $queries = [

        "Supervised Brokers" =>
            "SELECT COUNT(*)
             FROM mortgage_app.broker
             WHERE supervisor_id = :id
             AND role = 'broker'",

        "Total Supervised Applications" =>
            "SELECT COUNT(*)
             FROM mortgage_app.loanapplication
             WHERE supervisor_id = :id
             AND application_status <> 'Draft'",

        "Active Applications" =>
            "SELECT COUNT(*)
             FROM mortgage_app.loanapplication
             WHERE supervisor_id = :id
             AND application_status IN
             ('Submitted', 'Pending', 'Under Review', 'Approved')",

        "Outstanding Team Tasks" =>
            "SELECT COUNT(*)
             FROM mortgage_app.task AS t
             JOIN mortgage_app.loanapplication AS a
                 ON t.application_id = a.application_id
             JOIN mortgage_app.broker AS b
                 ON t.assigned_broker_id = b.broker_id
             WHERE a.supervisor_id = :id
             AND b.supervisor_id = a.supervisor_id
             AND b.role = 'broker'
             AND t.task_status IN ('Not Started', 'In Progress')"
    ];

} elseif ($userRole === "broker") {

    $queries = [

        "Assigned Applications" =>
            "SELECT COUNT(*)
             FROM mortgage_app.loanapplication
             WHERE broker_id = :id
             AND application_status <> 'Draft'",

        "Active Applications" =>
            "SELECT COUNT(*)
             FROM mortgage_app.loanapplication
             WHERE broker_id = :id
             AND application_status IN
             ('Submitted', 'Pending', 'Under Review', 'Approved')",

        "Outstanding Tasks" =>
            "SELECT COUNT(*)
             FROM mortgage_app.task
             WHERE assigned_broker_id = :id
             AND task_status IN ('Not Started', 'In Progress')",

        "Documents to Review" =>
            "SELECT COUNT(*)
             FROM mortgage_app.applicationdocument AS d
             JOIN mortgage_app.loanapplication AS a
                 ON d.application_id = a.application_id
             WHERE a.broker_id = :id
             AND d.status = 'Received'
             AND a.application_status IN
             ('Submitted', 'Pending', 'Under Review')"
    ];

} elseif ($userRole === "borrower") {

    $queries = [

        "Total Applications" =>
            "SELECT COUNT(DISTINCT application_id)
             FROM mortgage_app.submits
             WHERE borrower_id = :id",

        "Draft Applications" =>
            "SELECT COUNT(*)
             FROM mortgage_app.loanapplication AS a
             JOIN mortgage_app.submits AS s
                 ON a.application_id = s.application_id
             WHERE s.borrower_id = :id
             AND a.application_status = 'Draft'",

        "Active Applications" =>
            "SELECT COUNT(*)
             FROM mortgage_app.loanapplication AS a
             JOIN mortgage_app.submits AS s
                 ON a.application_id = s.application_id
             WHERE s.borrower_id = :id
             AND a.application_status IN
             ('Submitted', 'Pending', 'Under Review', 'Approved')",

        "Documents to Upload" =>
            "SELECT COUNT(*)
             FROM mortgage_app.applicationdocument AS d
             JOIN mortgage_app.submits AS s
                 ON d.application_id = s.application_id
             JOIN mortgage_app.loanapplication AS a
                 ON d.application_id = a.application_id
             WHERE s.borrower_id = :id
             AND d.status IN ('Requested', 'Rejected')
             AND a.application_status IN
             ('Submitted', 'Pending', 'Under Review')"
    ];
}

// Retrieve statistics from PostgreSQL
try {

    require_once __DIR__ . "/db.php";

    foreach ($queries as $label => $sql) {

        $stmt = $pdo->prepare($sql);

        $stmt->execute([
            "id" => $userId
        ]);

        $dashboardStats[$label] = (int)$stmt->fetchColumn();
    }

} catch (Throwable $e) {

    error_log($e->getMessage());

    $dashboardStats = [];
    $statsError = "Unable to retrieve dashboard statistics.";

}