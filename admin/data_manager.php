<?php
session_start();

// Only administrators may access this screen.
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
    header('Location: ../login.php?role=broker');
    exit;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$definitions = require __DIR__ . '/crud_config.php';

// Resolve the requested table using our internal allowlist, never raw input.
$table = $_GET['table'] ?? 'borrower';
if (!is_string($table) || !array_key_exists($table, $definitions)) {
    $table = 'borrower';
}
$meta = $definitions[$table];

function dmEscape($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function dmLabel(string $field): string
{
    return ucwords(str_replace('_', ' ', $field));
}

// Check every foreign key to this catalog table, including any CASCADE or
// SET NULL relationships that would otherwise permit a destructive deletion.
// SQL identifiers below are from our internal catalog allowlist or quoted
// PostgreSQL catalog identifiers, not from browser parameters.
function dmHasReferences(PDO $pdo, string $table, string $pk, string $id, array $checks): bool
{
    // Check the known application relationships explicitly.
    foreach ($checks as $sql) {
        $stmt = $pdo->prepare($sql);
        $stmt->execute(['id' => $id]);
        if ($stmt->fetchColumn() !== false) {
            return true;
        }
    }

    // Discover any additional foreign keys defined in PostgreSQL.
    $sql = "SELECT format(
                'SELECT 1 FROM %I.%I AS child
                 JOIN mortgage_app.$table AS parent ON %s
                 WHERE parent.$pk = :id LIMIT 1',
                ns.nspname, tbl.relname,
                string_agg(format('child.%I = parent.%I',
                    child_col.attname, parent_col.attname), ' AND ')
            )
            FROM pg_catalog.pg_constraint AS c
            JOIN pg_catalog.pg_class AS tbl ON tbl.oid = c.conrelid
            JOIN pg_catalog.pg_namespace AS ns ON ns.oid = tbl.relnamespace
            CROSS JOIN LATERAL unnest(c.conkey, c.confkey)
                AS k(child_attnum, parent_attnum)
            JOIN pg_catalog.pg_attribute AS child_col
                ON child_col.attrelid = c.conrelid AND child_col.attnum = k.child_attnum
            JOIN pg_catalog.pg_attribute AS parent_col
                ON parent_col.attrelid = c.confrelid AND parent_col.attnum = k.parent_attnum
            WHERE c.contype = 'f'
            AND c.confrelid = 'mortgage_app.$table'::regclass
            GROUP BY c.oid, ns.nspname, tbl.relname";

    foreach ($pdo->query($sql)->fetchAll(PDO::FETCH_COLUMN) as $check) {
        $stmt = $pdo->prepare($check);
        $stmt->execute(['id' => $id]);
        if ($stmt->fetchColumn() !== false) {
            return true;
        }
    }
    return false;
}

$error = '';
$success = $_SESSION['dm_notice'] ?? '';
unset($_SESSION['dm_notice']);
$rows = [];
$lookupDisplay = [];
$loaded = false;

try {
    require __DIR__ . '/../includes/db.php';

    // Also confirm the account's current role in the database.
    $roleCheck = $pdo->prepare(
        'SELECT role FROM mortgage_app.broker WHERE broker_id = :id'
    );
    $roleCheck->execute(['id' => (int)$_SESSION['user_id']]);
    if ($roleCheck->fetchColumn() !== 'admin') {
        http_response_code(403);
        exit('Administrator access required.');
    }

    // Mutations: only deletion of unused catalog records is allowed here.
    // Dedicated management pages perform create and update operations.
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        try {
            $token = $_POST['csrf_token'] ?? '';
            if (!is_string($token) || !hash_equals($_SESSION['csrf_token'], $token)) {
                throw new InvalidArgumentException('Invalid form token. Reload and try again.');
            }

            // Check restrictions again on the server; hiding a button is not enough.
            if (($_POST['action'] ?? '') !== 'delete' ||
                empty($meta['delete']) || count($meta['pk']) !== 1) {
                throw new InvalidArgumentException('This operation is not allowed in Data Management.');
            }

            $pk = $meta['pk'][0]; // From the allowlist, not the browser.
            $id = $_POST['record_id'] ?? '';
            if (!is_string($id) || $id === '') {
                throw new InvalidArgumentException('Invalid record selection.');
            }
            if ($table !== 'document' &&
                !filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])) {
                throw new InvalidArgumentException('Invalid record ID.');
            }
            if ($table === 'document' && strlen($id) > 200) {
                throw new InvalidArgumentException('Invalid document type.');
            }

            $pdo->beginTransaction();

            // Lock the record before checking relationships and deleting it.
            $stmt = $pdo->prepare(
                "SELECT $pk FROM mortgage_app.$table WHERE $pk = :id FOR UPDATE"
            );
            $stmt->execute(['id' => $id]);
            if ($stmt->fetchColumn() === false) {
                throw new InvalidArgumentException('Record not found.');
            }

            if (dmHasReferences($pdo, $table, $pk, $id, $meta['references'] ?? [])) {
                throw new InvalidArgumentException(
                    'This record is linked to existing mortgage data and cannot be deleted.'
                );
            }

            $stmt = $pdo->prepare("DELETE FROM mortgage_app.$table WHERE $pk = :id");
            $stmt->execute(['id' => $id]);
            if ($stmt->rowCount() !== 1) {
                throw new InvalidArgumentException('Unable to delete the selected record.');
            }
            $pdo->commit();

            $_SESSION['dm_notice'] = 'Unused record deleted successfully.';
            header('Location: data_manager.php?table=' . rawurlencode($table));
            exit;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($e instanceof InvalidArgumentException) {
                $error = $e->getMessage();
            } elseif ($e instanceof PDOException && $e->getCode() === '23503') {
                $error = 'This record is linked to existing data and cannot be deleted.';
            } else {
                error_log('Catalog deletion failed: ' . $e->getMessage());
                $error = 'Unable to delete the record.';
            }
        }
    }

    // Explicit column selection: never load password hashes or reset tokens.
    $columns = implode(', ', $meta['columns']);
    $order = implode(', ', array_map(fn($key) => $key . ' DESC', $meta['pk']));
    $sql = "SELECT $columns FROM mortgage_app.$table ORDER BY $order LIMIT 100";

    $rows = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);

    // Resolve foreign keys into readable names for the selected table.
    $lookupQueries = [
        'staff' => "SELECT broker_id AS id, first_name || ' ' || last_name AS label FROM mortgage_app.broker",
        'borrower' => "SELECT borrower_id AS id, first_name || ' ' || last_name AS label FROM mortgage_app.borrower",
        'property' => "SELECT property_id AS id, street_address || ', ' || city AS label FROM mortgage_app.property",
        'product' => "SELECT product_id AS id, product_name AS label FROM mortgage_app.loanproduct",
    ];

    foreach (array_unique($meta['relations'] ?? []) as $lookup) {
        $stmt = $pdo->query($lookupQueries[$lookup]);
        $lookupDisplay[$lookup] = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    $loaded = true;
} catch (Throwable $e) {
    error_log('Data management error: ' . $e->getMessage());
    $error = 'Unable to retrieve records. Check the database connection and schema.';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Data Management | SailouMortgage</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        .db-final { max-width: 1300px; margin: 24px auto; background: white; color: #192d42; padding: 24px; border-radius: 12px; font: 15px/1.5 Arial, sans-serif; }
        .db-final a { color: #135988; }
        .db-entities, .db-actions { display: flex; flex-wrap: wrap; gap: 8px; margin: 16px 0; }
        .db-entities a, .db-actions a { border: 1px solid #bed1de; border-radius: 8px; padding: 8px 12px; text-decoration: none; }
        .db-entities a.current { background: #124b76; color: white; }
        .db-actions a.primary { background: #0d4a79; color: white; }
        .db-error { padding: 12px; border: 1px solid #b7403e; background: #fff5f5; color: #8c1a1a; }
        .db-success { padding: 12px; border: 1px solid #2a865d; background: #f2fff8; color: #166040; }
        .db-scroll { overflow: auto; }
        .db-table { width: 100%; border-collapse: collapse; }
        .db-table td, .db-table th { padding: 10px; border: 1px solid #dce5ed; text-align: left; vertical-align: top; }
        .db-table th { background: #e8f1f7; }
        .db-ops { display: flex; align-items: center; gap: 8px; }
        .db-ops button { color: #982323; border: 1px solid #d7a2a2; background: white; cursor: pointer; border-radius: 6px; padding: 6px; }
        .db-ops form { margin: 0; }
        .db-small { color: #516879; font-size: 14px; }
    </style>
</head>
<body>
<main class="db-final">
    <p><a href="dashboard.php">Back to Dashboard</a> · <a href="reports.php">Reports &amp; Analytics</a></p>
    <h1>Data Management</h1>

    <nav class="db-entities" aria-label="Database entities">
        <?php foreach ($definitions as $slug => $definition): ?>
            <a class="<?= $table === $slug ? 'current' : '' ?>"
               <?= $table === $slug ? 'aria-current="page"' : '' ?>
               href="?table=<?= dmEscape($slug) ?>"><?= dmEscape($definition['title']) ?></a>
        <?php endforeach; ?>
    </nav>

    <h2><?= dmEscape($meta['title']) ?></h2>
    <?php if ($error): ?>
        <p class="db-error" role="alert"><?= dmEscape($error) ?></p>
    <?php endif; ?>
    <?php if ($success): ?>
        <p class="db-success" role="status"><?= dmEscape($success) ?></p>
    <?php endif; ?>

    <?php if (isset($meta['description'])): ?>
        <p class="db-small"><?= dmEscape($meta['description']) ?></p>
    <?php elseif (!isset($meta['create']) && !isset($meta['edit'])): ?>
        <p class="db-small">Read-only here. Use the original application workflows to make changes.</p>
    <?php elseif (!empty($meta['delete'])): ?>
        <p class="db-small">Only records with no related mortgage data may be deleted.</p>
    <?php endif; ?>

    <div class="db-actions">
        <?php if (isset($meta['create'])): ?>
            <a class="primary" href="<?= dmEscape($meta['create']) ?>">Add Record</a>
        <?php endif; ?>
        <?php if (isset($meta['manage'])): ?>
            <a href="<?= dmEscape($meta['manage']) ?>">Open Management Page</a>
        <?php endif; ?>
    </div>

    <?php if ($loaded): ?>
        <p><?= count($rows) ?> record(s) shown (maximum 100).</p>
        <?php if (!$rows): ?>
            <p>No records found.</p>
        <?php else: ?>
        <div class="db-scroll">
            <table class="db-table">
                <thead>
                <tr>
                    <?php foreach ($meta['columns'] as $column): ?>
                        <th scope="col"><?= dmEscape(dmLabel($column)) ?></th>
                    <?php endforeach; ?>
                    <?php if (isset($meta['edit']) || !empty($meta['delete'])): ?>
                        <th scope="col">Actions</th>
                    <?php endif; ?>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($rows as $row): ?>
                    <tr>
                        <?php foreach ($meta['columns'] as $column):
                            $value = $row[$column] ?? null;
                            $lookup = $meta['relations'][$column] ?? null;
                            if ($lookup !== null && $value !== null) {
                                $value = $lookupDisplay[$lookup][$value] ?? $value;
                            }
                            if (in_array($column, ['is_primary', 'is_selected'], true) && $value !== null) {
                                $value = in_array($value, [true, 1, '1', 't', 'true'], true) ? 'Yes' : 'No';
                            }
                        ?>
                            <td><?= dmEscape($value ?? '—') ?></td>
                        <?php endforeach; ?>
                        <?php if (isset($meta['edit']) || !empty($meta['delete'])): ?>
                        <td>
                            <div class="db-ops">
                                <?php if (isset($meta['edit'])): ?>
                                    <a href="<?= dmEscape($meta['edit'] . rawurlencode((string)$row[$meta['pk'][0]])) ?>">Edit</a>
                                <?php endif; ?>
                                <?php if (!empty($meta['delete'])): ?>
                                    <form method="post" action="?table=<?= dmEscape($table) ?>"
                                          onsubmit="return confirm('Delete this unused record?');">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="record_id" value="<?= dmEscape($row[$meta['pk'][0]]) ?>">
                                        <input type="hidden" name="csrf_token" value="<?= dmEscape($_SESSION['csrf_token']) ?>">
                                        <button type="submit">Delete</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    <?php endif; ?>
</main>
</body>
</html>
