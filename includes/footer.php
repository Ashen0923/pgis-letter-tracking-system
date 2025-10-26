<style>
  footer {
    background: #2c3e50;
    color: #ecf0f1;
    padding: 30px 20px;
    font-size: 14px;
    margin-top: 0px;
    width: 100%;
  }

 

  .footer-container {
    max-width: 1200px;
    margin: auto;
    display: flex;
    flex-wrap: wrap;
    justify-content: space-between;
    gap: 20px;
  }

  .footer-column {
    flex: 1 1 200px;
  }

  .footer-column h4 {
    font-size: 16px;
    margin-bottom: 10px;
    color: #C6FF00;
  }

  .footer-column p {
    line-height: 1.6;
    text-align: left;
  }

  .footer-column a {
    color: #bdc3c7;
    text-decoration: none;
    display: block;
    margin-bottom: 6px;
  }

  .footer-column a:hover {
    color: #C6FF00;
    text-decoration: underline;
  }

  .footer-bottom {
    text-align: center;
    margin-top: 30px;
    border-top: 1px solid #7f8c8d;
    padding-top: 10px;
    font-size: 13px;
    color: #aaa;
  }

  .social-icons a {
    display: inline-block;
    margin-right: 15px;
    color: #ecf0f1;
    font-size: 20px;
    transition: color 0.3s;
  }

  .social-icons a:hover {
    color: #C6FF00;
  }

  @media (max-width: 768px) {
    .footer-container {
      flex-direction: column;
      text-align: center;
    }

    .footer-column {
      margin-bottom: 20px;
    }

    .footer-column p {
      text-align: center;
    }
  }
</style>

<footer>
  <div class="footer-container">
    <!-- University Info -->
    <div class="footer-column">
      <h4>University Info</h4>
      <p>
        Postgraduate Institute of Science (PGIS)<br>
        University of Peradeniya,<br>
        Peradeniya, Sri Lanka.
      </p>
    </div>

    <!-- Quick Links -->
    <div class="footer-column">
      <h4>Quick Links</h4>
      <a href="about.php">About</a>
      <a href="help.php">Help</a>
      <a href="contact.php">Contact</a>
    </div>

    <!-- Social Media -->
    <div class="footer-column">
      <h4>Follow Us</h4>
      <div class="social-icons">
        <a href="#" title="Facebook"><i class="fab fa-facebook-f"></i></a>
        <a href="#" title="LinkedIn"><i class="fab fa-linkedin-in"></i></a>
        <a href="#" title="Twitter"><i class="fab fa-twitter"></i></a>
        <a href="#" title="YouTube"><i class="fab fa-youtube"></i></a>
      </div>
    </div>
  </div>

  <div class="footer-bottom">
    &copy; <?= date('Y') ?> PGIS Letter Tracking System | Developed for University of Peradeniya
  </div>
</footer>

<!-- FontAwesome CDN -->
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" />

