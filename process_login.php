<?php
session_start();
include 'db_connection.php';

// If user is already logged in, redirect to dashboard
if (isset($_SESSION['user_id'])) {
    header("Location: dashboard.php");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email']);
    $password = trim($_POST['password']);

    if (empty($email) || empty($password)) {
        header("Location: login.php?error=Please enter both email and password");
        exit;
    }

    // Query user by email
    $sql = "SELECT * FROM Users WHERE email = ?";
    $params = array($email);
    $stmt = sqlsrv_query($conn, $sql, $params);

    if ($stmt === false) {
        // Query error
        die("Database query failed: " . print_r(sqlsrv_errors(), true));
    }

    if (sqlsrv_has_rows($stmt)) {
        $user = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC);

        // Compare hashed password
        if ($password === $user['password']) {
            // Valid login: Set session
            $_SESSION['user_id'] = $user['user_id'];
            $_SESSION['full_name'] = $user['full_name'];
            $_SESSION['role'] = $user['role'];
             $_SESSION['login_success'] = "Successfully logged in! Welcome, " . $user['full_name'] . ".";

            // Redirect to dashboard
            header("Location: dashboard.php");
            exit;
        } else {
            // Password mismatch
            header("Location: login.php?error=Incorrect password");
            exit;
        }
    } else {
        // Email not found
        header("Location: login.php?error=No user found with that email");
        exit;
    }
} else {
    // Invalid request type
    header("Location: login.php?error=Invalid request method");
    exit;
}

