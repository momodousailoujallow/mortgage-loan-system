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

// Generate a security token
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

// Validate the application ID
$applicationId = filter_input(
    INPUT_GET,
    "id",
    FILTER_VALIDATE_INT
);

if (!$applicationId || $applicationId <= 0) {
    http_response_code(400);
    exit("Invalid application ID.");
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

    // Retrieve application and property information
    $sql = "SELECT
                a.application_id,
                a.application_type,
                a.broker_id,
                a.application_date,
                a.application_status,
                a.requested_loan_amount,
                a.expected_closing_date,
                a.actual_closing_date,
                p.street_address,
                p.city,
                p.state,
                p.zip_code,
                p.property_type,
                p.estimated_value

            FROM mortgage_app.loanapplication AS a

            JOIN mortgage_app.property AS p
                ON a.property_id = p.property_id

            WHERE a.application_id = :application_id
            AND a.application_status <> 'Draft'";

    // Supervisors can review applications they oversee
    if ($role === "supervisor") {

        $sql .= " AND (a.broker_id = :broker_id
                   OR a.supervisor_id = :supervisor_id)";

        $params = [
            "application_id" => $applicationId,
            "broker_id" => $brokerId,
            "supervisor_id" => $brokerId
        ];
    } else {

        $sql .= " AND a.broker_id = :broker_id";

        $params = [
            "application_id" => $applicationId,
            "broker_id" => $brokerId
        ];
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    $application = $stmt->fetch();

    if (!$application) {
        http_response_code(404);
        exit("Application not found or access denied.");
    }

    // Retrieve all borrowers participating in the application
    $sql = "SELECT
                b.borrower_id,
                b.first_name,
                b.last_name,
                b.email,
                b.phone,
                b.employment_status,

                CASE WHEN s.is_primary
                    THEN 'Primary Borrower'
                    ELSE 'Co-Borrower'
                END AS borrower_role

            FROM mortgage_app.borrower AS b

            JOIN mortgage_app.submits AS s
                ON b.borrower_id = s.borrower_id

            JOIN mortgage_app.loanapplication AS a
                ON s.application_id = a.application_id

            WHERE a.application_id = :application_id
            AND a.application_status <> 'Draft'";

    // Confirm staff access
    if ($role === "supervisor") {

        $sql .= " AND (a.broker_id = :broker_id
                   OR a.supervisor_id = :supervisor_id)";
    } else {

        $sql .= " AND a.broker_id = :broker_id";
    }

    // Display the primary borrower first
    $sql .= " ORDER BY s.is_primary DESC, b.borrower_id";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    $borrowers = $stmt->fetchAll();
} catch (PDOException $e) {

    error_log($e->getMessage());

    http_response_code(500);
    exit("Unable to retrieve application details.");
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">

    <meta name="viewport"
        content="width=device-width, initial-scale=1.0">

    <title>Application Details | SailouMortgage</title>

    <link rel="stylesheet" href="../assets/css/style.css">
</head>

<body class="broker-table-page">

    <main class="broker-table-card">

        <h2>Mortgage Application #<?= (int)$applicationId ?></h2>

        <p>Review and manage mortgage application information.</p>

        <!-- Display success message -->
        <?php if (isset($_SESSION["application_status_message"])): ?>

            <p class="broker-success">
                <?= e($_SESSION["application_status_message"]) ?>
            </p>

            <?php unset($_SESSION["application_status_message"]); ?>

        <?php endif; ?>

        <div class="broker-app-details">

            <!-- Application information -->
            <section class="broker-app-section">

                <h3>Application Information</h3>

                <p>
                    <strong>Application Type:</strong>
                    <?= e($application["application_type"]) ?>
                </p>

                <p>
                    <strong>Total Borrowers:</strong>
                    <?= count($borrowers) ?>
                </p>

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
                    $<?= number_format(
                            (float)$application["requested_loan_amount"],
                            2
                        ) ?>
                </p>

                <p>
                    <strong>Expected Closing Date:</strong>
                    <?= e($application["expected_closing_date"]) ?>
                </p>

                <?php if ($application["actual_closing_date"] !== null): ?>

                    <p>
                        <strong>Actual Closing Date:</strong>
                        <?= e($application["actual_closing_date"]) ?>
                    </p>

                <?php endif; ?>

            </section>

            <!-- Property information -->
            <section class="broker-app-section">

                <h3>Property Information</h3>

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

            </section>

            <!-- Display all participating borrowers -->
            <?php foreach ($borrowers as $borrower): ?>

                <section class="broker-app-section">

                    <h3><?= e($borrower["borrower_role"]) ?></h3>

                    <p>
                        <strong>Borrower ID:</strong>
                        <?= (int)$borrower["borrower_id"] ?>
                    </p>

                    <p>
                        <strong>Full Name:</strong>
                        <?= e($borrower["first_name"]) ?>
                        <?= e($borrower["last_name"]) ?>
                    </p>

                    <p>
                        <strong>Email:</strong>
                        <?= e($borrower["email"]) ?>
                    </p>

                    <p>
                        <strong>Phone:</strong>
                        <?= e($borrower["phone"] ?: "Not provided") ?>
                    </p>

                    <p>
                        <strong>Employment Status:</strong>
                        <?= e($borrower["employment_status"] ?: "Not provided") ?>
                    </p>

                </section>

            <?php endforeach; ?>

            <!-- Only assigned staff can update the application status -->
            <?php if ((int)$application["broker_id"] === $brokerId): ?>

                <?php
                $transitions = [
                    "Pending" => ["Under Review"],
                    "Submitted" => ["Under Review"],
                    "Under Review" => ["Approved", "Denied"]
                ];

                $currentStatus = $application["application_status"];

                $availableStatuses = $transitions[$currentStatus] ?? [];
                ?>

                <?php if (!empty($availableStatuses)): ?>

                    <section class="broker-app-section">

                        <h3>Update Application Status</h3>

                        <p>
                            <strong>Application ID:</strong>
                            #<?= (int)$applicationId ?>
                        </p>

                        <p>
                            <strong>Borrower(s):</strong>

                            <?php foreach ($borrowers as $borrower): ?>

                                <?= e($borrower["first_name"]) ?>
                                <?= e($borrower["last_name"]) ?>

                                (<?= e($borrower["borrower_role"]) ?>)

                                <br>

                            <?php endforeach; ?>
                        </p>

                        <p>
                            <strong>Current Status:</strong>
                            <?= e($currentStatus) ?>
                        </p>

                        <form action="update_application_status.php"
                            method="post"
                            class="broker-form broker-app-status-form"
                            onsubmit="return confirm('Update application status?');">

                            <input type="hidden"
                                name="csrf_token"
                                value="<?= e($_SESSION["csrf_token"]) ?>">

                            <input type="hidden"
                                name="application_id"
                                value="<?= (int)$applicationId ?>">

                            <input type="hidden"
                                name="current_status"
                                value="<?= e($currentStatus) ?>">

                            <label for="new_status">New Status</label>

                            <select name="new_status"
                                id="new_status"
                                required>

                                <option value="" disabled selected>
                                    Select New Status
                                </option>

                                <?php foreach ($availableStatuses as $status): ?>

                                    <option value="<?= e($status) ?>">
                                        <?= e($status) ?>
                                    </option>

                                <?php endforeach; ?>

                            </select>

                            <button type="submit" class="broker-submit-btn">
                                Update Status
                            </button>

                        </form>

                    </section>

                <?php endif; ?>

            <?php endif; ?>

        </div>

        <!-- Application management -->
        <h3>Application Management</h3>

        <div class="broker-app-actions">

            <a href="application_documents.php?id=<?= (int)$applicationId ?>">
                Manage Application Documents
            </a>

            <a href="application_products.php?id=<?= (int)$applicationId ?>">
                Manage Loan Quotes
            </a>

        </div>

        <!-- Close an approved application -->
        <?php if (
            $application["application_status"] === "Approved" &&
            (int)$application["broker_id"] === $brokerId
        ): ?>

            <section class="broker-close-section">

                <h3>Close Application</h3>

                <p>
                    All requested documents must be verified.
                    Every participating borrower must accept the same
                    loan quote, and authorized staff must confirm it
                    before closing the application.
                    Once closed, the application cannot be reopened.
                </p>

                <form action="close_application.php"
                    method="post"
                    class="broker-form broker-close-form"
                    onsubmit="return confirm('Are you sure you want to close this application?');">

                    <input type="hidden"
                        name="csrf_token"
                        value="<?= e($_SESSION["csrf_token"]) ?>">

                    <input type="hidden"
                        name="application_id"
                        value="<?= (int)$applicationId ?>">

                    <button type="submit" class="broker-submit-btn">
                        Close Application
                    </button>

                </form>

            </section>

        <?php endif; ?>

        <!-- Page navigation -->
        <div class="broker-table-actions">

            <a href="assigned_applications.php">
                Back to My Applications
            </a>

            <?php if ($role === "supervisor"): ?>

                <a href="view_applications.php">
                    Back to Supervised Applications
                </a>

            <?php endif; ?>

            <a href="dashboard.php">
                Back to Dashboard
            </a>

        </div>

    </main>

</body>

</html>