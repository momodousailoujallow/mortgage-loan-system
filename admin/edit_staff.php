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

$staffId = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);

if (!$staffId || $staffId <= 0) {
    http_response_code(400);
    exit("Invalid staff ID.");
}

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$errors = [];

function e($value)
{
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

try {
    require __DIR__ . "/../includes/db.php";

    // Retrieve the selected staff member
    $stmt = $pdo->prepare(
        "SELECT broker_id, first_name, last_name, email, role, hire_date
         FROM mortgage_app.broker
         WHERE broker_id = :staff_id"
    );
    $stmt->execute(["staff_id" => $staffId]);
    $staff = $stmt->fetch();

    if (!$staff) {
        http_response_code(404);
        exit("Staff account not found.");
    }

    if ($_SERVER["REQUEST_METHOD"] === "POST") {

        // Validate the security token
        $token = $_POST["csrf_token"] ?? "";

        if (
            !is_string($token) ||
            !hash_equals($_SESSION["csrf_token"], $token)
        ) {
            http_response_code(403);
            exit("Invalid form submission.");
        }

        // Validate the hire date
        $hireDate = is_string($_POST["hire_date"] ?? null)
            ? trim($_POST["hire_date"]) : "";
        $staff["hire_date"] = $hireDate;
        $date = DateTime::createFromFormat("!Y-m-d", $hireDate);

        if (
            !$date || $date->format("Y-m-d") !== $hireDate ||
            $date > new DateTime("today")
        ) {
            $errors[] = "Enter a valid hire date.";
        }

        if (empty($errors)) {

            // Only update administrator-controlled information
            $stmt = $pdo->prepare(
                "UPDATE mortgage_app.broker
                 SET hire_date = :hire_date
                 WHERE broker_id = :staff_id"
            );

            $stmt->execute([
                "hire_date" => $hireDate,
                "staff_id" => $staffId
            ]);

            if ($stmt->rowCount() !== 1) {
                http_response_code(404);
                exit("Staff account not found.");
            }

            $_SESSION["staff_success"] = "Staff hire date updated successfully!";
            header("Location: view_staff.php");
            exit;
        }
    }
} catch (PDOException $e) {
    error_log($e->getMessage());
    http_response_code(500);
    exit("Unable to update staff information.");
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Staff | SailouMortgage</title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>

<body class="admin-form-page">
    <main class="admin-form-card">
        <h1>Edit Staff Information</h1>
        <p>Update the staff employment information.</p>

        <?php foreach ($errors as $error): ?>
            <p class="admin-error"><?= e($error) ?></p>
        <?php endforeach; ?>

        <form method="post" class="admin-form admin-edit-staff-form">
            <input type="hidden" name="csrf_token" value="<?= e($_SESSION["csrf_token"]) ?>">

            <label for="staff_name">Full Name</label>
            <input type="text" id="staff_name"
                value="<?= e($staff["first_name"] . " " . $staff["last_name"]) ?>" readonly>

            <label for="staff_email">Email Address</label>
            <input type="email" id="staff_email" value="<?= e($staff["email"]) ?>" readonly>

            <label for="staff_role">Staff Role</label>
            <input type="text" id="staff_role" value="<?= e(ucfirst($staff["role"])) ?>" readonly>

            <label for="hire_date">Hire Date</label>
            <input type="date" id="hire_date" name="hire_date"
                max="<?= date("Y-m-d") ?>"
                value="<?= e($staff["hire_date"]) ?>" required>

            <button type="submit" class="admin-submit-btn">Save Changes</button>
        </form>

        <a href="view_staff.php" class="admin-back-btn">Back to Staff Management</a>
    </main>
</body>

</html>