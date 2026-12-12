<?php
session_start();

// Allow brokers and supervisors only
if (
    !isset($_SESSION["user_id"]) ||
    !in_array(
        $_SESSION["role"] ?? "",
        ["broker", "supervisor"],
        true
    )
) {
    header("Location: ../login.php?role=broker");
    exit;
}

$brokerId = (int)$_SESSION["user_id"];
$role = $_SESSION["role"];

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

    // Retrieve the application
    $sql = "SELECT application_id,
                   broker_id,
                   supervisor_id,
                   requested_loan_amount,
                   application_status

            FROM mortgage_app.loanapplication

            WHERE application_id = :application_id
            AND application_status <> 'Draft'";

    if ($isPost) {
        $sql .= " FOR UPDATE";
    }

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        "application_id" => $applicationId
    ]);

    $application = $stmt->fetch();

    // Check staff access
    if (
        !$application ||
        (
            (int)$application["broker_id"] !== $brokerId &&
            !(
                $role === "supervisor" &&
                (int)$application["supervisor_id"] === $brokerId
            )
        )
    ) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        http_response_code(403);
        exit("Application not found or access denied.");
    }

    // Check whether a quote has been confirmed
    $sql = "SELECT COUNT(*)
            FROM mortgage_app.applicationloanproduct
            WHERE application_id = :application_id
            AND staff_confirmed_at IS NOT NULL";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        "application_id" => $applicationId
    ]);

    $finalized = (int)$stmt->fetchColumn() > 0;

    // Determine staff permissions
    $canManage = !$finalized &&
        (int)$application["broker_id"] === $brokerId &&
        in_array(
            $application["application_status"],
            ["Submitted", "Pending", "Under Review"],
            true
        );

    $canConfirm = !$finalized &&
        in_array(
            $application["application_status"],
            ["Submitted", "Pending", "Under Review", "Approved"],
            true
        );

    // Process submitted forms
    if ($isPost) {

        $token = $_POST["csrf_token"] ?? "";
        $action = $_POST["action"] ?? "";

        $productId = filter_input(
            INPUT_POST,
            "product_id",
            FILTER_VALIDATE_INT
        );

        // Validate request and permission
        if (
            !is_string($token) ||
            !hash_equals($_SESSION["csrf_token"], $token) ||
            !(
                ($action === "add" && $canManage) ||
                ($action === "select" && $canConfirm)
            )
        ) {
            $pdo->rollBack();
            http_response_code(403);
            exit("Invalid request or access denied.");
        }

        if (!$productId || $productId <= 0) {
            $pdo->rollBack();
            exit("Invalid loan product.");
        }

        // Add a loan quote
        if ($action === "add") {

            $sql = "INSERT INTO mortgage_app.applicationloanproduct
                    (
                        application_id,
                        product_id,
                        quoted_interest_rate,
                        quoted_loan_amount,
                        quoted_date,
                        is_selected
                    )

                    SELECT
                        :application_id,
                        product_id,
                        base_interest_rate,
                        :loan_amount,
                        CURRENT_DATE,
                        FALSE

                    FROM mortgage_app.loanproduct

                    WHERE product_id = :product_id

                    ON CONFLICT (application_id, product_id)
                    DO NOTHING";

            $stmt = $pdo->prepare($sql);

            $stmt->execute([
                "application_id" => $applicationId,
                "loan_amount" => $application["requested_loan_amount"],
                "product_id" => $productId
            ]);

            if ($stmt->rowCount() !== 1) {
                $pdo->rollBack();
                exit("Loan product unavailable or already quoted.");
            }

            $message = "Loan quote added successfully!";
        } elseif ($action === "select") {

            // Ensure every borrower has accepted the quote
            $sql = "SELECT q.product_id

                    FROM mortgage_app.applicationloanproduct AS q

                    WHERE q.application_id = :application_id
                    AND q.product_id = :product_id

                    AND EXISTS (
                        SELECT 1
                        FROM mortgage_app.submits AS s
                        WHERE s.application_id = q.application_id
                    )

                    AND NOT EXISTS (
                        SELECT 1
                        FROM mortgage_app.submits AS s
                        WHERE s.application_id = q.application_id

                        AND NOT EXISTS (
                            SELECT 1
                            FROM mortgage_app.quote_response AS r

                            WHERE r.application_id = q.application_id
                            AND r.product_id = q.product_id
                            AND r.borrower_id = s.borrower_id
                            AND r.response = 'Accepted'
                        )
                    )";

            $stmt = $pdo->prepare($sql);

            $stmt->execute([
                "application_id" => $applicationId,
                "product_id" => $productId
            ]);

            if (!$stmt->fetchColumn()) {

                $pdo->rollBack();

                http_response_code(409);

                exit("All borrowers must accept this loan quote first.");
            }

            // Remove previous staff selections
            $sql = "UPDATE mortgage_app.applicationloanproduct

                    SET is_selected = FALSE,
                        staff_confirmed_at = NULL

                    WHERE application_id = :application_id";

            $stmt = $pdo->prepare($sql);

            $stmt->execute([
                "application_id" => $applicationId
            ]);

            // Confirm the agreed loan quote
            $sql = "UPDATE mortgage_app.applicationloanproduct

                    SET is_selected = TRUE,
                        staff_confirmed_at = CURRENT_TIMESTAMP

                    WHERE application_id = :application_id
                    AND product_id = :product_id";

            $stmt = $pdo->prepare($sql);

            $stmt->execute([
                "application_id" => $applicationId,
                "product_id" => $productId
            ]);

            if ($stmt->rowCount() !== 1) {
                $pdo->rollBack();
                exit("Loan quote not found.");
            }

            $message = "Agreed loan quote confirmed successfully!";
        }

        // Save database changes
        $pdo->commit();

        $_SESSION["product_success"] = $message;

        header(
            "Location: application_products.php?id=" .
                $applicationId
        );

        exit;
    }

    // Retrieve products not yet quoted
    $sql = "SELECT
                p.product_id,
                p.product_name,
                p.product_type,
                p.term_years,
                p.base_interest_rate

            FROM mortgage_app.loanproduct AS p

            WHERE NOT EXISTS (
                SELECT 1
                FROM mortgage_app.applicationloanproduct AS q
                WHERE q.product_id = p.product_id
                AND q.application_id = :application_id
            )

            ORDER BY p.product_name";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        "application_id" => $applicationId
    ]);

    $products = $stmt->fetchAll();

    // Retrieve quotes and borrower response counts
    $sql = "SELECT
                q.product_id,
                p.product_name,
                p.product_type,
                p.term_years,
                q.quoted_interest_rate,
                q.quoted_loan_amount,
                q.quoted_date,

                CASE
                    WHEN q.staff_confirmed_at IS NOT NULL
                        THEN 'Confirmed'
                    WHEN q.is_selected
                        THEN 'Previously Selected'
                    ELSE 'Not Confirmed'
                END AS confirmation,

                (
                    SELECT COUNT(*)
                    FROM mortgage_app.submits AS s
                    WHERE s.application_id = q.application_id
                ) AS borrower_count,

                (
                    SELECT COUNT(*)
                    FROM mortgage_app.quote_response AS r
                    WHERE r.application_id = q.application_id
                    AND r.product_id = q.product_id
                    AND r.response = 'Accepted'
                ) AS accepted_count,

                (
                    SELECT COUNT(*)
                    FROM mortgage_app.quote_response AS r
                    WHERE r.application_id = q.application_id
                    AND r.product_id = q.product_id
                    AND r.response = 'Rejected'
                ) AS rejected_count

            FROM mortgage_app.applicationloanproduct AS q

            JOIN mortgage_app.loanproduct AS p
                ON q.product_id = p.product_id

            WHERE q.application_id = :application_id

            ORDER BY q.is_selected DESC, p.product_name";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        "application_id" => $applicationId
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

    <title>Application Loan Quotes | SailouMortgage</title>

    <link rel="stylesheet" href="../assets/css/style.css">
</head>

<body class="broker-table-page">

    <main class="broker-table-card">

        <h2>Loan Quotes for Application #<?= (int)$applicationId ?></h2>

        <p>Prepare loan quotes and review borrower responses.</p>

        <section class="broker-app-section">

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

        </section>

        <!-- Display success message -->
        <?php if (isset($_SESSION["product_success"])): ?>

            <p class="broker-success">
                <?= e($_SESSION["product_success"]) ?>
            </p>

            <?php unset($_SESSION["product_success"]); ?>

        <?php endif; ?>

        <!-- Add loan quote -->
        <?php if ($canManage): ?>

            <section class="broker-quote-section">

                <h3>Add Loan Quote</h3>

                <?php if (empty($products)): ?>

                    <p>All available loan products have already been quoted.</p>

                <?php else: ?>

                    <form method="post"
                        class="broker-form broker-quote-form">

                        <input type="hidden"
                            name="csrf_token"
                            value="<?= e($_SESSION["csrf_token"]) ?>">

                        <input type="hidden"
                            name="action"
                            value="add">

                        <label for="product_id">
                            Loan Product
                        </label>

                        <select name="product_id"
                            id="product_id"
                            required>

                            <option value="">
                                Select Loan Product
                            </option>

                            <?php foreach ($products as $product): ?>

                                <option value="<?= (int)$product["product_id"] ?>">

                                    <?= e($product["product_name"]) ?>
                                    - <?= e($product["base_interest_rate"]) ?>%
                                    - <?= (int)$product["term_years"] ?> Years

                                </option>

                            <?php endforeach; ?>

                        </select>

                        <button type="submit"
                            class="broker-submit-btn">

                            Add Quote

                        </button>

                    </form>

                <?php endif; ?>

            </section>

        <?php endif; ?>

        <h3>Available Loan Quotes</h3>

        <p>
            Every borrower must accept the same quote before
            staff can confirm it.
        </p>

        <?php if (empty($quotes)): ?>

            <p>No loan products have been quoted yet.</p>

        <?php else: ?>

            <div class="broker-table-wrapper">

                <table class="broker-table broker-quote-table">

                    <tr>
                        <th>Product</th>
                        <th>Product Type</th>
                        <th>Term</th>
                        <th>Interest Rate</th>
                        <th>Loan Amount</th>
                        <th>Quote Date</th>
                        <th>Borrower Responses</th>
                        <th>Confirmation</th>
                        <th>Action</th>
                    </tr>

                    <?php foreach ($quotes as $quote): ?>

                        <?php

                        $borrowerCount = (int)$quote["borrower_count"];
                        $acceptedCount = (int)$quote["accepted_count"];
                        $rejectedCount = (int)$quote["rejected_count"];

                        $pendingCount = $borrowerCount
                            - $acceptedCount
                            - $rejectedCount;

                        $allAccepted = $borrowerCount > 0 &&
                            $acceptedCount === $borrowerCount;

                        ?>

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

                                <p class="quote-accepted">
                                    <?= $acceptedCount ?> /
                                    <?= $borrowerCount ?> Accepted
                                </p>

                                <p class="quote-rejected">
                                    <?= $rejectedCount ?> Rejected
                                </p>

                                <p class="quote-pending">
                                    <?= $pendingCount ?> Pending
                                </p>

                            </td>

                            <td>
                                <?= e($quote["confirmation"]) ?>
                            </td>

                            <td>

                                <?php if ($quote["confirmation"] === "Confirmed"): ?>

                                    <span class="broker-selected-quote">
                                        Confirmed
                                    </span>

                                <?php elseif ($canConfirm && $allAccepted): ?>

                                    <form method="post"
                                        onsubmit="return confirm(
                                          'Confirm this agreed loan quote?'
                                      );">

                                        <input type="hidden"
                                            name="csrf_token"
                                            value="<?= e($_SESSION["csrf_token"]) ?>">

                                        <input type="hidden"
                                            name="action"
                                            value="select">

                                        <input type="hidden"
                                            name="product_id"
                                            value="<?= (int)$quote["product_id"] ?>">

                                        <button type="submit"
                                            class="broker-task-btn">

                                            Confirm Agreed Quote

                                        </button>

                                    </form>

                                <?php elseif ($finalized): ?>

                                    Another quote confirmed

                                <?php elseif ($rejectedCount > 0): ?>

                                    Borrower disagreement

                                <?php else: ?>

                                    Awaiting borrower agreement
                                    or further action unavailable

                                <?php endif; ?>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                </table>

            </div>

        <?php endif; ?>

        <div class="broker-table-actions">

            <a href="view_application.php?id=<?= (int)$applicationId ?>">
                Back to Application
            </a>

            <a href="dashboard.php">
                Back to Dashboard
            </a>

        </div>

    </main>

</body>

</html>