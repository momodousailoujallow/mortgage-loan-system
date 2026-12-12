<?php
session_start();

// Allow borrowers only
if (
    !isset($_SESSION["user_id"]) ||
    ($_SESSION["role"] ?? "") !== "borrower"
) {
    header("Location: ../login.php?role=borrower");
    exit;
}

$borrowerId = (int)$_SESSION["user_id"];

$applications = [];
$error = "";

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

    // Retrieve applications belonging to this borrower
    // SUBMITS connects borrowers to applications.
    $sql = "SELECT
                a.application_id,
                a.application_date,
                a.requested_loan_amount,
                a.application_status,
                a.application_type,
                CASE WHEN s.is_primary THEN 1 ELSE 0 END AS is_primary,
                p.street_address,
                p.city,
                p.state

            FROM mortgage_app.loanapplication AS a

            JOIN mortgage_app.submits AS s
                ON a.application_id = s.application_id

            LEFT JOIN mortgage_app.property AS p
                ON a.property_id = p.property_id

            WHERE s.borrower_id = :borrower_id

            ORDER BY a.application_id DESC
            LIMIT 100";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        "borrower_id" => $borrowerId
    ]);

    $applications = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log($e->getMessage());
    $error = "Unable to retrieve applications.";
}
?>


<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>My Applications | SailouMortgage</title>

    <link rel="stylesheet" href="../assets/css/style.css">
</head>

<body class="borrower-table-page">

    <main class="borrower-table-card">

        <h2>My Mortgage Applications</h2>

        <p>View your applications and continue your drafts.</p>

        <!-- Display submission confirmation -->
        <?php if (isset($_SESSION["success_message"])): ?>

            <p class="borrower-success">
                <?= e($_SESSION["success_message"]) ?>
            </p>

            <?php unset($_SESSION["success_message"]); ?>

        <?php endif; ?>

        <!-- Display errors -->
        <?php if ($error): ?>

            <p class="borrower-error"><?= e($error) ?></p>

        <?php elseif (empty($applications)): ?>

            <p>You have not started any applications yet.</p>

        <?php else: ?>

            <div class="borrower-table-wrapper">

                <table class="borrower-table borrower-app-table">

                    <tr>
                        <th>Application ID</th>
                        <th>Date</th>
                        <th>Property</th>
                        <th>Loan Amount</th>
                        <th>Application Type</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>

                    <?php foreach ($applications as $application): ?>

                        <tr>

                            <td><?= (int)$application["application_id"] ?></td>

                            <td><?= e($application["application_date"]) ?></td>

                            <td>
                                <?php if ($application["street_address"]): ?>

                                    <?= e(
                                        $application["street_address"] . ", " .
                                            $application["city"] . ", " .
                                            $application["state"]
                                    ) ?>

                                <?php else: ?>

                                    Not selected

                                <?php endif; ?>
                            </td>

                            <td>
                                <?php if ($application["requested_loan_amount"] !== null): ?>

                                    $<?= number_format(
                                            (float)$application["requested_loan_amount"],
                                            2
                                        ) ?>

                                <?php else: ?>

                                    Not entered

                                <?php endif; ?>
                            </td>

                            <td><?= e($application["application_type"]) ?></td>

                            <td><?= e($application["application_status"]) ?></td>

                            <td>

                                <div class="borrower-app-links">

                                    <?php if ($application["application_status"] === "Draft"): ?>

                                        <a href="edit_application.php?id=<?= (int)$application["application_id"] ?>">
                                            Continue Draft
                                        </a>

                                        <a href="review_application.php?id=<?= (int)$application["application_id"] ?>">
                                            Review Draft
                                        </a>
                                        <?php if (
                                            $application["application_type"] === "Joint" &&
                                            (int)$application["is_primary"] === 1
                                        ): ?>

                                            <a href="invite_coborrower.php?id=<?= (int)$application["application_id"] ?>">
                                                Invite Co-Borrower
                                            </a>

                                        <?php endif; ?>

                                    <?php else: ?>

                                        <a href="application_documents.php?id=<?= (int)$application["application_id"] ?>">
                                            Manage Documents
                                        </a>

                                        <a href="application_products.php?id=<?= (int)$application["application_id"] ?>">
                                            View Loan Quotes
                                        </a>

                                    <?php endif; ?>

                                </div>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                </table>

            </div>

        <?php endif; ?>

        <!-- Page navigation -->
        <div class="borrower-page-actions">

            <a href="start_application.php">Start New Application</a>

            <a href="dashboard.php">Back to Dashboard</a>

        </div>

    </main>

</body>

</html>