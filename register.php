<?php
include 'db_connection.php';

if (isset($_SESSION['user_id'])) {
    echo "<script>
        alert('You are already logged in. Please logout first to access the registration page.');
        window.location.href = 'dashboard.php';
    </script>";
    exit;
}

// Initialize variables for form feedback
$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Get form values and sanitize
    $full_name = trim($_POST['full_name']);
    $email = trim($_POST['email']);
    $password = trim($_POST['password']);
    $role = $_POST['role'];

    // Basic validation
    if (empty($full_name) || empty($email) || empty($password) || empty($role)) {
        $error = "Please fill all the fields.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Invalid email format.";
    } else {
        // Check if email already exists
        $sql = "SELECT * FROM Users WHERE email = ?";
        $params = array($email);
        $stmt = sqlsrv_query($conn, $sql, $params);

        if ($stmt === false) {
            $error = "Error checking email.";
        } elseif (sqlsrv_has_rows($stmt)) {
            $error = "Email already registered.";
        } else {
            // Save original password (not hashed)
            $insert_sql = "INSERT INTO Users (email, password, full_name, role) VALUES (?, ?, ?, ?)";
            $insert_params = array($email, $password, $full_name, $role);
            $insert_stmt = sqlsrv_query($conn, $insert_sql, $insert_params);

            if ($insert_stmt === false) {
                $error = "Error registering user.";
            } else {
                $success = "Registration successful! You can now <a href='login.php'>login</a>.";
            }
        }
    }
}
?>




<?php include 'includes/header.php'; ?>
<link rel="stylesheet" href="css/register.css">
<link href="https://fonts.googleapis.com/css2?family=Great+Vibes&display=swap" rel="stylesheet">


<div class="form-container">
  <h2>Registration</h2>

  <?php if (!empty($error)): ?>
    <p class="error"><?= $error ?></p>
  <?php endif; ?>

  <?php if (!empty($success)): ?>
    <p class="success"><?= $success ?></p>
  <?php endif; ?>

  <form method="post" action="register.php">
    <label for="full_name">Full Name:</label>
    <input type="text" name="full_name" id="full_name" required>

    <label for="email">Email:</label>
    <input type="email" name="email" id="email" required>

    <label for="password">Password:</label>
    <input type="password" name="password" id="password" required>

    <label for="role">Role:</label>
    <select name="role" id="role" required>
      <option value="">-- Select Role --</option>
      <option value="Pion">Pion</option>
      <option value="Secretary">Secretary</option>
      <option value="Director">Director</option>
      <option value="Officer">Officer</option>
      <option value="Deputy Registrar">Deputy Registrar</option>
      <option value="Assistant Registrar">Assistant Registrar</option>
      <option value="Deputy Bursor">Deputy Bursor</option>
    </select>

    <input type="submit" value="Register">
  </form>
</div>

<?php include 'includes/footer.php'; ?>
