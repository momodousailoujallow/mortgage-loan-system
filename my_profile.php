<?php
session_start();

// Allow logged-in users only
if (
    !isset($_SESSION["user_id"]) ||
    !in_array(
        $_SESSION["role"] ?? "",
        ["borrower", "broker", "supervisor", "admin"],
        true
    )
) {
    header("Location: login.php");
    exit;
}

// Get the logged-in account
$userId = (int)$_SESSION["user_id"];
$role = $_SESSION["role"];

$isBorrower = $role === "borrower";

// Select the correct account table
$table = $isBorrower ? "borrower" : "broker";
$idColumn = $isBorrower ? "borrower_id" : "broker_id";

$dashboard = match ($role) {
    "admin" => "admin/dashboard.php",
    "borrower" => "borrower/dashboard.php",
    default => "broker/dashboard.php"
};

// Generate a security token
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$error = "";
$success = $_SESSION["profile_success"] ?? "";
unset($_SESSION["profile_success"]);

// Private picture storage
$folder = dirname(__DIR__, 2) .
          "/private/mortgage-uploads/profiles";

// Escape displayed information
function e($value) {
    return htmlspecialchars(
        (string)($value ?? ""),
        ENT_QUOTES,
        "UTF-8"
    );
}

try {

    require __DIR__ . "/includes/db.php";

    // Retrieve account information
    $extraColumns = $isBorrower
        ? "date_of_birth, employment_status"
        : "hire_date";

    $sql = "SELECT first_name, last_name, email,
                   phone, password_hash, profile_image,
                   $extraColumns
            FROM mortgage_app.$table
            WHERE $idColumn = :id";

    $stmt = $pdo->prepare($sql);
    $stmt->execute(["id" => $userId]);

    $profile = $stmt->fetch();

    if (!$profile) {
        http_response_code(404);
        exit("Account not found.");
    }

    // Display the profile image
    if (isset($_GET["image"])) {

        $path = __DIR__ . "/assets/images/default.jpg";

        $filename = $profile["profile_image"];

        if (
            is_string($filename) &&
            preg_match('/^[a-f0-9]{32}\.jpg$/D', $filename)
        ) {

            $uploadedPath = $folder . "/" . $filename;

            if (is_file($uploadedPath) && is_readable($uploadedPath)) {
                $path = $uploadedPath;
            }
        }

        if (!is_file($path) || !is_readable($path)) {
            http_response_code(404);
            exit("Image not found.");
        }

        header("Content-Type: image/jpeg");
        header("X-Content-Type-Options: nosniff");
        header("Cache-Control: private, no-store");

        readfile($path);
        exit;
    }

    // Process profile forms
    if ($_SERVER["REQUEST_METHOD"] === "POST") {

        $token = $_POST["csrf_token"] ?? "";

        if (
            !is_string($token) ||
            !hash_equals($_SESSION["csrf_token"], $token)
        ) {
            http_response_code(403);
            exit("Invalid form submission.");
        }

        $action = $_POST["action"] ?? "";

        // Process profile picture upload
        if ($action === "upload_picture") {

            $file = $_FILES["profile_image"] ?? null;

            if (
                !$file ||
                $file["error"] !== UPLOAD_ERR_OK ||
                !is_uploaded_file($file["tmp_name"]) ||
                $file["size"] > 2 * 1024 * 1024
            ) {

                $error = "Please select a valid image of 2 MB or less.";

            } elseif (!function_exists("imagecreatefromstring")) {

                $error = "The PHP GD extension must be enabled.";

            } elseif (!is_dir($folder) || !is_writable($folder)) {

                $error = "The profile picture storage folder is unavailable.";

            } else {

                // Validate image contents
                $info = @getimagesize($file["tmp_name"]);

                $allowedTypes = [
                    "image/jpeg",
                    "image/png",
                    "image/webp"
                ];

                if (
                    !$info ||
                    !in_array($info["mime"], $allowedTypes, true) ||
                    $info[0] > 3000 ||
                    $info[1] > 3000
                ) {

                    $error = "Select a valid JPG, PNG or WEBP image.";

                } else {

                    $source = @imagecreatefromstring(
                        file_get_contents($file["tmp_name"])
                    );

                    if ($source === false) {

                        $error = "Unable to process the image.";

                    } else {

                        // Resize image
                        $width = imagesx($source);
                        $height = imagesy($source);

                        $scale = min(1, 400 / max($width, $height));

                        $newWidth = max(1, (int)round($width * $scale));
                        $newHeight = max(1, (int)round($height * $scale));

                        $resized = imagecreatetruecolor(
                            $newWidth,
                            $newHeight
                        );

                        // Use a white background
                        $white = imagecolorallocate(
                            $resized, 255, 255, 255
                        );

                        imagefill($resized, 0, 0, $white);

                        imagecopyresampled(
                            $resized, $source,
                            0, 0, 0, 0,
                            $newWidth, $newHeight,
                            $width, $height
                        );

                        // Generate a random filename
                        $filename = bin2hex(random_bytes(16)) . ".jpg";
                        $path = $folder . "/" . $filename;

                        $saved = imagejpeg($resized, $path, 85);

                        imagedestroy($source);
                        imagedestroy($resized);

                        if (!$saved) {

                            $error = "Unable to save the profile picture.";

                        } else {

                            try {

                                // Save the image filename
                                $sql = "UPDATE mortgage_app.$table
                                        SET profile_image = :filename
                                        WHERE $idColumn = :id";

                                $stmt = $pdo->prepare($sql);

                                $stmt->execute([
                                    "filename" => $filename,
                                    "id" => $userId
                                ]);

                                if ($stmt->rowCount() !== 1) {
                                    throw new RuntimeException(
                                        "Account not found."
                                    );
                                }

                                $_SESSION["profile_success"] =
                                    "Profile picture updated successfully!";

                                header("Location: my_profile.php");
                                exit;

                            } catch (Throwable $e) {

                                // Remove the file if saving fails
                                @unlink($path);

                                error_log($e->getMessage());

                                $error = "Unable to update profile picture.";
                            }

                        }
                    }
                }
            }
        }

        // Process password change
        elseif ($action === "change_password") {

            $currentPassword = $_POST["current_password"] ?? "";
            $newPassword = $_POST["new_password"] ?? "";
            $confirmPassword = $_POST["confirm_password"] ?? "";

            if (
                !is_string($currentPassword) ||
                !is_string($newPassword) ||
                !is_string($confirmPassword)
            ) {

                $error = "Invalid password information.";

            } elseif (!password_verify(
                $currentPassword,
                $profile["password_hash"]
            )) {

                $error = "Current password is incorrect.";

            } elseif (
                strlen($newPassword) < 12 ||
                strlen($newPassword) > 72
            ) {

                $error = "New password must contain 12 to 72 bytes.";

            } elseif ($newPassword !== $confirmPassword) {

                $error = "New passwords do not match.";

            } elseif ($currentPassword === $newPassword) {

                $error = "Choose a different password.";

            } else {

                // Hash the new password
                $newHash = password_hash(
                    $newPassword,
                    PASSWORD_DEFAULT
                );

                // Update password and invalidate reset tokens
                $sql = "UPDATE mortgage_app.$table
                        SET password_hash = :new_hash,
                            reset_token_hash = NULL,
                            reset_token_expires_at = NULL
                        WHERE $idColumn = :id
                        AND password_hash = :old_hash";

                $stmt = $pdo->prepare($sql);

                $stmt->execute([
                    "new_hash" => $newHash,
                    "old_hash" => $profile["password_hash"],
                    "id" => $userId
                ]);

                if ($stmt->rowCount() === 1) {

                    session_regenerate_id(true);

                    $_SESSION["csrf_token"] =
                        bin2hex(random_bytes(32));

                    $_SESSION["profile_success"] =
                        "Password changed successfully!";

                    header("Location: my_profile.php");
                    exit;

                } else {

                    $error = "Unable to change password. Please try again.";

                }
            }
        }
    }

} catch (Throwable $e) {

    error_log($e->getMessage());

    http_response_code(500);
    exit("Unable to load profile.");

}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>My Profile | SailouMortgage</title>

    <link rel="stylesheet" href="assets/css/style.css">
</head>

<body class="profile-page">

<main class="auth-container">

    <div class="auth-card profile-card">

        <!-- Profile heading -->
        <div class="profile-heading">

            <img src="my_profile.php?image=1"
                 alt="My Profile Picture"
                 class="profile-image">

            <h1>My Profile</h1>

            <h3>
                <?= e($profile["first_name"]) ?>
                <?= e($profile["last_name"]) ?>
            </h3>

            <p><?= e(ucfirst($role)) ?></p>

        </div>

        <!-- Display messages -->
        <?php if ($error): ?>

            <p class="profile-error"><?= e($error) ?></p>

        <?php endif; ?>

        <?php if ($success): ?>

            <p class="profile-success"><?= e($success) ?></p>

        <?php endif; ?>

        <!-- Personal information -->
        <div class="profile-details">

            <h3>Personal Information</h3>

            <p>
                <strong>Account ID:</strong>
                <?= $userId ?>
            </p>

            <p>
                <strong>Email:</strong>
                <?= e($profile["email"]) ?>
            </p>

            <p>
                <strong>Phone:</strong>
                <?= e($profile["phone"] ?: "Not provided") ?>
            </p>

            <?php if ($isBorrower): ?>

                <p>
                    <strong>Date of Birth:</strong>
                    <?= e($profile["date_of_birth"] ?: "Not provided") ?>
                </p>

                <p>
                    <strong>Employment Status:</strong>
                    <?= e($profile["employment_status"] ?: "Not provided") ?>
                </p>

            <?php else: ?>

                <p>
                    <strong>Hire Date:</strong>
                    <?= e($profile["hire_date"] ?: "Not provided") ?>
                </p>

            <?php endif; ?>

        </div>

        <!-- Change profile picture -->
        <h3>Change Profile Picture</h3>

        <form method="post"
              enctype="multipart/form-data">

            <input type="hidden"
                   name="csrf_token"
                   value="<?= e($_SESSION["csrf_token"]) ?>">

            <input type="hidden"
                   name="action"
                   value="upload_picture">

            <label for="profile_image">Select Image</label>

            <input type="file"
                   id="profile_image"
                   name="profile_image"
                   accept=".jpg,.jpeg,.png,.webp"
                   required>

            <small>JPG, PNG or WEBP. Maximum size: 2 MB.</small>

            <button type="submit" class="auth-btn">
                Upload Picture
            </button>

        </form>
        <!-- Edit personal information -->
<div class="borrower-page-actions">

    <a href="edit_profile.php">
        Edit My Profile
    </a>

</div>

        <!-- Change password -->
        <h3>Change Password</h3>

        <form method="post">

            <input type="hidden"
                   name="csrf_token"
                   value="<?= e($_SESSION["csrf_token"]) ?>">

            <input type="hidden"
                   name="action"
                   value="change_password">

            <label for="current_password">Current Password</label>

            <input type="password"
                   id="current_password"
                   name="current_password"
                   autocomplete="current-password"
                   required>

            <label for="new_password">New Password</label>

            <input type="password"
                   id="new_password"
                   name="new_password"
                   autocomplete="new-password"
                   minlength="12"
                   required>

            <label for="confirm_password">Confirm New Password</label>

            <input type="password"
                   id="confirm_password"
                   name="confirm_password"
                   autocomplete="new-password"
                   minlength="12"
                   required>

            <button type="submit" class="auth-btn">
                Change Password
            </button>

        </form>

        <!-- Page navigation -->
        <p>
            <a href="<?= e($dashboard) ?>">
                Back to Dashboard
            </a>
        </p>

    </div>

</main>

</body>
</html>