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

// Generate the security token
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$borrowerId = (int)$_SESSION["user_id"];
$errors = [];
$success = ($_GET["saved"] ?? "") === "1";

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

    // Retrieve the application only if it belongs
    // to the logged-in borrower and is still a draft
    $sql = "SELECT
                a.application_id,
                a.application_date,
                a.requested_loan_amount,
                a.expected_closing_date,
                a.property_id

            FROM mortgage_app.loanapplication AS a

            JOIN mortgage_app.submits AS s
                ON a.application_id = s.application_id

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

    // Process form submission
    if ($_SERVER["REQUEST_METHOD"] === "POST") {

        // Validate the security token
        $token = $_POST["csrf_token"] ?? "";

        if (
            !is_string($token) ||
            !hash_equals($_SESSION["csrf_token"], $token)
        ) {
            $errors[] = "Invalid form submission.";
        }

        // Retrieve form values
        $amountInput = $_POST["requested_loan_amount"] ?? "";
        $dateInput = $_POST["expected_closing_date"] ?? "";

        $amount = is_string($amountInput)
            ? trim($amountInput) : "";

        $closingDate = is_string($dateInput)
            ? trim($dateInput) : "";


        // Keep form information if validation fails
        $application["requested_loan_amount"] = $amount;
        $application["expected_closing_date"] = $closingDate;

        // Validate loan amount when entered
        if ($amount !== "" && (
            !preg_match('/^\d{1,10}(\.\d{1,2})?$/D', $amount) ||
            (float)$amount <= 0
        )) {
            $errors[] = "Enter a valid positive loan amount.";
        }

        // Validate expected closing date when entered
        if ($closingDate !== "") {
            $date = DateTime::createFromFormat(
                "!Y-m-d",
                $closingDate
            );

            if (
                !$date ||
                $date->format("Y-m-d") !== $closingDate ||
                $closingDate < $application["application_date"]
            ) {
                $errors[] = "Enter a valid closing date on or after the application date.";
            }
        }

        // Continue only if validation passed
        if (empty($errors)) {

            // Save information only while this application
            // belongs to the borrower and remains a draft
            // Save the loan details without changing the property
            $sql = "UPDATE mortgage_app.loanapplication AS a

                    SET requested_loan_amount = :amount,
                        expected_closing_date = :closing_date


                    WHERE a.application_id = :application_id
                    AND a.application_status = 'Draft'

                    AND EXISTS (
                        SELECT 1
                        FROM mortgage_app.submits AS s
                        WHERE s.application_id = a.application_id
                        AND s.borrower_id = :borrower_id
                    )

                    RETURNING a.application_id";

            $stmt = $pdo->prepare($sql);

            $stmt->execute([
                "amount" => $amount !== "" ? $amount : null,
                "closing_date" =>
                $closingDate !== "" ? $closingDate : null,
                "application_id" => $applicationId,
                "borrower_id" => $borrowerId
            ]);

            if ($stmt->fetchColumn()) {

                // Redirect after successfully saving
                header(
                    "Location: edit_application.php?id=" .
                        $applicationId . "&saved=1"
                );
                exit;
            } else {
                $errors[] = "This draft is no longer available for editing.";
            }
        }
    }
} catch (PDOException $e) {
    error_log($e->getMessage());
    http_response_code(500);
    exit("Unable to load or save application.");
}
?>



<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Edit Application | SailouMortgage</title>

    <link rel="stylesheet" href="../assets/css/style.css">
</head>

<body class="borrower-form-page">

    <main class="borrower-form-card">

        <h2>Edit Draft Application #<?= (int)$applicationId ?></h2>

        <p>Enter your mortgage information and save your progress.</p>

        <!-- Display validation errors -->
        <?php foreach ($errors as $error): ?>

            <p class="borrower-error"><?= e($error) ?></p>

        <?php endforeach; ?>

        <!-- Display success message -->
        <?php if ($success): ?>

            <p class="borrower-success">
                Draft application saved successfully!
            </p>

        <?php endif; ?>

        <!-- Property information -->
        <section class="borrower-app-section">

            <h3>Property Information</h3>

            <?php if ($application["property_id"] !== null): ?>

                <p>A property is already linked to this application.</p>

            <?php else: ?>

                <p>No property has been added yet.</p>

            <?php endif; ?>

            <a href="add_application_property.php?id=<?= (int)$applicationId ?>">
                Enter New Property Information
            </a>

        </section>

        <!-- Application form -->
        <form method="post" class="borrower-form borrower-app-form">

            <!-- Security token -->
            <input type="hidden"
                name="csrf_token"
                value="<?= e($_SESSION["csrf_token"]) ?>">

            <h3>Loan Information</h3>

            <label for="requested_loan_amount">
                Requested Loan Amount ($)
            </label>

            <input type="number"
                id="requested_loan_amount"
                name="requested_loan_amount"
                min="0.01"
                max="9999999999.99"
                step="0.01"
                value="<?= e($application["requested_loan_amount"]) ?>">

            <label for="expected_closing_date">
                Expected Closing Date
            </label>

            <input type="date"
                id="expected_closing_date"
                name="expected_closing_date"
                min="<?= e($application["application_date"]) ?>"
                value="<?= e($application["expected_closing_date"]) ?>">

            <button type="submit" class="borrower-submit-btn">
                Save Draft
            </button>

        </form>

        <p>Remember to save your changes before reviewing your application.</p>

        <!-- Page navigation -->
        <div class="borrower-page-actions">

            <a href="review_application.php?id=<?= (int)$applicationId ?>">
                Review Saved Draft
            </a>

            <a href="my_applications.php">My Applications</a>

            <a href="dashboard.php">Back to Dashboard</a>

        </div>

    </main>

</body>

</html>