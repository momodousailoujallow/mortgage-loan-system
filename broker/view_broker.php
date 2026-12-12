<?php
session_start();

// Only supervisors can view their brokers
if (
    !isset($_SESSION["user_id"]) ||
    ($_SESSION["role"] ?? "") !== "supervisor"
) {
    http_response_code(403);
    exit("Access denied.");
}

// Check the broker ID from the URL
$brokerId = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);

if (!$brokerId || $brokerId <= 0) {
    http_response_code(400);
    exit("Invalid broker ID.");
}

// Connect to PostgreSQL
require __DIR__ . "/../includes/db.php";

// Get the broker only if assigned to this supervisor
$sql = "SELECT broker_id, first_name, last_name,
               email, phone, hire_date, role
        FROM mortgage_app.broker
        WHERE broker_id = :broker_id
        AND supervisor_id = :supervisor_id
        AND role = 'broker'";

$stmt = $pdo->prepare($sql);

$stmt->execute([
    "broker_id" => $brokerId,
    "supervisor_id" => $_SESSION["user_id"]
]);

$broker = $stmt->fetch();

if (!$broker) {
    http_response_code(404);
    exit("Broker not found.");
}

// Escape values before displaying them
function e($value)
{
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Broker Profile | SailouMortgage</title>

    <link rel="stylesheet" href="../assets/css/style.css">
</head>

<body class="broker-table-page">

    <main class="broker-profile-card">

        <!-- Broker profile heading -->
        <div class="broker-profile-heading">

            <h2>Broker Profile</h2>

            <img src="../assets/images/default.jpg"
                alt="Broker Profile Picture"
                class="broker-profile-image">

            <h2>
                <?= e($broker["first_name"]) ?>
                <?= e($broker["last_name"]) ?>
            </h2>

            <p><?= e(ucfirst($broker["role"])) ?></p>

        </div>

        <!-- Display broker information -->
        <div class="broker-profile-details">

            <p>
                <strong>Broker ID:</strong>
                <?= (int)$broker["broker_id"] ?>
            </p>

            <p>
                <strong>First Name:</strong>
                <?= e($broker["first_name"]) ?>
            </p>

            <p>
                <strong>Last Name:</strong>
                <?= e($broker["last_name"]) ?>
            </p>

            <p>
                <strong>Email:</strong>
                <?= e($broker["email"]) ?>
            </p>

            <p>
                <strong>Phone:</strong>
                <?= e($broker["phone"] ?: "Not provided") ?>
            </p>

            <p>
                <strong>Hire Date:</strong>
                <?= e($broker["hire_date"] ?: "Not provided") ?>
            </p>

            <p>
                <strong>Role:</strong>
                <?= e(ucfirst($broker["role"])) ?>
            </p>

        </div>

        <!-- Page navigation -->
        <div class="broker-table-actions">

            <a href="view_brokers.php">Back to My Brokers</a>

            <a href="dashboard.php">Back to Dashboard</a>

        </div>

    </main>

</body>

</html>