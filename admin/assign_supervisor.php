<?php
session_start();

// Only administrators can access this page
if (
    !isset($_SESSION["user_id"]) ||
    ($_SESSION["role"] ?? "") !== "admin"
) {
    header("Location: ../login.php?role=broker");
    exit;
}

// Connect to PostgreSQL
require __DIR__ . "/../includes/db.php";

// Get all regular brokers
$sql = "SELECT broker_id, first_name, last_name
        FROM mortgage_app.broker
        WHERE role = 'broker'
        ORDER BY first_name";

$brokers = $pdo->query($sql)->fetchAll();

// Get all supervisors
$sql = "SELECT broker_id, first_name, last_name
        FROM mortgage_app.broker
        WHERE role = 'supervisor'
        ORDER BY first_name";

$supervisors = $pdo->query($sql)->fetchAll();

// Generate form security token
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$errors = [];
$success = isset($_GET["success"]);

// Process the assignment form
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $brokerId = filter_var($_POST["broker_id"] ?? null, FILTER_VALIDATE_INT);
    $supervisorId = filter_var($_POST["supervisor_id"] ?? null, FILTER_VALIDATE_INT);

    // Validate the security token
    if (!hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"] ?? "")) {
        $errors[] = "Invalid form submission.";
    } elseif (!$brokerId || !$supervisorId) {
        $errors[] = "Please select a broker and supervisor.";
    } else {
        try {
            // Assign only a valid supervisor to a regular broker
            $sql = "UPDATE mortgage_app.broker
                    SET supervisor_id = :supervisor_id
                    WHERE broker_id = :broker_id
                    AND role = 'broker'
                    AND EXISTS (
                        SELECT 1 FROM mortgage_app.broker
                        WHERE broker_id = :check_id
                        AND role = 'supervisor'
                    )
                    RETURNING broker_id";

            $stmt = $pdo->prepare($sql);

            $stmt->execute([
                "supervisor_id" => $supervisorId,
                "broker_id" => $brokerId,
                "check_id" => $supervisorId
            ]);

            if ($stmt->fetchColumn()) {
                header("Location: assign_supervisor.php?success=1");
                exit;
            }

            $errors[] = "Assignment failed. Check the selected accounts.";
        } catch (PDOException $e) {
            error_log($e->getMessage());
            $errors[] = "Unable to assign supervisor.";
        }
    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport"
        content="width=device-width, initial-scale=1.0">

    <title>Assign Supervisor | SailouMortgage</title>

    <link rel="stylesheet" href="../assets/css/style.css">
</head>

<body class="admin-form-page">

    <main class="admin-form-card">

        <h1>Assign Supervisor</h1>

        <p>Select a broker and assign them to a supervisor.</p>

        <!-- Display errors -->
        <?php foreach ($errors as $error): ?>

            <p class="admin-error">
                <?= htmlspecialchars($error, ENT_QUOTES, "UTF-8") ?>
            </p>

        <?php endforeach; ?>

        <!-- Display success message -->
        <?php if ($success): ?>

            <p class="admin-success">
                Supervisor assigned successfully!
            </p>

        <?php endif; ?>

        <form method="post" class="admin-form admin-supervisor-form">

            <!-- Security token -->
            <input type="hidden" name="csrf_token"
                value="<?= htmlspecialchars($_SESSION["csrf_token"], ENT_QUOTES, "UTF-8") ?>">

            <!-- Select a broker -->
            <label for="broker_id">Select Broker</label>

            <select name="broker_id" id="broker_id" required>

                <option value="">Choose Broker</option>

                <?php foreach ($brokers as $broker): ?>

                    <option value="<?= (int)$broker["broker_id"] ?>">

                        <?= htmlspecialchars(
                            $broker["first_name"] . " " .
                                $broker["last_name"],
                            ENT_QUOTES,
                            "UTF-8"
                        ) ?>

                    </option>

                <?php endforeach; ?>

            </select>

            <!-- Select a supervisor -->
            <label for="supervisor_id">Select Supervisor</label>

            <select name="supervisor_id" id="supervisor_id" required>

                <option value="">Choose Supervisor</option>

                <?php foreach ($supervisors as $supervisor): ?>

                    <option value="<?= (int)$supervisor["broker_id"] ?>">

                        <?= htmlspecialchars(
                            $supervisor["first_name"] . " " .
                                $supervisor["last_name"],
                            ENT_QUOTES,
                            "UTF-8"
                        ) ?>

                    </option>

                <?php endforeach; ?>

            </select>

            <button type="submit" class="admin-submit-btn">
                Assign Supervisor
            </button>

        </form>

        <a href="dashboard.php" class="admin-back-btn">
            Back to Dashboard
        </a>

    </main>

</body>

</html>