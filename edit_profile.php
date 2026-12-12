<?php
session_start();

// Allow signed-in users only
$role = $_SESSION["role"] ?? "";
if (
    !isset($_SESSION["user_id"]) ||
    !in_array($role, ["admin", "supervisor", "broker", "borrower"], true)
) {
    header("Location: login.php");
    exit;
}

$userId = (int)$_SESSION["user_id"];
$isBorrower = $role === "borrower";
$table = $isBorrower ? "borrower" : "broker";
$idColumn = $isBorrower ? "borrower_id" : "broker_id";
$roleCondition = $isBorrower ? "" : " AND role = :role";
$params = ["user_id" => $userId];
if (!$isBorrower) {
    $params["role"] = $role;
}

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$errors = [];
$employmentOptions = ["Employed", "Self-Employed", "Unemployed", "Retired"];

function e($value)
{
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

function postText($name)
{
    return is_string($_POST[$name] ?? null) ? trim($_POST[$name]) : "";
}

try {
    require __DIR__ . "/includes/db.php";

    // Retrieve information from the logged-in account
    $fields = "first_name, last_name, email, phone";
    $fields .= $isBorrower ? ", date_of_birth, employment_status" : ", hire_date";

    $stmt = $pdo->prepare(
        "SELECT $fields FROM mortgage_app.$table
         WHERE $idColumn = :user_id $roleCondition"
    );
    $stmt->execute($params);
    $profile = $stmt->fetch();

    if (!$profile) {
        http_response_code(404);
        exit("Account not found.");
    }

    if ($_SERVER["REQUEST_METHOD"] === "POST") {
        $token = $_POST["csrf_token"] ?? "";
        if (
            !is_string($token) ||
            !hash_equals($_SESSION["csrf_token"], $token)
        ) {
            http_response_code(403);
            exit("Invalid form submission.");
        }

        // Retrieve and validate editable information
        $profile["first_name"] = postText("first_name");
        $profile["last_name"] = postText("last_name");
        $profile["phone"] = postText("phone");

        if (
            $profile["first_name"] === "" || $profile["last_name"] === "" ||
            strlen($profile["first_name"]) > 50 || strlen($profile["last_name"]) > 50
        ) {
            $errors[] = "Enter first and last names of up to 50 characters.";
        }

        if (
            strlen($profile["phone"]) > 20 ||
            ($profile["phone"] !== "" &&
                !preg_match('/^[0-9+(). -]+$/D', $profile["phone"]))
        ) {
            $errors[] = "Enter a valid phone number of up to 20 characters.";
        }

        $changes = [
            "first_name" => $profile["first_name"],
            "last_name" => $profile["last_name"],
            "phone" => $profile["phone"] === "" ? null : $profile["phone"]
        ];
        $set = "first_name = :first_name, last_name = :last_name, phone = :phone";

        if ($isBorrower) {
            $dob = postText("date_of_birth");
            $employment = postText("employment_status");
            $profile["date_of_birth"] = $dob;
            $profile["employment_status"] = $employment;

            if ($dob !== "") {
                $date = DateTime::createFromFormat("!Y-m-d", $dob);
                if (
                    !$date || $date->format("Y-m-d") !== $dob ||
                    $date > new DateTime("today")
                ) {
                    $errors[] = "Enter a valid date of birth.";
                }
            }

            if (
                $employment !== "" &&
                !in_array($employment, $employmentOptions, true)
            ) {
                $errors[] = "Select a valid employment status.";
            }

            $set .= ", date_of_birth = :date_of_birth, employment_status = :employment_status";
            $changes["date_of_birth"] = $dob === "" ? null : $dob;
            $changes["employment_status"] = $employment === "" ? null : $employment;
        }

        // Update only the current account
        if (empty($errors)) {
            $stmt = $pdo->prepare(
                "UPDATE mortgage_app.$table SET $set
                 WHERE $idColumn = :user_id $roleCondition"
            );
            $stmt->execute(array_merge($changes, $params));

            if ($stmt->rowCount() !== 1) {
                exit("Unable to update account.");
            }

            $_SESSION["first_name"] = $profile["first_name"];
            $_SESSION["last_name"] = $profile["last_name"];
            $_SESSION["profile_edit_success"] = "Profile updated successfully!";
            header("Location: edit_profile.php");
            exit;
        }
    }
} catch (PDOException $e) {
    error_log($e->getMessage());
    http_response_code(500);
    exit("Unable to manage your profile.");
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Profile | SailouMortgage</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>

<body class="borrower-form-page">
    <main class="borrower-form-card profile-card">
        <h2>Edit My Profile</h2>

        <?php if (isset($_SESSION["profile_edit_success"])): ?>
            <p class="profile-success"><?= e($_SESSION["profile_edit_success"]) ?></p>
            <?php unset($_SESSION["profile_edit_success"]); ?>
        <?php endif; ?>

        <?php foreach ($errors as $error): ?>
            <p class="profile-error"><?= e($error) ?></p>
        <?php endforeach; ?>

        <form method="post" class="borrower-form profile-edit-form">
            <input type="hidden" name="csrf_token" value="<?= e($_SESSION["csrf_token"]) ?>">

            <label for="first_name">First Name</label>
            <input type="text" id="first_name" name="first_name" maxlength="50"
                value="<?= e($profile["first_name"]) ?>" required>

            <label for="last_name">Last Name</label>
            <input type="text" id="last_name" name="last_name" maxlength="50"
                value="<?= e($profile["last_name"]) ?>" required>

            <label for="phone">Phone Number</label>
            <input type="tel" id="phone" name="phone" maxlength="20"
                value="<?= e($profile["phone"]) ?>">

            <label for="email">Email Address</label>
            <input type="email" id="email" value="<?= e($profile["email"]) ?>" readonly>
            <small>Email changes require separate verification.</small>

            <?php if ($isBorrower): ?>
                <label for="date_of_birth">Date of Birth</label>
                <input type="date" id="date_of_birth" name="date_of_birth"
                    max="<?= date("Y-m-d") ?>" value="<?= e($profile["date_of_birth"]) ?>">

                <label for="employment_status">Employment Status</label>
                <select id="employment_status" name="employment_status">
                    <option value="">Select Status</option>
                    <?php foreach ($employmentOptions as $option): ?>
                        <option value="<?= e($option) ?>"
                            <?= $profile["employment_status"] === $option ? "selected" : "" ?>>
                            <?= e($option) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            <?php else: ?>
                <label for="hire_date">Hire Date</label>
                <input type="text" id="hire_date"
                    value="<?= e($profile["hire_date"] ?: "Not provided") ?>" readonly>
            <?php endif; ?>

            <button type="submit" class="borrower-submit-btn">Save Changes</button>
        </form>

        <div class="borrower-page-actions">
            <a href="my_profile.php">Back to My Profile</a>
        </div>
    </main>
</body>

</html>