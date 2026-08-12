<?php
session_start();
require_once __DIR__ . '/db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$userId = (int) $_SESSION['user_id'];
$errors = [];

$stmt = $conn->prepare("SELECT id, full_name, email, role, profile_image FROM users WHERE id = ? LIMIT 1");
$stmt->bind_param('i', $userId);
$stmt->execute();
$result = $stmt->get_result();
$user = $result ? $result->fetch_assoc() : null;
$stmt->close();

if (!$user) {
    session_destroy();
    header("Location: login.php");
    exit();
}

$full_name = $user['full_name'] ?? '';
$email = $user['email'] ?? '';
$profile_image = $user['profile_image'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $full_name = trim($_POST['full_name'] ?? '');
    $change_password = isset($_POST['change_password']);
    $new_password = $_POST['new_password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    if ($full_name === '') {
        $errors[] = 'Full name is required.';
    } elseif (!preg_match('/^[A-Za-z\s]+$/', $full_name)) {
        $errors[] = 'Full name can only contain letters and spaces.';
    }

    $newImageName = $profile_image;

    if (isset($_FILES['profile_image']) && $_FILES['profile_image']['error'] !== UPLOAD_ERR_NO_FILE) {
        if ($_FILES['profile_image']['error'] !== UPLOAD_ERR_OK) {
            $errors[] = 'Failed to upload profile picture.';
        } else {
            $allowedTypes = ['image/jpeg', 'image/png', 'image/jpg', 'image/webp'];
            $fileTmpPath = $_FILES['profile_image']['tmp_name'];
            $fileName = $_FILES['profile_image']['name'];
            $fileSize = (int) $_FILES['profile_image']['size'];
            $fileType = mime_content_type($fileTmpPath);

            if (!in_array($fileType, $allowedTypes, true)) {
                $errors[] = 'Profile picture must be JPG, JPEG, PNG, or WEBP.';
            }

            if ($fileSize > 2 * 1024 * 1024) {
                $errors[] = 'Profile picture size must not exceed 2MB.';
            }

            if (empty($errors)) {
                $extension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
                $safeFileName = 'user_' . $userId . '_' . time() . '.' . $extension;

                $uploadDir = __DIR__ . '/uploads/profile_images/';
                if (!is_dir($uploadDir)) {
                    mkdir($uploadDir, 0777, true);
                }

                $destination = $uploadDir . $safeFileName;

                if (move_uploaded_file($fileTmpPath, $destination)) {
                    if (!empty($profile_image)) {
                        $oldPath = __DIR__ . '/' . $profile_image;
                        if (is_file($oldPath)) {
                            @unlink($oldPath);
                        }
                    }

                    $newImageName = 'uploads/profile_images/' . $safeFileName;
                } else {
                    $errors[] = 'Could not save uploaded profile picture.';
                }
            }
        }
    }

    if ($change_password) {
        if ($new_password === '') {
            $errors[] = 'New password is required if you want to change password.';
        } elseif (strlen($new_password) < 8) {
            $errors[] = 'New password must be at least 8 characters long.';
        }

        if ($confirm_password === '') {
            $errors[] = 'Please confirm your new password.';
        } elseif ($new_password !== $confirm_password) {
            $errors[] = 'New password and confirm password do not match.';
        }
    }

    if (empty($errors)) {
        if ($change_password) {
            $hashedPassword = password_hash($new_password, PASSWORD_DEFAULT);

            $updateStmt = $conn->prepare("
                UPDATE users
                SET full_name = ?, password = ?, profile_image = ?
                WHERE id = ?
            ");
            $updateStmt->bind_param('sssi', $full_name, $hashedPassword, $newImageName, $userId);
        } else {
            $updateStmt = $conn->prepare("
                UPDATE users
                SET full_name = ?, profile_image = ?
                WHERE id = ?
            ");
            $updateStmt->bind_param('ssi', $full_name, $newImageName, $userId);
        }

        if ($updateStmt && $updateStmt->execute()) {
            $_SESSION['user_name'] = $full_name;
            $_SESSION['profile_success_swal'] = 'Your profile has been updated successfully.';
            $updateStmt->close();
            header("Location: profile.php");
            exit();
        } else {
            $errors[] = 'Failed to update your profile. Please try again.';
            if ($updateStmt) {
                $updateStmt->close();
            }
        }
    }
}

$currentImage = !empty($profile_image) ? $profile_image : 'https://via.placeholder.com/160x160?text=User';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Profile - Pure Check Sydney</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

    <style>
        :root {
            --primary: #198754;
            --primary-dark: #146c43;
            --bg-1: #f7fbf8;
            --bg-2: #eef8f1;
            --card-border: #e5efe8;
            --text-main: #1f2937;
            --text-soft: #6b7280;
            --shadow: 0 14px 40px rgba(31, 41, 55, 0.08);
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            color: var(--text-main);
            font-family: Arial, sans-serif;
            background:
                radial-gradient(circle at top right, rgba(25, 135, 84, 0.10), transparent 20%),
                linear-gradient(180deg, var(--bg-1) 0%, var(--bg-2) 100%);
        }

        .profile-hero {
            padding: 50px 0 20px;
        }

        .profile-hero h1 {
            font-size: 40px;
            font-weight: 800;
            color: var(--primary-dark);
            margin-bottom: 8px;
        }

        .profile-hero p {
            color: var(--text-soft);
            font-size: 17px;
            margin-bottom: 0;
        }

        .profile-card {
            background: rgba(255,255,255,0.92);
            border: 1px solid var(--card-border);
            border-radius: 24px;
            box-shadow: var(--shadow);
            padding: 28px;
            margin-bottom: 40px;
        }

        .profile-image-wrap {
            text-align: center;
            margin-bottom: 24px;
        }

        .profile-image {
            width: 160px;
            height: 160px;
            object-fit: cover;
            border-radius: 50%;
            border: 5px solid #e8f5ec;
            box-shadow: 0 10px 24px rgba(25, 135, 84, 0.12);
        }

        .profile-name {
            margin-top: 14px;
            font-size: 24px;
            font-weight: 800;
            color: #173825;
        }

        .profile-role {
            color: var(--text-soft);
            font-size: 15px;
        }

        .form-label {
            font-weight: 700;
            color: #365043;
        }

        .form-control {
            border-radius: 14px;
            padding: 12px 14px;
            border: 1px solid #d8e7dc;
            box-shadow: none;
        }

        .form-control:focus {
            border-color: #8ec5a3;
            box-shadow: 0 0 0 0.2rem rgba(25, 135, 84, 0.10);
        }

        .readonly-field {
            background: #f7faf8;
        }

        .change-pass-box {
            background: #f9fcfa;
            border: 1px solid #e7f1eb;
            border-radius: 18px;
            padding: 18px;
            margin-top: 10px;
        }

        .btn-save {
            border: none;
            border-radius: 14px;
            padding: 13px 24px;
            font-weight: 800;
            color: #fff;
            background: linear-gradient(135deg, var(--primary), var(--primary-dark));
            box-shadow: 0 12px 24px rgba(25, 135, 84, 0.18);
        }

        .custom-alert {
            border-radius: 16px;
        }

        #passwordFields {
            display: none;
        }

        @media (max-width: 767px) {
            .profile-hero h1 {
                font-size: 32px;
            }

            .profile-image {
                width: 130px;
                height: 130px;
            }
        }
    </style>
</head>
<body>

<?php include "user_top_navbar.php"; ?>

<div class="container profile-hero">
    <h1>My Profile</h1>
    <p>Manage your account details, profile picture, and password.</p>
</div>

<div class="container">
    <div class="profile-card">
        <?php if (!empty($errors)): ?>
            <div class="alert alert-danger custom-alert mb-4">
                <ul class="mb-0 ps-3">
                    <?php foreach ($errors as $error): ?>
                        <li><?php echo htmlspecialchars($error); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form method="POST" action="" enctype="multipart/form-data" id="profileForm" novalidate>
            <div class="row g-4 align-items-start">
                <div class="col-lg-4">
                    <div class="profile-image-wrap">
                        <img
                            src="<?php echo htmlspecialchars($currentImage); ?>"
                            alt="Profile Picture"
                            class="profile-image"
                            id="profilePreview"
                        >

                        <div class="profile-name"><?php echo htmlspecialchars($full_name); ?></div>
                        <div class="profile-role"><?php echo htmlspecialchars(ucfirst($user['role'] ?? 'User')); ?></div>
                    </div>

                    <div>
                        <label for="profile_image" class="form-label">Profile Picture</label>
                        <input
                            type="file"
                            class="form-control"
                            id="profile_image"
                            name="profile_image"
                            accept=".jpg,.jpeg,.png,.webp"
                        >
                        <small class="text-muted">Allowed: JPG, JPEG, PNG, WEBP. Max 2MB.</small>
                    </div>
                </div>

                <div class="col-lg-8">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="full_name" class="form-label">Full Name</label>
                            <input
                                type="text"
                                class="form-control"
                                id="full_name"
                                name="full_name"
                                value="<?php echo htmlspecialchars($full_name); ?>"
                                placeholder="Enter your full name"
                                oninput="this.value=this.value.replace(/[^A-Za-z\s]/g,'')"
                            >
                        </div>

                        <div class="col-md-6">
                            <label for="email" class="form-label">Email Address</label>
                            <input
                                type="email"
                                class="form-control readonly-field"
                                id="email"
                                name="email"
                                value="<?php echo htmlspecialchars($email); ?>"
                                readonly
                            >
                        </div>

                        <div class="col-12">
                            <div class="change-pass-box">
                                <div class="form-check mb-0">
                                    <input
                                        class="form-check-input"
                                        type="checkbox"
                                        id="change_password"
                                        name="change_password"
                                    >
                                    <label class="form-check-label fw-bold" for="change_password">
                                        <i class="fa-solid fa-check me-2 text-success"></i>
                                        Change Password
                                    </label>
                                </div>

                                <div id="passwordFields" class="row g-3 mt-2">
                                    <div class="col-md-6">
                                        <label for="new_password" class="form-label">New Password</label>
                                        <input
                                            type="password"
                                            class="form-control"
                                            id="new_password"
                                            name="new_password"
                                            placeholder="Enter new password"
                                        >
                                    </div>

                                    <div class="col-md-6">
                                        <label for="confirm_password" class="form-label">Confirm Password</label>
                                        <input
                                            type="password"
                                            class="form-control"
                                            id="confirm_password"
                                            name="confirm_password"
                                            placeholder="Confirm new password"
                                        >
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="col-12 pt-2">
                            <button type="submit" class="btn btn-save">
                                <i class="fa-solid fa-floppy-disk me-2"></i>
                                Save Changes
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </form>
    </div>
</div>

<?php include "user_bottom_navbar.php"; ?>

<script>
const changePasswordCheckbox = document.getElementById('change_password');
const passwordFields = document.getElementById('passwordFields');
const profileImageInput = document.getElementById('profile_image');
const profilePreview = document.getElementById('profilePreview');
const profileForm = document.getElementById('profileForm');
const fullNameInput = document.getElementById('full_name');

if (changePasswordCheckbox) {
    changePasswordCheckbox.addEventListener('change', function () {
        passwordFields.style.display = this.checked ? 'flex' : 'none';
    });
}

if (profileImageInput) {
    profileImageInput.addEventListener('change', function () {
        const file = this.files[0];
        if (!file) return;

        const allowedTypes = ['image/jpeg', 'image/png', 'image/jpg', 'image/webp'];
        if (!allowedTypes.includes(file.type)) {
            Swal.fire({
                icon: 'warning',
                title: 'Invalid File',
                text: 'Please select JPG, JPEG, PNG, or WEBP image.'
            });
            this.value = '';
            return;
        }

        if (file.size > 2 * 1024 * 1024) {
            Swal.fire({
                icon: 'warning',
                title: 'File Too Large',
                text: 'Profile picture must not exceed 2MB.'
            });
            this.value = '';
            return;
        }

        const reader = new FileReader();
        reader.onload = function (e) {
            profilePreview.src = e.target.result;
        };
        reader.readAsDataURL(file);
    });
}

if (fullNameInput) {
    fullNameInput.addEventListener('input', function () {
        this.value = this.value.replace(/[^A-Za-z\s]/g, '');
    });
}

if (profileForm) {
    profileForm.addEventListener('submit', function (e) {
        const fullName = fullNameInput.value.trim();
        const changePassword = changePasswordCheckbox.checked;
        const newPassword = document.getElementById('new_password').value;
        const confirmPassword = document.getElementById('confirm_password').value;

        if (!fullName) {
            e.preventDefault();
            Swal.fire({
                icon: 'warning',
                title: 'Missing Name',
                text: 'Please enter your full name.'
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

        if (changePassword) {
            if (!newPassword || !confirmPassword) {
                e.preventDefault();
                Swal.fire({
                    icon: 'warning',
                    title: 'Missing Password Fields',
                    text: 'Please fill in both password fields.'
                });
                return;
            }

            if (newPassword.length < 8) {
                e.preventDefault();
                Swal.fire({
                    icon: 'warning',
                    title: 'Weak Password',
                    text: 'New password must be at least 8 characters long.'
                });
                return;
            }

            if (newPassword !== confirmPassword) {
                e.preventDefault();
                Swal.fire({
                    icon: 'error',
                    title: 'Password Mismatch',
                    text: 'New password and confirm password do not match.'
                });
                return;
            }
        }

        Swal.fire({
            title: 'Saving Changes',
            text: 'Please wait while we update your profile...',
            allowOutsideClick: false,
            allowEscapeKey: false,
            showConfirmButton: false,
            didOpen: () => {
                Swal.showLoading();
            }
        });
    });
}

<?php if (isset($_SESSION['profile_success_swal'])): ?>
Swal.fire({
    icon: 'success',
    title: 'Profile Updated',
    text: '<?php echo addslashes($_SESSION['profile_success_swal']); ?>',
    timer: 1700,
    showConfirmButton: false
});
<?php unset($_SESSION['profile_success_swal']); endif; ?>
</script>

</body>
</html>