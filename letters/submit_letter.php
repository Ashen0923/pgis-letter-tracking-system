<?php
session_start();

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit;
}

// Check if user is a Pion
if ($_SESSION['role'] !== 'Pion') {
    header("Location: ../dashboard.php?message=" . urlencode("Only Pions can submit letters."));
    exit;
}

include '../db_connection.php';

$error = isset($_GET['error']) ? $_GET['error'] : '';
$success = isset($_GET['success']) ? $_GET['success'] : '';

// Form submission is handled by process_submit_letter.php
?>

<?php include '../includes/header.php'; ?>
<link rel="stylesheet" href="../css/dashboard.css">
<link href="https://fonts.googleapis.com/css2?family=Great+Vibes&family=Roboto:wght@400;700&display=swap" rel="stylesheet">

<div class="submit-letter-container">
    <h2>📝 Submit New Letter</h2>
    <p>Enter the details of the letter you want to submit to the system.</p>
    
    <?php if (!empty($error)): ?>
        <div class="error-message"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>
    
    <?php if (!empty($success)): ?>
        <div class="success-message"><?= htmlspecialchars($success) ?></div>
            <?php endif; ?>
            
    <div class="submit-form-container">
        <form method="POST" action="../process_submit_letter.php" class="submit-form">
            <div class="form-section">
                <h3>Letter Information</h3>
                <div class="form-row">
                    <div class="form-group">
                        <label for="subject">Subject: <span class="required">*</span></label>
                        <input type="text" id="subject" name="subject" 
                               value="<?= htmlspecialchars($_POST['subject'] ?? '') ?>" 
                               placeholder="Enter letter subject" required>
                    </div>
                    <div class="form-group">
                        <label for="sender">Sender: <span class="required">*</span></label>
                        <input type="text" id="sender" name="sender" 
                               value="<?= htmlspecialchars($_POST['sender'] ?? '') ?>" 
                               placeholder="Enter sender name" required>
            </div>
                </div>
                    
                        <div class="form-row">
                            <div class="form-group">
                        <label for="recipient">Recipient: <span class="required">*</span></label>
                        <input type="text" id="recipient" name="recipient" 
                               value="<?= htmlspecialchars($_POST['recipient'] ?? '') ?>" 
                               placeholder="Enter recipient name" required>
                            </div>
                            <div class="form-group">
                        <label for="received_date">Received Date: <span class="required">*</span></label>
                        <input type="date" id="received_date" name="received_date" 
                               value="<?= htmlspecialchars($_POST['received_date'] ?? '') ?>" 
                               required>
                        </div>
                    </div>

                        <div class="form-row">
                            <div class="form-group">
                        <label>Status:</label>
                        <input type="text" value="Pending" readonly class="readonly-field">
                        <small class="help-text">Status will be set to Pending by default</small>
                            </div>
                            <div class="form-group">
                        <label>Letter ID:</label>
                        <input type="text" value="Auto-generated" readonly class="readonly-field">
                        <small class="help-text">Letter ID will be automatically generated</small>
                    </div>
                        </div>
                    </div>

                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary">
                    <span>✓</span> Submit Letter
                        </button>
                        <button type="reset" class="btn btn-reset">
                    <span>↻</span> Clear Form
                        </button>
                <a href="../dashboard.php" class="btn btn-secondary">
                    <span>←</span> Back to Dashboard
                </a>
            </div>
        </form>
    </div>
</div>

<style>
.submit-letter-container {
    max-width: 800px;
    margin: 20px auto;
    padding: 20px;
}

.submit-form-container {
    background: white;
    padding: 30px;
    border-radius: 12px;
    box-shadow: 0 4px 12px rgba(0,0,0,0.15);
    margin-top: 20px;
}

.submit-form {
    display: flex;
    flex-direction: column;
    gap: 25px;
}

.form-section {
    background: #f8f9fa;
    padding: 25px;
    border-radius: 8px;
    border-left: 4px solid #007bff;
}

.form-section h3 {
    margin: 0 0 20px 0;
    color: #007bff;
    font-size: 1.3em;
    font-weight: 600;
}

.form-row {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 20px;
    margin-bottom: 20px;
}

.form-group {
    display: flex;
    flex-direction: column;
}

.form-group label {
    margin-bottom: 8px;
    font-weight: 500;
    color: #333;
    font-size: 0.95em;
}

.form-group label .required {
    color: #dc3545;
    font-weight: bold;
}

.form-group input {
    padding: 12px 15px;
    border: 2px solid #ddd;
    border-radius: 6px;
    font-size: 14px;
    transition: all 0.3s ease;
}

.form-group input:focus {
    border-color: #007bff;
    outline: none;
    box-shadow: 0 0 0 3px rgba(0,123,255,0.1);
}

.readonly-field {
    background-color: #e9ecef;
    cursor: not-allowed;
}

.help-text {
    font-size: 0.8em;
    color: #666;
    margin-top: 5px;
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

.btn-primary {
    background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
    color: white;
}

.btn-primary:hover {
    background: linear-gradient(135deg, #20c997 0%, #17a2b8 100%);
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(40,167,69,0.3);
}

.btn-reset {
    background: #6c757d;
    color: white;
}

.btn-reset:hover {
    background: #5a6268;
    transform: translateY(-2px);
}

.btn-secondary {
    background: #007bff;
    color: white;
}

.btn-secondary:hover {
    background: #0056b3;
    transform: translateY(-2px);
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
}
</style>

<?php include '../includes/footer.php'; ?>