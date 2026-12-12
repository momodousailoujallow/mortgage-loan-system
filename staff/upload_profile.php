
<?php
session_start();

// Allow logged-in staff members only
if (
    !isset($_SESSION["user_id"]) ||
    !in_array($_SESSION["role"] ?? "", ["admin", "supervisor", "broker"], true)
) {
    http_response_code(403);
    exit("Access denied.");
}

// Accept POST requests only
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    exit("Method not allowed.");
}

// Validate the security token
$token = $_POST["csrf_token"] ?? "";

if (
    !is_string($token) ||
    empty($_SESSION["csrf_token"]) ||
    !hash_equals($_SESSION["csrf_token"], $token)
) {
    http_response_code(403);
    exit("Invalid form submission.");
}

// Check the uploaded file
$file = $_FILES["profile_image"] ?? null;

if (
    !$file ||
    $file["error"] !== UPLOAD_ERR_OK ||
    !is_uploaded_file($file["tmp_name"]) ||
    $file["size"] > 2 * 1024 * 1024
) {
    exit("Invalid image or file exceeds 2 MB.");
}

// Check the actual image type and dimensions
$info = @getimagesize($file["tmp_name"]);

$allowed = ["image/jpeg", "image/png", "image/webp"];

if (
    !$info ||
    !in_array($info["mime"], $allowed, true) ||
    $info[0] > 3000 ||
    $info[1] > 3000
) {
    exit("Unsupported image or image dimensions too large.");
}

// Check MIME type using file contents
$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = $finfo->file($file["tmp_name"]);

if ($mime !== $info["mime"]) {
    exit("Invalid image format.");
}

// Decode the image using GD
$source = @imagecreatefromstring(
    file_get_contents($file["tmp_name"])
);

if ($source === false) {
    exit("Unable to process image.");
}

// Resize image to maximum 400 pixels
$width = imagesx($source);
$height = imagesy($source);

$scale = min(1, 400 / max($width, $height));

$newWidth = max(1, (int) round($width * $scale));
$newHeight = max(1, (int) round($height * $scale));

$resized = imagecreatetruecolor($newWidth, $newHeight);

// Use white background for transparent images
$white = imagecolorallocate($resized, 255, 255, 255);
imagefill($resized, 0, 0, $white);

imagecopyresampled(
    $resized,
    $source,
    0,
    0,
    0,
    0,
    $newWidth,
    $newHeight,
    $width,
    $height
);

// Save outside the public website folder
$folder = "C:/xampp/private/mortgage-uploads/profiles";

if (!is_dir($folder) || !is_writable($folder)) {
    exit("Private upload folder is unavailable.");
}

// Generate a random filename
$filename = bin2hex(random_bytes(16)) . ".jpg";
$path = $folder . "/" . $filename;

// Save the resized picture
$saved = imagejpeg($resized, $path, 85);

imagedestroy($source);
imagedestroy($resized);

if (!$saved) {
    exit("Unable to save profile picture.");
}

try {
    // Connect to PostgreSQL
    require __DIR__ . "/../includes/db.php";

    // Update only the logged-in staff account
    $sql = "UPDATE mortgage_app.broker
            SET profile_image = :filename
            WHERE broker_id = :id
            AND role = :role";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        "filename" => $filename,
        "id" => $_SESSION["user_id"],
        "role" => $_SESSION["role"]
    ]);

    if ($stmt->rowCount() !== 1) {
        throw new RuntimeException("Account not found.");
    }

    $_SESSION["profile_upload_success"] = true;

    header("Location: profile.php");
    exit;
} catch (Throwable $e) {
    // Remove the file if the database update fails
    @unlink($path);
    error_log($e->getMessage());

    http_response_code(500);
    exit("Unable to update profile picture.");
}
