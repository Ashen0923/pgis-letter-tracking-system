<?php
session_start();

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit;
}

include '../db_connection.php';
require_once '../includes/notification_functions.php';

$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['role'];

$assignError = '';
$assignSuccess = '';

// Handle batch assignment submission (for PION)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['assign_action']) && $_POST['assign_action'] === 'batch_assign') {
    if (!isset($_POST['assignments']) || !is_array($_POST['assignments'])) {
        $assignError = 'No letters selected for assignment.';
    } else {
        $assignments = $_POST['assignments'];
        $success_count = 0;
        $error_count = 0;
        
        foreach ($assignments as $assignment) {
            $letter_id = isset($assignment['letter_id']) ? trim($assignment['letter_id']) : '';
            $assigned_to = isset($assignment['assigned_to']) ? (int)$assignment['assigned_to'] : 0;
            $note = isset($assignment['note']) ? trim($assignment['note']) : '';
            
            if (!empty($letter_id) && $assigned_to > 0) {
                // Verify the letter was created by this user (for PION)
                if ($user_role === 'Pion') {
        $verify_sql = "SELECT 1 FROM Tracking_History WHERE letter_id = ? AND from_user = ? AND action = 'Letter Created'";
                    $verify_stmt = sqlsrv_query($conn, $verify_sql, array($letter_id, $user_id));
        $is_mine = ($verify_stmt !== false) ? sqlsrv_fetch($verify_stmt) : false;
        
                    if (!$is_mine) {
                        $error_count++;
                        continue;
                    }
                }
                
            // Insert assignment into Letter_Assignment table
            $ins_sql = "INSERT INTO Letter_Assignment (letter_id, assigned_by, assigned_to, note) VALUES (?, ?, ?, ?)";
                $ins_params = array($letter_id, $user_id, $assigned_to, $note);
            $ins_stmt = sqlsrv_query($conn, $ins_sql, $ins_params);

            if ($ins_stmt === false) {
                    $error_count++;
            } else {
                // Update letter status in Letter table
                    $upd_sql = "UPDATE Letter SET status = 'Assigned' WHERE letter_id = ?";
                    sqlsrv_query($conn, $upd_sql, array($letter_id));
                
                // Insert into Tracking_History table
                $track_sql = "INSERT INTO Tracking_History (letter_id, from_user, to_user, action) VALUES (?, ?, ?, ?)";
                    $track_params = array($letter_id, $user_id, $assigned_to, 'Assigned');
                sqlsrv_query($conn, $track_sql, $track_params);
                
                // Create notification for assigned user
                    notify_letter_assigned($conn, $letter_id, $user_id, $assigned_to, $note);
                    
                    $success_count++;
                }
            } else {
                $error_count++;
            }
        }
        
        if ($success_count > 0) {
            $assignSuccess = "All letters assigned successfully! ({$success_count} letter(s) assigned)";
        } else {
            $assignError = "Failed to assign letters. Please check your selections.";
        }
    }
}

// Handle batch assignment for Secretary (from Pion/Director/Other Officers)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['assign_action']) && $_POST['assign_action'] === 'secretary_batch_assign') {
    $source_type = isset($_POST['source_type']) ? $_POST['source_type'] : ''; // 'pion', 'director', 'officers'
    
    if (!isset($_POST['assignments']) || !is_array($_POST['assignments'])) {
        $assignError = 'No letters selected for assignment.';
    } else {
        $assignments = $_POST['assignments'];
        $completed_count = 0;
        $assigned_count = 0;
        $error_count = 0;
        
        foreach ($assignments as $assignment) {
            $letter_id = isset($assignment['letter_id']) ? trim($assignment['letter_id']) : '';
            $assigned_to = isset($assignment['assigned_to']) ? (int)$assignment['assigned_to'] : 0;
            $status = isset($assignment['status']) ? trim($assignment['status']) : 'Assigned';
            $note = isset($assignment['note']) ? trim($assignment['note']) : '';
            
            if (!empty($letter_id)) {
                // If status is Completed, don't require assigned_to
                if ($status === 'Completed') {
                    // Update status to Completed
                    $upd_sql = "UPDATE Letter SET status = 'Completed' WHERE letter_id = ?";
                    sqlsrv_query($conn, $upd_sql, array($letter_id));
                    
                    // Insert into Tracking_History
                    $track_sql = "INSERT INTO Tracking_History (letter_id, from_user, to_user, action) VALUES (?, ?, NULL, 'Completed')";
                    sqlsrv_query($conn, $track_sql, array($letter_id, $user_id));
                    
                    // Remove from Letter_Assignment table for completed letters
                    $del_sql = "DELETE FROM Letter_Assignment WHERE letter_id = ? AND assigned_by = ?";
                    sqlsrv_query($conn, $del_sql, array($letter_id, $user_id));
                    
                    $completed_count++;
                } elseif ($status === 'Assigned' && $assigned_to > 0) {
                    // For Assigned status, require assigned_to
                    // Insert assignment into Letter_Assignment table
                    $ins_sql = "INSERT INTO Letter_Assignment (letter_id, assigned_by, assigned_to, note) VALUES (?, ?, ?, ?)";
                    $ins_params = array($letter_id, $user_id, $assigned_to, $note);
                    $ins_stmt = sqlsrv_query($conn, $ins_sql, $ins_params);

                    if ($ins_stmt === false) {
                        $error_count++;
                    } else {
                        // Update letter status in Letter table
                        $upd_sql = "UPDATE Letter SET status = ? WHERE letter_id = ?";
                        sqlsrv_query($conn, $upd_sql, array($status, $letter_id));
                        
                        // Insert into Tracking_History table
                        $track_sql = "INSERT INTO Tracking_History (letter_id, from_user, to_user, action) VALUES (?, ?, ?, ?)";
                        $track_params = array($letter_id, $user_id, $assigned_to, $status);
                        sqlsrv_query($conn, $track_sql, $track_params);
                        
                        // Create notification for assigned user
                        notify_letter_assigned($conn, $letter_id, $user_id, $assigned_to, $note);
                        
                        $assigned_count++;
                    }
                } else {
                    $error_count++;
                }
            } else {
                $error_count++;
            }
        }
        
        // Build success message
        $message_parts = array();
        if ($completed_count > 0) {
            $message_parts[] = "{$completed_count} letter(s) completed";
        }
        if ($assigned_count > 0) {
            $message_parts[] = "{$assigned_count} letter(s) assigned";
        }
        
        if ($completed_count > 0 || $assigned_count > 0) {
            $assignSuccess = "Processed successfully! " . implode(' and ', $message_parts) . ".";
        } else {
            $assignError = "Failed to process letters. Please check your selections.";
        }
    }
}

// Handle batch assignment for Officers (from other users)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['assign_action']) && $_POST['assign_action'] === 'officer_batch_assign') {
    if (!isset($_POST['assignments']) || !is_array($_POST['assignments'])) {
        $assignError = 'No letters selected for assignment.';
    } else {
        $assignments = $_POST['assignments'];
        $completed_count = 0;
        $assigned_count = 0;
        $error_count = 0;
        $completed_letters = array();
        $assigned_letters = array();
        
        foreach ($assignments as $assignment) {
            $letter_id = isset($assignment['letter_id']) ? trim($assignment['letter_id']) : '';
            $assigned_to = isset($assignment['assigned_to']) ? (int)$assignment['assigned_to'] : 0;
            $status = isset($assignment['status']) ? trim($assignment['status']) : 'Assigned';
            $note = isset($assignment['note']) ? trim($assignment['note']) : '';
            
            if (!empty($letter_id)) {
                // If status is Completed, don't require assigned_to
                if ($status === 'Completed') {
                    // Get letter details for notification
                    $letter_sql = "SELECT subject FROM Letter WHERE letter_id = ?";
                    $letter_stmt = sqlsrv_query($conn, $letter_sql, array($letter_id));
                    $letter_data = sqlsrv_fetch_array($letter_stmt, SQLSRV_FETCH_ASSOC);
                    
                    // Update status to Completed
                    $upd_sql = "UPDATE Letter SET status = 'Completed' WHERE letter_id = ?";
                    sqlsrv_query($conn, $upd_sql, array($letter_id));
                    
                    // Insert into Tracking_History
                    $track_sql = "INSERT INTO Tracking_History (letter_id, from_user, to_user, action) VALUES (?, ?, NULL, 'Completed')";
                    sqlsrv_query($conn, $track_sql, array($letter_id, $user_id));
                    
                    // Note: We keep the record in Letter_Assignment table for history
                    // Completed letters are filtered out in the UI queries
                    
                    // Add to completed letters list
                    $completed_letters[] = $letter_id;
                    $completed_count++;
                } elseif ($status === 'Assigned' && $assigned_to > 0) {
                // For Assigned status, require assigned_to
                    // Insert assignment into Letter_Assignment table
                    $ins_sql = "INSERT INTO Letter_Assignment (letter_id, assigned_by, assigned_to, note) VALUES (?, ?, ?, ?)";
                    $ins_params = array($letter_id, $user_id, $assigned_to, $note);
                    $ins_stmt = sqlsrv_query($conn, $ins_sql, $ins_params);

                    if ($ins_stmt === false) {
                        $error_count++;
                    } else {
                        // Update letter status in Letter table
                        $upd_sql = "UPDATE Letter SET status = ? WHERE letter_id = ?";
                        sqlsrv_query($conn, $upd_sql, array($status, $letter_id));
                        
                        // Insert into Tracking_History table
                        $track_sql = "INSERT INTO Tracking_History (letter_id, from_user, to_user, action) VALUES (?, ?, ?, ?)";
                        $track_params = array($letter_id, $user_id, $assigned_to, $status);
                        sqlsrv_query($conn, $track_sql, $track_params);
                        
                        // Create notification for assigned user
                        notify_letter_assigned($conn, $letter_id, $user_id, $assigned_to, $note);
                        
                        // Add to assigned letters list
                        $assigned_letters[] = $letter_id;
                        $assigned_count++;
                    }
                } else {
                    $error_count++;
                }
            } else {
                $error_count++;
            }
        }
        
        // Build success message
        $message_parts = array();
        if ($completed_count > 0) {
            $message_parts[] = "{$completed_count} letter(s) completed";
        }
        if ($assigned_count > 0) {
            $message_parts[] = "{$assigned_count} letter(s) assigned";
        }
        
        if ($completed_count > 0 || $assigned_count > 0) {
            $assignSuccess = "Processed successfully! " . implode(' and ', $message_parts) . ".";
        } else {
            $assignError = "Failed to process letters. Please check your selections.";
        }
    }
}

// Handle proceed action for Letters Assigned to Me (for PION)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['assign_action']) && $_POST['assign_action'] === 'proceed_assigned') {
    if (!isset($_POST['letter_actions']) || !is_array($_POST['letter_actions'])) {
        $assignError = 'No letters selected.';
    } else {
        $letter_actions = $_POST['letter_actions'];
        $completed_count = 0;
        $assigned_count = 0;
        $error_count = 0;
        $completed_letters = array();
        $assigned_letters = array();
        
        foreach ($letter_actions as $action_data) {
            $letter_id = isset($action_data['letter_id']) ? trim($action_data['letter_id']) : '';
            $action_type = isset($action_data['action_type']) ? $action_data['action_type'] : '';
            $assigned_to = isset($action_data['assigned_to']) ? (int)$action_data['assigned_to'] : 0;
            
            if (!empty($letter_id)) {
                if ($action_type === 'Completed') {
                    // Update status to Completed
                    $upd_sql = "UPDATE Letter SET status = 'Completed' WHERE letter_id = ?";
                    sqlsrv_query($conn, $upd_sql, array($letter_id));
                    
                    // Insert into Tracking_History
                    $track_sql = "INSERT INTO Tracking_History (letter_id, from_user, to_user, action) VALUES (?, ?, NULL, 'Completed')";
                    sqlsrv_query($conn, $track_sql, array($letter_id, $user_id));
                    
                    // Remove from Letter_Assignment table for completed letters
                    $del_sql = "DELETE FROM Letter_Assignment WHERE letter_id = ?";
                    sqlsrv_query($conn, $del_sql, array($letter_id));
                    
                    $completed_count++;
                } elseif ($action_type === 'Assigned' && $assigned_to > 0) {
                    // Assign to another user
                    $ins_sql = "INSERT INTO Letter_Assignment (letter_id, assigned_by, assigned_to, note) VALUES (?, ?, ?, ?)";
                    $ins_params = array($letter_id, $user_id, $assigned_to, 'Reassigned by ' . $_SESSION['full_name']);
                    $ins_stmt = sqlsrv_query($conn, $ins_sql, $ins_params);

                    if ($ins_stmt !== false) {
                        // Update letter status
                        $upd_sql = "UPDATE Letter SET status = 'Assigned' WHERE letter_id = ?";
                        sqlsrv_query($conn, $upd_sql, array($letter_id));
                        
                        // Insert into Tracking_History
                        $track_sql = "INSERT INTO Tracking_History (letter_id, from_user, to_user, action) VALUES (?, ?, ?, ?)";
                        $track_params = array($letter_id, $user_id, $assigned_to, 'Assigned');
                        sqlsrv_query($conn, $track_sql, $track_params);
                        
                        // Create notification
                        notify_letter_assigned($conn, $letter_id, $user_id, $assigned_to, 'Reassigned');
                        
                        $assigned_count++;
                    } else {
                        $error_count++;
                    }
                } else {
                    $error_count++;
                }
            }
        }
        
        // Build success message
        $message_parts = array();
        if ($completed_count > 0) {
            $message_parts[] = "{$completed_count} letter(s) completed";
        }
        if ($assigned_count > 0) {
            $message_parts[] = "{$assigned_count} letter(s) assigned";
        }
        
        if ($completed_count > 0 || $assigned_count > 0) {
            $assignSuccess = "Processed successfully! " . implode(' and ', $message_parts) . ".";
        } else {
            $assignError = "Failed to process letters.";
        }
    }
}

// Get current tab from URL parameter
$current_tab = isset($_GET['tab']) ? trim($_GET['tab']) : 'assign';
// Validate tab name
$valid_tabs = array('assign', 'created', 'assigned', 'local');
if (!in_array($current_tab, $valid_tabs)) {
    $current_tab = 'assign';
}

// Get filter parameters for Letters Created tab
$filter_letter_id = isset($_GET['filter_letter_id']) ? trim($_GET['filter_letter_id']) : '';
$filter_subject = isset($_GET['filter_subject']) ? trim($_GET['filter_subject']) : '';
$filter_received_date = isset($_GET['filter_received_date']) ? trim($_GET['filter_received_date']) : '';
$filter_sender = isset($_GET['filter_sender']) ? trim($_GET['filter_sender']) : '';

// Get data based on user role
if ($user_role === 'Pion') {
    // Letters created by this Pion with filters
    $sql_created = "SELECT 
        l.letter_id,
        l.subject,
        l.sender,
        l.recipient,
        l.received_date,
        l.entered_time,
        l.status
    FROM Letter l
    INNER JOIN Tracking_History th ON l.letter_id = th.letter_id
    WHERE th.from_user = ? AND th.action = 'Letter Created'";
    
    $params_created = array($user_id);
    
    // Add filters
    if (!empty($filter_letter_id)) {
        $sql_created .= " AND l.letter_id = ?";
        $params_created[] = $filter_letter_id;
    }
    if (!empty($filter_subject)) {
        $sql_created .= " AND l.subject LIKE ?";
        $params_created[] = '%' . $filter_subject . '%';
    }
    if (!empty($filter_received_date)) {
        $sql_created .= " AND l.received_date = ?";
        $params_created[] = $filter_received_date;
    }
    if (!empty($filter_sender)) {
        $sql_created .= " AND l.sender LIKE ?";
        $params_created[] = '%' . $filter_sender . '%';
    }
    
    $sql_created .= " ORDER BY l.entered_time DESC";
    
    $stmt_created = sqlsrv_query($conn, $sql_created, $params_created);
    $letters_created = array();
    if ($stmt_created !== false) {
        while ($row = sqlsrv_fetch_array($stmt_created, SQLSRV_FETCH_ASSOC)) {
            $letters_created[] = $row;
        }
    }
    
    // Get letters assigned TO Pion FROM Director (exclude completed letters)
    $sql_director_letters = "SELECT 
        l.letter_id,
        l.subject,
        l.sender,
        l.status,
        la.assigned_date,
        u2.full_name as assigned_by_name
    FROM Letter l
    INNER JOIN Letter_Assignment la ON l.letter_id = la.letter_id 
    INNER JOIN Users u2 ON la.assigned_by = u2.user_id
    WHERE la.assigned_to = ?
    AND u2.role = 'Director'
    AND l.status != 'Completed'
        AND la.assigned_date = (
            SELECT MAX(assigned_date) 
            FROM Letter_Assignment la2 
        WHERE la2.letter_id = l.letter_id AND la2.assigned_to = ?
    )
    AND l.letter_id NOT IN (
        SELECT DISTINCT letter_id 
        FROM Letter_Assignment la3 
        WHERE la3.assigned_by = ? AND la3.assigned_date > la.assigned_date
    )
    ORDER BY la.assigned_date DESC";
    
    $stmt_director = sqlsrv_query($conn, $sql_director_letters, array($user_id, $user_id, $user_id));
    $letters_from_director = array();
    if ($stmt_director !== false) {
        while ($row = sqlsrv_fetch_array($stmt_director, SQLSRV_FETCH_ASSOC)) {
            $letters_from_director[] = $row;
        }
    }
    
    // Get letters assigned TO Pion FROM Other Officers (including Secretary, not Pion, not Director, exclude completed letters)
    $sql_officers_letters = "SELECT 
        l.letter_id,
        l.subject,
        l.sender,
        l.status,
        la.assigned_date,
        u2.full_name as assigned_by_name,
        u2.role as assigned_by_role
    FROM Letter l
    INNER JOIN Letter_Assignment la ON l.letter_id = la.letter_id
    INNER JOIN Users u2 ON la.assigned_by = u2.user_id
    WHERE la.assigned_to = ?
    AND u2.role NOT IN ('Pion', 'Director')
    AND l.status != 'Completed'
    AND la.assigned_date = (
        SELECT MAX(assigned_date) 
        FROM Letter_Assignment la2 
        WHERE la2.letter_id = l.letter_id AND la2.assigned_to = ?
    )
    AND l.letter_id NOT IN (
        SELECT DISTINCT letter_id 
        FROM Letter_Assignment la3 
        WHERE la3.assigned_by = ? AND la3.assigned_date > la.assigned_date
    )
    ORDER BY la.assigned_date DESC";
    
    $stmt_officers = sqlsrv_query($conn, $sql_officers_letters, array($user_id, $user_id, $user_id));
    $letters_from_officers = array();
    if ($stmt_officers !== false) {
        while ($row = sqlsrv_fetch_array($stmt_officers, SQLSRV_FETCH_ASSOC)) {
            $letters_from_officers[] = $row;
        }
    }
    
    // Get letters available for assignment - letters created by this PION with 'Pending' status that haven't been assigned yet
    $sql_available = "SELECT l.letter_id, l.subject, l.status
                     FROM Letter l
                     INNER JOIN Tracking_History th ON l.letter_id = th.letter_id
                     WHERE th.from_user = ? 
                     AND th.action = 'Letter Created'
                     AND l.status = 'Pending'
                     AND l.letter_id NOT IN (
                         SELECT DISTINCT letter_id 
                         FROM Letter_Assignment
                     )
                     ORDER BY l.entered_time DESC";
    $stmt_available = sqlsrv_query($conn, $sql_available, array($user_id));
    $available_letters = array();
    if ($stmt_available !== false) {
        while ($row = sqlsrv_fetch_array($stmt_available, SQLSRV_FETCH_ASSOC)) {
            $available_letters[] = $row;
        }
    }
    
    // Get letters assigned BY Pion (for Local Letters tab) - split into Secretary and Other Officers
    $filter_local_letter_id = isset($_GET['filter_local_letter_id']) ? trim($_GET['filter_local_letter_id']) : '';
    $filter_local_subject = isset($_GET['filter_local_subject']) ? trim($_GET['filter_local_subject']) : '';
    $filter_local_sender = isset($_GET['filter_local_sender']) ? trim($_GET['filter_local_sender']) : '';
    $filter_local_assigned_date = isset($_GET['filter_local_assigned_date']) ? trim($_GET['filter_local_assigned_date']) : '';
    $filter_local_received_date = isset($_GET['filter_local_received_date']) ? trim($_GET['filter_local_received_date']) : '';
    
    // Get letters assigned TO Secretary BY Pion
    $sql_local_secretary = "SELECT 
        l.letter_id,
        l.subject,
        l.sender,
        l.recipient,
        l.received_date,
        l.status,
        la.assigned_date,
        la.note,
        u1.full_name as assigned_to_name,
        u1.role as assigned_to_role
    FROM Letter l
    INNER JOIN Letter_Assignment la ON l.letter_id = la.letter_id
    INNER JOIN Users u1 ON la.assigned_to = u1.user_id
    WHERE la.assigned_by = ?
    AND u1.role = 'Secretary'";
    
    $params_local_secretary = array($user_id);
    
    if (!empty($filter_local_letter_id)) {
        $sql_local_secretary .= " AND l.letter_id = ?";
        $params_local_secretary[] = $filter_local_letter_id;
    }
    if (!empty($filter_local_subject)) {
        $sql_local_secretary .= " AND l.subject LIKE ?";
        $params_local_secretary[] = '%' . $filter_local_subject . '%';
    }
    if (!empty($filter_local_sender)) {
        $sql_local_secretary .= " AND l.sender LIKE ?";
        $params_local_secretary[] = '%' . $filter_local_sender . '%';
    }
    if (!empty($filter_local_assigned_date)) {
        $sql_local_secretary .= " AND CAST(la.assigned_date AS DATE) = ?";
        $params_local_secretary[] = $filter_local_assigned_date;
    }
    if (!empty($filter_local_received_date)) {
        $sql_local_secretary .= " AND l.received_date = ?";
        $params_local_secretary[] = $filter_local_received_date;
    }
    
    $sql_local_secretary .= " ORDER BY la.assigned_date DESC";
    
    $stmt_local_secretary = sqlsrv_query($conn, $sql_local_secretary, $params_local_secretary);
    $local_letters_secretary = array();
    if ($stmt_local_secretary !== false) {
        while ($row = sqlsrv_fetch_array($stmt_local_secretary, SQLSRV_FETCH_ASSOC)) {
            $local_letters_secretary[] = $row;
        }
    }
    
    // Get letters assigned TO Other Officers (excluding Secretary) BY Pion
    $sql_local_officers = "SELECT 
        l.letter_id,
        l.subject,
        l.sender,
        l.recipient,
        l.received_date,
        l.status,
        la.assigned_date,
        la.note,
        u1.full_name as assigned_to_name,
        u1.role as assigned_to_role
    FROM Letter l
    INNER JOIN Letter_Assignment la ON l.letter_id = la.letter_id
    INNER JOIN Users u1 ON la.assigned_to = u1.user_id
    WHERE la.assigned_by = ?
    AND u1.role != 'Secretary'";
    
    $params_local_officers = array($user_id);
    
    if (!empty($filter_local_letter_id)) {
        $sql_local_officers .= " AND l.letter_id = ?";
        $params_local_officers[] = $filter_local_letter_id;
    }
    if (!empty($filter_local_subject)) {
        $sql_local_officers .= " AND l.subject LIKE ?";
        $params_local_officers[] = '%' . $filter_local_subject . '%';
    }
    if (!empty($filter_local_sender)) {
        $sql_local_officers .= " AND l.sender LIKE ?";
        $params_local_officers[] = '%' . $filter_local_sender . '%';
    }
    if (!empty($filter_local_assigned_date)) {
        $sql_local_officers .= " AND CAST(la.assigned_date AS DATE) = ?";
        $params_local_officers[] = $filter_local_assigned_date;
    }
    if (!empty($filter_local_received_date)) {
        $sql_local_officers .= " AND l.received_date = ?";
        $params_local_officers[] = $filter_local_received_date;
    }
    
    $sql_local_officers .= " ORDER BY la.assigned_date DESC";
    
    $stmt_local_officers = sqlsrv_query($conn, $sql_local_officers, $params_local_officers);
    $local_letters_officers = array();
    if ($stmt_local_officers !== false) {
        while ($row = sqlsrv_fetch_array($stmt_local_officers, SQLSRV_FETCH_ASSOC)) {
            $local_letters_officers[] = $row;
        }
    }
    
} else {
    // For Secretary - get letters from different sources
    if ($user_role === 'Secretary') {
        $letters_created = array(); // Not applicable for Secretary
        
        // Get letters assigned TO secretary FROM Pion (exclude completed letters)
        $sql_pion_letters = "SELECT 
            l.letter_id,
            l.subject,
            l.sender,
            l.status,
            la.assigned_date,
            u2.full_name as assigned_by_name
        FROM Letter l
        INNER JOIN Letter_Assignment la ON l.letter_id = la.letter_id
        INNER JOIN Users u2 ON la.assigned_by = u2.user_id
        WHERE la.assigned_to = ?
        AND u2.role = 'Pion'
        AND l.status != 'Completed'
        AND la.assigned_date = (
            SELECT MAX(assigned_date) 
            FROM Letter_Assignment la2 
            WHERE la2.letter_id = l.letter_id AND la2.assigned_to = ?
        )
        AND l.letter_id NOT IN (
            SELECT DISTINCT letter_id 
            FROM Letter_Assignment la3 
            WHERE la3.assigned_by = ? AND la3.assigned_date > la.assigned_date
        )
        ORDER BY la.assigned_date DESC";
        
        $stmt_pion = sqlsrv_query($conn, $sql_pion_letters, array($user_id, $user_id, $user_id));
        $letters_from_pion = array();
        if ($stmt_pion !== false) {
            while ($row = sqlsrv_fetch_array($stmt_pion, SQLSRV_FETCH_ASSOC)) {
                $letters_from_pion[] = $row;
            }
        }
        
        // Get letters assigned TO secretary FROM Director (exclude completed letters)
        $sql_director_letters = "SELECT 
            l.letter_id,
            l.subject,
            l.sender,
            l.status,
            la.assigned_date,
            u2.full_name as assigned_by_name
        FROM Letter l
        INNER JOIN Letter_Assignment la ON l.letter_id = la.letter_id
        INNER JOIN Users u2 ON la.assigned_by = u2.user_id
        WHERE la.assigned_to = ?
        AND u2.role = 'Director'
        AND l.status != 'Completed'
        AND la.assigned_date = (
            SELECT MAX(assigned_date) 
            FROM Letter_Assignment la2 
            WHERE la2.letter_id = l.letter_id AND la2.assigned_to = ?
        )
        AND l.letter_id NOT IN (
            SELECT DISTINCT letter_id 
            FROM Letter_Assignment la3 
            WHERE la3.assigned_by = ? AND la3.assigned_date > la.assigned_date
        )
        ORDER BY la.assigned_date DESC";
        
        $stmt_director = sqlsrv_query($conn, $sql_director_letters, array($user_id, $user_id, $user_id));
        $letters_from_director = array();
        if ($stmt_director !== false) {
            while ($row = sqlsrv_fetch_array($stmt_director, SQLSRV_FETCH_ASSOC)) {
                $letters_from_director[] = $row;
            }
        }
        
        // Get letters assigned TO secretary FROM Other Officers (not Pion, not Director, exclude completed letters)
        $sql_officers_letters = "SELECT 
            l.letter_id,
            l.subject,
            l.sender,
            l.status,
            la.assigned_date,
            u2.full_name as assigned_by_name,
            u2.role as assigned_by_role
        FROM Letter l
        INNER JOIN Letter_Assignment la ON l.letter_id = la.letter_id
        INNER JOIN Users u2 ON la.assigned_by = u2.user_id
        WHERE la.assigned_to = ?
        AND u2.role NOT IN ('Pion', 'Director', 'Secretary')
        AND l.status != 'Completed'
        AND la.assigned_date = (
            SELECT MAX(assigned_date) 
            FROM Letter_Assignment la2 
            WHERE la2.letter_id = l.letter_id AND la2.assigned_to = ?
        )
        AND l.letter_id NOT IN (
            SELECT DISTINCT letter_id 
            FROM Letter_Assignment la3 
            WHERE la3.assigned_by = ? AND la3.assigned_date > la.assigned_date
        )
        ORDER BY la.assigned_date DESC";
        
        $stmt_officers = sqlsrv_query($conn, $sql_officers_letters, array($user_id, $user_id, $user_id));
        $letters_from_officers = array();
        if ($stmt_officers !== false) {
            while ($row = sqlsrv_fetch_array($stmt_officers, SQLSRV_FETCH_ASSOC)) {
                $letters_from_officers[] = $row;
            }
        }
        
        // Get letters assigned BY secretary (for Local Letters tab) - split into Director and Other Officers
        $filter_local_letter_id = isset($_GET['filter_local_letter_id']) ? trim($_GET['filter_local_letter_id']) : '';
        $filter_local_subject = isset($_GET['filter_local_subject']) ? trim($_GET['filter_local_subject']) : '';
        $filter_local_sender = isset($_GET['filter_local_sender']) ? trim($_GET['filter_local_sender']) : '';
        $filter_local_assigned_date = isset($_GET['filter_local_assigned_date']) ? trim($_GET['filter_local_assigned_date']) : '';
        $filter_local_received_date = isset($_GET['filter_local_received_date']) ? trim($_GET['filter_local_received_date']) : '';
        
        // Get letters assigned TO Director BY Secretary
        $sql_local_director = "SELECT 
            l.letter_id,
            l.subject,
            l.sender,
            l.recipient,
            l.received_date,
            l.status,
            la.assigned_date,
            la.note,
            u1.full_name as assigned_to_name,
            u1.role as assigned_to_role
        FROM Letter l
        INNER JOIN Letter_Assignment la ON l.letter_id = la.letter_id
        INNER JOIN Users u1 ON la.assigned_to = u1.user_id
        WHERE la.assigned_by = ?
        AND u1.role = 'Director'";
        
        $params_local_director = array($user_id);
        
        if (!empty($filter_local_letter_id)) {
            $sql_local_director .= " AND l.letter_id = ?";
            $params_local_director[] = $filter_local_letter_id;
        }
        if (!empty($filter_local_subject)) {
            $sql_local_director .= " AND l.subject LIKE ?";
            $params_local_director[] = '%' . $filter_local_subject . '%';
        }
        if (!empty($filter_local_sender)) {
            $sql_local_director .= " AND l.sender LIKE ?";
            $params_local_director[] = '%' . $filter_local_sender . '%';
        }
        if (!empty($filter_local_assigned_date)) {
            $sql_local_director .= " AND CAST(la.assigned_date AS DATE) = ?";
            $params_local_director[] = $filter_local_assigned_date;
        }
        if (!empty($filter_local_received_date)) {
            $sql_local_director .= " AND l.received_date = ?";
            $params_local_director[] = $filter_local_received_date;
        }
        
        $sql_local_director .= " ORDER BY la.assigned_date DESC";
        
        $stmt_local_director = sqlsrv_query($conn, $sql_local_director, $params_local_director);
        $local_letters_director = array();
        if ($stmt_local_director !== false) {
            while ($row = sqlsrv_fetch_array($stmt_local_director, SQLSRV_FETCH_ASSOC)) {
                $local_letters_director[] = $row;
            }
        }
        
        // Get letters assigned TO Other Officers (excluding Director) BY Secretary
        $sql_local_officers = "SELECT 
            l.letter_id,
            l.subject,
            l.sender,
            l.recipient,
            l.received_date,
            l.status,
            la.assigned_date,
            la.note,
            u1.full_name as assigned_to_name,
            u1.role as assigned_to_role
        FROM Letter l
        INNER JOIN Letter_Assignment la ON l.letter_id = la.letter_id
        INNER JOIN Users u1 ON la.assigned_to = u1.user_id
        WHERE la.assigned_by = ?
        AND u1.role != 'Director'";
        
        $params_local_officers = array($user_id);
        
        if (!empty($filter_local_letter_id)) {
            $sql_local_officers .= " AND l.letter_id = ?";
            $params_local_officers[] = $filter_local_letter_id;
        }
        if (!empty($filter_local_subject)) {
            $sql_local_officers .= " AND l.subject LIKE ?";
            $params_local_officers[] = '%' . $filter_local_subject . '%';
        }
        if (!empty($filter_local_sender)) {
            $sql_local_officers .= " AND l.sender LIKE ?";
            $params_local_officers[] = '%' . $filter_local_sender . '%';
        }
        if (!empty($filter_local_assigned_date)) {
            $sql_local_officers .= " AND CAST(la.assigned_date AS DATE) = ?";
            $params_local_officers[] = $filter_local_assigned_date;
        }
        if (!empty($filter_local_received_date)) {
            $sql_local_officers .= " AND l.received_date = ?";
            $params_local_officers[] = $filter_local_received_date;
        }
        
        $sql_local_officers .= " ORDER BY la.assigned_date DESC";
        
        $stmt_local_officers = sqlsrv_query($conn, $sql_local_officers, $params_local_officers);
        $local_letters_officers = array();
        if ($stmt_local_officers !== false) {
            while ($row = sqlsrv_fetch_array($stmt_local_officers, SQLSRV_FETCH_ASSOC)) {
                $local_letters_officers[] = $row;
            }
        }
        
        // Initialize arrays for compatibility
        $letters_assigned = array();
        $available_letters = array();
        
    } else {
        // For Officer/Director/Deputy Bursar/Deputy Registrar/Assistant Registrar/Other Officers - get letters assigned TO them from letter_assignment table
        // This section handles: Director, Deputy Bursar, Deputy Registrar, Assistant Registrar, Officer, and any other roles except Pion and Secretary
        $letters_created = array(); // Initialize empty array for non-Pion users
        
        // Get letters assigned TO this officer FROM other users (pions, secretaries, other officers, exclude completed letters)
        $sql_officer_letters = "SELECT 
            l.letter_id,
            l.subject,
            l.sender,
            l.status,
            la.assigned_date,
            u2.full_name as assigned_by_name,
            u2.role as assigned_by_role
        FROM Letter l
        INNER JOIN Letter_Assignment la ON l.letter_id = la.letter_id
        INNER JOIN Users u2 ON la.assigned_by = u2.user_id
        WHERE la.assigned_to = ?
        AND l.status != 'Completed'
            AND la.assigned_date = (
                SELECT MAX(assigned_date) 
                FROM Letter_Assignment la2 
            WHERE la2.letter_id = l.letter_id AND la2.assigned_to = ?
        )
        AND l.letter_id NOT IN (
            SELECT DISTINCT letter_id 
            FROM Letter_Assignment la3 
            WHERE la3.assigned_by = ? AND la3.assigned_date > la.assigned_date
        )
        ORDER BY la.assigned_date DESC";
        
        $stmt_officer = sqlsrv_query($conn, $sql_officer_letters, array($user_id, $user_id, $user_id));
        $letters_for_officer = array();
        if ($stmt_officer !== false) {
            while ($row = sqlsrv_fetch_array($stmt_officer, SQLSRV_FETCH_ASSOC)) {
                $letters_for_officer[] = $row;
            }
        }
        
        // Get letters assigned BY this officer/director/deputy/assistant (for Local Letters tab)
        // Applies to: Director, Deputy Bursar, Deputy Registrar, Assistant Registrar, Officer, and other roles (except Pion and Secretary)
        // Same functionality as Secretary - only shows letters assigned BY them, not completed letters
        $filter_local_letter_id = isset($_GET['filter_local_letter_id']) ? trim($_GET['filter_local_letter_id']) : '';
        $filter_local_subject = isset($_GET['filter_local_subject']) ? trim($_GET['filter_local_subject']) : '';
        $filter_local_sender = isset($_GET['filter_local_sender']) ? trim($_GET['filter_local_sender']) : '';
        $filter_local_assigned_date = isset($_GET['filter_local_assigned_date']) ? trim($_GET['filter_local_assigned_date']) : '';
        $filter_local_received_date = isset($_GET['filter_local_received_date']) ? trim($_GET['filter_local_received_date']) : '';
        
        $sql_local_letters = "SELECT 
            l.letter_id,
            l.subject,
            l.sender,
            l.recipient,
            l.received_date,
            l.status,
            la.assigned_date,
            la.note,
            u1.full_name as assigned_to_name,
            u1.role as assigned_to_role
                         FROM Letter l
        INNER JOIN Letter_Assignment la ON l.letter_id = la.letter_id
        INNER JOIN Users u1 ON la.assigned_to = u1.user_id
        WHERE la.assigned_by = ?
        AND la.assigned_date = (
            SELECT MAX(assigned_date) 
            FROM Letter_Assignment la2 
            WHERE la2.letter_id = l.letter_id AND la2.assigned_by = ?
        )";
        
        $params_local = array($user_id, $user_id);
        
        if (!empty($filter_local_letter_id)) {
            $sql_local_letters .= " AND l.letter_id = ?";
            $params_local[] = $filter_local_letter_id;
        }
        if (!empty($filter_local_subject)) {
            $sql_local_letters .= " AND l.subject LIKE ?";
            $params_local[] = '%' . $filter_local_subject . '%';
        }
        if (!empty($filter_local_sender)) {
            $sql_local_letters .= " AND l.sender LIKE ?";
            $params_local[] = '%' . $filter_local_sender . '%';
        }
        if (!empty($filter_local_assigned_date)) {
            $sql_local_letters .= " AND CAST(la.assigned_date AS DATE) = ?";
            $params_local[] = $filter_local_assigned_date;
        }
        if (!empty($filter_local_received_date)) {
            $sql_local_letters .= " AND l.received_date = ?";
            $params_local[] = $filter_local_received_date;
        }
        
        $sql_local_letters .= " ORDER BY la.assigned_date DESC";
        
        $stmt_local = sqlsrv_query($conn, $sql_local_letters, $params_local);
        $local_letters = array();
        if ($stmt_local !== false) {
            while ($row = sqlsrv_fetch_array($stmt_local, SQLSRV_FETCH_ASSOC)) {
                $local_letters[] = $row;
            }
        }
        
        // Initialize for compatibility
        $letters_assigned = array();
        $available_letters = array();
        $letters_from_pion = array();
        $letters_from_director = array();
        $letters_from_officers = array();
    }
    
}

// Get all users for assignment dropdown
$users_stmt = sqlsrv_query($conn, "SELECT user_id, full_name, role FROM Users WHERE user_id != ? ORDER BY role, full_name", array($user_id));
$assignableUsers = array();
if ($users_stmt !== false) {
    while ($row = sqlsrv_fetch_array($users_stmt, SQLSRV_FETCH_ASSOC)) { 
        $assignableUsers[] = $row; 
    }
}

// Get Director user_id for default option in "From Pion" tab (for Secretary only)
$director_user_id = null;
if ($user_role === 'Secretary') {
    $director_sql = "SELECT TOP 1 user_id FROM Users WHERE role = 'Director'";
    $director_stmt = sqlsrv_query($conn, $director_sql);
    if ($director_stmt !== false) {
        $director_row = sqlsrv_fetch_array($director_stmt, SQLSRV_FETCH_ASSOC);
        if ($director_row) {
            $director_user_id = $director_row['user_id'];
        }
    }
}
?>

<?php include '../includes/header.php'; ?>
<link rel="stylesheet" href="../css/dashboard.css">
<link href="https://fonts.googleapis.com/css2?family=Great+Vibes&family=Roboto:wght@400;700&display=swap" rel="stylesheet">

<div class="my-letters-container">
    <h2>📬 My Letters</h2>
    <p>Manage your letters and assignments.</p>
    
    <!-- Tab Navigation -->
    <div class="tab-navigation">
        <button class="tab-button <?= $current_tab === 'assign' ? 'active' : '' ?>" onclick="showTab('assign')">📤 Assign Letters</button>
        <?php if ($user_role === 'Pion'): ?>
            <button class="tab-button <?= $current_tab === 'created' ? 'active' : '' ?>" onclick="showTab('created')">📝 Letters Created</button>
        <?php endif; ?>
        <button class="tab-button <?= $current_tab === 'assigned' ? 'active' : '' ?>" onclick="showTab('assigned')">
            <?php if ($user_role === 'Pion'): ?>
                📬 Letters Assigned to Me
            <?php else: ?>
                📋 Local Letters
            <?php endif; ?>
        </button>
        <?php if ($user_role === 'Pion'): ?>
            <button class="tab-button <?= $current_tab === 'local' ? 'active' : '' ?>" onclick="showTab('local')">📋 Local Letters</button>
            <?php endif; ?>
    </div>

    <!-- Assign Letters Tab -->
    <div id="assign-tab" class="tab-content <?= $current_tab === 'assign' ? 'active' : '' ?>">
        <div class="assign-box">
            <h3>📤 Assign Letters</h3>
            <p style="color: #666; margin-bottom: 20px;">Assign your newly created letters to users in the system</p>
            
            <?php if (!empty($assignError)): ?>
                <div class="error-message"><?= htmlspecialchars($assignError) ?></div>
            <?php endif; ?>
            <?php if (!empty($assignSuccess)): ?>
                <div class="success-message"><?= htmlspecialchars($assignSuccess) ?></div>
                <script>
                    setTimeout(function() {
                        // Preserve current tab when reloading
                        const currentTab = '<?= $current_tab ?>';
                        window.location.href = 'my_letters.php?tab=' + currentTab;
                    }, 2000);
                </script>
            <?php endif; ?>
            
            <?php if ($user_role === 'Pion'): ?>
                <?php if (empty($available_letters)): ?>
                    <div class="no-letters">
                        <h3>No letters available for assignment</h3>
                        <p>You don't have any unassigned letters. Create new letters to assign them.</p>
                        <a href="submit_letter.php" class="btn">Create New Letter</a>
                    </div>
                <?php else: ?>
                    <form method="post" action="my_letters.php" id="batch-assign-form" class="batch-assign-form">
                        <input type="hidden" name="assign_action" value="batch_assign" />
                        
                        <div class="assign-table-container">
                            <table class="assign-letters-table">
                                <thead>
                                    <tr>
                                        <th>Letter ID</th>
                                        <th>Subject</th>
                                        <th>Assign To User</th>
                                        <th>Assigned</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($available_letters as $letter): ?>
                                    <tr>
                                        <td><?= htmlspecialchars($letter['letter_id']) ?></td>
                                        <td><?= htmlspecialchars($letter['subject']) ?></td>
                                        <td>
                                            <select name="assignments[<?= $letter['letter_id'] ?>][assigned_to]" class="user-select" required>
                                                <option value="">-- Select User --</option>
                                                <?php foreach ($assignableUsers as $u): ?>
                                                    <option value="<?= $u['user_id'] ?>">
                                                        <?= htmlspecialchars($u['full_name']) ?> (<?= htmlspecialchars($u['role']) ?>)
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                            <input type="hidden" name="assignments[<?= $letter['letter_id'] ?>][letter_id]" value="<?= $letter['letter_id'] ?>">
                                            <input type="hidden" name="assignments[<?= $letter['letter_id'] ?>][note]" value="">
                                        </td>
                                        <td>
                                            <span class="assigned-status">-</span>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        
                        <div class="batch-assign-actions">
                            <button type="submit" class="btn btn-primary btn-batch-assign">
                                <span>✓</span> Assign All Letters
                            </button>
                        </div>
                    </form>
                <?php endif; ?>
            <?php elseif ($user_role === 'Secretary'): ?>
                <!-- Secretary Assign Letters with 3 sub-tabs -->
                <div class="sub-tab-navigation">
                    <button class="sub-tab-button active" onclick="showSubTab('pion-letters')">📤 From Pion</button>
                    <button class="sub-tab-button" onclick="showSubTab('director-letters')">👔 From Director</button>
                    <button class="sub-tab-button" onclick="showSubTab('officers-letters')">👥 From Other Officers</button>
                </div>
                
                <!-- Pion Letters Sub-tab -->
                <div id="pion-letters" class="sub-tab-content active">
                    <?php if (empty($letters_from_pion)): ?>
                        <div class="no-letters">
                            <h3>No letters from Pion</h3>
                            <p>No letters have been assigned to you from Pion yet.</p>
                        </div>
                    <?php else: ?>
                        <form method="post" action="my_letters.php" class="batch-assign-form">
                            <input type="hidden" name="assign_action" value="secretary_batch_assign" />
                            <input type="hidden" name="source_type" value="pion" />
                            
                            <div class="assign-table-container">
                                <table class="assign-letters-table">
                                    <thead>
                                        <tr>
                                            <th>Letter ID</th>
                                            <th>Subject</th>
                                            <th>Assign To User</th>
                                            <th>Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($letters_from_pion as $letter): ?>
                                        <tr>
                                            <td><?= htmlspecialchars($letter['letter_id']) ?></td>
                                            <td><?= htmlspecialchars($letter['subject']) ?></td>
                                            <td>
                                                <select name="assignments[<?= $letter['letter_id'] ?>][assigned_to]" 
                                                        class="user-select" 
                                                        id="user_select_pion_<?= $letter['letter_id'] ?>"
                                                        required>
                                                    <?php if ($director_user_id): ?>
                                                        <?php 
                                                        // First, show Director as selected (default option)
                                                        foreach ($assignableUsers as $u): 
                                                            if ($u['user_id'] == $director_user_id): 
                                                        ?>
                                                                <option value="<?= $u['user_id'] ?>" selected>
                                                                    <?= htmlspecialchars($u['full_name']) ?> (<?= htmlspecialchars($u['role']) ?>)
                                                                </option>
                                                        <?php 
                                                            endif;
                                                        endforeach; 
                                                        // Then show all other users
                                                        foreach ($assignableUsers as $u): 
                                                            if ($u['user_id'] != $director_user_id): 
                                                        ?>
                                                                <option value="<?= $u['user_id'] ?>">
                                                                    <?= htmlspecialchars($u['full_name']) ?> (<?= htmlspecialchars($u['role']) ?>)
                                                                </option>
                                                        <?php 
                                                            endif;
                                                        endforeach; 
                                                        ?>
                                                    <?php else: ?>
                                                    <option value="">-- Select User --</option>
                                                    <?php foreach ($assignableUsers as $u): ?>
                                                        <option value="<?= $u['user_id'] ?>">
                                                            <?= htmlspecialchars($u['full_name']) ?> (<?= htmlspecialchars($u['role']) ?>)
                                                        </option>
                                                    <?php endforeach; ?>
                                                    <?php endif; ?>
                                                </select>
                                                <input type="hidden" name="assignments[<?= $letter['letter_id'] ?>][letter_id]" value="<?= $letter['letter_id'] ?>">
                                                <input type="hidden" name="assignments[<?= $letter['letter_id'] ?>][note]" value="">
                                            </td>
                                            <td>
                                                <select name="assignments[<?= $letter['letter_id'] ?>][status]" 
                                                        class="status-select"
                                                        onchange="handleSecretaryActionChange(this, '<?= htmlspecialchars($letter['letter_id'], ENT_QUOTES, 'UTF-8') ?>')">
                                                    <option value="Assigned">Assigned</option>
                                                    <option value="Completed">Completed</option>
                                                </select>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            
                            <div class="batch-assign-actions">
                                <button type="submit" class="btn btn-primary btn-batch-assign">
                                    <span>✓</span> Assign All Letters
                                </button>
                            </div>
                        </form>
                    <?php endif; ?>
                </div>
                
                <!-- Director Letters Sub-tab -->
                <div id="director-letters" class="sub-tab-content">
                    <?php if (empty($letters_from_director)): ?>
                        <div class="no-letters">
                            <h3>No letters from Director</h3>
                            <p>No letters have been assigned to you from Director yet.</p>
                        </div>
                    <?php else: ?>
                        <form method="post" action="my_letters.php" class="batch-assign-form" onsubmit="return validateSecretaryForm(this)">
                            <input type="hidden" name="assign_action" value="secretary_batch_assign" />
                            <input type="hidden" name="source_type" value="director" />
                            
                            <div class="assign-table-container">
                                <table class="assign-letters-table">
                                    <thead>
                                        <tr>
                                            <th>Letter ID</th>
                                            <th>Subject</th>
                                            <th>Action</th>
                                            <th>Select User</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($letters_from_director as $letter): ?>
                                        <tr data-letter-id="<?= $letter['letter_id'] ?>">
                                            <td><?= htmlspecialchars($letter['letter_id']) ?></td>
                                            <td><?= htmlspecialchars($letter['subject']) ?></td>
                                            <td>
                                                <select name="assignments[<?= $letter['letter_id'] ?>][status]" 
                                                        class="action-type-select" 
                                                        onchange="handleSecretaryActionChange(this, '<?= htmlspecialchars($letter['letter_id'], ENT_QUOTES, 'UTF-8') ?>')">
                                                    <option value="Assigned">Assigned</option>
                                                    <option value="Completed">Completed</option>
                                                </select>
                                            </td>
                                            <td>
                                                <select name="assignments[<?= $letter['letter_id'] ?>][assigned_to]" 
                                                        class="user-select-secretary" 
                                                        id="user_select_secretary_<?= $letter['letter_id'] ?>">
                                                    <option value="">-- Select User --</option>
                                                    <?php foreach ($assignableUsers as $u): ?>
                                                        <option value="<?= $u['user_id'] ?>">
                                                            <?= htmlspecialchars($u['full_name']) ?> (<?= htmlspecialchars($u['role']) ?>)
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                                <input type="hidden" name="assignments[<?= $letter['letter_id'] ?>][letter_id]" value="<?= $letter['letter_id'] ?>">
                                                <input type="hidden" name="assignments[<?= $letter['letter_id'] ?>][note]" value="">
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            
                            <div class="batch-assign-actions">
                                <button type="submit" class="btn btn-primary btn-batch-assign">
                                    <span>✓</span> Process All Letters
                                </button>
                            </div>
                        </form>
                    <?php endif; ?>
                </div>
                
                <!-- Other Officers Letters Sub-tab -->
                <div id="officers-letters" class="sub-tab-content">
                    <?php if (empty($letters_from_officers)): ?>
                        <div class="no-letters">
                            <h3>No letters from Other Officers</h3>
                            <p>No letters have been assigned to you from other officers yet.</p>
                        </div>
                    <?php else: ?>
                        <form method="post" action="my_letters.php" class="batch-assign-form" onsubmit="return validateSecretaryForm(this)">
                            <input type="hidden" name="assign_action" value="secretary_batch_assign" />
                            <input type="hidden" name="source_type" value="officers" />
                            
                            <div class="assign-table-container">
                                <table class="assign-letters-table">
                                    <thead>
                                        <tr>
                                            <th>Letter ID</th>
                                            <th>Subject</th>
                                            <th>Action</th>
                                            <th>Select User</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($letters_from_officers as $letter): ?>
                                        <tr data-letter-id="<?= $letter['letter_id'] ?>">
                                            <td><?= htmlspecialchars($letter['letter_id']) ?></td>
                                            <td><?= htmlspecialchars($letter['subject']) ?></td>
                                            <td>
                                                <select name="assignments[<?= $letter['letter_id'] ?>][status]" 
                                                        class="action-type-select" 
                                                        onchange="handleSecretaryActionChange(this, '<?= htmlspecialchars($letter['letter_id'], ENT_QUOTES, 'UTF-8') ?>')">
                                                    <option value="Assigned">Assigned</option>
                                                    <option value="Completed">Completed</option>
                                                </select>
                                            </td>
                                            <td>
                                                <select name="assignments[<?= $letter['letter_id'] ?>][assigned_to]" 
                                                        class="user-select-secretary" 
                                                        id="user_select_secretary_<?= $letter['letter_id'] ?>">
                                                    <option value="">-- Select User --</option>
                                                    <?php foreach ($assignableUsers as $u): ?>
                                                        <option value="<?= $u['user_id'] ?>">
                                                            <?= htmlspecialchars($u['full_name']) ?> (<?= htmlspecialchars($u['role']) ?>)
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                                <input type="hidden" name="assignments[<?= $letter['letter_id'] ?>][letter_id]" value="<?= $letter['letter_id'] ?>">
                                                <input type="hidden" name="assignments[<?= $letter['letter_id'] ?>][note]" value="">
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            
                            <div class="batch-assign-actions">
                                <button type="submit" class="btn btn-primary btn-batch-assign">
                                    <span>✓</span> Process All Letters
                                </button>
                            </div>
                        </form>
                    <?php endif; ?>
                </div>
            <?php elseif ($user_role !== 'Pion' && $user_role !== 'Secretary'): ?>
                <!-- Officer Assign Letters - General table without sub-tabs -->
                <?php if (empty($letters_for_officer)): ?>
                    <div class="no-letters">
                        <h3>No letters assigned to you</h3>
                        <p>No letters have been assigned to you from other users yet.</p>
                </div>
                <?php else: ?>
                    <form method="post" action="my_letters.php" class="batch-assign-form" onsubmit="return validateOfficerForm(this)">
                        <input type="hidden" name="assign_action" value="officer_batch_assign" />
                        
                        <div class="assign-table-container">
                            <table class="assign-letters-table">
                                <thead>
                                    <tr>
                                        <th>Letter ID</th>
                                        <th>Subject</th>
                                        <th>Assigned By</th>
                                        <th>Status</th>
                                        <th>Select User</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($letters_for_officer as $letter): ?>
                                    <tr data-letter-id="<?= $letter['letter_id'] ?>">
                                        <td><?= htmlspecialchars($letter['letter_id']) ?></td>
                                        <td><?= htmlspecialchars($letter['subject']) ?></td>
                                        <td><?= htmlspecialchars($letter['assigned_by_name']) ?> (<?= htmlspecialchars($letter['assigned_by_role']) ?>)</td>
                                        <td>
                                            <select name="assignments[<?= $letter['letter_id'] ?>][status]" 
                                                    class="action-type-select" 
                                                    onchange="handleOfficerActionChange(this, '<?= htmlspecialchars($letter['letter_id'], ENT_QUOTES, 'UTF-8') ?>')">
                                                <option value="Assigned">Assigned</option>
                                                <option value="Completed">Completed</option>
                                            </select>
                                        </td>
                                        <td>
                                            <select name="assignments[<?= $letter['letter_id'] ?>][assigned_to]" 
                                                    class="user-select-officer" 
                                                    id="user_select_officer_<?= $letter['letter_id'] ?>">
                                                <option value="">-- Select User --</option>
                                                <?php foreach ($assignableUsers as $u): ?>
                                                    <option value="<?= $u['user_id'] ?>">
                                                        <?= htmlspecialchars($u['full_name']) ?> (<?= htmlspecialchars($u['role']) ?>)
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                            <input type="hidden" name="assignments[<?= $letter['letter_id'] ?>][letter_id]" value="<?= $letter['letter_id'] ?>">
                                            <input type="hidden" name="assignments[<?= $letter['letter_id'] ?>][note]" value="">
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        
                        <div class="batch-assign-actions">
                            <button type="submit" class="btn btn-primary btn-batch-assign">
                                <span>✓</span> Process All Letters
                            </button>
                        </div>
                    </form>
                <?php endif; ?>
            <?php else: ?>
                <div class="no-letters">
                    <h3>Assign Letters</h3>
                    <p>This feature is available for Pion and Secretary users only.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Letters Created Tab (Pion only) -->
    <?php if ($user_role === 'Pion'): ?>
    <div id="created-tab" class="tab-content <?= $current_tab === 'created' ? 'active' : '' ?>">
        <div class="letters-section">
            <h3>📝 Letters I Created</h3>
            <p>Letters that you have submitted to the system.</p>
            
            <!-- Filter Section -->
            <div class="filter-section">
                <h4>Filter Letters</h4>
                <form method="GET" action="my_letters.php" class="filter-form">
                    <input type="hidden" name="tab" value="created">
                    <div class="filter-row">
                        <div class="filter-group">
                            <label for="filter_letter_id">Letter ID:</label>
                            <input type="text" id="filter_letter_id" name="filter_letter_id" 
                                   value="<?= htmlspecialchars($filter_letter_id) ?>" 
                                   placeholder="Enter Letter ID">
                        </div>
                        <div class="filter-group">
                            <label for="filter_subject">Subject:</label>
                            <input type="text" id="filter_subject" name="filter_subject" 
                                   value="<?= htmlspecialchars($filter_subject) ?>" 
                                   placeholder="Search by subject">
                        </div>
                        <div class="filter-group">
                            <label for="filter_sender">Sender:</label>
                            <input type="text" id="filter_sender" name="filter_sender" 
                                   value="<?= htmlspecialchars($filter_sender) ?>" 
                                   placeholder="Search by sender">
                        </div>
                        <div class="filter-group">
                            <label for="filter_received_date">Received Date:</label>
                            <input type="date" id="filter_received_date" name="filter_received_date" 
                                   value="<?= htmlspecialchars($filter_received_date) ?>">
                        </div>
                    </div>
                    <div class="filter-actions">
                        <button type="submit" class="btn btn-primary">Apply Filters</button>
                        <a href="my_letters.php?tab=created" class="btn btn-secondary">Clear Filters</a>
                    </div>
                </form>
            </div>
            
            <?php if (empty($letters_created)): ?>
            <div class="no-letters">
                <h3>No letters found</h3>
                <p>No letters match your filter criteria or you haven't submitted any letters yet.</p>
                <a href="submit_letter.php" class="btn">Submit Your First Letter</a>
            </div>
        <?php else: ?>
            <div class="letters-table-container">
                <table class="letters-table">
                    <thead>
                        <tr>
                            <th>Letter ID</th>
                            <th>Subject</th>
                            <th>Sender</th>
                            <th>Recipient</th>
                            <th>Received Date</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                            <?php foreach ($letters_created as $letter): ?>
                        <tr>
                            <td><?= htmlspecialchars($letter['letter_id']) ?></td>
                            <td><?= htmlspecialchars($letter['subject']) ?></td>
                            <td><?= htmlspecialchars($letter['sender']) ?></td>
                            <td><?= htmlspecialchars($letter['recipient']) ?></td>
                            <td><?= $letter['received_date'] ? date('Y-m-d', strtotime($letter['received_date']->format('Y-m-d'))) : 'N/A' ?></td>
                            <td>
                                <span class="status-badge status-<?= strtolower(str_replace(' ', '-', $letter['status'])) ?>">
                                    <?= htmlspecialchars($letter['status']) ?>
                                </span>
                            </td>
                            <td>
                                    <button onclick="showLetterDetails('<?= htmlspecialchars($letter['letter_id'], ENT_QUOTES, 'UTF-8') ?>')" class="btn btn-small">View Details</button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                </div>
            <?php endif; ?>
        </div>
            </div>
        <?php endif; ?>

    <!-- Letters Assigned Tab / Local Letters Tab -->
    <div id="assigned-tab" class="tab-content <?= $current_tab === 'assigned' ? 'active' : '' ?>">
        <div class="letters-section">
            <?php if ($user_role === 'Secretary'): ?>
                <h3>📋 Local Letters</h3>
                <p>Letters that you have assigned to other users.</p>
                
                <!-- Filter Section -->
                <div class="filter-section">
                    <h4>Filter Letters</h4>
                    <form method="GET" action="my_letters.php" class="filter-form">
                        <input type="hidden" name="tab" value="assigned">
                        <div class="filter-row">
                            <div class="filter-group">
                                <label for="filter_local_letter_id">Letter ID:</label>
                                <input type="text" id="filter_local_letter_id" name="filter_local_letter_id" 
                                       value="<?= htmlspecialchars($filter_local_letter_id ?? '') ?>" 
                                       placeholder="Enter Letter ID">
                            </div>
                            <div class="filter-group">
                                <label for="filter_local_subject">Subject:</label>
                                <input type="text" id="filter_local_subject" name="filter_local_subject" 
                                       value="<?= htmlspecialchars($filter_local_subject ?? '') ?>" 
                                       placeholder="Search by subject">
                            </div>
                            <div class="filter-group">
                                <label for="filter_local_sender">Sender:</label>
                                <input type="text" id="filter_local_sender" name="filter_local_sender" 
                                       value="<?= htmlspecialchars($filter_local_sender ?? '') ?>" 
                                       placeholder="Search by sender">
                            </div>
                            <div class="filter-group">
                                <label for="filter_local_assigned_date">Assigned Date:</label>
                                <input type="date" id="filter_local_assigned_date" name="filter_local_assigned_date" 
                                       value="<?= htmlspecialchars($filter_local_assigned_date ?? '') ?>">
                            </div>
                            <div class="filter-group">
                                <label for="filter_local_received_date">Received Date:</label>
                                <input type="date" id="filter_local_received_date" name="filter_local_received_date" 
                                       value="<?= htmlspecialchars($filter_local_received_date ?? '') ?>">
                            </div>
                        </div>
                        <div class="filter-actions">
                            <button type="submit" class="btn btn-primary">Apply Filters</button>
                            <a href="my_letters.php?tab=assigned" class="btn btn-secondary">Clear Filters</a>
                        </div>
                    </form>
                </div>
                
                <!-- Sub-tabs for Director and Other Officers -->
                <div class="sub-tab-navigation">
                    <button class="sub-tab-button active" onclick="showSubTab('secretary-local-director', this)">👔 From Director</button>
                    <button class="sub-tab-button" onclick="showSubTab('secretary-local-officers', this)">👥 Other Officers</button>
                </div>
                
                <!-- Director Sub-tab -->
                <div id="secretary-local-director" class="sub-tab-content active">
                    <?php if (empty($local_letters_director)): ?>
                    <div class="no-letters">
                            <h3>No letters assigned to Director</h3>
                            <p>No letters have been assigned to Director yet, or no letters match your filter criteria.</p>
                    </div>
                <?php else: ?>
                    <div class="letters-table-container">
                        <table class="letters-table">
                            <thead>
                                <tr>
                                    <th>Letter ID</th>
                                    <th>Subject</th>
                                    <th>Sender</th>
                                    <th>Recipient</th>
                                    <th>Received Date</th>
                                    <th>Assigned To</th>
                                    <th>Assigned Date</th>
                                    <th>Status</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                    <?php foreach ($local_letters_director as $letter): ?>
                                <tr>
                                    <td><?= htmlspecialchars($letter['letter_id']) ?></td>
                                    <td><?= htmlspecialchars($letter['subject']) ?></td>
                                    <td><?= htmlspecialchars($letter['sender']) ?></td>
                                    <td><?= htmlspecialchars($letter['recipient']) ?></td>
                                    <td><?= $letter['received_date'] ? date('Y-m-d', strtotime($letter['received_date']->format('Y-m-d'))) : 'N/A' ?></td>
                                    <td><?= htmlspecialchars($letter['assigned_to_name']) ?> (<?= htmlspecialchars($letter['assigned_to_role']) ?>)</td>
                                    <td><?= $letter['assigned_date'] ? date('Y-m-d H:i', strtotime($letter['assigned_date']->format('Y-m-d H:i:s'))) : 'N/A' ?></td>
                                    <td>
                                        <span class="status-badge status-<?= strtolower(str_replace(' ', '-', $letter['status'])) ?>">
                                            <?= htmlspecialchars($letter['status']) ?>
                                        </span>
                                    </td>
                                    <td>
                                            <button onclick="showLetterDetails('<?= htmlspecialchars($letter['letter_id'], ENT_QUOTES, 'UTF-8') ?>')" class="btn btn-small">View Details</button>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
                </div>
                
                <!-- Other Officers Sub-tab -->
                <div id="secretary-local-officers" class="sub-tab-content">
                    <?php if (empty($local_letters_officers)): ?>
                        <div class="no-letters">
                            <h3>No letters assigned to Other Officers</h3>
                            <p>No letters have been assigned to other officers (excluding Director) yet, or no letters match your filter criteria.</p>
                        </div>
            <?php else: ?>
                        <div class="letters-table-container">
                            <table class="letters-table">
                                <thead>
                                    <tr>
                                        <th>Letter ID</th>
                                        <th>Subject</th>
                                        <th>Sender</th>
                                        <th>Recipient</th>
                                        <th>Received Date</th>
                                        <th>Assigned To</th>
                                        <th>Assigned Date</th>
                                        <th>Status</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($local_letters_officers as $letter): ?>
                                    <tr>
                                        <td><?= htmlspecialchars($letter['letter_id']) ?></td>
                                        <td><?= htmlspecialchars($letter['subject']) ?></td>
                                        <td><?= htmlspecialchars($letter['sender']) ?></td>
                                        <td><?= htmlspecialchars($letter['recipient']) ?></td>
                                        <td><?= $letter['received_date'] ? date('Y-m-d', strtotime($letter['received_date']->format('Y-m-d'))) : 'N/A' ?></td>
                                        <td><?= htmlspecialchars($letter['assigned_to_name']) ?> (<?= htmlspecialchars($letter['assigned_to_role']) ?>)</td>
                                        <td><?= $letter['assigned_date'] ? date('Y-m-d H:i', strtotime($letter['assigned_date']->format('Y-m-d H:i:s'))) : 'N/A' ?></td>
                                        <td>
                                            <span class="status-badge status-<?= strtolower(str_replace(' ', '-', $letter['status'])) ?>">
                                                <?= htmlspecialchars($letter['status']) ?>
                                            </span>
                                        </td>
                                        <td>
                                            <button onclick="showLetterDetails('<?= htmlspecialchars($letter['letter_id'], ENT_QUOTES, 'UTF-8') ?>')" class="btn btn-small">View Details</button>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            <?php elseif ($user_role === 'Pion'): ?>
                <!-- Pion Letters Assigned to Me with 2 sub-tabs (same as Secretary's structure) -->
                <div class="sub-tab-navigation">
                    <button class="sub-tab-button active" onclick="showSubTab('pion-director-letters')">👔 From Director</button>
                    <button class="sub-tab-button" onclick="showSubTab('pion-officers-letters')">👥 From Other Officers</button>
                </div>
                
                <!-- Director Letters Sub-tab -->
                <div id="pion-director-letters" class="sub-tab-content active">
                    <?php if (empty($letters_from_director)): ?>
                <div class="no-letters">
                            <h3>No letters from Director</h3>
                            <p>No letters have been assigned to you from Director yet.</p>
                </div>
                <?php else: ?>
                        <form method="post" action="my_letters.php" class="batch-assign-form" onsubmit="return validateSecretaryForm(this)">
                            <input type="hidden" name="assign_action" value="secretary_batch_assign" />
                            <input type="hidden" name="source_type" value="director" />
                        
                        <div class="assign-table-container">
                            <table class="assign-letters-table">
                                <thead>
                                    <tr>
                                        <th>Letter ID</th>
                                        <th>Subject</th>
                                        <th>Action</th>
                                        <th>Select User</th>
                                    </tr>
                                </thead>
                                <tbody>
                                        <?php foreach ($letters_from_director as $letter): ?>
                                    <tr data-letter-id="<?= $letter['letter_id'] ?>">
                                        <td><?= htmlspecialchars($letter['letter_id']) ?></td>
                                        <td><?= htmlspecialchars($letter['subject']) ?></td>
                                        <td>
                                                <select name="assignments[<?= $letter['letter_id'] ?>][status]" 
                                                    class="action-type-select" 
                                                        onchange="handleSecretaryActionChange(this, '<?= htmlspecialchars($letter['letter_id'], ENT_QUOTES, 'UTF-8') ?>')">
                                                    <option value="Assigned">Assigned</option>
                                                <option value="Completed">Completed</option>
                                                </select>
                                            </td>
                                            <td>
                                                <select name="assignments[<?= $letter['letter_id'] ?>][assigned_to]" 
                                                        class="user-select-secretary" 
                                                        id="user_select_secretary_<?= $letter['letter_id'] ?>">
                                                    <option value="">-- Select User --</option>
                                                    <?php foreach ($assignableUsers as $u): ?>
                                                        <option value="<?= $u['user_id'] ?>">
                                                            <?= htmlspecialchars($u['full_name']) ?> (<?= htmlspecialchars($u['role']) ?>)
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                                <input type="hidden" name="assignments[<?= $letter['letter_id'] ?>][letter_id]" value="<?= $letter['letter_id'] ?>">
                                                <input type="hidden" name="assignments[<?= $letter['letter_id'] ?>][note]" value="">
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            
                            <div class="batch-assign-actions">
                                <button type="submit" class="btn btn-primary btn-batch-assign">
                                    <span>✓</span> Process All Letters
                                </button>
                            </div>
                        </form>
                    <?php endif; ?>
                </div>
                
                <!-- Other Officers Letters Sub-tab (including Secretary) -->
                <div id="pion-officers-letters" class="sub-tab-content">
                    <?php if (empty($letters_from_officers)): ?>
                        <div class="no-letters">
                            <h3>No letters from Other Officers</h3>
                            <p>No letters have been assigned to you from other officers (including Secretary) yet.</p>
                        </div>
                    <?php else: ?>
                        <form method="post" action="my_letters.php" class="batch-assign-form" onsubmit="return validateSecretaryForm(this)">
                            <input type="hidden" name="assign_action" value="secretary_batch_assign" />
                            <input type="hidden" name="source_type" value="officers" />
                            
                            <div class="assign-table-container">
                                <table class="assign-letters-table">
                                    <thead>
                                        <tr>
                                            <th>Letter ID</th>
                                            <th>Subject</th>
                                            <th>Action</th>
                                            <th>Select User</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($letters_from_officers as $letter): ?>
                                        <tr data-letter-id="<?= $letter['letter_id'] ?>">
                                            <td><?= htmlspecialchars($letter['letter_id']) ?></td>
                                            <td><?= htmlspecialchars($letter['subject']) ?></td>
                                            <td>
                                                <select name="assignments[<?= $letter['letter_id'] ?>][status]" 
                                                        class="action-type-select" 
                                                        onchange="handleSecretaryActionChange(this, '<?= htmlspecialchars($letter['letter_id'], ENT_QUOTES, 'UTF-8') ?>')">
                                                <option value="Assigned">Assigned</option>
                                                    <option value="Completed">Completed</option>
                                            </select>
                                        </td>
                                        <td>
                                                <select name="assignments[<?= $letter['letter_id'] ?>][assigned_to]" 
                                                        class="user-select-secretary" 
                                                        id="user_select_secretary_<?= $letter['letter_id'] ?>">
                                                <option value="">-- Select User --</option>
                                                <?php foreach ($assignableUsers as $u): ?>
                                                    <option value="<?= $u['user_id'] ?>">
                                                        <?= htmlspecialchars($u['full_name']) ?> (<?= htmlspecialchars($u['role']) ?>)
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                                <input type="hidden" name="assignments[<?= $letter['letter_id'] ?>][letter_id]" value="<?= $letter['letter_id'] ?>">
                                                <input type="hidden" name="assignments[<?= $letter['letter_id'] ?>][note]" value="">
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        
                            <div class="batch-assign-actions">
                                <button type="submit" class="btn btn-primary btn-batch-assign">
                                    <span>✓</span> Process All Letters
                            </button>
                        </div>
                    </form>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <!-- Officers/Director/Deputy Bursar/Deputy Registrar/Assistant Registrar (except Secretary and Pion) - Local Letters Tab -->
                <h3>📋 Local Letters</h3>
                <p>Letters that you have assigned to other users.</p>
                
                <!-- Filter Section -->
                <div class="filter-section">
                    <h4>Filter Letters</h4>
                    <form method="GET" action="my_letters.php" class="filter-form">
                        <input type="hidden" name="tab" value="assigned">
                        <div class="filter-row">
                            <div class="filter-group">
                                <label for="filter_local_letter_id">Letter ID:</label>
                                <input type="text" id="filter_local_letter_id" name="filter_local_letter_id" 
                                       value="<?= htmlspecialchars($filter_local_letter_id ?? '') ?>" 
                                       placeholder="Enter Letter ID">
                            </div>
                            <div class="filter-group">
                                <label for="filter_local_subject">Subject:</label>
                                <input type="text" id="filter_local_subject" name="filter_local_subject" 
                                       value="<?= htmlspecialchars($filter_local_subject ?? '') ?>" 
                                       placeholder="Search by subject">
                            </div>
                            <div class="filter-group">
                                <label for="filter_local_sender">Sender:</label>
                                <input type="text" id="filter_local_sender" name="filter_local_sender" 
                                       value="<?= htmlspecialchars($filter_local_sender ?? '') ?>" 
                                       placeholder="Search by sender">
                            </div>
                            <div class="filter-group">
                                <label for="filter_local_assigned_date">Assigned Date:</label>
                                <input type="date" id="filter_local_assigned_date" name="filter_local_assigned_date" 
                                       value="<?= htmlspecialchars($filter_local_assigned_date ?? '') ?>">
                            </div>
                            <div class="filter-group">
                                <label for="filter_local_received_date">Received Date:</label>
                                <input type="date" id="filter_local_received_date" name="filter_local_received_date" 
                                       value="<?= htmlspecialchars($filter_local_received_date ?? '') ?>">
                            </div>
                        </div>
                        <div class="filter-actions">
                            <button type="submit" class="btn btn-primary">Apply Filters</button>
                            <a href="my_letters.php?tab=assigned" class="btn btn-secondary">Clear Filters</a>
                        </div>
                    </form>
                </div>
                
                <?php if (empty($local_letters)): ?>
                    <div class="no-letters">
                        <h3>No local letters found</h3>
                        <p>No letters match your filter criteria or you haven't assigned any letters yet.</p>
                    </div>
        <?php else: ?>
            <div class="letters-table-container">
                <table class="letters-table">
                    <thead>
                        <tr>
                            <th>Letter ID</th>
                            <th>Subject</th>
                            <th>Sender</th>
                            <th>Recipient</th>
                            <th>Received Date</th>
                                    <th>Assigned To</th>
                            <th>Assigned Date</th>
                                    <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                                <?php foreach ($local_letters as $letter): ?>
                        <tr>
                            <td><?= htmlspecialchars($letter['letter_id']) ?></td>
                            <td><?= htmlspecialchars($letter['subject']) ?></td>
                            <td><?= htmlspecialchars($letter['sender']) ?></td>
                            <td><?= htmlspecialchars($letter['recipient']) ?></td>
                            <td><?= $letter['received_date'] ? date('Y-m-d', strtotime($letter['received_date']->format('Y-m-d'))) : 'N/A' ?></td>
                                    <td><?= htmlspecialchars($letter['assigned_to_name']) ?> (<?= htmlspecialchars($letter['assigned_to_role']) ?>)</td>
                                    <td><?= $letter['assigned_date'] ? date('Y-m-d H:i', strtotime($letter['assigned_date']->format('Y-m-d H:i:s'))) : 'N/A' ?></td>
                            <td>
                                <span class="status-badge status-<?= strtolower(str_replace(' ', '-', $letter['status'])) ?>">
                                    <?= htmlspecialchars($letter['status']) ?>
                                </span>
                            </td>
                            <td>
                                        <button onclick="showLetterDetails('<?= htmlspecialchars($letter['letter_id'], ENT_QUOTES, 'UTF-8') ?>')" class="btn btn-small">View Details</button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>

    <!-- Local Letters Tab (Pion only) -->
    <?php if ($user_role === 'Pion'): ?>
    <div id="local-tab" class="tab-content <?= $current_tab === 'local' ? 'active' : '' ?>">
        <div class="letters-section">
            <h3>📋 Local Letters</h3>
            <p>Letters that you have assigned to other users.</p>
            
            <!-- Filter Section -->
            <div class="filter-section">
                <h4>Filter Letters</h4>
                <form method="GET" action="my_letters.php" class="filter-form">
                    <input type="hidden" name="tab" value="local">
                    <div class="filter-row">
                        <div class="filter-group">
                            <label for="filter_local_letter_id">Letter ID:</label>
                            <input type="text" id="filter_local_letter_id" name="filter_local_letter_id" 
                                   value="<?= htmlspecialchars($filter_local_letter_id ?? '') ?>" 
                                   placeholder="Enter Letter ID">
                </div>
                        <div class="filter-group">
                            <label for="filter_local_subject">Subject:</label>
                            <input type="text" id="filter_local_subject" name="filter_local_subject" 
                                   value="<?= htmlspecialchars($filter_local_subject ?? '') ?>" 
                                   placeholder="Search by subject">
            </div>
                        <div class="filter-group">
                            <label for="filter_local_sender">Sender:</label>
                            <input type="text" id="filter_local_sender" name="filter_local_sender" 
                                   value="<?= htmlspecialchars($filter_local_sender ?? '') ?>" 
                                   placeholder="Search by sender">
                        </div>
                        <div class="filter-group">
                            <label for="filter_local_assigned_date">Assigned Date:</label>
                            <input type="date" id="filter_local_assigned_date" name="filter_local_assigned_date" 
                                   value="<?= htmlspecialchars($filter_local_assigned_date ?? '') ?>">
                        </div>
                        <div class="filter-group">
                            <label for="filter_local_received_date">Received Date:</label>
                            <input type="date" id="filter_local_received_date" name="filter_local_received_date" 
                                   value="<?= htmlspecialchars($filter_local_received_date ?? '') ?>">
                        </div>
                    </div>
                    <div class="filter-actions">
                        <button type="submit" class="btn btn-primary">Apply Filters</button>
                        <a href="my_letters.php?tab=local" class="btn btn-secondary">Clear Filters</a>
                    </div>
                </form>
            </div>
            
            <!-- Sub-tabs for From Secretary and Other Officers -->
            <div class="sub-tab-navigation">
                <button class="sub-tab-button active" onclick="showSubTab('pion-local-secretary', this)">👤 From Secretary</button>
                <button class="sub-tab-button" onclick="showSubTab('pion-local-officers', this)">👥 Other Officers</button>
            </div>
            
            <!-- From Secretary Sub-tab -->
            <div id="pion-local-secretary" class="sub-tab-content active">
                <?php if (empty($local_letters_secretary)): ?>
                <div class="no-letters">
                        <h3>No letters assigned to Secretary</h3>
                        <p>No letters have been assigned to Secretary yet, or no letters match your filter criteria.</p>
                </div>
            <?php else: ?>
                    <div class="letters-table-container">
                        <table class="letters-table">
                            <thead>
                                <tr>
                                    <th>Letter ID</th>
                                    <th>Subject</th>
                                    <th>Sender</th>
                                    <th>Recipient</th>
                                    <th>Received Date</th>
                                    <th>Assigned To</th>
                                    <th>Assigned Date</th>
                                    <th>Status</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($local_letters_secretary as $letter): ?>
                                <tr>
                                    <td><?= htmlspecialchars($letter['letter_id']) ?></td>
                                    <td><?= htmlspecialchars($letter['subject']) ?></td>
                                    <td><?= htmlspecialchars($letter['sender']) ?></td>
                                    <td><?= htmlspecialchars($letter['recipient']) ?></td>
                                    <td><?= $letter['received_date'] ? date('Y-m-d', strtotime($letter['received_date']->format('Y-m-d'))) : 'N/A' ?></td>
                                    <td><?= htmlspecialchars($letter['assigned_to_name']) ?> (<?= htmlspecialchars($letter['assigned_to_role']) ?>)</td>
                                    <td><?= $letter['assigned_date'] ? date('Y-m-d H:i', strtotime($letter['assigned_date']->format('Y-m-d H:i:s'))) : 'N/A' ?></td>
                                    <td>
                                        <span class="status-badge status-<?= strtolower(str_replace(' ', '-', $letter['status'])) ?>">
                                            <?= htmlspecialchars($letter['status']) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <button onclick="showLetterDetails('<?= htmlspecialchars($letter['letter_id'], ENT_QUOTES, 'UTF-8') ?>')" class="btn btn-small">View Details</button>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                            </div>
                                <?php endif; ?>
                            </div>
            
            <!-- Other Officers Sub-tab -->
            <div id="pion-local-officers" class="sub-tab-content">
                <?php if (empty($local_letters_officers)): ?>
                    <div class="no-letters">
                        <h3>No letters assigned to Other Officers</h3>
                        <p>No letters have been assigned to other officers (excluding Secretary) yet, or no letters match your filter criteria.</p>
                        </div>
                <?php else: ?>
                    <div class="letters-table-container">
                        <table class="letters-table">
                            <thead>
                                <tr>
                                    <th>Letter ID</th>
                                    <th>Subject</th>
                                    <th>Sender</th>
                                    <th>Recipient</th>
                                    <th>Received Date</th>
                                    <th>Assigned To</th>
                                    <th>Assigned Date</th>
                                    <th>Status</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($local_letters_officers as $letter): ?>
                                <tr>
                                    <td><?= htmlspecialchars($letter['letter_id']) ?></td>
                                    <td><?= htmlspecialchars($letter['subject']) ?></td>
                                    <td><?= htmlspecialchars($letter['sender']) ?></td>
                                    <td><?= htmlspecialchars($letter['recipient']) ?></td>
                                    <td><?= $letter['received_date'] ? date('Y-m-d', strtotime($letter['received_date']->format('Y-m-d'))) : 'N/A' ?></td>
                                    <td><?= htmlspecialchars($letter['assigned_to_name']) ?> (<?= htmlspecialchars($letter['assigned_to_role']) ?>)</td>
                                    <td><?= $letter['assigned_date'] ? date('Y-m-d H:i', strtotime($letter['assigned_date']->format('Y-m-d H:i:s'))) : 'N/A' ?></td>
                                    <td>
                                        <span class="status-badge status-<?= strtolower(str_replace(' ', '-', $letter['status'])) ?>">
                                            <?= htmlspecialchars($letter['status']) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <button onclick="showLetterDetails('<?= htmlspecialchars($letter['letter_id'], ENT_QUOTES, 'UTF-8') ?>')" class="btn btn-small">View Details</button>
                                    </td>
                                </tr>
                    <?php endforeach; ?>
                            </tbody>
                        </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
    </div>
    <?php endif; ?>

</div>

<!-- Letter Details Modal -->
<div id="letterModal" class="modal-overlay" style="display: none;">
    <div class="modal-box large-modal">
        <div class="modal-header">
            <h3>Letter Details & Tracking History</h3>
            <button onclick="closeLetterModal()" class="close-btn">&times;</button>
        </div>
        <div class="modal-body" id="letterDetails">
            <!-- Content will be loaded here -->
        </div>
    </div>
</div>

<script>
function showTab(tabName) {
    // Hide all tab contents
    const tabContents = document.querySelectorAll('.tab-content');
    tabContents.forEach(content => content.classList.remove('active'));
    
    // Remove active class from all tab buttons
    const tabButtons = document.querySelectorAll('.tab-button');
    tabButtons.forEach(button => button.classList.remove('active'));
    
    // Show selected tab content
    document.getElementById(tabName + '-tab').classList.add('active');
    
    // Add active class to clicked button
    if (event && event.target) {
    event.target.classList.add('active');
    } else {
        // Fallback if event is not available
        tabButtons.forEach(button => {
            if (button.getAttribute('onclick') && button.getAttribute('onclick').includes(tabName)) {
                button.classList.add('active');
            }
        });
    }
    
    // Update URL without reloading page
    const url = new URL(window.location);
    url.searchParams.set('tab', tabName);
    window.history.pushState({tab: tabName}, '', url);
}

// Handle browser back/forward buttons
window.addEventListener('popstate', function(event) {
    if (event.state && event.state.tab) {
        showTab(event.state.tab);
    }
});

// Initialize tab on page load based on URL parameter (only if not already set by server)
document.addEventListener('DOMContentLoaded', function() {
    const urlParams = new URLSearchParams(window.location.search);
    const tabParam = urlParams.get('tab');
    // Check which tab is currently active from server-side rendering
    const activeTab = document.querySelector('.tab-content.active');
    if (activeTab) {
        const activeTabId = activeTab.id.replace('-tab', '');
        // Only update if URL param differs from active tab
        if (tabParam && tabParam !== activeTabId && ['assign', 'created', 'assigned'].includes(tabParam)) {
            showTab(tabParam);
        }
    } else if (tabParam && ['assign', 'created', 'assigned'].includes(tabParam)) {
        // Fallback: if no active tab found, use URL param
        showTab(tabParam);
    }
    
    // Initialize: Disable user selects where status is already "Completed"
    const statusSelects = document.querySelectorAll('.action-type-select, .status-select');
    statusSelects.forEach(function(statusSelect) {
        if (statusSelect.value === 'Completed') {
            // Find the corresponding user select
            const row = statusSelect.closest('tr');
            if (row) {
                const letterId = row.getAttribute('data-letter-id') || 
                               statusSelect.name.match(/\[([^\]]+)\]\[status\]/)?.[1];
                if (letterId) {
                    // Try different ID patterns
                    let userSelect = document.getElementById('user_select_secretary_' + letterId) ||
                                   document.getElementById('user_select_pion_' + letterId) ||
                                   document.getElementById('user_select_officer_' + letterId);
                    
                    if (userSelect) {
                        userSelect.disabled = true;
                        userSelect.value = '';
                        userSelect.style.backgroundColor = '#e9ecef';
                        userSelect.style.cursor = 'not-allowed';
                        userSelect.required = false;
                    }
                }
            }
        }
    });
});

function showLetterDetails(letterId) {
    fetch('get_letter_details.php?letter_id=' + letterId)
        .then(response => {
            if (!response.ok) {
                return response.json().then(data => {
                    throw new Error(data.error || 'Failed to load letter details');
                });
            }
            return response.json();
        })
        .then(data => {
            if (data.error) {
                alert('Error: ' + data.error);
                return;
            }
            if (data.html) {
            document.getElementById('letterDetails').innerHTML = data.html;
            document.getElementById('letterModal').style.display = 'flex';
            } else {
                alert('Error: Invalid response from server');
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('Error loading letter details: ' + error.message);
        });
}

function closeLetterModal() {
    document.getElementById('letterModal').style.display = 'none';
}

function updateLetterStatus(letterId) {
    window.location.href = 'update_status.php?letter_id=' + letterId;
}

document.getElementById('letterModal').addEventListener('click', function(e) {
    if (e.target === this) {
        closeLetterModal();
    }
});

// Handle action type change in Letters Assigned to Me tab
function handleActionTypeChange(selectElement, letterId) {
    const userSelect = document.getElementById('user_select_' + letterId);
    const actionType = selectElement.value;
    
    if (actionType === 'Completed') {
        // Lock user selection and show "Completed"
        userSelect.disabled = true;
        userSelect.value = '';
        userSelect.style.backgroundColor = '#e9ecef';
        userSelect.style.cursor = 'not-allowed';
        userSelect.required = false;
    } else if (actionType === 'Assigned') {
        // Enable user selection
        userSelect.disabled = false;
        userSelect.required = true;
        userSelect.style.backgroundColor = 'white';
        userSelect.style.cursor = 'pointer';
    } else {
        // Reset
        userSelect.disabled = true;
        userSelect.value = '';
        userSelect.required = false;
        userSelect.style.backgroundColor = '#e9ecef';
        userSelect.style.cursor = 'not-allowed';
    }
}

// Handle action type change for Secretary (Pion/Director/Other Officers tabs)
function handleSecretaryActionChange(selectElement, letterId) {
    // Try to find user select by different ID patterns (for different sub-tabs)
    let userSelect = document.getElementById('user_select_secretary_' + letterId);
    if (!userSelect) {
        userSelect = document.getElementById('user_select_pion_' + letterId);
    }
    
    if (!userSelect) {
        console.warn('User select not found for letter ID: ' + letterId);
        return;
    }
    
    const actionType = selectElement.value;
    
    if (actionType === 'Completed') {
        // Lock user selection when Completed
        userSelect.disabled = true;
        userSelect.value = '';
        userSelect.style.backgroundColor = '#e9ecef';
        userSelect.style.cursor = 'not-allowed';
        userSelect.required = false;
    } else if (actionType === 'Assigned') {
        // Enable user selection
        userSelect.disabled = false;
        userSelect.required = true;
        userSelect.style.backgroundColor = 'white';
        userSelect.style.cursor = 'pointer';
    }
}

// Handle action type change for Officers
function handleOfficerActionChange(selectElement, letterId) {
    const userSelect = document.getElementById('user_select_officer_' + letterId);
    const actionType = selectElement.value;
    
    if (actionType === 'Completed') {
        // Lock user selection when Completed (same as pion)
        userSelect.disabled = true;
        userSelect.value = '';
        userSelect.style.backgroundColor = '#e9ecef';
        userSelect.style.cursor = 'not-allowed';
        userSelect.required = false;
    } else if (actionType === 'Assigned') {
        // Enable user selection
        userSelect.disabled = false;
        userSelect.required = true;
        userSelect.style.backgroundColor = 'white';
        userSelect.style.cursor = 'pointer';
    }
}

// Validate Officer form before submission
function validateOfficerForm(form) {
    const assignments = form.querySelectorAll('tr[data-letter-id]');
    let isValid = true;
    
    assignments.forEach(row => {
        const letterId = row.getAttribute('data-letter-id');
        const statusSelect = row.querySelector('.action-type-select');
        const userSelect = document.getElementById('user_select_officer_' + letterId);
        
        if (statusSelect && statusSelect.value === 'Assigned') {
            if (!userSelect.value || userSelect.value === '') {
                isValid = false;
                userSelect.style.borderColor = '#dc3545';
            } else {
                userSelect.style.borderColor = '#ddd';
            }
        } else {
            userSelect.style.borderColor = '#ddd';
        }
    });
    
    if (!isValid) {
        alert('Please select a user for all letters with "Assigned" status.');
        return false;
    }
    
    return true;
}

// Handle sub-tab navigation
function showSubTab(subTabName, buttonElement) {
    // Hide all sub-tab contents
    const subTabContents = document.querySelectorAll('.sub-tab-content');
    subTabContents.forEach(content => content.classList.remove('active'));
    
    // Remove active class from all sub-tab buttons
    const subTabButtons = document.querySelectorAll('.sub-tab-button');
    subTabButtons.forEach(button => button.classList.remove('active'));
    
    // Show selected sub-tab content
    const targetTab = document.getElementById(subTabName);
    if (targetTab) {
        targetTab.classList.add('active');
    }
    
    // Add active class to clicked button
    if (buttonElement) {
        buttonElement.classList.add('active');
    } else if (event && event.target) {
        event.target.classList.add('active');
    }
}

// Validate Secretary form before submission
function validateSecretaryForm(form) {
    const assignments = form.querySelectorAll('tr[data-letter-id]');
    let isValid = true;
    
    assignments.forEach(row => {
        const letterId = row.getAttribute('data-letter-id');
        const statusSelect = row.querySelector('.action-type-select');
        const userSelect = document.getElementById('user_select_secretary_' + letterId);
        
        if (statusSelect && statusSelect.value === 'Assigned') {
            if (!userSelect.value || userSelect.value === '') {
                isValid = false;
                userSelect.style.borderColor = '#dc3545';
            } else {
                userSelect.style.borderColor = '#ddd';
                }
            } else {
            userSelect.style.borderColor = '#ddd';
        }
    });
    
    if (!isValid) {
        alert('Please select a user for all letters with "Assigned" status.');
        return false;
    }
    
    return true;
}

</script>

<style>
.my-letters-container { 
    max-width: 1200px; 
    margin: 20px auto; 
    padding: 20px; 
}

.tab-navigation {
    display: flex;
    gap: 10px;
    margin-bottom: 30px;
    border-bottom: 2px solid #e9ecef;
    padding-bottom: 10px;
}

.tab-button {
    padding: 12px 24px;
    border: none;
    background: #f8f9fa;
    color: #666;
    border-radius: 6px 6px 0 0;
    cursor: pointer;
    transition: all 0.3s ease;
    font-weight: 500;
}

.tab-button:hover {
    background: #e9ecef;
    color: #333;
}

.tab-button.active {
    background: #007bff;
    color: white;
}

.notification-count {
    background: #dc3545;
    color: white;
    border-radius: 50%;
    padding: 2px 6px;
    font-size: 0.7em;
    font-weight: bold;
    margin-left: 5px;
    min-width: 18px;
    text-align: center;
    display: inline-block;
}

.tab-content {
    display: none;
}

.tab-content.active {
    display: block;
}

.assign-box { 
    background: white; 
    padding: 30px; 
    border-radius: 12px; 
    box-shadow: 0 4px 12px rgba(0,0,0,0.15); 
    margin: 20px 0 40px 0; 
    border-top: 4px solid #007bff; 
}

.assign-box h3 { 
    margin-top: 0; 
    color: #007bff; 
    font-size: 1.5em; 
    margin-bottom: 5px; 
}

.assignment-form { 
    margin-top: 20px; 
}

.form-section { 
    background: #f8f9fa; 
    padding: 20px; 
    border-radius: 8px; 
    margin-bottom: 20px; 
    border-left: 3px solid #007bff; 
}

.form-section h4 { 
    margin: 0 0 15px 0; 
    color: #495057; 
    font-size: 1.1em; 
    font-weight: 600; 
}

.form-row { 
    display: grid; 
    grid-template-columns: 1fr 1fr; 
    gap: 20px; 
}

.form-group { 
    margin-bottom: 15px; 
}

.form-group:last-child { 
    margin-bottom: 0; 
}

.form-group label { 
    display: block; 
    margin-bottom: 8px; 
    font-weight: 500; 
    color: #333; 
    font-size: 0.95em; 
}

.form-group label .required { 
    color: #dc3545; 
    font-weight: bold; 
}

.form-group select, .form-group textarea, .form-group input { 
    width: 100%; 
    padding: 12px 15px; 
    border: 2px solid #ddd; 
    border-radius: 6px; 
    font-size: 14px; 
    box-sizing: border-box; 
    transition: all 0.3s ease; 
}

.form-group select:focus, .form-group textarea:focus, .form-group input:focus { 
    border-color: #007bff; 
    outline: none; 
    box-shadow: 0 0 0 3px rgba(0,123,255,0.1); 
}

.form-group textarea { 
    height: 100px; 
    resize: vertical; 
    font-family: inherit; 
}

.form-group input[readonly] { 
    background-color: #e9ecef; 
    cursor: not-allowed; 
}

.form-actions { 
    display: flex; 
    gap: 15px; 
    margin-top: 25px; 
    padding-top: 20px; 
    border-top: 2px solid #e9ecef; 
}

.form-actions .btn { 
    flex: 0 0 auto; 
    padding: 12px 30px; 
    font-size: 1em; 
    font-weight: 600; 
    border-radius: 6px; 
    cursor: pointer; 
    transition: all 0.3s ease; 
    display: inline-flex; 
    align-items: center; 
    gap: 8px; 
}

.form-actions .btn span { 
    font-size: 1.2em; 
}

.form-actions .btn-primary { 
    background: linear-gradient(135deg, #007bff 0%, #0056b3 100%); 
    color: white; 
    border: none; 
}

.form-actions .btn-primary:hover { 
    background: linear-gradient(135deg, #0056b3 0%, #004085 100%); 
    transform: translateY(-2px); 
    box-shadow: 0 4px 12px rgba(0,123,255,0.3); 
}

.form-actions .btn-reset { 
    background: #6c757d; 
    color: white; 
    border: none; 
}

.form-actions .btn-reset:hover { 
    background: #5a6268; 
    transform: translateY(-2px); 
}

.letters-section {
    background: white;
    padding: 30px;
    border-radius: 12px;
    box-shadow: 0 4px 12px rgba(0,0,0,0.15);
    margin-bottom: 20px;
}

.letters-section h3 {
    margin-top: 0;
    color: #333;
    border-bottom: 2px solid #007bff;
    padding-bottom: 10px;
}

.no-letters { 
    text-align: center; 
    padding: 60px 20px; 
    background: white; 
    border-radius: 10px; 
    box-shadow: 0 4px 6px rgba(0,0,0,0.1); 
    margin: 20px 0; 
}

.letters-table-container { 
    background: white; 
    border-radius: 10px; 
    overflow: hidden; 
    box-shadow: 0 4px 6px rgba(0,0,0,0.1); 
    margin-bottom: 20px; 
}

.letters-table { 
    width: 100%; 
    border-collapse: collapse; 
}

.letters-table th, .letters-table td { 
    padding: 12px; 
    text-align: left; 
    border-bottom: 1px solid #eee; 
}

.letters-table th { 
    background: #f8f9fa; 
    font-weight: 600; 
}

.status-badge { 
    padding: 4px 8px; 
    border-radius: 4px; 
    font-size: .8em; 
    font-weight: 500; 
}

.status-pending { background: #fff3cd; color: #856404; }
.status-assigned { background: #d1ecf1; color: #0c5460; }
.status-in-progress { background: #d4edda; color: #155724; }
.status-replied { background: #cce5ff; color: #004085; }
.status-completed { background: #d1ecf1; color: #0c5460; }
.status-forwarded { background: #e2e3e5; color: #383d41; }
.status-archived { background: #f8d7da; color: #721c24; }

.btn { 
    background: #007bff; 
    color: white; 
    border: none; 
    padding: 8px 16px; 
    border-radius: 4px; 
    cursor: pointer; 
    text-decoration: none; 
    display: inline-block; 
    margin-right: 5px; 
}

.btn:hover { 
    background: #0056b3; 
}

.btn-secondary { 
    background: #6c757d; 
}

.btn-secondary:hover { 
    background: #545b62; 
}

.btn-small { 
    padding: 4px 8px; 
    font-size: .8em; 
}

.btn-update {
    background: #28a745;
    color: white;
}

.btn-update:hover {
    background: #218838;
}

.action-buttons { 
    display: flex; 
    gap: 5px; 
    flex-wrap: wrap; 
}

.notifications-section {
    background: white;
    padding: 30px;
    border-radius: 12px;
    box-shadow: 0 4px 12px rgba(0,0,0,0.15);
}

.notifications-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 15px;
}

.notification-actions-header {
    display: flex;
    gap: 10px;
}

.notifications-list {
    display: flex;
    flex-direction: column;
    gap: 15px;
}

.notification-item {
    display: flex;
    border: 1px solid #e9ecef;
    border-radius: 8px;
    padding: 20px;
    background: #f8f9fa;
    transition: all 0.3s ease;
    position: relative;
}

.notification-item.notification-unread {
    background: #e3f2fd;
    border-left: 4px solid #2196f3;
}

.notification-item.notification-read {
    opacity: 0.85;
}

.notification-item:hover {
    background: #e9ecef;
    box-shadow: 0 2px 8px rgba(0,0,0,0.1);
    opacity: 1;
}

.notification-indicator {
    width: 12px;
    height: 12px;
    border-radius: 50%;
    margin-right: 15px;
    margin-top: 5px;
    flex-shrink: 0;
}

.notification-indicator.unread-dot {
    background: #2196f3;
    box-shadow: 0 0 8px rgba(33, 150, 243, 0.5);
}

.notification-content-wrapper {
    flex: 1;
}

.notification-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 10px;
}

.notification-header h4 {
    margin: 0;
    color: #333;
    font-size: 1.1em;
}

.notification-time {
    color: #666;
    font-size: 0.9em;
}

.priority-badge {
    padding: 2px 8px;
    border-radius: 4px;
    font-size: 0.7em;
    font-weight: bold;
    margin-left: 8px;
    text-transform: uppercase;
}

.priority-urgent {
    background: #f44336;
    color: white;
}

.priority-high {
    background: #ff9800;
    color: white;
}

.btn-mark-read {
    background: #17a2b8;
    color: white;
}

.btn-mark-read:hover {
    background: #138496;
}

.btn-delete {
    background: #dc3545;
    color: white;
}

.btn-delete:hover {
    background: #c82333;
}

.notification-content {
    margin-bottom: 15px;
}

.notification-content p {
    margin: 5px 0;
    color: #555;
}

.notification-actions {
    display: flex;
    gap: 10px;
}

.large-modal { 
    max-width: 800px; 
    width: 90%; 
}

.modal-header { 
    display: flex; 
    justify-content: space-between; 
    align-items: center; 
    padding: 20px; 
    border-bottom: 1px solid #eee; 
}

.close-btn { 
    background: none; 
    border: none; 
    font-size: 24px; 
    cursor: pointer; 
}

.modal-body { 
    padding: 20px; 
    max-height: 70vh; 
    overflow-y: auto; 
}

.modal-buttons {
    display: flex;
    justify-content: center;
    gap: 15px;
    margin-top: 20px;
}

.modal-buttons button {
    padding: 8px 16px;
    border: none;
    border-radius: 6px;
    font-weight: bold;
    cursor: pointer;
    transition: background-color 0.3s;
    background: #2c5364;
    color: white;
}

.modal-buttons button:hover {
    background: #1e3c50;
}

.modal-overlay {
    position: fixed;
    top: 0;
    left: 0;
    width: 100vw;
    height: 100vh;
    background: rgba(0, 0, 0, 0.6);
    display: flex;
    align-items: center;
    justify-content: center;
    z-index: 9999;
}

.modal-box {
    background: #fff;
    padding: 30px 40px;
    border-radius: 12px;
    text-align: center;
    box-shadow: 0 8px 16px rgba(0, 0, 0, 0.3);
    font-size: 18px;
    max-width: 400px;
    width: 90%;
}


.error-message { 
    background: #f8d7da; 
    color: #721c24; 
    padding: 15px; 
    border-radius: 6px; 
    margin-bottom: 20px; 
    border: 1px solid #f5c6cb; 
    border-left: 4px solid #dc3545; 
}

.success-message { 
    background: #d4edda; 
    color: #155724; 
    padding: 15px; 
    border-radius: 6px; 
    margin-bottom: 20px; 
    border: 1px solid #c3e6cb; 
    border-left: 4px solid #28a745; 
}

/* Batch Assign Table Styles */
.assign-table-container {
    background: white;
    border-radius: 10px;
    overflow-x: auto;
    box-shadow: 0 2px 8px rgba(0,0,0,0.1);
    margin-bottom: 20px;
}

.assign-letters-table {
    width: 100%;
    border-collapse: collapse;
}

.assign-letters-table th,
.assign-letters-table td {
    padding: 12px;
    text-align: left;
    border-bottom: 1px solid #eee;
}

.assign-letters-table th {
    background: #f8f9fa;
    font-weight: 600;
    color: #333;
    position: sticky;
    top: 0;
    z-index: 10;
}

.assign-letters-table tr:hover {
    background: #f8f9fa;
}

.user-select,
.user-select-assigned,
.action-type-select {
    width: 100%;
    padding: 8px 12px;
    border: 2px solid #ddd;
    border-radius: 6px;
    font-size: 14px;
    background: white;
    cursor: pointer;
    transition: all 0.3s ease;
}

.user-select:focus,
.user-select-assigned:focus,
.action-type-select:focus {
    border-color: #007bff;
    outline: none;
    box-shadow: 0 0 0 3px rgba(0,123,255,0.1);
}

.user-select-assigned:disabled {
    background-color: #e9ecef;
    cursor: not-allowed;
    color: #6c757d;
}

.assigned-status {
    color: #6c757d;
    font-style: italic;
}

.batch-assign-actions,
.proceed-actions {
    display: flex;
    justify-content: center;
    gap: 15px;
    margin-top: 20px;
    padding-top: 20px;
    border-top: 2px solid #e9ecef;
}

.btn-batch-assign,
.btn-proceed {
    padding: 12px 30px;
    font-size: 1em;
    font-weight: 600;
}

/* Filter Section Styles */
.filter-section {
    background: #f8f9fa;
    padding: 20px;
    border-radius: 8px;
    margin-bottom: 20px;
    border-left: 4px solid #007bff;
}

.filter-section h4 {
    margin: 0 0 15px 0;
    color: #333;
    font-size: 1.1em;
}

.filter-form {
    display: flex;
    flex-direction: column;
    gap: 15px;
}

.filter-row {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 15px;
}

.filter-group {
    display: flex;
    flex-direction: column;
}

.filter-group label {
    margin-bottom: 5px;
    font-weight: 500;
    color: #333;
    font-size: 0.9em;
}

.filter-group input,
.filter-group select {
    padding: 8px 12px;
    border: 2px solid #ddd;
    border-radius: 6px;
    font-size: 14px;
    transition: all 0.3s ease;
}

.filter-group input:focus,
.filter-group select:focus {
    border-color: #007bff;
    outline: none;
    box-shadow: 0 0 0 3px rgba(0,123,255,0.1);
}

.filter-actions {
    display: flex;
    gap: 10px;
}

/* Sub-tab Navigation Styles */
.sub-tab-navigation {
    display: flex;
    gap: 10px;
    margin-bottom: 20px;
    border-bottom: 2px solid #e9ecef;
    padding-bottom: 10px;
}

.sub-tab-button {
    padding: 10px 20px;
    border: none;
    background: #f8f9fa;
    color: #666;
    border-radius: 6px 6px 0 0;
    cursor: pointer;
    transition: all 0.3s ease;
    font-weight: 500;
    font-size: 0.95em;
}

.sub-tab-button:hover {
    background: #e9ecef;
    color: #333;
}

.sub-tab-button.active {
    background: #28a745;
    color: white;
}

.sub-tab-content {
    display: none;
}

.sub-tab-content.active {
    display: block;
}

.user-select-secretary {
    width: 100%;
    padding: 8px 12px;
    border: 2px solid #ddd;
    border-radius: 6px;
    font-size: 14px;
    background: white;
    cursor: pointer;
    transition: all 0.3s ease;
}

.user-select-secretary:focus {
    border-color: #007bff;
    outline: none;
    box-shadow: 0 0 0 3px rgba(0,123,255,0.1);
}

.user-select-secretary:disabled {
    background-color: #e9ecef;
    cursor: not-allowed;
    color: #6c757d;
}

.user-select-officer {
    width: 100%;
    padding: 8px 12px;
    border: 2px solid #ddd;
    border-radius: 6px;
    font-size: 14px;
    background: white;
    cursor: pointer;
    transition: all 0.3s ease;
}

.user-select-officer:focus {
    border-color: #007bff;
    outline: none;
    box-shadow: 0 0 0 3px rgba(0,123,255,0.1);
}

.user-select-officer:disabled {
    background-color: #e9ecef;
    cursor: not-allowed;
    color: #6c757d;
}

.status-select {
    width: 100%;
    padding: 8px 12px;
    border: 2px solid #ddd;
    border-radius: 6px;
    font-size: 14px;
    background: white;
    cursor: pointer;
    transition: all 0.3s ease;
}

.status-select:focus {
    border-color: #007bff;
    outline: none;
    box-shadow: 0 0 0 3px rgba(0,123,255,0.1);
}

@media (max-width: 768px) { 
    .form-row { 
        grid-template-columns: 1fr; 
    } 
    .form-actions { 
        flex-direction: column; 
    } 
    .form-actions .btn { 
        width: 100%; 
        justify-content: center; 
    }
    .tab-navigation {
        flex-wrap: wrap;
    }
    .notification-header {
        flex-direction: column;
        align-items: flex-start;
    }
    .filter-row {
        grid-template-columns: 1fr;
    }
    .assign-letters-table {
        font-size: 0.9em;
    }
    .assign-letters-table th,
    .assign-letters-table td {
        padding: 8px;
    }
}
</style>

<?php include '../includes/footer.php'; ?>