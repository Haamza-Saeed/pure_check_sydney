<?php
session_start();

require_once __DIR__ . '/db.php';

$errors = [];
$full_name = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $full_name = trim($_POST['full_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    if ($full_name === '') {
        $errors[] = 'Full name is required.';
    } elseif (!preg_match("/^[A-Za-z\s]+$/", $full_name)) {
        $errors[] = 'Full name can only contain letters and spaces.';
    }

    if ($email === '') {
        $errors[] = 'Email address is required.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address.';
    }

    if ($password === '') {
        $errors[] = 'Password is required.';
    } elseif (strlen($password) < 8) {
        $errors[] = 'Password must be at least 8 characters long.';
    } elseif (!preg_match('/[A-Z]/', $password) || !preg_match('/[a-z]/', $password)) {
        $errors[] = 'Password must contain both uppercase and lowercase letters.';
    } elseif (!preg_match('/[0-9]|[^A-Za-z0-9]/', $password)) {
        $errors[] = 'Password must contain at least one number or symbol.';
    }

    if ($confirm_password === '') {
        $errors[] = 'Please confirm your password.';
    } elseif ($password !== $confirm_password) {
        $errors[] = 'Password and confirm password do not match.';
    }

    if (empty($errors)) {
        $checkSql = 'SELECT id FROM users WHERE email = ? LIMIT 1';
        $checkStmt = $conn->prepare($checkSql);

        if ($checkStmt) {
            $checkStmt->bind_param('s', $email);
            $checkStmt->execute();
            $checkResult = $checkStmt->get_result();

            if ($checkResult && $checkResult->num_rows > 0) {
                $errors[] = 'This email is already registered.';
            }

            $checkStmt->close();
        } else {
            $errors[] = 'Something went wrong while checking the email.';
        }
    }

    if (empty($errors)) {
        $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
        $role = 'user';
        $approval_status = 'pending';

        $insertSql = 'INSERT INTO users (full_name, email, password, role, approval_status) VALUES (?, ?, ?, ?, ?)';
        $insertStmt = $conn->prepare($insertSql);

        if ($insertStmt) {
            $insertStmt->bind_param('sssss', $full_name, $email, $hashedPassword, $role, $approval_status);

            if ($insertStmt->execute()) {
                $_SESSION['signup_success_swal'] = 'Account created successfully. Your account is pending admin approval.';
                header('Location: login.php');
                exit();
            } else {
                $errors[] = 'Failed to create account. Please try again.';
            }

            $insertStmt->close();
        } else {
            $errors[] = 'Something went wrong while creating your account.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign Up - Pure Check Sydney</title>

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

        .signup-page {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 40px 20px;
        }

        .signup-shell {
            width: 100%;
            max-width: 1220px;
            min-height: 760px;
            background: #f8fdf9;
            border-radius: 34px;
            overflow: hidden;
            box-shadow: 0 25px 70px rgba(17, 63, 38, 0.14);
        }

        .signup-left {
            background: #f8fdf9;
            padding: 48px 56px 36px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            min-height: 760px;
        }

        .signup-topbar {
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

        .top-login-text {
            font-size: 16px;
            color: #2f2f39;
        }

        .top-login-text a {
            color: #198754;
            font-weight: 700;
            text-decoration: none;
            border-bottom: 1px solid #cfe8d7;
            padding-bottom: 1px;
        }

        .top-login-text a:hover {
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

        .password-rules {
            margin-top: 14px;
            padding-left: 0;
            list-style: none;
        }

        .password-rules li {
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 15px;
            margin-bottom: 10px;
            color: #a9adb8;
        }

        .password-rules li.valid {
            color: #198754;
        }

        .password-rules li i {
            font-size: 12px;
        }

        .signup-bottom-row {
            display: flex;
            align-items: center;
            gap: 18px;
            margin-top: 34px;
        }

        .signup-btn {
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

        .signup-btn:hover {
            transform: translateY(-1px);
            background: linear-gradient(90deg, #157347, #12663b);
        }

        .signup-btn .arrow-box {
            width: 34px;
            height: 34px;
            border-radius: 50%;
            background: rgba(255,255,255,0.18);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 14px;
        }

        .signup-right {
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

        .custom-alert {
            border-radius: 18px;
            font-size: 15px;
        }

        @media (max-width: 1199px) {
            .signup-shell {
                max-width: 1020px;
            }

            .signup-left {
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
            .signup-shell {
                min-height: auto;
            }

            .signup-left,
            .signup-right {
                min-height: auto;
            }

            .signup-right {
                min-height: 520px;
            }

            .form-area {
                max-width: 100%;
            }

            .form-area h1 {
                font-size: 48px;
            }

            .signup-left {
                padding: 34px 26px 28px;
            }

            .signup-right {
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

            .signup-page {
                padding: 18px;
            }

            .signup-shell {
                border-radius: 24px;
            }

            .signup-left {
                min-height: auto;
                padding: 26px 20px;
            }

            .signup-right {
                display: none;
            }

            .signup-topbar {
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

            .signup-bottom-row {
                flex-wrap: wrap;
            }

            .signup-btn {
                width: 100%;
                min-width: 100%;
            }
        }
    </style>
</head>
<body>

<div class="signup-page">
    <div class="signup-shell">
        <div class="row g-0 h-100">
            <div class="col-lg-6">
                <div class="signup-left">
                    <div>
                        <div class="signup-topbar">
                            <a href="user_dashboard.php" class="back-btn redirect-link" data-title="Going Back" data-text="Taking you to the previous page...">
                                <i class="fa-solid fa-arrow-left"></i>
                            </a>

                            <div class="top-login-text">
                                Already member? <a href="login.php" class="redirect-link" data-title="Opening Login" data-text="Redirecting to login page...">Sign in</a>
                            </div>
                        </div>

                        <div class="form-area">
                            <div class="form-header-wrap">
                                <h1>Sign Up</h1>
                                <div class="sub-text">Secure your Pure Check Sydney account</div>
                                <div class="curved-arrow">↶</div>
                            </div>

                            <?php if (!empty($errors)): ?>
                                <div class="alert alert-danger custom-alert mb-4">
                                    <ul class="mb-0 ps-3">
                                        <?php foreach ($errors as $error): ?>
                                            <li><?php echo htmlspecialchars($error); ?></li>
                                        <?php endforeach; ?>
                                    </ul>
                                </div>
                            <?php endif; ?>

                            <form method="POST" action="" id="signupForm" novalidate>
                                <div class="field-group">
                                    <div class="field-wrap">
                                        <span class="field-icon-left">
                                            <i class="fa-regular fa-user"></i>
                                        </span>
                                        <input
                                            type="text"
                                            id="full_name"
                                            name="full_name"
                                            value="<?php echo htmlspecialchars($full_name); ?>"
                                            placeholder="Enter your full name"
                                            pattern="[A-Za-z\s]+"
                                            title="Full name can only contain letters and spaces"
                                            oninput="this.value=this.value.replace(/[^A-Za-z\s]/g,'')"
                                        >
                                        <span class="field-icon-right" id="nameCheck">
                                            <i class="fa-regular fa-circle"></i>
                                        </span>
                                    </div>
                                </div>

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

                                    <ul class="password-rules">
                                        <li id="ruleLength"><i class="fa-solid fa-check"></i> At least 8 characters</li>
                                        <li id="ruleNumber"><i class="fa-solid fa-check"></i> At least one number (0-9) or a symbol</li>
                                        <li id="ruleCase"><i class="fa-solid fa-check"></i> Lowercase (a-z) and uppercase (A-Z)</li>
                                    </ul>
                                </div>

                                <div class="field-group">
                                    <div class="field-wrap">
                                        <span class="field-icon-left">
                                            <i class="fa-solid fa-lock"></i>
                                        </span>
                                        <input
                                            type="password"
                                            id="confirm_password"
                                            name="confirm_password"
                                            placeholder="Re-Type Password"
                                        >
                                        <span class="field-icon-toggle" onclick="togglePassword('confirm_password', 'toggleConfirmIcon')">
                                            <i class="fa-regular fa-eye-slash" id="toggleConfirmIcon"></i>
                                        </span>
                                    </div>
                                </div>

                                <div class="signup-bottom-row">
                                    <button type="submit" class="signup-btn" id="signupSubmitBtn">
                                        Sign Up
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
                <div class="signup-right">
                    <div class="shape-top"></div>
                    <div class="shape-mid"></div>
                    <div class="shape-bottom"></div>

                    <div class="info-card-small">
                        <div class="label">Inbox</div>
                        <div class="number">176,18</div>

                        <div class="chart-circle">45</div>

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
                                <h3>Your data, your rules</h3>
                                <p>
                                    Your data belongs to you, and our secure signup process helps protect
                                    your Pure Check Sydney account.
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
    const signupForm = document.getElementById('signupForm');
    const passwordInput = document.getElementById('password');
    const fullNameInput = document.getElementById('full_name');
    const emailInput = document.getElementById('email');
    const confirmPasswordInput = document.getElementById('confirm_password');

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
            iconHolder.innerHTML = '<i class=\"fa-solid fa-circle-check\"></i>';
            iconHolder.style.color = '#198754';
        } else {
            iconHolder.innerHTML = '<i class=\"fa-regular fa-circle\"></i>';
            iconHolder.style.color = '#c5c9d6';
        }
    }

    function updatePasswordRules() {
        const value = passwordInput.value;

        const hasLength = value.length >= 8;
        const hasNumberOrSymbol = /[0-9]|[^A-Za-z0-9]/.test(value);
        const hasLowerAndUpper = /[a-z]/.test(value) && /[A-Z]/.test(value);

        document.getElementById('ruleLength').classList.toggle('valid', hasLength);
        document.getElementById('ruleNumber').classList.toggle('valid', hasNumberOrSymbol);
        document.getElementById('ruleCase').classList.toggle('valid', hasLowerAndUpper);
    }

    fullNameInput.addEventListener('input', function () {
        this.value = this.value.replace(/[^A-Za-z\s]/g, '');
        setCheckIcon(this, 'nameCheck');
    });

    emailInput.addEventListener('input', function () {
        setCheckIcon(this, 'emailCheck');
    });

    passwordInput.addEventListener('input', updatePasswordRules);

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
                timer: 900,
                didOpen: () => {
                    Swal.showLoading();
                }
            });

            setTimeout(function() {
                window.location.href = href;
            }, 900);
        });
    });

    if (signupForm) {
        signupForm.addEventListener('submit', function (e) {
            const fullName = fullNameInput.value.trim();
            const email = emailInput.value.trim();
            const password = passwordInput.value;
            const confirmPassword = confirmPasswordInput.value;

            if (!fullName || !email || !password || !confirmPassword) {
                e.preventDefault();
                Swal.fire({
                    icon: 'warning',
                    title: 'Missing Fields',
                    text: 'Please fill in all required fields.'
                });
                return;
            }

            if (!/^[A-Za-z\s]+$/.test(fullName)) {
                e.preventDefault();
                Swal.fire({
                    icon: 'warning',
                    title: 'Invalid Name',
                    text: 'Full name can only contain letters and spaces.'
                });
                return;
            }

            if (password.length < 8) {
                e.preventDefault();
                Swal.fire({
                    icon: 'warning',
                    title: 'Weak Password',
                    text: 'Password must be at least 8 characters long.'
                });
                return;
            }

            if (!(/[0-9]|[^A-Za-z0-9]/.test(password))) {
                e.preventDefault();
                Swal.fire({
                    icon: 'warning',
                    title: 'Password Rule Missing',
                    text: 'Password must contain at least one number or symbol.'
                });
                return;
            }

            if (!(/[a-z]/.test(password) && /[A-Z]/.test(password))) {
                e.preventDefault();
                Swal.fire({
                    icon: 'warning',
                    title: 'Password Rule Missing',
                    text: 'Password must contain both lowercase and uppercase letters.'
                });
                return;
            }

            if (password !== confirmPassword) {
                e.preventDefault();
                Swal.fire({
                    icon: 'error',
                    title: 'Password Mismatch',
                    text: 'Password and confirm password do not match.'
                });
                return;
            }

            Swal.fire({
                title: 'Creating Account',
                text: 'Please wait while we create your account...',
                allowOutsideClick: false,
                allowEscapeKey: false,
                showConfirmButton: false,
                didOpen: () => {
                    Swal.showLoading();
                }
            });
        });
    }

    updatePasswordRules();
    setCheckIcon(fullNameInput, 'nameCheck');
    setCheckIcon(emailInput, 'emailCheck');
</script>
</body>
</html>