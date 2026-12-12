<?php
session_start();

// Allow only logged-in staff members
if (
    !isset($_SESSION["user_id"]) ||
    !in_array(
        $_SESSION["role"] ?? "",
        ["admin", "supervisor", "broker"],
        true
    )
) {
    header("Location: ../login.php?role=broker");
    exit;
}

// Generate a security token for the form
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

// Get the staff member's information
$firstName = $_SESSION["first_name"] ?? "Staff";
$role = $_SESSION["role"];
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <title>My Profile</title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>

<body>

    <h2>My Profile</h2>

    <p>
        Welcome,
        <?= htmlspecialchars($firstName, ENT_QUOTES, "UTF-8") ?>
    </p>


    <!-- Display the logged-in staff member's picture -->
    <img src="../assets/images/default.jpg"
        alt="My Profile Picture"
        width="150"
        height="150"
        style="border-radius:50%; object-fit:cover;">


    <h3>Change Profile Picture</h3>

    <form action="upload_profile.php"
        method="post"
        enctype="multipart/form-data">

        <input type="hidden"
            name="csrf_token"
            value="<?= htmlspecialchars(
                        $_SESSION["csrf_token"],
                        ENT_QUOTES,
                        "UTF-8"
                    ) ?>">

        <input type="file"
            name="profile_image"
            accept=".jpg,.jpeg,.png,.webp"
            required>

        <button type="submit">Upload Picture</button>

    </form>

    <p>
        <a href="<?= $role === "admin"
                        ? "../admin/dashboard.php"
                        : "../broker/dashboard.php" ?>">
            Back to Dashboard
        </a>
    </p>

</body>

</html>