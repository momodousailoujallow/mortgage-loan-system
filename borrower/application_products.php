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

// Get borrower and application IDs
$borrowerId = (int)$_SESSION["user_id"];

$applicationId = filter_input(
    INPUT_GET,
    "id",
    FILTER_VALIDATE_INT
);

// Validate application ID
if (!$applicationId || $applicationId <= 0) {
    http_response_code(400);
    exit("Invalid application ID.");
}

// Escape information before displaying it
function e($value) {
    return htmlspecialchars(
        (string)($value ?? ""),
        ENT_QUOTES,
        "UTF-8"
    );
}

try {

    // Connect to PostgreSQL
    require __DIR__ . "/../includes/db.php";

    // Check that the application belongs to this borrower
    $sql = "SELECT a.application_id,
                   a.requested_loan_amount,
                   a.application_status

            FROM mortgage_app.loanapplication AS a

            JOIN mortgage_app.submits AS s
                ON a.application_id = s.application_id

            WHERE a.application_id = :application_id
            AND s.borrower_id = :borrower_id
            AND a.application_status <> 'Draft'";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        "application_id" => $applicationId,
        "borrower_id" => $borrowerId
    ]);

    $application = $stmt->fetch();

    // Prevent unauthorized access
    if (!$application) {
        http_response_code(404);
        exit("Application not found.");
    }

    // Retrieve loan quotes for this borrower's application
    $sql = "SELECT
                p.product_name,
                p.product_type,
                p.term_years,
                q.quoted_interest_rate,
                q.quoted_loan_amount,
                q.quoted_date,

                CASE
                    WHEN q.is_selected THEN 'Yes'
                    ELSE 'No'
                END AS selected

            FROM mortgage_app.applicationloanproduct AS q

            JOIN mortgage_app.loanproduct AS p
                ON q.product_id = p.product_id

            JOIN mortgage_app.submits AS s
                ON q.application_id = s.application_id

            WHERE q.application_id = :application_id
            AND s.borrower_id = :borrower_id

            ORDER BY q.is_selected DESC, p.product_name";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        "application_id" => $applicationId,
        "borrower_id" => $borrowerId
    ]);

    $quotes = $stmt->fetchAll();

} catch (PDOException $e) {

    // Record database errors privately
    error_log($e->getMessage());

    http_response_code(500);
    exit("Unable to retrieve loan quotes.");
}
?>


<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>My Loan Quotes | SailouMortgage</title>

    <link rel="stylesheet" href="../assets/css/style.css">
</head>

<body class="borrower-table-page">

<main class="borrower-table-card">

    <h2>Loan Quotes for Application #<?= (int)$applicationId ?></h2>

    <p>View mortgage loan products offered by your broker.</p>

    <!-- Application information -->
    <section class="borrower-app-section">

        <p>
            <strong>Requested Loan Amount:</strong>

            $<?= number_format(
                (float)$application["requested_loan_amount"], 2
            ) ?>
        </p>

        <p>
            <strong>Application Status:</strong>
            <?= e($application["application_status"]) ?>
        </p>

    </section>

    <h3>Available Loan Quotes</h3>

    <?php if (empty($quotes)): ?>

        <p>Your broker has not added any loan quotes yet.</p>

    <?php else: ?>

        <div class="borrower-table-wrapper">

            <table class="borrower-table borrower-quote-table">

                <tr>
                    <th>Product</th>
                    <th>Product Type</th>
                    <th>Term</th>
                    <th>Interest Rate</th>
                    <th>Loan Amount</th>
                    <th>Quote Date</th>
                    <th>Selected</th>
                </tr>

                <?php foreach ($quotes as $quote): ?>

                    <tr>

                        <td><?= e($quote["product_name"]) ?></td>

                        <td><?= e($quote["product_type"]) ?></td>

                        <td><?= (int)$quote["term_years"] ?> Years</td>

                        <td>
                            <?= number_format(
                                (float)$quote["quoted_interest_rate"], 2
                            ) ?>%
                        </td>

                        <td>
                            $<?= number_format(
                                (float)$quote["quoted_loan_amount"], 2
                            ) ?>
                        </td>

                        <td><?= e($quote["quoted_date"]) ?></td>

                        <td>

                            <?php if ($quote["selected"] === "Yes"): ?>

                                <span class="borrower-selected-quote">
                                    Selected
                                </span>

                            <?php else: ?>

                                Not Selected

                            <?php endif; ?>

                        </td>

                    </tr>

                <?php endforeach; ?>

            </table>

        </div>

    <?php endif; ?>

    <p>Loan quotes are illustrative and subject to final approval.</p>

    <!-- Page navigation -->
    <div class="borrower-page-actions">

        <a href="my_applications.php">Back to My Applications</a>

        <a href="dashboard.php">Back to Dashboard</a>

    </div>

</main>

</body>
</html>