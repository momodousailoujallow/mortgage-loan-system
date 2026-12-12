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

$tasks = [];
$error = "";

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

    // Process task status updates
    if ($_SERVER["REQUEST_METHOD"] === "POST") {

        $token = $_POST["csrf_token"] ?? "";

        if (
            !is_string($token) ||
            !hash_equals($_SESSION["csrf_token"], $token)
        ) {
            http_response_code(403);
            exit("Invalid security token.");
        }

        $taskId = filter_input(
            INPUT_POST,
            "task_id",
            FILTER_VALIDATE_INT
        );

        $currentStatus = $_POST["current_status"] ?? "";

        // Define allowed task status transitions
        $transitions = [
            "Not Started" => "In Progress",
            "In Progress" => "Completed"
        ];

        if (
            !$taskId ||
            $taskId <= 0 ||
            !is_string($currentStatus) ||
            !isset($transitions[$currentStatus])
        ) {
            http_response_code(400);
            exit("Invalid task update.");
        }

        $newStatus = $transitions[$currentStatus];

        // Update only the logged-in broker's task
        $sql = "UPDATE mortgage_app.task

                SET task_status = :new_status,

                    completion_date = CASE
                        WHEN :completion_status = 'Completed'
                        THEN CURRENT_DATE
                        ELSE NULL
                    END

                WHERE task_id = :task_id
                AND assigned_broker_id = :broker_id
                AND task_status = :current_status";

        $stmt = $pdo->prepare($sql);

        $stmt->execute([
            "new_status" => $newStatus,
            "completion_status" => $newStatus,
            "task_id" => $taskId,
            "broker_id" => $brokerId,
            "current_status" => $currentStatus
        ]);

        if ($stmt->rowCount() === 1) {

            $_SESSION["task_success"] =
                "Task updated successfully!";

            header("Location: my_tasks.php");
            exit;
        } else {
            $error = "Task unavailable or already updated.";
        }
    }

    // Retrieve tasks assigned to this broker
    $sql = "SELECT task_id,
                   application_id,
                   description,
                   due_date,
                   priority,
                   task_status,
                   completion_date

            FROM mortgage_app.task

            WHERE assigned_broker_id = :broker_id

            ORDER BY due_date ASC, task_id ASC";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        "broker_id" => $brokerId
    ]);

    $tasks = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log($e->getMessage());
    $error = "Unable to retrieve or update tasks.";
}
?>


<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>My Tasks | SailouMortgage</title>

    <link rel="stylesheet" href="../assets/css/style.css">
</head>

<body class="broker-table-page">

    <main class="broker-table-card">

        <h2>My Assigned Tasks</h2>

        <p>View and manage your assigned tasks.</p>

        <!-- Display success message -->
        <?php if (isset($_SESSION["task_success"])): ?>

            <p class="broker-success">
                <?= e($_SESSION["task_success"]) ?>
            </p>

            <?php unset($_SESSION["task_success"]); ?>

        <?php endif; ?>

        <!-- Display errors -->
        <?php if ($error): ?>

            <p class="broker-error"><?= e($error) ?></p>

        <?php elseif (empty($tasks)): ?>

            <p>No tasks have been assigned to you yet.</p>

        <?php else: ?>

            <!-- Display assigned tasks -->
            <div class="broker-table-wrapper">

                <table class="broker-table broker-task-table">

                    <tr>
                        <th>Task ID</th>
                        <th>Application ID</th>
                        <th>Description</th>
                        <th>Priority</th>
                        <th>Due Date</th>
                        <th>Status</th>
                        <th>Completion Date</th>
                        <th>Action</th>
                    </tr>

                    <?php foreach ($tasks as $task): ?>

                        <tr>

                            <td><?= (int)$task["task_id"] ?></td>

                            <td><?= (int)$task["application_id"] ?></td>

                            <td><?= e($task["description"]) ?></td>

                            <td><?= e($task["priority"]) ?></td>

                            <td><?= e($task["due_date"]) ?></td>

                            <td><?= e($task["task_status"]) ?></td>

                            <td>
                                <?= e(
                                    $task["completion_date"] ?? "Not completed"
                                ) ?>
                            </td>

                            <td>

                                <?php if ($task["task_status"] !== "Completed"): ?>

                                    <!-- Update task progress -->
                                    <form method="post">

                                        <input type="hidden"
                                            name="csrf_token"
                                            value="<?= e($_SESSION["csrf_token"]) ?>">

                                        <input type="hidden"
                                            name="task_id"
                                            value="<?= (int)$task["task_id"] ?>">

                                        <input type="hidden"
                                            name="current_status"
                                            value="<?= e($task["task_status"]) ?>">

                                        <button type="submit" class="broker-task-btn">

                                            <?php if ($task["task_status"] === "Not Started"): ?>

                                                Start Task

                                            <?php else: ?>

                                                Complete Task

                                            <?php endif; ?>

                                        </button>

                                    </form>

                                <?php else: ?>

                                    <strong>Completed</strong>

                                <?php endif; ?>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                </table>

            </div>

        <?php endif; ?>

        <!-- Page navigation -->
        <div class="broker-table-actions">

            <a href="dashboard.php">
                Back to Dashboard
            </a>

        </div>

    </main>

</body>

</html>