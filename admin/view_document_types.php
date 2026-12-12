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

$documents = [];
$error = "";

try {
    // Connect to PostgreSQL
    require __DIR__ . "/../includes/db.php";

    // Retrieve document types from the database
    $sql = "SELECT document_type, description
            FROM mortgage_app.document
            ORDER BY document_type";

    $stmt = $pdo->query($sql);

    // Store the results in an array
    $documents = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log($e->getMessage());
    $error = "Unable to retrieve document types.";
}

// Escape values before displaying them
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

    <title>Manage Document Types | SailouMortgage</title>

    <link rel="stylesheet" href="../assets/css/style.css">
</head>

<body class="admin-table-page">

    <main class="admin-table-card">

        <h2>Manage Document Types</h2>

        <p>View document types required for mortgage applications.</p>

        <!-- Display errors -->
        <?php if ($error): ?>

            <p class="admin-error"><?= e($error) ?></p>

        <?php elseif (empty($documents)): ?>

            <p>No document types have been added yet.</p>

        <?php else: ?>

            <!-- Display document types -->
            <div class="admin-table-wrapper">

                <table class="admin-table admin-document-table">

                    <tr>
                        <th>Document Type</th>
                        <th>Description</th>
                        <th>Actions</th>
                    </tr>

                    <?php foreach ($documents as $document): ?>

                        <tr>

                            <td><?= e($document["document_type"]) ?></td>

                            <td><?= e($document["description"]) ?></td>

                            <!-- Edit the selected document -->
                            <td>

                                <a href="edit_document_type.php?type=<?= rawurlencode($document["document_type"]) ?>">
                                    Edit Document
                                </a>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                </table>

            </div>

        <?php endif; ?>

        <!-- Page navigation -->
        <div class="admin-table-actions">

            <a href="add_document_type.php">Add Document Type</a>

            <a href="dashboard.php">Back to Dashboard</a>

        </div>

    </main>

</body>

</html>