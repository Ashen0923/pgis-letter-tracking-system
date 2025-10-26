<?php
session_start();

// Prevent browser from caching login page
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");
header("Expires: 0");

$alreadyLoggedIn = isset($_SESSION['user_id']);
if ($alreadyLoggedIn) {
    header("Location: dashboard.php?message=" . urlencode("You are already logged in. Please logout first to access the login page."));
    exit;
}

$error = isset($_GET['error']) ? $_GET['error'] : '';
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Login - PGIS Letter Tracking</title>
  <link href="https://fonts.googleapis.com/css2?family=Great+Vibes&family=Roboto:wght@400;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="css/login.css">
</head>
<body>

<!-- ✅ Force reload from cache on back button -->
<script>
  window.addEventListener('pageshow', function (event) {
    if (event.persisted || (performance.getEntriesByType("navigation")[0]?.type === "back_forward")) {
      location.reload();
    }
  });
</script>

<?php include 'includes/header.php'; ?>

<!-- ✅ Error Modal -->
<?php if ($error): ?>
  <div id="errorModal" class="modal-overlay" style="display: flex;">
    <div class="modal-box">
      <p><?= htmlspecialchars($error) ?></p>
      <button onclick="closeErrorModal()">OK</button>
    </div>
  </div>
  <script>
    function closeErrorModal() {
      document.getElementById('errorModal').style.display = 'none';
    }
    setTimeout(closeErrorModal, 4000);
  </script>
<?php endif; ?>

<!-- ✅ Message Modal (if redirected here somehow) -->
<div id="loginBlockModal" class="modal-overlay" style="display: none;">
  <div class="modal-box">
    <p>You are already logged in. Please logout first to access the login page.</p>
    <button onclick="redirectToDashboard()">Go to Dashboard</button>
  </div>
</div>

<div class="page-title">Letter Tracking System</div>

<section>
  <div class="login-container">
    <div style="text-align: center;">
      <div class="login-title-box">User Login</div>
    </div>

    <form action="process_login.php" method="post">
      <label>Email:</label>
      <input type="email" name="email" required />

      <label>Password:</label>
      <input type="password" name="password" required />

      <div class="forgot-password">
        <a href="forgot_password.php">Forgot Password?</a>
      </div>

      <input type="submit" value="Login" />
    </form>

    <p>Don't have an account? <a href="register.php">Register here</a></p>
  </div>
</section>

<?php include 'includes/footer.php'; ?>

<script>
  // Always check session even if browser serves from cache
  function checkSessionAndBlock() {
    fetch('session_check.php')
      .then(response => response.json())
      .then(data => {
        if (data.loggedIn) {
          const modal = document.getElementById('loginBlockModal');
          if (modal) modal.style.display = 'flex';
        }
      });
  }

  // Run on initial load
  document.addEventListener('DOMContentLoaded', checkSessionAndBlock);

  // 🔁 Also check if page is loaded via back-forward cache
  window.addEventListener('pageshow', function (event) {
    if (event.persisted || performance.getEntriesByType("navigation")[0]?.type === "back_forward") {
      checkSessionAndBlock();
    }
  });

  function redirectToDashboard() {
    window.location.href = 'dashboard.php';
  }
</script>

</body>
</html>
