<?php
if (session_status() === PHP_SESSION_NONE) session_start();
$isLoggedIn = isset($_SESSION['user_id']);
$userName = $isLoggedIn ? $_SESSION['full_name'] : '';
$initials = $isLoggedIn ? strtoupper(substr($userName, 0, 1)) : '';

// Compute base path so assets/links work from both root and letters/ pages
$scriptDir = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/');
$basePath = $scriptDir;
if (substr($scriptDir, -8) === '/letters') {
  $basePath = rtrim(substr($scriptDir, 0, -8), '/');
}
$basePath = ($basePath === '') ? '/' : ($basePath . '/');
?>


<link rel="stylesheet" href="<?= htmlspecialchars($basePath) ?>css/header.css">
<link href="https://fonts.googleapis.com/css2?family=Great+Vibes&display=swap" rel="stylesheet">


<header>
  <div class="header-container">
    <!-- Left -->
    <div class="logo">
      <img src="<?= htmlspecialchars($basePath) ?>imgs/pera logo.png" alt="University Logo">
      PGIS
    </div>

    <!-- Center Navigation -->
    <nav>
      <?php if (!$isLoggedIn): ?>
        <a href="<?= htmlspecialchars($basePath) ?>index.php">Home</a>
        <a href="<?= htmlspecialchars($basePath) ?>about.php">About</a>
        <a href="<?= htmlspecialchars($basePath) ?>help.php">Help</a>
      <?php else: ?>
        <a href="<?= htmlspecialchars($basePath) ?>dashboard.php">Dashboard</a>
        <a href="<?= htmlspecialchars($basePath) ?>letters/track.php">Track Letters</a>
        <a href="<?= htmlspecialchars($basePath) ?>letters/my_letters.php">My Letters</a>
        <a href="<?= htmlspecialchars($basePath) ?>letters/reports.php">Reports</a>
        <a href="<?= htmlspecialchars($basePath) ?>help.php">Help</a>
      <?php endif; ?>
    </nav>

    <!-- Right Buttons -->
    <div class="auth-buttons">
      <?php if (!$isLoggedIn): ?>
        <a class="register" href="<?= htmlspecialchars($basePath) ?>register.php">Register</a>
        <a class="login" href="<?= htmlspecialchars($basePath) ?>login.php">Sign in</a>
      <?php else: ?>
        <div class="user-circle" title="<?= htmlspecialchars($userName) ?>">
          <?= $initials ?>
        </div>
        <a class="login" href="#" onclick="openLogoutModal()">Logout</a>
      <?php endif; ?>
    </div>
  </div>
  
  <!-- Logout Confirmation Modal -->
  <div id="logoutModal" class="modal-overlay" style="display: none;">
    <div class="modal-box">
      <h3>Confirm Logout</h3>
      <p>Are you sure you want to log out?</p>
      <div class="modal-buttons">
        <button onclick="proceedLogout()">Yes, Logout</button>
        <button onclick="closeLogoutModal()">Cancel</button>
      </div>
    </div>
  </div>



 <script>
  function openLogoutModal() {
    const modal = document.getElementById('logoutModal');
    modal.style.display = 'flex';
  }

  function closeLogoutModal() {
    document.getElementById('logoutModal').style.display = 'none';
  }

  function proceedLogout() {
    window.location.href = '<?= htmlspecialchars($basePath) ?>logout.php';
  }
</script>



</header>




