<?php
session_start();
require_once __DIR__ . '/db.php';

if (!isset($_SESSION['user_id']) || strtolower($_SESSION['user_role'] ?? '') !== 'admin') {
    header("Location: login.php");
    exit();
}

$errors = [];
$products = [];

/*
|--------------------------------------------------------------------------
| Helper validation
|--------------------------------------------------------------------------
*/
function onlyLettersAndSpaces(string $value): bool
{
    return (bool) preg_match('/^[A-Za-z\s]+$/', $value);
}

/*
|--------------------------------------------------------------------------
| Handle single delete
|--------------------------------------------------------------------------
*/
if (isset($_GET['delete'])) {
    $deleteId = (int) $_GET['delete'];

    $deleteStmt = $conn->prepare("DELETE FROM products WHERE id = ?");
    if ($deleteStmt) {
        $deleteStmt->bind_param('i', $deleteId);

        if ($deleteStmt->execute()) {
            $_SESSION['product_manage_success_swal'] = 'Product deleted successfully.';
        } else {
            $_SESSION['product_manage_error_swal'] = 'Failed to delete product.';
        }

        $deleteStmt->close();
    } else {
        $_SESSION['product_manage_error_swal'] = 'Failed to prepare delete request.';
    }

    header("Location: manage_products.php");
    exit();
}

/*
|--------------------------------------------------------------------------
| Handle bulk delete
|--------------------------------------------------------------------------
*/
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_multiple_products'])) {
    $selectedProducts = $_POST['selected_products'] ?? [];

    if (!is_array($selectedProducts) || empty($selectedProducts)) {
        $_SESSION['product_manage_error_swal'] = 'Please select at least one product to delete.';
        header("Location: manage_products.php");
        exit();
    }

    $selectedProducts = array_map('intval', $selectedProducts);
    $selectedProducts = array_filter($selectedProducts, fn($id) => $id > 0);
    $selectedProducts = array_values(array_unique($selectedProducts));

    if (empty($selectedProducts)) {
        $_SESSION['product_manage_error_swal'] = 'Invalid product selection.';
        header("Location: manage_products.php");
        exit();
    }

    $placeholders = implode(',', array_fill(0, count($selectedProducts), '?'));
    $types = str_repeat('i', count($selectedProducts));

    $sql = "DELETE FROM products WHERE id IN ($placeholders)";
    $stmt = $conn->prepare($sql);

    if ($stmt) {
        $stmt->bind_param($types, ...$selectedProducts);

        if ($stmt->execute()) {
            $deletedCount = $stmt->affected_rows;
            $_SESSION['product_manage_success_swal'] = $deletedCount . ' product(s) deleted successfully.';
        } else {
            $_SESSION['product_manage_error_swal'] = 'Failed to delete selected products.';
        }

        $stmt->close();
    } else {
        $_SESSION['product_manage_error_swal'] = 'Failed to prepare bulk delete request.';
    }

    header("Location: manage_products.php");
    exit();
}

/*
|--------------------------------------------------------------------------
| Handle update
|--------------------------------------------------------------------------
*/
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_product'])) {
    $product_id = (int) ($_POST['product_id'] ?? 0);
    $product_name = trim($_POST['product_name'] ?? '');
    $brand_name = trim($_POST['brand_name'] ?? '');
    $category = trim($_POST['category'] ?? '');
    $ingredient_summary = trim($_POST['ingredient_summary'] ?? '');
    $halal_status = trim($_POST['halal_status'] ?? 'Doubtful');

    if ($product_name === '') {
        $errors[] = 'Product name is required.';
    } elseif (!onlyLettersAndSpaces($product_name)) {
        $errors[] = 'Product name can only contain letters and spaces.';
    }

    if ($brand_name !== '' && !onlyLettersAndSpaces($brand_name)) {
        $errors[] = 'Brand name can only contain letters and spaces.';
    }

    if ($category !== '' && !onlyLettersAndSpaces($category)) {
        $errors[] = 'Category can only contain letters and spaces.';
    }

    if (!in_array($halal_status, ['Halal', 'Haram', 'Doubtful'], true)) {
        $errors[] = 'Invalid halal status selected.';
    }

    $image_name = null;
    $image_type = null;
    $image_data = null;
    $newImageUploaded = false;

    if (isset($_FILES['product_image']) && $_FILES['product_image']['error'] !== UPLOAD_ERR_NO_FILE) {
        if ($_FILES['product_image']['error'] !== UPLOAD_ERR_OK) {
            $errors[] = 'There was an error uploading the new image.';
        } else {
            $allowedTypes = ['image/jpeg', 'image/png', 'image/jpg', 'image/webp'];
            $tmpPath = $_FILES['product_image']['tmp_name'];
            $fileSize = (int) $_FILES['product_image']['size'];
            $detectedType = mime_content_type($tmpPath);

            if (!in_array($detectedType, $allowedTypes, true)) {
                $errors[] = 'Only JPG, JPEG, PNG, and WEBP images are allowed.';
            }

            if ($fileSize > 5 * 1024 * 1024) {
                $errors[] = 'Image size must be less than 5MB.';
            }

            if (empty($errors)) {
                $image_name = $_FILES['product_image']['name'];
                $image_type = $detectedType;
                $image_data = file_get_contents($tmpPath);

                if ($image_data === false) {
                    $errors[] = 'Failed to read uploaded image data.';
                } else {
                    $newImageUploaded = true;
                }
            }
        }
    }

    if (empty($errors)) {
        if ($newImageUploaded) {
            $sql = "UPDATE products
                    SET product_name = ?, brand_name = ?, category = ?, ingredient_summary = ?, halal_status = ?,
                        image_name = ?, image_type = ?, image_data = ?
                    WHERE id = ?";

            $stmt = $conn->prepare($sql);

            if ($stmt) {
                $null = NULL;
                $stmt->bind_param(
                    "sssssssbi",
                    $product_name,
                    $brand_name,
                    $category,
                    $ingredient_summary,
                    $halal_status,
                    $image_name,
                    $image_type,
                    $null,
                    $product_id
                );

                $stmt->send_long_data(7, $image_data);

                if ($stmt->execute()) {
                    $_SESSION['product_manage_success_swal'] = 'Product updated successfully.';
                } else {
                    $_SESSION['product_manage_error_swal'] = 'Failed to update product.';
                }

                $stmt->close();
            } else {
                $_SESSION['product_manage_error_swal'] = 'Failed to prepare update query.';
            }
        } else {
            $sql = "UPDATE products
                    SET product_name = ?, brand_name = ?, category = ?, ingredient_summary = ?, halal_status = ?
                    WHERE id = ?";

            $stmt = $conn->prepare($sql);

            if ($stmt) {
                $stmt->bind_param(
                    "sssssi",
                    $product_name,
                    $brand_name,
                    $category,
                    $ingredient_summary,
                    $halal_status,
                    $product_id
                );

                if ($stmt->execute()) {
                    $_SESSION['product_manage_success_swal'] = 'Product updated successfully.';
                } else {
                    $_SESSION['product_manage_error_swal'] = 'Failed to update product.';
                }

                $stmt->close();
            } else {
                $_SESSION['product_manage_error_swal'] = 'Failed to prepare update query.';
            }
        }

        header("Location: manage_products.php");
        exit();
    }
}

/*
|--------------------------------------------------------------------------
| Fetch products
|--------------------------------------------------------------------------
*/
$result = $conn->query("
    SELECT id, product_name, brand_name, category, ingredient_summary, halal_status, image_name, image_type, image_data, created_at
    FROM products
    ORDER BY id DESC
");

if ($result) {
    while ($row = $result->fetch_assoc()) {
        $products[] = $row;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Products - Pure Check Sydney</title>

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

        .table-tools {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 14px;
            flex-wrap: wrap;
            margin-bottom: 18px;
        }

        .bulk-actions {
            display: flex;
            gap: 12px;
            align-items: center;
            flex-wrap: wrap;
        }

        .bulk-delete-btn {
            border: none;
            border-radius: 12px;
            padding: 11px 18px;
            font-weight: 800;
            color: #fff;
            background: linear-gradient(135deg, #cf4b4b, #b63a3a);
            box-shadow: 0 10px 22px rgba(182, 58, 58, 0.20);
        }

        .selected-count {
            color: var(--muted);
            font-weight: 700;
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

        .check-col {
            width: 52px;
            text-align: center;
        }

        .product-check {
            width: 18px;
            height: 18px;
            cursor: pointer;
        }

        .product-thumb {
            width: 64px;
            height: 64px;
            border-radius: 14px;
            object-fit: cover;
            border: 1px solid #dce7f5;
            background: #f8fbff;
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

        .action-group {
            display: flex;
            flex-wrap: wrap;
            gap: 14px;
            align-items: center;
        }

        .action-btn {
            border: none;
            border-radius: 12px;
            padding: 10px 16px;
            font-weight: 700;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: 0.25s ease;
        }

        .action-btn:hover {
            transform: translateY(-1px);
        }

        .btn-edit {
            background: #eef4ff;
            color: var(--primary);
        }

        .btn-delete {
            background: #fdecec;
            color: #b85353;
        }

        .modal {
            z-index: 2000 !important;
        }

        .modal-backdrop {
            z-index: 1990 !important;
        }

        .modal-dialog {
            margin-left: auto;
            margin-right: auto;
        }

        .modal-content {
            border-radius: 24px;
            border: none;
            box-shadow: var(--shadow);
        }

        .modal-header {
            border-bottom: 1px solid #e8eef7;
        }

        .modal-title {
            color: var(--primary);
            font-weight: 800;
        }

        .form-label {
            font-weight: 700;
            color: #42536b;
        }

        .form-control,
        .form-select {
            border-radius: 14px;
            padding: 12px 14px;
            border: 1px solid #d8e4f3;
            box-shadow: none;
        }

        .form-control:focus,
        .form-select:focus {
            border-color: #9fbbe2;
            box-shadow: 0 0 0 0.2rem rgba(53, 92, 138, 0.10);
        }

        textarea.form-control {
            min-height: 120px;
            resize: vertical;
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

        .preview-image {
            max-width: 120px;
            max-height: 120px;
            object-fit: cover;
            border-radius: 12px;
            border: 1px solid #dce7f5;
            margin-top: 10px;
        }

        @media (max-width: 991px) {
            .admin-main {
                margin-left: 0;
                padding: 20px;
            }

            .page-title {
                font-size: 34px;
            }

            .modal-dialog {
                max-width: calc(100% - 24px);
                margin: 12px auto;
            }
        }
    </style>
</head>
<body>

<?php include 'admin_side_navbar.php'; ?>

<main class="admin-main">
    <div class="page-header">
        <h1 class="page-title">
            <i class="fa-solid fa-boxes-stacked me-2"></i>
            Manage Products
        </h1>
        <p class="page-subtitle">Edit or delete the products you have already added.</p>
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
        <?php if (!empty($products)): ?>
            <form method="POST" id="bulkDeleteForm">
                <div class="table-tools">
                    <div class="bulk-actions">
                        <button type="button" class="bulk-delete-btn" id="deleteSelectedBtn">
                            <i class="fa-solid fa-trash-can me-2"></i>
                            Delete Selected
                        </button>
                        <span class="selected-count" id="selectedCount">0 product(s) selected</span>
                    </div>
                </div>

                <input type="hidden" name="delete_multiple_products" value="1">

                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead>
                            <tr>
                                <th class="check-col">
                                    <input type="checkbox" id="selectAllProducts" class="product-check">
                                </th>
                                <th>Image</th>
                                <th>Product Name</th>
                                <th>Brand</th>
                                <th>Category</th>
                                <th>Halal Status</th>
                                <th>Created</th>
                                <th style="min-width: 220px;">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($products as $product): ?>
                                <?php
                                    $status = $product['halal_status'] ?? 'Doubtful';
                                    $statusClass = 'status-doubtful';
                                    $statusIcon = 'fa-solid fa-circle-question';

                                    if ($status === 'Halal') {
                                        $statusClass = 'status-halal';
                                        $statusIcon = 'fa-solid fa-leaf';
                                    } elseif ($status === 'Haram') {
                                        $statusClass = 'status-haram';
                                        $statusIcon = 'fa-solid fa-ban';
                                    }

                                    $imageSrc = '';
                                    if (!empty($product['image_data']) && !empty($product['image_type'])) {
                                        $imageSrc = 'data:' . $product['image_type'] . ';base64,' . base64_encode($product['image_data']);
                                    }
                                ?>
                                <tr>
                                    <td class="check-col">
                                        <input
                                            type="checkbox"
                                            class="product-check product-row-check"
                                            name="selected_products[]"
                                            value="<?php echo (int) $product['id']; ?>"
                                        >
                                    </td>

                                    <td>
                                        <?php if ($imageSrc !== ''): ?>
                                            <img src="<?php echo $imageSrc; ?>" alt="Product" class="product-thumb">
                                        <?php else: ?>
                                            <div class="product-thumb d-flex align-items-center justify-content-center">
                                                <i class="fa-regular fa-image text-muted"></i>
                                            </div>
                                        <?php endif; ?>
                                    </td>

                                    <td class="fw-bold"><?php echo htmlspecialchars($product['product_name']); ?></td>
                                    <td><?php echo htmlspecialchars($product['brand_name']); ?></td>
                                    <td><?php echo htmlspecialchars($product['category']); ?></td>
                                    <td>
                                        <span class="status-badge <?php echo $statusClass; ?>">
                                            <i class="<?php echo $statusIcon; ?>"></i>
                                            <?php echo htmlspecialchars($status); ?>
                                        </span>
                                    </td>
                                    <td><?php echo htmlspecialchars($product['created_at']); ?></td>
                                    <td>
                                        <div class="action-group">
                                            <button
                                                type="button"
                                                class="action-btn btn-edit edit-product-btn"
                                                data-bs-toggle="modal"
                                                data-bs-target="#editProductModal"
                                                data-id="<?php echo (int) $product['id']; ?>"
                                                data-product_name="<?php echo htmlspecialchars($product['product_name'], ENT_QUOTES); ?>"
                                                data-brand_name="<?php echo htmlspecialchars($product['brand_name'], ENT_QUOTES); ?>"
                                                data-category="<?php echo htmlspecialchars($product['category'], ENT_QUOTES); ?>"
                                                data-ingredient_summary="<?php echo htmlspecialchars($product['ingredient_summary'], ENT_QUOTES); ?>"
                                                data-halal_status="<?php echo htmlspecialchars($product['halal_status'], ENT_QUOTES); ?>"
                                            >
                                                <i class="fa-solid fa-pen-to-square"></i>
                                                Edit
                                            </button>

                                            <button
                                                type="button"
                                                class="action-btn btn-delete delete-product-btn"
                                                data-id="<?php echo (int) $product['id']; ?>"
                                                data-name="<?php echo htmlspecialchars($product['product_name'], ENT_QUOTES); ?>"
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
            </form>
        <?php else: ?>
            <div class="empty-note">
                <i class="fa-solid fa-box-open mb-2"></i>
                <div>No products found yet.</div>
            </div>
        <?php endif; ?>
    </div>
</main>

<div class="modal fade" id="editProductModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <form method="POST" enctype="multipart/form-data" id="editProductForm" novalidate>
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="fa-solid fa-pen-to-square me-2"></i>
                        Edit Product
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>

                <div class="modal-body">
                    <input type="hidden" name="update_product" value="1">
                    <input type="hidden" name="product_id" id="edit_product_id">

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="edit_product_name" class="form-label">Product Name</label>
                            <input type="text" class="form-control letters-only" id="edit_product_name" name="product_name" required>
                        </div>

                        <div class="col-md-6">
                            <label for="edit_brand_name" class="form-label">Brand Name</label>
                            <input type="text" class="form-control letters-only" id="edit_brand_name" name="brand_name">
                        </div>

                        <div class="col-md-6">
                            <label for="edit_category" class="form-label">Category</label>
                            <input type="text" class="form-control letters-only" id="edit_category" name="category">
                        </div>

                        <div class="col-md-6">
                            <label for="edit_halal_status" class="form-label">Halal Status</label>
                            <select class="form-select" id="edit_halal_status" name="halal_status">
                                <option value="Halal">Halal</option>
                                <option value="Haram">Haram</option>
                                <option value="Doubtful">Doubtful</option>
                            </select>
                        </div>

                        <div class="col-12">
                            <label for="edit_ingredient_summary" class="form-label">Ingredient Summary</label>
                            <textarea class="form-control" id="edit_ingredient_summary" name="ingredient_summary"></textarea>
                        </div>

                        <div class="col-12">
                            <label for="edit_product_image" class="form-label">Replace Product Image</label>
                            <input
                                type="file"
                                class="form-control"
                                id="edit_product_image"
                                name="product_image"
                                accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                            >
                            <small class="text-muted">Optional. Leave empty if you do not want to change the image.</small>
                            <img id="editPreviewImage" class="preview-image" style="display:none;" alt="Preview">
                        </div>
                    </div>
                </div>

                <div class="modal-footer border-0 pt-0">
                    <button type="button" class="btn btn-secondary rounded-3" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="action-btn btn-edit">
                        <i class="fa-solid fa-floppy-disk"></i>
                        Update Product
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
const editButtons = document.querySelectorAll('.edit-product-btn');
const deleteButtons = document.querySelectorAll('.delete-product-btn');
const editForm = document.getElementById('editProductForm');
const editImageInput = document.getElementById('edit_product_image');
const editPreviewImage = document.getElementById('editPreviewImage');

const bulkDeleteForm = document.getElementById('bulkDeleteForm');
const selectAllProducts = document.getElementById('selectAllProducts');
const productRowChecks = document.querySelectorAll('.product-row-check');
const deleteSelectedBtn = document.getElementById('deleteSelectedBtn');
const selectedCount = document.getElementById('selectedCount');

function updateSelectedCount() {
    const checked = document.querySelectorAll('.product-row-check:checked').length;

    if (selectedCount) {
        selectedCount.textContent = checked + ' product(s) selected';
    }

    if (deleteSelectedBtn) {
        deleteSelectedBtn.disabled = checked === 0;
        deleteSelectedBtn.style.opacity = checked === 0 ? '0.6' : '1';
        deleteSelectedBtn.style.cursor = checked === 0 ? 'not-allowed' : 'pointer';
    }

    if (selectAllProducts) {
        selectAllProducts.checked = productRowChecks.length > 0 && checked === productRowChecks.length;
    }
}

document.querySelectorAll('.letters-only').forEach(function (input) {
    input.addEventListener('input', function () {
        this.value = this.value.replace(/[^A-Za-z\s]/g, '');
    });
});

editButtons.forEach(function (button) {
    button.addEventListener('click', function () {
        document.getElementById('edit_product_id').value = this.dataset.id;
        document.getElementById('edit_product_name').value = this.dataset.product_name;
        document.getElementById('edit_brand_name').value = this.dataset.brand_name;
        document.getElementById('edit_category').value = this.dataset.category;
        document.getElementById('edit_ingredient_summary').value = this.dataset.ingredient_summary;
        document.getElementById('edit_halal_status').value = this.dataset.halal_status;

        editImageInput.value = '';
        editPreviewImage.style.display = 'none';
        editPreviewImage.src = '';
    });
});

if (editImageInput) {
    editImageInput.addEventListener('change', function () {
        const file = this.files && this.files[0];

        if (!file) {
            editPreviewImage.style.display = 'none';
            editPreviewImage.src = '';
            return;
        }

        const allowed = ['image/jpeg', 'image/png', 'image/webp'];
        if (!allowed.includes(file.type)) {
            Swal.fire({
                icon: 'warning',
                title: 'Invalid Image',
                text: 'Please choose JPG, JPEG, PNG, or WEBP image only.'
            });
            this.value = '';
            editPreviewImage.style.display = 'none';
            editPreviewImage.src = '';
            return;
        }

        if (file.size > 5 * 1024 * 1024) {
            Swal.fire({
                icon: 'warning',
                title: 'File Too Large',
                text: 'Image size must be less than 5MB.'
            });
            this.value = '';
            editPreviewImage.style.display = 'none';
            editPreviewImage.src = '';
            return;
        }

        const reader = new FileReader();
        reader.onload = function (e) {
            editPreviewImage.src = e.target.result;
            editPreviewImage.style.display = 'block';
        };
        reader.readAsDataURL(file);
    });
}

if (editForm) {
    editForm.addEventListener('submit', function (e) {
        const productName = document.getElementById('edit_product_name').value.trim();
        const brandName = document.getElementById('edit_brand_name').value.trim();
        const category = document.getElementById('edit_category').value.trim();

        if (!productName) {
            e.preventDefault();
            Swal.fire({
                icon: 'warning',
                title: 'Missing Product Name',
                text: 'Please enter the product name.'
            });
            return;
        }

        if (!/^[A-Za-z\s]+$/.test(productName)) {
            e.preventDefault();
            Swal.fire({
                icon: 'warning',
                title: 'Invalid Product Name',
                text: 'Product name can only contain letters and spaces.'
            });
            return;
        }

        if (brandName && !/^[A-Za-z\s]+$/.test(brandName)) {
            e.preventDefault();
            Swal.fire({
                icon: 'warning',
                title: 'Invalid Brand Name',
                text: 'Brand name can only contain letters and spaces.'
            });
            return;
        }

        if (category && !/^[A-Za-z\s]+$/.test(category)) {
            e.preventDefault();
            Swal.fire({
                icon: 'warning',
                title: 'Invalid Category',
                text: 'Category can only contain letters and spaces.'
            });
            return;
        }

        Swal.fire({
            title: 'Updating Product',
            text: 'Please wait while the product is being updated...',
            allowOutsideClick: false,
            allowEscapeKey: false,
            showConfirmButton: false,
            didOpen: () => {
                Swal.showLoading();
            }
        });
    });
}

deleteButtons.forEach(function (button) {
    button.addEventListener('click', function () {
        const id = this.dataset.id;
        const name = this.dataset.name;

        Swal.fire({
            title: 'Delete Product?',
            text: 'Are you sure you want to delete "' + name + '"?',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Yes, delete it',
            cancelButtonText: 'Cancel',
            confirmButtonColor: '#d33'
        }).then((result) => {
            if (result.isConfirmed) {
                Swal.fire({
                    title: 'Deleting Product',
                    text: 'Please wait while the product is being deleted...',
                    allowOutsideClick: false,
                    allowEscapeKey: false,
                    showConfirmButton: false,
                    didOpen: () => {
                        Swal.showLoading();
                    }
                });

                setTimeout(() => {
                    window.location.href = 'manage_products.php?delete=' + encodeURIComponent(id);
                }, 700);
            }
        });
    });
});

if (selectAllProducts) {
    selectAllProducts.addEventListener('change', function () {
        productRowChecks.forEach(function (checkbox) {
            checkbox.checked = selectAllProducts.checked;
        });
        updateSelectedCount();
    });
}

productRowChecks.forEach(function (checkbox) {
    checkbox.addEventListener('change', updateSelectedCount);
});

if (deleteSelectedBtn && bulkDeleteForm) {
    deleteSelectedBtn.addEventListener('click', function () {
        const checked = document.querySelectorAll('.product-row-check:checked');

        if (checked.length === 0) {
            Swal.fire({
                icon: 'warning',
                title: 'No Products Selected',
                text: 'Please select at least one product to delete.'
            });
            return;
        }

        Swal.fire({
            title: 'Delete Selected Products?',
            text: 'Are you sure you want to delete ' + checked.length + ' selected product(s)?',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Yes, delete them',
            cancelButtonText: 'Cancel',
            confirmButtonColor: '#d33'
        }).then((result) => {
            if (result.isConfirmed) {
                Swal.fire({
                    title: 'Deleting Selected Products',
                    text: 'Please wait while the selected products are being deleted...',
                    allowOutsideClick: false,
                    allowEscapeKey: false,
                    showConfirmButton: false,
                    didOpen: () => {
                        Swal.showLoading();
                    }
                });

                setTimeout(() => {
                    bulkDeleteForm.submit();
                }, 700);
            }
        });
    });
}

updateSelectedCount();

<?php if (isset($_SESSION['product_manage_success_swal'])): ?>
Swal.fire({
    icon: 'success',
    title: 'Success',
    text: '<?php echo addslashes($_SESSION['product_manage_success_swal']); ?>',
    timer: 1600,
    showConfirmButton: false
});
<?php unset($_SESSION['product_manage_success_swal']); endif; ?>

<?php if (isset($_SESSION['product_manage_error_swal'])): ?>
Swal.fire({
    icon: 'error',
    title: 'Error',
    text: '<?php echo addslashes($_SESSION['product_manage_error_swal']); ?>'
});
<?php unset($_SESSION['product_manage_error_swal']); endif; ?>
</script>

</body>
</html>