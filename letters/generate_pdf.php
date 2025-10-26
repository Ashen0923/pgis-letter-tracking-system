<?php
session_start();

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit;
}

include '../db_connection.php';

$user_role = $_SESSION['role'];
$date_from = isset($_GET['date_from']) ? $_GET['date_from'] : '';
$date_to = isset($_GET['date_to']) ? $_GET['date_to'] : '';
$status_filter = isset($_GET['status']) ? $_GET['status'] : '';
$assigned_user = isset($_GET['assigned_user']) ? $_GET['assigned_user'] : '';

// Build WHERE clause based on filters
$where_conditions = array();
$params = array();

if (!empty($date_from)) {
    $where_conditions[] = "l.received_date >= ?";
    $params[] = $date_from;
}

if (!empty($date_to)) {
    $where_conditions[] = "l.received_date <= ?";
    $params[] = $date_to;
}

if (!empty($status_filter)) {
    $where_conditions[] = "l.status = ?";
    $params[] = $status_filter;
}

if (!empty($assigned_user)) {
    $where_conditions[] = "la.assigned_to = ?";
    $params[] = $assigned_user;
}

// Role-based filtering
if ($user_role === 'Pion') {
    $where_conditions[] = "l.letter_id IN (SELECT DISTINCT letter_id FROM Tracking_History WHERE from_user = ?)";
    $params[] = $_SESSION['user_id'];
} elseif ($user_role === 'Officer') {
    $where_conditions[] = "l.letter_id IN (
        SELECT DISTINCT la.letter_id 
        FROM Letter_Assignment la 
        WHERE la.assigned_to = ?
    )";
    $params[] = $_SESSION['user_id'];
}

$where_clause = !empty($where_conditions) ? 'WHERE ' . implode(' AND ', $where_conditions) : '';

// Get letters for report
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
$where_clause
ORDER BY l.entered_time DESC";

$stmt = sqlsrv_query($conn, $sql, $params);
$letters = array();
if ($stmt !== false) {
    while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
        $letters[] = $row;
    }
}

// Get statistics
$stats = array();
$stats['total'] = count($letters);
$stats['pending'] = count(array_filter($letters, function($l) { return $l['status'] === 'Pending'; }));
$stats['assigned'] = count(array_filter($letters, function($l) { return $l['status'] === 'Assigned'; }));
$stats['in_progress'] = count(array_filter($letters, function($l) { return $l['status'] === 'In Progress'; }));
$stats['completed'] = count(array_filter($letters, function($l) { return $l['status'] === 'Completed'; }));

// Generate PDF content
$pdf_content = generatePDFContent($letters, $stats, $date_from, $date_to, $status_filter, $assigned_user);

// Set headers for PDF download
header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="letter_report_' . date('Y-m-d_H-i-s') . '.pdf"');
header('Cache-Control: private, max-age=0, must-revalidate');
header('Pragma: public');

// For now, we'll generate an HTML version that can be printed as PDF
// In a production environment, you would use a proper PDF library like TCPDF or FPDF
echo $pdf_content;

function generatePDFContent($letters, $stats, $date_from, $date_to, $status_filter, $assigned_user) {
    $html = '<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Letter Tracking Report</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 20px; }
        .header { text-align: center; margin-bottom: 30px; border-bottom: 2px solid #333; padding-bottom: 20px; }
        .header h1 { color: #333; margin: 0; }
        .header p { color: #666; margin: 5px 0; }
        .stats { display: flex; justify-content: space-around; margin: 20px 0; background: #f5f5f5; padding: 15px; border-radius: 5px; }
        .stat-item { text-align: center; }
        .stat-number { font-size: 24px; font-weight: bold; color: #007bff; }
        .stat-label { font-size: 12px; color: #666; }
        .filters { margin: 20px 0; padding: 15px; background: #e9ecef; border-radius: 5px; }
        .filters h3 { margin: 0 0 10px 0; color: #333; }
        .filters p { margin: 5px 0; color: #666; }
        table { width: 100%; border-collapse: collapse; margin: 20px 0; }
        th, td { border: 1px solid #ddd; padding: 8px; text-align: left; }
        th { background-color: #f2f2f2; font-weight: bold; }
        tr:nth-child(even) { background-color: #f9f9f9; }
        .status-badge { padding: 2px 6px; border-radius: 3px; font-size: 10px; font-weight: bold; }
        .status-pending { background: #fff3cd; color: #856404; }
        .status-assigned { background: #d1ecf1; color: #0c5460; }
        .status-in-progress { background: #d4edda; color: #155724; }
        .status-completed { background: #d1ecf1; color: #0c5460; }
        .footer { margin-top: 30px; text-align: center; color: #666; font-size: 12px; }
        @media print {
            body { margin: 0; }
            .no-print { display: none; }
        }
    </style>
</head>
<body>
    <div class="header">
        <h1>Letter Tracking System Report</h1>
        <p>Generated on: ' . date('Y-m-d H:i:s') . '</p>
        <p>Report Period: ' . ($date_from ? $date_from : 'All time') . ' to ' . ($date_to ? $date_to : 'Present') . '</p>
    </div>
    
    <div class="stats">
        <div class="stat-item">
            <div class="stat-number">' . $stats['total'] . '</div>
            <div class="stat-label">Total Letters</div>
        </div>
        <div class="stat-item">
            <div class="stat-number">' . $stats['pending'] . '</div>
            <div class="stat-label">Pending</div>
        </div>
        <div class="stat-item">
            <div class="stat-number">' . $stats['assigned'] . '</div>
            <div class="stat-label">Assigned</div>
        </div>
        <div class="stat-item">
            <div class="stat-number">' . $stats['in_progress'] . '</div>
            <div class="stat-label">In Progress</div>
        </div>
        <div class="stat-item">
            <div class="stat-number">' . $stats['completed'] . '</div>
            <div class="stat-label">Completed</div>
        </div>
    </div>
    
    <div class="filters">
        <h3>Applied Filters:</h3>';
    
    if ($date_from || $date_to) {
        $html .= '<p><strong>Date Range:</strong> ' . ($date_from ? $date_from : 'Start') . ' to ' . ($date_to ? $date_to : 'End') . '</p>';
    }
    if ($status_filter) {
        $html .= '<p><strong>Status:</strong> ' . htmlspecialchars($status_filter) . '</p>';
    }
    if ($assigned_user) {
        $html .= '<p><strong>Assigned User:</strong> ' . htmlspecialchars($assigned_user) . '</p>';
    }
    
    $html .= '</div>
    
    <table>
        <thead>
            <tr>
                <th>Letter ID</th>
                <th>Subject</th>
                <th>Sender</th>
                <th>Recipient</th>
                <th>Received Date</th>
                <th>Status</th>
                <th>Assigned To</th>
                <th>Assigned By</th>
                <th>Assigned Date</th>
            </tr>
        </thead>
        <tbody>';
    
    foreach ($letters as $letter) {
        $status_class = 'status-' . strtolower(str_replace(' ', '-', $letter['status']));
        $html .= '<tr>
            <td>' . htmlspecialchars($letter['letter_id']) . '</td>
            <td>' . htmlspecialchars($letter['subject']) . '</td>
            <td>' . htmlspecialchars($letter['sender']) . '</td>
            <td>' . htmlspecialchars($letter['recipient']) . '</td>
            <td>' . ($letter['received_date'] ? date('Y-m-d', strtotime($letter['received_date']->format('Y-m-d'))) : 'N/A') . '</td>
            <td><span class="status-badge ' . $status_class . '">' . htmlspecialchars($letter['status']) . '</span></td>
            <td>' . htmlspecialchars($letter['assigned_to_name'] ?? 'Unassigned') . '</td>
            <td>' . htmlspecialchars($letter['assigned_by_name'] ?? 'Unknown') . '</td>
            <td>' . ($letter['assigned_date'] ? date('Y-m-d H:i', strtotime($letter['assigned_date']->format('Y-m-d H:i:s'))) : 'N/A') . '</td>
        </tr>';
    }
    
    $html .= '</tbody>
    </table>
    
    <div class="footer">
        <p>This report was generated by the Letter Tracking System</p>
        <p>For questions or support, please contact the system administrator</p>
    </div>
</body>
</html>';
    
    return $html;
}
?>

