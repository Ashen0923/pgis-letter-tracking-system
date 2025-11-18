<?php
/**
 * Notification Helper Functions
 * Functions to manage notifications in the PGIS Tracking System
 */

/**
 * Create a notification for a user
 * 
 * @param resource $conn Database connection
 * @param int $user_id User ID to notify
 * @param int $letter_id Letter ID (nullable)
 * @param string $notification_type Type of notification: 'assignment', 'status_change', 'reminder', 'system'
 * @param string $title Notification title
 * @param string $message Notification message
 * @param string $priority Priority: 'low', 'normal', 'high', 'urgent'
 * @param string $action_url URL to navigate to when notification is clicked
 * @param datetime $expires_at Optional expiration date
 * @return int|false Notification ID on success, false on failure
 */
function create_notification($conn, $user_id, $letter_id, $notification_type, $title, $message, $priority = 'normal', $action_url = null, $expires_at = null) {
    $sql = "INSERT INTO Notifications (user_id, letter_id, notification_type, title, message, priority, action_url, expires_at) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
    
    $params = array(
        $user_id,
        $letter_id ? $letter_id : null,
        $notification_type,
        $title,
        $message,
        $priority,
        $action_url,
        $expires_at
    );
    
    $stmt = sqlsrv_query($conn, $sql, $params);
    
    if ($stmt === false) {
        error_log("Notification creation failed: " . print_r(sqlsrv_errors(), true));
        return false;
    }
    
    // Get the inserted notification ID
    $id_sql = "SELECT MAX(notification_id) as notification_id FROM Notifications WHERE user_id = ?";
    $id_stmt = sqlsrv_query($conn, $id_sql, array($user_id));
    if ($id_stmt !== false) {
        $id_row = sqlsrv_fetch_array($id_stmt, SQLSRV_FETCH_ASSOC);
        return $id_row['notification_id'];
    }
    
    return true;
}

/**
 * Create notification when letter is assigned
 * 
 * @param resource $conn Database connection
 * @param int $letter_id Letter ID
 * @param int $assigned_by User ID who assigned the letter
 * @param int $assigned_to User ID who receives the assignment
 * @param string $note Assignment note
 * @return bool Success status
 */
function notify_letter_assigned($conn, $letter_id, $assigned_by, $assigned_to, $note = '') {
    // Get letter details
    $letter_sql = "SELECT subject FROM Letter WHERE letter_id = ?";
    $letter_stmt = sqlsrv_query($conn, $letter_sql, array($letter_id));
    $letter = null;
    if ($letter_stmt !== false) {
        $letter = sqlsrv_fetch_array($letter_stmt, SQLSRV_FETCH_ASSOC);
    } else {
        error_log("Error fetching letter in notify_letter_assigned: " . print_r(sqlsrv_errors(), true));
    }
    
    // Get assigner's name
    $assigner_sql = "SELECT full_name FROM Users WHERE user_id = ?";
    $assigner_stmt = sqlsrv_query($conn, $assigner_sql, array($assigned_by));
    $assigner = null;
    if ($assigner_stmt !== false) {
        $assigner = sqlsrv_fetch_array($assigner_stmt, SQLSRV_FETCH_ASSOC);
    } else {
        error_log("Error fetching assigner in notify_letter_assigned: " . print_r(sqlsrv_errors(), true));
    }
    $assigner_name = $assigner ? $assigner['full_name'] : 'Unknown';
    
    $title = "New Letter Assignment";
    $message = "You have been assigned Letter #{$letter_id}: " . ($letter ? htmlspecialchars($letter['subject']) : 'N/A');
    if (!empty($note)) {
        $message .= "\nNote: " . htmlspecialchars($note);
    }
    $message .= "\nAssigned by: " . $assigner_name;
    
    $action_url = "letters/my_letters.php#notifications";
    
    // Check user's notification preferences
    $pref_sql = "SELECT assignment_notifications FROM Notification_Preferences WHERE user_id = ?";
    $pref_stmt = sqlsrv_query($conn, $pref_sql, array($assigned_to));
    $pref = null;
    if ($pref_stmt !== false) {
        $pref = sqlsrv_fetch_array($pref_stmt, SQLSRV_FETCH_ASSOC);
    } else {
        // It's okay if preferences don't exist - user just hasn't set preferences yet
        // Only log if it's an actual SQL error (not just no rows)
        $errors = sqlsrv_errors();
        if ($errors && !empty($errors)) {
            error_log("Error fetching notification preferences in notify_letter_assigned: " . print_r($errors, true));
        }
    }
    
    // If preference exists and is disabled, skip notification
    if ($pref && isset($pref['assignment_notifications']) && $pref['assignment_notifications'] == 0) {
        return true; // Skip but return success
    }
    
    return create_notification($conn, $assigned_to, $letter_id, 'assignment', $title, $message, 'high', $action_url);
}

/**
 * Create notification when letter status changes
 * 
 * @param resource $conn Database connection
 * @param int $letter_id Letter ID
 * @param int $user_id User ID to notify (usually the assignee or creator)
 * @param string $old_status Previous status
 * @param string $new_status New status
 * @param int $changed_by User ID who changed the status
 * @return bool Success status
 */
function notify_status_change($conn, $letter_id, $user_id, $old_status, $new_status, $changed_by) {
    $letter_sql = "SELECT subject FROM Letter WHERE letter_id = ?";
    $letter_stmt = sqlsrv_query($conn, $letter_sql, array($letter_id));
    $letter = null;
    if ($letter_stmt !== false) {
        $letter = sqlsrv_fetch_array($letter_stmt, SQLSRV_FETCH_ASSOC);
    }
    
    $changer_sql = "SELECT full_name FROM Users WHERE user_id = ?";
    $changer_stmt = sqlsrv_query($conn, $changer_sql, array($changed_by));
    $changer = null;
    if ($changer_stmt !== false) {
        $changer = sqlsrv_fetch_array($changer_stmt, SQLSRV_FETCH_ASSOC);
    }
    $changer_name = $changer ? $changer['full_name'] : 'Unknown';
    
    $title = "Letter Status Updated";
    $message = "Letter #{$letter_id}: " . ($letter ? htmlspecialchars($letter['subject']) : 'N/A');
    $message .= "\nStatus changed from '{$old_status}' to '{$new_status}'";
    $message .= "\nChanged by: " . $changer_name;
    
    $action_url = "letters/get_letter_details.php?letter_id={$letter_id}";
    
    // Check user's notification preferences
    $pref_sql = "SELECT status_change_notifications FROM Notification_Preferences WHERE user_id = ?";
    $pref_stmt = sqlsrv_query($conn, $pref_sql, array($user_id));
    $pref = null;
    if ($pref_stmt !== false) {
        $pref = sqlsrv_fetch_array($pref_stmt, SQLSRV_FETCH_ASSOC);
    }
    
    if ($pref && isset($pref['status_change_notifications']) && $pref['status_change_notifications'] == 0) {
        return true;
    }
    
    // High priority for completed status
    $priority = ($new_status === 'Completed') ? 'urgent' : 'normal';
    
    return create_notification($conn, $user_id, $letter_id, 'status_change', $title, $message, $priority, $action_url);
}

/**
 * Get unread notification count for a user
 * 
 * @param resource $conn Database connection
 * @param int $user_id User ID
 * @return int Unread notification count
 */
function get_unread_notification_count($conn, $user_id) {
    $sql = "SELECT COUNT(*) as count 
            FROM Notifications 
            WHERE user_id = ? 
            AND is_read = 0 
            AND (expires_at IS NULL OR expires_at > GETDATE())";
    
    $stmt = sqlsrv_query($conn, $sql, array($user_id));
    if ($stmt !== false) {
        $row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC);
        return (int)$row['count'];
    }
    return 0;
}

/**
 * Mark notification as read
 * 
 * @param resource $conn Database connection
 * @param int $notification_id Notification ID
 * @param int $user_id User ID (for security check)
 * @return bool Success status
 */
function mark_notification_read($conn, $notification_id, $user_id) {
    $sql = "UPDATE Notifications 
            SET is_read = 1, read_at = GETDATE() 
            WHERE notification_id = ? AND user_id = ?";
    
    $stmt = sqlsrv_query($conn, $sql, array($notification_id, $user_id));
    return $stmt !== false;
}

/**
 * Mark all notifications as read for a user
 * 
 * @param resource $conn Database connection
 * @param int $user_id User ID
 * @return bool Success status
 */
function mark_all_notifications_read($conn, $user_id) {
    $sql = "UPDATE Notifications 
            SET is_read = 1, read_at = GETDATE() 
            WHERE user_id = ? AND is_read = 0";
    
    $stmt = sqlsrv_query($conn, $sql, array($user_id));
    return $stmt !== false;
}

/**
 * Delete notification
 * 
 * @param resource $conn Database connection
 * @param int $notification_id Notification ID
 * @param int $user_id User ID (for security check)
 * @return bool Success status
 */
function delete_notification($conn, $notification_id, $user_id) {
    $sql = "DELETE FROM Notifications WHERE notification_id = ? AND user_id = ?";
    $stmt = sqlsrv_query($conn, $sql, array($notification_id, $user_id));
    return $stmt !== false;
}

/**
 * Get notifications for a user
 * 
 * @param resource $conn Database connection
 * @param int $user_id User ID
 * @param bool $unread_only Only get unread notifications
 * @param int $limit Maximum number of notifications to return
 * @return array Array of notifications
 */
function get_user_notifications($conn, $user_id, $unread_only = false, $limit = 50) {
    $where = "n.user_id = ? AND (n.expires_at IS NULL OR n.expires_at > GETDATE())";
    $params = array($user_id);
    
    if ($unread_only) {
        $where .= " AND n.is_read = 0";
    }
    
    if ($limit > 0) {
        $sql = "SELECT TOP {$limit}
                    n.notification_id,
                    n.letter_id,
                    n.notification_type,
                    n.title,
                    n.message,
                    n.is_read,
                    n.priority,
                    n.created_at,
                    n.read_at,
                    n.action_url,
                    l.subject as letter_subject,
                    l.status as letter_status
                FROM Notifications n
                LEFT JOIN Letter l ON n.letter_id = l.letter_id
                WHERE {$where}
                ORDER BY n.created_at DESC";
    } else {
        $sql = "SELECT 
                    n.notification_id,
                    n.letter_id,
                    n.notification_type,
                    n.title,
                    n.message,
                    n.is_read,
                    n.priority,
                    n.created_at,
                    n.read_at,
                    n.action_url,
                    l.subject as letter_subject,
                    l.status as letter_status
                FROM Notifications n
                LEFT JOIN Letter l ON n.letter_id = l.letter_id
                WHERE {$where}
                ORDER BY n.created_at DESC";
    }
    
    $stmt = sqlsrv_query($conn, $sql, $params);
    $notifications = array();
    
    if ($stmt !== false) {
        while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
            $notifications[] = $row;
        }
    }
    
    return $notifications;
}
?>

