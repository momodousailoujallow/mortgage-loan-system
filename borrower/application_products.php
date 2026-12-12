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

$borrowerId = (int)$_SESSION["user_id"];

$applicationId = filter_input(
    INPUT_GET,
    "id",
    FILTER_VALIDATE_INT
);

if (!$applicationId || $applicationId <= 0) {
    http_response_code(400);
    exit("Invalid application ID.");
}

// Generate a security token
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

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

    require __DIR__ . "/../includes/db.php";

    $isPost = $_SERVER["REQUEST_METHOD"] === "POST";

    if ($isPost) {
        $pdo->beginTransaction();
    }

    // Retrieve the borrower's application
    $sql = "SELECT a.application_id,
                   a.requested_loan_amount,
                   a.application_status

            FROM mortgage_app.loanapplication AS a

            WHERE a.application_id = :application_id
            AND a.application_status <> 'Draft'

            AND EXISTS (
                SELECT 1
                FROM mortgage_app.submits AS s
                WHERE s.application_id = a.application_id
                AND s.borrower_id = :borrower_id
            )";

    // Lock the application during updates
    if ($isPost) {
        $sql .= " FOR UPDATE OF a";
    }

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        "application_id" => $applicationId,
        "borrower_id" => $borrowerId
    ]);

    $application = $stmt->fetch();

    if (!$application) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        http_response_code(404);
        exit("Application not found.");
    }

    // Check whether staff have confirmed a quote
    $sql = "SELECT COUNT(*)
            FROM mortgage_app.applicationloanproduct
            WHERE application_id = :application_id
            AND staff_confirmed_at IS NOT NULL";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        "application_id" => $applicationId
    ]);

    $finalized = (int)$stmt->fetchColumn() > 0;

    // Allow responses before staff confirmation
    $canRespond = !$finalized &&
        in_array(
            $application["application_status"],
            ["Pending", "Submitted", "Under Review", "Approved"],
            true
        );

    // Process borrower responses
    if ($isPost) {

        $token = $_POST["csrf_token"] ?? "";
        $response = $_POST["response"] ?? "";

        $productId = filter_input(
            INPUT_POST,
            "product_id",
            FILTER_VALIDATE_INT
        );

        // Validate the security token and permission
        if (
            !$canRespond ||
            !is_string($token) ||
            !hash_equals($_SESSION["csrf_token"], $token)
        ) {
            $pdo->rollBack();
            http_response_code(403);
            exit("Invalid request or access denied.");
        }

        // Validate the selected product and response
        if (
            !$productId ||
            $productId <= 0 ||
            !in_array($response, ["Accepted", "Rejected"], true)
        ) {
            $pdo->rollBack();
            exit("Invalid quote response.");
        }

        // Ensure the quote belongs to this application
        $sql = "SELECT product_id
                FROM mortgage_app.applicationloanproduct
                WHERE application_id = :application_id
                AND product_id = :product_id";

        $stmt = $pdo->prepare($sql);

        $stmt->execute([
            "application_id" => $applicationId,
            "product_id" => $productId
        ]);

        if (!$stmt->fetchColumn()) {
            $pdo->rollBack();
            exit("Loan quote not found.");
        }

        // Accepting another quote replaces the previous acceptance
        if ($response === "Accepted") {

            $sql = "UPDATE mortgage_app.quote_response

                    SET response = 'Rejected',
                        responded_at = CURRENT_TIMESTAMP

                    WHERE application_id = :application_id
                    AND borrower_id = :borrower_id
                    AND product_id <> :product_id
                    AND response = 'Accepted'";

            $stmt = $pdo->prepare($sql);

            $stmt->execute([
                "application_id" => $applicationId,
                "borrower_id" => $borrowerId,
                "product_id" => $productId
            ]);
        }

        // Save the borrower's response
        $sql = "INSERT INTO mortgage_app.quote_response
                (
                    application_id,
                    product_id,
                    borrower_id,
                    response
                )
                VALUES
                (
                    :application_id,
                    :product_id,
                    :borrower_id,
                    :response
                )

                ON CONFLICT (
                    application_id,
                    product_id,
                    borrower_id
                )

                DO UPDATE SET
                    response = EXCLUDED.response,
                    responded_at = CURRENT_TIMESTAMP";

        $stmt = $pdo->prepare($sql);

        $stmt->execute([
            "application_id" => $applicationId,
            "product_id" => $productId,
            "borrower_id" => $borrowerId,
            "response" => $response
        ]);

        $pdo->commit();

        $_SESSION["quote_response_success"] =
            "Quote response saved successfully!";

        header(
            "Location: application_products.php?id=" .
                $applicationId
        );

        exit;
    }

    // Retrieve available loan quotes and borrower responses
    $sql = "SELECT
                q.product_id,
                p.product_name,
                p.product_type,
                p.term_years,
                q.quoted_interest_rate,
                q.quoted_loan_amount,
                q.quoted_date,

                COALESCE(r.response, 'Pending') AS response,

                CASE
                    WHEN q.staff_confirmed_at IS NOT NULL
                        THEN 'Confirmed'
                    WHEN q.is_selected
                        THEN 'Previously Selected'
                    ELSE 'Not Confirmed'
                END AS confirmation

            FROM mortgage_app.applicationloanproduct AS q

            JOIN mortgage_app.loanproduct AS p
                ON q.product_id = p.product_id

            LEFT JOIN mortgage_app.quote_response AS r
                ON r.application_id = q.application_id
                AND r.product_id = q.product_id
                AND r.borrower_id = :borrower_id

            WHERE q.application_id = :application_id

            ORDER BY p.product_name";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        "application_id" => $applicationId,
        "borrower_id" => $borrowerId
    ]);

    $quotes = $stmt->fetchAll();
} catch (PDOException $e) {

    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log($e->getMessage());

    http_response_code(500);
    exit("Unable to manage loan quotes.");
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">

    <meta name="viewport"
        content="width=device-width, initial-scale=1.0">

    <title>My Loan Quotes | SailouMortgage</title>

    <link rel="stylesheet" href="../assets/css/style.css">
</head>

<body class="borrower-table-page">

    <main class="borrower-table-card">

        <h2>Loan Quotes for Application #<?= (int)$applicationId ?></h2>

        <p>Review, accept or reject available mortgage loan quotes.</p>

        <p>
            <strong>Requested Loan Amount:</strong>

            $<?= number_format(
                    (float)$application["requested_loan_amount"],
                    2
                ) ?>
        </p>

        <p>
            <strong>Application Status:</strong>

            <?= e($application["application_status"]) ?>
        </p>

        <!-- Display success message -->
        <?php if (isset($_SESSION["quote_response_success"])): ?>

            <p class="borrower-success">
                <?= e($_SESSION["quote_response_success"]) ?>
            </p>

            <?php unset($_SESSION["quote_response_success"]); ?>

        <?php endif; ?>

        <?php if ($finalized): ?>

            <p class="borrower-success">
                Staff have confirmed the agreed loan quote.
            </p>

        <?php endif; ?>

        <?php if (empty($quotes)): ?>

            <p>No loan quotes have been added yet.</p>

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
                        <th>My Response</th>
                        <th>Staff Confirmation</th>
                        <th>Actions</th>
                    </tr>

                    <?php foreach ($quotes as $quote): ?>

                        <tr>

                            <td><?= e($quote["product_name"]) ?></td>

                            <td><?= e($quote["product_type"]) ?></td>

                            <td>
                                <?= (int)$quote["term_years"] ?> Years
                            </td>

                            <td>
                                <?= number_format(
                                    (float)$quote["quoted_interest_rate"],
                                    2
                                ) ?>%
                            </td>

                            <td>
                                $<?= number_format(
                                        (float)$quote["quoted_loan_amount"],
                                        2
                                    ) ?>
                            </td>

                            <td><?= e($quote["quoted_date"]) ?></td>

                            <td>
                                <span class="quote-<?= strtolower($quote["response"]) ?>">
                                    <?= e($quote["response"]) ?>
                                </span>
                            </td>

                            <td>
                                <?= e($quote["confirmation"]) ?>
                            </td>

                            <td>

                                <?php if ($canRespond): ?>

                                    <form method="post"
                                        class="borrower-quote-actions">

                                        <input type="hidden"
                                            name="csrf_token"
                                            value="<?= e($_SESSION["csrf_token"]) ?>">

                                        <input type="hidden"
                                            name="product_id"
                                            value="<?= (int)$quote["product_id"] ?>">

                                        <?php if ($quote["response"] !== "Accepted"): ?>

                                            <button type="submit"
                                                name="response"
                                                value="Accepted"
                                                class="borrower-accept-btn"
                                                onclick="return confirm(
                                                    'Accept this quote? This replaces any previous acceptance.'
                                                );">

                                                Accept

                                            </button>

                                        <?php endif; ?>

                                        <?php if ($quote["response"] !== "Rejected"): ?>

                                            <button type="submit"
                                                name="response"
                                                value="Rejected"
                                                class="borrower-reject-btn">

                                                Reject

                                            </button>

                                        <?php endif; ?>

                                    </form>

                                <?php else: ?>

                                    No further action

                                <?php endif; ?>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                </table>

            </div>

        <?php endif; ?>

        <p>
            Accepting a loan quote records your preferred offer.
            It does not mean your mortgage has been approved.
        </p>

        <div class="borrower-page-actions">

            <a href="my_applications.php">
                Back to My Applications
            </a>

            <a href="dashboard.php">
                Back to Dashboard
            </a>

        </div>

    </main>

</body>

</html>