<?php
session_start();

// Check if user is logged in as Secretary
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'Secretary') {
    header("Location: login.php?error=" . urlencode("Only Secretaries can access Director's system."));
    exit;
}

include 'db_connection.php';

$error = isset($_GET['error']) ? $_GET['error'] : '';

// Get all Directors
$director_sql = "SELECT user_id, email, full_name, role FROM Users WHERE role = 'Director' ORDER BY full_name";
$director_stmt = sqlsrv_query($conn, $director_sql);
$directors = array();
if ($director_stmt !== false) {
    while ($row = sqlsrv_fetch_array($director_stmt, SQLSRV_FETCH_ASSOC)) {
        $directors[] = $row;
    }
}

if (empty($directors)) {
    $error = "No Director found in the system. Please register a Director first.";
}
?>

<?php include 'includes/header.php'; ?>
<link rel="stylesheet" href="css/login.css">
<link href="https://fonts.googleapis.com/css2?family=Great+Vibes&family=Roboto:wght@400;700&display=swap" rel="stylesheet">

<div class="login-container">
    <div class="login-box">
        <h2>👔 Director's System Access</h2>
        <p class="login-subtitle">Enter Director's password to access Director's functionalities</p>
        
        <?php if (!empty($error)): ?>
            <div class="error-message"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>
        
        <?php if (!empty($directors)): ?>
            <form method="POST" action="process_director_login.php" class="login-form" id="directorLoginForm">
                <div class="form-group">
                    <label for="director_email">Select Director: <span class="required">*</span></label>
                    <select id="director_email" name="director_email" required onchange="updateDirectorId(this)">
                        <option value="">-- Select Director --</option>
                        <?php foreach ($directors as $dir): ?>
                            <option value="<?= htmlspecialchars($dir['email']) ?>" 
                                    data-director-id="<?= $dir['user_id'] ?>"
                                    data-director-name="<?= htmlspecialchars($dir['full_name']) ?>">
                                <?= htmlspecialchars($dir['email']) ?> 
                                <?php if (!empty($dir['full_name'])): ?>
                                    (<?= htmlspecialchars($dir['full_name']) ?>)
                                <?php endif; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="form-group">
                    <label for="director_password">Director Password: <span class="required">*</span></label>
                    <input type="password" id="director_password" name="director_password" 
                           placeholder="Enter Director's password" required autofocus>
                </div>
                
                <input type="hidden" id="director_id" name="director_id" value="">
                <input type="hidden" name="secretary_id" value="<?= $_SESSION['user_id'] ?>">
                <input type="hidden" name="secretary_name" value="<?= htmlspecialchars($_SESSION['full_name']) ?>">
                
                <div class="form-actions">
                    <button type="submit" class="btn btn-primary">Login as Director</button>
                    <a href="dashboard.php" class="btn btn-secondary">Cancel</a>
                </div>
            </form>
        <?php else: ?>
            <div class="no-director">
                <p>No Director found in the system.</p>
                <a href="register.php" class="btn">Register Director</a>
            </div>
        <?php endif; ?>
    </div>
</div>

<style>
.login-container {
    display: flex;
    justify-content: center;
    align-items: center;
    min-height: 70vh;
    padding: 20px;
}

.login-box {
    background: white;
    padding: 40px;
    border-radius: 12px;
    box-shadow: 0 4px 12px rgba(0,0,0,0.15);
    width: 100%;
    max-width: 450px;
    border-top: 4px solid #007bff;
}

.login-box h2 {
    margin-top: 0;
    color: #007bff;
    text-align: center;
    font-size: 1.8em;
}

.login-subtitle {
    text-align: center;
    color: #666;
    margin-bottom: 30px;
    font-size: 0.95em;
}

.login-form {
    display: flex;
    flex-direction: column;
    gap: 20px;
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

.form-group select {
    padding: 12px 15px;
    border: 2px solid #ddd;
    border-radius: 6px;
    font-size: 14px;
    background: white;
    cursor: pointer;
    transition: all 0.3s ease;
    width: 100%;
    box-sizing: border-box;
}

.form-group select:focus {
    border-color: #007bff;
    outline: none;
    box-shadow: 0 0 0 3px rgba(0,123,255,0.1);
}

.form-actions {
    display: flex;
    gap: 10px;
    margin-top: 10px;
}

.btn {
    flex: 1;
    padding: 12px 20px;
    border: none;
    border-radius: 6px;
    font-size: 1em;
    font-weight: 600;
    cursor: pointer;
    text-decoration: none;
    text-align: center;
    transition: all 0.3s ease;
}

.btn-primary {
    background: linear-gradient(135deg, #007bff 0%, #0056b3 100%);
    color: white;
}

.btn-primary:hover {
    background: linear-gradient(135deg, #0056b3 0%, #004085 100%);
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(0,123,255,0.3);
}

.btn-secondary {
    background: #6c757d;
    color: white;
}

.btn-secondary:hover {
    background: #545b62;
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

.no-director {
    text-align: center;
    padding: 20px;
}

.no-director p {
    margin-bottom: 20px;
    color: #666;
}
</style>

<script>
function updateDirectorId(selectElement) {
    const selectedOption = selectElement.options[selectElement.selectedIndex];
    const directorId = selectedOption.getAttribute('data-director-id');
    document.getElementById('director_id').value = directorId || '';
}

// Form validation to ensure director is selected
document.getElementById('directorLoginForm').addEventListener('submit', function(e) {
    const directorId = document.getElementById('director_id').value;
    const directorEmail = document.getElementById('director_email').value;
    
    if (!directorId || !directorEmail) {
        e.preventDefault();
        alert('Please select a Director from the dropdown.');
        return false;
    }
});
</script>

<?php include 'includes/footer.php'; ?>


