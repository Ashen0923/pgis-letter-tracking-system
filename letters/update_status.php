<?php
session_start();

// Check if user is logged in and has permission (Officer or Secretary)
if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit;
}

if (!in_array($_SESSION['role'], ['Secretary', 'Officer', 'Pion'])) {
    header("Location: ../dashboard.php?message=" . urlencode("You don't have permission to update status."));
    exit;
}

include '../db_connection.php';
require_once '../includes/notification_functions.php';

$error = '';
$success = '';
$letter = null;
$user_id = $_SESSION['user_id'];

// Get letter ID from URL
$letter_id = isset($_GET['letter_id']) ? trim($_GET['letter_id']) : '';

if (!empty($letter_id)) {
    // Get letter details
    $sql = "SELECT l.*, 
            u1.full_name as assigned_to_name,
            u2.full_name as assigned_by_name,
            la.assigned_date
            FROM Letter l
            LEFT JOIN Letter_Assignment la ON l.letter_id = la.letter_id 
                AND la.assigned_date = (
                    SELECT MAX(assigned_date) 
                    FROM Letter_Assignment la2 
                    WHERE la2.letter_id = l.letter_id
                )
            LEFT JOIN Users u1 ON la.assigned_to = u1.user_id
            LEFT JOIN Users u2 ON la.assigned_by = u2.user_id
            WHERE l.letter_id = ?";
    $stmt = sqlsrv_query($conn, $sql, array($letter_id));
    $letter = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC);
    
    if (!$letter) {
        $error = "Letter not found.";
    }
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $letter) {
    $new_status = $_POST['status'];
    $action_note = isset($_POST['action_note']) ? trim($_POST['action_note']) : '';
    $forward_to = isset($_POST['forward_to']) ? (int)$_POST['forward_to'] : 0;
    
    if (empty($new_status)) {
        $error = "Please select a status.";
    } else {
        // Update letter status
        $sql_update = "UPDATE Letter SET status = ? WHERE letter_id = ?";
        $params_update = array($new_status, $letter_id);
        $stmt_update = sqlsrv_query($conn, $sql_update, $params_update);
        
        if ($stmt_update === false) {
            $error = "Error updating status: " . print_r(sqlsrv_errors(), true);
        } else {
            $old_status = $letter['status'];
            
            // If forwarding to another user
            if ($new_status === 'Forwarded' && $forward_to > 0) {
                // Create new assignment
                $sql_assign = "INSERT INTO Letter_Assignment (letter_id, assigned_by, assigned_to, note) VALUES (?, ?, ?, ?)";
                $params_assign = array($letter_id, $user_id, $forward_to, $action_note);
                sqlsrv_query($conn, $sql_assign, $params_assign);
                
                // Add tracking history
                $sql_track = "INSERT INTO Tracking_History (letter_id, from_user, to_user, action) VALUES (?, ?, ?, ?)";
                $track_params = array($letter_id, $user_id, $forward_to, 'Forwarded');
                sqlsrv_query($conn, $sql_track, $track_params);
                
                // Create notification for forwarded user
                notify_letter_assigned($conn, $letter_id, $user_id, $forward_to, $action_note);
                
                // Notify current assignee about status change
                if (!empty($letter['assigned_to_name'])) {
                    // Get assigned_to user_id
                    $assigned_to_sql = "SELECT assigned_to FROM Letter_Assignment WHERE letter_id = ? AND assigned_date = (SELECT MAX(assigned_date) FROM Letter_Assignment WHERE letter_id = ?)";
                    $assigned_to_stmt = sqlsrv_query($conn, $assigned_to_sql, array($letter_id, $letter_id));
                    if ($assigned_to_stmt !== false) {
                        $assigned_to_row = sqlsrv_fetch_array($assigned_to_stmt, SQLSRV_FETCH_ASSOC);
                        if ($assigned_to_row && $assigned_to_row['assigned_to'] != $user_id) {
                            notify_status_change($conn, $letter_id, $assigned_to_row['assigned_to'], $old_status, $new_status, $user_id);
                        }
                    }
                }
                
                $success = "Letter status updated and forwarded successfully!";
            } else {
                // Just update tracking history with status change
                $sql_track = "INSERT INTO Tracking_History (letter_id, from_user, to_user, action) VALUES (?, ?, ?, ?)";
                $track_params = array($letter_id, $user_id, null, $new_status);
                sqlsrv_query($conn, $sql_track, $track_params);
                
                // Notify current assignee about status change
                if (!empty($letter['assigned_to_name'])) {
                    // Get assigned_to user_id
                    $assigned_to_sql = "SELECT assigned_to FROM Letter_Assignment WHERE letter_id = ? AND assigned_date = (SELECT MAX(assigned_date) FROM Letter_Assignment WHERE letter_id = ?)";
                    $assigned_to_stmt = sqlsrv_query($conn, $assigned_to_sql, array($letter_id, $letter_id));
                    if ($assigned_to_stmt !== false) {
                        $assigned_to_row = sqlsrv_fetch_array($assigned_to_stmt, SQLSRV_FETCH_ASSOC);
                        if ($assigned_to_row && $assigned_to_row['assigned_to'] != $user_id) {
                            notify_status_change($conn, $letter_id, $assigned_to_row['assigned_to'], $old_status, $new_status, $user_id);
                        }
                    }
                }
                
                // Notify letter creator about status change
                $creator_sql = "SELECT from_user FROM Tracking_History WHERE letter_id = ? AND action = 'Letter Created'";
                $creator_stmt = sqlsrv_query($conn, $creator_sql, array($letter_id));
                if ($creator_stmt !== false) {
                    $creator_row = sqlsrv_fetch_array($creator_stmt, SQLSRV_FETCH_ASSOC);
                    if ($creator_row && $creator_row['from_user'] != $user_id) {
                        notify_status_change($conn, $letter_id, $creator_row['from_user'], $old_status, $new_status, $user_id);
                    }
                }
                
                $success = "Letter status updated successfully!";
            }
            
            // Refresh letter data
            $stmt = sqlsrv_query($conn, $sql, array($letter_id));
            $letter = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC);
        }
    }
}

// Get list of users for forwarding
$users_sql = "SELECT user_id, full_name, role FROM Users WHERE user_id != ? ORDER BY role, full_name";
$users_stmt = sqlsrv_query($conn, $users_sql, array($user_id));
$users = array();
if ($users_stmt !== false) {
    while ($row = sqlsrv_fetch_array($users_stmt, SQLSRV_FETCH_ASSOC)) {
        $users[] = $row;
    }
}
?>

<?php include '../includes/header.php'; ?>
<link rel="stylesheet" href="../css/dashboard.css">
<link href="https://fonts.googleapis.com/css2?family=Great+Vibes&family=Roboto:wght@400;700&display=swap" rel="stylesheet">

<div class="update-status-container">
    <h2>🔄 Update Letter Status</h2>
    <p>Update the status of the letter and track its progress.</p>
    
    <?php if (!empty($error)): ?>
        <div class="error-message"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>
    
    <?php if (!empty($success)): ?>
        <div class="success-message"><?= htmlspecialchars($success) ?></div>
    <?php endif; ?>

    <?php if ($letter): ?>
        <div class="letter-info-box">
            <h3>Letter Information</h3>
            <div class="info-grid">
                <div class="info-item">
                    <strong>Letter ID:</strong>
                    <span><?= htmlspecialchars($letter['letter_id']) ?></span>
                </div>
                <div class="info-item">
                    <strong>Subject:</strong>
                    <span><?= htmlspecialchars($letter['subject']) ?></span>
                </div>
                <div class="info-item">
                    <strong>Sender:</strong>
                    <span><?= htmlspecialchars($letter['sender']) ?></span>
                </div>
                <div class="info-item">
                    <strong>Recipient:</strong>
                    <span><?= htmlspecialchars($letter['recipient']) ?></span>
                </div>
                <div class="info-item">
                    <strong>Received Date:</strong>
                    <span><?= $letter['received_date'] ? date('Y-m-d', strtotime($letter['received_date']->format('Y-m-d'))) : 'N/A' ?></span>
                </div>
                <div class="info-item">
                    <strong>Current Status:</strong>
                    <span class="status-badge status-<?= strtolower(str_replace(' ', '-', $letter['status'])) ?>">
                        <?= htmlspecialchars($letter['status']) ?>
                    </span>
                </div>
                <div class="info-item">
                    <strong>Currently Assigned To:</strong>
                    <span><?= htmlspecialchars($letter['assigned_to_name'] ?? 'Unassigned') ?></span>
                </div>
                <div class="info-item">
                    <strong>Assigned By:</strong>
                    <span><?= htmlspecialchars($letter['assigned_by_name'] ?? 'N/A') ?></span>
                </div>
            </div>
        </div>

        <div class="update-form-container">
            <h3>Update Status</h3>
            <form method="POST" action="update_status.php?letter_id=<?= $letter_id ?>" id="statusForm">
                <div class="form-group">
                    <label for="status">New Status:</label>
                    <select id="status" name="status" required onchange="toggleForwardSection()">
                        <option value="">-- Select Status --</option>
                        <option value="Pending" <?= $letter['status'] === 'Pending' ? 'selected' : '' ?>>Pending</option>
                        <option value="Assigned" <?= $letter['status'] === 'Assigned' ? 'selected' : '' ?>>Assigned</option>
                        <option value="In Progress" <?= $letter['status'] === 'In Progress' ? 'selected' : '' ?>>In Progress</option>
                        <option value="Replied" <?= $letter['status'] === 'Replied' ? 'selected' : '' ?>>Replied</option>
                        <option value="Completed" <?= $letter['status'] === 'Completed' ? 'selected' : '' ?>>Completed</option>
                        <option value="Forwarded" <?= $letter['status'] === 'Forwarded' ? 'selected' : '' ?>>Forwarded</option>
                        <option value="Archived" <?= $letter['status'] === 'Archived' ? 'selected' : '' ?>>Archived</option>
                    </select>
                </div>

                <div id="forwardSection" style="display: none;">
                    <div class="form-group">
                        <label for="forward_to">Forward To:</label>
                        <select id="forward_to" name="forward_to">
                            <option value="">-- Select User --</option>
                            <?php foreach ($users as $u): ?>
                                <option value="<?= $u['user_id'] ?>"><?= htmlspecialchars($u['full_name']) ?> (<?= htmlspecialchars($u['role']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="form-group">
                    <label for="action_note">Action Note (optional):</label>
                    <textarea id="action_note" name="action_note" placeholder="Add any notes about this status update..."></textarea>
                </div>

                <div class="form-group">
                    <button type="submit" class="btn btn-primary">Update Status</button>
                    <a href="my_letters.php" class="btn btn-secondary">Cancel</a>
                </div>
            </form>
        </div>

        <div class="tracking-history-box">
            <h3>📜 Tracking History</h3>
            <?php
            $history_sql = "SELECT 
                th.action,
                th.timestamp,
                u1.full_name as from_user_name,
                u2.full_name as to_user_name
                FROM Tracking_History th
                LEFT JOIN Users u1 ON th.from_user = u1.user_id
                LEFT JOIN Users u2 ON th.to_user = u2.user_id
                WHERE th.letter_id = ?
                ORDER BY th.timestamp DESC";
            $history_stmt = sqlsrv_query($conn, $history_sql, array($letter_id));
            $history = array();
            if ($history_stmt !== false) {
                while ($row = sqlsrv_fetch_array($history_stmt, SQLSRV_FETCH_ASSOC)) {
                    $history[] = $row;
                }
            }
            ?>
            
            <?php if (empty($history)): ?>
                <p>No tracking history available for this letter.</p>
            <?php else: ?>
                <table class="history-table">
                    <thead>
                        <tr>
                            <th>Action</th>
                            <th>From User</th>
                            <th>To User</th>
                            <th>Timestamp</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($history as $h): ?>
                        <tr>
                            <td>
                                <span class="action-badge"><?= htmlspecialchars($h['action']) ?></span>
                            </td>
                            <td><?= htmlspecialchars($h['from_user_name'] ?? 'System') ?></td>
                            <td><?= htmlspecialchars($h['to_user_name'] ?? 'N/A') ?></td>
                            <td><?= $h['timestamp'] ? date('Y-m-d H:i:s', strtotime($h['timestamp']->format('Y-m-d H:i:s'))) : 'N/A' ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <div class="no-letter-selected">
            <p>Letter not found or you don't have permission to update this letter.</p>
            <a href="my_letters.php" class="btn">Back to My Letters</a>
        </div>
    <?php endif; ?>
</div>

<script>
function toggleForwardSection() {
    const statusSelect = document.getElementById('status');
    const forwardSection = document.getElementById('forwardSection');
    const forwardToSelect = document.getElementById('forward_to');
    
    if (statusSelect.value === 'Forwarded') {
        forwardSection.style.display = 'block';
        forwardToSelect.required = true;
    } else {
        forwardSection.style.display = 'none';
        forwardToSelect.required = false;
        forwardToSelect.value = '';
    }
}

// Initialize on page load
document.addEventListener('DOMContentLoaded', function() {
    toggleForwardSection();
});
</script>

<style>
.update-status-container { max-width: 1000px; margin: 20px auto; padding: 20px; }
.letter-info-box { background: white; padding: 30px; border-radius: 10px; box-shadow: 0 4px 6px rgba(0,0,0,0.1); margin-bottom: 30px; }
.letter-info-box h3 { margin-top: 0; color: #333; border-bottom: 2px solid #007bff; padding-bottom: 10px; }
.info-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 15px; margin-top: 20px; }
.info-item { padding: 10px; background: #f8f9fa; border-radius: 4px; }
.info-item strong { display: block; color: #666; font-size: 0.9em; margin-bottom: 5px; }
.info-item span { color: #333; font-weight: 500; }
.update-form-container { background: white; padding: 30px; border-radius: 10px; box-shadow: 0 4px 6px rgba(0,0,0,0.1); margin-bottom: 30px; }
.update-form-container h3 { margin-top: 0; color: #333; border-bottom: 2px solid #28a745; padding-bottom: 10px; }
.tracking-history-box { background: white; padding: 30px; border-radius: 10px; box-shadow: 0 4px 6px rgba(0,0,0,0.1); }
.tracking-history-box h3 { margin-top: 0; color: #333; border-bottom: 2px solid #17a2b8; padding-bottom: 10px; }
.form-group { margin-bottom: 20px; }
.form-group label { display: block; margin-bottom: 5px; font-weight: 500; color: #333; }
.form-group input, .form-group select, .form-group textarea { width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 4px; font-size: 14px; box-sizing: border-box; }
.form-group textarea { height: 100px; resize: vertical; }
.history-table { width: 100%; border-collapse: collapse; margin-top: 20px; }
.history-table th, .history-table td { padding: 12px; text-align: left; border-bottom: 1px solid #eee; }
.history-table th { background: #f8f9fa; font-weight: 600; }
.action-badge { padding: 4px 8px; border-radius: 4px; font-size: 0.85em; font-weight: 500; background: #e7f3ff; color: #004085; }
.status-badge { padding: 4px 8px; border-radius: 4px; font-size: 0.85em; font-weight: 500; }
.status-pending { background: #fff3cd; color: #856404; }
.status-assigned { background: #d1ecf1; color: #0c5460; }
.status-in-progress { background: #d4edda; color: #155724; }
.status-replied { background: #cce5ff; color: #004085; }
.status-completed { background: #d1ecf1; color: #0c5460; }
.status-forwarded { background: #e2e3e5; color: #383d41; }
.status-archived { background: #f8d7da; color: #721c24; }
.btn { padding: 10px 20px; border: none; border-radius: 4px; cursor: pointer; text-decoration: none; display: inline-block; font-size: 14px; margin-right: 10px; }
.btn-primary { background: #28a745; color: white; }
.btn-primary:hover { background: #218838; }
.btn-secondary { background: #6c757d; color: white; }
.btn-secondary:hover { background: #545b62; }
.no-letter-selected { background: white; padding: 40px; border-radius: 10px; box-shadow: 0 4px 6px rgba(0,0,0,0.1); text-align: center; color: #666; }
.error-message { background: #f8d7da; color: #721c24; padding: 15px; border-radius: 4px; margin-bottom: 20px; border: 1px solid #f5c6cb; }
.success-message { background: #d4edda; color: #155724; padding: 15px; border-radius: 4px; margin-bottom: 20px; border: 1px solid #c3e6cb; }
@media (max-width: 768px) { .info-grid { grid-template-columns: 1fr; } }
</style>

<?php include '../includes/footer.php'; ?>