<?php
session_start();
require_once __DIR__ . '/db.php';

if (!isset($_SESSION['user_id']) || strtolower($_SESSION['user_role'] ?? '') !== 'admin') {
    header('Location: login.php');
    exit();
}

/*
|--------------------------------------------------------------------------
| Helpers
|--------------------------------------------------------------------------
*/
function tableExists(mysqli $conn, string $tableName): bool
{
    $tableName = $conn->real_escape_string($tableName);
    $sql = "SHOW TABLES LIKE '{$tableName}'";
    $result = $conn->query($sql);
    return $result && $result->num_rows > 0;
}

function columnExists(mysqli $conn, string $tableName, string $columnName): bool
{
    if (!tableExists($conn, $tableName)) {
        return false;
    }

    $tableName = $conn->real_escape_string($tableName);
    $columnName = $conn->real_escape_string($columnName);

    $sql = "SHOW COLUMNS FROM `{$tableName}` LIKE '{$columnName}'";
    $result = $conn->query($sql);
    return $result && $result->num_rows > 0;
}

function safeCount(mysqli $conn, string $tableName, ?string $whereClause = null): int
{
    if (!tableExists($conn, $tableName)) {
        return 0;
    }

    $sql = "SELECT COUNT(*) AS total FROM `{$tableName}`";
    if (!empty($whereClause)) {
        $sql .= " WHERE {$whereClause}";
    }

    $result = $conn->query($sql);

    if ($result && $row = $result->fetch_assoc()) {
        return (int) $row['total'];
    }

    return 0;
}

function getExistingTables(mysqli $conn): array
{
    $tables = [];
    $result = $conn->query("SHOW TABLES");

    if ($result) {
        while ($row = $result->fetch_array()) {
            $tables[] = $row[0];
        }
    }

    return $tables;
}

/*
|--------------------------------------------------------------------------
| Detect current database structure
|--------------------------------------------------------------------------
*/
$existingTables = getExistingTables($conn);

$hasUsersTable = tableExists($conn, 'users');
$hasIngredientsTable = tableExists($conn, 'ingredients');
$hasIngredientRequestsTable = tableExists($conn, 'ingredient_requests');
$hasProductsTable = tableExists($conn, 'products');
$hasContactsTable = tableExists($conn, 'contacts');

$hasUsersApprovalStatusColumn = columnExists($conn, 'users', 'approval_status');
$hasIngredientStatusColumn = columnExists($conn, 'ingredients', 'halal_status');

$hasRequestStatusColumn = columnExists($conn, 'ingredient_requests', 'status');
$hasRequestIngredientNameColumn = columnExists($conn, 'ingredient_requests', 'ingredient_name');
$hasRequestUserEmailColumn = columnExists($conn, 'ingredient_requests', 'user_email');
$hasRequestCreatedAtColumn = columnExists($conn, 'ingredient_requests', 'created_at');

/*
|--------------------------------------------------------------------------
| Ingredient request counts
|--------------------------------------------------------------------------
*/
$pendingRequests = 0;
$approvedRequests = 0;
$rejectedRequests = 0;

if ($hasUsersTable && $hasUsersApprovalStatusColumn) {

    $pendingRequests = safeCount(
        $conn,
        'users',
        "LOWER(TRIM(approval_status)) = 'pending' AND LOWER(role)='user'"
    );

    $approvedRequests = safeCount(
        $conn,
        'users',
        "LOWER(TRIM(approval_status)) = 'approved' AND LOWER(role)='user'"
    );

    $rejectedRequests = safeCount(
        $conn,
        'users',
        "LOWER(TRIM(approval_status)) = 'rejected' AND LOWER(role)='user'"
    );
}
/*
|--------------------------------------------------------------------------
| User counts
|--------------------------------------------------------------------------
*/
$totalUsers = $hasUsersTable ? safeCount($conn, 'users', "LOWER(role) = 'user'") : 0;
$totalProducts = $hasProductsTable ? safeCount($conn, 'products') : 0;
$totalContacts = $hasContactsTable ? safeCount($conn, 'contacts') : 0;

$pendingUsers = 0;
$approvedUsers = 0;
$rejectedUsers = 0;

if ($hasUsersTable && $hasUsersApprovalStatusColumn) {
    $pendingUsers = safeCount($conn, 'users', "LOWER(TRIM(approval_status)) = 'pending' AND LOWER(role) = 'user'");
    $approvedUsers = safeCount($conn, 'users', "LOWER(TRIM(approval_status)) = 'approved' AND LOWER(role) = 'user'");
    $rejectedUsers = safeCount($conn, 'users', "LOWER(TRIM(approval_status)) = 'rejected' AND LOWER(role) = 'user'");
}

/*
|--------------------------------------------------------------------------
| Ingredient summary
|--------------------------------------------------------------------------
*/
$halalIngredients = 0;
$haramIngredients = 0;

if ($hasIngredientsTable && $hasIngredientStatusColumn) {
    $halalIngredients = safeCount($conn, 'ingredients', "LOWER(TRIM(halal_status)) = 'halal'");
    $haramIngredients = safeCount($conn, 'ingredients', "LOWER(TRIM(halal_status)) = 'haram'");
}

/*
|--------------------------------------------------------------------------
| Latest requests
|--------------------------------------------------------------------------
*/
$latestRequests = [];

if (
    $hasIngredientRequestsTable &&
    $hasRequestIngredientNameColumn &&
    $hasRequestUserEmailColumn &&
    $hasRequestStatusColumn &&
    $hasRequestCreatedAtColumn
) {
    $requestSql = "
        SELECT id, ingredient_name, user_email, status, created_at
        FROM ingredient_requests
        ORDER BY id DESC
        LIMIT 8
    ";

    $requestResult = $conn->query($requestSql);

    if ($requestResult) {
        while ($row = $requestResult->fetch_assoc()) {
            $latestRequests[] = $row;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - Pure Check Sydney</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

    <style>
        * { box-sizing: border-box; }

        :root {
            --bg-1: #f6f8fc;
            --bg-2: #edf3fb;
            --text: #1f2937;
            --muted: #6b7a90;
            --primary: #355c8a;
            --primary-2: #4b74a7;
            --primary-3: #678dc2;
            --primary-soft: #e8f0fb;
            --primary-border: #d6e3f5;
            --success-bg: #e8f7ef;
            --success-text: #24714a;
            --danger-bg: #fdecec;
            --danger-text: #b85353;
            --warning-bg: #fff5de;
            --warning-text: #9c6b07;
            --shadow: 0 14px 40px rgba(31, 41, 55, 0.08);
            --radius-xl: 24px;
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

        .admin-layout {
            display: flex;
            min-height: 100vh;
        }

        .admin-main {
            flex: 1;
            padding: 34px;
            margin-left: 270px;
        }

        .page-header {
            margin-bottom: 28px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 18px;
            flex-wrap: wrap;
        }

        .page-header h1 {
            margin: 0 0 8px;
            font-size: 40px;
            font-weight: 800;
            color: var(--primary);
        }

        .page-header p {
            margin: 0;
            color: var(--muted);
            font-size: 17px;
        }

        .quick-actions {
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
        }

        .quick-btn {
            text-decoration: none;
            border-radius: 16px;
            padding: 13px 20px;
            font-weight: 700;
            display: inline-flex;
            align-items: center;
            gap: 10px;
            transition: 0.25s ease;
            cursor: pointer;
            font-size: 15px;
            border: 1px solid transparent;
        }

        .quick-btn-primary {
            color: #fff;
            background: linear-gradient(135deg, var(--primary), var(--primary-2));
            box-shadow: 0 14px 26px rgba(53, 92, 138, 0.20);
        }

        .quick-btn-outline {
            background: rgba(255,255,255,0.82);
            color: var(--primary);
            border-color: var(--primary-border);
            box-shadow: 0 10px 24px rgba(31, 41, 55, 0.06);
        }

        .stat-card {
            border-radius: var(--radius-xl);
            background: linear-gradient(135deg, var(--primary), var(--primary-3));
            color: #fff;
            padding: 24px;
            box-shadow: 0 18px 34px rgba(53, 92, 138, 0.18);
            height: 100%;
            position: relative;
            overflow: hidden;
        }

        .stat-card.light {
            background: rgba(255,255,255,0.86);
            color: var(--text);
            box-shadow: var(--shadow);
            border: 1px solid rgba(214, 227, 245, 0.9);
        }

        .icon-wrap {
            width: 58px;
            height: 58px;
            border-radius: 18px;
            background: rgba(255,255,255,0.16);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 22px;
            margin-bottom: 18px;
        }

        .stat-card.light .icon-wrap {
            background: var(--primary-soft);
            color: var(--primary);
        }

        .stat-title {
            font-size: 15px;
            margin-bottom: 10px;
        }

        .stat-value {
            font-size: 36px;
            font-weight: 800;
            line-height: 1;
        }

        .dashboard-card {
            background: rgba(255,255,255,0.86);
            border-radius: 26px;
            padding: 26px;
            box-shadow: var(--shadow);
            border: 1px solid rgba(214, 227, 245, 0.9);
            height: 100%;
        }

        .dashboard-card h4 {
            font-size: 22px;
            font-weight: 800;
            color: var(--primary);
            margin-bottom: 18px;
        }

        .summary-pill {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 10px 16px;
            border-radius: 999px;
            font-weight: 700;
            margin-right: 10px;
            margin-bottom: 10px;
            font-size: 14px;
        }

        .pill-halal { background: var(--success-bg); color: var(--success-text); }
        .pill-haram { background: var(--danger-bg); color: var(--danger-text); }
        .pill-info { background: var(--primary-soft); color: var(--primary); }

        .empty-note {
            background: #f8fbff;
            border: 1px dashed #d6e3f5;
            color: #64748b;
            border-radius: 16px;
            padding: 16px;
        }

        .action-links {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }

        .action-link {
            text-decoration: none;
            padding: 10px 14px;
            border-radius: 14px;
            background: #f4f8fd;
            color: var(--primary);
            font-weight: 700;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            border: 1px solid #dbe7f5;
            transition: 0.25s ease;
        }

        .action-link:hover,
        .quick-btn:hover {
            transform: translateY(-1px);
        }

        .soft-number {
            color: var(--primary);
        }

        .chart-box { position: relative; height: 320px; }
        .mini-chart-box { position: relative; height: 260px; }

        .status-badge {
            padding: 7px 12px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 700;
        }

        .status-pending { background: var(--warning-bg); color: var(--warning-text); }
        .status-approved { background: var(--success-bg); color: var(--success-text); }
        .status-rejected { background: var(--danger-bg); color: var(--danger-text); }

        .table thead th {
            color: #4e5f77;
            font-weight: 700;
            border-bottom: 1px solid #e5edf7;
        }

        .table tbody td {
            vertical-align: middle;
            border-color: #edf3f9;
        }

        .db-status-list {
            margin: 0;
            padding-left: 18px;
        }

        .db-status-list li {
            margin-bottom: 8px;
            color: #56677f;
        }

        @media (max-width: 991px) {
            .admin-main {
                margin-left: 0;
                padding: 20px;
            }

            .page-header h1 {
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
            <div>
                <h1>Admin Dashboard</h1>
                <p>Monitor requests, ingredients, users, and platform activity in one place.</p>
            </div>

            <div class="quick-actions">
                <a href="manage_users.php" class="quick-btn quick-btn-primary redirect-link" data-title="Opening Manage Users" data-text="Loading user approvals and management...">
                    <i class="fa-solid fa-user-gear"></i>
                    Manage Users
                </a>

                <a href="add_product.php" class="quick-btn quick-btn-outline redirect-link" data-title="Opening Add Products" data-text="Loading product creation page...">
                    <i class="fa-solid fa-square-plus"></i>
                    Add Products
                </a>

                <a href="manage_products.php" class="quick-btn quick-btn-outline redirect-link" data-title="Opening Manage Products" data-text="Loading product management page...">
                    <i class="fa-solid fa-boxes-stacked"></i>
                    Manage Products
                </a>
            </div>
        </div>

        <div class="row g-4 mb-4">
            <div class="col-xl-3 col-md-6">
                <div class="stat-card">
                    <div class="icon-wrap">
                        <i class="fa-regular fa-hourglass-half"></i>
                    </div>
                    <div class="stat-title">Pending Requests</div>
                    <div class="stat-value"><?php echo $pendingRequests; ?></div>
                </div>
            </div>

            <div class="col-xl-3 col-md-6">
                <div class="stat-card">
                    <div class="icon-wrap">
                        <i class="fa-solid fa-circle-check"></i>
                    </div>
                    <div class="stat-title">Approved Requests</div>
                    <div class="stat-value"><?php echo $approvedRequests; ?></div>
                </div>
            </div>

            <div class="col-xl-3 col-md-6">
                <div class="stat-card">
                    <div class="icon-wrap">
                        <i class="fa-solid fa-circle-xmark"></i>
                    </div>
                    <div class="stat-title">Rejected Requests</div>
                    <div class="stat-value"><?php echo $rejectedRequests; ?></div>
                </div>
            </div>

            <div class="col-xl-3 col-md-6">
                <div class="stat-card light">
                    <div class="icon-wrap">
                        <i class="fa-solid fa-user-clock"></i>
                    </div>
                    <div class="stat-title">Pending User Approvals</div>
                    <div class="stat-value soft-number"><?php echo $pendingUsers; ?></div>
                </div>
            </div>
        </div>

        <div class="row g-4 mb-4">
            <div class="col-xl-8">
                <div class="dashboard-card">
                    <h4>Request Status Overview</h4>
                    <div class="chart-box">
                        <canvas id="requestStatusChart"></canvas>
                    </div>
                </div>
            </div>

            <div class="col-xl-4">
                <div class="dashboard-card">
                    <h4>Halal vs Haram Ingredients</h4>

                    <div class="mb-3">
                        <span class="summary-pill pill-halal">
                            <i class="fa-solid fa-leaf"></i>
                            Halal: <?php echo $halalIngredients; ?>
                        </span>

                        <span class="summary-pill pill-haram">
                            <i class="fa-solid fa-ban"></i>
                            Haram: <?php echo $haramIngredients; ?>
                        </span>
                    </div>

                    <div class="mini-chart-box">
                        <canvas id="ingredientChart"></canvas>
                    </div>
                </div>
            </div>
        </div>

        <div class="row g-4 mb-4">
            <div class="col-xl-4 col-md-6">
                <div class="dashboard-card">
                    <h4>Total Users</h4>
                    <div class="stat-value soft-number"><?php echo $totalUsers; ?></div>
                    <div class="mt-3">
                        <span class="summary-pill pill-info">
                            <i class="fa-solid fa-user-check"></i>
                            Approved: <?php echo $approvedUsers; ?>
                        </span>
                        <span class="summary-pill pill-info">
                            <i class="fa-solid fa-user-xmark"></i>
                            Rejected: <?php echo $rejectedUsers; ?>
                        </span>
                    </div>
                </div>
            </div>

            <div class="col-xl-4 col-md-6">
                <div class="dashboard-card">
                    <h4>Total Products</h4>
                    <div class="stat-value soft-number"><?php echo $totalProducts; ?></div>

                    <?php if (!$hasProductsTable): ?>
                        <p class="text-muted mt-2 mb-0">`products` table not created yet.</p>
                    <?php else: ?>
                        <div class="action-links mt-3">
                            <a href="add_product.php" class="action-link redirect-link" data-title="Opening Add Products" data-text="Loading add product page...">
                                <i class="fa-solid fa-plus"></i>
                                Add
                            </a>
                            <a href="manage_products.php" class="action-link redirect-link" data-title="Opening Manage Products" data-text="Loading products list...">
                                <i class="fa-solid fa-pen-to-square"></i>
                                Manage
                            </a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="col-xl-4 col-md-12">
                <div class="dashboard-card">
                    <h4>Total Contacts</h4>
                    <div class="stat-value soft-number"><?php echo $totalContacts; ?></div>

                    <?php if (!$hasContactsTable): ?>
                        <p class="text-muted mt-2 mb-0">`contacts` table not created yet.</p>
                    <?php else: ?>
                        <div class="action-links mt-3">
                            <a href="manage_contacts.php" class="action-link redirect-link" data-title="Opening Manage Contacts" data-text="Loading contact messages...">
                                <i class="fa-solid fa-envelope-open-text"></i>
                                Manage Contacts
                            </a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="row g-4 mb-4">
            <div class="col-xl-6">
                <div class="dashboard-card">
                    <h4>Latest User Requests</h4>

                    <?php if (!empty($latestRequests)): ?>
                        <div class="table-responsive">
                            <table class="table align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>#</th>
                                        <th>Ingredient</th>
                                        <th>User Email</th>
                                        <th>Status</th>
                                        <th>Date</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($latestRequests as $request): ?>
                                        <tr>
                                            <td><?php echo (int) $request['id']; ?></td>
                                            <td><?php echo htmlspecialchars($request['ingredient_name']); ?></td>
                                            <td><?php echo htmlspecialchars($request['user_email']); ?></td>
                                            <td>
                                                <?php
                                                    $status = strtolower($request['status']);
                                                    $class = 'status-pending';

                                                    if ($status === 'approved') {
                                                        $class = 'status-approved';
                                                    } elseif ($status === 'rejected') {
                                                        $class = 'status-rejected';
                                                    }
                                                ?>
                                                <span class="status-badge <?php echo $class; ?>">
                                                    <?php echo htmlspecialchars($request['status']); ?>
                                                </span>
                                            </td>
                                            <td><?php echo htmlspecialchars($request['created_at']); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                        <div class="action-links mt-3">
                            <a href="manage_requests.php" class="action-link redirect-link" data-title="Opening Request Management" data-text="Loading ingredient requests...">
                                <i class="fa-solid fa-list-check"></i>
                                Manage Requests
                            </a>
                        </div>
                    <?php else: ?>
                        <div class="empty-note">
                            No request records available yet, or the required columns are missing in `ingredient_requests`.
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="col-xl-6">
                <div class="dashboard-card">
                    <h4>Database Status</h4>

                    <div class="mb-3">
                        <span class="summary-pill pill-info">
                            <i class="fa-solid fa-database"></i>
                            Existing tables: <?php echo count($existingTables); ?>
                        </span>
                    </div>

                    <ul class="db-status-list">
                        <li><strong>users:</strong> <?php echo $hasUsersTable ? 'Available' : 'Missing'; ?></li>
                        <li><strong>ingredients:</strong> <?php echo $hasIngredientsTable ? 'Available' : 'Missing'; ?></li>
                        <li><strong>ingredient_requests:</strong> <?php echo $hasIngredientRequestsTable ? 'Available' : 'Missing'; ?></li>
                        <li><strong>products:</strong> <?php echo $hasProductsTable ? 'Available' : 'Missing'; ?></li>
                        <li><strong>contacts:</strong> <?php echo $hasContactsTable ? 'Available' : 'Missing'; ?></li>
                    </ul>

                    <?php if (!$hasProductsTable || !$hasContactsTable): ?>
                        <div class="empty-note mt-3">
                            Missing table counts are showing as 0 until those tables are created.
                        </div>
                    <?php endif; ?>

                    <div class="action-links mt-3">
                        <a href="manage_users.php" class="action-link redirect-link" data-title="Opening Manage Users" data-text="Loading user approvals...">
                            <i class="fa-solid fa-users-gear"></i>
                            Users
                        </a>

                        <a href="user_dashboard.php" class="action-link redirect-link" data-title="Opening Website" data-text="Redirecting to the main website...">
                            <i class="fa-solid fa-earth-asia"></i>
                            View Site
                        </a>

                        <a href="logout.php" class="action-link redirect-link" data-title="Logging Out" data-text="Signing you out securely...">
                            <i class="fa-solid fa-arrow-right-from-bracket"></i>
                            Logout
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </main>
</div>

<script>
    const pendingRequests = <?php echo (int) $pendingRequests; ?>;
    const approvedRequests = <?php echo (int) $approvedRequests; ?>;
    const rejectedRequests = <?php echo (int) $rejectedRequests; ?>;

    const halalIngredients = <?php echo (int) $halalIngredients; ?>;
    const haramIngredients = <?php echo (int) $haramIngredients; ?>;

    const requestStatusCtx = document.getElementById('requestStatusChart').getContext('2d');
    new Chart(requestStatusCtx, {
        type: 'bar',
        data: {
            labels: ['Pending', 'Approved', 'Rejected'],
            datasets: [{
                label: 'Requests',
                data: [pendingRequests, approvedRequests, rejectedRequests],
                backgroundColor: ['#d8b44c', '#56a36c', '#c96b6b'],
                borderRadius: 12,
                maxBarThickness: 70
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    display: false
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: {
                        precision: 0
                    },
                    grid: {
                        color: '#e8eef6'
                    }
                },
                x: {
                    grid: {
                        display: false
                    }
                }
            }
        }
    });

    const ingredientCtx = document.getElementById('ingredientChart').getContext('2d');
    new Chart(ingredientCtx, {
        type: 'doughnut',
        data: {
            labels: ['Halal', 'Haram'],
            datasets: [{
                data: [halalIngredients, haramIngredients],
                backgroundColor: ['#59a870', '#d97a7a'],
                borderWidth: 0,
                hoverOffset: 6
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            cutout: '72%',
            plugins: {
                legend: {
                    position: 'bottom'
                }
            }
        }
    });

    document.addEventListener('DOMContentLoaded', function () {
        const redirectLinks = document.querySelectorAll('.redirect-link');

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
                    timer: 950,
                    showConfirmButton: false,
                    allowOutsideClick: false,
                    allowEscapeKey: false,
                    didOpen: () => {
                        Swal.showLoading();
                    }
                });

                setTimeout(function () {
                    window.location.href = href;
                }, 950);
            });
        });
    });

    setInterval(() => {
        window.location.reload();
    }, 15000);
</script>

</body>
</html>
