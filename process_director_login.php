<?php
session_start();
include 'db_connection.php';

// Check if user is logged in as Secretary
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'Secretary') {
    header("Location: login.php?error=" . urlencode("Only Secretaries can access Director's system."));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $director_id = isset($_POST['director_id']) ? (int)$_POST['director_id'] : 0;
    $director_email = isset($_POST['director_email']) ? trim($_POST['director_email']) : '';
    $director_password = trim($_POST['director_password']);
    $secretary_id = $_SESSION['user_id'];
    $secretary_name = $_SESSION['full_name'];
    
    if (empty($director_password)) {
        header("Location: director_login.php?error=" . urlencode("Please enter Director's password."));
        exit;
    }
    
    // If director_id is not set, try to get it from email
    if ($director_id <= 0 && !empty($director_email)) {
        $email_sql = "SELECT user_id FROM Users WHERE email = ? AND role = 'Director'";
        $email_stmt = sqlsrv_query($conn, $email_sql, array($director_email));
        if ($email_stmt !== false && sqlsrv_has_rows($email_stmt)) {
            $email_row = sqlsrv_fetch_array($email_stmt, SQLSRV_FETCH_ASSOC);
            $director_id = $email_row['user_id'];
        }
    }
    
    if ($director_id <= 0) {
        header("Location: director_login.php?error=" . urlencode("Please select a Director."));
        exit;
    }
    
    // Get Director's details
    $sql = "SELECT * FROM Users WHERE user_id = ? AND role = 'Director'";
    $params = array($director_id);
    $stmt = sqlsrv_query($conn, $sql, $params);
    
    if ($stmt === false || !sqlsrv_has_rows($stmt)) {
        header("Location: director_login.php?error=" . urlencode("Director not found."));
        exit;
    }
    
    $director = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC);
    
    // Verify password
    if ($director_password === $director['password']) {
        // Store original secretary session data
        $_SESSION['original_user_id'] = $secretary_id;
        $_SESSION['original_full_name'] = $secretary_name;
        $_SESSION['original_role'] = 'Secretary';
        $_SESSION['acting_as_director'] = true;
        
        // Switch to Director's session
        $_SESSION['user_id'] = $director['user_id'];
        $_SESSION['full_name'] = $director['full_name'];
        $_SESSION['role'] = $director['role'];
        $_SESSION['login_success'] = "Successfully logged in as Director! Acting on behalf of " . $secretary_name . ".";
        
        // Redirect to dashboard
        header("Location: dashboard.php");
        exit;
    } else {
        header("Location: director_login.php?error=" . urlencode("Incorrect Director password."));
        exit;
    }
} else {
    header("Location: director_login.php?error=" . urlencode("Invalid request method."));
    exit;
}


