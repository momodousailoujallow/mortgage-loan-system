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

// Accept POST requests only
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    exit("Invalid request method.");
}

// Validate the security token
$token = $_POST["csrf_token"] ?? "";

if (
    empty($_SESSION["csrf_token"]) ||
    !is_string($token) ||
    !hash_equals($_SESSION["csrf_token"], $token)
) {
    http_response_code(403);
    exit("Invalid form submission.");
}

$staffId = filter_input(INPUT_POST, "staff_id", FILTER_VALIDATE_INT);

if (
    !$staffId || $staffId <= 0 ||
    $staffId === (int)$_SESSION["user_id"]
) {
    http_response_code(400);
    exit("Invalid staff account.");
}

try {
    require __DIR__ . "/../includes/db.php";
    $pdo->beginTransaction();

    // Lock the selected account until the deletion is complete
    $stmt = $pdo->prepare(
        "SELECT role FROM mortgage_app.broker
         WHERE broker_id = :staff_id
         FOR UPDATE"
    );
    $stmt->execute(["staff_id" => $staffId]);
    $role = $stmt->fetchColumn();

    // Do not delete administrator accounts
    if (!in_array($role, ["broker", "supervisor"], true)) {
        $pdo->rollBack();
        $_SESSION["staff_error"] = "Staff account not found or protected.";
        header("Location: view_staff.php");
        exit;
    }

    // Check known mortgage and staff relationships
    $stmt = $pdo->prepare(
        "WITH target AS (SELECT CAST(:staff_id AS INTEGER) AS id)
         SELECT CASE WHEN
             EXISTS (
                 SELECT 1 FROM mortgage_app.broker AS b, target
                 WHERE b.supervisor_id = target.id
             ) OR EXISTS (
                 SELECT 1 FROM mortgage_app.loanapplication AS a, target
                 WHERE a.broker_id = target.id OR a.supervisor_id = target.id
             ) OR EXISTS (
                 SELECT 1 FROM mortgage_app.task AS t, target
                 WHERE t.assigned_broker_id = target.id
             )
         THEN 1 ELSE 0 END"
    );
    $stmt->execute(["staff_id" => $staffId]);
    $hasReferences = (int)$stmt->fetchColumn() === 1;

    // Check all foreign keys referencing the staff table.
    // This also protects records whose foreign keys use CASCADE or SET NULL.
    if (!$hasReferences) {
        $sql = "SELECT format(
                    'SELECT CASE WHEN EXISTS (SELECT 1 FROM %I.%I AS child
                     JOIN mortgage_app.broker AS parent ON %s
                     WHERE parent.broker_id = :staff_id) THEN 1 ELSE 0 END',
                    ns.nspname, tbl.relname,
                    string_agg(
                        format('child.%I = parent.%I',
                               child_col.attname, parent_col.attname),
                        ' AND '
                    )
                )
                FROM pg_catalog.pg_constraint AS c
                JOIN pg_catalog.pg_class AS tbl ON tbl.oid = c.conrelid
                JOIN pg_catalog.pg_namespace AS ns ON ns.oid = tbl.relnamespace
                CROSS JOIN LATERAL unnest(c.conkey, c.confkey)
                    AS k(child_attnum, parent_attnum)
                JOIN pg_catalog.pg_attribute AS child_col
                    ON child_col.attrelid = c.conrelid
                   AND child_col.attnum = k.child_attnum
                JOIN pg_catalog.pg_attribute AS parent_col
                    ON parent_col.attrelid = c.confrelid
                   AND parent_col.attnum = k.parent_attnum
                WHERE c.contype = 'f'
                AND c.confrelid = 'mortgage_app.broker'::regclass
                GROUP BY c.oid, ns.nspname, tbl.relname";

        $checks = $pdo->query($sql)->fetchAll(PDO::FETCH_COLUMN);

        foreach ($checks as $check) {
            $stmt = $pdo->prepare($check);
            $stmt->execute(["staff_id" => $staffId]);

            if ((int)$stmt->fetchColumn() === 1) {
                $hasReferences = true;
                break;
            }
        }
    }

    if ($hasReferences) {
        $pdo->rollBack();
        $_SESSION["staff_error"] =
            "This staff account is linked to existing records and cannot be deleted.";
        header("Location: view_staff.php");
        exit;
    }

    // Delete only an unused broker or supervisor
    $stmt = $pdo->prepare(
        "DELETE FROM mortgage_app.broker
         WHERE broker_id = :staff_id
         AND role IN ('broker', 'supervisor')"
    );
    $stmt->execute(["staff_id" => $staffId]);

    if ($stmt->rowCount() !== 1) {
        $pdo->rollBack();
        $_SESSION["staff_error"] = "Unable to delete staff account.";
    } else {
        $pdo->commit();
        $_SESSION["staff_success"] = "Unused staff account deleted successfully!";
    }
} catch (PDOException $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log($e->getMessage());
    $_SESSION["staff_error"] =
        "Unable to delete staff account. Existing relationships may prevent deletion.";
}

header("Location: view_staff.php");
exit;
