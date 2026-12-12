<?php
// Start or resume session
session_start();

// Only supervisors can access this page
if (
    !isset($_SESSION["user_id"]) ||
    ($_SESSION["role"] ?? "") !== "supervisor"
) {
    header("Location: ../login.php?role=broker");
    exit;
}

// Connect to PostgreSQL
require __DIR__ . "/../includes/db.php";

// Get the logged-in supervisor's ID
$supervisorId = $_SESSION["user_id"];

// Retrieve only brokers assigned to this supervisor
$sql = "SELECT broker_id, first_name, last_name, email
        FROM mortgage_app.broker
        WHERE role = 'broker'
        AND supervisor_id = :supervisor_id
        ORDER BY first_name, last_name";

$stmt = $pdo->prepare($sql);
$stmt->execute(["supervisor_id" => $supervisorId]);

$brokers = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>My Brokers | SailouMortgage</title>

    <link rel="stylesheet" href="../assets/css/style.css">
</head>

<body class="broker-table-page">

    <main class="broker-table-card">

        <h2>My Supervised Brokers</h2>

        <p>View and search brokers assigned to your team.</p>

        <!-- Search brokers -->
        <div class="broker-search">

            <label for="brokerSearch">Search Brokers</label>

            <input type="search"
                id="brokerSearch"
                placeholder="Enter broker name or email"
                autocomplete="off">

        </div>

        <!-- AJAX search results -->
        <div id="searchResults"
            class="broker-search-results"
            aria-live="polite">
        </div>

        <?php if (empty($brokers)): ?>

            <p>No brokers assigned to you yet.</p>

        <?php else: ?>

            <!-- Display supervised brokers -->
            <div class="broker-table-wrapper">

                <table class="broker-table broker-team-table">

                    <tr>
                        <th>Broker ID</th>
                        <th>First Name</th>
                        <th>Last Name</th>
                        <th>Email</th>
                        <th>View Profile</th>
                    </tr>

                    <?php foreach ($brokers as $broker): ?>

                        <tr>

                            <td><?= (int)$broker["broker_id"] ?></td>

                            <td>
                                <?= htmlspecialchars(
                                    $broker["first_name"],
                                    ENT_QUOTES,
                                    "UTF-8"
                                ) ?>
                            </td>

                            <td>
                                <?= htmlspecialchars(
                                    $broker["last_name"],
                                    ENT_QUOTES,
                                    "UTF-8"
                                ) ?>
                            </td>

                            <td>
                                <?= htmlspecialchars(
                                    $broker["email"],
                                    ENT_QUOTES,
                                    "UTF-8"
                                ) ?>
                            </td>

                            <td>

                                <a href="view_broker.php?id=<?= (int)$broker["broker_id"] ?>">
                                    View Profile
                                </a>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                </table>

            </div>

        <?php endif; ?>

        <!-- Page navigation -->
        <div class="broker-table-actions">

            <a href="dashboard.php">Back to Dashboard</a>

        </div>

    </main>

    <script>
        // Get the search box and results area
        const searchInput = document.getElementById("brokerSearch");
        const results = document.getElementById("searchResults");
        const brokersTable = document.querySelector(".broker-team-table");

        let searchTimer;

        // Search when the supervisor types
        searchInput.addEventListener("input", function() {

            clearTimeout(searchTimer);

            const search = searchInput.value.trim();

            results.replaceChildren();

            // Hide the original table while searching
            if (brokersTable) {
                brokersTable.hidden = search !== "";
            }

            if (search === "") {
                return;
            }

            // Wait briefly before sending the request
            searchTimer = setTimeout(async function() {

                try {

                    // Send AJAX request
                    const response = await fetch(
                        "search_brokers.php?search=" +
                        encodeURIComponent(search)
                    );

                    if (!response.ok) {
                        throw new Error("Search failed");
                    }

                    const brokers = await response.json();

                    // Ignore outdated search results
                    if (searchInput.value.trim() !== search) {
                        return;
                    }

                    results.replaceChildren();

                    if (brokers.length === 0) {

                        results.textContent = "No matching brokers found.";
                        return;

                    }

                    const list = document.createElement("ul");

                    brokers.forEach(function(broker) {

                        const item = document.createElement("li");
                        const link = document.createElement("a");

                        // Validate broker ID
                        const brokerId = Number(broker.broker_id);

                        if (!Number.isSafeInteger(brokerId) || brokerId <= 0) {
                            return;
                        }

                        // Link to broker profile
                        link.href = "view_broker.php?id=" + brokerId;

                        // Display broker information safely
                        link.textContent =
                            broker.first_name + " " +
                            broker.last_name + " (" +
                            broker.email + ")";

                        item.appendChild(link);
                        list.appendChild(item);

                    });

                    results.appendChild(list);

                } catch (error) {

                    if (searchInput.value.trim() === search) {
                        results.textContent = "Unable to search brokers.";
                    }

                }

            }, 300);

        });
    </script>

</body>

</html>