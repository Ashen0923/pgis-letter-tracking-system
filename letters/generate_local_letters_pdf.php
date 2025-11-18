<?php
session_start();

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit;
}

include '../db_connection.php';

$user_id = $_SESSION['user_id'];

// Get filter parameters
$filter_local_letter_id = isset($_GET['filter_local_letter_id']) ? trim($_GET['filter_local_letter_id']) : '';
$filter_local_subject = isset($_GET['filter_local_subject']) ? trim($_GET['filter_local_subject']) : '';
$filter_local_sender = isset($_GET['filter_local_sender']) ? trim($_GET['filter_local_sender']) : '';
$filter_local_assigned_date = isset($_GET['filter_local_assigned_date']) ? trim($_GET['filter_local_assigned_date']) : '';
$filter_local_received_date = isset($_GET['filter_local_received_date']) ? trim($_GET['filter_local_received_date']) : '';

// Get local letters (letters assigned BY the logged user)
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

// Generate PDF HTML
$html = '<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Local Letters Report</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            margin: 0;
            padding: 0;
            color: #333;
            width: 100%;
            box-sizing: border-box;
            display: block;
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
            border-bottom: 2px solid #007bff;
            padding: 0 0 10px 0;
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
        .filters-info {
            background: #f8f9fa;
            padding: 10px 12px;
            border-radius: 3px;
            margin-bottom: 10px;
            margin-right: 0;
            font-size: 11px;
            width: 100%;
            box-sizing: border-box;
        }
        .filters-info strong {
            color: #007bff;
        }
        table {
            width: 100%;
            max-width: 100%;
            border-collapse: collapse;
            margin-top: 10px;
            margin-left: 0;
            margin-right: 0;
            padding: 0;
            border: none;
            border-right: none;
            font-size: 11px;
            table-layout: fixed;
            box-sizing: border-box;
        }
        th {
            background: #007bff;
            color: white;
            padding: 8px 5px;
            text-align: left;
            font-weight: bold;
            white-space: nowrap;
            font-size: 11px;
            border-right: none;
            box-sizing: border-box;
        }
        th:last-child {
            padding-right: 3px;
            border-right: none;
        }
        th:nth-child(1) { width: 5%; } /* Letter ID */
        th:nth-child(2) { width: 18%; } /* Subject */
        th:nth-child(3) { width: 10%; } /* Sender */
        th:nth-child(4) { width: 10%; } /* Recipient */
        th:nth-child(5) { width: 8%; } /* Received Date */
        th:nth-child(6) { width: 12%; } /* Assigned To */
        th:nth-child(7) { width: 10%; } /* Assigned Date */
        th:nth-child(8) { width: 5%; } /* Status */
        td:nth-child(1) { width: 5%; }
        td:nth-child(2) { width: 18%; }
        td:nth-child(3) { width: 10%; }
        td:nth-child(4) { width: 10%; }
        td:nth-child(5) { width: 8%; }
        td:nth-child(6) { width: 12%; }
        td:nth-child(7) { width: 10%; }
        td:nth-child(8) { width: 5%; }
        td {
            padding: 6px 5px;
            border-bottom: 1px solid #ddd;
            border-right: none;
            word-wrap: break-word;
            font-size: 11px;
            overflow: hidden;
            text-overflow: ellipsis;
            box-sizing: border-box;
        }
        td:last-child {
            padding-right: 3px;
            border-right: none;
        }
        tr:nth-child(even) {
            background: #f8f9fa;
        }
        tr:hover {
            background: #e9ecef;
        }
        .status-badge {
            padding: 4px 8px;
            border-radius: 3px;
            font-size: 10px;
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
        .summary {
            margin-top: 10px;
            padding: 10px 12px;
            background: #e9ecef;
            border-radius: 3px;
            text-align: center;
            font-size: 11px;
        }
        .summary strong {
            color: #007bff;
            font-size: 14px;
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
        <h1>Local Letters Report</h1>
        <p>Generated on: ' . date('Y-m-d H:i:s') . '</p>
        <p>User: ' . htmlspecialchars($_SESSION['full_name'] ?? 'Unknown') . ' (' . htmlspecialchars($_SESSION['role'] ?? 'Unknown') . ')</p>
    </div>';

// Show applied filters
$filters_applied = array();
if (!empty($filter_local_letter_id)) $filters_applied[] = 'Letter ID: ' . htmlspecialchars($filter_local_letter_id);
if (!empty($filter_local_subject)) $filters_applied[] = 'Subject: ' . htmlspecialchars($filter_local_subject);
if (!empty($filter_local_sender)) $filters_applied[] = 'Sender: ' . htmlspecialchars($filter_local_sender);
if (!empty($filter_local_assigned_date)) $filters_applied[] = 'Assigned Date: ' . htmlspecialchars($filter_local_assigned_date);
if (!empty($filter_local_received_date)) $filters_applied[] = 'Received Date: ' . htmlspecialchars($filter_local_received_date);

if (!empty($filters_applied)) {
    $html .= '<div class="filters-info">
        <strong>Applied Filters:</strong> ' . implode(' | ', $filters_applied) . '
    </div>';
}

$html .= '
    <div class="summary">
        <strong>Total Letters: ' . count($local_letters) . '</strong>
    </div>
    
    <table>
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
            </tr>
        </thead>
        <tbody>';

if (empty($local_letters)) {
    $html .= '<tr><td colspan="8" style="text-align: center; padding: 30px; color: #666;">No letters found matching the criteria.</td></tr>';
} else {
    foreach ($local_letters as $letter) {
        $html .= '<tr>
            <td>' . htmlspecialchars($letter['letter_id']) . '</td>
            <td>' . htmlspecialchars($letter['subject']) . '</td>
            <td>' . htmlspecialchars($letter['sender']) . '</td>
            <td>' . htmlspecialchars($letter['recipient']) . '</td>
            <td>' . ($letter['received_date'] ? date('Y-m-  d', strtotime($letter['received_date']->format('Y-m-d'))) : 'N/A') . '</td>
            <td>' . htmlspecialchars($letter['assigned_to_name']) . ' (' . htmlspecialchars($letter['assigned_to_role']) . ')</td>
            <td>' . ($letter['assigned_date'] ? date('Y-m-d H:i', strtotime($letter['assigned_date']->format('Y-m-d H:i:s'))) : 'N/A') . '</td>
            <td><span class="status-badge status-' . strtolower(str_replace(' ', '-', $letter['status'])) . '">' . htmlspecialchars($letter['status']) . '</span></td>
        </tr>';
    }
}

$html .= '
        </tbody>
    </table>
    
    <div class="footer">
        <p>This report was generated by the Letter Tracking System</p>
        <p>For questions or support, please contact the system administrator</p>
    </div>
    </div>
</body>
</html>';

// Output HTML for PDF generation
header('Content-Type: text/html; charset=UTF-8');
echo $html;
?>

