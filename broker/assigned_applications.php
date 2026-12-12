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

$brokerId = (int)$_SESSION["user_id"];

$applications = [];
$error = "";

// Safely display information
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

    // Retrieve applications assigned to the logged-in broker
    $sql = "SELECT
                a.application_id,
                a.application_date,
                a.requested_loan_amount,
                a.expected_closing_date,
                a.application_status,
                p.street_address,
                p.city,
                p.state

            FROM mortgage_app.loanapplication AS a

            JOIN mortgage_app.property AS p
                ON a.property_id = p.property_id

            WHERE a.broker_id = :broker_id
            AND a.application_status <> 'Draft'

            ORDER BY a.application_id DESC
            LIMIT 100";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        "broker_id" => $brokerId
    ]);

    $applications = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log($e->getMessage());
    $error = "Unable to retrieve assigned applications.";
}
?>


<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Assigned Applications | SailouMortgage</title>

    <link rel="stylesheet" href="../assets/css/style.css">
</head>

<body class="broker-table-page">

    <main class="broker-table-card">

        <h2>My Assigned Loan Applications</h2>

        <p>View mortgage applications assigned to you.</p>

        <!-- Display errors -->
        <?php if ($error): ?>

            <p class="broker-error"><?= e($error) ?></p>

        <?php elseif (empty($applications)): ?>

            <p>No applications have been assigned to you yet.</p>

        <?php else: ?>

            <!-- Display assigned applications -->
            <div class="broker-table-wrapper">

                <table class="broker-table broker-app-table">

                    <tr>
                        <th>Application ID</th>
                        <th>Application Date</th>
                        <th>Property</th>
                        <th>Loan Amount</th>
                        <th>Expected Closing Date</th>
                        <th>Status</th>
                    </tr>

                    <?php foreach ($applications as $application): ?>

                        <tr>

                            <td>
                                <a href="view_application.php?id=<?= (int)$application["application_id"] ?>">
                                    View #<?= (int)$application["application_id"] ?>
                                </a>
                            </td>

                            <td><?= e($application["application_date"]) ?></td>

                            <td>
                                <?= e($application["street_address"]) ?>,
                                <?= e($application["city"]) ?>,
                                <?= e($application["state"]) ?>
                            </td>

                            <td>
                                $<?= number_format(
                                        (float)$application["requested_loan_amount"],
                                        2
                                    ) ?>
                            </td>

                            <td>
                                <?= e($application["expected_closing_date"]) ?>
                            </td>

                            <td>
                                <?= e($application["application_status"]) ?>
                            </td>

                        </tr>

                    <?php endforeach; ?>

                </table>

            </div>

        <?php endif; ?>

        <!-- Page navigation -->
        <div class="broker-table-actions">

            <a href="dashboard.php">Back to Dashboard</a>

        </div>

    </main>

</body>

</html>