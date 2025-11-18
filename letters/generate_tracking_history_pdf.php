<?php
session_start();

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit;
}

include '../db_connection.php';

if (!isset($_GET['letter_id'])) {
    die("Letter ID required");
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
    die("Error fetching letter details");
}

$letter = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC);

if (!$letter) {
    die("Letter not found");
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
ORDER BY th.timestamp ASC";

$stmt_history = sqlsrv_query($conn, $sql_history, array($letter_id));
$history = array();
if ($stmt_history !== false) {
    while ($row = sqlsrv_fetch_array($stmt_history, SQLSRV_FETCH_ASSOC)) {
        $history[] = $row;
    }
}

// Generate PDF HTML (same layout as View Details modal)
$html = '<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Letter Tracking History - ' . htmlspecialchars($letter['letter_id']) . '</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            margin: 0;
            padding: 0;
            color: #333;
            width: 100%;
            max-width: 100%;
            box-sizing: border-box;
            overflow-x: hidden;
        }
        .content-wrapper {
            padding: 10px 15px;
            margin: 0;
            width: 100%;
            max-width: 100%;
            box-sizing: border-box;
            overflow-x: hidden;
        }
        .header {
            text-align: center;
            margin-bottom: 15px;
            margin-left: 0;
            margin-right: 0;
            padding: 0 0 10px 0;
            border-bottom: 2px solid #007bff;
            width: 100%;
            box-sizing: border-box;
        }
        .header h1 {
            color: #007bff;
            margin: 0;
            font-size: 24px;
        }
        .header p {
            color: #666;
            margin: 3px 0;
            font-size: 12px;
        }
        .letter-details {
            margin-bottom: 15px;
            width: 100%;
            box-sizing: border-box;
        }
        .section-title {
            background: #007bff;
            color: white;
            padding: 10px 12px;
            margin: 10px 0 10px 0;
            border-radius: 3px;
            font-size: 16px;
            font-weight: bold;
            width: 100%;
            box-sizing: border-box;
        }
        .details-table {
            width: 100%;
            max-width: 100%;
            border-collapse: collapse;
            margin-bottom: 15px;
            margin-left: 0;
            margin-right: 0;
            padding: 0;
            border: none;
            border-right: none;
            font-size: 12px;
            table-layout: fixed;
            box-sizing: border-box;
        }
        .details-table td {
            padding: 8px 10px;
            border-bottom: 1px solid #ddd;
            border-right: none;
            vertical-align: top;
            box-sizing: border-box;
            font-size: 12px;
        }
        .details-table td:first-child {
            width: 18%;
            max-width: 18%;
            font-weight: bold;
            background: #f8f9fa;
            padding: 8px 10px;
        }
        .details-table td:last-child {
            width: 82%;
            max-width: 82%;
            padding: 8px 10px;
            border-right: none;
        }
        .details-table th {
            border-right: none;
        }
        .status-badge {
            padding: 5px 10px;
            border-radius: 4px;
            font-size: 11px;
            font-weight: 500;
            display: inline-block;
        }
        .status-pending { background: #fff3cd; color: #856404; }
        .status-assigned { background: #d1ecf1; color: #0c5460; }
        .status-in-progress { background: #d4edda; color: #155724; }
        .status-replied { background: #cce5ff; color: #004085; }
        .status-completed { background: #d1ecf1; color: #0c5460; }
        .status-forwarded { background: #e2e3e5; color: #383d41; }
        .status-archived { background: #f8d7da; color: #721c24; }
        .tracking-history {
            margin-top: 20px;
            margin-left: 0;
            margin-right: 0;
            padding: 0;
            width: 100%;
            max-width: 100%;
            box-sizing: border-box;
            overflow: hidden;
        }
        .timeline {
            position: relative;
            padding-left: 25px;
            padding-right: 0;
            margin-top: 10px;
            margin-left: 0;
            margin-right: 0;
            width: 100%;
            max-width: 100%;
            box-sizing: border-box;
        }
        .timeline-item {
            position: relative;
            margin-bottom: 12px;
            margin-right: 0;
            margin-left: 0;
            page-break-inside: avoid;
            width: 100%;
            max-width: 100%;
            box-sizing: border-box;
        }
        .timeline-marker {
            position: absolute;
            left: -20px;
            top: 6px;
            width: 10px;
            height: 10px;
            background: #007bff;
            border-radius: 50%;
            border: 2px solid white;
            box-shadow: 0 0 0 2px #007bff;
        }
        .timeline-content {
            background: #f8f9fa;
            padding: 10px;
            margin-right: 0;
            border-radius: 5px;
            border-left: 2px solid #007bff;
            width: 100%;
            max-width: 100%;
            box-sizing: border-box;
            overflow: hidden;
            word-wrap: break-word;
            overflow-wrap: break-word;
        }
        .timeline-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 5px;
            width: 100%;
            box-sizing: border-box;
        }
        .timeline-header strong {
            flex: 0 0 auto;
            max-width: 60%;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            color: #007bff;
            font-size: 13px;
        }
        .timeline-time {
            flex: 0 0 auto;
            margin-left: 10px;
            font-size: 11px;
            color: #666;
        }
        .timeline-details {
            color: #555;
            font-size: 11px;
            width: 100%;
            box-sizing: border-box;
            word-wrap: break-word;
            overflow-wrap: break-word;
        }
        .footer {
            margin-top: 40px;
            text-align: center;
            color: #666;
            font-size: 12px;
            border-top: 1px solid #ddd;
            padding-top: 10px;
        }
        @media print {
            body { margin: 0; }
            .header { page-break-after: avoid; }
        }
    </style>
</head>
<body>
    <div class="content-wrapper">
    <div class="header">
        <h1>Letter Tracking History Report</h1>
        <p>Generated on: ' . date('Y-m-d H:i:s') . '</p>
        <p>Letter ID: ' . htmlspecialchars($letter['letter_id']) . '</p>
    </div>
    
    <div class="letter-details">
        <div class="section-title">Letter Information</div>
        <table class="details-table">
            <tr>
                <td>Letter ID:</td>
                <td>' . htmlspecialchars($letter['letter_id']) . '</td>
            </tr>
            <tr>
                <td>Subject:</td>
                <td>' . htmlspecialchars($letter['subject']) . '</td>
            </tr>
            <tr>
                <td>Sender:</td>
                <td>' . htmlspecialchars($letter['sender']) . '</td>
            </tr>
            <tr>
                <td>Recipient:</td>
                <td>' . htmlspecialchars($letter['recipient']) . '</td>
            </tr>
            <tr>
                <td>Received Date:</td>
                <td>' . ($letter['received_date'] ? date('Y-m-d', strtotime($letter['received_date']->format('Y-m-d'))) : 'N/A') . '</td>
            </tr>
            <tr>
                <td>Entered Time:</td>
                <td>' . ($letter['entered_time'] ? date('Y-m-d H:i:s', strtotime($letter['entered_time']->format('Y-m-d H:i:s'))) : 'N/A') . '</td>
            </tr>
            <tr>
                <td>Status:</td>
                <td><span class="status-badge status-' . strtolower(str_replace(' ', '-', $letter['status'])) . '">' . htmlspecialchars($letter['status']) . '</span></td>
            </tr>
            <tr>
                <td>Current Holder:</td>
                <td>' . htmlspecialchars($letter['assigned_to_name'] ?? 'Unassigned') . '</td>
            </tr>
            <tr>
                <td>Assigned Date:</td>
                <td>' . ($letter['assigned_date'] ? date('Y-m-d H:i', strtotime($letter['assigned_date']->format('Y-m-d H:i:s'))) : 'N/A') . '</td>
            </tr>
            <tr>
                <td>Note:</td>
                <td>' . htmlspecialchars($letter['note'] ?? 'None') . '</td>
            </tr>
        </table>
    </div>
    
    <div class="tracking-history">
        <div class="section-title">Tracking History</div>';

if (empty($history)) {
    $html .= '<p style="padding: 20px; background: #f8f9fa; border-radius: 8px; color: #666;">No tracking history available for this letter.</p>';
} else {
    $html .= '<div class="timeline">';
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
    $html .= '</div>';
}

$html .= '
    </div>
    
    <div class="footer">
        <p>This report was generated by the Letter Tracking System</p>
        <p>For questions or support, please contact the system administrator</p>
    </div>
    </div>
</body>
</html>';

// Output HTML for PDF generation (can be printed to PDF using browser print or PDF library)
header('Content-Type: text/html; charset=UTF-8');
echo $html;
?>

