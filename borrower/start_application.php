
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

// Generate a security token
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$borrowerId = (int)$_SESSION["user_id"];

$errors = [];

// Show a message after creating a draft
$createdId = $_SESSION["created_application_id"] ?? null;
unset($_SESSION["created_application_id"]);

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // Validate the form token
    $token = $_POST["csrf_token"] ?? "";

    if (
        !is_string($token) ||
        !hash_equals($_SESSION["csrf_token"], $token)
    ) {
        $errors[] = "Invalid form submission.";
    }

    if (empty($errors)) {
        try {
            // Connect to PostgreSQL
            require __DIR__ . "/../includes/db.php";

            // Both inserts must succeed together
            $pdo->beginTransaction();

            // Create a new draft application
            $sql = "INSERT INTO mortgage_app.loanapplication
                    (application_status)
                    VALUES ('Draft')
                    RETURNING application_id";

            $stmt = $pdo->query($sql);

            // Get the new application ID
            $applicationId = (int)$stmt->fetchColumn();

            // Connect the borrower to their application
            $sql = "INSERT INTO mortgage_app.submits
                    (borrower_id, application_id)
                    VALUES (:borrower_id, :application_id)";

            $stmt = $pdo->prepare($sql);

            $stmt->execute([
                "borrower_id" => $borrowerId,
                "application_id" => $applicationId
            ]);

            // Save both records
            $pdo->commit();

            // Store confirmation and redirect
            $_SESSION["created_application_id"] = $applicationId;

            header("Location: start_application.php");
            exit;

        } catch (Throwable $e) {

            // Undo both inserts if something fails
            if (isset($pdo) && $pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log($e->getMessage());
            $errors[] = "Unable to start mortgage application.";
        }
    }
}

// Escape output
function e($value) {
    return htmlspecialchars(
        (string)$value,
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

    <title>Start Mortgage Application | SailouMortgage</title>

    <link rel="stylesheet" href="../assets/css/style.css">
</head>

<body class="borrower-form-page">

<main class="borrower-form-card">

    <h2>Start Mortgage Application</h2>

    <p>
        Start a new mortgage application.
        You can save your progress before submitting.
    </p>

    <!-- Display errors -->
    <?php foreach ($errors as $error): ?>

        <p class="borrower-error"><?= e($error) ?></p>

    <?php endforeach; ?>

    <!-- Display confirmation -->
    <?php if ($createdId !== null): ?>

        <p class="borrower-success">
            Draft Application #<?= (int)$createdId ?>
            created successfully!
        </p>

        <div class="borrower-page-actions">

            <a href="edit_application.php?id=<?= (int)$createdId ?>">
                Continue Your Application
            </a>

        </div>

    <?php endif; ?>

    <!-- Application creation form -->
    <form method="post" class="borrower-form">

        <input type="hidden"
               name="csrf_token"
               value="<?= e($_SESSION["csrf_token"]) ?>">

        <button type="submit" class="borrower-submit-btn">
            Start New Application
        </button>

    </form>

    <!-- Page navigation -->
    <div class="borrower-page-actions">

        <a href="my_applications.php">My Applications</a>

        <a href="dashboard.php">Back to Dashboard</a>

    </div>

</main>

</body>
</html>