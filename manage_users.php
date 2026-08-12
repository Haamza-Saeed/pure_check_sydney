<?php
session_start();
require_once __DIR__ . '/db.php';

if (!isset($_SESSION['user_id']) || strtolower($_SESSION['user_role'] ?? '') !== 'admin') {
    header("Location: login.php");
    exit();
}

/*
|--------------------------------------------------------------------------
| Handle approve / reject actions
|--------------------------------------------------------------------------
*/
if (isset($_GET['approve'])) {
    $id = intval($_GET['approve']);

    $stmt = $conn->prepare("UPDATE users SET approval_status='approved' WHERE id=? AND LOWER(role)='user'");
    $stmt->bind_param("i", $id);
    $stmt->execute();

    header("Location: manage_users.php?success=approved");
    exit();
}

if (isset($_GET['reject'])) {
    $id = intval($_GET['reject']);

    $stmt = $conn->prepare("UPDATE users SET approval_status='rejected' WHERE id=? AND LOWER(role)='user'");
    $stmt->bind_param("i", $id);
    $stmt->execute();

    header("Location: manage_users.php?success=rejected");
    exit();
}

/*
|--------------------------------------------------------------------------
| Fetch only normal users
|--------------------------------------------------------------------------
*/
$users = [];

$stmt = $conn->prepare("
    SELECT id, full_name, email, role, approval_status, created_at
    FROM users
    WHERE LOWER(role) = 'user'
    ORDER BY id DESC
");

$stmt->execute();
$result = $stmt->get_result();

if ($result) {
    while ($row = $result->fetch_assoc()) {
        $users[] = $row;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Manage Users - Pure Check Sydney</title>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

<style>
    :root {
        --bg-1: #f6f8fc;
        --bg-2: #edf3fb;
        --card: rgba(255, 255, 255, 0.88);
        --text: #1f2937;
        --muted: #6b7a90;

        --primary: #355c8a;
        --primary-2: #4b74a7;
        --primary-soft: #e8f0fb;
        --primary-border: #d6e3f5;

        --success-bg: #e8f7ef;
        --success-text: #24714a;

        --danger-bg: #fdecec;
        --danger-text: #b85353;

        --warning-bg: #fff5de;
        --warning-text: #9c6b07;

        --shadow: 0 14px 40px rgba(31, 41, 55, 0.08);
        --shadow-soft: 0 10px 24px rgba(31, 41, 55, 0.06);
    }

    body {
        margin: 0;
        color: var(--text);
        font-family: Arial, sans-serif;
        background:
            radial-gradient(circle at top right, rgba(103, 141, 194, 0.16), transparent 24%),
            radial-gradient(circle at top left, rgba(53, 92, 138, 0.10), transparent 20%),
            linear-gradient(180deg, var(--bg-1) 0%, var(--bg-2) 100%);
    }

    .admin-main {
        margin-left: 270px;
        padding: 34px;
    }

    .page-header {
        margin-bottom: 24px;
    }

    .page-title {
        font-size: 40px;
        font-weight: 800;
        color: var(--primary);
        margin: 0 0 8px;
        letter-spacing: -0.8px;
    }

    .page-subtitle {
        color: var(--muted);
        font-size: 17px;
        margin: 0;
    }

    .dashboard-card {
        background: rgba(255,255,255,0.86);
        border-radius: 26px;
        padding: 28px;
        box-shadow: var(--shadow);
        border: 1px solid rgba(214, 227, 245, 0.9);
        backdrop-filter: blur(10px);
    }

    .table-wrap {
        border-radius: 20px;
        overflow: hidden;
    }

    .users-table {
        margin-bottom: 0;
        width: 100%;
        border-collapse: separate;
        border-spacing: 0;
    }

    .users-table thead th {
        background: #f7faff;
        color: #47607f;
        font-size: 15px;
        font-weight: 800;
        border-bottom: 1px solid #e5edf7;
        padding: 16px 14px;
        white-space: nowrap;
    }

    .users-table tbody td {
        padding: 14px;
        border-bottom: 1px solid #edf3f9;
        vertical-align: middle;
        font-size: 15px;
    }

    .users-table tbody tr:last-child td {
        border-bottom: none;
    }

    .users-table tbody tr:hover {
        background: #fbfdff;
    }

    .id-badge {
        min-width: 38px;
        height: 38px;
        border-radius: 12px;
        background: var(--primary-soft);
        color: var(--primary);
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-weight: 800;
    }

    .user-name {
        font-weight: 700;
        color: #23344d;
    }

    .user-email {
        color: #52657d;
    }

    .role-pill {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 8px 12px;
        border-radius: 999px;
        background: #eef5ff;
        color: var(--primary);
        font-size: 13px;
        font-weight: 700;
    }

    .status-badge {
        padding: 8px 14px;
        border-radius: 999px;
        font-size: 13px;
        font-weight: 800;
        display: inline-flex;
        align-items: center;
        gap: 7px;
    }

    .status-pending {
        background: var(--warning-bg);
        color: var(--warning-text);
    }

    .status-approved {
        background: var(--success-bg);
        color: var(--success-text);
    }

    .status-rejected {
        background: var(--danger-bg);
        color: var(--danger-text);
    }

    .date-text {
        color: #5d6c81;
        white-space: nowrap;
    }

    .actions-cell {
        min-width: 180px;
    }

    .btn-action {
        border: none;
        padding: 10px 14px;
        border-radius: 12px;
        font-size: 14px;
        font-weight: 700;
        display: inline-flex;
        align-items: center;
        gap: 7px;
        transition: 0.25s ease;
    }

    .btn-action:hover {
        transform: translateY(-1px);
    }

    .btn-approve {
        background: #28a745;
        color: #fff;
        box-shadow: 0 8px 18px rgba(40, 167, 69, 0.18);
    }

    .btn-reject {
        background: #dc3545;
        color: #fff;
        box-shadow: 0 8px 18px rgba(220, 53, 69, 0.18);
    }

    .btn-group-actions {
        display: flex;
        gap: 8px;
        flex-wrap: wrap;
    }

    .empty-state {
        text-align: center;
        padding: 40px 20px;
        color: var(--muted);
    }

    .top-summary {
        display: flex;
        gap: 12px;
        flex-wrap: wrap;
        margin-bottom: 20px;
    }

    .summary-pill {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        padding: 10px 16px;
        border-radius: 999px;
        font-weight: 700;
        font-size: 14px;
    }

    .pill-all {
        background: var(--primary-soft);
        color: var(--primary);
    }

    .pill-pending {
        background: var(--warning-bg);
        color: var(--warning-text);
    }

    .pill-approved {
        background: var(--success-bg);
        color: var(--success-text);
    }

    .pill-rejected {
        background: var(--danger-bg);
        color: var(--danger-text);
    }

    @media (max-width: 991px) {
        .admin-main {
            margin-left: 0;
            padding: 20px;
        }

        .page-title {
            font-size: 34px;
        }
    }
</style>
</head>

<body>

<div class="admin-layout">
    <?php include 'admin_side_navbar.php'; ?>

    <main class="admin-main">
        <div class="page-header">
            <h1 class="page-title">
                <i class="fa-solid fa-users-gear me-2"></i>
                Manage Users
            </h1>
            <p class="page-subtitle">Approve or reject newly registered users</p>
        </div>

        <?php
            $pendingCount = 0;
            $approvedCount = 0;
            $rejectedCount = 0;

            foreach ($users as $user) {
                $status = strtolower($user['approval_status'] ?? 'pending');
                if ($status === 'approved') {
                    $approvedCount++;
                } elseif ($status === 'rejected') {
                    $rejectedCount++;
                } else {
                    $pendingCount++;
                }
            }
        ?>

        <div class="top-summary">
            <span class="summary-pill pill-all">
                <i class="fa-solid fa-users"></i>
                Total Users: <?php echo count($users); ?>
            </span>
            <span class="summary-pill pill-pending">
                <i class="fa-regular fa-hourglass-half"></i>
                Pending: <?php echo $pendingCount; ?>
            </span>
            <span class="summary-pill pill-approved">
                <i class="fa-solid fa-user-check"></i>
                Approved: <?php echo $approvedCount; ?>
            </span>
            <span class="summary-pill pill-rejected">
                <i class="fa-solid fa-user-xmark"></i>
                Rejected: <?php echo $rejectedCount; ?>
            </span>
        </div>

        <div class="dashboard-card">
            <div class="table-responsive table-wrap">
                <table class="table users-table align-middle">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Name</th>
                            <th>Email</th>
                            <th>Role</th>
                            <th>Status</th>
                            <th>Registered</th>
                            <th>Actions</th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php if (!empty($users)): ?>
                            <?php foreach ($users as $user): ?>
                                <?php
                                    $status = strtolower($user['approval_status'] ?? 'pending');
                                    $class = 'status-pending';
                                    $statusIcon = 'fa-regular fa-hourglass-half';

                                    if ($status === "approved") {
                                        $class = "status-approved";
                                        $statusIcon = 'fa-solid fa-circle-check';
                                    } elseif ($status === "rejected") {
                                        $class = "status-rejected";
                                        $statusIcon = 'fa-solid fa-circle-xmark';
                                    }
                                ?>
                                <tr>
                                    <td>
                                        <span class="id-badge"><?php echo (int)$user['id']; ?></span>
                                    </td>

                                    <td>
                                        <div class="user-name"><?php echo htmlspecialchars($user['full_name']); ?></div>
                                    </td>

                                    <td>
                                        <div class="user-email"><?php echo htmlspecialchars($user['email']); ?></div>
                                    </td>

                                    <td>
                                        <span class="role-pill">
                                            <i class="fa-solid fa-user"></i>
                                            <?php echo ucfirst($user['role']); ?>
                                        </span>
                                    </td>

                                    <td>
                                        <span class="status-badge <?php echo $class; ?>">
                                            <i class="<?php echo $statusIcon; ?>"></i>
                                            <?php echo ucfirst($user['approval_status']); ?>
                                        </span>
                                    </td>

                                    <td>
                                        <span class="date-text"><?php echo htmlspecialchars($user['created_at']); ?></span>
                                    </td>

                                    <td class="actions-cell">
                                        <?php if ($status === "pending"): ?>
                                            <div class="btn-group-actions">
                                                <button
                                                    class="btn-action btn-approve approve-btn"
                                                    data-id="<?php echo (int)$user['id']; ?>">
                                                    <i class="fa-solid fa-check"></i>
                                                    Approve
                                                </button>

                                                <button
                                                    class="btn-action btn-reject reject-btn"
                                                    data-id="<?php echo (int)$user['id']; ?>">
                                                    <i class="fa-solid fa-xmark"></i>
                                                    Reject
                                                </button>
                                            </div>
                                        <?php else: ?>
                                            <span class="text-muted">No Action</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="7">
                                    <div class="empty-state">
                                        <i class="fa-solid fa-users-slash fa-2x mb-3"></i>
                                        <div>No user accounts found.</div>
                                    </div>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </main>
</div>

<script>
document.querySelectorAll(".approve-btn").forEach(btn => {
    btn.addEventListener("click", function () {
        const id = this.dataset.id;

        Swal.fire({
            title: "Approve User?",
            text: "This user will be able to login.",
            icon: "question",
            showCancelButton: true,
            confirmButtonText: "Approve",
            confirmButtonColor: "#28a745"
        }).then(result => {
            if (result.isConfirmed) {
                Swal.fire({
                    title: "Approving user...",
                    allowOutsideClick: false,
                    allowEscapeKey: false,
                    showConfirmButton: false,
                    didOpen: () => {
                        Swal.showLoading();
                    }
                });

                setTimeout(() => {
                    window.location = "manage_users.php?approve=" + id;
                }, 800);
            }
        });
    });
});

document.querySelectorAll(".reject-btn").forEach(btn => {
    btn.addEventListener("click", function () {
        const id = this.dataset.id;

        Swal.fire({
            title: "Reject User?",
            text: "This user will not be allowed to login.",
            icon: "warning",
            showCancelButton: true,
            confirmButtonText: "Reject",
            confirmButtonColor: "#dc3545"
        }).then(result => {
            if (result.isConfirmed) {
                Swal.fire({
                    title: "Rejecting user...",
                    allowOutsideClick: false,
                    allowEscapeKey: false,
                    showConfirmButton: false,
                    didOpen: () => {
                        Swal.showLoading();
                    }
                });

                setTimeout(() => {
                    window.location = "manage_users.php?reject=" + id;
                }, 800);
            }
        });
    });
});

<?php if (isset($_GET['success'])): ?>
Swal.fire({
    icon: 'success',
    title: 'Success',
    text: 'User status updated successfully!',
    timer: 1500,
    showConfirmButton: false
});
<?php endif; ?>
</script>

</body>
</html>