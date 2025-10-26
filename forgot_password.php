<?php
include 'includes/header.php';
include 'db_connection.php';

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email']);
    $new_password = trim($_POST['new_password']);
    $confirm_password = trim($_POST['confirm_password']);

    if (empty($email) || empty($new_password) || empty($confirm_password)) {
        $error = "Please fill in all fields.";
    } elseif ($new_password !== $confirm_password) {
        $error = "Passwords do not match.";
    } else {
        // Check if user exists
        $sql = "SELECT * FROM Users WHERE email = ?";
        $params = array($email);
        $stmt = sqlsrv_query($conn, $sql, $params);

        if ($stmt === false) {
            $error = "Database error.";
        } elseif (!sqlsrv_has_rows($stmt)) {
            $error = "No user found with that email.";
        } else {
            // Hash and update password
            $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
            $update_sql = "UPDATE Users SET password = ? WHERE email = ?";
            $update_params = array($hashed_password, $email);
            $update_stmt = sqlsrv_query($conn, $update_sql, $update_params);

            if ($update_stmt === false) {
                $error = "Failed to update password.";
            } else {
                $success = "Password updated successfully! You can now <a href='login.php'>login</a>.";
            }
        }
    }
}
?>

<link rel="stylesheet" href="css/forgot_password.css">
<link href="https://fonts.googleapis.com/css2?family=Great+Vibes&display=swap" rel="stylesheet">

<div class="form-container">
    <h2>Reset Password</h2>

    <?php if (!empty($error)): ?>
        <p class="error"><?= $error ?></p>
    <?php endif; ?>

    <?php if (!empty($success)): ?>
        <p class="success"><?= $success ?></p>
    <?php endif; ?>

    <form method="post" action="forgot_password.php">
        <label for="email">Email:</label>
        <input type="email" name="email" id="email" required>

        <label for="new_password">New Password:</label>
        <input type="password" name="new_password" id="new_password" required>

        <label for="confirm_password">Confirm New Password:</label>
        <input type="password" name="confirm_password" id="confirm_password" required>

        <input type="submit" value="Reset Password">
    </form>
</div>

<?php include 'includes/footer.php'; ?>
