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

// Generate a security token
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$errors = [];
$success = "";

// Store the form values
$product = [
    "product_name" => "",
    "product_type" => "",
    "term_years" => "",
    "minimum_down_payment" => "",
    "base_interest_rate" => ""
];

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // Retrieve the form information
    foreach ($product as $field => $value) {
        $input = $_POST[$field] ?? "";
        $product[$field] = is_string($input) ? trim($input) : "";
    }

    // Validate the security token
    $token = $_POST["csrf_token"] ?? "";

    if (
        !is_string($token) ||
        !hash_equals($_SESSION["csrf_token"], $token)
    ) {
        $errors[] = "Invalid form submission.";
    }

    // Validate product name and type
    if (
        $product["product_name"] === "" ||
        mb_strlen($product["product_name"]) > 100
    ) {
        $errors[] = "Enter a valid product name (100 characters max).";
    }

    if (
        $product["product_type"] === "" ||
        mb_strlen($product["product_type"]) > 100
    ) {
        $errors[] = "Enter a valid product type (100 characters max).";
    }

    // Loan term must be a positive integer
    $term = filter_var(
        $product["term_years"],
        FILTER_VALIDATE_INT
    );

    if ($term === false || $term <= 0 || $term > 2147483647) {
        $errors[] = "Loan term must be a positive whole number.";
    }

    // Validate percentage values (0 to 100)
    foreach (
        ["minimum_down_payment", "base_interest_rate"]
        as $field
    ) {
        $value = $product[$field];

        if (
            !preg_match('/^\d{1,3}(\.\d{1,2})?$/D', $value) ||
            (float)$value > 100
        ) {
            $errors[] = str_replace("_", " ", $field) .
                " must be between 0 and 100.";
        }
    }

    if (empty($errors)) {
        try {
            // Connect to PostgreSQL
            require __DIR__ . "/../includes/db.php";

            // Insert a new loan product
            $sql = "INSERT INTO mortgage_app.loanproduct
                    (
                        product_name,
                        product_type,
                        term_years,
                        minimum_down_payment,
                        base_interest_rate
                    )
                    VALUES
                    (
                        :product_name,
                        :product_type,
                        :term_years,
                        :minimum_down_payment,
                        :base_interest_rate
                    )";

            $stmt = $pdo->prepare($sql);

            $stmt->execute($product);

            $success = "Loan product added successfully!";

            // Clear the form after saving
            $product = array_fill_keys(
                array_keys($product),
                ""
            );
        } catch (PDOException $e) {

            // Product names must be unique
            if ($e->getCode() === "23505") {
                $errors[] = "This loan product already exists.";
            } else {
                error_log($e->getMessage());
                $errors[] = "Unable to add loan product.";
            }
        }
    }
}

// Escape values before displaying them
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
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Add Loan Product | SailouMortgage</title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>

<body class="admin-form-page">

    <main class="admin-form-card">

        <h2>Add Loan Product</h2>

        <p>Enter the mortgage loan product information.</p>

        <!-- Display validation errors -->
        <?php foreach ($errors as $error): ?>

            <p class="admin-error"><?= e($error) ?></p>

        <?php endforeach; ?>

        <!-- Display success message -->
        <?php if ($success): ?>

            <p class="admin-success"><?= e($success) ?></p>

        <?php endif; ?>

        <!-- Loan product form -->
        <form method="post" class="admin-form admin-loan-product-form">

            <!-- Security token -->
            <input type="hidden"
                name="csrf_token"
                value="<?= e($_SESSION["csrf_token"]) ?>">

            <label for="product_name">Product Name</label>

            <input type="text"
                id="product_name"
                name="product_name"
                maxlength="100"
                placeholder="Conventional 30-Year"
                value="<?= e($product["product_name"]) ?>"
                required>

            <label for="product_type">Product Type</label>

            <input type="text"
                id="product_type"
                name="product_type"
                maxlength="100"
                placeholder="Conventional, FHA, VA, USDA"
                value="<?= e($product["product_type"]) ?>"
                required>

            <label for="term_years">Loan Term (Years)</label>

            <input type="number"
                id="term_years"
                name="term_years"
                min="1"
                step="1"
                value="<?= e($product["term_years"]) ?>"
                required>

            <label for="minimum_down_payment">
                Minimum Down Payment (%)
            </label>

            <input type="number"
                id="minimum_down_payment"
                name="minimum_down_payment"
                min="0"
                max="100"
                step="0.01"
                value="<?= e($product["minimum_down_payment"]) ?>"
                required>

            <label for="base_interest_rate">
                Base Interest Rate (%)
            </label>

            <input type="number"
                id="base_interest_rate"
                name="base_interest_rate"
                min="0"
                max="100"
                step="0.01"
                value="<?= e($product["base_interest_rate"]) ?>"
                required>

            <button type="submit" class="admin-submit-btn">
                Add Loan Product
            </button>

        </form>

        <!-- Page navigation -->
        <p>
            <a href="view_loan_products.php" class="admin-back-btn">
                View Loan Products
            </a>
        </p>

        <a href="dashboard.php" class="admin-back-btn">
            Back to Dashboard
        </a>

    </main>

</body>

</html>