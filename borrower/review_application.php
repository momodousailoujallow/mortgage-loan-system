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

// Get the application ID from the URL
$applicationId = filter_input(
    INPUT_GET,
    "id",
    FILTER_VALIDATE_INT
);

if (!$applicationId || $applicationId <= 0) {
    http_response_code(400);
    exit("Invalid application ID.");
}

// Get the logged-in borrower
$borrowerId = (int)$_SESSION["user_id"];

// Escape values before displaying them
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

    // Retrieve only this borrower's draft application
    // SUBMITS verifies the borrower is linked to it.
    $sql = "SELECT
                a.application_id,
                a.application_date,
                a.requested_loan_amount,
                a.expected_closing_date,
                a.application_status,
                p.street_address,
                p.city,
                p.state,
                p.zip_code,
                p.property_type,
                p.estimated_value

            FROM mortgage_app.loanapplication AS a

            JOIN mortgage_app.submits AS s
                ON a.application_id = s.application_id

            LEFT JOIN mortgage_app.property AS p
                ON a.property_id = p.property_id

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
        http_response_code(404);
        exit("Draft application not found.");
    }
} catch (PDOException $e) {
    error_log($e->getMessage());
    http_response_code(500);
    exit("Unable to retrieve application.");
}

// Check if the required information has been entered
$complete =
    $application["requested_loan_amount"] !== null &&
    $application["expected_closing_date"] !== null &&
    $application["street_address"] !== null;
?>


<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Review Application | SailouMortgage</title>

    <link rel="stylesheet" href="../assets/css/style.css">
</head>

<body class="borrower-table-page">

    <main class="borrower-table-card">

        <h2>Review Application #<?= (int)$applicationId ?></h2>

        <p>Review your mortgage information before submitting.</p>

        <div class="borrower-app-details">

            <!-- Application information -->
            <section class="borrower-app-section">

                <h3>Application Details</h3>

                <p>
                    <strong>Application Date:</strong>
                    <?= e($application["application_date"]) ?>
                </p>

                <p>
                    <strong>Status:</strong>
                    <?= e($application["application_status"]) ?>
                </p>

                <p>
                    <strong>Requested Loan Amount:</strong>

                    <?php if ($application["requested_loan_amount"] !== null): ?>

                        $<?= number_format(
                                (float)$application["requested_loan_amount"],
                                2
                            ) ?>

                    <?php else: ?>

                        Not entered

                    <?php endif; ?>
                </p>

                <p>
                    <strong>Expected Closing Date:</strong>
                    <?= e($application["expected_closing_date"] ?? "Not entered") ?>
                </p>

            </section>

            <!-- Property information -->
            <section class="borrower-app-section">

                <h3>Property Information</h3>

                <?php if ($application["street_address"] !== null): ?>

                    <p>
                        <strong>Address:</strong>
                        <?= e($application["street_address"]) ?>,
                        <?= e($application["city"]) ?>,
                        <?= e($application["state"]) ?>
                        <?= e($application["zip_code"]) ?>
                    </p>

                    <p>
                        <strong>Property Type:</strong>
                        <?= e($application["property_type"]) ?>
                    </p>

                    <p>
                        <strong>Estimated Value:</strong>
                        $<?= number_format(
                                (float)$application["estimated_value"],
                                2
                            ) ?>
                    </p>

                <?php else: ?>

                    <p>No property selected.</p>

                <?php endif; ?>

            </section>

        </div>

        <!-- Application review -->
        <h3>Application Review</h3>

        <?php if ($complete): ?>

            <p class="borrower-success">
                Required application information has been entered.
            </p>

            <p>Please review all information before submitting.</p>

            <form action="submit_application.php"
                method="post"
                class="borrower-form borrower-submit-form"
                onsubmit="return confirm('Are you sure you want to submit this application?');">

                <!-- Security token -->
                <input type="hidden"
                    name="csrf_token"
                    value="<?= e($_SESSION["csrf_token"]) ?>">

                <!-- Application ID -->
                <input type="hidden"
                    name="application_id"
                    value="<?= (int)$applicationId ?>">

                <button type="submit" class="borrower-submit-btn">
                    Submit Application
                </button>

            </form>

        <?php else: ?>

            <p class="borrower-error">
                Some required information is missing.
                Please complete your draft before submitting.
            </p>

        <?php endif; ?>

        <!-- Page navigation -->
        <div class="borrower-page-actions">

            <a href="edit_application.php?id=<?= (int)$applicationId ?>">
                Edit Application
            </a>

            <a href="my_applications.php">My Applications</a>

        </div>

    </main>

</body>

</html>

</html>