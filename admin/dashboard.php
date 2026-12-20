<?php
session_start();

// Allow administrators only
if (
    !isset($_SESSION["user_id"]) ||
    ($_SESSION["role"] ?? "") !== "admin"
) {
    header("Location: ../login.php?role=broker");
    exit;
}

// Get administrator information
$firstName = $_SESSION["first_name"] ?? "Admin";

// Generate security token
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

// Retrieve dashboard statistics
$stats = [];

try {
    require __DIR__ . "/../includes/db.php";

    $sql = "SELECT
        (SELECT COUNT(*) FROM mortgage_app.broker)
            AS total_staff,

        (SELECT COUNT(*) FROM mortgage_app.borrower)
            AS total_borrowers,

        (SELECT COUNT(*) FROM mortgage_app.property)
            AS total_properties,

        (SELECT COUNT(*) FROM mortgage_app.loanproduct)
            AS total_products,

        (SELECT COUNT(*) FROM mortgage_app.document)
            AS total_documents";

    $stmt = $pdo->query($sql);
    $stats = $stmt->fetch();
} catch (PDOException $e) {
    error_log($e->getMessage());
}

// Safely display information
function e($value)
{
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

    <meta name="viewport"
        content="width=device-width, initial-scale=1.0">

    <title>Admin Dashboard | SailouMortgage</title>

    <link rel="stylesheet" href="../assets/css/style.css">
</head>

<body class="admin-dashboard">

    <!-- Dashboard sidebar -->
    <aside class="admin-dashboard-sidebar">

        <h2>SailouMortgage</h2>

        <p>Administrator Portal</p>

        <nav class="admin-dashboard-nav">

            <a href="dashboard.php">Dashboard</a>

            <a href="../my_profile.php">My Profile</a>

            <a href="view_staff.php">Staff Management</a>

            <a href="view_borrowers.php">Borrowers</a>

            <a href="view_properties.php">Properties</a>

            <a href="view_loan_products.php">Loan Products</a>

            <a href="view_document_types.php">Document Types</a>

            <a href="reports.php">Reports &amp; Analytics</a>

            <a href="data_manager.php">Data Management</a>

        </nav>

        <!-- Secure logout -->
        <form action="../logout.php" method="post">

            <input type="hidden"
                name="csrf_token"
                value="<?= e($_SESSION["csrf_token"]) ?>">

            <button type="submit" class="admin-logout-btn">
                Logout
            </button>

        </form>

    </aside>

    <!-- Main dashboard content -->
    <main class="admin-dashboard-main">

        <h1>Administrator Dashboard</h1>

        <p>Welcome back, <?= e($firstName) ?>!</p>

        <h2>Management Overview</h2>

        <div class="admin-dashboard-grid">

            <!-- Staff management -->
            <section class="admin-dashboard-card">

                <h3>Total Staff</h3>

                <div class="admin-dashboard-count">
                    <?= e($stats["total_staff"] ?? "—") ?>
                </div>

                <div class="admin-dashboard-actions">
                    <a href="view_staff.php">View Staff</a>
                    <a href="create_broker.php">Create Account</a>
                    <a href="assign_supervisor.php">Assign Supervisor</a>
                </div>

            </section>

            <!-- Borrower management -->
            <section class="admin-dashboard-card">

                <h3>Total Borrowers</h3>

                <div class="admin-dashboard-count">
                    <?= e($stats["total_borrowers"] ?? "—") ?>
                </div>

                <div class="admin-dashboard-actions">
                    <a href="view_borrowers.php">View Borrowers</a>
                </div>

            </section>

            <!-- Property management -->
            <section class="admin-dashboard-card">

                <h3>Total Properties</h3>

                <div class="admin-dashboard-count">
                    <?= e($stats["total_properties"] ?? "—") ?>
                </div>

                <div class="admin-dashboard-actions">
                    <a href="view_properties.php">View Properties</a>
                    <a href="add_property.php">Add Property</a>
                </div>

            </section>

            <!-- Loan product management -->
            <section class="admin-dashboard-card">

                <h3>Loan Products</h3>

                <div class="admin-dashboard-count">
                    <?= e($stats["total_products"] ?? "—") ?>
                </div>

                <div class="admin-dashboard-actions">
                    <a href="view_loan_products.php">View Products</a>
                    <a href="add_loan_product.php">Add Product</a>
                </div>

            </section>

            <!-- Document management -->
            <section class="admin-dashboard-card">

                <h3>Document Types</h3>

                <div class="admin-dashboard-count">
                    <?= e($stats["total_documents"] ?? "—") ?>
                </div>

                <div class="admin-dashboard-actions">
                    <a href="view_document_types.php">View Types</a>
                    <a href="add_document_type.php">Add Type</a>
                </div>

            </section>

        </div>

    </main>

</body>

</html>