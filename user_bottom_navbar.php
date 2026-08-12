<style>
    .user-footer {
        background: #111827;
        color: #f9fafb;
        padding: 50px 0 20px;
        margin-top: 60px;
    }

    .user-footer h5 {
        font-weight: 700;
        margin-bottom: 18px;
    }

    .user-footer p,
    .user-footer a,
    .user-footer li {
        color: #d1d5db;
        text-decoration: none;
        line-height: 1.9;
    }

    .user-footer a:hover {
        color: #ffffff;
    }

    .footer-links {
        list-style: none;
        padding: 0;
        margin: 0;
    }

    .footer-social a {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 40px;
        height: 40px;
        border-radius: 50%;
        background: rgba(255, 255, 255, 0.08);
        margin-right: 10px;
        transition: 0.3s ease;
    }

    .footer-social a:hover {
        background: #198754;
        transform: translateY(-2px);
    }

    .footer-bottom {
        border-top: 1px solid rgba(255, 255, 255, 0.1);
        margin-top: 30px;
        padding-top: 18px;
        text-align: center;
        font-size: 0.95rem;
    }
</style>

<footer class="user-footer">
    <div class="container">
        <div class="row g-4">
            <div class="col-lg-4 col-md-6">
                <h5>Pure Check Sydney</h5>
                <p>
                    Helping users understand ingredients, E-codes, and dietary suitability with a simple,
                    clear, and user-friendly experience.
                </p>
                <div class="footer-social mt-3">
                    <a href="#"><i class="fab fa-facebook-f"></i></a>
                    <a href="#"><i class="fab fa-instagram"></i></a>
                    <a href="#"><i class="fab fa-twitter"></i></a>
                    <a href="#"><i class="fab fa-linkedin-in"></i></a>
                </div>
            </div>

            <div class="col-lg-2 col-md-6">
                <h5>Quick Links</h5>
                <ul class="footer-links">
                    <li><a href="user_dashboard.php">Home</a></li>
                    <li><a href="products.php">Products</a></li>
                    <li><a href="contact.php">Contact Us</a></li>
                    <li><a href="login.php">Login</a></li>
                </ul>
            </div>

            <div class="col-lg-3 col-md-6">
                <h5>What You Can Check</h5>
                <ul class="footer-links">
                    <li><a href="search_ingredient.php">Ingredient Check</a></li>
                    <li><a href="search_ingredient.php">E-Code Check</a></li>
                    <li><a href="products.php">Product Listings</a></li>
                    <li><a href="contact.php">Support</a></li>
                </ul>
            </div>

            <div class="col-lg-3 col-md-6">
                <h5>Contact Info</h5>
                <p class="mb-1"><i class="fa-solid fa-location-dot me-2"></i>Sydney, Australia</p>
                <p class="mb-1"><i class="fa-solid fa-envelope me-2"></i>support@purechecksydney.com</p>
                <p class="mb-0"><i class="fa-solid fa-phone me-2"></i>+61 4XX XXX XXX</p>
            </div>
        </div>

        <div class="footer-bottom">
            <p class="mb-0">&copy; <?php echo date('Y'); ?> Pure Check Sydney. All Rights Reserved.</p>
        </div>
    </div>
</footer>
