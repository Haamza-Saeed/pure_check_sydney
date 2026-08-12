<?php
session_start();

require_once __DIR__ . '/db.php';

$errors = [];
$email = '';

if (isset($_SESSION['user_id'])) {
    if (isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'admin') {
        header('Location: admin_dashboard.php');
    } else {
        header('Location: user_dashboard.php');
    }
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($email === '') {
        $errors[] = 'Email address is required.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address.';
    }

    if ($password === '') {
        $errors[] = 'Password is required.';
    }

    if (empty($errors)) {
        $sql = 'SELECT id, full_name, email, password, role, approval_status FROM users WHERE email = ? LIMIT 1';
        $stmt = $conn->prepare($sql);

        if ($stmt) {
            $stmt->bind_param('s', $email);
            $stmt->execute();
            $result = $stmt->get_result();

            if ($result && $result->num_rows === 1) {
                $user = $result->fetch_assoc();

                if (password_verify($password, $user['password'])) {
                    $approvalStatus = strtolower(trim($user['approval_status'] ?? 'pending'));

                    if ($approvalStatus !== 'approved') {
                        if ($approvalStatus === 'pending') {
                            $errors[] = 'Your account is waiting for admin approval. Please wait until the admin approves your account.';
                        } elseif ($approvalStatus === 'rejected') {
                            $errors[] = 'Your account has been rejected by the admin. Please contact support or admin.';
                        } else {
                            $errors[] = 'Your account is not approved yet. Please contact admin.';
                        }
                    } else {
                        session_regenerate_id(true);

                        $_SESSION['user_id'] = $user['id'];
                        $_SESSION['user_name'] = $user['full_name'];
                        $_SESSION['user_email'] = $user['email'];
                        $_SESSION['user_role'] = strtolower(trim($user['role']));

                        $_SESSION['login_success_swal'] = 'Welcome back, ' . $user['full_name'] . '!';

                        if ($_SESSION['user_role'] === 'admin') {
                            header('Location: admin_dashboard.php');
                        } else {
                            header('Location: user_dashboard.php');
                        }
                        exit();
                    }
                } else {
                    $errors[] = 'Invalid email or password.';
                }
            } else {
                $errors[] = 'Invalid email or password.';
            }

            $stmt->close();
        } else {
            $errors[] = 'Something went wrong while processing your login.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Pure Check Sydney</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            min-height: 100vh;
            font-family: 'Inter', Arial, sans-serif;
            background: linear-gradient(135deg, #dff5e8 0%, #edf9f1 100%);
        }

        .login-page {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 40px 20px;
        }

        .login-shell {
            width: 100%;
            max-width: 1220px;
            min-height: 760px;
            background: #f8fdf9;
            border-radius: 34px;
            overflow: hidden;
            box-shadow: 0 25px 70px rgba(17, 63, 38, 0.14);
        }

        .login-left {
            background: #f8fdf9;
            padding: 48px 56px 36px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            min-height: 760px;
        }

        .login-topbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 22px;
        }

        .back-btn {
            width: 46px;
            height: 46px;
            border-radius: 50%;
            border: 1px solid #dcefe3;
            background: #ffffff;
            color: #1d1d1f;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            text-decoration: none;
            transition: 0.25s ease;
            box-shadow: 0 3px 8px rgba(0,0,0,0.03);
        }

        .back-btn:hover {
            background: #eaf8ef;
            color: #198754;
        }

        .top-signup-text {
            font-size: 16px;
            color: #2f2f39;
        }

        .top-signup-text a {
            color: #198754;
            font-weight: 700;
            text-decoration: none;
            border-bottom: 1px solid #cfe8d7;
            padding-bottom: 1px;
        }

        .top-signup-text a:hover {
            color: #146c43;
        }

        .form-area {
            max-width: 430px;
            width: 100%;
            margin: 0 auto;
        }

        .form-area h1 {
            font-size: 64px;
            line-height: 1;
            font-weight: 800;
            color: #0b3b22;
            margin-bottom: 14px;
            letter-spacing: -1.5px;
        }

        .form-area .sub-text {
            color: #9aad9f;
            font-size: 20px;
            margin-bottom: 34px;
        }

        .curved-arrow {
            position: absolute;
            right: 90px;
            top: 8px;
            font-size: 48px;
            color: #198754;
            opacity: 0.8;
            transform: rotate(15deg);
        }

        .form-header-wrap {
            position: relative;
            margin-bottom: 10px;
        }

        .field-group {
            margin-bottom: 24px;
        }

        .field-wrap {
            position: relative;
            border-bottom: 1px solid #d8e7dc;
            padding-bottom: 10px;
        }

        .field-wrap input {
            width: 100%;
            border: none;
            outline: none;
            background: transparent;
            padding: 10px 40px 10px 36px;
            font-size: 18px;
            color: #1c1d28;
        }

        .field-wrap input::placeholder {
            color: #9ea3b4;
        }

        .field-icon-left {
            position: absolute;
            left: 2px;
            top: 50%;
            transform: translateY(-50%);
            color: #a2b4a8;
            font-size: 18px;
        }

        .field-icon-right {
            position: absolute;
            right: 2px;
            top: 50%;
            transform: translateY(-50%);
            color: #42c878;
            font-size: 18px;
        }

        .field-icon-toggle {
            position: absolute;
            right: 2px;
            top: 50%;
            transform: translateY(-50%);
            color: #2e3142;
            font-size: 16px;
            cursor: pointer;
        }

        .remember-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-top: 22px;
            margin-bottom: 28px;
            gap: 12px;
            flex-wrap: wrap;
        }

        .remember-row .form-check-label {
            color: #5c6374;
            font-size: 15px;
        }

        .forgot-link {
            color: #198754;
            font-weight: 600;
            text-decoration: none;
        }

        .forgot-link:hover {
            color: #146c43;
        }

        .login-bottom-row {
            display: flex;
            align-items: center;
            gap: 18px;
            margin-top: 20px;
        }

        .login-btn {
            min-width: 220px;
            height: 58px;
            border: none;
            border-radius: 999px;
            background: linear-gradient(90deg, #198754, #157347);
            color: #fff;
            font-size: 21px;
            font-weight: 700;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 16px;
            box-shadow: 0 12px 30px rgba(25, 135, 84, 0.25);
            transition: 0.25s ease;
        }

        .login-btn:hover {
            transform: translateY(-1px);
            background: linear-gradient(90deg, #157347, #12663b);
        }

        .login-btn .arrow-box {
            width: 34px;
            height: 34px;
            border-radius: 50%;
            background: rgba(255,255,255,0.18);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 14px;
        }

        .login-right {
            position: relative;
            overflow: hidden;
            min-height: 760px;
            background:
                radial-gradient(circle at 75% 18%, rgba(255,255,255,0.08) 0, rgba(255,255,255,0.08) 18%, transparent 18%),
                linear-gradient(135deg, #0f5132 0%, #198754 42%, #2fb36f 100%);
        }

        .shape-top {
            position: absolute;
            top: -22px;
            left: -10px;
            width: 360px;
            height: 120px;
            background: #0f5132;
            border-bottom-right-radius: 64px;
            transform: skewX(12deg);
        }

        .shape-mid {
            position: absolute;
            top: 116px;
            right: -70px;
            width: 360px;
            height: 170px;
            background: rgba(255,255,255,0.05);
            border-radius: 28px;
            transform: rotate(-12deg);
        }

        .shape-bottom {
            position: absolute;
            bottom: -55px;
            left: 34px;
            width: 420px;
            height: 260px;
            background: linear-gradient(135deg, rgba(135, 232, 173, 0.8), rgba(82, 194, 132, 0.75));
            clip-path: polygon(18% 0%, 100% 0%, 82% 100%, 0% 100%);
            border-radius: 28px;
        }

        .info-card-small,
        .info-card-large,
        .social-float {
            position: absolute;
            background: #ffffff;
            border-radius: 28px;
            box-shadow: 0 18px 40px rgba(20, 27, 79, 0.16);
        }

        .info-card-small {
            width: 220px;
            height: 350px;
            top: 150px;
            left: 92px;
            padding: 28px 26px;
        }

        .info-card-small .label {
            font-size: 16px;
            color: #ff9b3f;
            font-weight: 600;
            margin-bottom: 8px;
        }

        .info-card-small .number {
            font-size: 28px;
            color: #131523;
            font-weight: 800;
            margin-bottom: 48px;
        }

        .chart-circle {
            width: 62px;
            height: 62px;
            border-radius: 50%;
            background: #0f5132;
            color: #fff;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 24px;
            font-weight: 700;
            font-size: 21px;
        }

        .wave-line {
            width: 100%;
            height: 70px;
            position: relative;
        }

        .wave-line svg {
            width: 100%;
            height: 100%;
        }

        .social-float {
            width: 86px;
            height: 86px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 42px;
        }

        .social-float.instagram {
            top: 205px;
            right: 128px;
            color: #f56040;
        }

        .social-float.tiktok {
            top: 390px;
            right: 72px;
            color: #111;
            font-size: 40px;
        }

        .info-card-large {
            width: 420px;
            min-height: 205px;
            right: 52px;
            bottom: 122px;
            padding: 34px 34px 28px;
        }

        .info-lines {
            width: 120px;
        }

        .info-line {
            height: 10px;
            border-radius: 8px;
            background: #ececf3;
            margin-bottom: 18px;
        }

        .info-line:first-child {
            background: #198754;
            width: 78px;
        }

        .info-line:nth-child(2) { width: 108px; }
        .info-line:nth-child(3) { width: 88px; }
        .info-line:nth-child(4) { width: 72px; }

        .large-card-content {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 28px;
        }

        .key-icon {
            font-size: 34px;
            color: #ff9b3f;
            margin-bottom: 12px;
        }

        .large-card-text h3 {
            font-size: 22px;
            font-weight: 800;
            color: #171a2c;
            margin-bottom: 12px;
        }

        .large-card-text p {
            color: #9398a9;
            line-height: 1.7;
            font-size: 16px;
            margin: 0;
        }

        @media (max-width: 1199px) {
            .login-shell {
                max-width: 1020px;
            }

            .login-left {
                padding: 42px 40px 34px;
            }

            .form-area h1 {
                font-size: 52px;
            }

            .info-card-large {
                width: 360px;
                right: 36px;
            }

            .info-card-small {
                left: 60px;
            }
        }

        @media (max-width: 991px) {
            .login-shell {
                min-height: auto;
            }

            .login-left,
            .login-right {
                min-height: auto;
            }

            .login-right {
                min-height: 520px;
            }

            .form-area {
                max-width: 100%;
            }

            .form-area h1 {
                font-size: 48px;
            }

            .login-left {
                padding: 34px 26px 28px;
            }

            .login-right {
                border-top: 1px solid rgba(255,255,255,0.1);
            }

            .info-card-small {
                top: 80px;
                left: 38px;
                width: 190px;
                height: 300px;
            }

            .info-card-large {
                width: 320px;
                right: 28px;
                bottom: 70px;
            }

            .social-float.instagram {
                right: 72px;
                top: 138px;
            }

            .social-float.tiktok {
                right: 34px;
                top: 306px;
            }
        }

        @media (max-width: 767px) {
            body {
                background: linear-gradient(135deg, #dff5e8 0%, #edf9f1 100%);
            }

            .login-page {
                padding: 18px;
            }

            .login-shell {
                border-radius: 24px;
            }

            .login-left {
                min-height: auto;
                padding: 26px 20px;
            }

            .login-right {
                display: none;
            }

            .login-topbar {
                flex-direction: column;
                align-items: flex-start;
                gap: 12px;
            }

            .form-area h1 {
                font-size: 42px;
            }

            .form-area .sub-text {
                font-size: 16px;
            }

            .login-bottom-row {
                flex-wrap: wrap;
            }

            .login-btn {
                width: 100%;
                min-width: 100%;
            }
        }
    </style>
</head>
<body>

<div class="login-page">
    <div class="login-shell">
        <div class="row g-0 h-100">
            <div class="col-lg-6">
                <div class="login-left">
                    <div>
                        <div class="login-topbar">
                            <a href="user_dashboard.php" class="back-btn redirect-link" data-title="Going Back" data-text="Taking you back...">
                                <i class="fa-solid fa-arrow-left"></i>
                            </a>

                            <div class="top-signup-text">
                                New here? <a href="signup.php" class="redirect-link" data-title="Opening Sign Up" data-text="Redirecting to signup page...">Create account</a>
                            </div>
                        </div>

                        <div class="form-area">
                            <div class="form-header-wrap">
                                <h1>Login</h1>
                                <div class="sub-text">Access your Pure Check Sydney account</div>
                                <div class="curved-arrow">↶</div>
                            </div>

                            <form method="POST" action="" id="loginForm" novalidate>
                                <div class="field-group">
                                    <div class="field-wrap">
                                        <span class="field-icon-left">
                                            <i class="fa-regular fa-envelope"></i>
                                        </span>
                                        <input
                                            type="email"
                                            id="email"
                                            name="email"
                                            value="<?php echo htmlspecialchars($email); ?>"
                                            placeholder="Enter your email address"
                                        >
                                        <span class="field-icon-right" id="emailCheck">
                                            <i class="fa-regular fa-circle"></i>
                                        </span>
                                    </div>
                                </div>

                                <div class="field-group">
                                    <div class="field-wrap">
                                        <span class="field-icon-left">
                                            <i class="fa-solid fa-lock"></i>
                                        </span>
                                        <input
                                            type="password"
                                            id="password"
                                            name="password"
                                            placeholder="Enter password"
                                        >
                                        <span class="field-icon-toggle" onclick="togglePassword('password', 'togglePassIcon')">
                                            <i class="fa-regular fa-eye-slash" id="togglePassIcon"></i>
                                        </span>
                                    </div>
                                </div>

                                <div class="remember-row">
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" id="remember_me" name="remember_me">
                                        <label class="form-check-label" for="remember_me">Remember me</label>
                                    </div>

                                    <a href="#" class="forgot-link">Forgot Password?</a>
                                </div>

                                <div class="login-bottom-row">
                                    <button type="submit" class="login-btn">
                                        Login
                                        <span class="arrow-box">
                                            <i class="fa-solid fa-arrow-right"></i>
                                        </span>
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-6">
                <div class="login-right">
                    <div class="shape-top"></div>
                    <div class="shape-mid"></div>
                    <div class="shape-bottom"></div>

                    <div class="info-card-small">
                        <div class="label">Secure</div>
                        <div class="number">Login</div>

                        <div class="chart-circle">
                            <i class="fa-solid fa-shield-halved"></i>
                        </div>

                        <div class="wave-line">
                            <svg viewBox="0 0 240 80" fill="none" xmlns="http://www.w3.org/2000/svg">
                                <path d="M10 45 C30 10, 50 10, 70 45 C90 80, 110 80, 130 45 C150 10, 170 10, 190 45 C210 80, 225 20, 235 40"
                                      stroke="#f3a127" stroke-width="7" stroke-linecap="round"/>
                                <path d="M120 45 C135 70, 150 70, 165 45"
                                      stroke="#198754" stroke-width="7" stroke-linecap="round"/>
                            </svg>
                        </div>
                    </div>

                    <div class="social-float instagram">
                        <i class="fa-brands fa-instagram"></i>
                    </div>

                    <div class="social-float tiktok">
                        <i class="fa-brands fa-tiktok"></i>
                    </div>

                    <div class="info-card-large">
                        <div class="large-card-content">
                            <div class="info-lines">
                                <div class="info-line"></div>
                                <div class="info-line"></div>
                                <div class="info-line"></div>
                                <div class="info-line"></div>
                            </div>

                            <div class="large-card-text">
                                <div class="key-icon">
                                    <i class="fa-regular fa-key"></i>
                                </div>
                                <h3>Welcome back</h3>
                                <p>
                                    Log in securely and continue exploring ingredients, E-codes,
                                    and trusted product information on Pure Check Sydney.
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
     </div>
</div>

<script>
    const loginForm = document.getElementById('loginForm');
    const emailInput = document.getElementById('email');
    const passwordInput = document.getElementById('password');

    function togglePassword(fieldId, iconId) {
        const field = document.getElementById(fieldId);
        const icon = document.getElementById(iconId);

        if (field.type === 'password') {
            field.type = 'text';
            icon.className = 'fa-regular fa-eye';
        } else {
            field.type = 'password';
            icon.className = 'fa-regular fa-eye-slash';
        }
    }

    function setCheckIcon(input, iconHolderId) {
        const iconHolder = document.getElementById(iconHolderId);
        if (!iconHolder) return;

        if (input.value.trim() !== '') {
            iconHolder.innerHTML = '<i class="fa-solid fa-circle-check"></i>';
            iconHolder.style.color = '#198754';
        } else {
            iconHolder.innerHTML = '<i class="fa-regular fa-circle"></i>';
            iconHolder.style.color = '#c5c9d6';
        }
    }

    function showErrorAlert(messages) {
        if (!messages || !messages.length) return;

        const errorList = messages.map(function(message) {
            return '<li style="margin-bottom:8px;">' + message + '</li>';
        }).join('');

        Swal.fire({
            icon: 'error',
            title: 'Login Error',
            html: '<ul style="text-align:left; padding-left:20px; margin:0;">' + errorList + '</ul>',
            confirmButtonText: 'OK'
        });
    }

    emailInput.addEventListener('input', function () {
        setCheckIcon(this, 'emailCheck');
    });

    document.querySelectorAll('.redirect-link').forEach(function(link) {
        link.addEventListener('click', function(e) {
            e.preventDefault();

            const href = this.getAttribute('href');
            const title = this.getAttribute('data-title') || 'Loading';
            const text = this.getAttribute('data-text') || 'Redirecting...';

            Swal.fire({
                title: title,
                text: text,
                allowOutsideClick: false,
                allowEscapeKey: false,
                showConfirmButton: false,
                timer: 1800,
                didOpen: () => {
                    Swal.showLoading();
                }
            });

            setTimeout(function() {
                window.location.href = href;
            }, 1800);
        });
    });

    if (loginForm) {
        loginForm.addEventListener('submit', function (e) {
            const email = emailInput.value.trim();
            const password = passwordInput.value;

            const clientErrors = [];

            if (!email) {
                clientErrors.push('Email address is required.');
            } else if (!/^\S+@\S+\.\S+$/.test(email)) {
                clientErrors.push('Please enter a valid email address.');
            }

            if (!password) {
                clientErrors.push('Password is required.');
            }

            if (clientErrors.length > 0) {
                e.preventDefault();
                showErrorAlert(clientErrors);
                return;
            }

            Swal.fire({
                title: 'Logging In',
                text: 'Please wait while we log you in...',
                allowOutsideClick: false,
                allowEscapeKey: false,
                showConfirmButton: false,
                didOpen: () => {
                    Swal.showLoading();
                }
            });
        });
    }

    setCheckIcon(emailInput, 'emailCheck');
</script>

<?php if (!empty($errors)): ?>
<script>
    document.addEventListener('DOMContentLoaded', function () {
        showErrorAlert(<?php echo json_encode(array_values($errors)); ?>);
    });
</script>
<?php endif; ?>

<?php if (isset($_SESSION['signup_success_swal'])): ?>
<script>
    document.addEventListener('DOMContentLoaded', function () {
        Swal.fire({
            icon: 'success',
            title: 'Account Created',
            text: <?php echo json_encode($_SESSION['signup_success_swal']); ?>
        });
    });
</script>
<?php unset($_SESSION['signup_success_swal']); endif; ?>

</body>
</html>