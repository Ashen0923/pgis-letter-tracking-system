<?php
session_start();

// Check if user is logged in and is a Secretary
if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit;
}

if ($_SESSION['role'] !== 'Secretary') {
    header("Location: ../dashboard.php?message=" . urlencode("Only Secretaries can assign letters."));
    exit;
}

include '../db_connection.php';
require_once '../includes/notification_functions.php';

$error = '';
$success = '';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $letter_id = trim($_POST['letter_id']);
    $assigned_to = (int)$_POST['assigned_to'];
    $note = trim($_POST['note']);
    
    if (empty($letter_id) || empty($assigned_to)) {
        $error = "Please select both letter and assignee.";
    } else {
        // Insert assignment
        $sql = "INSERT INTO Letter_Assignment (letter_id, assigned_by, assigned_to, note) VALUES (?, ?, ?, ?)";
        $params = array($letter_id, $_SESSION['user_id'], $assigned_to, $note);
        $stmt = sqlsrv_query($conn, $sql, $params);
        
        if ($stmt === false) {
            $error = "Error assigning letter: " . print_r(sqlsrv_errors(), true);
        } else {
            // Update letter status
            $sql_update = "UPDATE Letter SET status = 'Assigned' WHERE letter_id = ?";
            sqlsrv_query($conn, $sql_update, array($letter_id));
            
            // Add tracking history
            $sql_track = "INSERT INTO Tracking_History (letter_id, from_user, to_user, action) VALUES (?, ?, ?, ?)";
            $track_params = array($letter_id, $_SESSION['user_id'], $assigned_to, "Assigned");
            sqlsrv_query($conn, $sql_track, $track_params);
            
            // Create notification for assigned user
            notify_letter_assigned($conn, $letter_id, $_SESSION['user_id'], $assigned_to, $note);
            
            $success = "Letter assigned successfully!";
        }
    }
}

// Get unassigned letters - prioritize Pending letters, then show Assigned letters that can be reassigned
$sql_unassigned = "SELECT l.*, 
    (SELECT COUNT(*) FROM Letter_Assignment la WHERE la.letter_id = l.letter_id) as assignment_count
FROM Letter l 
WHERE l.status = 'Pending' OR l.status = 'Assigned'
ORDER BY 
    CASE WHEN l.status = 'Pending' THEN 0 ELSE 1 END,
    l.entered_time DESC";

$stmt_unassigned = sqlsrv_query($conn, $sql_unassigned);
$unassigned_letters = array();
if ($stmt_unassigned !== false) {
    while ($row = sqlsrv_fetch_array($stmt_unassigned, SQLSRV_FETCH_ASSOC)) {
        $unassigned_letters[] = $row;
    }
} else {
    // Debug: Log query errors
    error_log("Unassigned letters query failed: " . print_r(sqlsrv_errors(), true));
}

// Debug: Log the number of unassigned letters found
error_log("Found " . count($unassigned_letters) . " unassigned letters for assignment dropdown");

// Get Officers for assignment
$sql_officers = "SELECT user_id, full_name, email FROM Users WHERE role = 'Officer' ORDER BY full_name";
$stmt_officers = sqlsrv_query($conn, $sql_officers);
$officers = array();
if ($stmt_officers !== false) {
    while ($row = sqlsrv_fetch_array($stmt_officers, SQLSRV_FETCH_ASSOC)) {
        $officers[] = $row;
    }
}

// Get recently assigned letters
$sql_recent = "SELECT 
    l.letter_id,
    l.subject,
    l.status,
    u1.full_name as assigned_to_name,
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
LEFT JOIN Users u1 ON la.assigned_to = u1.user_id
LEFT JOIN Users u2 ON la.assigned_by = u2.user_id
WHERE la.assigned_by = ?
ORDER BY la.assigned_date DESC";

$stmt_recent = sqlsrv_query($conn, $sql_recent, array($_SESSION['user_id']));
$recent_assignments = array();
if ($stmt_recent !== false) {
    while ($row = sqlsrv_fetch_array($stmt_recent, SQLSRV_FETCH_ASSOC)) {
        $recent_assignments[] = $row;
    }
}
?>

<?php include '../includes/header.php'; ?>
<link rel="stylesheet" href="../css/dashboard.css">
<link href="https://fonts.googleapis.com/css2?family=Great+Vibes&family=Roboto:wght@400;700&display=swap" rel="stylesheet">

<div class="assign-letter-container">
    <h2>📝 Assign Letters</h2>
    <p>Assign letters to Officers for processing.</p>
    
    <?php if (!empty($error)): ?>
        <div class="error-message"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>
    
    <?php if (!empty($success)): ?>
        <div class="success-message"><?= htmlspecialchars($success) ?></div>
    <?php endif; ?>

    <div class="assign-form-container">
        <h3>Assign New Letter</h3>
        <p><a href="assign_letter.php" class="btn btn-secondary">🔄 Refresh Letter List</a></p>
        <form method="POST" action="assign_letter.php">
            <div class="form-group">
                <label for="letter_id">Select Letter:</label>
                <select id="letter_id" name="letter_id" required>
                    <option value="">-- Select a Letter --</option>
                    <?php if (empty($unassigned_letters)): ?>
                        <option value="" disabled>No letters available for assignment</option>
                    <?php else: ?>
                        <?php foreach ($unassigned_letters as $letter): ?>
                            <option value="<?= $letter['letter_id'] ?>">
                                ID: <?= $letter['letter_id'] ?> - <?= htmlspecialchars($letter['subject']) ?> 
                                (<?= htmlspecialchars($letter['sender']) ?> → <?= htmlspecialchars($letter['recipient']) ?>)
                            </option>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </select>
                <?php if (empty($unassigned_letters)): ?>
                    <small style="color: #666;">No letters with 'Pending' or 'Assigned' status found. 
                    <br>• Check if letters have been created with 'Pending' status
                    <br>• Try refreshing the page or creating a new letter first</small>
                <?php else: ?>
                    <small style="color: #666;">Found <?= count($unassigned_letters) ?> letter(s) available for assignment</small>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label for="assigned_to">Assign to Officer:</label>
                <select id="assigned_to" name="assigned_to" required>
                    <option value="">-- Select Officer --</option>
                    <?php foreach ($officers as $officer): ?>
                        <option value="<?= $officer['user_id'] ?>">
                            <?= htmlspecialchars($officer['full_name']) ?> (<?= htmlspecialchars($officer['email']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="note">Assignment Note (Optional):</label>
                <textarea id="note" name="note" placeholder="Add any specific instructions or notes for this assignment..."></textarea>
            </div>

            <div class="form-group">
                <button type="submit" class="btn btn-primary">Assign Letter</button>
                <a href="../dashboard.php" class="btn btn-secondary">Cancel</a>
            </div>
        </form>
    </div>

    <div class="assignments-summary">
        <div class="summary-stats">
            <div class="stat-card">
                <h3><?= count($unassigned_letters) ?></h3>
                <p>Unassigned Letters</p>
            </div>
            <div class="stat-card">
                <h3><?= count($officers) ?></h3>
                <p>Available Officers</p>
            </div>
            <div class="stat-card">
                <h3><?= count($recent_assignments) ?></h3>
                <p>Your Assignments</p>
            </div>
        </div>
    </div>

    <?php if (!empty($recent_assignments)): ?>
        <div class="recent-assignments">
            <h3>Recent Assignments by You</h3>
            <div class="assignments-table-container">
                <table class="assignments-table">
                    <thead>
                        <tr>
                            <th>Letter ID</th>
                            <th>Subject</th>
                            <th>Assigned To</th>
                            <th>Status</th>
                            <th>Assigned Date</th>
                            <th>Note</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recent_assignments as $assignment): ?>
                        <tr>
                            <td><?= htmlspecialchars($assignment['letter_id']) ?></td>
                            <td><?= htmlspecialchars($assignment['subject']) ?></td>
                            <td><?= htmlspecialchars($assignment['assigned_to_name']) ?></td>
                            <td>
                                <span class="status-badge status-<?= strtolower(str_replace(' ', '-', $assignment['status'])) ?>">
                                    <?= htmlspecialchars($assignment['status']) ?>
                                </span>
                            </td>
                            <td><?= $assignment['assigned_date'] ? date('Y-m-d H:i', strtotime($assignment['assigned_date']->format('Y-m-d H:i:s'))) : 'N/A' ?></td>
                            <td><?= htmlspecialchars($assignment['note'] ?? 'None') ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>
</div>

<style>
.assign-letter-container { max-width: 1200px; margin: 20px auto; padding: 20px; }
.assign-form-container { background: white; padding: 30px; border-radius: 10px; box-shadow: 0 4px 6px rgba(0,0,0,0.1); margin-bottom: 30px; }
.assign-form-container h3 { margin-top: 0; color: #333; border-bottom: 2px solid #007bff; padding-bottom: 10px; }
.form-group { margin-bottom: 20px; }
.form-group label { display: block; margin-bottom: 5px; font-weight: 500; color: #333; }
.form-group select, .form-group textarea { width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 4px; font-size: 14px; box-sizing: border-box; }
.form-group textarea { height: 80px; resize: vertical; }
.btn { padding: 10px 20px; border: none; border-radius: 4px; cursor: pointer; text-decoration: none; display: inline-block; font-size: 14px; margin-right: 10px; }
.btn-primary { background: #007bff; color: white; }
.btn-primary:hover { background: #0056b3; }
.btn-secondary { background: #6c757d; color: white; }
.btn-secondary:hover { background: #545b62; }
.summary-stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 20px; margin-bottom: 30px; }
.stat-card { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 20px; border-radius: 10px; text-align: center; }
.stat-card h3 { font-size: 2em; margin: 0; }
.recent-assignments { background: white; padding: 30px; border-radius: 10px; box-shadow: 0 4px 6px rgba(0,0,0,0.1); }
.assignments-table-container { overflow-x: auto; }
.assignments-table { width: 100%; border-collapse: collapse; margin-top: 20px; }
.assignments-table th, .assignments-table td { padding: 12px; text-align: left; border-bottom: 1px solid #eee; }
.assignments-table th { background: #f8f9fa; font-weight: 600; }
.assignments-table tr:hover { background: #f8f9fa; }
.status-badge { padding: 4px 8px; border-radius: 4px; font-size: .8em; font-weight: 500; }
.status-pending { background: #fff3cd; color: #856404; }
.status-assigned { background: #d1ecf1; color: #0c5460; }
.status-in-progress { background: #d4edda; color: #155724; }
.status-replied { background: #cce5ff; color: #004085; }
.status-completed { background: #d1ecf1; color: #0c5460; }
.status-forwarded { background: #e2e3e5; color: #383d41; }
.status-archived { background: #f8d7da; color: #721c24; }
.error-message { background: #f8d7da; color: #721c24; padding: 15px; border-radius: 4px; margin-bottom: 20px; border: 1px solid #f5c6cb; }
.success-message { background: #d4edda; color: #155724; padding: 15px; border-radius: 4px; margin-bottom: 20px; border: 1px solid #c3e6cb; }
</style>

<?php include '../includes/footer.php'; ?>

