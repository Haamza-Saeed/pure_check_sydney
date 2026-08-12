<?php
session_start();
require_once __DIR__ . '/db.php';

$search = trim($_GET['search'] ?? '');
$statusFilter = trim($_GET['status'] ?? '');

$sql = "SELECT id, product_name, brand_name, category, ingredient_summary, halal_status, image_type, image_data, created_at
        FROM products
        WHERE 1=1";

$params = [];
$types = '';

if ($search !== '') {
    $sql .= " AND (
        product_name LIKE ?
        OR brand_name LIKE ?
        OR category LIKE ?
        OR ingredient_summary LIKE ?
    )";
    $searchLike = '%' . $search . '%';
    $params[] = $searchLike;
    $params[] = $searchLike;
    $params[] = $searchLike;
    $params[] = $searchLike;
    $types .= 'ssss';
}

if ($statusFilter !== '' && in_array($statusFilter, ['Halal', 'Haram', 'Doubtful'], true)) {
    $sql .= " AND halal_status = ?";
    $params[] = $statusFilter;
    $types .= 's';
}

$sql .= " ORDER BY id DESC";

$products = [];
$stmt = $conn->prepare($sql);

if ($stmt) {
    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }

    $stmt->execute();
    $result = $stmt->get_result();

    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $products[] = $row;
        }
    }

    $stmt->close();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Products - Pure Check Sydney</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

    <style>
        :root {
            --primary: #198754;
            --primary-dark: #146c43;
            --primary-soft: #eaf7ef;
            --text-main: #1f2937;
            --text-soft: #6b7280;
            --bg-1: #f7fbf8;
            --bg-2: #eef8f1;
            --card-border: #e5efe8;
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
            color: var(--text-main);
            font-family: Arial, sans-serif;
            background:
                radial-gradient(circle at top right, rgba(25, 135, 84, 0.10), transparent 20%),
                linear-gradient(180deg, var(--bg-1) 0%, var(--bg-2) 100%);
        }

        .products-hero {
            padding: 48px 0 24px;
        }

        .products-hero h1 {
            font-size: 42px;
            font-weight: 800;
            color: var(--primary-dark);
            margin-bottom: 10px;
        }

        .products-hero p {
            font-size: 17px;
            color: var(--text-soft);
            margin-bottom: 0;
        }

        .filter-card {
            background: rgba(255,255,255,0.88);
            border: 1px solid var(--card-border);
            border-radius: 22px;
            box-shadow: var(--shadow);
            padding: 22px;
            margin-bottom: 28px;
        }

        .form-control,
        .form-select {
            border-radius: 14px;
            padding: 12px 14px;
            border: 1px solid #d8e7dc;
            box-shadow: none;
        }

        .form-control:focus,
        .form-select:focus {
            border-color: #8ec5a3;
            box-shadow: 0 0 0 0.2rem rgba(25, 135, 84, 0.10);
        }

        .btn-filter {
            border: none;
            border-radius: 14px;
            padding: 12px 20px;
            font-weight: 700;
            color: #fff;
            background: linear-gradient(135deg, var(--primary), var(--primary-dark));
            box-shadow: 0 12px 24px rgba(25, 135, 84, 0.18);
        }

        .btn-clear {
            border: 1px solid #cfe4d6;
            border-radius: 14px;
            padding: 12px 20px;
            font-weight: 700;
            color: var(--primary-dark);
            background: #fff;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }

        .products-grid {
            margin-bottom: 34px;
        }

        .product-card {
            background: rgba(255,255,255,0.92);
            border: 1px solid var(--card-border);
            border-radius: 24px;
            overflow: hidden;
            box-shadow: var(--shadow);
            height: 100%;
            transition: 0.25s ease;
        }

        .product-card:hover {
            transform: translateY(-4px);
        }

        .product-image-wrap {
            width: 100%;
            height: 230px;
            background: #f4faf6;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
            border-bottom: 1px solid #edf4ef;
        }

        .product-image-wrap img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .product-image-placeholder {
            color: #aac3b2;
            font-size: 46px;
        }

        .product-body {
            padding: 20px;
        }

        .product-title {
            font-size: 22px;
            font-weight: 800;
            color: #173825;
            margin-bottom: 8px;
        }

        .product-meta {
            font-size: 14px;
            color: var(--text-soft);
            margin-bottom: 12px;
        }

        .product-meta span {
            display: inline-block;
            margin-right: 12px;
            margin-bottom: 4px;
        }

        .status-badge {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 8px 14px;
            border-radius: 999px;
            font-size: 13px;
            font-weight: 800;
            margin-bottom: 14px;
        }

        .status-halal {
            background: var(--success-bg);
            color: var(--success-text);
        }

        .status-haram {
            background: var(--danger-bg);
            color: var(--danger-text);
        }

        .status-doubtful {
            background: var(--warning-bg);
            color: var(--warning-text);
        }

        .product-desc {
            color: #536273;
            font-size: 15px;
            line-height: 1.7;
            min-height: 74px;
            margin-bottom: 18px;
        }

        .product-actions {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }

        .btn-product {
            border: none;
            border-radius: 12px;
            padding: 11px 16px;
            font-weight: 700;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: 0.25s ease;
        }

        .btn-product-primary {
            background: var(--primary);
            color: #fff;
        }

        .btn-product-primary:hover {
            background: var(--primary-dark);
            color: #fff;
        }

        .empty-state {
            background: rgba(255,255,255,0.88);
            border: 1px dashed #cfe4d6;
            border-radius: 24px;
            padding: 44px 20px;
            text-align: center;
            color: var(--text-soft);
            box-shadow: var(--shadow);
        }

        .empty-state i {
            font-size: 42px;
            color: #b0cdbb;
            margin-bottom: 12px;
        }

        @media (max-width: 767px) {
            .products-hero h1 {
                font-size: 34px;
            }
        }
    </style>
</head>
<body>

<?php include "user_top_navbar.php"; ?>

<div class="container products-hero">
    <h1>All Products</h1>
    <p>Browse products and check their halal status, category, and ingredients.</p>
</div>

<div class="container">
    <div class="filter-card">
        <form method="GET" action="">
            <div class="row g-3 align-items-end">
                <div class="col-lg-6">
                    <label for="search" class="form-label fw-bold">Search Products</label>
                    <input
                        type="text"
                        class="form-control"
                        id="search"
                        name="search"
                        value="<?php echo htmlspecialchars($search); ?>"
                        placeholder="Search by product, brand, category, or ingredient"
                    >
                </div>

                <div class="col-lg-3">
                    <label for="status" class="form-label fw-bold">Filter by Status</label>
                    <select class="form-select" id="status" name="status">
                        <option value="">All Status</option>
                        <option value="Halal" <?php echo $statusFilter === 'Halal' ? 'selected' : ''; ?>>Halal</option>
                        <option value="Haram" <?php echo $statusFilter === 'Haram' ? 'selected' : ''; ?>>Haram</option>
                        <option value="Doubtful" <?php echo $statusFilter === 'Doubtful' ? 'selected' : ''; ?>>Doubtful</option>
                    </select>
                </div>

                <div class="col-lg-3 d-flex gap-2">
                    <button type="submit" class="btn btn-filter w-100">
                        <i class="fa-solid fa-magnifying-glass me-1"></i>
                        Search
                    </button>
                    <a href="products.php" class="btn-clear w-100 redirect-link" data-title="Clearing Filters" data-text="Refreshing product list...">
                        <i class="fa-solid fa-rotate-left me-1"></i>
                        Clear
                    </a>
                </div>
            </div>
        </form>
    </div>

    <div class="row g-4 products-grid">
        <?php if (!empty($products)): ?>
            <?php foreach ($products as $product): ?>
                <?php
                    $statusClass = 'status-doubtful';
                    $statusIcon = 'fa-solid fa-circle-question';

                    if ($product['halal_status'] === 'Halal') {
                        $statusClass = 'status-halal';
                        $statusIcon = 'fa-solid fa-leaf';
                    } elseif ($product['halal_status'] === 'Haram') {
                        $statusClass = 'status-haram';
                        $statusIcon = 'fa-solid fa-ban';
                    }

                    $shortDesc = trim($product['ingredient_summary'] ?? '');
                    if ($shortDesc === '') {
                        $shortDesc = 'No ingredient summary available for this product.';
                    } elseif (strlen($shortDesc) > 120) {
                        $shortDesc = substr($shortDesc, 0, 120) . '...';
                    }
                ?>
                <div class="col-lg-4 col-md-6">
                    <div class="product-card">
                        <div class="product-image-wrap">
                            <?php if (!empty($product['image_data']) && !empty($product['image_type'])): ?>
                                <img
                                    src="data:<?php echo htmlspecialchars($product['image_type']); ?>;base64,<?php echo base64_encode($product['image_data']); ?>"
                                    alt="<?php echo htmlspecialchars($product['product_name']); ?>"
                                >
                            <?php else: ?>
                                <div class="product-image-placeholder">
                                    <i class="fa-regular fa-image"></i>
                                </div>
                            <?php endif; ?>
                        </div>

                        <div class="product-body">
                            <div class="product-title"><?php echo htmlspecialchars($product['product_name']); ?></div>

                            <div class="product-meta">
                                <?php if (!empty($product['brand_name'])): ?>
                                    <span><i class="fa-solid fa-tag me-1"></i><?php echo htmlspecialchars($product['brand_name']); ?></span>
                                <?php endif; ?>

                                <?php if (!empty($product['category'])): ?>
                                    <span><i class="fa-solid fa-layer-group me-1"></i><?php echo htmlspecialchars($product['category']); ?></span>
                                <?php endif; ?>
                            </div>

                            <div class="status-badge <?php echo $statusClass; ?>">
                                <i class="<?php echo $statusIcon; ?>"></i>
                                <?php echo htmlspecialchars($product['halal_status']); ?>
                            </div>

                            <div class="product-desc">
                                <?php echo htmlspecialchars($shortDesc); ?>
                            </div>

                            <div class="product-actions">
                                <button
                                    type="button"
                                    class="btn-product btn-product-primary view-product-btn"
                                    data-title="<?php echo htmlspecialchars($product['product_name']); ?>"
                                    data-brand="<?php echo htmlspecialchars($product['brand_name'] ?? 'N/A'); ?>"
                                    data-category="<?php echo htmlspecialchars($product['category'] ?? 'N/A'); ?>"
                                    data-status="<?php echo htmlspecialchars($product['halal_status']); ?>"
                                    data-ingredients="<?php echo htmlspecialchars($product['ingredient_summary'] ?? 'No ingredient summary available.'); ?>"
                                >
                                    <i class="fa-solid fa-eye"></i>
                                    View Details
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php else: ?>
            <div class="col-12">
                <div class="empty-state">
                    <i class="fa-solid fa-box-open"></i>
                    <h4 class="mb-2">No products found</h4>
                    <p class="mb-0">No products match your search or filter yet.</p>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php include "user_bottom_navbar.php"; ?>

<script>
document.querySelectorAll('.view-product-btn').forEach(function(button) {
    button.addEventListener('click', function() {
        const title = this.getAttribute('data-title') || 'Product Details';
        const brand = this.getAttribute('data-brand') || 'N/A';
        const category = this.getAttribute('data-category') || 'N/A';
        const status = this.getAttribute('data-status') || 'N/A';
        const ingredients = this.getAttribute('data-ingredients') || 'No ingredient summary available.';

        Swal.fire({
            title: title,
            html: `
                <div style="text-align:left;">
                    <p><strong>Brand:</strong> ${brand}</p>
                    <p><strong>Category:</strong> ${category}</p>
                    <p><strong>Status:</strong> ${status}</p>
                    <p><strong>Ingredients:</strong><br>${ingredients}</p>
                </div>
            `,
            width: 650,
            confirmButtonText: 'Close'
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
</script>

</body>
</html>