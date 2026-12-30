</main>

<footer class="main-footer" id="footer">
    <div class="container footer-content">

        <div class="footer-brand">
            <a href="<?= e(url()) ?>" class="logo footer-logo">
                Ethio<span>Hire</span>
            </a>

            <p>
                Connecting talented people with amazing
                career opportunities in Ethiopia and worldwide.
            </p>
        </div>

        <div class="footer-links">
            <h3>Quick Links</h3>
            <a href="<?= e(url()) ?>">Home</a>
            <a href="<?= e(url('index.php#jobs')) ?>">Find Jobs</a>
            <a href="<?= e(url('index.php#companies')) ?>">Employers</a>
            <a href="<?= e(url('index.php#about')) ?>">About Us</a>
        </div>

        <div class="footer-links">
            <h3>Contact</h3>
            <p>Ethiopia</p>
            <p>support@ethiohire.com</p>
        </div>

    </div>

    <div class="footer-bottom">
        <p>
            &copy; <?= date('Y') ?> EthioHire.
            All rights reserved.
        </p>
    </div>
</footer>

<script src="<?= e(url('assets/js/main.js')) ?>"></script>

</body>

</html>