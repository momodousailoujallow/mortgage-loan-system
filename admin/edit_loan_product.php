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

// Validate the product ID from the URL
$productId = filter_input(
    INPUT_GET,
    "id",
    FILTER_VALIDATE_INT
);

if (!$productId || $productId <= 0) {
    http_response_code(400);
    exit("Invalid loan product ID.");
}

// Generate a security token
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$errors = [];
$success = ($_GET["updated"] ?? "") === "1";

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

    // Find the selected loan product
    $sql = "SELECT product_id, product_name, product_type,
                   term_years, minimum_down_payment,
                   base_interest_rate
            FROM mortgage_app.loanproduct
            WHERE product_id = :product_id";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        "product_id" => $productId
    ]);

    $product = $stmt->fetch();

    if (!$product) {
        http_response_code(404);
        exit("Loan product not found.");
    }

    if ($_SERVER["REQUEST_METHOD"] === "POST") {

        // Validate the security token
        $token = $_POST["csrf_token"] ?? "";

        if (
            !is_string($token) ||
            !hash_equals($_SESSION["csrf_token"], $token)
        ) {
            $errors[] = "Invalid form submission.";
        }

        // Retrieve updated information
        foreach (
            [
                "product_name",
                "product_type",
                "term_years",
                "minimum_down_payment",
                "base_interest_rate"
            ] as $field
        ) {
            $input = $_POST[$field] ?? "";
            $product[$field] = is_string($input)
                ? trim($input)
                : "";
        }

        // Validate product name
        if (
            $product["product_name"] === "" ||
            mb_strlen($product["product_name"]) > 100
        ) {
            $errors[] = "Enter a valid product name.";
        }

        // Validate product type
        if (
            $product["product_type"] === "" ||
            mb_strlen($product["product_type"]) > 100
        ) {
            $errors[] = "Enter a valid product type.";
        }

        // Loan term must be a positive whole number
        $term = filter_var(
            $product["term_years"],
            FILTER_VALIDATE_INT
        );

        if (
            $term === false ||
            $term <= 0 ||
            $term > 2147483647
        ) {
            $errors[] = "Enter a valid loan term.";
        }

        // Validate the two percentage values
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
                // Update the existing loan product
                $sql = "UPDATE mortgage_app.loanproduct
                        SET product_name = :product_name,
                            product_type = :product_type,
                            term_years = :term_years,
                            minimum_down_payment = :minimum_down_payment,
                            base_interest_rate = :base_interest_rate
                        WHERE product_id = :product_id";

                $stmt = $pdo->prepare($sql);

                $stmt->execute([
                    "product_name" => $product["product_name"],
                    "product_type" => $product["product_type"],
                    "term_years" => $product["term_years"],
                    "minimum_down_payment" =>
                    $product["minimum_down_payment"],
                    "base_interest_rate" =>
                    $product["base_interest_rate"],
                    "product_id" => $productId
                ]);

                // Redirect after a successful update
                header(
                    "Location: edit_loan_product.php?id=" .
                        $productId . "&updated=1"
                );
                exit;
            } catch (PDOException $e) {

                if ($e->getCode() === "23505") {
                    $errors[] = "This product name already exists.";
                } else {
                    error_log($e->getMessage());
                    $errors[] = "Unable to update loan product.";
                }
            }
        }
    }
} catch (PDOException $e) {
    error_log($e->getMessage());
    http_response_code(500);
    exit("Unable to load loan product.");
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Edit Loan Product | SailouMortgage</title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>

<body class="admin-form-page">

    <main class="admin-form-card">

        <h2>Edit Loan Product</h2>

        <p>Update the selected mortgage loan product.</p>

        <!-- Display validation errors -->
        <?php foreach ($errors as $error): ?>

            <p class="admin-error"><?= e($error) ?></p>

        <?php endforeach; ?>

        <!-- Display success message -->
        <?php if ($success): ?>

            <p class="admin-success">
                Loan product updated successfully!
            </p>

        <?php endif; ?>

        <!-- Edit loan product form -->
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
                value="<?= e($product["product_name"]) ?>"
                required>

            <label for="product_type">Product Type</label>

            <input type="text"
                id="product_type"
                name="product_type"
                maxlength="100"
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
                Save Changes
            </button>

        </form>

        <!-- Page navigation -->
        <a href="view_loan_products.php" class="admin-back-btn">
            Back to Loan Products
        </a>

    </main>

</body>

</html>