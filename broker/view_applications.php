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

$applications = [];
$error = "";

// Get the logged-in supervisor's ID
$supervisorId = (int)$_SESSION["user_id"];

try {
    // Connect to PostgreSQL
    require __DIR__ . "/../includes/db.php";

    // Retrieve applications assigned to this supervisor
    $sql = "SELECT
                a.application_id,
                a.application_date,
                a.requested_loan_amount,
                a.application_status,
                p.street_address,
                b.first_name AS broker_first_name,
                b.last_name AS broker_last_name

            FROM mortgage_app.loanapplication AS a

            LEFT JOIN mortgage_app.property AS p
                ON a.property_id = p.property_id

            LEFT JOIN mortgage_app.broker AS b
                ON a.broker_id = b.broker_id

            WHERE a.supervisor_id = :supervisor_id
            AND a.application_status <> 'Draft'

            ORDER BY a.application_date DESC,
                     a.application_id DESC
            LIMIT 100";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        "supervisor_id" => $supervisorId
    ]);

    // Store the applications
    $applications = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log($e->getMessage());
    $error = "Unable to retrieve applications.";
}

// Escape values before displaying them
function e($value)
{
    return htmlspecialchars(
        (string)($value ?? ""),
        ENT_QUOTES,
        "UTF-8"
    );
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Supervised Applications | SailouMortgage</title>

    <link rel="stylesheet" href="../assets/css/style.css">
</head>

<body class="broker-table-page">

    <main class="broker-table-card">

        <h2>My Supervised Applications</h2>

        <p>View mortgage applications assigned to you.</p>

        <!-- Display errors -->
        <?php if ($error): ?>

            <p class="broker-error"><?= e($error) ?></p>

        <?php elseif (empty($applications)): ?>

            <p>No mortgage applications assigned to you yet.</p>

        <?php else: ?>

            <!-- Display supervised applications -->
            <div class="broker-table-wrapper">

                <table class="broker-table broker-app-table">

                    <tr>
                        <th>Application ID</th>
                        <th>Application Date</th>
                        <th>Loan Amount</th>
                        <th>Status</th>
                        <th>Property</th>
                        <th>Assigned Broker</th>
                    </tr>

                    <?php foreach ($applications as $application): ?>

                        <tr>

                            <td>
                                <?= (int)$application["application_id"] ?>
                            </td>

                            <td><?= e($application["application_date"]) ?></td>

                            <td>
                                $<?= number_format(
                                        (float)$application["requested_loan_amount"],
                                        2
                                    ) ?>
                            </td>

                            <td><?= e($application["application_status"]) ?></td>

                            <td>
                                <?= e(
                                    $application["street_address"]
                                        ?? "Not provided"
                                ) ?>
                            </td>

                            <td>
                                <?= e(
                                    trim(
                                        ($application["broker_first_name"] ?? "") .
                                            " " .
                                            ($application["broker_last_name"] ?? "")
                                    ) ?: "Not assigned"
                                ) ?>
                            </td>

                        </tr>

                    <?php endforeach; ?>

                </table>

            </div>

        <?php endif; ?>

        <!-- Page navigation -->
        <div class="broker-table-actions">

            <a href="assign_application.php">
                Assign Application
            </a>

            <a href="dashboard.php">
                Back to Dashboard
            </a>

        </div>

    </main>

</body>

</html>