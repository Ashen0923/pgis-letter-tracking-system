<?php
session_start();
include 'db_connection.php';

echo "<h2>Letter Flow Test</h2>";

// Test 1: Check if we can connect to database
echo "<h3>1. Database Connection Test</h3>";
if ($conn) {
    echo "✅ Database connection successful<br>";
} else {
    echo "❌ Database connection failed<br>";
    exit;
}

// Test 2: Check recent letters
echo "<h3>2. Recent Letters Test</h3>";
$sql_recent = "SELECT TOP 10 letter_id, subject, status, entered_time FROM Letter ORDER BY entered_time DESC";
$stmt_recent = sqlsrv_query($conn, $sql_recent);
if ($stmt_recent !== false) {
    echo "✅ Recent letters query successful<br>";
    echo "<table border='1'><tr><th>Letter ID</th><th>Subject</th><th>Status</th><th>Entered Time</th></tr>";
    while ($row = sqlsrv_fetch_array($stmt_recent, SQLSRV_FETCH_ASSOC)) {
        echo "<tr>";
        echo "<td>" . $row['letter_id'] . "</td>";
        echo "<td>" . htmlspecialchars($row['subject']) . "</td>";
        echo "<td>" . htmlspecialchars($row['status']) . "</td>";
        echo "<td>" . ($row['entered_time'] ? $row['entered_time']->format('Y-m-d H:i:s') : 'N/A') . "</td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "❌ Recent letters query failed: " . print_r(sqlsrv_errors(), true) . "<br>";
}

// Test 3: Check unassigned letters (same query as assign_letter.php)
echo "<h3>3. Unassigned Letters Test</h3>";
$sql_unassigned = "SELECT l.*, 
    (SELECT COUNT(*) FROM Letter_Assignment la WHERE la.letter_id = l.letter_id) as assignment_count
FROM Letter l 
WHERE l.status = 'Pending' OR l.status = 'Assigned'
ORDER BY l.entered_time DESC";

$stmt_unassigned = sqlsrv_query($conn, $sql_unassigned);
if ($stmt_unassigned !== false) {
    echo "✅ Unassigned letters query successful<br>";
    $count = 0;
    echo "<table border='1'><tr><th>Letter ID</th><th>Subject</th><th>Status</th><th>Assignment Count</th></tr>";
    while ($row = sqlsrv_fetch_array($stmt_unassigned, SQLSRV_FETCH_ASSOC)) {
        $count++;
        echo "<tr>";
        echo "<td>" . $row['letter_id'] . "</td>";
        echo "<td>" . htmlspecialchars($row['subject']) . "</td>";
        echo "<td>" . htmlspecialchars($row['status']) . "</td>";
        echo "<td>" . $row['assignment_count'] . "</td>";
        echo "</tr>";
    }
    echo "</table>";
    echo "Total unassigned letters: " . $count . "<br>";
} else {
    echo "❌ Unassigned letters query failed: " . print_r(sqlsrv_errors(), true) . "<br>";
}

// Test 4: Check if there are any letters with 'Pending' status
echo "<h3>4. Pending Letters Test</h3>";
$sql_pending = "SELECT COUNT(*) as pending_count FROM Letter WHERE status = 'Pending'";
$stmt_pending = sqlsrv_query($conn, $sql_pending);
if ($stmt_pending !== false) {
    $row = sqlsrv_fetch_array($stmt_pending, SQLSRV_FETCH_ASSOC);
    echo "✅ Pending letters count: " . $row['pending_count'] . "<br>";
} else {
    echo "❌ Pending letters query failed: " . print_r(sqlsrv_errors(), true) . "<br>";
}

// Test 5: Check letter assignment table
echo "<h3>5. Letter Assignment Table Test</h3>";
$sql_assignments = "SELECT COUNT(*) as assignment_count FROM Letter_Assignment";
$stmt_assignments = sqlsrv_query($conn, $sql_assignments);
if ($stmt_assignments !== false) {
    $row = sqlsrv_fetch_array($stmt_assignments, SQLSRV_FETCH_ASSOC);
    echo "✅ Total assignments: " . $row['assignment_count'] . "<br>";
} else {
    echo "❌ Assignment table query failed: " . print_r(sqlsrv_errors(), true) . "<br>";
}

echo "<br><a href='dashboard.php'>Back to Dashboard</a>";
?>
