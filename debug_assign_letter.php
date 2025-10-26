<?php
session_start();

// Check if user is logged in and is a Secretary
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

if ($_SESSION['role'] !== 'Secretary') {
    header("Location: dashboard.php?message=" . urlencode("Only Secretaries can assign letters."));
    exit;
}

include 'db_connection.php';

echo "<h2>Debug: Letter Assignment</h2>";

// Test database connection
if ($conn) {
    echo "✅ Database connection successful<br><br>";
} else {
    echo "❌ Database connection failed<br>";
    exit;
}

// Test 1: Check all letters
echo "<h3>1. All Letters in Database</h3>";
$sql_all = "SELECT letter_id, subject, status, entered_time FROM Letter ORDER BY entered_time DESC";
$stmt_all = sqlsrv_query($conn, $sql_all);
if ($stmt_all !== false) {
    echo "<table border='1'><tr><th>Letter ID</th><th>Subject</th><th>Status</th><th>Entered Time</th></tr>";
    while ($row = sqlsrv_fetch_array($stmt_all, SQLSRV_FETCH_ASSOC)) {
        echo "<tr>";
        echo "<td>" . $row['letter_id'] . "</td>";
        echo "<td>" . htmlspecialchars($row['subject']) . "</td>";
        echo "<td>" . htmlspecialchars($row['status']) . "</td>";
        echo "<td>" . ($row['entered_time'] ? $row['entered_time']->format('Y-m-d H:i:s') : 'N/A') . "</td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "❌ Query failed: " . print_r(sqlsrv_errors(), true) . "<br>";
}

// Test 2: Check unassigned letters (same query as assign_letter.php)
echo "<h3>2. Unassigned Letters (Pending or Assigned status)</h3>";
$sql_unassigned = "SELECT l.*, 
    (SELECT COUNT(*) FROM Letter_Assignment la WHERE la.letter_id = l.letter_id) as assignment_count
FROM Letter l 
WHERE l.status = 'Pending' OR l.status = 'Assigned'
ORDER BY l.entered_time DESC";

$stmt_unassigned = sqlsrv_query($conn, $sql_unassigned);
if ($stmt_unassigned !== false) {
    echo "<table border='1'><tr><th>Letter ID</th><th>Subject</th><th>Status</th><th>Assignment Count</th><th>Entered Time</th></tr>";
    $count = 0;
    while ($row = sqlsrv_fetch_array($stmt_unassigned, SQLSRV_FETCH_ASSOC)) {
        $count++;
        echo "<tr>";
        echo "<td>" . $row['letter_id'] . "</td>";
        echo "<td>" . htmlspecialchars($row['subject']) . "</td>";
        echo "<td>" . htmlspecialchars($row['status']) . "</td>";
        echo "<td>" . $row['assignment_count'] . "</td>";
        echo "<td>" . ($row['entered_time'] ? $row['entered_time']->format('Y-m-d H:i:s') : 'N/A') . "</td>";
        echo "</tr>";
    }
    echo "</table>";
    echo "<strong>Total unassigned letters found: " . $count . "</strong><br>";
} else {
    echo "❌ Unassigned letters query failed: " . print_r(sqlsrv_errors(), true) . "<br>";
}

// Test 3: Check only Pending letters
echo "<h3>3. Only Pending Letters</h3>";
$sql_pending = "SELECT letter_id, subject, status, entered_time FROM Letter WHERE status = 'Pending' ORDER BY entered_time DESC";
$stmt_pending = sqlsrv_query($conn, $sql_pending);
if ($stmt_pending !== false) {
    echo "<table border='1'><tr><th>Letter ID</th><th>Subject</th><th>Status</th><th>Entered Time</th></tr>";
    $count = 0;
    while ($row = sqlsrv_fetch_array($stmt_pending, SQLSRV_FETCH_ASSOC)) {
        $count++;
        echo "<tr>";
        echo "<td>" . $row['letter_id'] . "</td>";
        echo "<td>" . htmlspecialchars($row['subject']) . "</td>";
        echo "<td>" . htmlspecialchars($row['status']) . "</td>";
        echo "<td>" . ($row['entered_time'] ? $row['entered_time']->format('Y-m-d H:i:s') : 'N/A') . "</td>";
        echo "</tr>";
    }
    echo "</table>";
    echo "<strong>Total pending letters: " . $count . "</strong><br>";
} else {
    echo "❌ Pending letters query failed: " . print_r(sqlsrv_errors(), true) . "<br>";
}

// Test 4: Check letter assignments
echo "<h3>4. Letter Assignments</h3>";
$sql_assignments = "SELECT la.*, l.subject, u1.full_name as assigned_by_name, u2.full_name as assigned_to_name 
                    FROM Letter_Assignment la 
                    LEFT JOIN Letter l ON la.letter_id = l.letter_id 
                    LEFT JOIN Users u1 ON la.assigned_by = u1.user_id 
                    LEFT JOIN Users u2 ON la.assigned_to = u2.user_id 
                    ORDER BY la.assigned_date DESC";
$stmt_assignments = sqlsrv_query($conn, $sql_assignments);
if ($stmt_assignments !== false) {
    echo "<table border='1'><tr><th>Assignment ID</th><th>Letter ID</th><th>Subject</th><th>Assigned By</th><th>Assigned To</th><th>Assigned Date</th></tr>";
    while ($row = sqlsrv_fetch_array($stmt_assignments, SQLSRV_FETCH_ASSOC)) {
        echo "<tr>";
        echo "<td>" . $row['assignment_id'] . "</td>";
        echo "<td>" . $row['letter_id'] . "</td>";
        echo "<td>" . htmlspecialchars($row['subject']) . "</td>";
        echo "<td>" . htmlspecialchars($row['assigned_by_name']) . "</td>";
        echo "<td>" . htmlspecialchars($row['assigned_to_name']) . "</td>";
        echo "<td>" . ($row['assigned_date'] ? $row['assigned_date']->format('Y-m-d H:i:s') : 'N/A') . "</td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "❌ Assignments query failed: " . print_r(sqlsrv_errors(), true) . "<br>";
}

echo "<br><a href='letters/assign_letter.php'>Go to Assign Letter Page</a> | <a href='dashboard.php'>Back to Dashboard</a>";
?>
