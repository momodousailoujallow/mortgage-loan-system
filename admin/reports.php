<?php
// Parameterized mortgage reports available to administrators.
session_start();
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
    header('Location: ../login.php?role=broker');
    exit;
}

function rhtml($value): string {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

$reportTypes = [
    'pipeline' => 'Loan Pipeline by Status',
    'documents' => 'Outstanding Documents by Broker',
    'products' => 'Loan Product Activity',
];
$report = is_string($_GET['report'] ?? null) ? $_GET['report'] : 'pipeline';
if (!array_key_exists($report, $reportTypes)) $report = 'pipeline';
$statuses = ['Draft','Pending','Submitted','Under Review','Approved','Denied','Rejected','Closed'];
$status = is_string($_GET['status'] ?? null) ? $_GET['status'] : 'Under Review';
if (!in_array($status, $statuses, true)) $status = 'Under Review';

$brokers = [];
$products = [];
$brokerId = '';
$productId = '';
$results = [];
$error = '';
$columns = [];
$description = '';

try {
    require __DIR__ . '/../includes/db.php';
    // Confirm the signed-in staff member still has administrator privileges.
    $roleCheck = $pdo->prepare('SELECT role FROM mortgage_app.broker WHERE broker_id = :id');
    $roleCheck->execute(['id' => (int)$_SESSION['user_id']]);
    if ($roleCheck->fetchColumn() !== 'admin') {
        http_response_code(403);
        exit('Administrator access required.');
    }

    $brokers = $pdo->query("SELECT broker_id, first_name || ' ' || last_name AS label
        FROM mortgage_app.broker WHERE role = 'broker' ORDER BY first_name, last_name")->fetchAll();
    $products = $pdo->query("SELECT product_id, product_name AS label
        FROM mortgage_app.loanproduct ORDER BY product_name")->fetchAll();
    $brokerIds = array_column($brokers, 'broker_id');
    $productIds = array_column($products, 'product_id');
    $brokerId = is_string($_GET['broker_id'] ?? null) ? $_GET['broker_id'] : (string)($brokerIds[0] ?? '');
    $productId = is_string($_GET['product_id'] ?? null) ? $_GET['product_id'] : (string)($productIds[0] ?? '');
    if (!in_array($brokerId, array_map('strval', $brokerIds), true)) $brokerId = (string)($brokerIds[0] ?? '');
    if (!in_array($productId, array_map('strval', $productIds), true)) $productId = (string)($productIds[0] ?? '');

    if ($report === 'pipeline') {
        // FIVE tables: application, primary borrower link, borrower, property, broker.
        $description = 'Show applications for a chosen status with borrower, property, and broker names.';
        $sql = "SELECT a.application_date AS \"Application Date\",
                  br.first_name || ' ' || br.last_name AS \"Primary Borrower\",
                  COALESCE(p.street_address || ', ' || p.city, 'Property not chosen') AS \"Property\",
                  COALESCE(k.first_name || ' ' || k.last_name, 'Unassigned') AS \"Broker\",
                  a.application_type AS \"Type\",
                  a.application_status AS \"Status\",
                  a.requested_loan_amount AS \"Requested Amount\"
                FROM mortgage_app.loanapplication a
                JOIN mortgage_app.submits s ON s.application_id=a.application_id AND s.is_primary=TRUE
                JOIN mortgage_app.borrower br ON br.borrower_id=s.borrower_id
                LEFT JOIN mortgage_app.property p ON p.property_id=a.property_id
                LEFT JOIN mortgage_app.broker k ON k.broker_id=a.broker_id
                WHERE a.application_status=:status
                ORDER BY a.application_date DESC, br.last_name";
        $stmt = $pdo->prepare($sql);
        $stmt->execute(['status'=>$status]);
    } elseif ($report === 'documents') {
        // SIX tables, GROUP BY and HAVING evaluated by PostgreSQL (not PHP).
        $description = 'Choose a broker to see applications with missing, requested, or rejected documents.';
        if ($brokerId === '') throw new RuntimeException('Create a broker record to run this report.');
        $sql = "SELECT k.first_name || ' ' || k.last_name AS \"Broker\",
                  p.street_address || ', ' || p.city AS \"Property\",
                  STRING_AGG(DISTINCT br.first_name || ' ' || br.last_name, ', ') AS \"Borrowers\",
                  a.application_status AS \"Application Status\",
                  COUNT(DISTINCT d.document_number) AS \"Outstanding Documents\"
                FROM mortgage_app.applicationdocument d
                JOIN mortgage_app.loanapplication a ON a.application_id=d.application_id
                JOIN mortgage_app.broker k ON k.broker_id=a.broker_id
                JOIN mortgage_app.property p ON p.property_id=a.property_id
                JOIN mortgage_app.submits s ON s.application_id=a.application_id
                JOIN mortgage_app.borrower br ON br.borrower_id=s.borrower_id
                JOIN mortgage_app.document dt ON dt.document_type=d.document_type
                WHERE a.broker_id=:broker_id
                  AND d.status IN ('Missing','Requested','Rejected')
                GROUP BY k.broker_id,k.first_name,k.last_name,
                         a.application_id,a.application_status,p.property_id,p.street_address,p.city
                HAVING COUNT(DISTINCT d.document_number)>0
                ORDER BY \"Outstanding Documents\" DESC, \"Property\"";
        $stmt = $pdo->prepare($sql);
        $stmt->execute(['broker_id'=>(int)$brokerId]);
    } else {
        // FIVE tables; parameter is chosen by product name in the UI.
        $description = 'Choose a loan product to see its quotes, borrower names, brokers and selection status.';
        if ($productId === '') throw new RuntimeException('Create a loan product to run this report.');
        $sql = "SELECT lp.product_name AS \"Loan Product\",
                  lp.product_type AS \"Product Type\",
                  br.first_name || ' ' || br.last_name AS \"Primary Borrower\",
                  COALESCE(k.first_name || ' ' || k.last_name, 'Unassigned') AS \"Broker\",
                  a.application_status AS \"Application Status\",
                  alp.quoted_interest_rate AS \"Quoted Rate (%)\",
                  alp.quoted_loan_amount AS \"Quoted Amount\",
                  CASE WHEN alp.is_selected THEN 'Yes' ELSE 'No' END AS \"Selected\"
                FROM mortgage_app.loanproduct lp
                JOIN mortgage_app.applicationloanproduct alp ON lp.product_id=alp.product_id
                JOIN mortgage_app.loanapplication a ON a.application_id=alp.application_id
                JOIN mortgage_app.submits s ON s.application_id=a.application_id AND s.is_primary=TRUE
                JOIN mortgage_app.borrower br ON br.borrower_id=s.borrower_id
                LEFT JOIN mortgage_app.broker k ON k.broker_id=a.broker_id
                WHERE lp.product_id=:product_id
                ORDER BY alp.quoted_date DESC, br.last_name";
        $stmt = $pdo->prepare($sql);
        $stmt->execute(['product_id'=>(int)$productId]);
    }
    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if ($results) $columns = array_keys($results[0]);
} catch (Throwable $e) {
    error_log('Mortgage report error: ' . $e->getMessage());
    $error = ($e instanceof RuntimeException && !($e instanceof PDOException))
        ? $e->getMessage()
        : 'Unable to run this report. Check the database connection and data.';
}
?>
<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Reports &amp; Analytics | SailouMortgage</title>
<link rel="stylesheet" href="../assets/css/style.css">
<style>
.db-final{max-width:1150px;margin:28px auto;padding:24px;background:#fff;color:#192d42;border-radius:12px;font-family:Arial,sans-serif}
.db-final a{color:#14578f}.db-tabs{display:flex;gap:12px;flex-wrap:wrap;margin:20px 0}.db-tabs a{padding:10px 14px;border:1px solid #cdd7df;border-radius:8px;text-decoration:none}.db-tabs .current{background:#0e426d;color:#fff}
.db-filter{display:flex;flex-wrap:wrap;align-items:end;gap:14px;margin:16px 0 24px}.db-filter label{display:flex;flex-direction:column;gap:5px;font-weight:bold}.db-filter select{padding:10px;min-width:240px;border:1px solid #aebfcc;border-radius:6px}.db-filter button{padding:11px 20px;border:0;background:#0e426d;color:white;border-radius:7px;cursor:pointer}
.db-table{width:100%;border-collapse:collapse;background:white}.db-table th,.db-table td{padding:10px;border:1px solid #dce4ea;text-align:left;vertical-align:top}.db-table th{background:#eaf2f8}.db-scroll{overflow:auto}.db-error{color:#9a1727}.db-meta{color:#455d70}
@media print{.db-tabs,.db-filter,.db-back{display:none}.db-final{margin:0;box-shadow:none}}
</style></head><body>
<main class="db-final">
<p class="db-back"><a href="dashboard.php">← Administrator Dashboard</a></p>
<h1>Reports &amp; Analytics</h1>
<nav class="db-tabs">
<?php foreach ($reportTypes as $key=>$label): ?>
<a class="<?= $key===$report?'current':'' ?>" href="?report=<?= rhtml($key) ?>"><?= rhtml($label) ?></a>
<?php endforeach; ?></nav>
<h2><?= rhtml($reportTypes[$report]) ?></h2><p><?= rhtml($description) ?></p>
<form method="get" class="db-filter">
<input type="hidden" name="report" value="<?= rhtml($report) ?>">
<?php if ($report==='pipeline'): ?><label>Application status
<select name="status"><?php foreach ($statuses as $option): ?>
<option value="<?= rhtml($option) ?>" <?= $status===$option?'selected':'' ?>><?= rhtml($option) ?></option>
<?php endforeach; ?></select></label>
<?php elseif ($report==='documents'): ?><label>Broker
<select name="broker_id"><?php foreach ($brokers as $option): ?>
<option value="<?= (int)$option['broker_id'] ?>" <?= $brokerId===(string)$option['broker_id']?'selected':'' ?>><?= rhtml($option['label']) ?></option>
<?php endforeach; ?></select></label>
<?php else: ?><label>Loan product
<select name="product_id"><?php foreach ($products as $option): ?>
<option value="<?= (int)$option['product_id'] ?>" <?= $productId===(string)$option['product_id']?'selected':'' ?>><?= rhtml($option['label']) ?></option>
<?php endforeach; ?></select></label><?php endif; ?>
<button type="submit">Run Report</button></form>
<?php if ($error): ?><p class="db-error"><?= rhtml($error) ?></p>
<?php else: ?><p><strong><?= count($results) ?></strong> result(s).  <button type="button" onclick="window.print()">Print</button></p>
<?php if (!$results): ?><p>No records match this parameter. Try another choice.</p>
<?php else: ?><div class="db-scroll"><table class="db-table"><thead><tr>
<?php foreach ($columns as $heading): ?><th><?= rhtml($heading) ?></th><?php endforeach; ?>
</tr></thead><tbody><?php foreach ($results as $item): ?><tr>
<?php foreach ($columns as $heading): ?><td><?= rhtml($item[$heading]) ?></td><?php endforeach; ?>
</tr><?php endforeach; ?></tbody></table></div><?php endif; ?><?php endif; ?>
</main></body></html>
