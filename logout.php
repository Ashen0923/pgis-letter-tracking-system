<?php
session_start();

// If secretary is acting as director, restore secretary session
if (isset($_SESSION['acting_as_director']) && $_SESSION['acting_as_director'] === true) {
    if (isset($_SESSION['original_user_id'])) {
        $_SESSION['user_id'] = $_SESSION['original_user_id'];
        $_SESSION['full_name'] = $_SESSION['original_full_name'];
        $_SESSION['role'] = $_SESSION['original_role'];
        unset($_SESSION['acting_as_director']);
        unset($_SESSION['original_user_id']);
        unset($_SESSION['original_full_name']);
        unset($_SESSION['original_role']);
        header("Location: login.php?message=" . urlencode("Logged out from Director's system. Please login again as Secretary."));
        exit;
    }
}

session_destroy();
header("Location: index.php");
exit;
