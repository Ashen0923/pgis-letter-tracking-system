<?php
session_start();

// Set JSON header early
header('Content-Type: application/json');

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

include '../db_connection.php';

if (!isset($_GET['letter_id'])) {
    http_response_code(400);
    echo json_encode(['error' => 'Letter ID required']);
    exit;
}

$letter_id = trim($_GET['letter_id']);

// Get letter details
$sql = "SELECT 
    l.letter_id,
    l.subject,
    l.sender,
    l.recipient,
    l.received_date,
    l.entered_time,
    l.status,
    u1.full_name as assigned_to_name,
    u2.full_name as assigned_by_name,
    la.assigned_date,
    la.note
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

if ($stmt === false) {
    http_response_code(500);
    $errors = sqlsrv_errors();
    $error_msg = 'Database error occurred';
    if ($errors) {
        $error_msg = 'Database error: ' . $errors[0]['message'];
    }
    echo json_encode(['error' => $error_msg]);
    exit;
}

$letter = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC);

if (!$letter) {
    http_response_code(404);
    echo json_encode(['error' => 'Letter not found']);
    exit;
}

// Get tracking history
$sql_history = "SELECT 
    th.action,
    th.timestamp,
    u1.full_name as from_user_name,
    u2.full_name as to_user_name
FROM Tracking_History th
LEFT JOIN Users u1 ON th.from_user = u1.user_id
LEFT JOIN Users u2 ON th.to_user = u2.user_id
WHERE th.letter_id = ?
ORDER BY th.timestamp DESC";

$stmt_history = sqlsrv_query($conn, $sql_history, array($letter_id));
$history = array();
if ($stmt_history !== false) {
    while ($row = sqlsrv_fetch_array($stmt_history, SQLSRV_FETCH_ASSOC)) {
        $history[] = $row;
    }
} else {
    // Log error but don't fail - tracking history is optional
    error_log('Error fetching tracking history: ' . print_r(sqlsrv_errors(), true));
}

// Generate HTML
$html = '
<div class="letter-details">
    <div class="letter-info">
        <h4>Letter Information</h4>
        <table class="details-table">
            <tr><td><strong>Letter ID:</strong></td><td>' . htmlspecialchars($letter['letter_id']) . '</td></tr>
            <tr><td><strong>Subject:</strong></td><td>' . htmlspecialchars($letter['subject']) . '</td></tr>
            <tr><td><strong>Sender:</strong></td><td>' . htmlspecialchars($letter['sender']) . '</td></tr>
            <tr><td><strong>Recipient:</strong></td><td>' . htmlspecialchars($letter['recipient']) . '</td></tr>
            <tr><td><strong>Received Date:</strong></td><td>' . ($letter['received_date'] ? date('Y-m-d', strtotime($letter['received_date']->format('Y-m-d'))) : 'N/A') . '</td></tr>
            <tr><td><strong>Entered Time:</strong></td><td>' . ($letter['entered_time'] ? date('Y-m-d H:i:s', strtotime($letter['entered_time']->format('Y-m-d H:i:s'))) : 'N/A') . '</td></tr>
            <tr><td><strong>Status:</strong></td><td><span class="status-badge status-' . strtolower(str_replace(' ', '-', $letter['status'])) . '">' . htmlspecialchars($letter['status']) . '</span></td></tr>
            <tr><td><strong>Current Holder:</strong></td><td>' . htmlspecialchars($letter['assigned_to_name'] ?? 'Unassigned') . '</td></tr>
            <tr><td><strong>Assigned Date:</strong></td><td>' . ($letter['assigned_date'] ? date('Y-m-d H:i', strtotime($letter['assigned_date']->format('Y-m-d H:i:s'))) : 'N/A') . '</td></tr>
            <tr><td><strong>Note:</strong></td><td>' . htmlspecialchars($letter['note'] ?? 'None') . '</td></tr>
        </table>
    </div>
    
    <div class="tracking-history">
        <h4>Tracking History</h4>
        <div class="timeline">';

if (empty($history)) {
    $html .= '<p>No tracking history available.</p>';
} else {
    foreach ($history as $event) {
        $timestamp = $event['timestamp'] ? date('Y-m-d H:i:s', strtotime($event['timestamp']->format('Y-m-d H:i:s'))) : 'Unknown';
        $html .= '
        <div class="timeline-item">
            <div class="timeline-marker"></div>
            <div class="timeline-content">
                <div class="timeline-header">
                    <strong>' . htmlspecialchars($event['action']) . '</strong>
                    <span class="timeline-time">' . $timestamp . '</span>
                </div>
                <div class="timeline-details">';
        
        if ($event['from_user_name']) {
            $html .= '<span>From: ' . htmlspecialchars($event['from_user_name']) . '</span>';
        }
        if ($event['to_user_name']) {
            $html .= ' → To: ' . htmlspecialchars($event['to_user_name']);
        }
        
        $html .= '
                </div>
            </div>
        </div>';
    }
}

$html .= '
        </div>
    </div>
</div>

<style>
.letter-details { display: grid; gap: 30px; }
.details-table { width: 100%; border-collapse: collapse; }
.details-table td { padding: 8px 0; border-bottom: 1px solid #eee; }
.details-table td:first-child { width: 150px; font-weight: 500; }
.timeline { position: relative; padding-left: 30px; }
.timeline-item { position: relative; margin-bottom: 20px; }
.timeline-marker { position: absolute; left: -25px; top: 5px; width: 12px; height: 12px; background: #007bff; border-radius: 50%; border: 3px solid white; box-shadow: 0 0 0 2px #007bff; }
.timeline-content { background: #f8f9fa; padding: 15px; border-radius: 8px; border-left: 3px solid #007bff; }
.timeline-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px; }
.timeline-time { font-size: 0.9em; color: #666; }
.timeline-details { color: #555; font-size: 0.9em; }
</style>';

echo json_encode(['html' => $html]);
?>


