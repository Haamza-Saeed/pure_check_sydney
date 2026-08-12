<?php
session_start();
require_once __DIR__ . '/db.php';

if (!isset($_SESSION['user_id']) || strtolower($_SESSION['user_role'] ?? '') !== 'admin') {
    header("Location: login.php");
    exit();
}

$contacts = [];
$errors = [];

/*
|--------------------------------------------------------------------------
| Helpers
|--------------------------------------------------------------------------
*/
function tableHasColumn(mysqli $conn, string $table, string $column): bool
{
    $table = $conn->real_escape_string($table);
    $column = $conn->real_escape_string($column);
    $result = $conn->query("SHOW COLUMNS FROM `{$table}` LIKE '{$column}'");
    return $result && $result->num_rows > 0;
}

$hasStatusColumn = tableHasColumn($conn, 'contacts', 'status');

/*
|--------------------------------------------------------------------------
| Mark as read
|--------------------------------------------------------------------------
*/
if (isset($_GET['read'])) {
    $id = (int) $_GET['read'];

    if ($hasStatusColumn) {
        $stmt = $conn->prepare("UPDATE contacts SET status = 'read' WHERE id = ?");
        if ($stmt) {
            $stmt->bind_param('i', $id);
            if ($stmt->execute()) {
                $_SESSION['contact_manage_success_swal'] = 'Message marked as read.';
            } else {
                $_SESSION['contact_manage_error_swal'] = 'Failed to update message status.';
            }
            $stmt->close();
        } else {
            $_SESSION['contact_manage_error_swal'] = 'Failed to prepare status update.';
        }
    }

    header("Location: manage_contacts.php");
    exit();
}

/*
|--------------------------------------------------------------------------
| Delete contact
|--------------------------------------------------------------------------
*/
if (isset($_GET['delete'])) {
    $id = (int) $_GET['delete'];

    $stmt = $conn->prepare("DELETE FROM contacts WHERE id = ?");
    if ($stmt) {
        $stmt->bind_param('i', $id);

        if ($stmt->execute()) {
            $_SESSION['contact_manage_success_swal'] = 'Message deleted successfully.';
        } else {
            $_SESSION['contact_manage_error_swal'] = 'Failed to delete message.';
        }

        $stmt->close();
    } else {
        $_SESSION['contact_manage_error_swal'] = 'Failed to prepare delete request.';
    }

    header("Location: manage_contacts.php");
    exit();
}

/*
|--------------------------------------------------------------------------
| Fetch contacts
|--------------------------------------------------------------------------
*/
$sql = $hasStatusColumn
    ? "SELECT id, full_name, email, subject, message, status, created_at FROM contacts ORDER BY id DESC"
    : "SELECT id, full_name, email, subject, message, created_at FROM contacts ORDER BY id DESC";

$result = $conn->query($sql);

if ($result) {
    while ($row = $result->fetch_assoc()) {
        $contacts[] = $row;
    }
} else {
    $errors[] = 'Failed to fetch contact messages.';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Contacts - Pure Check Sydney</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

    <style>
        :root {
            --bg-1: #f6f8fc;
            --bg-2: #edf3fb;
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
        }

        * {
            box-sizing: border-box;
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
            margin: 0 0 8px;
            font-size: 40px;
            font-weight: 800;
            color: var(--primary);
        }

        .page-subtitle {
            margin: 0;
            color: var(--muted);
            font-size: 17px;
        }

        .table-card {
            background: rgba(255,255,255,0.90);
            border-radius: 26px;
            padding: 26px;
            box-shadow: var(--shadow);
            border: 1px solid rgba(214, 227, 245, 0.9);
        }

        .table thead th {
            color: #4e5f77;
            font-weight: 800;
            border-bottom: 1px solid #e4edf8;
            white-space: nowrap;
        }

        .table tbody td {
            vertical-align: middle;
            border-color: #edf3f9;
        }

        .message-box {
            max-width: 420px;
            line-height: 1.6;
            color: #516273;
            white-space: pre-wrap;
            word-break: break-word;
        }

        .status-badge {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 8px 12px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 800;
        }

        .status-read {
            background: var(--success-bg);
            color: var(--success-text);
        }

        .status-unread {
            background: var(--warning-bg);
            color: var(--warning-text);
        }

        .action-group {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            align-items: center;
        }

        .action-btn {
            border: none;
            border-radius: 12px;
            padding: 10px 14px;
            font-weight: 700;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: 0.25s ease;
            text-decoration: none;
        }

        .action-btn:hover {
            transform: translateY(-1px);
        }

        .btn-read {
            background: #eef4ff;
            color: var(--primary);
        }

        .btn-delete {
            background: #fdecec;
            color: var(--danger-text);
        }

        .alert-custom {
            border-radius: 16px;
        }

        .empty-note {
            text-align: center;
            padding: 40px 20px;
            color: var(--muted);
            border: 1px dashed #d7e3f5;
            border-radius: 18px;
            background: #f8fbff;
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

<?php include 'admin_side_navbar.php'; ?>

<main class="admin-main">
    <div class="page-header">
        <h1 class="page-title">
            <i class="fa-solid fa-envelope-open-text me-2"></i>
            Manage Contacts
        </h1>
        <p class="page-subtitle">View, manage, and delete user contact messages.</p>
    </div>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger alert-custom mb-4">
            <ul class="mb-0 ps-3">
                <?php foreach ($errors as $error): ?>
                    <li><?php echo htmlspecialchars($error); ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <div class="table-card">
        <?php if (!empty($contacts)): ?>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Full Name</th>
                            <th>Email</th>
                            <th>Subject</th>
                            <th>Message</th>
                            <?php if ($hasStatusColumn): ?>
                                <th>Status</th>
                            <?php endif; ?>
                            <th>Created</th>
                            <th style="min-width: 180px;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($contacts as $contact): ?>
                            <?php
                                $status = $hasStatusColumn ? strtolower($contact['status'] ?? 'unread') : 'unread';
                                $statusClass = $status === 'read' ? 'status-read' : 'status-unread';
                                $statusIcon = $status === 'read' ? 'fa-solid fa-envelope-open' : 'fa-solid fa-envelope';
                            ?>
                            <tr>
                                <td><?php echo (int) $contact['id']; ?></td>
                                <td class="fw-bold"><?php echo htmlspecialchars($contact['full_name']); ?></td>
                                <td><?php echo htmlspecialchars($contact['email']); ?></td>
                                <td><?php echo htmlspecialchars($contact['subject']); ?></td>
                                <td>
                                    <div class="message-box">
                                        <?php echo nl2br(htmlspecialchars($contact['message'])); ?>
                                    </div>
                                </td>

                                <?php if ($hasStatusColumn): ?>
                                    <td>
                                        <span class="status-badge <?php echo $statusClass; ?>">
                                            <i class="<?php echo $statusIcon; ?>"></i>
                                            <?php echo htmlspecialchars(ucfirst($status)); ?>
                                        </span>
                                    </td>
                                <?php endif; ?>

                                <td><?php echo htmlspecialchars($contact['created_at']); ?></td>
                                <td>
                                    <div class="action-group">
                                        <?php if ($hasStatusColumn && $status !== 'read'): ?>
                                            <a
                                                href="manage_contacts.php?read=<?php echo (int) $contact['id']; ?>"
                                                class="action-btn btn-read redirect-link"
                                                data-title="Marking as Read"
                                                data-text="Updating message status..."
                                            >
                                                <i class="fa-solid fa-eye"></i>
                                                Mark Read
                                            </a>
                                        <?php endif; ?>

                                        <button
                                            type="button"
                                            class="action-btn btn-delete delete-contact-btn"
                                            data-id="<?php echo (int) $contact['id']; ?>"
                                            data-name="<?php echo htmlspecialchars($contact['full_name'], ENT_QUOTES); ?>"
                                        >
                                            <i class="fa-solid fa-trash"></i>
                                            Delete
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <div class="empty-note">
                <i class="fa-solid fa-inbox mb-2"></i>
                <div>No contact messages found yet.</div>
            </div>
        <?php endif; ?>
    </div>
</main>

<script>
document.querySelectorAll('.delete-contact-btn').forEach(function (button) {
    button.addEventListener('click', function () {
        const id = this.dataset.id;
        const name = this.dataset.name;

        Swal.fire({
            title: 'Delete Message?',
            text: 'Are you sure you want to delete the message from "' + name + '"?',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Yes, delete it',
            cancelButtonText: 'Cancel',
            confirmButtonColor: '#d33'
        }).then((result) => {
            if (result.isConfirmed) {
                Swal.fire({
                    title: 'Deleting Message',
                    text: 'Please wait while the message is being deleted...',
                    allowOutsideClick: false,
                    allowEscapeKey: false,
                    showConfirmButton: false,
                    didOpen: () => {
                        Swal.showLoading();
                    }
                });

                setTimeout(() => {
                    window.location.href = 'manage_contacts.php?delete=' + encodeURIComponent(id);
                }, 700);
            }
        });
    });
});

document.querySelectorAll('.redirect-link').forEach(function(link) {
    link.addEventListener('click', function(e) {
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
            allowOutsideClick: false,
            allowEscapeKey: false,
            showConfirmButton: false,
            timer: 800,
            didOpen: () => {
                Swal.showLoading();
            }
        });

        setTimeout(function() {
            window.location.href = href;
        }, 800);
    });
});

<?php if (isset($_SESSION['contact_manage_success_swal'])): ?>
Swal.fire({
    icon: 'success',
    title: 'Success',
    text: '<?php echo addslashes($_SESSION['contact_manage_success_swal']); ?>',
    timer: 1600,
    showConfirmButton: false
});
<?php unset($_SESSION['contact_manage_success_swal']); endif; ?>

<?php if (isset($_SESSION['contact_manage_error_swal'])): ?>
Swal.fire({
    icon: 'error',
    title: 'Error',
    text: '<?php echo addslashes($_SESSION['contact_manage_error_swal']); ?>'
});
<?php unset($_SESSION['contact_manage_error_swal']); endif; ?>
</script>

</body>
</html>