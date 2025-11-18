<?php if (isset($_GET['message'])): ?>
  <div id="messageModal" class="modal-overlay">
    <div class="modal-box">
      <p><?= htmlspecialchars($_GET['message']) ?></p>
      <button onclick="closeMessageModal()">OK</button>
    </div>
  </div>

  <script>
    function closeMessageModal() {
      document.getElementById('messageModal').style.display = 'none';
    }

    setTimeout(closeMessageModal, 4000);
  </script>
<?php endif; ?>

<?php
session_start();

// Redirect if not logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

// Get user info
$userName = $_SESSION['full_name'];
$userRole = $_SESSION['role'];
?>

<?php include 'includes/header.php'; ?>
<?php if (isset($_SESSION['login_success'])): ?>
  <div id="loginModal" class="modal-overlay">
    <div class="modal-box">
      <p><?= htmlspecialchars($_SESSION['login_success']) ?></p>
      <button onclick="closeLoginModal()">OK</button>
    </div>
  </div>


  <script>
    function closeLoginModal() {
      document.getElementById('loginModal').style.display = 'none';
    }

    // Auto-close after 4 seconds if user doesn't click
    setTimeout(() => {
      closeLoginModal();
    }, 4000);
  </script>

  <?php unset($_SESSION['login_success']); ?>
<?php endif; ?>

<link rel="stylesheet" href="css\dashboard.css" />

<div class="dashboard-container">
    <h2>Welcome, <?= htmlspecialchars($userName) ?> 👋</h2>
    <p class="role-info">Role: <?= htmlspecialchars($userRole) ?></p>

    <div class="dashboard-sections">
        <?php if ($userRole === 'Pion'): ?>
            <!-- Pion-specific content -->
            <div class="card">
                <h3>📥 Submit New Letters</h3>
                <p>Submit new letters to the system with all required details.</p>
                <a href="letters/submit_letter.php" class="btn">Submit Now</a>
            </div>

            <div class="card">
                <h3>📦 View Assigned Letters</h3>
                <p>Manage your letters, assignments, and notifications.</p>
                <a href="letters/my_letters.php" class="btn">View Letters</a>
            </div>

        <?php elseif ($userRole === 'Secretary'): ?>
            <!-- Secretary-specific content -->
            <div class="card">
                <h3>📊 Track Letters</h3>
                <p>Monitor the progress of all letters globally with filtering options.</p>
                <a href="letters/track.php" class="btn">Track Now</a>
            </div>

            <div class="card">
                <h3>📝 Assign Letters</h3>
                <p>Manage letter assignments and view notifications.</p>
                <a href="letters/my_letters.php" class="btn">Assign Letters</a>
            </div>

            <div class="card">
                <h3>✏️ Update Letter Details</h3>
                <p>Modify incorrect or outdated letter information.</p>
                <a href="letters/update_letter.php" class="btn">Update Letters</a>
            </div>

            <div class="card">
                <h3>👔 Go to Director's</h3>
                <p>Access Director's system to perform Director's functionalities.</p>
                <a href="director_login.php" class="btn">Access Director</a>
            </div>

        <?php elseif ($userRole === 'Officer' || $userRole === 'Director' || $userRole === 'Deputy Registrar' || $userRole === 'Assistant Registrar' || $userRole === 'Deputy Bursor'): ?>
            <!-- Officer/Director/Other Officers-specific content -->
            <div class="card">
                <h3>📊 Track Letters</h3>
                <p>Monitor the progress of all letters globally with filtering options.</p>
                <a href="letters/track.php" class="btn">Track Now</a>
            </div>

            <div class="card">
                <h3>📝 Assign Letters</h3>
                <p>Manage letter assignments and view notifications.</p>
                <a href="letters/my_letters.php" class="btn">Assign Letters</a>
            </div>

            <div class="card">
                <h3>✏️ Update Letter Details</h3>
                <p>Modify incorrect or outdated letter information.</p>
                <a href="letters/update_letter.php" class="btn">Update Letters</a>
            </div>



        <?php else: ?>
            <p>No dashboard features defined for your role yet.</p>
        <?php endif; ?>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
