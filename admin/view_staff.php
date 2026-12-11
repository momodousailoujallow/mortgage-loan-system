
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

$staffMembers = [];
$error = "";

try {
    // Connect to PostgreSQL
    require __DIR__ . "/../includes/db.php";

    // Retrieve staff and their assigned supervisors
    // We use a self JOIN because supervisors are also brokers
    $sql = "SELECT
                b.broker_id,
                b.first_name,
                b.last_name,
                b.email,
                b.phone,
                b.hire_date,
                b.role,
                s.first_name AS supervisor_first_name,
                s.last_name AS supervisor_last_name

            FROM mortgage_app.broker AS b

            LEFT JOIN mortgage_app.broker AS s
                ON b.supervisor_id = s.broker_id
                AND s.role = 'supervisor'

            ORDER BY b.role, b.first_name, b.last_name";

    $stmt = $pdo->query($sql);

    // Store staff records
    $staffMembers = $stmt->fetchAll();

} catch (PDOException $e) {
    error_log($e->getMessage());
    $error = "Unable to retrieve staff members.";
}

// Escape values before displaying them
function e($value) {
    return htmlspecialchars(
        (string)($value ?? ""),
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
    <title>View Staff | SailouMortgage</title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body class="admin-table-page">

<main class="admin-table-card">
<h2>Staff Management</h2>

<p>View administrators, supervisors, and brokers.</p>

<?php if ($error): ?>

    <p style="color:red;"><?= e($error) ?></p>

<?php elseif (empty($staffMembers)): ?>

    <p>No staff members found.</p>

<?php else: ?>

    <p>
        Total Staff: <?= count($staffMembers) ?>
    </p>

    <!-- Display staff from PostgreSQL -->
<div class="admin-table-wrapper">

<table class="admin-table admin-staff-table">
        <tr>
            <th>Staff ID</th>
            <th>Full Name</th>
            <th>Email</th>
            <th>Phone</th>
            <th>Hire Date</th>
            <th>Role</th>
            <th>Assigned Supervisor</th>
        </tr>

        <?php foreach ($staffMembers as $staff): ?>

            <tr>
                <td><?= (int)$staff["broker_id"] ?></td>

                <td>
                    <?= e(
                        $staff["first_name"] . " " .
                        $staff["last_name"]
                    ) ?>
                </td>

                <td><?= e($staff["email"]) ?></td>

                <td>
                    <?= e($staff["phone"] ?: "Not provided") ?>
                </td>

                <td>
                    <?= e($staff["hire_date"] ?: "Not provided") ?>
                </td>

                <td><?= e(ucfirst($staff["role"])) ?></td>

                <td>
                    <?php
                    if ($staff["role"] !== "broker") {
                        echo "Not applicable";
                    } elseif ($staff["supervisor_first_name"]) {
                        echo e(
                            $staff["supervisor_first_name"] . " " .
                            $staff["supervisor_last_name"]
                        );
                    } else {
                        echo "Not assigned";
                    }
                    ?>
                </td>
            </tr>

        <?php endforeach; ?>

    </table>
    </div>

<?php endif; ?>

<br>

<div class="admin-table-actions">

    <a href="create_broker.php">Create Staff Account</a>

    <a href="assign_supervisor.php">Assign Supervisor</a>

    <a href="dashboard.php">Back to Dashboard</a>

</div>
</main>
</body>
</html>
