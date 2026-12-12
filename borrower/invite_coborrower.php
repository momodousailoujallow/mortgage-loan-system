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

$applicationId = filter_input(
    INPUT_GET,
    "id",
    FILTER_VALIDATE_INT
);

if (!$applicationId || $applicationId <= 0) {
    exit("Invalid application ID.");
}

$errors = [];
$invitations = [];

$success = $_SESSION["invitation_success"] ?? "";
unset($_SESSION["invitation_success"]);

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

    $isPost = $_SERVER["REQUEST_METHOD"] === "POST";

    if ($isPost) {

        // Validate the security token
        $token = $_POST["csrf_token"] ?? "";

        if (
            !is_string($token) ||
            !hash_equals($_SESSION["csrf_token"], $token)
        ) {
            http_response_code(403);
            exit("Invalid form submission.");
        }

        // Prevent changes during submission
        $pdo->beginTransaction();

        $pdo->exec(
            "LOCK TABLE mortgage_app.loanapplication
             IN SHARE ROW EXCLUSIVE MODE"
        );
    }

    // Only the primary borrower of a joint draft
    // can invite another borrower
    $sql = "SELECT a.application_id

            FROM mortgage_app.loanapplication AS a

            JOIN mortgage_app.submits AS s
                ON a.application_id = s.application_id

            WHERE a.application_id = :application_id
            AND s.borrower_id = :borrower_id
            AND s.is_primary = TRUE
            AND a.application_type = 'Joint'
            AND a.application_status = 'Draft'";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        "application_id" => $applicationId,
        "borrower_id" => $borrowerId
    ]);

    if (!$stmt->fetch()) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        http_response_code(404);

        exit("Joint draft application not found or access denied.");
    }

    // Process an invitation
    if ($isPost) {

        $email = is_string($_POST["email"] ?? null)
            ? trim($_POST["email"]) : "";

        // Validate the email address
        if (
            !filter_var($email, FILTER_VALIDATE_EMAIL) ||
            strlen($email) > 150
        ) {
            $errors[] = "Enter a valid email address.";
        }

        if (empty($errors)) {

            // Find the registered borrower
            $sql = "SELECT borrower_id, first_name, email

                    FROM mortgage_app.borrower

                    WHERE LOWER(email) = LOWER(:email)

                    LIMIT 2";

            $stmt = $pdo->prepare($sql);

            $stmt->execute([
                "email" => $email
            ]);

            $borrowers = $stmt->fetchAll();

            if (count($borrowers) !== 1) {

                $errors[] =
                    "Unable to invite this email address. "
                    . "Check that the borrower has a registered account.";
            } else {

                $invitedBorrower = $borrowers[0];

                $invitedBorrowerId =
                    (int)$invitedBorrower["borrower_id"];

                // Prevent self-invitations
                if ($invitedBorrowerId === $borrowerId) {

                    $errors[] =
                        "You cannot invite yourself.";
                }
            }
        }

        if (empty($errors)) {

            // Generate an email verification code
            $invitationCode = bin2hex(random_bytes(32));

            // Store only the hashed code
            $tokenHash = hash("sha256", $invitationCode);

            // Create the invitation
            $sql = "INSERT INTO
                    mortgage_app.joint_application_invitation AS i

                    (
                        application_id,
                        invited_by_borrower_id,
                        invited_borrower_id,
                        invitation_status,
                        token_hash,
                        expires_at
                    )

                    VALUES (
                        :application_id,
                        :sender_id,
                        :recipient_id,
                        'Pending',
                        :token_hash,
                        CURRENT_TIMESTAMP + INTERVAL '2 days'
                    )

                    ON CONFLICT (
                        application_id,
                        invited_borrower_id
                    )

                    DO UPDATE SET
                        invitation_status = 'Pending',
                        token_hash = EXCLUDED.token_hash,
                        invited_at = CURRENT_TIMESTAMP,
                        expires_at = EXCLUDED.expires_at,
                        responded_at = NULL

                    WHERE i.invitation_status <> 'Accepted'
                    AND i.invited_at <=
                        CURRENT_TIMESTAMP - INTERVAL '1 minute'

                    RETURNING invitation_id";

            $stmt = $pdo->prepare($sql);

            $stmt->execute([
                "application_id" => $applicationId,
                "sender_id" => $borrowerId,
                "recipient_id" => $invitedBorrowerId,
                "token_hash" => $tokenHash
            ]);

            $invitationId = $stmt->fetchColumn();

            if (!$invitationId) {

                $errors[] =
                    "This borrower has already accepted, "
                    . "or an invitation was recently sent.";
            } else {

                // Save the invitation
                $pdo->commit();

                // Send the email after saving
                $emailSent = false;

                try {

                    require_once __DIR__
                        . "/../includes/mailer.php";

                    $subject =
                        "SailouMortgage - Joint Application Invitation";

                    $message = "Hello "
                        . $invitedBorrower["first_name"] . ",\n\n"

                        . "You have been invited to participate "
                        . "in a joint mortgage application.\n\n"

                        . "Application #"
                        . $applicationId . "\n\n"

                        . "Your invitation verification code is:\n\n"

                        . $invitationCode . "\n\n"

                        . "This code expires in 48 hours.\n\n"

                        . "Log in to your SailouMortgage borrower "
                        . "account to respond to the invitation "
                        . "when the response feature is available.\n\n"

                        . "Best regards,\n"
                        . "SailouMortgage";

                    $emailSent = sendMortgageEmail(
                        $invitedBorrower["email"],
                        $subject,
                        $message
                    );
                } catch (Throwable $emailError) {

                    error_log($emailError->getMessage());
                }

                if ($emailSent) {

                    $_SESSION["invitation_success"] =
                        "Invitation sent successfully!";
                } else {

                    $_SESSION["invitation_success"] =
                        "Invitation saved, but the email could not "
                        . "be confirmed as sent. Try sending again "
                        . "after one minute.";
                }

                header(
                    "Location: invite_coborrower.php?id="
                        . $applicationId
                );

                exit;
            }
        }

        // Cancel unsuccessful changes
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
    }

    // Retrieve invitations for this application
    $sql = "SELECT
                b.first_name,
                b.last_name,
                b.email,
                i.invitation_status,
                i.invited_at,
                i.responded_at

            FROM mortgage_app.joint_application_invitation AS i

            JOIN mortgage_app.borrower AS b
                ON i.invited_borrower_id = b.borrower_id

            WHERE i.application_id = :application_id
            AND i.invited_by_borrower_id = :borrower_id

            ORDER BY i.invited_at DESC";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        "application_id" => $applicationId,
        "borrower_id" => $borrowerId
    ]);

    $invitations = $stmt->fetchAll();
} catch (PDOException $e) {

    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log($e->getMessage());

    http_response_code(500);
    exit("Unable to manage co-borrower invitations.");
}
?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
        content="width=device-width, initial-scale=1.0">

    <title>Invite Co-Borrower | SailouMortgage</title>

    <link rel="stylesheet" href="../assets/css/style.css">

</head>

<body class="borrower-table-page">

    <main class="borrower-table-card">

        <h2>
            Invite Co-Borrower -
            Application #<?= (int)$applicationId ?>
        </h2>

        <p>
            Invite another registered borrower to participate
            in your joint mortgage application.
        </p>

        <!-- Display errors -->
        <?php foreach ($errors as $error): ?>

            <p class="borrower-error">
                <?= e($error) ?>
            </p>

        <?php endforeach; ?>

        <!-- Display confirmation -->
        <?php if ($success): ?>

            <p class="borrower-success">
                <?= e($success) ?>
            </p>

        <?php endif; ?>

        <!-- Invitation form -->
        <form method="post" class="borrower-form">

            <input type="hidden"
                name="csrf_token"
                value="<?= e($_SESSION["csrf_token"]) ?>">

            <label for="email">
                Co-Borrower Email Address
            </label>

            <input type="email"
                id="email"
                name="email"
                maxlength="150"
                placeholder="Enter registered borrower email"
                required>

            <small>
                The invited borrower must have a SailouMortgage account.
            </small>

            <button type="submit" class="borrower-submit-btn">
                Send Invitation
            </button>

        </form>

        <h3>Co-Borrower Invitations</h3>

        <?php if (empty($invitations)): ?>

            <p>No invitations have been sent yet.</p>

        <?php else: ?>

            <div class="borrower-table-wrapper">

                <table class="borrower-table">

                    <tr>
                        <th>Borrower Name</th>
                        <th>Email</th>
                        <th>Invitation Status</th>
                        <th>Invited At</th>
                    </tr>

                    <?php foreach ($invitations as $invitation): ?>

                        <tr>

                            <td>
                                <?= e(
                                    $invitation["first_name"] . " " .
                                        $invitation["last_name"]
                                ) ?>
                            </td>

                            <td>
                                <?= e($invitation["email"]) ?>
                            </td>

                            <td>
                                <?= e($invitation["invitation_status"]) ?>
                            </td>

                            <td>
                                <?= e($invitation["invited_at"]) ?>
                            </td>

                        </tr>

                    <?php endforeach; ?>

                </table>

            </div>

        <?php endif; ?>

        <div class="borrower-page-actions">

            <a href="edit_application.php?id=<?= (int)$applicationId ?>">
                Continue Application
            </a>

            <a href="my_applications.php">
                My Applications
            </a>

            <a href="dashboard.php">
                Back to Dashboard
            </a>

        </div>

    </main>

</body>

</html>