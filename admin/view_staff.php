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

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$staffMembers = [];
$error = $_SESSION["staff_error"] ?? "";
$success = $_SESSION["staff_success"] ?? "";
unset($_SESSION["staff_error"], $_SESSION["staff_success"]);

function e($value)
{
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

try {
    require __DIR__ . "/../includes/db.php";

    // Retrieve staff and their assigned supervisors
    $sql = "SELECT b.broker_id, b.first_name, b.last_name,
                   b.email, b.phone, b.hire_date, b.role,
                   s.first_name AS supervisor_first_name,
                   s.last_name AS supervisor_last_name
            FROM mortgage_app.broker AS b
            LEFT JOIN mortgage_app.broker AS s
                ON b.supervisor_id = s.broker_id
                AND s.role = 'supervisor'
            ORDER BY b.role, b.first_name, b.last_name";

    $staffMembers = $pdo->query($sql)->fetchAll();
} catch (PDOException $e) {
    error_log($e->getMessage());
    $error = "Unable to retrieve staff members.";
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
            <p class="admin-error"><?= e($error) ?></p>
        <?php endif; ?>

        <?php if ($success): ?>
            <p class="admin-success"><?= e($success) ?></p>
        <?php endif; ?>

        <p>Total Staff: <?= count($staffMembers) ?></p>

        <?php if (empty($staffMembers)): ?>
            <p>No staff members found.</p>
        <?php else: ?>

            <div class="admin-table-wrapper">
                <table class="admin-table admin-staff-table">
                    <thead>
                        <tr>
                            <th>Staff ID</th>
                            <th>Full Name</th>
                            <th>Email</th>
                            <th>Phone</th>
                            <th>Hire Date</th>
                            <th>Role</th>
                            <th>Assigned Supervisor</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($staffMembers as $staff): ?>
                            <tr>
                                <td><?= (int)$staff["broker_id"] ?></td>
                                <td><?= e($staff["first_name"] . " " . $staff["last_name"]) ?></td>
                                <td><?= e($staff["email"]) ?></td>
                                <td><?= e($staff["phone"] ?: "Not provided") ?></td>
                                <td><?= e($staff["hire_date"] ?: "Not provided") ?></td>
                                <td><?= e(ucfirst($staff["role"])) ?></td>
                                <td>
                                    <?php if ($staff["role"] !== "broker"): ?>
                                        Not applicable
                                    <?php elseif ($staff["supervisor_first_name"]): ?>
                                        <?= e($staff["supervisor_first_name"] . " " .
                                            $staff["supervisor_last_name"]) ?>
                                    <?php else: ?>
                                        Not assigned
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="admin-staff-actions">
                                        <a class="admin-staff-btn"
                                            href="edit_staff.php?id=<?= (int)$staff["broker_id"] ?>">
                                            Edit
                                        </a>

                                        <?php if (
                                            in_array($staff["role"], ["broker", "supervisor"], true)
                                            && (int)$staff["broker_id"] !== (int)$_SESSION["user_id"]
                                        ): ?>
                                            <form action="delete_staff.php" method="post"
                                                onsubmit="return confirm('Permanently delete this unused staff account?');">
                                                <input type="hidden" name="csrf_token"
                                                    value="<?= e($_SESSION["csrf_token"]) ?>">
                                                <input type="hidden" name="staff_id"
                                                    value="<?= (int)$staff["broker_id"] ?>">
                                                <button type="submit" class="admin-staff-btn admin-staff-delete-btn">
                                                    Delete
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <p>Only unused broker and supervisor accounts can be deleted.</p>

        <div class="admin-table-actions">
            <a href="create_broker.php">Create Staff Account</a>
            <a href="assign_supervisor.php">Assign Supervisor</a>
            <a href="dashboard.php">Back to Dashboard</a>
        </div>

    </main>
</body>

</html>