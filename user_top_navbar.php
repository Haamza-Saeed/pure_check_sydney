<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/db.php';

$isLoggedIn = isset($_SESSION['user_id']);
$userName = $isLoggedIn ? ($_SESSION['user_name'] ?? 'User') : 'Guest';
$currentPage = basename($_SERVER['PHP_SELF']);

$userProfileImage = '';
$userHasProfileImage = false;

if ($isLoggedIn && !empty($_SESSION['user_id'])) {
    $stmt = $conn->prepare("SELECT profile_image FROM users WHERE id = ? LIMIT 1");

    if ($stmt) {
        $userId = (int) $_SESSION['user_id'];
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result && $row = $result->fetch_assoc()) {
            $profileImagePath = trim($row['profile_image'] ?? '');

            if ($profileImagePath !== '') {
                $absolutePath = __DIR__ . '/' . $profileImagePath;

                if (file_exists($absolutePath)) {
                    $userProfileImage = $profileImagePath;
                    $userHasProfileImage = true;
                }
            }
        }

        $stmt->close();
    }
}
?>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

<style>
    .user-navbar {
        background: #ffffff;
        box-shadow: 0 2px 12px rgba(0, 0, 0, 0.08);
        padding: 12px 0;
        z-index: 1050;
    }

    .user-navbar .navbar-brand {
        font-weight: 700;
        color: #198754 !important;
        font-size: 1.25rem;
        text-decoration: none;
    }

    .user-navbar .navbar-brand img {
        height: 42px;
        width: 42px;
        object-fit: cover;
        border-radius: 10px;
        margin-right: 10px;
    }

    .user-navbar .nav-link {
        color: #222 !important;
        font-weight: 500;
        margin: 0 6px;
        cursor: pointer;
    }

    .user-navbar .nav-link.active,
    .user-navbar .nav-link:hover {
        color: #198754 !important;
    }

    .user-navbar .btn-login,
    .user-navbar .btn-signup {
        font-weight: 600;
        border-radius: 10px;
        padding: 8px 18px;
        text-decoration: none;
        display: inline-block;
        transition: 0.3s ease;
    }

    .user-navbar .btn-login {
        border: 1px solid #198754;
        color: #198754;
        background: transparent;
    }

    .user-navbar .btn-login:hover {
        background: #198754;
        color: #fff;
    }

    .user-navbar .btn-signup {
        background: #198754;
        color: #fff;
        border: 1px solid #198754;
    }

    .user-navbar .btn-signup:hover {
        background: #157347;
        border-color: #157347;
        color: #fff;
    }

    .profile-toggle-btn {
        display: flex;
        align-items: center;
        gap: 10px;
        font-weight: 600;
        border: none;
        background: transparent;
        color: #222;
        padding: 8px 12px;
        border-radius: 10px;
    }

    .profile-toggle-btn:hover,
    .profile-toggle-btn:focus {
        background: #f1f8f4;
        color: #198754;
        box-shadow: none;
    }

    .profile-toggle-btn i {
        font-size: 1.4rem;
        color: #198754;
    }

    .profile-navbar-image {
        width: 34px;
        height: 34px;
        border-radius: 50%;
        object-fit: cover;
        border: 2px solid #d7efe1;
        background: #fff;
        flex-shrink: 0;
    }

    .profile-dropdown-header {
        display: flex;
        align-items: center;
        gap: 12px;
        padding: 8px 10px 12px;
    }

    .profile-dropdown-image {
        width: 46px;
        height: 46px;
        border-radius: 50%;
        object-fit: cover;
        border: 2px solid #d7efe1;
        background: #fff;
        flex-shrink: 0;
    }

    .profile-dropdown-icon {
        font-size: 2rem;
        color: #198754;
        line-height: 1;
    }

    .dropdown-menu {
        border: none;
        border-radius: 14px;
        box-shadow: 0 10px 25px rgba(0, 0, 0, 0.12);
        padding: 10px;
        min-width: 240px;
    }

    .dropdown-item,
    .dropdown-item-text {
        border-radius: 10px;
        padding: 10px 14px;
    }

    .dropdown-item:hover {
        background: #f1f8f4;
        color: #198754;
    }

    @media (max-width: 991px) {
        .user-navbar .navbar-nav {
            padding-top: 10px;
        }

        .user-navbar .nav-link,
        .user-navbar .btn-login,
        .user-navbar .btn-signup {
            margin-top: 8px;
        }

        .profile-toggle-btn {
            margin-top: 8px;
            justify-content: flex-start;
            width: 100%;
        }
    }
</style>

<nav class="navbar navbar-expand-lg navbar-light user-navbar sticky-top">
    <div class="container">
        <a class="navbar-brand nav-redirect d-flex align-items-center"
           href="user_dashboard.php"
           data-title="Going Home"
           data-text="Redirecting to the homepage...">
            <img src="assets/images/halal.png" alt="Halal Logo">
            <span>Pure Check Sydney</span>
        </a>

        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#userMainNavbar" aria-controls="userMainNavbar" aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="userMainNavbar">
            <ul class="navbar-nav ms-auto align-items-lg-center">
                <li class="nav-item">
                    <a class="nav-link nav-redirect <?php echo ($currentPage === 'user_dashboard.php') ? 'active' : ''; ?>"
                       href="user_dashboard.php"
                       data-title="Opening Home"
                       data-text="Taking you to the homepage...">Home</a>
                </li>

                <li class="nav-item">
                    <a class="nav-link nav-redirect <?php echo ($currentPage === 'products.php') ? 'active' : ''; ?>"
                       href="products.php"
                       data-title="Opening Products"
                       data-text="Loading products page...">Products</a>
                </li>

                <?php if ($isLoggedIn): ?>
                    <li class="nav-item">
                        <a class="nav-link nav-redirect <?php echo ($currentPage === 'search_ingredient.php') ? 'active' : ''; ?>"
                           href="search_ingredient.php"
                           data-title="Opening Search"
                           data-text="Taking you to ingredient search...">Search Ingredient</a>
                    </li>
                <?php endif; ?>

                <li class="nav-item">
                    <a class="nav-link nav-redirect <?php echo ($currentPage === 'contact.php') ? 'active' : ''; ?>"
                       href="contact.php"
                       data-title="Opening Contact Us"
                       data-text="Redirecting to contact page...">Contact Us</a>
                </li>

                <?php if (!$isLoggedIn): ?>
                    <li class="nav-item ms-lg-3 mt-2 mt-lg-0">
                        <a class="btn btn-login nav-redirect"
                           href="login.php"
                           data-title="Opening Login"
                           data-text="Redirecting to login page...">Login</a>
                    </li>
                    <li class="nav-item ms-lg-2 mt-2 mt-lg-0">
                        <a class="btn btn-signup nav-redirect"
                           href="signup.php"
                           data-title="Opening Sign Up"
                           data-text="Redirecting to registration page...">Sign Up</a>
                    </li>
                <?php else: ?>
                    <li class="nav-item dropdown ms-lg-3 mt-2 mt-lg-0">
                        <button class="profile-toggle-btn dropdown-toggle"
                                type="button"
                                id="userProfileDropdown"
                                data-bs-toggle="dropdown"
                                aria-expanded="false">

                            <?php if ($userHasProfileImage): ?>
                                <img src="<?php echo htmlspecialchars($userProfileImage); ?>" alt="Profile" class="profile-navbar-image">
                            <?php else: ?>
                                <i class="fa-solid fa-circle-user"></i>
                            <?php endif; ?>

                            <span><?php echo htmlspecialchars($userName); ?></span>
                        </button>

                        <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="userProfileDropdown">
                            <li>
                                <div class="profile-dropdown-header">
                                    <?php if ($userHasProfileImage): ?>
                                        <img src="<?php echo htmlspecialchars($userProfileImage); ?>" alt="Profile" class="profile-dropdown-image">
                                    <?php else: ?>
                                        <i class="fa-solid fa-circle-user profile-dropdown-icon"></i>
                                    <?php endif; ?>

                                    <div>
                                        <div class="fw-bold text-success"><?php echo htmlspecialchars($userName); ?></div>
                                    </div>
                                </div>
                            </li>

                            <li><hr class="dropdown-divider"></li>

                            <li>
                                <a class="dropdown-item nav-redirect"
                                   href="profile.php"
                                   data-title="Opening Profile"
                                   data-text="Redirecting to your profile...">
                                    <i class="fa-regular fa-user me-2"></i>Profile
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item text-danger nav-redirect"
                                   href="logout.php"
                                   data-title="Logging Out"
                                   data-text="Signing you out...">
                                    <i class="fa-solid fa-right-from-bracket me-2"></i>Logout
                                </a>
                            </li>
                        </ul>
                    </li>
                <?php endif; ?>
            </ul>
        </div>
    </div>
</nav>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const redirectLinks = document.querySelectorAll('.nav-redirect');

    redirectLinks.forEach(function (link) {
        link.addEventListener('click', function (e) {
            const href = this.getAttribute('href');

            if (!href || href === '#' || href.startsWith('javascript:')) {
                return;
            }

            e.preventDefault();

            const title = this.getAttribute('data-title') || 'Loading';
            const text = this.getAttribute('data-text') || 'Redirecting...';

            Swal.fire({
                title: title,
                text: text,
                icon: 'success',
                timer: 900,
                showConfirmButton: false,
                allowOutsideClick: false,
                allowEscapeKey: false,
                didOpen: () => {
                    Swal.showLoading();
                }
            });

            setTimeout(function () {
                window.location.href = href;
            }, 900);
        });
    });
});
</script>