<?php
session_start();

// Allow supervisors only
if (
    !isset($_SESSION["user_id"]) ||
    ($_SESSION["role"] ?? "") !== "supervisor"
) {
    header("Location: ../login.php?role=broker");
    exit;
}

// Generate a security token
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$supervisorId = (int)$_SESSION["user_id"];

$errors = [];
$success = $_SESSION["task_success"] ?? "";
unset($_SESSION["task_success"]);

$applications = [];
$brokers = [];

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

    if ($_SERVER["REQUEST_METHOD"] === "POST") {

        // Retrieve the task information
        $description = is_string($_POST["description"] ?? null)
            ? trim($_POST["description"]) : "";

        $dueDate = is_string($_POST["due_date"] ?? null)
            ? trim($_POST["due_date"]) : "";

        $priority = $_POST["priority"] ?? "";

        $applicationId = filter_var(
            $_POST["application_id"] ?? null,
            FILTER_VALIDATE_INT
        );

        $brokerId = filter_var(
            $_POST["broker_id"] ?? null,
            FILTER_VALIDATE_INT
        );

        // Check the security token
        $token = $_POST["csrf_token"] ?? "";

        if (
            !is_string($token) ||
            !hash_equals($_SESSION["csrf_token"], $token)
        ) {
            $errors[] = "Invalid form submission.";
        }

        // Validate the task description
        if ($description === "" || mb_strlen($description) > 255) {
            $errors[] = "Enter a task description (255 characters max).";
        }

        // Validate the due date
        $date = DateTime::createFromFormat("!Y-m-d", $dueDate);

        if (!$date || $date->format("Y-m-d") !== $dueDate) {
            $errors[] = "Enter a valid due date.";
        }

        // Validate the priority
        if (!in_array($priority, ["Low", "Medium", "High"], true)) {
            $errors[] = "Select a valid priority.";
        }

        // Validate the selected IDs
        if (!$applicationId || $applicationId <= 0) {
            $errors[] = "Select a valid application.";
        }

        if (!$brokerId || $brokerId <= 0) {
            $errors[] = "Select a valid broker.";
        }

        if (empty($errors)) {

            // Create a task only if the application
            // belongs to this supervisor and the broker
            // is assigned to this supervisor's team.
            $sql = "INSERT INTO mortgage_app.task
                    (
                        description,
                        due_date,
                        priority,
                        task_status,
                        application_id,
                        assigned_broker_id
                    )

                    SELECT
                        :description,
                        :due_date,
                        :priority,
                        'Not Started',
                        a.application_id,
                        b.broker_id

                    FROM mortgage_app.loanapplication AS a

                    JOIN mortgage_app.broker AS b
                        ON b.broker_id = :broker_id
                        AND b.supervisor_id = :broker_supervisor_id
                        AND b.role = 'broker'

                    WHERE a.application_id = :application_id
                    AND a.supervisor_id = :application_supervisor_id
                    AND a.application_status IN (
                        'Pending', 'Submitted', 'Under Review'
                    )

                    RETURNING task_id";

            $stmt = $pdo->prepare($sql);

            $stmt->execute([
                "description" => $description,
                "due_date" => $dueDate,
                "priority" => $priority,
                "broker_id" => $brokerId,
                "broker_supervisor_id" => $supervisorId,
                "application_id" => $applicationId,
                "application_supervisor_id" => $supervisorId
            ]);

            // Confirm the task was created
            if ($stmt->fetchColumn()) {

                $stmt->closeCursor();

                require_once __DIR__ . "/../includes/notification_helpers.php";

                // Notify the assigned broker
                $emailSent = notifyAssignedBroker(
                    $pdo,
                    $brokerId,
                    $supervisorId,
                    "New Task Assigned",

                    "Your supervisor has assigned you a new task "
                        . "for mortgage application #" . $applicationId . ".\n\n"

                        . "Priority: " . $priority . "\n"
                        . "Due Date: " . $dueDate . "\n\n"

                        . "Please log in to your broker dashboard "
                        . "to view the task details."
                );

                // Store the success message
                $_SESSION["task_success"] =
                    "Task created and assigned successfully!";

                if ($emailSent) {

                    $_SESSION["task_success"] .=
                        " Email notification sent.";
                } else {

                    $_SESSION["task_success"] .=
                        " However, the email notification could not be sent.";
                }

                header("Location: create_task.php");
                exit;
            } else {

                $errors[] =
                    "Unable to assign task. Check the application and broker.";
            }
        }
    }

    // Get applications supervised by this user
    $sql = "SELECT application_id, application_status
            FROM mortgage_app.loanapplication
            WHERE supervisor_id = :supervisor_id
            AND application_status IN (
                'Pending', 'Submitted', 'Under Review'
            )
            ORDER BY application_id DESC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute(["supervisor_id" => $supervisorId]);
    $applications = $stmt->fetchAll();

    // Get brokers assigned to this supervisor
    $sql = "SELECT broker_id, first_name, last_name
            FROM mortgage_app.broker
            WHERE supervisor_id = :supervisor_id
            AND role = 'broker'
            ORDER BY first_name, last_name";

    $stmt = $pdo->prepare($sql);
    $stmt->execute(["supervisor_id" => $supervisorId]);
    $brokers = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log($e->getMessage());
    $errors[] = "Unable to load or create task.";
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Create Task | SailouMortgage</title>

    <link rel="stylesheet" href="../assets/css/style.css">
</head>

<body class="broker-form-page">

    <main class="broker-form-card">

        <h2>Create and Assign Task</h2>

        <p>Assign a mortgage-related task to a broker on your team.</p>

        <!-- Display errors -->
        <?php foreach ($errors as $error): ?>

            <p class="broker-error"><?= e($error) ?></p>

        <?php endforeach; ?>

        <!-- Display success message -->
        <?php if ($success): ?>

            <p class="broker-success"><?= e($success) ?></p>

        <?php endif; ?>

        <?php if (empty($applications)): ?>

            <p>No applications available for task assignment yet.</p>

        <?php elseif (empty($brokers)): ?>

            <p>No brokers are assigned to your team yet.</p>

        <?php else: ?>

            <!-- Task assignment form -->
            <form method="post" class="broker-form broker-task-form">

                <!-- Security token -->
                <input type="hidden"
                    name="csrf_token"
                    value="<?= e($_SESSION["csrf_token"]) ?>">

                <!-- Select application -->
                <label for="application_id">Loan Application</label>

                <select id="application_id"
                    name="application_id"
                    required>

                    <option value="">Choose Application</option>

                    <?php foreach ($applications as $application): ?>

                        <option value="<?= (int)$application["application_id"] ?>">

                            Application #<?= (int)$application["application_id"] ?>
                            - <?= e($application["application_status"]) ?>

                        </option>

                    <?php endforeach; ?>

                </select>

                <!-- Select broker -->
                <label for="broker_id">Assign to Broker</label>

                <select id="broker_id"
                    name="broker_id"
                    required>

                    <option value="">Choose Broker</option>

                    <?php foreach ($brokers as $broker): ?>

                        <option value="<?= (int)$broker["broker_id"] ?>">

                            <?= e(
                                $broker["first_name"] . " " .
                                    $broker["last_name"]
                            ) ?>

                        </option>

                    <?php endforeach; ?>

                </select>

                <!-- Task description -->
                <label for="description">Task Description</label>

                <textarea id="description"
                    name="description"
                    maxlength="255"
                    placeholder="Describe the task to be completed"
                    required></textarea>

                <!-- Due date -->
                <label for="due_date">Due Date</label>

                <input type="date"
                    id="due_date"
                    name="due_date"
                    required>

                <!-- Task priority -->
                <label for="priority">Priority</label>

                <select id="priority"
                    name="priority"
                    required>

                    <option value="">Choose Priority</option>
                    <option value="Low">Low</option>
                    <option value="Medium">Medium</option>
                    <option value="High">High</option>

                </select>

                <button type="submit" class="broker-submit-btn">
                    Create and Assign Task
                </button>

            </form>

        <?php endif; ?>

        <!-- Page navigation -->
        <p>
            <a href="view_tasks.php" class="broker-back-btn">
                View Broker Tasks
            </a>
        </p>

        <a href="dashboard.php" class="broker-back-btn">
            Back to Dashboard
        </a>

    </main>

</body>

</html>