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

$borrowers = [];
$error = "";

try {
    // Connect to PostgreSQL
    require __DIR__ . "/../includes/db.php";

    // Retrieve registered borrowers
    // Do not retrieve passwords or sensitive information
    $sql = "SELECT borrower_id, first_name, last_name,
                   email, phone
            FROM mortgage_app.borrower
            ORDER BY borrower_id DESC
            LIMIT 100";

    $stmt = $pdo->query($sql);

    // Store borrowers in an array
    $borrowers = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log($e->getMessage());
    $error = "Unable to retrieve borrowers.";
}

// Escape information before displaying it
function e($value)
{
    return htmlspecialchars(
        (string)($value ?? ""),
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

    <title>View Borrowers | SailouMortgage</title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>

<body class="admin-table-page">

    <main class="admin-table-card">

        <h2>Borrower Management</h2>

        <p>View borrowers registered in SailouMortgage.</p>

        <!-- Display errors -->
        <?php if ($error): ?>

            <p class="admin-error"><?= e($error) ?></p>

        <?php elseif (empty($borrowers)): ?>

            <p>No borrowers have registered yet.</p>

        <?php else: ?>

            <p>
                Showing <?= count($borrowers) ?> borrower(s)
                (maximum 100).
            </p>

            <!-- Display registered borrowers -->
            <div class="admin-table-wrapper">

                <table class="admin-table admin-borrower-table">

                    <tr>
                        <th>Borrower ID</th>
                        <th>Full Name</th>
                        <th>Email Address</th>
                        <th>Phone Number</th>
                    </tr>

                    <?php foreach ($borrowers as $borrower): ?>

                        <tr>
                            <td><?= (int)$borrower["borrower_id"] ?></td>

                            <td>
                                <?= e(
                                    $borrower["first_name"] . " " .
                                        $borrower["last_name"]
                                ) ?>
                            </td>

                            <td><?= e($borrower["email"]) ?></td>

                            <td>
                                <?= e($borrower["phone"] ?: "Not provided") ?>
                            </td>
                        </tr>

                    <?php endforeach; ?>

                </table>

            </div>

        <?php endif; ?>

        <!-- Page navigation -->
        <div class="admin-table-actions">

            <a href="dashboard.php">Back to Dashboard</a>

        </div>

    </main>

</body>

</html>