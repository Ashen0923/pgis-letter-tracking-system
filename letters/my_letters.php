<?php
session_start();

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit;
}

include '../db_connection.php';

$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['role'];

$assignError = '';
$assignSuccess = '';

// Handle assignment submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['assign_action']) && $_POST['assign_action'] === 'assign_letter') {
    $assign_letter_id = isset($_POST['assign_letter_id']) ? (int)$_POST['assign_letter_id'] : 0;
    $assign_to = isset($_POST['assign_to']) ? (int)$_POST['assign_to'] : 0;
    $assign_note = isset($_POST['assign_note']) ? trim($_POST['assign_note']) : '';
    $assign_status = isset($_POST['assign_status']) ? $_POST['assign_status'] : 'Assigned';

    if (!$assign_letter_id || !$assign_to) {
        $assignError = 'Please select a letter and a user to assign to.';
    } else {
        // Verify the letter was created by this user or is available for assignment
        $verify_sql = "SELECT 1 FROM Tracking_History WHERE letter_id = ? AND from_user = ? AND action = 'Letter Created'";
        $verify_stmt = sqlsrv_query($conn, $verify_sql, array($assign_letter_id, $user_id));
        $is_mine = ($verify_stmt !== false) ? sqlsrv_fetch($verify_stmt) : false;
        
        if (!$is_mine && $user_role === 'Pion') {
            $assignError = 'You can only assign letters you created.';
        } else {
            // Insert assignment into Letter_Assignment table
            $ins_sql = "INSERT INTO Letter_Assignment (letter_id, assigned_by, assigned_to, note) VALUES (?, ?, ?, ?)";
            $ins_params = array($assign_letter_id, $user_id, $assign_to, $assign_note);
            $ins_stmt = sqlsrv_query($conn, $ins_sql, $ins_params);

            if ($ins_stmt === false) {
                $assignError = 'Assignment failed: ' . print_r(sqlsrv_errors(), true);
            } else {
                // Update letter status in Letter table
                $upd_sql = "UPDATE Letter SET status = ? WHERE letter_id = ?";
                sqlsrv_query($conn, $upd_sql, array($assign_status, $assign_letter_id));
                
                // Insert into Tracking_History table
                $track_sql = "INSERT INTO Tracking_History (letter_id, from_user, to_user, action) VALUES (?, ?, ?, ?)";
                $track_params = array($assign_letter_id, $user_id, $assign_to, $assign_status);
                sqlsrv_query($conn, $track_sql, $track_params);
                
                $assignSuccess = 'Letter assigned successfully!';
            }
        }
    }
}

// Get data based on user role
if ($user_role === 'Pion') {
    // Letters created by this Pion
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
    WHERE th.from_user = ? AND th.action = 'Letter Created'
    ORDER BY l.entered_time DESC";
    
    $stmt_created = sqlsrv_query($conn, $sql_created, array($user_id));
    $letters_created = array();
    if ($stmt_created !== false) {
        while ($row = sqlsrv_fetch_array($stmt_created, SQLSRV_FETCH_ASSOC)) {
            $letters_created[] = $row;
        }
    }
    
    // Letters assigned to this Pion
    $sql_assigned = "SELECT 
        l.letter_id,
        l.subject,
        l.sender,
        l.recipient,
        l.received_date,
        l.entered_time,
        l.status,
        u2.full_name as assigned_by_name,
        la.assigned_date,
        la.note
    FROM Letter l
    INNER JOIN Letter_Assignment la ON l.letter_id = la.letter_id 
        AND la.assigned_date = (
            SELECT MAX(assigned_date) 
            FROM Letter_Assignment la2 
            WHERE la2.letter_id = l.letter_id
        )
    LEFT JOIN Users u2 ON la.assigned_by = u2.user_id
    WHERE la.assigned_to = ?
    ORDER BY la.assigned_date DESC";
    
    $stmt_assigned = sqlsrv_query($conn, $sql_assigned, array($user_id));
    $letters_assigned = array();
    if ($stmt_assigned !== false) {
        while ($row = sqlsrv_fetch_array($stmt_assigned, SQLSRV_FETCH_ASSOC)) {
            $letters_assigned[] = $row;
        }
    }
    
    // Notifications - letters assigned to this Pion from tracking history
    // Exclude letters that have been processed by the PION
    $sql_notifications = "SELECT 
        l.letter_id,
        l.subject,
        l.sender,
        l.recipient,
        l.received_date,
        l.status,
        u2.full_name as assigned_by_name,
        th.timestamp as assigned_date,
        la.note,
        th.timestamp
    FROM Letter l
    INNER JOIN Tracking_History th ON l.letter_id = th.letter_id
        AND th.to_user = ?
        AND th.action = 'Assigned'
        AND th.timestamp = (
            SELECT MAX(timestamp)
            FROM Tracking_History th2
            WHERE th2.letter_id = l.letter_id AND th2.action = 'Assigned' AND th2.to_user = ?
        )
    LEFT JOIN Users u2 ON th.from_user = u2.user_id
    LEFT JOIN Letter_Assignment la ON l.letter_id = la.letter_id 
        AND la.assigned_date = (
            SELECT MAX(assigned_date) 
            FROM Letter_Assignment la2 
            WHERE la2.letter_id = l.letter_id
        )
    WHERE l.letter_id NOT IN (
        SELECT DISTINCT letter_id 
        FROM Tracking_History 
        WHERE from_user = ? AND action = 'Processed by PION'
    )
    ORDER BY th.timestamp DESC";
    
    $stmt_notifications = sqlsrv_query($conn, $sql_notifications, array($user_id, $user_id, $user_id));
    $notifications = array();
    if ($stmt_notifications !== false) {
        while ($row = sqlsrv_fetch_array($stmt_notifications, SQLSRV_FETCH_ASSOC)) {
            $notifications[] = $row;
        }
    }
    
    // Get letters available for assignment - show ALL letters with 'Pending' status
    // PION users can assign any letter with 'Pending' status
    $sql_available = "SELECT l.letter_id, l.subject, l.status
                     FROM Letter l
                     WHERE l.status = 'Pending'
                     ORDER BY l.entered_time DESC";
    $stmt_available = sqlsrv_query($conn, $sql_available);
    $available_letters = array();
    if ($stmt_available !== false) {
        while ($row = sqlsrv_fetch_array($stmt_available, SQLSRV_FETCH_ASSOC)) {
            $available_letters[] = $row;
        }
    } else {
        // Debug: Check for SQL errors
        $sql_errors = sqlsrv_errors();
        if ($sql_errors) {
            error_log("SQL Error in available letters query: " . print_r($sql_errors, true));
        }
    }
    
    // Additional debug: Test the query step by step
    $debug_step1_sql = "SELECT COUNT(*) as total_letters FROM Letter WHERE status = 'Pending'";
    $debug_step1_stmt = sqlsrv_query($conn, $debug_step1_sql);
    $total_letters_with_status = 0;
    if ($debug_step1_stmt !== false) {
        $row = sqlsrv_fetch_array($debug_step1_stmt, SQLSRV_FETCH_ASSOC);
        $total_letters_with_status = $row['total_letters'];
    }
    
    $debug_step2_sql = "SELECT COUNT(*) as created_letters FROM Tracking_History WHERE from_user = ? AND action = 'Letter Created'";
    $debug_step2_stmt = sqlsrv_query($conn, $debug_step2_sql, array($user_id));
    $created_letters_count = 0;
    if ($debug_step2_stmt !== false) {
        $row = sqlsrv_fetch_array($debug_step2_stmt, SQLSRV_FETCH_ASSOC);
        $created_letters_count = $row['created_letters'];
    }
    
    $debug_step3_sql = "SELECT COUNT(*) as assigned_letters FROM Tracking_History WHERE to_user = ? AND action = 'Assigned'";
    $debug_step3_stmt = sqlsrv_query($conn, $debug_step3_sql, array($user_id));
    $assigned_letters_count = 0;
    if ($debug_step3_stmt !== false) {
        $row = sqlsrv_fetch_array($debug_step3_stmt, SQLSRV_FETCH_ASSOC);
        $assigned_letters_count = $row['assigned_letters'];
    }
    
    // Test the actual join query
    $debug_join_sql = "SELECT l.letter_id, l.subject, l.status, th.from_user, th.to_user, th.action
                      FROM Letter l
                      LEFT JOIN Tracking_History th ON l.letter_id = th.letter_id
                      WHERE l.status = 'Pending'
                      ORDER BY l.entered_time DESC";
    $debug_join_stmt = sqlsrv_query($conn, $debug_join_sql);
    $debug_join_results = array();
    if ($debug_join_stmt !== false) {
        while ($row = sqlsrv_fetch_array($debug_join_stmt, SQLSRV_FETCH_ASSOC)) {
            $debug_join_results[] = $row;
        }
    }
    
    // Debug: Check what the available letters query is actually returning
    $debug_available_sql = "SELECT l.letter_id, l.subject, l.status, 
                           'All Pending Letters' as source
                           FROM Letter l
                           WHERE l.status = 'Pending'
                           ORDER BY l.entered_time DESC";
    $debug_available_stmt = sqlsrv_query($conn, $debug_available_sql);
    $debug_available_letters = array();
    if ($debug_available_stmt !== false) {
        while ($row = sqlsrv_fetch_array($debug_available_stmt, SQLSRV_FETCH_ASSOC)) {
            $debug_available_letters[] = $row;
        }
    }
    
    // Debug: Check what letters exist for this user
    $debug_sql = "SELECT l.letter_id, l.subject, l.status, th.action, th.from_user 
                  FROM Letter l 
                  LEFT JOIN Tracking_History th ON l.letter_id = th.letter_id 
                  WHERE th.to_user = $user_id OR th.to_user IS NULL
                  ORDER BY l.entered_time DESC";
    $debug_stmt = sqlsrv_query($conn, $debug_sql, array($user_id));
    $debug_letters = array();
    if ($debug_stmt !== false) {
        while ($row = sqlsrv_fetch_array($debug_stmt, SQLSRV_FETCH_ASSOC)) {
            $debug_letters[] = $row;
        }
    }
    
    // Debug: Check Letter_Assignment table
    $debug_assign_sql = "SELECT la.letter_id, la.assigned_to, la.assigned_by, la.assigned_date, l.subject
                         FROM Letter_Assignment la
                         LEFT JOIN Letter l ON la.letter_id = l.letter_id
                         WHERE la.assigned_to = ?
                         ORDER BY la.assigned_date DESC";
    $debug_assign_stmt = sqlsrv_query($conn, $debug_assign_sql, array($user_id));
    $debug_assignments = array();
    if ($debug_assign_stmt !== false) {
        while ($row = sqlsrv_fetch_array($debug_assign_stmt, SQLSRV_FETCH_ASSOC)) {
            $debug_assignments[] = $row;
        }
    }
    
} else {
    // For Secretary/Officer - letters ever assigned to them from tracking history
    $letters_created = array(); // Initialize empty array for non-Pion users
    $sql_assigned = "SELECT 
        l.letter_id,
        l.subject,
        l.sender,
        l.recipient,
        l.received_date,
        l.entered_time,
        l.status,
        u2.full_name as assigned_by_name,
        th.timestamp as assigned_date,
        la.note
    FROM Letter l
    INNER JOIN Tracking_History th ON l.letter_id = th.letter_id 
        AND th.to_user = ?
        AND th.action = 'Assigned'
        AND th.timestamp = (
            SELECT MIN(timestamp) 
            FROM Tracking_History th2 
            WHERE th2.letter_id = l.letter_id AND th2.action = 'Assigned' AND th2.to_user = ?
        )
    LEFT JOIN Users u2 ON th.from_user = u2.user_id
    LEFT JOIN Letter_Assignment la ON l.letter_id = la.letter_id 
        AND la.assigned_date = (
            SELECT MAX(assigned_date) 
            FROM Letter_Assignment la2 
            WHERE la2.letter_id = l.letter_id
        )
    ORDER BY th.timestamp DESC";
    
    $stmt_assigned = sqlsrv_query($conn, $sql_assigned, array($user_id, $user_id, $user_id));
    $letters_assigned = array();
    if ($stmt_assigned !== false) {
        while ($row = sqlsrv_fetch_array($stmt_assigned, SQLSRV_FETCH_ASSOC)) {
            $letters_assigned[] = $row;
        }
    } else {
        // Log SQL errors for debugging
        $sql_errors = sqlsrv_errors();
        if ($sql_errors) {
            error_log("SQL Error in assigned letters query: " . print_r($sql_errors, true));
        }
    }
    
    // For Secretary/Officer - notifications (recent assignments to them from tracking history)
    $sql_notifications = "SELECT 
        l.letter_id,
        l.subject,
        l.sender,
        l.recipient,
        l.received_date,
        l.status,
        u2.full_name as assigned_by_name,
        th.timestamp as assigned_date,
        la.note,
        th.timestamp
    FROM Letter l
    INNER JOIN Tracking_History th ON l.letter_id = th.letter_id
        AND th.to_user = ?
        AND th.action = 'Assigned'
        AND th.timestamp = (
            SELECT MAX(timestamp)
            FROM Tracking_History th2
            WHERE th2.letter_id = l.letter_id AND th2.action = 'Assigned' AND th2.to_user = ?
        )
    LEFT JOIN Users u2 ON th.from_user = u2.user_id
    LEFT JOIN Letter_Assignment la ON l.letter_id = la.letter_id 
        AND la.assigned_date = (
            SELECT MAX(assigned_date) 
            FROM Letter_Assignment la2 
            WHERE la2.letter_id = l.letter_id
        )
    ORDER BY th.timestamp DESC";
    
    $stmt_notifications = sqlsrv_query($conn, $sql_notifications, array($user_id, $user_id, $user_id));
    $notifications = array();
    if ($stmt_notifications !== false) {
        while ($row = sqlsrv_fetch_array($stmt_notifications, SQLSRV_FETCH_ASSOC)) {
            $notifications[] = $row;
        }
    }
    
    // For Secretary/Officer - get letters available for assignment
    if ($user_role === 'Secretary') {
        // Secretary can assign any letter (including already assigned ones for reassignment)
        $sql_available = "SELECT l.letter_id, l.subject, l.status
                         FROM Letter l
                         WHERE l.status IN ('Pending', 'Assigned', 'Completed')
                         ORDER BY l.entered_time DESC";
        $stmt_available = sqlsrv_query($conn, $sql_available);
    } else {
        // Officer can only assign letters assigned to them from tracking history
        $sql_available = "SELECT DISTINCT l.letter_id, l.subject, l.status
                         FROM Letter l
                         INNER JOIN Tracking_History th ON l.letter_id = th.letter_id
                         WHERE th.to_user = ? AND th.action = 'Assigned' AND l.status IN ('Pending', 'Assigned', 'Completed')
                         ORDER BY l.entered_time DESC";
        $stmt_available = sqlsrv_query($conn, $sql_available, array($user_id));
    }
    
    $available_letters = array();
    if ($stmt_available !== false) {
        while ($row = sqlsrv_fetch_array($stmt_available, SQLSRV_FETCH_ASSOC)) {
            $available_letters[] = $row;
        }
    }
    
    // Debug: Check what letters exist for this user
    $debug_sql = "SELECT l.letter_id, l.subject, l.status, th.action, th.from_user 
                 FROM Letter l
                  LEFT JOIN Tracking_History th ON l.letter_id = th.letter_id 
                  WHERE th.from_user = ? OR th.from_user IS NULL
                 ORDER BY l.entered_time DESC";
    $debug_stmt = sqlsrv_query($conn, $debug_sql, array($user_id));
    $debug_letters = array();
    if ($debug_stmt !== false) {
        while ($row = sqlsrv_fetch_array($debug_stmt, SQLSRV_FETCH_ASSOC)) {
            $debug_letters[] = $row;
        }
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
?>

<?php include '../includes/header.php'; ?>
<link rel="stylesheet" href="../css/dashboard.css">
<link href="https://fonts.googleapis.com/css2?family=Great+Vibes&family=Roboto:wght@400;700&display=swap" rel="stylesheet">

<div class="my-letters-container">
    <h2>📬 My Letters</h2>
    <p>Manage your letters and assignments.</p>
    
    <!-- Tab Navigation -->
    <div class="tab-navigation">
        <button class="tab-button active" onclick="showTab('assign')">📤 Assign Letters</button>
        <?php if ($user_role === 'Pion'): ?>
            <button class="tab-button" onclick="showTab('created')">📝 Letters Created</button>
        <?php endif; ?>
        <button class="tab-button" onclick="showTab('assigned')">📬 Letters Assigned to Me</button>
        <button class="tab-button" onclick="showTab('notifications')">
            🔔 Notifications 
            <?php if (!empty($notifications)): ?>
                <span class="notification-count"><?= count($notifications) ?></span>
            <?php endif; ?>
        </button>
    </div>

    <!-- Assign Letters Tab -->
    <div id="assign-tab" class="tab-content active">
        <div class="assign-box">
            <h3>📤 Assign Letter to User</h3>
            <p style="color: #666; margin-bottom: 20px;">Assign letters to other users in the system</p>
            
            <?php if (!empty($assignError)): ?>
                <div class="error-message"><?= htmlspecialchars($assignError) ?></div>
            <?php endif; ?>
            <?php if (!empty($assignSuccess)): ?>
                <div class="success-message"><?= htmlspecialchars($assignSuccess) ?></div>
            <?php endif; ?>
            
            <!-- Debug Information -->
            <div style="background: #e3f2fd; padding: 15px; border-radius: 6px; margin-bottom: 20px; border-left: 4px solid #2196f3;">
                <h4 style="margin: 0 0 10px 0; color: #1976d2;">Debug Information</h4>
                <p style="margin: 5px 0;"><strong>Available Letters for Assignment (All Pending Letters):</strong> <?= count($available_letters) ?></p>
                <p style="margin: 5px 0;"><strong>Letters Created by You:</strong> <?= isset($letters_created) ? count($letters_created) : 'N/A (Not applicable for your role)' ?></p>
                <p style="margin: 5px 0;"><strong>Letters Assigned to You:</strong> <?= isset($letters_assigned) ? count($letters_assigned) : 'N/A' ?></p>
                <p style="margin: 5px 0;"><strong>Debug Assignments Found:</strong> <?= isset($debug_assignments) ? count($debug_assignments) : 'N/A' ?></p>
                <p style="margin: 5px 0;"><strong>Your User ID:</strong> <?= $user_id ?></p>
                <p style="margin: 5px 0;"><strong>Your Role:</strong> <?= $user_role ?></p>
                <p style="margin: 5px 0;"><strong>Debug Letters Found:</strong> <?= isset($debug_letters) ? count($debug_letters) : 'N/A' ?></p>
                <p style="margin: 5px 0;"><strong>Debug Available Letters Query Results:</strong> <?= isset($debug_available_letters) ? count($debug_available_letters) : 'N/A' ?></p>
                <p style="margin: 5px 0;"><strong>Total Letters with Pending Status:</strong> <?= isset($total_letters_with_status) ? $total_letters_with_status : 'N/A' ?></p>
                <p style="margin: 5px 0;"><strong>Letters Created by You in Tracking History:</strong> <?= isset($created_letters_count) ? $created_letters_count : 'N/A' ?></p>
                <p style="margin: 5px 0;"><strong>Letters Assigned to You in Tracking History:</strong> <?= isset($assigned_letters_count) ? $assigned_letters_count : 'N/A' ?></p>
                <p style="margin: 5px 0;"><strong>Debug Join Results Count:</strong> <?= isset($debug_join_results) ? count($debug_join_results) : 'N/A' ?></p>
                
                <?php
                // Additional debug: Check if there are any assignments in the database for this user
                $debug_assignments_check = "SELECT COUNT(*) as total_assignments FROM Letter_Assignment WHERE assigned_to = ?";
                $debug_assignments_stmt = sqlsrv_query($conn, $debug_assignments_check, array($user_id));
                $total_assignments = 0;
                if ($debug_assignments_stmt !== false) {
                    $row = sqlsrv_fetch_array($debug_assignments_stmt, SQLSRV_FETCH_ASSOC);
                    $total_assignments = $row['total_assignments'];
                }
                ?>
                <p style="margin: 5px 0;"><strong>Total Assignments in DB for You:</strong> <?= $total_assignments ?></p>
                
                <?php
                // Check if there are any letters at all
                $debug_all_letters = "SELECT COUNT(*) as total_letters FROM Letter";
                $debug_all_letters_stmt = sqlsrv_query($conn, $debug_all_letters);
                $total_letters = 0;
                if ($debug_all_letters_stmt !== false) {
                    $row = sqlsrv_fetch_array($debug_all_letters_stmt, SQLSRV_FETCH_ASSOC);
                    $total_letters = $row['total_letters'];
                }
                ?>
                <p style="margin: 5px 0;"><strong>Total Letters in Database:</strong> <?= $total_letters ?></p>
                
                <?php
                // Show the actual SQL query being executed
                ?>
                <details style="margin-top: 10px;">
                    <summary style="cursor: pointer; color: #1976d2;">Show SQL Query for Assigned Letters</summary>
                    <div style="background: #f5f5f5; padding: 10px; margin: 10px 0; border-radius: 4px; font-family: monospace; font-size: 12px; overflow-x: auto;">
                        <?= htmlspecialchars($sql_assigned) ?><br>
                        <strong>Parameters:</strong> user_id = <?= $user_id ?>
                    </div>
                </details>
                <?php if (isset($debug_letters) && !empty($debug_letters)): ?>
                    <details style="margin-top: 10px;">
                        <summary style="cursor: pointer; color: #1976d2;">Show Debug Letters</summary>
                        <ul style="margin: 10px 0; padding-left: 20px;">
                            <?php foreach ($debug_letters as $debug): ?>
                                <li>ID: <?= $debug['letter_id'] ?>, Subject: <?= htmlspecialchars($debug['subject']) ?>, Status: <?= $debug['status'] ?>, Action: <?= $debug['action'] ?>, From User: <?= $debug['from_user'] ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </details>
                <?php endif; ?>
                
                <?php if (isset($debug_assignments) && !empty($debug_assignments)): ?>
                    <details style="margin-top: 10px;">
                        <summary style="cursor: pointer; color: #1976d2;">Show Debug Assignments</summary>
                        <ul style="margin: 10px 0; padding-left: 20px;">
                            <?php foreach ($debug_assignments as $assign): ?>
                                <li>Letter ID: <?= $assign['letter_id'] ?>, Subject: <?= htmlspecialchars($assign['subject']) ?>, Assigned To: <?= $assign['assigned_to'] ?>, Assigned By: <?= $assign['assigned_by'] ?>, Date: <?= $assign['assigned_date'] instanceof DateTime ? $assign['assigned_date']->format('Y-m-d H:i:s') : $assign['assigned_date'] ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </details>
                <?php endif; ?>
                
                <?php if (isset($debug_join_results) && !empty($debug_join_results)): ?>
                    <details style="margin-top: 10px;">
                        <summary style="cursor: pointer; color: #1976d2;">Show Debug Join Results (All Letters with Tracking History)</summary>
                        <ul style="margin: 10px 0; padding-left: 20px;">
                            <?php foreach ($debug_join_results as $debug_letter): ?>
                                <li>Letter ID: <?= $debug_letter['letter_id'] ?>, Subject: <?= htmlspecialchars($debug_letter['subject']) ?>, Status: <?= $debug_letter['status'] ?>, From User: <?= $debug_letter['from_user'] ?>, To User: <?= $debug_letter['to_user'] ?>, Action: <?= $debug_letter['action'] ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </details>
                <?php endif; ?>
                
                <?php if (isset($debug_available_letters) && !empty($debug_available_letters)): ?>
                    <details style="margin-top: 10px;">
                        <summary style="cursor: pointer; color: #1976d2;">Show Debug Available Letters Query Results</summary>
                        <ul style="margin: 10px 0; padding-left: 20px;">
                            <?php foreach ($debug_available_letters as $debug_letter): ?>
                                <li>Letter ID: <?= $debug_letter['letter_id'] ?>, Subject: <?= htmlspecialchars($debug_letter['subject']) ?>, Status: <?= $debug_letter['status'] ?>, Source: <?= $debug_letter['source'] ?>, From User: <?= $debug_letter['from_user'] ?>, To User: <?= $debug_letter['to_user'] ?>, Action: <?= $debug_letter['action'] ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </details>
                <?php endif; ?>
            </div>
            
            <form method="post" action="my_letters.php" class="assignment-form">
                <input type="hidden" name="assign_action" value="assign_letter" />
                
                <div class="form-section">
                    <h4>Letter Selection</h4>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="assign_letter_id">Select Letter ID: <span class="required">*</span></label>
                            <select id="assign_letter_id" name="assign_letter_id" required>
                                <option value="">-- Select Letter --</option>
                                <?php if (empty($available_letters)): ?>
                                    <option value="" disabled>No letters available for assignment</option>
                                <?php else: ?>
                                    <?php foreach ($available_letters as $letter): ?>
                                        <option value="<?= $letter['letter_id'] ?>" 
                                                data-subject="<?= htmlspecialchars($letter['subject']) ?>">
                                            Letter ID: <?= $letter['letter_id'] ?> (Status: <?= htmlspecialchars($letter['status']) ?>)
                                        </option>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </select>
                            <?php if (empty($available_letters)): ?>
                                <p style="color: #666; font-size: 0.9em; margin-top: 5px;">No letters with 'Pending' status found in the database. Create letters with 'Pending' status first.</p>
                            <?php endif; ?>
                        </div>
                            <div class="form-group">
                                <label for="assign_subject">Subject:</label>
                                <input type="text" id="assign_subject" name="assign_subject" 
                                       placeholder="Subject will auto-fill when you select a letter" readonly />
                            </div>
                        </div>
                    </div>

                    <div class="form-section">
                        <h4>Assignment Details</h4>
                        <div class="form-row">
                            <div class="form-group">
                                <label for="assign_to">Assign to User: <span class="required">*</span></label>
                                <select id="assign_to" name="assign_to" required>
                                    <option value="">-- Select User --</option>
                                    <?php foreach ($assignableUsers as $u): ?>
                                        <option value="<?= $u['user_id'] ?>">
                                            <?= htmlspecialchars($u['full_name']) ?> (<?= htmlspecialchars($u['role']) ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-group">
                                <label for="assign_status">Update Status: <span class="required">*</span></label>
                                <select id="assign_status" name="assign_status" required>
                                    <option value="Assigned">Assigned</option>
                                    <option value="Pending">Pending</option>
                                    <option value="Completed">Completed</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <div class="form-section">
                        <h4>Additional Information</h4>
                        <div class="form-group">
                            <label for="assign_note">Note / Instructions (optional):</label>
                            <textarea id="assign_note" name="assign_note" 
                                      placeholder="Add any additional instructions or notes for the assigned user..."></textarea>
                        </div>
                    </div>

                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary">
                            <span>✓</span> Assign Letter
                        </button>
                        <button type="reset" class="btn btn-reset">
                            <span>↻</span> Reset Form
                        </button>
                    </div>
                </form>
        </div>
    </div>

    <!-- Letters Created Tab (Pion only) -->
    <?php if ($user_role === 'Pion'): ?>
    <div id="created-tab" class="tab-content">
        <div class="letters-section">
            <h3>📝 Letters I Created</h3>
            <p>Letters that you have submitted to the system.</p>
            
            <?php if (empty($letters_created)): ?>
            <div class="no-letters">
                    <h3>No letters created yet</h3>
                <p>You haven't submitted any letters yet.</p>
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
                                    <button onclick="showLetterDetails(<?= $letter['letter_id'] ?>)" class="btn btn-small">View Details</button>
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

    <!-- Letters Assigned Tab -->
    <div id="assigned-tab" class="tab-content">
        <div class="letters-section">
            <h3>📬 Letters Assigned to Me</h3>
            <p>Letters that have been assigned to you for processing.</p>

            <?php if (empty($letters_assigned)): ?>
            <div class="no-letters">
                <h3>No letters assigned to you</h3>
                    <p>No letters have been assigned to you yet.</p>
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
                            <th>Assigned By</th>
                            <th>Assigned Date</th>
                            <th>Note</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                            <?php foreach ($letters_assigned as $letter): ?>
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
                            <td><?= htmlspecialchars($letter['assigned_by_name'] ?? 'Unknown') ?></td>
                            <td><?= $letter['assigned_date'] ? date('Y-m-d H:i', strtotime($letter['assigned_date']->format('Y-m-d H:i:s'))) : 'N/A' ?></td>
                            <td><?= htmlspecialchars($letter['note'] ?? 'N/A') ?></td>
                            <td>
                                <div class="action-buttons">
                                    <button onclick="showLetterDetails(<?= $letter['letter_id'] ?>)" class="btn btn-small">View Details</button>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
        </div>
    </div>

    <!-- Notifications Tab -->
    <div id="notifications-tab" class="tab-content">
        <div class="notifications-section">
            <h3>🔔 Notifications</h3>
            <p>Recent letter assignments and updates.</p>
            
            <?php if (empty($notifications)): ?>
                <div class="no-letters">
                    <h3>No notifications</h3>
                    <p>You have no recent notifications.</p>
                </div>
            <?php else: ?>
                <div class="notifications-list">
                    <?php foreach ($notifications as $notification): ?>
                    <div class="notification-item">
                        <div class="notification-header">
                            <h4>Letter #<?= htmlspecialchars($notification['letter_id']) ?> - <?= htmlspecialchars($notification['subject']) ?></h4>
                            <span class="notification-time"><?= $notification['timestamp'] ? date('Y-m-d H:i', strtotime($notification['timestamp']->format('Y-m-d H:i:s'))) : 'N/A' ?></span>
                        </div>
                        <div class="notification-content">
                            <p><strong>From:</strong> <?= htmlspecialchars($notification['assigned_by_name'] ?? 'Unknown') ?></p>
                            <p><strong>Status:</strong> 
                                <span class="status-badge status-<?= strtolower(str_replace(' ', '-', $notification['status'])) ?>">
                                    <?= htmlspecialchars($notification['status']) ?>
                                </span>
                            </p>
                            <?php if (!empty($notification['note'])): ?>
                                <p><strong>Note:</strong> <?= htmlspecialchars($notification['note']) ?></p>
                            <?php endif; ?>
                        </div>
                        <div class="notification-actions">
                            <button onclick="showLetterDetails(<?= $notification['letter_id'] ?>)" class="btn btn-small">View Details</button>
                            <?php if ($user_role === 'Pion'): ?>
                                <a href="update_notification.php?letter_id=<?= $notification['letter_id'] ?>" class="btn btn-small btn-update">Update</a>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
    <?php endif; ?>
        </div>
    </div>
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
    event.target.classList.add('active');
}

function showLetterDetails(letterId) {
    fetch('get_letter_details.php?letter_id=' + letterId)
        .then(response => response.json())
        .then(data => {
            document.getElementById('letterDetails').innerHTML = data.html;
            document.getElementById('letterModal').style.display = 'flex';
        })
        .catch(error => {
            console.error('Error:', error);
            alert('Error loading letter details');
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

// Auto-fill subject when selecting a letter in the assignment box
const assignLetterSelect = document.getElementById('assign_letter_id');
const assignSubjectInput = document.getElementById('assign_subject');
if (assignLetterSelect && assignSubjectInput) {
    assignLetterSelect.addEventListener('change', function() {
        const selected = this.options[this.selectedIndex];
        const subject = selected ? selected.getAttribute('data-subject') : '';
        assignSubjectInput.value = subject || '';
    });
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

.notifications-list {
    display: flex;
    flex-direction: column;
    gap: 15px;
}

.notification-item {
    border: 1px solid #e9ecef;
    border-radius: 8px;
    padding: 20px;
    background: #f8f9fa;
    transition: all 0.3s ease;
}

.notification-item:hover {
    background: #e9ecef;
    box-shadow: 0 2px 8px rgba(0,0,0,0.1);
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
}
</style>

<?php include '../includes/footer.php'; ?>