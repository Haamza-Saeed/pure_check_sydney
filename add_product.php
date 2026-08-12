<?php
session_start();
require_once __DIR__ . '/db.php';

if (!isset($_SESSION['user_id']) || strtolower($_SESSION['user_role'] ?? '') !== 'admin') {
    header("Location: login.php");
    exit();
}

$errors = [];
$product_name = '';
$brand_name = '';
$category = '';
$ingredient_summary = '';
$halal_status = 'Doubtful';

const IMPORT_SESSION_KEY = 'pending_dataset_import';

/* =========================================================
   HELPERS
========================================================= */

function normalize_text($value): string
{
    return trim((string)$value);
}

function clean_halal_status($value, $default = 'Doubtful'): string
{
    $value = trim((string)$value);
    $allowed = ['Halal', 'Haram', 'Doubtful'];

    foreach ($allowed as $item) {
        if (strcasecmp($value, $item) === 0) {
            return $item;
        }
    }

    return $default;
}

function upload_error_message(int $code): string
{
    return match ($code) {
        UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Uploaded file is too large.',
        UPLOAD_ERR_PARTIAL => 'The file was only partially uploaded.',
        UPLOAD_ERR_NO_TMP_DIR => 'Temporary folder is missing on the server.',
        UPLOAD_ERR_CANT_WRITE => 'Failed to write uploaded file.',
        UPLOAD_ERR_EXTENSION => 'A PHP extension stopped the file upload.',
        default => 'There was an error uploading the file.',
    };
}

function parse_dataset_file(string $tmpPath, string $originalName): array
{
    $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

    if (!in_array($extension, ['csv', 'txt'], true)) {
        throw new RuntimeException('Only .csv and .txt dataset files are allowed.');
    }

    $rows = [];

    if ($extension === 'csv') {
        $handle = fopen($tmpPath, 'r');
        if (!$handle) {
            throw new RuntimeException('Unable to read the uploaded CSV file.');
        }

        $headers = fgetcsv($handle);
        if ($headers === false) {
            fclose($handle);
            throw new RuntimeException('The CSV file is empty.');
        }

        $headers = array_map(fn($h) => strtolower(trim((string)$h)), $headers);

        while (($data = fgetcsv($handle)) !== false) {
            if (count(array_filter($data, fn($v) => trim((string)$v) !== '')) === 0) {
                continue;
            }

            $row = [];
            foreach ($headers as $index => $header) {
                $row[$header] = isset($data[$index]) ? trim((string)$data[$index]) : '';
            }
            $rows[] = $row;
        }

        fclose($handle);
        return $rows;
    }

    $lines = file($tmpPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false || empty($lines)) {
        throw new RuntimeException('The TXT file is empty or unreadable.');
    }

    $delimiter = null;
    $firstLine = trim($lines[0]);

    if (str_contains($firstLine, '|')) {
        $delimiter = '|';
    } elseif (str_contains($firstLine, ',')) {
        $delimiter = ',';
    } elseif (str_contains($firstLine, "\t")) {
        $delimiter = "\t";
    } else {
        throw new RuntimeException('TXT file must contain delimited data using | , or tab.');
    }

    $headers = array_map(fn($h) => strtolower(trim((string)$h)), explode($delimiter, $firstLine));

    for ($i = 1; $i < count($lines); $i++) {
        $line = trim($lines[$i]);
        if ($line === '') {
            continue;
        }

        $parts = array_map('trim', explode($delimiter, $line));
        $row = [];

        foreach ($headers as $index => $header) {
            $row[$header] = $parts[$index] ?? '';
        }

        $rows[] = $row;
    }

    return $rows;
}

function arrays_equal_loose(array $a, array $b): bool
{
    ksort($a);
    ksort($b);

    foreach ($a as $key => $value) {
        $a[$key] = trim((string)$value);
    }

    foreach ($b as $key => $value) {
        $b[$key] = trim((string)$value);
    }

    return $a === $b;
}

function map_product_row(array $row): array
{
    return [
        'product_name' => normalize_text($row['product_name'] ?? $row['name'] ?? ''),
        'brand_name' => normalize_text($row['brand_name'] ?? $row['brand'] ?? ''),
        'category' => normalize_text($row['category'] ?? ''),
        'ingredient_summary' => normalize_text($row['ingredient_summary'] ?? $row['ingredients'] ?? $row['ingredient'] ?? ''),
        'halal_status' => clean_halal_status($row['halal_status'] ?? 'Doubtful'),
    ];
}

function map_ingredient_row(array $row): array
{
    $eCode = normalize_text($row['e_code'] ?? $row['ecode'] ?? $row['code'] ?? '');
    $eCode = $eCode !== '' ? strtoupper($eCode) : '';

    return [
        'ingredient_name' => normalize_text($row['ingredient_name'] ?? $row['name'] ?? ''),
        'e_code' => $eCode,
        'halal_status' => clean_halal_status($row['halal_status'] ?? 'Doubtful'),
        'description' => normalize_text($row['description'] ?? $row['details'] ?? ''),
    ];
}

function compare_product_data(array $existing, array $incoming): bool
{
    $old = [
        'product_name' => normalize_text($existing['product_name'] ?? ''),
        'brand_name' => normalize_text($existing['brand_name'] ?? ''),
        'category' => normalize_text($existing['category'] ?? ''),
        'ingredient_summary' => normalize_text($existing['ingredient_summary'] ?? ''),
        'halal_status' => clean_halal_status($existing['halal_status'] ?? 'Doubtful'),
    ];

    $new = [
        'product_name' => normalize_text($incoming['product_name'] ?? ''),
        'brand_name' => normalize_text($incoming['brand_name'] ?? ''),
        'category' => normalize_text($incoming['category'] ?? ''),
        'ingredient_summary' => normalize_text($incoming['ingredient_summary'] ?? ''),
        'halal_status' => clean_halal_status($incoming['halal_status'] ?? 'Doubtful'),
    ];

    return arrays_equal_loose($old, $new);
}

function compare_ingredient_data(array $existing, array $incoming): bool
{
    $old = [
        'ingredient_name' => normalize_text($existing['ingredient_name'] ?? ''),
        'e_code' => strtoupper(normalize_text($existing['e_code'] ?? '')),
        'halal_status' => clean_halal_status($existing['halal_status'] ?? 'Doubtful'),
        'description' => normalize_text($existing['description'] ?? ''),
    ];

    $new = [
        'ingredient_name' => normalize_text($incoming['ingredient_name'] ?? ''),
        'e_code' => strtoupper(normalize_text($incoming['e_code'] ?? '')),
        'halal_status' => clean_halal_status($incoming['halal_status'] ?? 'Doubtful'),
        'description' => normalize_text($incoming['description'] ?? ''),
    ];

    return arrays_equal_loose($old, $new);
}

function find_existing_product(mysqli $conn, string $productName, string $brandName): ?array
{
    $sql = "SELECT id, product_name, brand_name, category, ingredient_summary, halal_status
            FROM products
            WHERE LOWER(product_name) = LOWER(?) AND LOWER(COALESCE(brand_name, '')) = LOWER(?)
            LIMIT 1";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        throw new RuntimeException('Failed to prepare product lookup query.');
    }

    $stmt->bind_param("ss", $productName, $brandName);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result ? $result->fetch_assoc() : null;
    $stmt->close();

    return $row ?: null;
}

function find_existing_ingredient(mysqli $conn, string $eCode): ?array
{
    $sql = "SELECT id, ingredient_name, e_code, halal_status, description
            FROM ingredients
            WHERE UPPER(COALESCE(e_code, '')) = UPPER(?)
            LIMIT 1";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        throw new RuntimeException('Failed to prepare ingredient lookup query.');
    }

    $stmt->bind_param("s", $eCode);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result ? $result->fetch_assoc() : null;
    $stmt->close();

    return $row ?: null;
}

function insert_product(mysqli $conn, array $row): bool
{
    $sql = "INSERT INTO products (product_name, brand_name, category, ingredient_summary, halal_status, image_name, image_type, image_data)
            VALUES (?, ?, ?, ?, ?, NULL, NULL, NULL)";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return false;
    }

    $stmt->bind_param(
        "sssss",
        $row['product_name'],
        $row['brand_name'],
        $row['category'],
        $row['ingredient_summary'],
        $row['halal_status']
    );

    $ok = $stmt->execute();
    $stmt->close();

    return $ok;
}

function update_product(mysqli $conn, int $id, array $row): bool
{
    $sql = "UPDATE products
            SET product_name = ?, brand_name = ?, category = ?, ingredient_summary = ?, halal_status = ?
            WHERE id = ?";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return false;
    }

    $stmt->bind_param(
        "sssssi",
        $row['product_name'],
        $row['brand_name'],
        $row['category'],
        $row['ingredient_summary'],
        $row['halal_status'],
        $id
    );

    $ok = $stmt->execute();
    $stmt->close();

    return $ok;
}

function insert_ingredient(mysqli $conn, array $row): bool
{
    $sql = "INSERT INTO ingredients (ingredient_name, e_code, halal_status, description)
            VALUES (?, ?, ?, ?)";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return false;
    }

    $stmt->bind_param(
        "ssss",
        $row['ingredient_name'],
        $row['e_code'],
        $row['halal_status'],
        $row['description']
    );

    $ok = $stmt->execute();
    $stmt->close();

    return $ok;
}

function update_ingredient(mysqli $conn, int $id, array $row): bool
{
    $sql = "UPDATE ingredients
            SET ingredient_name = ?, e_code = ?, halal_status = ?, description = ?
            WHERE id = ?";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return false;
    }

    $stmt->bind_param(
        "ssssi",
        $row['ingredient_name'],
        $row['e_code'],
        $row['halal_status'],
        $row['description'],
        $id
    );

    $ok = $stmt->execute();
    $stmt->close();

    return $ok;
}

function process_dataset_preview(mysqli $conn, array $rows, string $datasetType): array
{
    $summary = [
        'dataset_type' => $datasetType,
        'to_insert' => [],
        'conflicts' => [],
        'skipped' => [],
        'invalid' => [],
    ];

    foreach ($rows as $index => $rawRow) {
        $lineNo = $index + 2;

        if ($datasetType === 'product') {
            $row = map_product_row($rawRow);

            if ($row['product_name'] === '') {
                $summary['invalid'][] = "Row {$lineNo}: Product name is required.";
                continue;
            }

            $existing = find_existing_product($conn, $row['product_name'], $row['brand_name']);

            if (!$existing) {
                $summary['to_insert'][] = [
                    'line' => $lineNo,
                    'data' => $row,
                ];
                continue;
            }

            if (compare_product_data($existing, $row)) {
                $summary['skipped'][] = "Row {$lineNo}: Product already exists, so it was skipped.";
                continue;
            }

            $summary['conflicts'][] = [
                'line' => $lineNo,
                'type' => 'product',
                'key' => $row['product_name'] . '|' . $row['brand_name'],
                'existing_id' => (int)$existing['id'],
                'label' => trim($row['product_name'] . ($row['brand_name'] !== '' ? ' - ' . $row['brand_name'] : '')),
                'existing' => $existing,
                'incoming' => $row,
            ];
        } else {
            $row = map_ingredient_row($rawRow);

            if ($row['ingredient_name'] === '') {
                $summary['invalid'][] = "Row {$lineNo}: Ingredient name is required.";
                continue;
            }

            if ($row['e_code'] === '') {
                $summary['invalid'][] = "Row {$lineNo}: E-code is required for ingredient dataset.";
                continue;
            }

            $existing = find_existing_ingredient($conn, $row['e_code']);

            if (!$existing) {
                $summary['to_insert'][] = [
                    'line' => $lineNo,
                    'data' => $row,
                ];
                continue;
            }

            if (compare_ingredient_data($existing, $row)) {
                $summary['skipped'][] = "Row {$lineNo}: Ingredient {$row['e_code']} already exists, so it was skipped.";
                continue;
            }

            $summary['conflicts'][] = [
                'line' => $lineNo,
                'type' => 'ingredient',
                'key' => $row['e_code'],
                'existing_id' => (int)$existing['id'],
                'label' => trim($row['ingredient_name'] . ' (' . $row['e_code'] . ')'),
                'existing' => $existing,
                'incoming' => $row,
            ];
        }
    }

    return $summary;
}

function apply_pending_import(mysqli $conn, array $pendingImport, array $decisions): array
{
    $inserted = 0;
    $updated = 0;
    $keptOld = 0;
    $failed = [];

    if (!isset($pendingImport['dataset_type'], $pendingImport['to_insert'], $pendingImport['conflicts'])) {
        throw new RuntimeException('Pending import data is invalid.');
    }

    $datasetType = $pendingImport['dataset_type'];

    foreach ($pendingImport['to_insert'] as $item) {
        $ok = false;

        if ($datasetType === 'product') {
            $ok = insert_product($conn, $item['data']);
        } else {
            $ok = insert_ingredient($conn, $item['data']);
        }

        if ($ok) {
            $inserted++;
        } else {
            $failed[] = "Failed to insert row from line {$item['line']}.";
        }
    }

    foreach ($pendingImport['conflicts'] as $index => $conflict) {
        $decision = $decisions[$index] ?? 'old';

        if ($decision === 'updated') {
            $ok = false;

            if ($conflict['type'] === 'product') {
                $ok = update_product($conn, (int)$conflict['existing_id'], $conflict['incoming']);
            } else {
                $ok = update_ingredient($conn, (int)$conflict['existing_id'], $conflict['incoming']);
            }

            if ($ok) {
                $updated++;
            } else {
                $failed[] = "Failed to update conflict row from line {$conflict['line']}.";
            }
        } else {
            $keptOld++;
        }
    }

    return [
        'inserted' => $inserted,
        'updated' => $updated,
        'kept_old' => $keptOld,
        'failed' => $failed,
    ];
}

/* =========================================================
   CLEAR IMPORT
========================================================= */

if (isset($_GET['clear_import']) && $_GET['clear_import'] == '1') {
    unset($_SESSION[IMPORT_SESSION_KEY]);
    header("Location: add_product.php");
    exit();
}

/* =========================================================
   NORMAL SINGLE PRODUCT SAVE
========================================================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_single_product') {
    $product_name = trim($_POST['product_name'] ?? '');
    $brand_name = trim($_POST['brand_name'] ?? '');
    $category = trim($_POST['category'] ?? '');
    $ingredient_summary = trim($_POST['ingredient_summary'] ?? '');
    $halal_status = trim($_POST['halal_status'] ?? 'Doubtful');

    if ($product_name === '') {
        $errors[] = 'Product name is required.';
    }

    if (!in_array($halal_status, ['Halal', 'Haram', 'Doubtful'], true)) {
        $errors[] = 'Invalid halal status selected.';
    }

    $image_name = null;
    $image_type = null;
    $image_data = null;

    if (isset($_FILES['product_image']) && $_FILES['product_image']['error'] !== UPLOAD_ERR_NO_FILE) {
        if ($_FILES['product_image']['error'] !== UPLOAD_ERR_OK) {
            $errors[] = 'There was an error uploading the image.';
        } else {
            $allowedTypes = ['image/jpeg', 'image/png', 'image/jpg', 'image/webp'];
            $tmpPath = $_FILES['product_image']['tmp_name'];
            $fileSize = (int)$_FILES['product_image']['size'];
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
                }
            }
        }
    }

    if (empty($errors)) {
        $sql = "INSERT INTO products
                (product_name, brand_name, category, ingredient_summary, halal_status, image_name, image_type, image_data)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)";

        $stmt = $conn->prepare($sql);

        if ($stmt) {
            $null = null;
            $stmt->bind_param(
                "sssssssb",
                $product_name,
                $brand_name,
                $category,
                $ingredient_summary,
                $halal_status,
                $image_name,
                $image_type,
                $null
            );

            if ($image_data !== null) {
                $stmt->send_long_data(7, $image_data);
            }

            if ($stmt->execute()) {
                $_SESSION['product_success_swal'] = 'Product added successfully.';
                header("Location: add_product.php");
                exit();
            } else {
                $errors[] = 'Failed to save product. Please try again.';
            }

            $stmt->close();
        } else {
            $errors[] = 'Something went wrong while preparing the product query.';
        }
    }
}

/* =========================================================
   DATASET PREVIEW / IMPORT
========================================================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'preview_dataset_import') {
    $datasetType = strtolower(trim($_POST['dataset_type'] ?? ''));

    if (!in_array($datasetType, ['product', 'ingredient'], true)) {
        $errors[] = 'Please choose whether you want to import product dataset or ingredient dataset.';
    }

    if (!isset($_FILES['dataset_file']) || $_FILES['dataset_file']['error'] === UPLOAD_ERR_NO_FILE) {
        $errors[] = 'Please choose a dataset file.';
    } elseif ($_FILES['dataset_file']['error'] !== UPLOAD_ERR_OK) {
        $errors[] = upload_error_message((int)$_FILES['dataset_file']['error']);
    }

    if (empty($errors)) {
        try {
            $rows = parse_dataset_file($_FILES['dataset_file']['tmp_name'], $_FILES['dataset_file']['name']);
            $preview = process_dataset_preview($conn, $rows, $datasetType);

            $_SESSION[IMPORT_SESSION_KEY] = $preview;

            if (empty($preview['to_insert']) && empty($preview['conflicts']) && empty($preview['invalid'])) {
                $_SESSION['product_success_swal'] = 'Dataset checked successfully. Nothing new to import.';
            } else {
                $_SESSION['product_success_swal'] = 'Dataset checked successfully. Please review the results below.';
            }

            header("Location: add_product.php");
            exit();
        } catch (Throwable $e) {
            $errors[] = $e->getMessage();
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'apply_dataset_import') {
    $pendingImport = $_SESSION[IMPORT_SESSION_KEY] ?? null;

    if (!$pendingImport) {
        $errors[] = 'No pending dataset import found. Please upload the dataset again.';
    } else {
        try {
            $decisions = $_POST['conflict_decision'] ?? [];
            $result = apply_pending_import($conn, $pendingImport, $decisions);

            unset($_SESSION[IMPORT_SESSION_KEY]);

            $message = "Dataset import completed. Inserted: {$result['inserted']}, Updated: {$result['updated']}, Kept Old: {$result['kept_old']}.";

            if (!empty($result['failed'])) {
                $message .= ' Some rows failed.';
            }

            $_SESSION['product_success_swal'] = $message;
            header("Location: add_product.php");
            exit();
        } catch (Throwable $e) {
            $errors[] = $e->getMessage();
        }
    }
}

$pendingImport = $_SESSION[IMPORT_SESSION_KEY] ?? null;
$hasPendingImport = is_array($pendingImport) && !empty($pendingImport['dataset_type']);
$hasImportableRows = $hasPendingImport && (!empty($pendingImport['to_insert']) || !empty($pendingImport['conflicts']));
$layoutClass = $hasPendingImport ? 'has-review' : 'no-review';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Add Product - Pure Check Sydney</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

    <style>
        :root {
            --bg-1: #f2f6fc;
            --bg-2: #e9f1fb;
            --surface: rgba(255, 255, 255, 0.94);
            --text: #1f2937;
            --muted: #708096;
            --primary: #2f5d95;
            --primary-2: #4f80bf;
            --primary-3: #89afe0;
            --primary-soft: #eef5fd;
            --primary-border: #d7e5f6;
            --success-bg: #e8f7ef;
            --success-text: #24714a;
            --danger-bg: #fdecec;
            --danger-text: #b85353;
            --warning-bg: #fff5de;
            --warning-text: #9c6b07;
            --secondary-bg: #f3f4f6;
            --secondary-text: #4b5563;
            --shadow-sm: 0 10px 22px rgba(31, 41, 55, 0.06);
            --shadow-md: 0 18px 42px rgba(31, 41, 55, 0.10);
            --radius-xl: 30px;
            --radius-lg: 22px;
            --radius-md: 16px;
        }

        * {
            box-sizing: border-box;
        }

        html {
            scroll-behavior: smooth;
        }

        body {
            margin: 0;
            color: var(--text);
            font-family: Arial, sans-serif;
            background:
                radial-gradient(circle at top right, rgba(79, 128, 191, 0.18), transparent 24%),
                radial-gradient(circle at top left, rgba(47, 93, 149, 0.14), transparent 20%),
                linear-gradient(180deg, var(--bg-1) 0%, var(--bg-2) 100%);
            min-height: 100vh;
        }

        .admin-main {
            margin-left: 270px;
            padding: 34px 32px 48px;
        }

        .page-header {
            margin-bottom: 26px;
        }

        .page-title {
            margin: 0 0 8px;
            font-size: 42px;
            font-weight: 800;
            letter-spacing: -0.02em;
            color: var(--primary);
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .page-subtitle {
            margin: 0;
            color: var(--muted);
            font-size: 16px;
            line-height: 1.6;
            max-width: 760px;
        }

        .content-grid {
            display: grid;
            gap: 26px;
            align-items: start;
        }

        .content-grid.no-review {
            grid-template-columns: minmax(0, 1fr);
        }

        .content-grid.has-review {
            grid-template-columns: minmax(0, 1.15fr) minmax(340px, 0.85fr);
        }

        .left-stack,
        .right-stack {
            display: flex;
            flex-direction: column;
            gap: 26px;
        }

        .right-stack:empty {
            display: none;
        }

        .form-card {
            background: var(--surface);
            backdrop-filter: blur(10px);
            border-radius: var(--radius-xl);
            padding: 30px;
            box-shadow: var(--shadow-md);
            border: 1px solid rgba(215, 229, 246, 0.95);
            overflow: hidden;
            position: relative;
            width: 100%;
        }

        .form-card::before {
            content: "";
            position: absolute;
            inset: 0 0 auto 0;
            height: 5px;
            background: linear-gradient(90deg, var(--primary), var(--primary-2), var(--primary-3));
            opacity: 0.95;
        }

        .section-title {
            font-size: 24px;
            font-weight: 800;
            color: var(--primary);
            margin-bottom: 20px;
            letter-spacing: -0.01em;
        }

        .form-label {
            font-weight: 800;
            color: #3f526c;
            margin-bottom: 8px;
            font-size: 14px;
            letter-spacing: 0.01em;
        }

        .form-control,
        .form-select {
            border-radius: 18px;
            padding: 14px 16px;
            border: 1px solid #d8e4f3;
            background: #fff;
            color: var(--text);
            box-shadow: none;
            transition: all 0.22s ease;
            min-height: 56px;
            font-size: 16px;
        }

        .form-control::placeholder,
        .form-select {
            color: #8a98ab;
        }

        .form-control:hover,
        .form-select:hover {
            border-color: #bad0ec;
        }

        .form-control:focus,
        .form-select:focus {
            border-color: #91b3df;
            box-shadow: 0 0 0 0.24rem rgba(47, 93, 149, 0.12);
            background: #fff;
        }

        textarea.form-control {
            min-height: 170px;
            resize: vertical;
            line-height: 1.65;
        }

        .field-block {
            display: flex;
            flex-direction: column;
            gap: 6px;
        }

        .upload-box,
        .dataset-box {
            border: 1.5px dashed #c9d9ef;
            background: linear-gradient(180deg, #fbfdff 0%, #f4f8fd 100%);
            border-radius: 24px;
            padding: 24px;
            box-shadow: inset 0 1px 0 rgba(255,255,255,0.75);
        }

        .upload-box {
            text-align: center;
        }

        .upload-box i,
        .dataset-box i {
            font-size: 30px;
            color: var(--primary);
            margin-bottom: 10px;
        }

        .upload-title {
            font-weight: 800;
            color: var(--primary);
            margin-bottom: 6px;
            font-size: 17px;
        }

        .helper-text {
            color: var(--muted);
            font-size: 14px;
            line-height: 1.7;
        }

        .btn-save,
        .btn-reset,
        .btn-outline-main {
            border-radius: 16px;
            padding: 14px 24px;
            font-weight: 800;
            min-height: 54px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            transition: all 0.22s ease;
        }

        .btn-save {
            border: none;
            color: #fff;
            background: linear-gradient(135deg, var(--primary), var(--primary-2));
            box-shadow: 0 16px 30px rgba(47, 93, 149, 0.22);
        }

        .btn-save:hover {
            transform: translateY(-2px);
            box-shadow: 0 20px 34px rgba(47, 93, 149, 0.25);
            filter: brightness(1.03);
        }

        .btn-reset,
        .btn-outline-main {
            border: 1px solid var(--primary-border);
            color: var(--primary);
            background: #fff;
            box-shadow: var(--shadow-sm);
        }

        .btn-reset:hover,
        .btn-outline-main:hover {
            background: var(--primary-soft);
            border-color: #bfd4ee;
            transform: translateY(-1px);
        }

        .action-row {
            display: flex;
            gap: 14px;
            flex-wrap: wrap;
            margin-top: 8px;
        }

        .alert-custom {
            border-radius: 18px;
            border: none;
            box-shadow: var(--shadow-sm);
        }

        .preview-box {
            margin-top: 16px;
            display: none;
            background: #fff;
            border: 1px solid #dce8f6;
            border-radius: 18px;
            padding: 14px;
            box-shadow: var(--shadow-sm);
        }

        .preview-box img {
            max-width: 180px;
            max-height: 180px;
            border-radius: 16px;
            border: 1px solid #dbe7f5;
            object-fit: cover;
            box-shadow: 0 10px 24px rgba(31, 41, 55, 0.09);
        }

        .dataset-toggle-wrap {
            display: flex;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
            padding: 14px 16px;
            background: #f7fbff;
            border: 1px solid #dbe8f8;
            border-radius: 18px;
            margin-bottom: 16px;
        }

        .form-check-input {
            width: 1.15rem;
            height: 1.15rem;
            margin-top: 0;
            border-color: #afc5e3;
            cursor: pointer;
        }

        .form-check-input:checked {
            background-color: var(--primary);
            border-color: var(--primary);
        }

        .form-check-label {
            cursor: pointer;
            color: #334155;
            font-weight: 800;
        }

        .dataset-panel {
            display: none;
            animation: fadeSlide 0.28s ease;
        }

        .dataset-panel.show {
            display: block;
        }

        @keyframes fadeSlide {
            from {
                opacity: 0;
                transform: translateY(8px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .conflict-card {
            background: #fff;
            border: 1px solid #dbe7f5;
            border-radius: 20px;
            padding: 18px;
            margin-bottom: 18px;
            box-shadow: var(--shadow-sm);
        }

        .mini-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
            margin-top: 10px;
            overflow: hidden;
            border-radius: 16px;
        }

        .mini-table th,
        .mini-table td {
            border: 1px solid #e2e8f0;
            padding: 12px;
            vertical-align: top;
            font-size: 14px;
            background: #fff;
        }

        .mini-table th {
            background: #f4f8fd;
            color: var(--primary);
            width: 170px;
            font-weight: 800;
        }

        .badge-soft {
            background: var(--primary-soft);
            color: var(--primary);
            border: 1px solid var(--primary-border);
            padding: 8px 13px;
            border-radius: 999px;
            font-size: 13px;
            font-weight: 800;
        }

        .summary-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 14px;
        }

        .summary-card {
            border: 1px solid #d9e6f6;
            border-radius: 22px;
            padding: 18px;
            background: linear-gradient(180deg, #fbfdff 0%, #f4f8fd 100%);
            box-shadow: var(--shadow-sm);
        }

        .summary-title {
            color: var(--primary);
            font-weight: 800;
            margin-bottom: 6px;
            font-size: 13px;
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }

        .summary-count {
            font-size: 30px;
            font-weight: 800;
            line-height: 1;
            color: #1e3a5f;
        }

        .empty-import-note {
            background: var(--secondary-bg);
            color: var(--secondary-text);
            border: 1px solid #e5e7eb;
            border-radius: 16px;
            padding: 15px 16px;
            font-weight: 700;
        }

        pre.mb-0 {
            white-space: pre-wrap;
            word-break: break-word;
            font-size: 13px;
            line-height: 1.55;
            color: #334155;
        }

        .row.g-4,
        .row.g-3 {
            --bs-gutter-y: 1.25rem;
        }

        @media (max-width: 1199px) {
            .admin-main {
                padding: 28px 22px 40px;
            }

            .content-grid.has-review,
            .content-grid.no-review {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 991px) {
            .admin-main {
                margin-left: 0;
                padding: 20px 16px 34px;
            }

            .page-title {
                font-size: 34px;
            }

            .page-subtitle {
                font-size: 15px;
            }

            .form-card {
                border-radius: 24px;
                padding: 22px 18px;
            }

            .section-title {
                font-size: 21px;
            }

            .dataset-toggle-wrap {
                align-items: flex-start;
            }
        }

        @media (max-width: 767px) {
            .page-title {
                font-size: 30px;
                line-height: 1.2;
            }

            .btn-save,
            .btn-reset,
            .btn-outline-main {
                width: 100%;
            }

            .summary-grid {
                grid-template-columns: 1fr 1fr;
            }

            .mini-table th,
            .mini-table td {
                padding: 10px;
                font-size: 13px;
            }

            .upload-box,
            .dataset-box {
                padding: 18px;
            }
        }

        @media (max-width: 575px) {
            .summary-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>

<?php include 'admin_side_navbar.php'; ?>

<main class="admin-main">
    <div class="page-header">
        <h1 class="page-title">
            <i class="fa-solid fa-square-plus"></i>
            Add Product
        </h1>
        <p class="page-subtitle">Add a new product manually or import a dataset file.</p>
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

    <div class="content-grid <?php echo $layoutClass; ?>">
        <div class="left-stack">
            <div class="form-card">
                <div class="section-title">Product Details</div>

                <form method="POST" enctype="multipart/form-data" id="addProductForm" novalidate>
                    <input type="hidden" name="action" value="save_single_product">

                    <div class="row g-4">
                        <div class="col-md-6">
                            <div class="field-block">
                                <label for="product_name" class="form-label">Product Name</label>
                                <input
                                    type="text"
                                    class="form-control"
                                    id="product_name"
                                    name="product_name"
                                    value="<?php echo htmlspecialchars($product_name); ?>"
                                    placeholder="Enter product name"
                                >
                            </div>
                        </div>

                        <div class="col-md-6">
                            <div class="field-block">
                                <label for="brand_name" class="form-label">Brand Name</label>
                                <input
                                    type="text"
                                    class="form-control"
                                    id="brand_name"
                                    name="brand_name"
                                    value="<?php echo htmlspecialchars($brand_name); ?>"
                                    placeholder="Enter brand name"
                                >
                            </div>
                        </div>

                        <div class="col-md-6">
                            <div class="field-block">
                                <label for="category" class="form-label">Category</label>
                                <input
                                    type="text"
                                    class="form-control"
                                    id="category"
                                    name="category"
                                    value="<?php echo htmlspecialchars($category); ?>"
                                    placeholder="Example: Snacks, Drinks, Biscuits"
                                >
                            </div>
                        </div>

                        <div class="col-md-6">
                            <div class="field-block">
                                <label for="halal_status" class="form-label">Halal Status</label>
                                <select class="form-select" id="halal_status" name="halal_status">
                                    <option value="Halal" <?php echo $halal_status === 'Halal' ? 'selected' : ''; ?>>Halal</option>
                                    <option value="Haram" <?php echo $halal_status === 'Haram' ? 'selected' : ''; ?>>Haram</option>
                                    <option value="Doubtful" <?php echo $halal_status === 'Doubtful' ? 'selected' : ''; ?>>Doubtful</option>
                                </select>
                            </div>
                        </div>

                        <div class="col-12">
                            <div class="field-block">
                                <label for="ingredient_summary" class="form-label">Ingredient Summary</label>
                                <textarea
                                    class="form-control"
                                    id="ingredient_summary"
                                    name="ingredient_summary"
                                    placeholder="Enter ingredients or product notes"
                                ><?php echo htmlspecialchars($ingredient_summary); ?></textarea>
                            </div>
                        </div>

                        <div class="col-12">
                            <label for="product_image" class="form-label">Product Image</label>

                            <div class="upload-box">
                                <i class="fa-regular fa-image"></i>
                                <div class="upload-title">Upload product image</div>
                                <div class="helper-text mb-3">Allowed: JPG, JPEG, PNG, WEBP. Max size: 5MB</div>

                                <input
                                    type="file"
                                    class="form-control"
                                    id="product_image"
                                    name="product_image"
                                    accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                                >

                                <div class="preview-box" id="previewBox">
                                    <p class="mt-3 mb-2 fw-bold">Image Preview</p>
                                    <img id="previewImage" src="" alt="Preview">
                                </div>
                            </div>
                        </div>

                        <div class="col-12">
                            <div class="action-row">
                                <button type="submit" class="btn btn-save">
                                    <i class="fa-solid fa-floppy-disk"></i>
                                    Save Product
                                </button>

                                <button type="reset" class="btn btn-reset" id="resetBtn">
                                    <i class="fa-solid fa-rotate-left"></i>
                                    Reset
                                </button>
                            </div>
                        </div>
                    </div>
                </form>
            </div>

            <div class="form-card">
                <div class="section-title">Dataset Import</div>

                <div class="dataset-toggle-wrap">
                    <div class="form-check">
                        <input
                            class="form-check-input"
                            type="checkbox"
                            id="showDatasetImport"
                            <?php echo $hasPendingImport ? 'checked' : ''; ?>
                        >
                        <label class="form-check-label" for="showDatasetImport">
                            Import dataset file
                        </label>
                    </div>
                    <span class="helper-text">Tick this checkbox to upload .csv or .txt dataset for products or ingredients.</span>
                </div>

                <div class="dataset-panel <?php echo $hasPendingImport ? 'show' : ''; ?>" id="datasetPanel">
                    <div class="dataset-box">
                        <form method="POST" enctype="multipart/form-data" id="datasetForm" novalidate>
                            <input type="hidden" name="action" value="preview_dataset_import">

                            <div class="row g-3">
                                <div class="col-md-6">
                                    <div class="field-block">
                                        <label for="dataset_type" class="form-label">Dataset Type</label>
                                        <select class="form-select" id="dataset_type" name="dataset_type">
                                            <option value="">Select dataset type</option>
                                            <option value="ingredient" <?php echo ($pendingImport['dataset_type'] ?? '') === 'ingredient' ? 'selected' : ''; ?>>Ingredients Dataset</option>
                                            <option value="product" <?php echo ($pendingImport['dataset_type'] ?? '') === 'product' ? 'selected' : ''; ?>>Products Dataset</option>
                                        </select>
                                    </div>
                                </div>

                                <div class="col-md-6">
                                    <div class="field-block">
                                        <label for="dataset_file" class="form-label">Dataset File</label>
                                        <input
                                            type="file"
                                            class="form-control"
                                            id="dataset_file"
                                            name="dataset_file"
                                            accept=".csv,.txt,text/plain"
                                        >
                                    </div>
                                </div>

                                <div class="col-12">
                                    <div class="helper-text">
                                        Ingredient dataset must have unique E-code. Existing same records will be skipped. Changed records will ask admin whether to keep old or keep updated.
                                    </div>
                                </div>

                                <div class="col-12">
                                    <div class="action-row">
                                        <button type="submit" class="btn btn-save" id="previewDatasetBtn">
                                            <i class="fa-solid fa-database"></i>
                                            Check Dataset
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <?php if ($hasPendingImport): ?>
            <div class="right-stack">
                <div class="form-card" id="datasetReviewSection">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                        <div class="section-title mb-0">Dataset Review</div>
                        <span class="badge-soft">
                            Type: <?php echo htmlspecialchars(ucfirst($pendingImport['dataset_type'] ?? '')); ?>
                        </span>
                    </div>

                    <div class="summary-grid mb-4">
                        <div class="summary-card">
                            <div class="summary-title">New Rows</div>
                            <div class="summary-count"><?php echo count($pendingImport['to_insert'] ?? []); ?></div>
                        </div>

                        <div class="summary-card">
                            <div class="summary-title">Conflicts</div>
                            <div class="summary-count"><?php echo count($pendingImport['conflicts'] ?? []); ?></div>
                        </div>

                        <div class="summary-card">
                            <div class="summary-title">Skipped</div>
                            <div class="summary-count"><?php echo count($pendingImport['skipped'] ?? []); ?></div>
                        </div>

                        <div class="summary-card">
                            <div class="summary-title">Invalid</div>
                            <div class="summary-count"><?php echo count($pendingImport['invalid'] ?? []); ?></div>
                        </div>
                    </div>

                    <?php if (!empty($pendingImport['invalid'])): ?>
                        <div class="alert alert-warning alert-custom">
                            <strong>Invalid Rows</strong>
                            <ul class="mb-0 mt-2 ps-3">
                                <?php foreach ($pendingImport['invalid'] as $item): ?>
                                    <li><?php echo htmlspecialchars($item); ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>

                    <?php if (!empty($pendingImport['skipped'])): ?>
                        <div class="alert alert-info alert-custom">
                            <strong>Skipped Rows</strong>
                            <ul class="mb-0 mt-2 ps-3">
                                <?php foreach ($pendingImport['skipped'] as $item): ?>
                                    <li><?php echo htmlspecialchars($item); ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>

                    <?php if (!empty($pendingImport['to_insert'])): ?>
                        <div class="alert alert-success alert-custom">
                            <strong>New Rows Ready to Insert:</strong>
                            <?php echo count($pendingImport['to_insert']); ?>
                        </div>
                    <?php endif; ?>

                    <form method="POST" id="applyImportForm">
                        <input type="hidden" name="action" value="apply_dataset_import">

                        <?php if (!empty($pendingImport['conflicts'])): ?>
                            <div class="mb-3">
                                <h5 class="fw-bold text-primary">Conflicting Rows</h5>
                                <p class="helper-text mb-0">Choose whether to keep old data or replace it with updated dataset data.</p>
                            </div>

                            <?php foreach ($pendingImport['conflicts'] as $index => $conflict): ?>
                                <div class="conflict-card">
                                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                                        <div>
                                            <div class="fw-bold"><?php echo htmlspecialchars($conflict['label']); ?></div>
                                            <div class="helper-text">Line <?php echo (int)$conflict['line']; ?></div>
                                        </div>

                                        <div>
                                            <select class="form-select" name="conflict_decision[<?php echo $index; ?>]" style="min-width: 180px;">
                                                <option value="old">Keep Old</option>
                                                <option value="updated">Keep Updated</option>
                                            </select>
                                        </div>
                                    </div>

                                    <div class="table-responsive">
                                        <table class="mini-table">
                                            <tr>
                                                <th>Existing Data</th>
                                                <td><pre class="mb-0"><?php echo htmlspecialchars(json_encode($conflict['existing'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)); ?></pre></td>
                                            </tr>
                                            <tr>
                                                <th>Incoming Data</th>
                                                <td><pre class="mb-0"><?php echo htmlspecialchars(json_encode($conflict['incoming'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)); ?></pre></td>
                                            </tr>
                                        </table>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>

                        <div class="action-row mt-3">
                            <?php if ($hasImportableRows): ?>
                                <button type="submit" class="btn btn-save">
                                    <i class="fa-solid fa-check"></i>
                                    Save Imported Data
                                </button>
                            <?php endif; ?>

                            <a href="add_product.php?clear_import=1" class="btn btn-outline-main">
                                <i class="fa-solid fa-xmark"></i>
                                Cancel Import
                            </a>
                        </div>

                        <?php if (!$hasImportableRows): ?>
                            <div class="empty-import-note mt-3">
                                There is no new data to save. All rows were either skipped or invalid.
                            </div>
                        <?php endif; ?>
                    </form>
                </div>
            </div>
        <?php endif; ?>
    </div>
</main>

<script>
const addProductForm = document.getElementById('addProductForm');
const imageInput = document.getElementById('product_image');
const previewBox = document.getElementById('previewBox');
const previewImage = document.getElementById('previewImage');
const resetBtn = document.getElementById('resetBtn');
const showDatasetImport = document.getElementById('showDatasetImport');
const datasetPanel = document.getElementById('datasetPanel');
const datasetForm = document.getElementById('datasetForm');
const applyImportForm = document.getElementById('applyImportForm');

if (imageInput) {
    imageInput.addEventListener('change', function () {
        const file = this.files && this.files[0];

        if (!file) {
            previewBox.style.display = 'none';
            previewImage.src = '';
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
            previewBox.style.display = 'none';
            previewImage.src = '';
            return;
        }

        const reader = new FileReader();
        reader.onload = function (e) {
            previewImage.src = e.target.result;
            previewBox.style.display = 'block';
        };
        reader.readAsDataURL(file);
    });
}

if (resetBtn) {
    resetBtn.addEventListener('click', function () {
        if (previewBox) {
            previewBox.style.display = 'none';
            previewImage.src = '';
        }
    });
}

if (showDatasetImport && datasetPanel) {
    showDatasetImport.addEventListener('change', function () {
        datasetPanel.classList.toggle('show', this.checked);
    });
}

if (addProductForm) {
    addProductForm.addEventListener('submit', function (e) {
        const productName = document.getElementById('product_name').value.trim();

        if (!productName) {
            e.preventDefault();
            Swal.fire({
                icon: 'warning',
                title: 'Missing Product Name',
                text: 'Please enter the product name.'
            });
            return;
        }

        Swal.fire({
            title: 'Saving Product',
            text: 'Please wait while the product is being saved...',
            allowOutsideClick: false,
            allowEscapeKey: false,
            showConfirmButton: false,
            didOpen: () => {
                Swal.showLoading();
            }
        });
    });
}

if (datasetForm) {
    datasetForm.addEventListener('submit', function (e) {
        const datasetType = document.getElementById('dataset_type').value.trim();
        const datasetFile = document.getElementById('dataset_file').files[0];

        if (!datasetType) {
            e.preventDefault();
            Swal.fire({
                icon: 'warning',
                title: 'Dataset Type Required',
                text: 'Please choose dataset type first.'
            });
            return;
        }

        if (!datasetFile) {
            e.preventDefault();
            Swal.fire({
                icon: 'warning',
                title: 'Dataset File Required',
                text: 'Please choose a .csv or .txt file.'
            });
            return;
        }

        Swal.fire({
            title: 'Checking Dataset',
            text: 'Please wait while the dataset is being checked...',
            allowOutsideClick: false,
            allowEscapeKey: false,
            showConfirmButton: false,
            didOpen: () => {
                Swal.showLoading();
            }
        });
    });
}

if (applyImportForm) {
    applyImportForm.addEventListener('submit', function () {
        Swal.fire({
            title: 'Importing Dataset',
            text: 'Please wait while the dataset is being imported...',
            allowOutsideClick: false,
            allowEscapeKey: false,
            showConfirmButton: false,
            didOpen: () => {
                Swal.showLoading();
            }
        });
    });
}

<?php if ($hasPendingImport): ?>
window.addEventListener('load', function () {
    const reviewSection = document.getElementById('datasetReviewSection');
    if (reviewSection) {
        reviewSection.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
});
<?php endif; ?>

<?php if (isset($_SESSION['product_success_swal'])): ?>
Swal.fire({
    icon: 'success',
    title: 'Success',
    text: '<?php echo addslashes($_SESSION['product_success_swal']); ?>',
    timer: 2200,
    showConfirmButton: false
});
<?php unset($_SESSION['product_success_swal']); endif; ?>
</script>

</body>
</html>