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

// Connect to PostgreSQL
require __DIR__ . "/../includes/db.php";

$properties = [];
$error = "";

try {

    // Retrieve the latest 100 properties
    $sql = "SELECT property_id, street_address,
                   city, state, zip_code,
                   property_type, estimated_value
            FROM mortgage_app.property
            ORDER BY property_id DESC
            LIMIT 100";

    $stmt = $pdo->query($sql);

    // Store properties in an array
    $properties = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log($e->getMessage());
    $error = "Unable to retrieve properties.";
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

    <title>Manage Properties | SailouMortgage</title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>

<body class="admin-table-page">

    <main class="admin-table-card">

        <h2>Manage Properties</h2>

        <p>View properties registered in SailouMortgage.</p>

        <!-- Display errors -->
        <?php if ($error): ?>

            <p class="admin-error"><?= e($error) ?></p>

        <?php elseif (empty($properties)): ?>

            <p>No properties have been added yet.</p>

        <?php else: ?>

            <!-- Display registered properties -->
            <div class="admin-table-wrapper">

                <table class="admin-table admin-property-table">

                    <tr>
                        <th>ID</th>
                        <th>Street Address</th>
                        <th>City</th>
                        <th>State</th>
                        <th>ZIP Code</th>
                        <th>Property Type</th>
                        <th>Estimated Value</th>
                        <th>Actions</th>
                    </tr>

                    <?php foreach ($properties as $property): ?>

                        <tr>
                            <td><?= (int)$property["property_id"] ?></td>

                            <td><?= e($property["street_address"]) ?></td>

                            <td><?= e($property["city"]) ?></td>

                            <td><?= e($property["state"]) ?></td>

                            <td><?= e($property["zip_code"]) ?></td>

                            <td><?= e($property["property_type"]) ?></td>

                            <td>
                                $<?= number_format(
                                        (float)$property["estimated_value"],
                                        2
                                    ) ?>
                            </td>

                            <td>
                                <a href="edit_property.php?id=<?= (int)$property["property_id"] ?>">
                                    Edit Property
                                </a>
                            </td>
                        </tr>

                    <?php endforeach; ?>

                </table>

            </div>

            <p>Showing up to 100 most recently added properties.</p>

        <?php endif; ?>

        <!-- Page navigation -->
        <div class="admin-table-actions">

            <a href="add_property.php">Add Another Property</a>

            <a href="dashboard.php">Back to Dashboard</a>

        </div>

    </main>

</body>

</html>