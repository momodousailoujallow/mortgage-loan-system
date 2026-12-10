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
$role = $_SESSION["role"];

// Get the application ID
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

$error = "";

// Safely display information
function e($value) {
    return htmlspecialchars(
        (string)($value ?? ""),
        ENT_QUOTES,
        "UTF-8"
    );
}

try {
    require __DIR__ . "/../includes/db.php";

    $isPost = $_SERVER["REQUEST_METHOD"] === "POST";

    // Start a transaction when modifying data
    if ($isPost) {
        $pdo->beginTransaction();
    }

    // Retrieve application information
    $sql = "SELECT application_id,
                   broker_id,
                   supervisor_id,
                   requested_loan_amount,
                   application_status

            FROM mortgage_app.loanapplication

            WHERE application_id = :application_id
            AND application_status <> 'Draft'";

    // Lock the application during updates
    if ($isPost) {
        $sql .= " FOR UPDATE";
    }

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        "application_id" => $applicationId
    ]);

    $application = $stmt->fetch();

    // Check permission to access this application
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

        http_response_code(404);
        exit("Application not found or access denied.");
    }

    // Only the assigned broker can modify loan quotes
    $canManage =
        (int)$application["broker_id"] === $brokerId &&
        in_array(
            $application["application_status"],
            ["Submitted", "Pending", "Under Review"],
            true
        );

    // Process form submission
    if ($isPost) {

        $token = $_POST["csrf_token"] ?? "";

        // Validate security token and permission
        if (
            !$canManage ||
            !is_string($token) ||
            !hash_equals($_SESSION["csrf_token"], $token)
        ) {
            $pdo->rollBack();
            http_response_code(403);
            exit("Invalid request or access denied.");
        }

        $action = $_POST["action"] ?? "";

        $productId = filter_input(
            INPUT_POST,
            "product_id",
            FILTER_VALIDATE_INT
        );

        if (!$productId || $productId <= 0) {
            $pdo->rollBack();
            exit("Invalid loan product.");
        }

        // Add a new loan quote
        if ($action === "add") {

            // Use the product's base rate and requested loan amount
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
                "loan_amount" =>
                    $application["requested_loan_amount"],
                "product_id" => $productId
            ]);

            if ($stmt->rowCount() !== 1) {
                $pdo->rollBack();
                exit("Product unavailable or already quoted.");
            }

            $message = "Loan quote added successfully!";

        } elseif ($action === "select") {

            // Remove the previous product selection
            $sql = "UPDATE mortgage_app.applicationloanproduct

                    SET is_selected = FALSE

                    WHERE application_id = :application_id";

            $stmt = $pdo->prepare($sql);

            $stmt->execute([
                "application_id" => $applicationId
            ]);

            // Select the requested loan product
            $sql = "UPDATE mortgage_app.applicationloanproduct

                    SET is_selected = TRUE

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

            $message = "Loan product selected successfully!";

        } else {

            $pdo->rollBack();

            http_response_code(400);
            exit("Invalid action.");
        }

        // Save database changes
        $pdo->commit();

        $_SESSION["product_success"] = $message;

        // Return to the loan products page
        header(
            "Location: application_products.php?id=" .
            $applicationId
        );

        exit;
    }

    // Retrieve products that have not been quoted yet
    $sql = "SELECT p.product_id,
                   p.product_name,
                   p.product_type,
                   p.term_years,
                   p.minimum_down_payment,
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

    // Retrieve loan quotes for this application
    $sql = "SELECT q.product_id,
                   p.product_name,
                   p.product_type,
                   p.term_years,
                   p.minimum_down_payment,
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

            WHERE q.application_id = :application_id

            ORDER BY q.is_selected DESC, p.product_name";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        "application_id" => $applicationId
    ]);

    $quotes = $stmt->fetchAll();

} catch (PDOException $e) {

    // Cancel changes if an error occurs
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log($e->getMessage());

    http_response_code(500);
    exit("Unable to manage loan products.");
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Application Loan Quotes | SailouMortgage</title>

    <link rel="stylesheet" href="../assets/css/style.css">
</head>

<body class="broker-table-page">

<main class="broker-table-card">

    <h2>Loan Quotes for Application #<?= (int)$applicationId ?></h2>

    <p>Prepare and manage mortgage loan quotes for this application.</p>

    <!-- Requested loan amount -->
    <section class="broker-app-section">

        <p>
            <strong>Requested Loan Amount:</strong>

            $<?= number_format(
                (float)$application["requested_loan_amount"], 2
            ) ?>
        </p>

    </section>

    <!-- Display success message -->
    <?php if (isset($_SESSION["product_success"])): ?>

        <p class="broker-success">
            <?= e($_SESSION["product_success"]) ?>
        </p>

        <?php unset($_SESSION["product_success"]); ?>

    <?php endif; ?>

    <!-- Add a loan quote -->
    <?php if ($canManage): ?>

        <section class="broker-quote-section">

            <h3>Add Loan Quote</h3>

            <p>Select a loan product to create a quote for this application.</p>

            <form method="post" class="broker-form broker-quote-form">

                <!-- Security token -->
                <input type="hidden"
                       name="csrf_token"
                       value="<?= e($_SESSION["csrf_token"]) ?>">

                <input type="hidden"
                       name="action"
                       value="add">

                <label for="product_id">Loan Product</label>

                <select name="product_id" id="product_id" required>

                    <option value="">Select Loan Product</option>

                    <?php foreach ($products as $product): ?>

                        <option value="<?= (int)$product["product_id"] ?>">

                            <?= e($product["product_name"]) ?>
                            - <?= e($product["base_interest_rate"]) ?>%
                            - <?= e($product["term_years"]) ?> Years

                        </option>

                    <?php endforeach; ?>

                </select>

                <button type="submit" class="broker-submit-btn">
                    Add Quote
                </button>

            </form>

        </section>

    <?php endif; ?>

    <h3>Available Loan Quotes</h3>

    <?php if (empty($quotes)): ?>

        <p>No loan products have been quoted yet.</p>

    <?php else: ?>

        <!-- Display application loan quotes -->
        <div class="broker-table-wrapper">

            <table class="broker-table broker-quote-table">

                <tr>

                    <th>Product</th>
                    <th>Product Type</th>
                    <th>Term</th>
                    <th>Quoted Rate</th>
                    <th>Loan Amount</th>
                    <th>Quote Date</th>
                    <th>Selected</th>
                    <th>Action</th>

                </tr>

                <?php foreach ($quotes as $quote): ?>

                    <tr>

                        <td><?= e($quote["product_name"]) ?></td>

                        <td><?= e($quote["product_type"]) ?></td>

                        <td>
                            <?= e($quote["term_years"]) ?> Years
                        </td>

                        <td>
                            <?= e($quote["quoted_interest_rate"]) ?>%
                        </td>

                        <td>
                            $<?= number_format(
                                (float)$quote["quoted_loan_amount"], 2
                            ) ?>
                        </td>

                        <td><?= e($quote["quoted_date"]) ?></td>

                        <td><?= e($quote["selected"]) ?></td>

                        <td>

                            <?php if ($quote["selected"] === "Yes"): ?>

                                <span class="broker-selected-quote">
                                    Selected
                                </span>

                            <?php elseif ($canManage): ?>

                                <!-- Select a loan quote -->
                                <form method="post"
                                      onsubmit="return confirm('Select this loan quote?');">

                                    <input type="hidden"
                                           name="csrf_token"
                                           value="<?= e($_SESSION["csrf_token"]) ?>">

                                    <input type="hidden"
                                           name="action"
                                           value="select">

                                    <input type="hidden"
                                           name="product_id"
                                           value="<?= (int)$quote["product_id"] ?>">

                                    <button type="submit" class="broker-task-btn">
                                        Select Quote
                                    </button>

                                </form>

                            <?php else: ?>

                                Not Selected

                            <?php endif; ?>

                        </td>

                    </tr>

                <?php endforeach; ?>

            </table>

        </div>

    <?php endif; ?>

    <!-- Page navigation -->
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