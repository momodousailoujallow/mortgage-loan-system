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

// Store products and error messages
$products = [];
$error = "";

try {
    // Connect to PostgreSQL
    require __DIR__ . "/../includes/db.php";

    // Retrieve loan products from the database
    $sql = "SELECT product_id, product_name, product_type,
                   term_years, minimum_down_payment,
                   base_interest_rate
            FROM mortgage_app.loanproduct
            ORDER BY product_id DESC
            LIMIT 100";

    $stmt = $pdo->query($sql);

    // Store the results in an array
    $products = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log($e->getMessage());
    $error = "Unable to retrieve loan products.";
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

    <title>Loan Products | SailouMortgage</title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>

<body class="admin-table-page">

    <main class="admin-table-card">

        <h2>Manage Loan Products</h2>

        <p>View available mortgage loan products.</p>

        <!-- Display errors -->
        <?php if ($error): ?>

            <p class="admin-error"><?= e($error) ?></p>

        <?php elseif (empty($products)): ?>

            <p>No loan products have been added yet.</p>

        <?php else: ?>

            <!-- Display loan products -->
            <div class="admin-table-wrapper">

                <table class="admin-table admin-loan-product-table">

                    <tr>
                        <th>Product ID</th>
                        <th>Product Name</th>
                        <th>Product Type</th>
                        <th>Term (Years)</th>
                        <th>Minimum Down Payment</th>
                        <th>Base Interest Rate</th>
                        <th>Actions</th>
                    </tr>

                    <?php foreach ($products as $product): ?>

                        <tr>

                            <td><?= (int)$product["product_id"] ?></td>

                            <td><?= e($product["product_name"]) ?></td>

                            <td><?= e($product["product_type"]) ?></td>

                            <td><?= (int)$product["term_years"] ?></td>

                            <td>
                                <?= number_format(
                                    (float)$product["minimum_down_payment"],
                                    2
                                ) ?>%
                            </td>

                            <td>
                                <?= number_format(
                                    (float)$product["base_interest_rate"],
                                    2
                                ) ?>%
                            </td>

                            <!-- Edit the selected product -->
                            <td>

                                <a href="edit_loan_product.php?id=<?= (int)$product["product_id"] ?>">
                                    Edit Product
                                </a>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                </table>

            </div>

            <p>Showing up to 100 most recently added products.</p>

        <?php endif; ?>

        <!-- Page navigation -->
        <div class="admin-table-actions">

            <a href="add_loan_product.php">Add Loan Product</a>

            <a href="dashboard.php">Back to Dashboard</a>

        </div>

    </main>

</body>

</html>