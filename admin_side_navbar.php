<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$adminName = $_SESSION['user_name'] ?? 'Admin';
$currentPage = basename($_SERVER['PHP_SELF']);
?>

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

<style>
    :root {
        --sidebar-top: #2f537f;
        --sidebar-mid: #3f6796;
        --sidebar-bottom: #5c83b5;

        --sidebar-text: #f8fbff;
        --sidebar-soft-text: rgba(248, 251, 255, 0.78);

        --glass: rgba(255, 255, 255, 0.12);
        --glass-strong: rgba(255, 255, 255, 0.18);
        --glass-border: rgba(255, 255, 255, 0.14);

        --active-bg: rgba(255, 255, 255, 0.16);
        --active-shadow: 0 10px 25px rgba(18, 40, 70, 0.18);

        --logout-bg: rgba(220, 76, 100, 0.20);
        --logout-border: rgba(255, 160, 160, 0.28);
        --logout-hover: rgba(220, 76, 100, 0.32);

        --icon-soft: rgba(255, 255, 255, 0.18);
    }

    .admin-sidebar {
        position: fixed;
        top: 0;
        left: 0;
        width: 270px;
        height: 100vh;
        color: var(--sidebar-text);
        padding: 24px 18px;
        z-index: 1100;
        overflow-y: auto;
        background:
            radial-gradient(circle at top left, rgba(255,255,255,0.10), transparent 24%),
            radial-gradient(circle at bottom right, rgba(255,255,255,0.08), transparent 22%),
            linear-gradient(180deg, var(--sidebar-top) 0%, var(--sidebar-mid) 52%, var(--sidebar-bottom) 100%);
        box-shadow: 10px 0 28px rgba(36, 58, 88, 0.14);
        border-right: 1px solid rgba(255,255,255,0.08);
    }

    .admin-brand {
        display: flex;
        align-items: center;
        gap: 12px;
        margin-bottom: 28px;
        text-decoration: none;
        color: var(--sidebar-text);
    }

    .admin-brand .logo-box {
        width: 52px;
        height: 52px;
        border-radius: 16px;
        background: var(--glass-strong);
        border: 1px solid var(--glass-border);
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 22px;
        box-shadow: 0 10px 22px rgba(16, 33, 58, 0.12);
        overflow: hidden;
    }

    .admin-brand .logo-box img {
        width: 100%;
        height: 100%;
        object-fit: cover;
    }

    .admin-brand .brand-text {
        font-size: 20px;
        font-weight: 800;
        line-height: 1.15;
        letter-spacing: -0.2px;
    }

    .admin-profile {
        background: var(--glass);
        border: 1px solid var(--glass-border);
        border-radius: 20px;
        padding: 16px 16px 18px;
        margin-bottom: 28px;
        box-shadow: inset 0 1px 0 rgba(255,255,255,0.06);
        backdrop-filter: blur(8px);
    }

    .admin-profile .small-text {
        font-size: 13px;
        color: var(--sidebar-soft-text);
    }

    .admin-profile .name {
        font-size: 22px;
        font-weight: 800;
        margin-top: 8px;
        color: var(--sidebar-text);
        word-break: break-word;
    }

    .admin-menu-title {
        font-size: 12px;
        text-transform: uppercase;
        letter-spacing: 1.8px;
        color: var(--sidebar-soft-text);
        margin-bottom: 14px;
        padding-left: 10px;
        font-weight: 700;
    }

    .admin-menu {
        list-style: none;
        padding: 0;
        margin: 0;
    }

    .admin-menu li {
        margin-bottom: 8px;
    }

    .admin-menu a {
        display: flex;
        align-items: center;
        gap: 12px;
        color: var(--sidebar-text);
        text-decoration: none;
        padding: 13px 14px;
        border-radius: 16px;
        transition: 0.25s ease;
        font-weight: 700;
        border: 1px solid transparent;
    }

    .admin-menu a i {
        width: 22px;
        text-align: center;
        font-size: 17px;
    }

    .admin-menu a:hover,
    .admin-menu a.active {
        background: var(--active-bg);
        color: var(--sidebar-text);
        transform: translateX(3px);
        border-color: rgba(255,255,255,0.12);
        box-shadow: var(--active-shadow);
    }

    .menu-icon-wrap {
        width: 34px;
        height: 34px;
        border-radius: 11px;
        background: var(--icon-soft);
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }

    .logout-wrap {
        margin-top: 28px;
    }

    .logout-link {
        width: 100%;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 10px;
        color: #fff;
        text-decoration: none;
        background: var(--logout-bg);
        border: 1px solid var(--logout-border);
        padding: 13px 16px;
        border-radius: 16px;
        font-weight: 800;
        transition: 0.25s ease;
        box-shadow: 0 10px 22px rgba(70, 20, 20, 0.12);
    }

    .logout-link:hover {
        background: var(--logout-hover);
        color: #fff;
        transform: translateY(-1px);
    }

    .logout-link i {
        font-size: 15px;
    }

    @media (max-width: 991px) {
        .admin-sidebar {
            position: relative;
            width: 100%;
            height: auto;
            border-right: none;
        }
    }
</style>

<aside class="admin-sidebar">
    <a href="admin_dashboard.php"
       class="admin-brand redirect-link"
       data-title="Opening Dashboard"
       data-text="Loading admin dashboard...">
        <div class="logo-box">
            <!-- Later you can replace this icon with your own image -->
            <!-- Example: <img src="assets/images/admin-logo.png" alt="Admin Logo"> -->
            <i class="fa-solid fa-shield-halved"></i>
        </div>
        <div class="brand-text">Pure Check<br>Admin</div>
    </a>

    <div class="admin-profile">
        <div class="small-text">Logged in as</div>
        <div class="name"><?php echo htmlspecialchars($adminName); ?></div>
    </div>

    <div class="admin-menu-title">Main Menu</div>
    <ul class="admin-menu">
        <li>
            <a href="admin_dashboard.php"
               class="redirect-link <?php echo $currentPage === 'admin_dashboard.php' ? 'active' : ''; ?>"
               data-title="Opening Dashboard"
               data-text="Loading admin dashboard...">
                <span class="menu-icon-wrap"><i class="fa-solid fa-house"></i></span>
                <span>Home</span>
            </a>
        </li>

        <li>
            <a href="manage_users.php"
               class="redirect-link <?php echo $currentPage === 'manage_users.php' ? 'active' : ''; ?>"
               data-title="Opening Manage Users"
               data-text="Loading user approvals and user management...">
                <span class="menu-icon-wrap"><i class="fa-solid fa-users-gear"></i></span>
                <span>Manage Users</span>
            </a>
        </li>

        <li>
            <a href="add_product.php"
               class="redirect-link <?php echo $currentPage === 'add_product.php' ? 'active' : ''; ?>"
               data-title="Opening Add Products"
               data-text="Loading add product page...">
                <span class="menu-icon-wrap"><i class="fa-solid fa-square-plus"></i></span>
                <span>Add Products</span>
            </a>
        </li>

        <li>
            <a href="manage_products.php"
               class="redirect-link <?php echo $currentPage === 'manage_products.php' ? 'active' : ''; ?>"
               data-title="Opening Manage Products"
               data-text="Loading product management...">
                <span class="menu-icon-wrap"><i class="fa-solid fa-boxes-stacked"></i></span>
                <span>Manage Products</span>
            </a>
        </li>

        <li>
            <a href="manage_contacts.php"
               class="redirect-link <?php echo $currentPage === 'manage_contacts.php' ? 'active' : ''; ?>"
               data-title="Opening Manage Contacts"
               data-text="Loading contact messages...">
                <span class="menu-icon-wrap"><i class="fa-solid fa-envelope-open-text"></i></span>
                <span>Manage Contacts</span>
            </a>
        </li>
    </ul>

    <div class="logout-wrap">
        <a href="logout.php"
           class="logout-link redirect-link"
           data-title="Logging Out"
           data-text="Signing you out securely...">
            <i class="fa-solid fa-arrow-right-from-bracket"></i>
            <span>Logout</span>
        </a>
    </div>
</aside>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const redirectLinks = document.querySelectorAll('.admin-sidebar .redirect-link');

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