<?php
/**
 * Notification Actions Handler
 * Handles mark as read, delete, and other notification actions
 */
session_start();

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

include '../db_connection.php';
require_once '../includes/notification_functions.php';

$user_id = $_SESSION['user_id'];
$action = isset($_GET['action']) ? $_GET['action'] : '';
$notification_id = isset($_GET['notification_id']) ? (int)$_GET['notification_id'] : 0;

header('Content-Type: application/json');

switch ($action) {
    case 'mark_read':
        if ($notification_id > 0) {
            $result = mark_notification_read($conn, $notification_id, $user_id);
            if ($result) {
                echo json_encode(['success' => true, 'message' => 'Notification marked as read']);
            } else {
                echo json_encode(['success' => false, 'message' => 'Failed to mark notification as read']);
            }
        } else {
            echo json_encode(['success' => false, 'message' => 'Invalid notification ID']);
        }
        break;
    
    case 'mark_all_read':
        $result = mark_all_notifications_read($conn, $user_id);
        if ($result) {
            echo json_encode(['success' => true, 'message' => 'All notifications marked as read']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Failed to mark notifications as read']);
        }
        break;
    
    case 'delete':
        if ($notification_id > 0) {
            $result = delete_notification($conn, $notification_id, $user_id);
            if ($result) {
                echo json_encode(['success' => true, 'message' => 'Notification deleted']);
            } else {
                echo json_encode(['success' => false, 'message' => 'Failed to delete notification']);
            }
        } else {
            echo json_encode(['success' => false, 'message' => 'Invalid notification ID']);
        }
        break;
    
    case 'get_count':
        $count = get_unread_notification_count($conn, $user_id);
        echo json_encode(['success' => true, 'count' => $count]);
        break;
    
    default:
        echo json_encode(['success' => false, 'message' => 'Invalid action']);
        break;
}
?>


