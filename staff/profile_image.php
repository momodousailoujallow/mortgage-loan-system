
<?php
session_start();

// Allow logged-in staff only
if (
    !isset($_SESSION["user_id"]) ||
    !in_array($_SESSION["role"] ?? "", ["admin", "supervisor", "broker"], true)
) {
    http_response_code(403);
    exit("Access denied.");
}

require __DIR__ . "/../includes/db.php";

$viewerId = (int) $_SESSION["user_id"];
$role = $_SESSION["role"];

// Default to the logged-in user's picture
$targetId = isset($_GET["id"])
    ? filter_var($_GET["id"], FILTER_VALIDATE_INT)
    : $viewerId;

if (!$targetId || $targetId <= 0) {
    http_response_code(400);
    exit("Invalid account.");
}

// Retrieve profile information
$stmt = $pdo->prepare(
    "SELECT profile_image, supervisor_id, role
     FROM mortgage_app.broker
     WHERE broker_id = :id"
);

$stmt->execute(["id" => $targetId]);
$staff = $stmt->fetch();

if (!$staff) {
    http_response_code(404);
    exit("Account not found.");
}

// Check permission to view this picture
$allowed =
    $targetId === $viewerId ||
    $role === "admin" ||
    (
        $role === "supervisor" &&
        $staff["role"] === "broker" &&
        (int) $staff["supervisor_id"] === $viewerId
    );

if (!$allowed) {
    http_response_code(404);
    exit("Account not found.");
}

// Use the default picture when no image exists
$path = __DIR__ . "/../assets/images/default.jpg";

$filename = $staff["profile_image"];

if (
    is_string($filename) &&
    preg_match('/^[a-f0-9]{32}\.jpg$/D', $filename)
) {
    $uploadedPath =
        "C:/xampp/private/mortgage-uploads/profiles/" . $filename;

    if (is_file($uploadedPath) && is_readable($uploadedPath)) {
        $path = $uploadedPath;
    }
}


// Check that the selected image exists
if (!is_file($path) || !is_readable($path)) {
    http_response_code(404);
    exit("Image file not found or unreadable.");
}

// Detect the actual image format
$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = $finfo->file($path);

// Only serve supported image formats
if (!in_array($mime, ["image/jpeg", "image/png", "image/webp"], true)) {
    http_response_code(500);
    exit("Invalid image format.");
}

// Send the correct image type to the browser
header("Content-Type: " . $mime);
header("X-Content-Type-Options: nosniff");
header("Cache-Control: private, no-store");

readfile($path);
exit;

?>
