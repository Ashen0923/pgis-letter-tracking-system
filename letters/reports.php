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

// Handle PDF generation for tracking history
if (isset($_GET['action']) && $_GET['action'] === 'generate_tracking_pdf') {
    $letter_id = isset($_GET['letter_id']) ? trim($_GET['letter_id']) : '';
    if (!empty($letter_id)) {
        header("Location: generate_tracking_history_pdf.php?letter_id=" . urlencode($letter_id));
        exit;
    }
}

// Handle monthly count report
$monthly_count_month = isset($_GET['monthly_count_month']) ? trim($_GET['monthly_count_month']) : '';
$monthly_count = null;
if (!empty($monthly_count_month)) {
    $parts = explode('-', $monthly_count_month);
    $year = (int)$parts[0];
    $month = (int)$parts[1];
    
    $sql_monthly = "SELECT COUNT(*) as letter_count 
                    FROM Letter 
                    WHERE YEAR(received_date) = ? AND MONTH(received_date) = ?";
    $stmt_monthly = sqlsrv_query($conn, $sql_monthly, array($year, $month));
    if ($stmt_monthly !== false) {
        $result = sqlsrv_fetch_array($stmt_monthly, SQLSRV_FETCH_ASSOC);
        $monthly_count = $result['letter_count'];
    }
}

// Get filter parameters for letter selection (same as update_letter.php)
$filter_sender = isset($_GET['filter_sender']) ? trim($_GET['filter_sender']) : '';
$filter_received_date = isset($_GET['filter_received_date']) ? trim($_GET['filter_received_date']) : '';
$filter_received_month = isset($_GET['filter_received_month']) ? trim($_GET['filter_received_month']) : '';

// Get letters for selection dropdown (all letters for all users)
$where_conditions = array();
$params_letters = array();

$sql_letters = "SELECT l.letter_id, l.subject, l.sender, l.status, l.received_date
               FROM Letter l";
$has_where = false;

// Add filters
if (!empty($filter_sender)) {
    $where_conditions[] = "l.sender LIKE ?";
    $params_letters[] = '%' . $filter_sender . '%';
}

if (!empty($filter_received_date)) {
    $where_conditions[] = "l.received_date = ?";
    $params_letters[] = $filter_received_date;
}

if (!empty($filter_received_month)) {
    $where_conditions[] = "YEAR(l.received_date) = ? AND MONTH(l.received_date) = ?";
    $parts = explode('-', $filter_received_month);
    $params_letters[] = (int)$parts[0];
    $params_letters[] = (int)$parts[1];
}

if (!empty($where_conditions)) {
    $sql_letters .= " WHERE " . implode(' AND ', $where_conditions);
}

$sql_letters .= " ORDER BY l.entered_time DESC";

$stmt_letters = sqlsrv_query($conn, $sql_letters, $params_letters);
$letters = array();
if ($stmt_letters !== false) {
    while ($row = sqlsrv_fetch_array($stmt_letters, SQLSRV_FETCH_ASSOC)) {
        $letters[] = $row;
    }
}

// Get selected letter ID
$selected_letter_id = isset($_GET['letter_id']) ? trim($_GET['letter_id']) : '';

// Get local letters for second section (letters assigned BY the logged user)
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

// Handle CSV export for local letters
if (isset($_GET['export']) && $_GET['export'] === 'csv_local') {
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="local_letters_' . date('Y-m-d') . '.csv"');
    
    $output = fopen('php://output', 'w');
    
    // CSV headers
    fputcsv($output, array(
        'Letter ID',
        'Subject',
        'Sender',
        'Recipient',
        'Received Date',
        'Assigned To',
        'Assigned Date',
        'Status'
    ));
    
    // CSV data
    foreach ($local_letters as $letter) {
        fputcsv($output, array(
            $letter['letter_id'],
            $letter['subject'],
            $letter['sender'],
            $letter['recipient'],
            $letter['received_date'] ? date('Y-m-d', strtotime($letter['received_date']->format('Y-m-d'))) : '',
            $letter['assigned_to_name'] . ' (' . $letter['assigned_to_role'] . ')',
            $letter['assigned_date'] ? date('Y-m-d H:i', strtotime($letter['assigned_date']->format('Y-m-d H:i:s'))) : '',
            $letter['status']
        ));
    }
    
    fclose($output);
    exit;
}

// Handle PDF export for local letters
if (isset($_GET['action']) && $_GET['action'] === 'generate_local_pdf') {
    header("Location: generate_local_letters_pdf.php?" . http_build_query(array(
        'filter_local_letter_id' => $filter_local_letter_id,
        'filter_local_subject' => $filter_local_subject,
        'filter_local_sender' => $filter_local_sender,
        'filter_local_assigned_date' => $filter_local_assigned_date,
        'filter_local_received_date' => $filter_local_received_date
    )));
    exit;
}
?>

<?php include '../includes/header.php'; ?>
<link rel="stylesheet" href="../css/dashboard.css">
<link href="https://fonts.googleapis.com/css2?family=Great+Vibes&family=Roboto:wght@400;700&display=swap" rel="stylesheet">

<div class="reports-container">
    <h2>📊 Letter Reports</h2>
    <p>Generate and view reports on letter processing and tracking.</p>

    <!-- First Section: Letter Tracking History (Common for all users) -->
    <div class="report-section">
        <h3>📋 Letter Tracking History</h3>
        <p>Select a letter to generate its complete tracking history as a PDF.</p>
        
        <!-- Filter Section (same as update_letter.php) -->
        <div class="filter-section">
            <h4>Filter Letters</h4>
        <form method="GET" action="reports.php" class="filter-form">
            <div class="filter-row">
                <div class="form-group">
                        <label for="filter_sender">Sender Name:</label>
                        <input type="text" id="filter_sender" name="filter_sender" 
                               value="<?= htmlspecialchars($filter_sender) ?>" 
                               placeholder="Search by sender">
                    </div>
                    
                    <div class="form-group">
                        <label for="filter_received_month">Received Month:</label>
                        <input type="month" id="filter_received_month" name="filter_received_month" 
                               value="<?= htmlspecialchars($filter_received_month) ?>">
                    </div>
                    
                    <div class="form-group">
                        <label for="filter_received_date">Received Date:</label>
                        <input type="date" id="filter_received_date" name="filter_received_date" 
                               value="<?= htmlspecialchars($filter_received_date) ?>">
                    </div>
                </div>
                
                <div class="filter-actions">
                    <button type="submit" class="btn btn-primary">Apply Filters</button>
                    <a href="reports.php" class="btn btn-secondary">Clear Filters</a>
                </div>
            </form>
        </div>
        
        <!-- Letter Selection Dropdown -->
        <div class="letter-selection-section">
            <form method="GET" action="reports.php" class="letter-select-form">
                <!-- Preserve filters -->
                <?php if (!empty($filter_sender)): ?>
                    <input type="hidden" name="filter_sender" value="<?= htmlspecialchars($filter_sender) ?>">
                <?php endif; ?>
                <?php if (!empty($filter_received_date)): ?>
                    <input type="hidden" name="filter_received_date" value="<?= htmlspecialchars($filter_received_date) ?>">
                <?php endif; ?>
                <?php if (!empty($filter_received_month)): ?>
                    <input type="hidden" name="filter_received_month" value="<?= htmlspecialchars($filter_received_month) ?>">
                <?php endif; ?>
                
                <div class="form-group">
                    <label for="letter_id">Choose Letter:</label>
                    <select id="letter_id" name="letter_id" onchange="this.form.submit()">
                        <option value="">-- Select a Letter --</option>
                        <?php foreach ($letters as $l): ?>
                            <option value="<?= htmlspecialchars($l['letter_id']) ?>" <?= ($selected_letter_id == $l['letter_id']) ? 'selected' : '' ?>>
                                ID: <?= htmlspecialchars($l['letter_id']) ?> - <?= htmlspecialchars($l['subject']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <?php if (!empty($selected_letter_id)): ?>
                    <div class="letter-actions">
                        <button onclick="generateTrackingHistoryPDF('<?= htmlspecialchars($selected_letter_id, ENT_QUOTES) ?>', this); return false;" class="btn btn-primary">
                            📄 Generate & Download Tracking History PDF
                        </button>
                    </div>
                <?php endif; ?>
            </form>
        </div>
        
        <!-- Monthly Count Section -->
        <div class="monthly-count-section">
            <h4>Monthly Letter Count</h4>
            <form method="GET" action="reports.php" class="monthly-count-form">
                <div class="form-group">
                    <label for="monthly_count_month">Select Month:</label>
                    <input type="month" id="monthly_count_month" name="monthly_count_month" 
                           value="<?= htmlspecialchars($monthly_count_month) ?>" required>
                    <button type="submit" class="btn btn-primary">Get Count</button>
            </div>
            
                <?php if ($monthly_count !== null): ?>
                    <div class="monthly-count-result">
                        <h3>Letter Count for <?= date('F Y', strtotime($monthly_count_month . '-01')) ?>:</h3>
                        <p class="count-number"><?= $monthly_count ?></p>
                    </div>
                <?php endif; ?>
            </form>
            </div>
    </div>

    <!-- Second Section: Local Letters (For logged users) -->
    <div class="report-section">
        <h3>📋 Local Letters Report</h3>
        <p>View and export letters that you have assigned to other users.</p>
        
        <!-- Filter Section for Local Letters -->
        <div class="filter-section">
            <h4>Filter Letters</h4>
            <form method="GET" action="reports.php" class="filter-form">
                <div class="filter-row">
                    <div class="form-group">
                        <label for="filter_local_letter_id">Letter ID:</label>
                        <input type="text" id="filter_local_letter_id" name="filter_local_letter_id" 
                               value="<?= htmlspecialchars($filter_local_letter_id) ?>" 
                               placeholder="Enter Letter ID">
                    </div>
                    <div class="form-group">
                        <label for="filter_local_subject">Subject:</label>
                        <input type="text" id="filter_local_subject" name="filter_local_subject" 
                               value="<?= htmlspecialchars($filter_local_subject) ?>" 
                               placeholder="Search by subject">
                    </div>
                    <div class="form-group">
                        <label for="filter_local_sender">Sender:</label>
                        <input type="text" id="filter_local_sender" name="filter_local_sender" 
                               value="<?= htmlspecialchars($filter_local_sender) ?>" 
                               placeholder="Search by sender">
            </div>
                    <div class="form-group">
                        <label for="filter_local_assigned_date">Assigned Date:</label>
                        <input type="date" id="filter_local_assigned_date" name="filter_local_assigned_date" 
                               value="<?= htmlspecialchars($filter_local_assigned_date) ?>">
            </div>
                    <div class="form-group">
                        <label for="filter_local_received_date">Received Date:</label>
                        <input type="date" id="filter_local_received_date" name="filter_local_received_date" 
                               value="<?= htmlspecialchars($filter_local_received_date) ?>">
            </div>
            </div>
                <div class="filter-actions">
                    <button type="submit" class="btn btn-primary">Apply Filters</button>
                    <a href="reports.php" class="btn btn-secondary">Clear Filters</a>
            </div>
            </form>
            </div>
        
        <!-- Export Buttons -->
        <?php if (!empty($local_letters)): ?>
            <div class="export-actions">
                <button onclick="generateLocalLettersPDF(this); return false;" class="btn btn-primary">
                    📄 Generate & Download PDF
                </button>
                <a href="reports.php?export=csv_local&<?= http_build_query(array(
                    'filter_local_letter_id' => $filter_local_letter_id,
                    'filter_local_subject' => $filter_local_subject,
                    'filter_local_sender' => $filter_local_sender,
                    'filter_local_assigned_date' => $filter_local_assigned_date,
                    'filter_local_received_date' => $filter_local_received_date
                )) ?>" class="btn btn-success">
                    📊 Export as CSV
                </a>
            </div>
        <?php endif; ?>
        
        <!-- Local Letters Table -->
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
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
        </div>
</div>

<style>
.reports-container {
    max-width: 1400px;
    margin: 20px auto;
    padding: 20px;
}

.report-section {
    background: white;
    padding: 30px;
    border-radius: 10px;
    box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
    margin-bottom: 30px;
}

.report-section h3 {
    margin-top: 0;
    color: #333;
    border-bottom: 2px solid #007bff;
    padding-bottom: 10px;
}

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

.filter-actions {
    display: flex;
    gap: 10px;
    margin-top: 10px;
}

.letter-selection-section {
    margin-top: 20px;
    padding-top: 20px;
    border-top: 2px solid #e9ecef;
}

.letter-actions {
    margin-top: 15px;
}

.monthly-count-section {
    margin-top: 30px;
    padding-top: 20px;
    border-top: 2px solid #e9ecef;
}

.monthly-count-section h4 {
    margin-bottom: 15px;
    color: #333;
}

.monthly-count-form {
    display: flex;
    align-items: flex-end;
    gap: 15px;
}

.monthly-count-result {
    margin-top: 20px;
    padding: 20px;
    background: #f8f9fa;
    border-radius: 8px;
    text-align: center;
}

.monthly-count-result h3 {
    margin: 0 0 10px 0;
    color: #333;
    border: none;
    padding: 0;
}

.count-number {
    font-size: 3em;
    font-weight: bold;
    color: #007bff;
    margin: 0;
}

.export-actions {
    display: flex;
    gap: 10px;
    margin-bottom: 20px;
    padding: 15px;
    background: #f8f9fa;
    border-radius: 8px;
}

.form-group {
    display: flex;
    flex-direction: column;
}

.form-group label {
    margin-bottom: 5px;
    font-weight: 500;
    color: #333;
}

.form-group input,
.form-group select {
    padding: 10px;
    border: 1px solid #ddd;
    border-radius: 4px;
    font-size: 14px;
}

.letters-table-container {
    background: white;
    border-radius: 10px;
    overflow: hidden;
    box-shadow: 0 2px 8px rgba(0,0,0,0.1);
    margin-top: 20px;
}

.letters-table {
    width: 100%;
    border-collapse: collapse;
}

.letters-table th,
.letters-table td {
    padding: 12px;
    text-align: left;
    border-bottom: 1px solid #eee;
}

.letters-table th {
    background: #f8f9fa;
    font-weight: 600;
}

.letters-table tr:hover {
    background: #f8f9fa;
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

.btn {
    padding: 10px 20px;
    border: none;
    border-radius: 4px;
    cursor: pointer;
    text-decoration: none;
    display: inline-block;
    font-size: 14px;
}

.btn-primary {
    background: #007bff;
    color: white;
}

.btn-primary:hover {
    background: #0056b3;
}

.btn-secondary {
    background: #6c757d;
    color: white;
}

.btn-secondary:hover {
    background: #545b62;
}

.btn-success {
    background: #28a745;
    color: white;
}

.btn-success:hover {
    background: #218838;
}

.no-letters {
    text-align: center;
    padding: 60px 20px;
    color: #666;
}

@media (max-width: 768px) {
    .filter-row {
        grid-template-columns: 1fr;
    }
    
    .monthly-count-form {
        flex-direction: column;
        align-items: stretch;
    }
}
</style>

<!-- html2pdf.js library for PDF generation -->
<script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>

<script>
function generateTrackingHistoryPDF(letterId, btnElement) {
    // Show loading message
    const btn = btnElement || (event ? event.target : null);
    if (!btn) {
        alert('Error: Could not find button element');
        return;
    }
    const originalText = btn.innerHTML;
    btn.innerHTML = '⏳ Generating PDF...';
    btn.disabled = true;
    
    // Create an iframe to load the content
    const iframe = document.createElement('iframe');
    iframe.style.position = 'fixed';
    iframe.style.left = '-9999px';
    iframe.style.top = '0';
    iframe.style.width = '16.5in'; // A2 width
    iframe.style.height = '23.4in'; // A2 height
    iframe.style.border = 'none';
    document.body.appendChild(iframe);
    
    // Load the content in the iframe
    iframe.src = 'generate_tracking_history_pdf.php?letter_id=' + letterId;
    
    iframe.onload = function() {
        // Wait a bit for content to fully render
        setTimeout(() => {
            try {
                const iframeDoc = iframe.contentDocument || iframe.contentWindow.document;
                const iframeBody = iframeDoc.body;
                
                console.log('Iframe loaded, body:', iframeBody);
                console.log('Body children:', iframeBody ? iframeBody.children.length : 0);
                
                if (!iframeBody || iframeBody.children.length === 0) {
                    console.error('No content in iframe body');
                    throw new Error('No content found in PDF. Please check the console for details.');
                }
                
                // Get all styles from iframe
                const iframeStyles = iframeDoc.querySelectorAll('style');
                let styleText = '';
                iframeStyles.forEach(styleEl => {
                    styleText += styleEl.textContent + '\n';
                });
                
                // Create a container in the main document
                const tempDiv = document.createElement('div');
                tempDiv.id = 'pdf-content-' + Date.now();
                // Position it in viewport for html2canvas to capture
                // Set to A2 portrait width to match PDF page
                // A2 portrait: 420mm = ~1587px at 96 DPI
                tempDiv.style.position = 'fixed';
                tempDiv.style.left = '0';
                tempDiv.style.top = '0';
                tempDiv.style.width = '1587px';
                tempDiv.style.minWidth = '1587px';
                tempDiv.style.maxWidth = '1587px';
                tempDiv.style.backgroundColor = '#ffffff';
                tempDiv.style.padding = '0';
                tempDiv.style.zIndex = '99999';
                tempDiv.style.overflow = 'hidden';
                tempDiv.style.display = 'block';
                tempDiv.style.boxSizing = 'border-box';
                tempDiv.style.wordWrap = 'break-word';
                
                // Add styles
                if (styleText) {
                    const styleEl = document.createElement('style');
                    styleEl.textContent = styleText;
                    tempDiv.appendChild(styleEl);
                }
                
                // Clone body content
                const bodyClone = iframeBody.cloneNode(true);
                // Remove scripts
                const scripts = bodyClone.querySelectorAll('script');
                scripts.forEach(script => script.remove());
                tempDiv.appendChild(bodyClone);
                
                // Append to main document
                document.body.appendChild(tempDiv);
                
                // Scroll to top to ensure content is in viewport
                window.scrollTo(0, 0);
                
                // Wait for styles to apply and content to render
                setTimeout(() => {
                    // Force a reflow to ensure dimensions are calculated
                    const computedHeight = tempDiv.offsetHeight;
                    const computedWidth = tempDiv.offsetWidth;
                    const scrollHeight = tempDiv.scrollHeight;
                    const scrollWidth = tempDiv.scrollWidth;
                    
                    // Force container to exact A2 portrait width
                    tempDiv.style.width = '1587px';
                    tempDiv.style.margin = '0';
                    tempDiv.style.padding = '0';
                    tempDiv.style.overflow = 'hidden';
                    
                    // Ensure body and content-wrapper have no margins/padding
                    const body = tempDiv.querySelector('body') || tempDiv;
                    if (body) {
                        const contentWrapper = body.querySelector('.content-wrapper') || (body.classList.contains('content-wrapper') ? body : null);
                        if (contentWrapper) {
                            contentWrapper.style.margin = '0';
                            contentWrapper.style.padding = '10px 0';
                        }
                    }
                    
                    // Ensure all tables are constrained to container width with no right border
                    const tables = tempDiv.querySelectorAll('table');
                    tables.forEach(table => {
                        table.style.width = '100%';
                        table.style.maxWidth = '100%';
                        table.style.margin = '0';
                        table.style.padding = '0';
                        table.style.borderRight = 'none';
                        table.style.boxSizing = 'border-box';
                        // Remove right borders from all cells
                        const cells = table.querySelectorAll('td, th');
                        cells.forEach(cell => {
                            cell.style.borderRight = 'none';
                            const isLastCell = cell === cell.parentElement.querySelector('td:last-child') || cell === cell.parentElement.querySelector('th:last-child');
                            if (isLastCell) {
                                cell.style.paddingRight = '0';
                            }
                        });
                    });
                    
                    // Ensure timeline elements are constrained
                    const timelineElements = tempDiv.querySelectorAll('.timeline, .timeline-item, .timeline-content, .timeline-header');
                    timelineElements.forEach(el => {
                        el.style.maxWidth = '100%';
                        el.style.boxSizing = 'border-box';
                        el.style.overflow = 'hidden';
                    });
                    
                    // Recalculate after forcing widths
                    const finalWidth = 1587; // Fixed A2 portrait width
                    const finalHeight = Math.max(scrollHeight, computedHeight, tempDiv.offsetHeight);
                    
                    console.log('Final container width:', tempDiv.offsetWidth);
                    console.log('Final container height:', finalHeight);
                    console.log('Starting PDF generation...');
                    
                    const opt = {
                        margin: [0, 0, 0, 0],
                        filename: 'tracking_history_' + letterId + '_' + new Date().toISOString().split('T')[0] + '.pdf',
                        image: { type: 'jpeg', quality: 0.95 },
                        html2canvas: { 
                            scale: 1.2,
                            useCORS: true,
                            logging: false,
                            backgroundColor: '#ffffff',
                            width: finalWidth,
                            height: finalHeight,
                            windowWidth: finalWidth,
                            windowHeight: finalHeight,
                            scrollX: 0,
                            scrollY: 0,
                            allowTaint: true,
                            letterRendering: true,
                            onclone: function(clonedDoc) {
                                // Force exact A2 portrait width in cloned document
                                const clonedDiv = clonedDoc.getElementById(tempDiv.id);
                                if (clonedDiv) {
                                    clonedDiv.style.width = '1587px';
                                    clonedDiv.style.minWidth = '1587px';
                                    clonedDiv.style.maxWidth = '1587px';
                                    clonedDiv.style.margin = '0';
                                    clonedDiv.style.padding = '0';
                                    clonedDiv.style.overflow = 'hidden';
                                    // Force body and content-wrapper to have no margins/padding
                                    const clonedBody = clonedDoc.body;
                                    if (clonedBody) {
                                        clonedBody.style.margin = '0';
                                        clonedBody.style.padding = '0';
                                    }
                                    const clonedContentWrapper = clonedDiv.querySelector('.content-wrapper');
                                    if (clonedContentWrapper) {
                                        clonedContentWrapper.style.margin = '0';
                                        clonedContentWrapper.style.padding = '10px 0';
                                        clonedContentWrapper.style.width = '100%';
                                        clonedContentWrapper.style.maxWidth = '100%';
                                    }
                                    // Force tables to 100% width with no right border
                                    const clonedTables = clonedDiv.querySelectorAll('table');
                                    clonedTables.forEach(table => {
                                        table.style.width = '100%';
                                        table.style.maxWidth = '100%';
                                        table.style.minWidth = '100%';
                                        table.style.margin = '0';
                                        table.style.padding = '0';
                                        table.style.borderRight = 'none';
                                        table.style.boxSizing = 'border-box';
                                        // Remove right borders from all cells
                                        const cells = table.querySelectorAll('td, th');
                                        cells.forEach(cell => {
                                            cell.style.borderRight = 'none';
                                            const isLastCell = cell === cell.parentElement.querySelector('td:last-child') || cell === cell.parentElement.querySelector('th:last-child');
                                            if (isLastCell) {
                                                cell.style.paddingRight = '0';
                                            }
                                        });
                                    });
                                    // Force timeline elements to fit within container
                                    const clonedTimelines = clonedDiv.querySelectorAll('.timeline, .timeline-item, .timeline-content');
                                    clonedTimelines.forEach(el => {
                                        el.style.maxWidth = '100%';
                                        el.style.boxSizing = 'border-box';
                                        el.style.overflow = 'hidden';
                                    });
                                }
                            }
                        },
                        jsPDF: { 
                            unit: 'mm', 
                            format: 'a2', // A2 size: 420mm x 594mm
                            orientation: 'portrait',
                            compress: true 
                        },
                        pagebreak: { mode: ['avoid-all', 'css', 'legacy'] }
                    };
                    
                    html2pdf().set(opt).from(tempDiv).save().then(() => {
                        console.log('PDF generated successfully');
                        if (tempDiv.parentNode) document.body.removeChild(tempDiv);
                        if (iframe.parentNode) document.body.removeChild(iframe);
                        btn.innerHTML = originalText;
                        btn.disabled = false;
                    }).catch(err => {
                        console.error('PDF generation error:', err);
                        if (tempDiv.parentNode) document.body.removeChild(tempDiv);
                        if (iframe.parentNode) document.body.removeChild(iframe);
                        alert('Error generating PDF: ' + err.message + '. Check console for details.');
                        btn.innerHTML = originalText;
                        btn.disabled = false;
                    });
                }, 1000);
            } catch (error) {
                console.error('Error accessing iframe content:', error);
                if (iframe.parentNode) document.body.removeChild(iframe);
                alert('Error: ' + error.message + '. Check console for details.');
                btn.innerHTML = originalText;
                btn.disabled = false;
            }
        }, 2000);
    };
    
    iframe.onerror = function() {
        document.body.removeChild(iframe);
        alert('Error loading PDF content');
        btn.innerHTML = originalText;
        btn.disabled = false;
    };
}

function generateLocalLettersPDF(btnElement) {
    // Show loading message
    const btn = btnElement || (event ? event.target : null);
    if (!btn) {
        alert('Error: Could not find button element');
        return;
    }
    const originalText = btn.innerHTML;
    btn.innerHTML = '⏳ Generating PDF...';
    btn.disabled = true;
    
    // Get current filter parameters
    const params = new URLSearchParams(window.location.search);
    const filterParams = {
        filter_local_letter_id: params.get('filter_local_letter_id') || '',
        filter_local_subject: params.get('filter_local_subject') || '',
        filter_local_sender: params.get('filter_local_sender') || '',
        filter_local_assigned_date: params.get('filter_local_assigned_date') || '',
        filter_local_received_date: params.get('filter_local_received_date') || ''
    };
    
    // Build query string
    const queryString = new URLSearchParams(filterParams).toString();
    
    // Create an iframe to load the content
    const iframe = document.createElement('iframe');
    iframe.style.position = 'fixed';
    iframe.style.left = '-9999px';
    iframe.style.top = '0';
    iframe.style.width = '16.5in'; // A2 width
    iframe.style.height = '23.4in'; // A2 height
    iframe.style.border = 'none';
    document.body.appendChild(iframe);
    
    // Load the content in the iframe
    iframe.src = 'generate_local_letters_pdf.php?' + queryString;
    
    iframe.onload = function() {
        // Wait a bit for content to fully render
        setTimeout(() => {
            try {
                const iframeDoc = iframe.contentDocument || iframe.contentWindow.document;
                const iframeBody = iframeDoc.body;
                
                console.log('Iframe loaded, body:', iframeBody);
                console.log('Body children:', iframeBody ? iframeBody.children.length : 0);
                
                if (!iframeBody || iframeBody.children.length === 0) {
                    console.error('No content in iframe body');
                    throw new Error('No content found in PDF. Please check the console for details.');
                }
                
                // Get all styles from iframe
                const iframeStyles = iframeDoc.querySelectorAll('style');
                let styleText = '';
                iframeStyles.forEach(styleEl => {
                    styleText += styleEl.textContent + '\n';
                });
                
                // Create a container in the main document
                const tempDiv = document.createElement('div');
                tempDiv.id = 'pdf-content-' + Date.now();
                // Position it in viewport for html2canvas to capture
                tempDiv.style.position = 'fixed';
                tempDiv.style.left = '0';
                tempDiv.style.top = '0';
                // Set to A2 portrait width to match PDF page
                // A2 portrait: 420mm = ~1587px at 96 DPI
                tempDiv.style.width = '1587px';
                tempDiv.style.minWidth = '1587px';
                tempDiv.style.maxWidth = '1587px';
                tempDiv.style.backgroundColor = '#ffffff';
                tempDiv.style.padding = '0';
                tempDiv.style.zIndex = '99999';
                tempDiv.style.overflow = 'hidden';
                tempDiv.style.display = 'block';
                tempDiv.style.boxSizing = 'border-box';
                tempDiv.style.wordWrap = 'break-word';
                
                // Add styles
                if (styleText) {
                    const styleEl = document.createElement('style');
                    styleEl.textContent = styleText;
                    tempDiv.appendChild(styleEl);
                }
                
                // Clone body content
                const bodyClone = iframeBody.cloneNode(true);
                // Remove scripts
                const scripts = bodyClone.querySelectorAll('script');
                scripts.forEach(script => script.remove());
                tempDiv.appendChild(bodyClone);
                
                // Append to main document
                document.body.appendChild(tempDiv);
                
                // Scroll to top to ensure content is in viewport
                window.scrollTo(0, 0);
                
                // Wait for styles to apply and content to render
                setTimeout(() => {
                    // Force a reflow to ensure dimensions are calculated
                    const computedHeight = tempDiv.offsetHeight;
                    const computedWidth = tempDiv.offsetWidth;
                    const scrollHeight = tempDiv.scrollHeight;
                    const scrollWidth = tempDiv.scrollWidth;
                    
                    // Force container to exact A2 portrait width
                    tempDiv.style.width = '1587px';
                    tempDiv.style.margin = '0';
                    tempDiv.style.padding = '0';
                    tempDiv.style.overflow = 'hidden';
                    
                    // Ensure body and content-wrapper have no margins/padding
                    const body = tempDiv.querySelector('body') || tempDiv;
                    if (body) {
                        const contentWrapper = body.querySelector('.content-wrapper') || (body.classList.contains('content-wrapper') ? body : null);
                        if (contentWrapper) {
                            contentWrapper.style.margin = '0';
                            contentWrapper.style.padding = '10px 0';
                        }
                    }
                    
                    // Ensure all tables are constrained to container width with no right border
                    const tables = tempDiv.querySelectorAll('table');
                    tables.forEach(table => {
                        table.style.width = '100%';
                        table.style.maxWidth = '100%';
                        table.style.margin = '0';
                        table.style.padding = '0';
                        table.style.borderRight = 'none';
                        table.style.boxSizing = 'border-box';
                        // Remove right borders from all cells
                        const cells = table.querySelectorAll('td, th');
                        cells.forEach(cell => {
                            cell.style.borderRight = 'none';
                            const isLastCell = cell === cell.parentElement.querySelector('td:last-child') || cell === cell.parentElement.querySelector('th:last-child');
                            if (isLastCell) {
                                cell.style.paddingRight = '0';
                            }
                        });
                    });
                    
                    // Recalculate after forcing widths
                    const finalWidth = 1587; // Fixed A2 portrait width
                    const finalHeight = Math.max(scrollHeight, computedHeight, tempDiv.offsetHeight);
                    
                    console.log('Final container width:', tempDiv.offsetWidth);
                    console.log('Final container height:', finalHeight);
                    console.log('Table count:', tables.length);
                    console.log('Starting PDF generation...');
                    
                    const opt = {
                        margin: [0, 0, 0, 0],
                        filename: 'local_letters_' + new Date().toISOString().split('T')[0] + '.pdf',
                        image: { type: 'jpeg', quality: 0.95 },
                        html2canvas: { 
                            scale: 1.2,
                            useCORS: true,
                            logging: false,
                            backgroundColor: '#ffffff',
                            width: finalWidth,
                            height: finalHeight,
                            windowWidth: finalWidth,
                            windowHeight: finalHeight,
                            scrollX: 0,
                            scrollY: 0,
                            allowTaint: true,
                            letterRendering: true,
                            onclone: function(clonedDoc) {
                                // Force exact A2 portrait width in cloned document
                                const clonedDiv = clonedDoc.getElementById(tempDiv.id);
                                if (clonedDiv) {
                                    clonedDiv.style.width = '1587px';
                                    clonedDiv.style.minWidth = '1587px';
                                    clonedDiv.style.maxWidth = '1587px';
                                    clonedDiv.style.margin = '0';
                                    clonedDiv.style.padding = '0';
                                    clonedDiv.style.overflow = 'hidden';
                                    // Force body and content-wrapper to have no margins/padding
                                    const clonedBody = clonedDoc.body;
                                    if (clonedBody) {
                                        clonedBody.style.margin = '0';
                                        clonedBody.style.padding = '0';
                                    }
                                    const clonedContentWrapper = clonedDiv.querySelector('.content-wrapper');
                                    if (clonedContentWrapper) {
                                        clonedContentWrapper.style.margin = '0';
                                        clonedContentWrapper.style.padding = '10px 0';
                                        clonedContentWrapper.style.width = '100%';
                                        clonedContentWrapper.style.maxWidth = '100%';
                                    }
                                    // Force tables to 100% width with no right border
                                    const clonedTables = clonedDiv.querySelectorAll('table');
                                    clonedTables.forEach(table => {
                                        table.style.width = '100%';
                                        table.style.maxWidth = '100%';
                                        table.style.minWidth = '100%';
                                        table.style.margin = '0';
                                        table.style.padding = '0';
                                        table.style.borderRight = 'none';
                                        table.style.boxSizing = 'border-box';
                                        // Remove right borders from all cells
                                        const cells = table.querySelectorAll('td, th');
                                        cells.forEach(cell => {
                                            cell.style.borderRight = 'none';
                                            const isLastCell = cell === cell.parentElement.querySelector('td:last-child') || cell === cell.parentElement.querySelector('th:last-child');
                                            if (isLastCell) {
                                                cell.style.paddingRight = '0';
                                            }
                                        });
                                    });
                                }
                            }
                        },
                        jsPDF: { 
                            unit: 'mm', 
                            format: 'a2', // A2 size: 420mm x 594mm
                            orientation: 'portrait',
                            compress: true 
                        },
                        pagebreak: { mode: ['avoid-all', 'css', 'legacy'] }
                    };
                    
                    html2pdf().set(opt).from(tempDiv).save().then(() => {
                        console.log('PDF generated successfully');
                        if (tempDiv.parentNode) document.body.removeChild(tempDiv);
                        if (iframe.parentNode) document.body.removeChild(iframe);
                        btn.innerHTML = originalText;
                        btn.disabled = false;
                    }).catch(err => {
                        console.error('PDF generation error:', err);
                        if (tempDiv.parentNode) document.body.removeChild(tempDiv);
                        if (iframe.parentNode) document.body.removeChild(iframe);
                        alert('Error generating PDF: ' + err.message + '. Check console for details.');
                        btn.innerHTML = originalText;
                        btn.disabled = false;
                    });
                }, 1000);
            } catch (error) {
                console.error('Error accessing iframe content:', error);
                if (iframe.parentNode) document.body.removeChild(iframe);
                alert('Error: ' + error.message + '. Check console for details.');
                btn.innerHTML = originalText;
                btn.disabled = false;
            }
        }, 2000);
    };
    
    iframe.onerror = function() {
        document.body.removeChild(iframe);
        alert('Error loading PDF content');
        btn.innerHTML = originalText;
        btn.disabled = false;
    };
}
</script>

<?php include '../includes/footer.php'; ?>
