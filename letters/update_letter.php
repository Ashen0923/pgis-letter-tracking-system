<?php
session_start();

// Check if user is logged in and has permission (Secretary or Officer)
if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit;
}

if (!in_array($_SESSION['role'], ['Secretary', 'Officer'])) {
    header("Location: ../dashboard.php?message=" . urlencode("You don't have permission to update letters."));
    exit;
}

include '../db_connection.php';

$error = '';
$success = '';
$letter = null;

// Get letter ID from URL
$letter_id = isset($_GET['letter_id']) ? (int)$_GET['letter_id'] : 0;

if ($letter_id > 0) {
    // Get letter details
    $sql = "SELECT * FROM Letter WHERE letter_id = ?";
    $stmt = sqlsrv_query($conn, $sql, array($letter_id));
    $letter = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC);
    
    if (!$letter) {
        $error = "Letter not found.";
    }
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $letter) {
    $subject = trim($_POST['subject']);
    $sender = trim($_POST['sender']);
    $recipient = trim($_POST['recipient']);
    $received_date = $_POST['received_date'];
    $status = $_POST['status'];
    
    if (empty($subject) || empty($sender) || empty($recipient) || empty($received_date)) {
        $error = "Please fill in all required fields.";
    } else {
        // Update letter
        $sql = "UPDATE Letter SET subject = ?, sender = ?, recipient = ?, received_date = ?, status = ? WHERE letter_id = ?";
        $params = array($subject, $sender, $recipient, $received_date, $status, $letter_id);
        $stmt = sqlsrv_query($conn, $sql, $params);
        
        if ($stmt === false) {
            $error = "Error updating letter: " . print_r(sqlsrv_errors(), true);
        } else {
            // Add tracking history
            $sql_track = "INSERT INTO Tracking_History (letter_id, from_user, to_user, action) VALUES (?, ?, ?, ?)";
            $track_params = array($letter_id, $_SESSION['user_id'], null, "Letter Details Updated");
            sqlsrv_query($conn, $sql_track, $track_params);
            
            $success = "Letter updated successfully!";
            
            // Refresh letter data
            $sql = "SELECT * FROM Letter WHERE letter_id = ?";
            $stmt = sqlsrv_query($conn, $sql, array($letter_id));
            $letter = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC);
        }
    }
}

// Get letters for selection (for Secretaries - all letters, for Officers - only assigned to them)
if ($_SESSION['role'] === 'Secretary') {
    $sql_letters = "SELECT l.letter_id, l.subject, l.sender, l.status 
                   FROM Letter l 
                   ORDER BY l.entered_time DESC";
    $params_letters = array();
} else {
    $sql_letters = "SELECT l.letter_id, l.subject, l.sender, l.status 
                   FROM Letter l
                   INNER JOIN Letter_Assignment la ON l.letter_id = la.letter_id 
                   WHERE la.assigned_to = ? AND la.assigned_date = (
                       SELECT MAX(assigned_date) 
                       FROM Letter_Assignment la2 
                       WHERE la2.letter_id = l.letter_id
                   )
                   ORDER BY l.entered_time DESC";
    $params_letters = array($_SESSION['user_id']);
}

$stmt_letters = sqlsrv_query($conn, $sql_letters, $params_letters);
$letters = array();
if ($stmt_letters !== false) {
    while ($row = sqlsrv_fetch_array($stmt_letters, SQLSRV_FETCH_ASSOC)) {
        $letters[] = $row;
    }
}
?>

<?php include '../includes/header.php'; ?>
<link rel="stylesheet" href="../css/dashboard.css">
<link href="https://fonts.googleapis.com/css2?family=Great+Vibes&family=Roboto:wght@400;700&display=swap" rel="stylesheet">

<div class="update-letter-container">
    <h2>✏️ Update Letter Details</h2>
    <p>Update letter information and correct any errors.</p>
    
    <?php if (!empty($error)): ?>
        <div class="error-message"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>
    
    <?php if (!empty($success)): ?>
        <div class="success-message"><?= htmlspecialchars($success) ?></div>
    <?php endif; ?>

    <div class="letter-selection">
        <h3>Select Letter to Update</h3>
        <form method="GET" action="update_letter.php">
            <div class="form-group">
                <label for="letter_id">Choose Letter:</label>
                <select id="letter_id" name="letter_id" onchange="this.form.submit()">
                    <option value="">-- Select a Letter --</option>
                    <?php foreach ($letters as $l): ?>
                        <option value="<?= $l['letter_id'] ?>" <?= ($letter && $l['letter_id'] == $letter['letter_id']) ? 'selected' : '' ?>>
                            ID: <?= $l['letter_id'] ?> - <?= htmlspecialchars($l['subject']) ?> 
                            (<?= htmlspecialchars($l['sender']) ?>) - Status: <?= htmlspecialchars($l['status']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </form>
    </div>

    <?php if ($letter): ?>
        <div class="update-form-container">
            <h3>Update Letter Details</h3>
            <form method="POST" action="update_letter.php?letter_id=<?= $letter_id ?>">
                <div class="form-row">
                    <div class="form-group">
                        <label for="subject">Subject/Topic:</label>
                        <textarea id="subject" name="subject" required><?= htmlspecialchars($letter['subject']) ?></textarea>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="sender">Sender:</label>
                        <input type="text" id="sender" name="sender" value="<?= htmlspecialchars($letter['sender']) ?>" required>
                    </div>

                    <div class="form-group">
                        <label for="recipient">Recipient:</label>
                        <input type="text" id="recipient" name="recipient" value="<?= htmlspecialchars($letter['recipient']) ?>" required>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="received_date">Received Date:</label>
                        <input type="date" id="received_date" name="received_date" 
                               value="<?= $letter['received_date'] ? date('Y-m-d', strtotime($letter['received_date']->format('Y-m-d'))) : '' ?>" required>
                    </div>

                    <div class="form-group">
                        <label for="status">Status:</label>
                        <select id="status" name="status" required>
                            <option value="Pending" <?= $letter['status'] === 'Pending' ? 'selected' : '' ?>>Pending</option>
                            <option value="Assigned" <?= $letter['status'] === 'Assigned' ? 'selected' : '' ?>>Assigned</option>
                            <option value="In Progress" <?= $letter['status'] === 'In Progress' ? 'selected' : '' ?>>In Progress</option>
                            <option value="Replied" <?= $letter['status'] === 'Replied' ? 'selected' : '' ?>>Replied</option>
                            <option value="Completed" <?= $letter['status'] === 'Completed' ? 'selected' : '' ?>>Completed</option>
                            <option value="Forwarded" <?= $letter['status'] === 'Forwarded' ? 'selected' : '' ?>>Forwarded</option>
                            <option value="Archived" <?= $letter['status'] === 'Archived' ? 'selected' : '' ?>>Archived</option>
                        </select>
                    </div>
                </div>

                <div class="form-group">
                    <label>Letter Information (Read Only):</label>
                    <div class="read-only-info">
                        <p><strong>Letter ID:</strong> <?= htmlspecialchars($letter['letter_id']) ?></p>
                        <p><strong>Entered Time:</strong> <?= $letter['entered_time'] ? date('Y-m-d H:i:s', strtotime($letter['entered_time']->format('Y-m-d H:i:s'))) : 'N/A' ?></p>
                    </div>
                </div>

                <div class="form-group">
                    <button type="submit" class="btn btn-primary">Update Letter</button>
                    <a href="../dashboard.php" class="btn btn-secondary">Cancel</a>
                </div>
            </form>
        </div>
    <?php else: ?>
        <div class="no-letter-selected">
            <p>Please select a letter from the dropdown above to update its details.</p>
        </div>
    <?php endif; ?>
</div>

<style>
.update-letter-container { max-width: 1000px; margin: 20px auto; padding: 20px; }
.letter-selection { background: white; padding: 30px; border-radius: 10px; box-shadow: 0 4px 6px rgba(0,0,0,0.1); margin-bottom: 30px; }
.letter-selection h3 { margin-top: 0; color: #333; border-bottom: 2px solid #007bff; padding-bottom: 10px; }
.update-form-container { background: white; padding: 30px; border-radius: 10px; box-shadow: 0 4px 6px rgba(0,0,0,0.1); }
.update-form-container h3 { margin-top: 0; color: #333; border-bottom: 2px solid #28a745; padding-bottom: 10px; }
.form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 20px; }
.form-group { margin-bottom: 20px; }
.form-group label { display: block; margin-bottom: 5px; font-weight: 500; color: #333; }
.form-group input, .form-group select, .form-group textarea { width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 4px; font-size: 14px; box-sizing: border-box; }
.form-group textarea { height: 100px; resize: vertical; }
.read-only-info { background: #f8f9fa; padding: 15px; border-radius: 4px; border: 1px solid #e9ecef; }
.read-only-info p { margin: 5px 0; color: #666; }
.btn { padding: 10px 20px; border: none; border-radius: 4px; cursor: pointer; text-decoration: none; display: inline-block; font-size: 14px; margin-right: 10px; }
.btn-primary { background: #28a745; color: white; }
.btn-primary:hover { background: #218838; }
.btn-secondary { background: #6c757d; color: white; }
.btn-secondary:hover { background: #545b62; }
.no-letter-selected { background: white; padding: 40px; border-radius: 10px; box-shadow: 0 4px 6px rgba(0,0,0,0.1); text-align: center; color: #666; }
@media (max-width: 768px) { .form-row { grid-template-columns: 1fr; } }
.error-message { background: #f8d7da; color: #721c24; padding: 15px; border-radius: 4px; margin-bottom: 20px; border: 1px solid #f5c6cb; }
.success-message { background: #d4edda; color: #155724; padding: 15px; border-radius: 4px; margin-bottom: 20px; border: 1px solid #c3e6cb; }
</style>

<?php include '../includes/footer.php'; ?>


