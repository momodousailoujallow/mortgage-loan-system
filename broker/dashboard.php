<?php
// Start the session
session_start();

// Allow brokers and supervisors only
if (
    !isset($_SESSION["user_id"]) ||
    !in_array($_SESSION["role"] ?? "", ["broker", "supervisor"], true)
) {
    header("Location: ../login.php?role=broker");
    exit;
}

// Get the logged-in user's information
$firstName = $_SESSION["first_name"] ?? "Broker";
$role = $_SESSION["role"];

$isSupervisor = $role === "supervisor";

$dashboardTitle = $isSupervisor
    ? "Supervisor Dashboard"
    : "Broker Dashboard";

// Generate a security token for logout
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

// Retrieve dashboard statistics
require __DIR__ . "/../includes/dashboard_stats.php";
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title><?= $dashboardTitle ?> | SailouMortgage</title>

    <link rel="stylesheet" href="../assets/css/style.css">
</head>

<body class="broker-dashboard">

    <!-- Sidebar navigation -->
    <aside class="broker-sidebar">

        <h2>SailouMortgage</h2>

        <p>
            <?= $isSupervisor ? "Supervisor Portal" : "Broker Portal" ?>
        </p>

        <nav class="broker-navigation">

            <a href="dashboard.php">Dashboard</a>

            <a href="../my_profile.php">My Profile</a>

            <a href="assigned_applications.php">
                My Applications
            </a>

            <a href="my_tasks.php">My Tasks</a>

            <!-- Supervisor navigation -->
            <?php if ($isSupervisor): ?>

                <a href="view_brokers.php">My Brokers</a>

                <a href="view_applications.php">
                    Supervised Applications
                </a>

                <a href="assign_application.php">
                    Assign Application
                </a>

                <a href="create_task.php">Assign Task</a>

                <a href="view_tasks.php">Broker Workload</a>

            <?php endif; ?>

        </nav>

        <!-- Secure logout -->
        <form action="../logout.php" method="post">

            <input type="hidden"
                name="csrf_token"
                value="<?= htmlspecialchars(
                            $_SESSION["csrf_token"],
                            ENT_QUOTES,
                            "UTF-8"
                        ) ?>">

            <button type="submit" class="broker-logout-btn">
                Logout
            </button>

        </form>

    </aside>

    <!-- Dashboard content -->
    <main class="broker-dashboard-content">

        <h1><?= $dashboardTitle ?></h1>

        <p>
            Welcome back,
            <?= htmlspecialchars($firstName, ENT_QUOTES, "UTF-8") ?>!
        </p>

        <!-- Display dashboard statistics -->
        <h2>My Overview</h2>

        <?php if ($statsError): ?>

            <p class="dashboard-stats-error">
                <?= htmlspecialchars($statsError, ENT_QUOTES, "UTF-8") ?>
            </p>

        <?php else: ?>

            <div class="dashboard-stats-grid">

                <?php foreach ($dashboardStats as $label => $total): ?>

                    <div class="dashboard-stat-card">

                        <h3>
                            <?= htmlspecialchars($label, ENT_QUOTES, "UTF-8") ?>
                        </h3>

                        <p class="dashboard-stat-number">
                            <?= (int)$total ?>
                        </p>

                    </div>

                <?php endforeach; ?>

            </div>

        <?php endif; ?>

        <h2>Broker Activities</h2>

        <div class="broker-dashboard-grid">

            <!-- Assigned applications -->
            <div class="broker-dashboard-card">

                <h3>My Applications</h3>

                <p>
                    View assigned mortgage applications,
                    review borrower information and update
                    application status.
                </p>

                <a href="assigned_applications.php">
                    View Assigned Applications
                </a>

            </div>

            <!-- Application documents and loan quotes -->
            <div class="broker-dashboard-card">

                <h3>Documents and Loan Quotes</h3>

                <p>
                    Open an assigned application to request,
                    review and verify documents or manage
                    mortgage loan quotes.
                </p>

                <a href="assigned_applications.php">
                    Manage Applications
                </a>

            </div>

            <!-- Assigned tasks -->
            <div class="broker-dashboard-card">

                <h3>My Tasks</h3>

                <p>
                    View assigned tasks, manage deadlines
                    and update your task progress.
                </p>

                <a href="my_tasks.php">View My Tasks</a>

            </div>

        </div>

        <!-- Supervisor activities -->
        <?php if ($isSupervisor): ?>

            <h2>Supervisor Activities</h2>

            <div class="broker-dashboard-grid">

                <div class="broker-dashboard-card">

                    <h3>Broker Management</h3>

                    <p>
                        View brokers assigned to your team.
                    </p>

                    <a href="view_brokers.php">
                        View My Brokers
                    </a>

                </div>

                <div class="broker-dashboard-card">

                    <h3>Supervised Applications</h3>

                    <p>
                        Monitor mortgage applications
                        assigned to your supervision.
                    </p>

                    <a href="view_applications.php">
                        View Applications
                    </a>

                    <a href="assign_application.php">
                        Assign Application
                    </a>

                </div>

                <div class="broker-dashboard-card">

                    <h3>Task Management</h3>

                    <p>
                        Assign tasks to brokers and monitor
                        their workload and progress.
                    </p>

                    <a href="create_task.php">
                        Create and Assign Task
                    </a>

                    <a href="view_tasks.php">
                        View Broker Workload
                    </a>

                </div>

            </div>

        <?php endif; ?>

    </main>

</body>

</html>