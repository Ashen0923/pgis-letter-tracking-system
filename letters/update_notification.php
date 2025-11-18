<?php
session_start();

// Check if user is logged in and is a Pion
if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit;
}

if ($_SESSION['role'] !== 'Pion') {
    header("Location: ../dashboard.php?message=" . urlencode("Only Pions can update notifications."));
    exit;
}

include '../db_connection.php';

$user_id = $_SESSION['user_id'];
$letter_id = isset($_GET['letter_id']) ? trim($_GET['letter_id']) : '';

$error = '';
$success = '';

// Get letter details
$letter_details = null;
if (!empty($letter_id)) {
    $sql_letter = "SELECT l.letter_id, l.subject, l.sender, l.recipient, l.status 
                   FROM Letter l 
                   WHERE l.letter_id = ?";
    $stmt_letter = sqlsrv_query($conn, $sql_letter, array($letter_id));
    if ($stmt_letter !== false) {
        $letter_details = sqlsrv_fetch_array($stmt_letter, SQLSRV_FETCH_ASSOC);
    }
}

// Get all users for assignment dropdown
$sql_users = "SELECT user_id, full_name, role FROM Users ORDER BY role, full_name";
$stmt_users = sqlsrv_query($conn, $sql_users);
$users = array();
if ($stmt_users !== false) {
    while ($row = sqlsrv_fetch_array($stmt_users, SQLSRV_FETCH_ASSOC)) {
        $users[] = $row;
    }
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $assign_to = isset($_POST['assign_to']) ? (int)$_POST['assign_to'] : 0;
    $status = isset($_POST['status']) ? trim($_POST['status']) : '';
    $note = isset($_POST['note']) ? trim($_POST['note']) : '';
    
    if (empty($assign_to) || empty($status)) {
        $error = "Please select both assignee and status.";
    } else {
        // Insert into Tracking_History table
        $sql_track = "INSERT INTO Tracking_History (letter_id, from_user, to_user, action) VALUES (?, ?, ?, ?)";
        $track_params = array($letter_id, $user_id, $assign_to, $status);
        $track_stmt = sqlsrv_query($conn, $sql_track, $track_params);
        
        if ($track_stmt === false) {
            $error = "Error updating tracking history: " . print_r(sqlsrv_errors(), true);
        } else {
            // Update letter status
            $sql_update = "UPDATE Letter SET status = ? WHERE letter_id = ?";
            sqlsrv_query($conn, $sql_update, array($status, $letter_id));
            
            // If assigning to a user, also create Letter_Assignment record
            if ($assign_to > 0) {
                $sql_assign = "INSERT INTO Letter_Assignment (letter_id, assigned_by, assigned_to, note) VALUES (?, ?, ?, ?)";
                $assign_params = array($letter_id, $user_id, $assign_to, $note);
                sqlsrv_query($conn, $sql_assign, $assign_params);
            }
            
            // Mark the original notification as processed by adding a "Processed" entry
            $sql_processed = "INSERT INTO Tracking_History (letter_id, from_user, to_user, action) VALUES (?, ?, ?, ?)";
            $processed_params = array($letter_id, $user_id, $user_id, "Processed by PION");
            sqlsrv_query($conn, $sql_processed, $processed_params);
            
            $success = "Letter updated successfully!";
            
            // Redirect back to my_letters.php after successful update
            header("Location: my_letters.php?success=" . urlencode("Letter updated successfully!"));
            exit;
        }
    }
}

if (!$letter_details) {
    header("Location: my_letters.php?error=" . urlencode("Letter not found."));
    exit;
}
?>

<?php include '../includes/header.php'; ?>
<link rel="stylesheet" href="../css/dashboard.css">
<link href="https://fonts.googleapis.com/css2?family=Great+Vibes&family=Roboto:wght@400;700&display=swap" rel="stylesheet">

<div class="update-notification-container">
    <h2>📝 Update Letter Assignment</h2>
    <p>Update the assignment and status for this letter.</p>
    
    <?php if (!empty($error)): ?>
        <div class="error-message"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>
    
    <?php if (!empty($success)): ?>
        <div class="success-message"><?= htmlspecialchars($success) ?></div>
    <?php endif; ?>

    <div class="letter-info">
        <h3>Letter Information</h3>
        <div class="info-grid">
            <div class="info-item">
                <label>Letter ID:</label>
                <span><?= htmlspecialchars($letter_details['letter_id']) ?></span>
            </div>
            <div class="info-item">
                <label>Subject:</label>
                <span><?= htmlspecialchars($letter_details['subject']) ?></span>
            </div>
            <div class="info-item">
                <label>Sender:</label>
                <span><?= htmlspecialchars($letter_details['sender']) ?></span>
            </div>
            <div class="info-item">
                <label>Recipient:</label>
                <span><?= htmlspecialchars($letter_details['recipient']) ?></span>
            </div>
            <div class="info-item">
                <label>Current Status:</label>
                <span class="status-badge status-<?= strtolower(str_replace(' ', '-', $letter_details['status'])) ?>">
                    <?= htmlspecialchars($letter_details['status']) ?>
                </span>
            </div>
        </div>
    </div>

    <form method="POST" action="update_notification.php?letter_id=<?= $letter_id ?>" class="update-form">
        <div class="form-section">
            <h3>Update Assignment</h3>
            
            <div class="form-group">
                <label for="assign_to">Assign to User: <span class="required">*</span></label>
                <select id="assign_to" name="assign_to" required>
                    <option value="">-- Select User --</option>
                    <option value="0">No User (Unassigned)</option>
                    <?php foreach ($users as $user): ?>
                        <option value="<?= $user['user_id'] ?>">
                            <?= htmlspecialchars($user['full_name']) ?> (<?= htmlspecialchars($user['role']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="status">Update Status: <span class="required">*</span></label>
                <select id="status" name="status" required>
                    <option value="">-- Select Status --</option>
                    <option value="Pending">Pending</option>
                    <option value="Assigned">Assigned</option>
                    <option value="In Progress">In Progress</option>
                    <option value="Completed">Completed</option>
                    <option value="Forwarded">Forwarded</option>
                </select>
            </div>

            <div class="form-group">
                <label for="note">Note / Instructions (optional):</label>
                <textarea id="note" name="note" placeholder="Add any additional notes or instructions..."></textarea>
            </div>
        </div>

        <div class="form-actions">
            <button type="submit" class="btn btn-primary">
                <span>✓</span> Update Assignment
            </button>
            <button type="reset" class="btn btn-reset">
                <span>↻</span> Reset Form
            </button>
            <a href="my_letters.php" class="btn btn-secondary">
                <span>←</span> Back to My Letters
            </a>
        </div>
    </form>
</div>

<style>
.update-notification-container {
    max-width: 800px;
    margin: 20px auto;
    padding: 20px;
}

.letter-info {
    background: #f8f9fa;
    padding: 20px;
    border-radius: 8px;
    margin-bottom: 30px;
    border-left: 4px solid #007bff;
}

.letter-info h3 {
    margin-top: 0;
    color: #333;
    border-bottom: 2px solid #007bff;
    padding-bottom: 10px;
}

.info-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
    gap: 15px;
    margin-top: 15px;
}

.info-item {
    display: flex;
    flex-direction: column;
}

.info-item label {
    font-weight: 600;
    color: #555;
    margin-bottom: 5px;
}

.info-item span {
    color: #333;
    padding: 5px 0;
}

.update-form {
    background: white;
    padding: 30px;
    border-radius: 12px;
    box-shadow: 0 4px 12px rgba(0,0,0,0.15);
}

.form-section {
    margin-bottom: 30px;
}

.form-section h3 {
    margin-top: 0;
    color: #333;
    border-bottom: 2px solid #28a745;
    padding-bottom: 10px;
}

.form-group {
    margin-bottom: 20px;
}

.form-group label {
    display: block;
    margin-bottom: 8px;
    font-weight: 500;
    color: #333;
}

.form-group label .required {
    color: #dc3545;
    font-weight: bold;
}

.form-group select,
.form-group textarea {
    width: 100%;
    padding: 12px 15px;
    border: 2px solid #ddd;
    border-radius: 6px;
    font-size: 14px;
    box-sizing: border-box;
    transition: all 0.3s ease;
}

.form-group select:focus,
.form-group textarea:focus {
    border-color: #28a745;
    outline: none;
    box-shadow: 0 0 0 3px rgba(40,167,69,0.1);
}

.form-group textarea {
    height: 100px;
    resize: vertical;
    font-family: inherit;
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
    text-decoration: none;
    border: none;
}

.form-actions .btn span {
    font-size: 1.2em;
}

.form-actions .btn-primary {
    background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
    color: white;
}

.form-actions .btn-primary:hover {
    background: linear-gradient(135deg, #20c997 0%, #17a2b8 100%);
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(40,167,69,0.3);
}

.form-actions .btn-reset {
    background: #6c757d;
    color: white;
}

.form-actions .btn-reset:hover {
    background: #5a6268;
    transform: translateY(-2px);
}

.form-actions .btn-secondary {
    background: #007bff;
    color: white;
}

.form-actions .btn-secondary:hover {
    background: #0056b3;
    transform: translateY(-2px);
}

.status-badge {
    padding: 4px 8px;
    border-radius: 4px;
    font-size: 0.8em;
    font-weight: 500;
}

.status-pending { background: #fff3cd; color: #856404; }
.status-assigned { background: #d1ecf1; color: #0c5460; }
.status-in-progress { background: #d4edda; color: #155724; }
.status-completed { background: #d1ecf1; color: #0c5460; }
.status-forwarded { background: #e2e3e5; color: #383d41; }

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
    .info-grid {
        grid-template-columns: 1fr;
    }
    
    .form-actions {
        flex-direction: column;
    }
    
    .form-actions .btn {
        width: 100%;
        justify-content: center;
    }
}
</style>

<?php include '../includes/footer.php'; ?>
