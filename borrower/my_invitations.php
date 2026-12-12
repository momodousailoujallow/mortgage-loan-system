<?php
session_start();

// Allow borrowers only
if (
    !isset($_SESSION["user_id"]) ||
    ($_SESSION["role"] ?? "") !== "borrower"
) {
    header("Location: ../login.php?role=borrower");
    exit;
}

// Generate a security token
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$borrowerId = (int)$_SESSION["user_id"];

$errors = [];
$invitations = [];

$success = $_SESSION["invitation_response_success"] ?? "";
unset($_SESSION["invitation_response_success"]);

// Escape displayed information
function e($value)
{
    return htmlspecialchars(
        (string)($value ?? ""),
        ENT_QUOTES,
        "UTF-8"
    );
}

try {

    require __DIR__ . "/../includes/db.php";

    // Process invitation responses
    if ($_SERVER["REQUEST_METHOD"] === "POST") {

        $token = $_POST["csrf_token"] ?? "";

        if (
            !is_string($token) ||
            !hash_equals($_SESSION["csrf_token"], $token)
        ) {
            http_response_code(403);
            exit("Invalid form submission.");
        }

        // Retrieve the invitation information
        $invitationId = filter_input(
            INPUT_POST,
            "invitation_id",
            FILTER_VALIDATE_INT
        );

        $response = $_POST["response"] ?? "";

        $code = is_string($_POST["invitation_code"] ?? null)
            ? trim($_POST["invitation_code"]) : "";

        // Validate the response and verification code
        if (
            !$invitationId ||
            $invitationId <= 0 ||
            !in_array($response, ["Accepted", "Declined"], true) ||
            !preg_match('/^[a-f0-9]{64}$/D', $code)
        ) {
            $errors[] = "Enter a valid invitation verification code.";
        }

        if (empty($errors)) {

            $pdo->beginTransaction();

            // Prevent changes during application submission
            $pdo->exec(
                "LOCK TABLE mortgage_app.loanapplication
                 IN SHARE ROW EXCLUSIVE MODE"
            );

            // Retrieve only invitations belonging to this borrower
            $sql = "SELECT i.invitation_id,
                           i.token_hash

                    FROM mortgage_app.joint_application_invitation AS i

                    JOIN mortgage_app.loanapplication AS a
                        ON i.application_id = a.application_id

                    WHERE i.invitation_id = :invitation_id
                    AND i.invited_borrower_id = :borrower_id
                    AND i.invitation_status = 'Pending'
                    AND i.expires_at > CURRENT_TIMESTAMP
                    AND a.application_type = 'Joint'
                    AND a.application_status = 'Draft'

                    FOR UPDATE OF i";

            $stmt = $pdo->prepare($sql);

            $stmt->execute([
                "invitation_id" => $invitationId,
                "borrower_id" => $borrowerId
            ]);

            $invitation = $stmt->fetch();

            // Verify the code received by email
            if (
                !$invitation ||
                !hash_equals(
                    $invitation["token_hash"],
                    hash("sha256", $code)
                )
            ) {

                $pdo->rollBack();

                $errors[] =
                    "Invalid or expired invitation verification code.";
            } else {

                // Save the borrower's response
                $sql = "UPDATE mortgage_app.joint_application_invitation

                        SET invitation_status = :response,
                            responded_at = CURRENT_TIMESTAMP

                        WHERE invitation_id = :invitation_id
                        AND invited_borrower_id = :borrower_id
                        AND invitation_status = 'Pending'";

                $stmt = $pdo->prepare($sql);

                $stmt->execute([
                    "response" => $response,
                    "invitation_id" => $invitationId,
                    "borrower_id" => $borrowerId
                ]);

                $pdo->commit();

                $_SESSION["invitation_response_success"] =
                    $response === "Accepted"
                    ? "Invitation accepted successfully!"
                    : "Invitation declined successfully!";

                header("Location: my_invitations.php");
                exit;
            }
        }
    }

    // Retrieve invitations received by this borrower
    $sql = "SELECT
                i.invitation_id,
                i.application_id,
                i.invitation_status,
                i.invited_at,
                i.expires_at,
                b.first_name,
                b.last_name,

                CASE WHEN
                    i.expires_at > CURRENT_TIMESTAMP
                    AND a.application_status = 'Draft'
                    AND i.invitation_status = 'Pending'
                THEN 1 ELSE 0 END AS can_respond

            FROM mortgage_app.joint_application_invitation AS i

            JOIN mortgage_app.borrower AS b
                ON i.invited_by_borrower_id = b.borrower_id

            JOIN mortgage_app.loanapplication AS a
                ON i.application_id = a.application_id

            WHERE i.invited_borrower_id = :borrower_id

            ORDER BY i.invited_at DESC";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        "borrower_id" => $borrowerId
    ]);

    $invitations = $stmt->fetchAll();
} catch (Throwable $e) {

    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log($e->getMessage());

    http_response_code(500);
    exit("Unable to manage invitations.");
}
?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
        content="width=device-width, initial-scale=1.0">

    <title>My Invitations | SailouMortgage</title>

    <link rel="stylesheet" href="../assets/css/style.css">

</head>

<body class="borrower-table-page">

    <main class="borrower-table-card">

        <h2>My Joint Application Invitations</h2>

        <p>
            Review invitations to participate in joint mortgage applications.
        </p>

        <?php foreach ($errors as $error): ?>

            <p class="borrower-error"><?= e($error) ?></p>

        <?php endforeach; ?>

        <?php if ($success): ?>

            <p class="borrower-success"><?= e($success) ?></p>

        <?php endif; ?>

        <?php if (empty($invitations)): ?>

            <p>You have not received any invitations.</p>

        <?php else: ?>

            <div class="borrower-table-wrapper">

                <table class="borrower-table">

                    <tr>
                        <th>Application</th>
                        <th>Invited By</th>
                        <th>Status</th>
                        <th>Expires At</th>
                        <th>Action</th>
                    </tr>

                    <?php foreach ($invitations as $invitation): ?>

                        <tr>

                            <td>
                                #<?= (int)$invitation["application_id"] ?>
                            </td>

                            <td>
                                <?= e(
                                    $invitation["first_name"] . " " .
                                        $invitation["last_name"]
                                ) ?>
                            </td>

                            <td>
                                <?= e($invitation["invitation_status"]) ?>
                            </td>

                            <td>
                                <?= e($invitation["expires_at"]) ?>
                            </td>

                            <td>

                                <?php if ((int)$invitation["can_respond"] === 1): ?>

                                    <form method="post" class="borrower-form">

                                        <input type="hidden"
                                            name="csrf_token"
                                            value="<?= e($_SESSION["csrf_token"]) ?>">

                                        <input type="hidden"
                                            name="invitation_id"
                                            value="<?= (int)$invitation["invitation_id"] ?>">

                                        <input type="password"
                                            name="invitation_code"
                                            placeholder="Email verification code"
                                            maxlength="64"
                                            required>

                                        <button type="submit"
                                            name="response"
                                            value="Accepted"
                                            class="borrower-submit-btn">

                                            Accept Invitation

                                        </button>

                                        <button type="submit"
                                            name="response"
                                            value="Declined"
                                            class="borrower-submit-btn">

                                            Decline Invitation

                                        </button>

                                    </form>

                                <?php elseif ($invitation["invitation_status"] === "Accepted"): ?>

                                    Invitation accepted

                                <?php else: ?>

                                    No action available

                                <?php endif; ?>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                </table>

            </div>

        <?php endif; ?>

        <p>
            Accepted joint applications will appear in My Applications
            after the primary borrower submits them.
        </p>

        <div class="borrower-page-actions">

            <a href="my_applications.php">My Applications</a>

            <a href="dashboard.php">Back to Dashboard</a>

        </div>

    </main>

</body>

</html>