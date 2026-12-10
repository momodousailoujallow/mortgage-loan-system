
<?php
session_start();

// Tell the browser we are returning JSON
header("Content-Type: application/json; charset=utf-8");
header("Cache-Control: no-store");

// Allow only logged-in supervisors
if (
    !isset($_SESSION["user_id"]) ||
    ($_SESSION["role"] ?? "") !== "supervisor"
) {
    http_response_code(403);
    echo json_encode(["error" => "Access denied"]);
    exit;
}

// Search requests must use GET
if ($_SERVER["REQUEST_METHOD"] !== "GET") {
    http_response_code(405);
    echo json_encode(["error" => "Method not allowed"]);
    exit;
}

// Read and validate the search text
$search = trim($_GET["search"] ?? "");

if (strlen($search) > 100) {
    http_response_code(400);
    echo json_encode(["error" => "Search is too long"]);
    exit;
}

if ($search === "") {
    echo json_encode([]);
    exit;
}

// Get the logged-in supervisor's ID
$supervisorId = (int) $_SESSION["user_id"];

try {
    // Connect to PostgreSQL
    require __DIR__ . "/../includes/db.php";

    // Search only brokers assigned to this supervisor
    $sql = "SELECT broker_id, first_name, last_name, email
            FROM mortgage_app.broker
            WHERE role = 'broker'
            AND supervisor_id = :supervisor_id
            AND (
                first_name ILIKE :first_name
                OR last_name ILIKE :last_name
                OR email ILIKE :email
            )
            ORDER BY first_name, last_name
            LIMIT 20";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        "supervisor_id" => $supervisorId,
        "first_name" => "%" . $search . "%",
        "last_name" => "%" . $search . "%",
        "email" => "%" . $search . "%"
    ]);

    // Return matching brokers as JSON
    echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));

} catch (PDOException $e) {
    error_log($e->getMessage());

    http_response_code(500);
    echo json_encode(["error" => "Search failed"]);
}
?>
