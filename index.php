<?php include 'includes/header.php'; ?>
<link rel="stylesheet" href="css/home.css">
<link rel="stylesheet" href="css/index.css">
<link href="https://fonts.googleapis.com/css2?family=Great+Vibes&family=Roboto:wght@400;700&display=swap" rel="stylesheet">


<section class="carousel" id="carousel">
  <div class="carousel-slide active">
    <img src="imgs/carousel1.jpg" alt="Tracking Efficiency">
    <div class="caption">Track Every Letter, Every Time</div>
  </div>
  <div class="carousel-slide">
    <img src="imgs/carousel2.jpg" alt="Seamless Assignment">
    <div class="caption">Instant Assignment to Relevant Staff</div>
  </div>
  <div class="carousel-slide">
    <img src="imgs/carousel3.jpg" alt="Stay Notified">
    <div class="caption">Real-Time Notifications for Unread Letters</div>
  </div>
  <div class="carousel-slide">
    <img src="imgs/carousel4.jpg" alt="Reports and Logs">
    <div class="caption">Generate Reports with Just One Click</div>
  </div>
</section>




<!-- Hero Banner Section -->
 <!--
<section class="hero-banner">
  <div class="hero-text">
    <h1>Letter Tracking System</h1>
  </div>
</section>
-->

<!-- Intro Content Section -->
<section class="intro">
  <div class="intro-content">
    <h2>Welcome to PGIS Letter Tracking</h2>
    <p>
      Our system provides a seamless and centralized solution to manage, route, and track official letters among PGIS staff. Ensure accountability, streamline workflows, and never lose track of important documents.
    </p>
    <p>
      PGIS Letter Tracking System helps you handle official correspondence with ease — assign, forward, and follow letters in real-time across departments. 
    </p>
    <!-- Add this inside your welcome or intro section -->
    <div class="welcome-cta">
    <p class="cta-text">
        🚀 <strong>Ready to begin?</strong><br>
        Click <span class="highlight">Register</span> or <span class="highlight">Sign In</span> below to access your dashboard.
    </p>

    <div class="cta-buttons">
        <a href="register.php" class="btn register-btn">Register</a>
        <a href="login.php" class="btn login-btn">Sign In</a>
    </div>
    </div>

  </div>
</section>

<script>
  let slides = document.querySelectorAll('.carousel-slide');
  let index = 0;

  function showNextSlide() {
    slides[index].classList.remove('active');
    index = (index + 1) % slides.length;
    slides[index].classList.add('active');
  }

  setInterval(showNextSlide, 4000); // 4 seconds per slide
</script>


<?php include 'includes/footer.php'; ?>

