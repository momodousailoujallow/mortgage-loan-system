<?php
session_start();

// Allow supervisors only
if (
    !isset($_SESSION["user_id"]) ||
    ($_SESSION["role"] ?? "") !== "supervisor"
) {
    header("Location: ../login.php?role=broker");
    exit;
}

// Generate a security token
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$supervisorId = (int)$_SESSION["user_id"];

$errors = [];
$success = $_SESSION["assignment_success"] ?? "";
unset($_SESSION["assignment_success"]);

$applications = [];
$brokers = [];

// Escape information before displaying it
function e($value)
{
    return htmlspecialchars(
        (string)($value ?? ""),
        ENT_QUOTES,
        "UTF-8"
    );
}

try {
    // Connect to PostgreSQL
    require __DIR__ . "/../includes/db.php";

    if ($_SERVER["REQUEST_METHOD"] === "POST") {

        // Retrieve the selected IDs
        $applicationId = filter_var(
            $_POST["application_id"] ?? null,
            FILTER_VALIDATE_INT
        );

        $brokerId = filter_var(
            $_POST["broker_id"] ?? null,
            FILTER_VALIDATE_INT
        );

        // Validate the security token
        $token = $_POST["csrf_token"] ?? "";

        if (
            !is_string($token) ||
            !hash_equals($_SESSION["csrf_token"], $token)
        ) {
            $errors[] = "Invalid form submission.";
        }

        // Check the selected application and broker
        if (!$applicationId || $applicationId <= 0) {
            $errors[] = "Select a valid application.";
        }

        if (!$brokerId || $brokerId <= 0) {
            $errors[] = "Select a valid broker.";
        }

        if (empty($errors)) {

            // Assign an application only when:
            // 1. It belongs to this supervisor.
            // 2. Its status allows assignment.
            // 3. The broker belongs to this supervisor's team.
            $sql = "UPDATE mortgage_app.loanapplication AS a

                    SET broker_id = :broker_id

                    WHERE a.application_id = :application_id
                    AND a.supervisor_id = :supervisor_id

                    AND a.application_status IN (
                        'Pending',
                        'Submitted',
                        'Under Review'
                    )

                    AND EXISTS (
                        SELECT 1
                        FROM mortgage_app.broker AS b
                        WHERE b.broker_id = :check_broker_id
                        AND b.supervisor_id = :check_supervisor_id
                        AND b.role = 'broker'
                    )

                    RETURNING a.application_id";

            $stmt = $pdo->prepare($sql);

            $stmt->execute([
                "broker_id" => $brokerId,
                "application_id" => $applicationId,
                "supervisor_id" => $supervisorId,
                "check_broker_id" => $brokerId,
                "check_supervisor_id" => $supervisorId
            ]);

            // Check whether the assignment succeeded
            // Check whether the assignment succeeded
            if ($stmt->fetchColumn()) {

                $stmt->closeCursor();

                require_once __DIR__ . "/../includes/notification_helpers.php";

                // Notify the assigned broker
                $emailSent = notifyAssignedBroker(
                    $pdo,
                    $brokerId,
                    $supervisorId,
                    "Application Assigned",

                    "Your supervisor has assigned mortgage application #"
                        . $applicationId . " to you.\n\n"
                        . "Please log in to your broker dashboard "
                        . "to review the application."
                );

                // Store the assignment result
                $_SESSION["assignment_success"] =
                    "Application assigned successfully!";

                // Display the email result
                if ($emailSent) {

                    $_SESSION["assignment_success"] .=
                        " Email notification sent.";
                } else {

                    $_SESSION["assignment_success"] .=
                        " However, the email notification could not be sent.";
                }

                // Redirect the supervisor
                header("Location: assign_application.php");
                exit;
            } else {

                $errors[] =
                    "Assignment failed. Check the application and broker.";
            }
        }
    }

    // Retrieve applications belonging to this supervisor
    $sql = "SELECT
                a.application_id,
                a.application_status,
                b.first_name AS assigned_first_name,
                b.last_name AS assigned_last_name

            FROM mortgage_app.loanapplication AS a

            LEFT JOIN mortgage_app.broker AS b
                ON a.broker_id = b.broker_id

            WHERE a.supervisor_id = :supervisor_id
            AND a.application_status IN (
                'Pending',
                'Submitted',
                'Under Review'
            )

            ORDER BY a.application_id DESC
            LIMIT 100";

    $stmt = $pdo->prepare($sql);
    $stmt->execute(["supervisor_id" => $supervisorId]);

    $applications = $stmt->fetchAll();

    // Retrieve only brokers supervised by this user
    $sql = "SELECT broker_id, first_name, last_name

            FROM mortgage_app.broker

            WHERE supervisor_id = :supervisor_id
            AND role = 'broker'

            ORDER BY first_name, last_name";

    $stmt = $pdo->prepare($sql);
    $stmt->execute(["supervisor_id" => $supervisorId]);

    $brokers = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log($e->getMessage());
    $errors[] = "Unable to process application assignment.";
}
?>


<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Assign Application | SailouMortgage</title>

    <link rel="stylesheet" href="../assets/css/style.css">
</head>

<body class="broker-form-page">

    <main class="broker-form-card">

        <h2>Assign Application to Broker</h2>

        <p>Select an application and a broker from your team.</p>

        <!-- Display errors -->
        <?php foreach ($errors as $error): ?>

            <p class="broker-error"><?= e($error) ?></p>

        <?php endforeach; ?>

        <!-- Display success message -->
        <?php if ($success): ?>

            <p class="broker-success"><?= e($success) ?></p>

        <?php endif; ?>

        <?php if (empty($applications)): ?>

            <p>No applications available for assignment yet.</p>

        <?php elseif (empty($brokers)): ?>

            <p>No brokers are assigned to your team yet.</p>

        <?php else: ?>

            <!-- Application assignment form -->
            <form method="post" class="broker-form broker-assign-app-form">

                <!-- Security token -->
                <input type="hidden"
                    name="csrf_token"
                    value="<?= e($_SESSION["csrf_token"]) ?>">

                <!-- Select an application -->
                <label for="application_id">Select Application</label>

                <select id="application_id"
                    name="application_id"
                    required>

                    <option value="">Choose Application</option>

                    <?php foreach ($applications as $application): ?>

                        <?php
                        $assignedName = trim(
                            ($application["assigned_first_name"] ?? "") .
                                " " .
                                ($application["assigned_last_name"] ?? "")
                        );
                        ?>

                        <option value="<?= (int)$application["application_id"] ?>">

                            Application #<?= (int)$application["application_id"] ?>
                            - <?= e($application["application_status"]) ?>
                            - Currently: <?= e($assignedName ?: "Not assigned") ?>

                        </option>

                    <?php endforeach; ?>

                </select>

                <!-- Select a broker -->
                <label for="broker_id">Assign to Broker</label>

                <select id="broker_id"
                    name="broker_id"
                    required>

                    <option value="">Choose Broker</option>

                    <?php foreach ($brokers as $broker): ?>

                        <option value="<?= (int)$broker["broker_id"] ?>">

                            <?= e(
                                $broker["first_name"] . " " .
                                    $broker["last_name"]
                            ) ?>

                        </option>

                    <?php endforeach; ?>

                </select>

                <button type="submit" class="broker-submit-btn">
                    Assign Application
                </button>

            </form>

        <?php endif; ?>

        <!-- Page navigation -->
        <p>
            <a href="view_applications.php" class="broker-back-btn">
                View My Applications
            </a>
        </p>

        <a href="dashboard.php" class="broker-back-btn">
            Back to Dashboard
        </a>

    </main>

</body>

</html>