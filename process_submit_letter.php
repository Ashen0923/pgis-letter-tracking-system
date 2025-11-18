<?php
session_start();
require_once "db_connection.php";

// Check if user is logged in and is a Pion
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

if ($_SESSION['role'] !== 'Pion') {
    header("Location: dashboard.php?message=" . urlencode("Only Pions can submit letters."));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $subject = trim($_POST['subject']);
    $sender = trim($_POST['sender']);
    $recipient = trim($_POST['recipient']);
    $received_date = $_POST['received_date'];
    // Use PHP's current time with timezone (set in db_connection.php)
    $entered_time = date('Y-m-d H:i:s');

    // Validation
    if (empty($subject) || empty($sender) || empty($recipient) || empty($received_date)) {
        header("Location: letters/submit_letter.php?error=" . urlencode("Please fill in all required fields."));
        exit;
    }

    // Generate letter ID using stored procedure
    $generated_letter_id = '';
    $sql_generate_id = "DECLARE @NewID VARCHAR(20); EXEC sp_GenerateLetterID @NewLetterID = @NewID OUTPUT; SELECT @NewID AS letter_id;";
    $stmt_generate = sqlsrv_query($conn, $sql_generate_id);

    if ($stmt_generate === false) {
        header("Location: letters/submit_letter.php?error=" . urlencode("Error generating letter ID: " . print_r(sqlsrv_errors(), true)));
        exit;
    }

    // Get the generated letter_id from the result
    $id_row = sqlsrv_fetch_array($stmt_generate, SQLSRV_FETCH_ASSOC);
    sqlsrv_free_stmt($stmt_generate);

    if ($id_row === false || empty($id_row['letter_id'])) {
        header("Location: letters/submit_letter.php?error=" . urlencode("Failed to generate letter ID."));
        exit;
    }

    $generated_letter_id = $id_row['letter_id'];

    // Insert letter into database with the generated ID
    $sql = "INSERT INTO Letter (letter_id, subject, sender, recipient, received_date, entered_time, status) 
            VALUES (?, ?, ?, ?, ?, ?, 'Pending')";
    $params = array($generated_letter_id, $subject, $sender, $recipient, $received_date, $entered_time);
    $stmt = sqlsrv_query($conn, $sql, $params);

    if ($stmt === false) {
        header("Location: letters/submit_letter.php?error=" . urlencode("Error submitting letter: " . print_r(sqlsrv_errors(), true)));
        exit;
    }
    
    // Debug: Log the generated letter ID
    error_log("Generated Letter ID: " . $generated_letter_id);

    // Insert into tracking history
    $track_sql = "INSERT INTO Tracking_History (letter_id, from_user, to_user, action) VALUES (?, ?, NULL, 'Letter Created')";
    $track_params = array($generated_letter_id, $_SESSION['user_id']);
    
    // Debug: Log the parameters being used
    error_log("Tracking History - Letter ID: " . $generated_letter_id . ", User ID: " . $_SESSION['user_id']);
    
    $track_stmt = sqlsrv_query($conn, $track_sql, $track_params);
    
    if ($track_stmt === false) {
        // If tracking history fails, we should still show success but log the error
        error_log("Tracking history insertion failed: " . print_r(sqlsrv_errors(), true));
    } else {
        error_log("Tracking history inserted successfully");
    }

    header("Location: letters/submit_letter.php?success=" . urlencode("Letter submitted successfully! Letter ID: " . $generated_letter_id));
    exit;
} else {
    header("Location: letters/submit_letter.php?error=" . urlencode("Invalid request."));
    exit;
}

