<?php
session_start();

// Only logged-in borrowers can access this page
if (
    !isset($_SESSION["user_id"]) ||
    ($_SESSION["role"] ?? "") !== "borrower"
) {

    header("Location: ../login.php?role=borrower");
    exit;
}

// Get the borrower's name
$firstName = $_SESSION["first_name"];

// Retrieve dashboard statistics
require __DIR__ . "/../includes/dashboard_stats.php";
?>



<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Borrower Dashboard | SailouMortgage</title>

    <link rel="stylesheet" href="../assets/css/style.css">
</head>

<body class="borrower-dashboard">

    <!-- Sidebar navigation -->
    <aside class="borrower-sidebar">

        <h2>SailouMortgage</h2>

        <p>Borrower Portal</p>

        <nav class="borrower-navigation">

            <a href="dashboard.php">Dashboard</a>

            <a href="../my_profile.php">My Profile</a>

            <a href="start_application.php">Start New Application</a>

            <a href="my_applications.php">My Applications</a>

            <a href="my_invitations.php">My Invitations</a>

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

            <button type="submit" class="borrower-logout-btn">
                Logout
            </button>

        </form>

    </aside>

    <!-- Dashboard content -->
    <main class="borrower-dashboard-content">

        <h1>Borrower Dashboard</h1>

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

        <h2>My Mortgage Activities</h2>

        <div class="borrower-dashboard-grid">

            <!-- Start an application -->
            <div class="borrower-dashboard-card">

                <h3>Apply for a Mortgage</h3>

                <p>
                    Start a new mortgage application and enter
                    your property and loan information.
                </p>

                <a href="start_application.php">
                    Start New Application
                </a>

            </div>

            <!-- Manage existing applications -->
            <div class="borrower-dashboard-card">

                <h3>My Loan Applications</h3>

                <p>
                    View your applications, continue drafts
                    and track application progress.
                </p>

                <a href="my_applications.php">
                    View My Applications
                </a>

            </div>

            <!-- Manage documents -->
            <div class="borrower-dashboard-card">

                <h3>My Documents</h3>

                <p>
                    View requested documents, upload PDF files
                    and check document verification results.
                </p>

                <a href="my_applications.php">
                    Manage Application Documents
                </a>

            </div>

            <!-- View loan quotes -->
            <div class="borrower-dashboard-card">

                <h3>My Loan Quotes</h3>

                <p>
                    View mortgage loan quotes prepared
                    by your assigned broker.
                </p>

                <a href="my_applications.php">
                    View Application Quotes
                </a>

            </div>

        </div>

    </main>

</body>

</html>