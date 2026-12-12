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

// Get the logged-in supervisor's ID
$supervisorId = (int)$_SESSION["user_id"];

$brokers = [];
$tasks = [];
$error = "";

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

    // Count tasks assigned to each broker on this team
    // Only count applications supervised by this user
    $sql = "SELECT
                b.broker_id,
                b.first_name,
                b.last_name,

                COUNT(t.task_id) FILTER (
                    WHERE t.task_status = 'Not Started'
                ) AS not_started,

                COUNT(t.task_id) FILTER (
                    WHERE t.task_status = 'In Progress'
                ) AS in_progress,

                COUNT(t.task_id) FILTER (
                    WHERE t.task_status = 'Completed'
                ) AS completed

            FROM mortgage_app.broker AS b

            LEFT JOIN mortgage_app.task AS t
                ON t.assigned_broker_id = b.broker_id
                AND EXISTS (
                    SELECT 1
                    FROM mortgage_app.loanapplication AS a
                    WHERE a.application_id = t.application_id
                    AND a.supervisor_id = :application_supervisor
                )

            WHERE b.supervisor_id = :team_supervisor
            AND b.role = 'broker'

            GROUP BY
                b.broker_id,
                b.first_name,
                b.last_name

            ORDER BY b.first_name, b.last_name";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        "application_supervisor" => $supervisorId,
        "team_supervisor" => $supervisorId
    ]);

    $brokers = $stmt->fetchAll();

    // Retrieve the individual tasks for this team
    $sql = "SELECT
                t.task_id,
                t.description,
                t.due_date,
                t.priority,
                t.task_status,
                t.application_id,
                b.first_name,
                b.last_name

            FROM mortgage_app.task AS t

            JOIN mortgage_app.loanapplication AS a
                ON t.application_id = a.application_id

            JOIN mortgage_app.broker AS b
                ON t.assigned_broker_id = b.broker_id

            WHERE a.supervisor_id = :application_supervisor
            AND b.supervisor_id = :team_supervisor
            AND b.role = 'broker'

            ORDER BY
                t.due_date ASC,
                t.task_id DESC

            LIMIT 100";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        "application_supervisor" => $supervisorId,
        "team_supervisor" => $supervisorId
    ]);

    $tasks = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log($e->getMessage());
    $error = "Unable to retrieve broker tasks.";
}
?>


<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Broker Tasks | SailouMortgage</title>

    <link rel="stylesheet" href="../assets/css/style.css">
</head>

<body class="broker-table-page">

    <main class="broker-table-card">

        <h2>Broker Tasks and Workload</h2>

        <p>Monitor tasks assigned to brokers on your team.</p>

        <!-- Display errors -->
        <?php if ($error): ?>

            <p class="broker-error"><?= e($error) ?></p>

        <?php else: ?>

            <h3>Broker Workload</h3>

            <?php if (empty($brokers)): ?>

                <p>No brokers assigned to your team yet.</p>

            <?php else: ?>

                <!-- Display broker workload -->
                <div class="broker-table-wrapper">

                    <table class="broker-table broker-workload-table">

                        <tr>
                            <th>Broker</th>
                            <th>Not Started</th>
                            <th>In Progress</th>
                            <th>Completed</th>
                            <th>Active Tasks</th>
                        </tr>

                        <?php foreach ($brokers as $broker): ?>

                            <?php
                            // Calculate unfinished tasks
                            $active =
                                (int)$broker["not_started"] +
                                (int)$broker["in_progress"];
                            ?>

                            <tr>

                                <td>
                                    <?= e(
                                        $broker["first_name"] . " " .
                                            $broker["last_name"]
                                    ) ?>
                                </td>

                                <td><?= (int)$broker["not_started"] ?></td>

                                <td><?= (int)$broker["in_progress"] ?></td>

                                <td><?= (int)$broker["completed"] ?></td>

                                <td>
                                    <strong><?= $active ?></strong>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </table>

                </div>

            <?php endif; ?>

            <h3>Assigned Tasks</h3>

            <?php if (empty($tasks)): ?>

                <p>No tasks have been assigned yet.</p>

            <?php else: ?>

                <!-- Display individual tasks -->
                <div class="broker-table-wrapper">

                    <table class="broker-table broker-task-table">

                        <tr>
                            <th>Task ID</th>
                            <th>Application</th>
                            <th>Description</th>
                            <th>Broker</th>
                            <th>Due Date</th>
                            <th>Priority</th>
                            <th>Status</th>
                        </tr>

                        <?php foreach ($tasks as $task): ?>

                            <tr>

                                <td><?= (int)$task["task_id"] ?></td>

                                <td>
                                    #<?= (int)$task["application_id"] ?>
                                </td>

                                <td><?= e($task["description"]) ?></td>

                                <td>
                                    <?= e(
                                        $task["first_name"] . " " .
                                            $task["last_name"]
                                    ) ?>
                                </td>

                                <td><?= e($task["due_date"]) ?></td>

                                <td><?= e($task["priority"]) ?></td>

                                <td><?= e($task["task_status"]) ?></td>

                            </tr>

                        <?php endforeach; ?>

                    </table>

                </div>

                <p>Showing up to 100 tasks.</p>

            <?php endif; ?>

        <?php endif; ?>

        <!-- Page navigation -->
        <div class="broker-table-actions">

            <a href="create_task.php">
                Create and Assign Task
            </a>

            <a href="dashboard.php">
                Back to Dashboard
            </a>

        </div>

    </main>

</body>

</html>