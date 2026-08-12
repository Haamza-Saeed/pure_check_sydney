<?php
session_start();
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/ollama_ai_helper.php';

$isLoggedIn = isset($_SESSION['user_id']);

if (!$isLoggedIn) {
    header("Location: login.php");
    exit();
}

$search = trim($_GET['search'] ?? '');
$results = [];
$searched = false;
$aiResult = null;
$aiError = null;

/* =========================================================
   HELPERS
========================================================= */

function normalizeGeneratedIngredientName(string $name, string $fallback = 'Unknown Ingredient'): string
{
    $name = trim($name);
    return $name !== '' ? $name : $fallback;
}

function normalizeECode(string $value): string
{
    $value = strtoupper(trim($value));

    if ($value === '') {
        return '';
    }

    // Remove spaces like "E 322" => "E322"
    $value = preg_replace('/\s+/', '', $value);

    // Keep only E followed by digits if possible
    if (preg_match('/^E(\d{3,4})$/', $value, $matches)) {
        return 'E' . $matches[1];
    }

    // If only digits are returned, convert to E###
    if (preg_match('/^(\d{3,4})$/', $value, $matches)) {
        return 'E' . $matches[1];
    }

    return $value;
}

function generateAutoECode(mysqli $conn): string
{
    do {
        $generatedCode = 'E' . str_pad((string) random_int(100, 999), 3, '0', STR_PAD_LEFT);

        $checkStmt = $conn->prepare("
            SELECT id
            FROM ingredients
            WHERE UPPER(TRIM(COALESCE(e_code, ''))) = UPPER(TRIM(?))
            LIMIT 1
        ");

        $exists = false;

        if ($checkStmt) {
            $checkStmt->bind_param('s', $generatedCode);
            $checkStmt->execute();
            $checkResult = $checkStmt->get_result();
            $exists = $checkResult && $checkResult->num_rows > 0;
            $checkStmt->close();
        } else {
            $exists = true;
        }
    } while ($exists);

    return $generatedCode;
}

function findExistingIngredientByNameOrECode(mysqli $conn, string $ingredientName, string $eCode): ?array
{
    $sql = "
        SELECT id, ingredient_name, e_code, halal_status, description
        FROM ingredients
        WHERE LOWER(TRIM(ingredient_name)) = LOWER(TRIM(?))
           OR (TRIM(COALESCE(e_code, '')) <> '' AND LOWER(TRIM(e_code)) = LOWER(TRIM(?)))
        LIMIT 1
    ";

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return null;
    }

    $stmt->bind_param('ss', $ingredientName, $eCode);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result ? $result->fetch_assoc() : null;
    $stmt->close();

    return $row ?: null;
}

function updateExistingIngredientIfNeeded(mysqli $conn, array $existing, string $ingredientName, string $eCode, string $status, string $description): bool
{
    $newName = trim($ingredientName) !== '' ? trim($ingredientName) : ($existing['ingredient_name'] ?? '');
    $newECode = trim($eCode) !== '' ? trim($eCode) : trim((string)($existing['e_code'] ?? ''));
    $newStatus = in_array($status, ['Halal', 'Haram', 'Doubtful'], true)
        ? $status
        : ($existing['halal_status'] ?? 'Doubtful');

    $existingDescription = trim((string)($existing['description'] ?? ''));
    $newDescription = trim($description) !== '' ? trim($description) : $existingDescription;

    $stmt = $conn->prepare("
        UPDATE ingredients
        SET ingredient_name = ?, e_code = ?, halal_status = ?, description = ?
        WHERE id = ?
    ");

    if (!$stmt) {
        return false;
    }

    $stmt->bind_param(
        'ssssi',
        $newName,
        $newECode,
        $newStatus,
        $newDescription,
        $existing['id']
    );

    $ok = $stmt->execute();
    $stmt->close();

    return $ok;
}

if ($search !== '') {
    $searched = true;

    $sql = "
        SELECT id, ingredient_name, e_code, halal_status, description
        FROM ingredients
        WHERE ingredient_name LIKE ?
           OR e_code LIKE ?
        ORDER BY ingredient_name ASC
    ";

    $stmt = $conn->prepare($sql);

    if ($stmt) {
        $searchLike = '%' . $search . '%';
        $stmt->bind_param('ss', $searchLike, $searchLike);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result) {
            while ($row = $result->fetch_assoc()) {
                $results[] = $row;
            }
        }

        $stmt->close();
    }

    if (empty($results)) {
        $aiCall = callAIFallbackForIngredient($search);

        if (!empty($aiCall['ok'])) {
            $aiResult = $aiCall['data'];

            $ingredientName = normalizeGeneratedIngredientName(trim($aiResult['ingredient_name'] ?? $search), $search);
            $eCode = normalizeECode(trim($aiResult['e_code'] ?? ''));
            $status = trim($aiResult['status'] ?? 'Doubtful');
            $confidence = trim($aiResult['confidence'] ?? 'medium');
            $reason = trim($aiResult['reason'] ?? 'No reason returned.');
            $suggestedAction = trim($aiResult['suggested_action'] ?? 'Verify manually.');
            $rawResponse = $aiCall['raw'] ?? '';

            if ($eCode === '') {
                $eCode = generateAutoECode($conn);
            }

            if (!in_array($status, ['Halal', 'Haram', 'Doubtful'], true)) {
                $status = 'Doubtful';
            }

            if (!in_array($confidence, ['low', 'medium', 'high'], true)) {
                $confidence = 'medium';
            }

            $descriptionToSave = $reason;
            if ($suggestedAction !== '') {
                $descriptionToSave .= "\n\nSuggested action: " . $suggestedAction;
            }

            // Save AI review log
            $reviewStmt = $conn->prepare("
                INSERT INTO ai_ingredient_reviews
                (query_text, suggested_status, confidence_level, reason_text, suggested_action, raw_response, reviewed_status)
                VALUES (?, ?, ?, ?, ?, ?, 'pending')
            ");

            if ($reviewStmt) {
                $reviewStmt->bind_param(
                    'ssssss',
                    $search,
                    $status,
                    $confidence,
                    $reason,
                    $suggestedAction,
                    $rawResponse
                );
                $reviewStmt->execute();
                $reviewStmt->close();
            }

            // Check if already exists
            $existingIngredient = findExistingIngredientByNameOrECode($conn, $ingredientName, $eCode);

            if ($existingIngredient) {
                // Update existing ingredient if needed, especially when old e_code is empty
                updateExistingIngredientIfNeeded(
                    $conn,
                    $existingIngredient,
                    $ingredientName,
                    $eCode,
                    $status,
                    $descriptionToSave
                );
            } else {
                // Insert brand new ingredient
                $insertIngredientStmt = $conn->prepare("
                    INSERT INTO ingredients (ingredient_name, e_code, halal_status, description)
                    VALUES (?, ?, ?, ?)
                ");

                if ($insertIngredientStmt) {
                    $insertIngredientStmt->bind_param(
                        'ssss',
                        $ingredientName,
                        $eCode,
                        $status,
                        $descriptionToSave
                    );
                    $insertIngredientStmt->execute();
                    $insertIngredientStmt->close();
                }
            }

            // Re-fetch so the page shows the latest DB result
            $stmt = $conn->prepare("
                SELECT id, ingredient_name, e_code, halal_status, description
                FROM ingredients
                WHERE LOWER(TRIM(ingredient_name)) = LOWER(TRIM(?))
                   OR (TRIM(COALESCE(e_code, '')) <> '' AND LOWER(TRIM(e_code)) = LOWER(TRIM(?)))
                ORDER BY id DESC
            ");

            if ($stmt) {
                $stmt->bind_param('ss', $ingredientName, $eCode);
                $stmt->execute();
                $result = $stmt->get_result();

                if ($result) {
                    while ($row = $result->fetch_assoc()) {
                        $results[] = $row;
                    }
                }

                $stmt->close();
            }
        } else {
            $aiError = $aiCall['error'] ?? 'Unknown AI error.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Search Ingredient - Pure Check Sydney</title>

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
            --info-bg: #eef4ff;
            --info-text: #355c8a;
        }

        * { box-sizing: border-box; }

        body {
            margin: 0;
            color: var(--text-main);
            font-family: Arial, sans-serif;
            background:
                radial-gradient(circle at top right, rgba(25, 135, 84, 0.10), transparent 20%),
                linear-gradient(180deg, var(--bg-1) 0%, var(--bg-2) 100%);
        }

        .search-hero {
            padding: 50px 0 20px;
        }

        .search-hero h1 {
            font-size: 42px;
            font-weight: 800;
            color: var(--primary-dark);
            margin-bottom: 10px;
        }

        .search-hero p {
            font-size: 17px;
            color: var(--text-soft);
            margin-bottom: 0;
        }

        .search-card {
            background: rgba(255,255,255,0.90);
            border: 1px solid var(--card-border);
            border-radius: 24px;
            box-shadow: var(--shadow);
            padding: 24px;
            margin-bottom: 28px;
        }

        .search-label {
            font-weight: 800;
            color: #365043;
            margin-bottom: 10px;
            display: block;
        }

        .search-input-group {
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
        }

        .search-input {
            flex: 1;
            min-width: 260px;
            border-radius: 16px;
            padding: 14px 16px;
            border: 1px solid #d8e7dc;
            box-shadow: none;
            font-size: 16px;
        }

        .search-input:focus {
            outline: none;
            border-color: #8ec5a3;
            box-shadow: 0 0 0 0.2rem rgba(25, 135, 84, 0.10);
        }

        .btn-search {
            border: none;
            border-radius: 16px;
            padding: 14px 22px;
            font-weight: 800;
            color: #fff;
            background: linear-gradient(135deg, var(--primary), var(--primary-dark));
            box-shadow: 0 12px 24px rgba(25, 135, 84, 0.18);
        }

        .btn-clear {
            border: 1px solid #cfe4d6;
            border-radius: 16px;
            padding: 14px 22px;
            font-weight: 800;
            color: var(--primary-dark);
            background: #fff;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }

        .helper-box {
            margin-top: 14px;
            color: var(--text-soft);
            font-size: 14px;
        }

        .results-header {
            margin-bottom: 18px;
        }

        .results-header h3 {
            font-size: 28px;
            font-weight: 800;
            color: #173825;
            margin-bottom: 6px;
        }

        .results-header p {
            margin-bottom: 0;
            color: var(--text-soft);
        }

        .result-card {
            background: rgba(255,255,255,0.92);
            border: 1px solid var(--card-border);
            border-radius: 22px;
            box-shadow: var(--shadow);
            padding: 22px;
            height: 100%;
        }

        .ingredient-title {
            font-size: 24px;
            font-weight: 800;
            color: #173825;
            margin-bottom: 8px;
        }

        .meta-row {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-bottom: 14px;
        }

        .meta-pill {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 8px 14px;
            border-radius: 999px;
            font-size: 13px;
            font-weight: 800;
            background: #f2f7f4;
            color: #436154;
        }

        .status-badge {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 9px 14px;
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

        .desc-box {
            color: #526273;
            font-size: 15px;
            line-height: 1.7;
            background: #fafdfb;
            border: 1px solid #edf4ef;
            border-radius: 16px;
            padding: 14px;
            min-height: 120px;
        }

        .empty-state {
            background: rgba(255,255,255,0.90);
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
            .search-hero h1 {
                font-size: 34px;
            }

            .search-input-group {
                flex-direction: column;
            }

            .btn-search,
            .btn-clear {
                width: 100%;
            }
        }
    </style>
</head>
<body>

<?php include "user_top_navbar.php"; ?>

<div class="container search-hero">
    <h1>Search Ingredient or E-Code</h1>
    <p>Search ingredients and E-codes to check their halal status and details.</p>
</div>

<div class="container">
    <div class="search-card">
        <form method="GET" action="" id="ingredientSearchForm">
            <label for="search" class="search-label">Enter ingredient name or E-code</label>

            <div class="search-input-group">
                <input
                    type="text"
                    id="search"
                    name="search"
                    class="search-input"
                    value="<?php echo htmlspecialchars($search); ?>"
                    placeholder="Example: Gelatin, E471, Carmine"
                >

                <button type="submit" class="btn btn-search">
                    <i class="fa-solid fa-magnifying-glass me-1"></i>
                    Search
                </button>

                <a href="search_ingredient.php"
                   class="btn-clear redirect-link"
                   data-title="Clearing Search"
                   data-text="Refreshing search page...">
                    <i class="fa-solid fa-rotate-left me-1"></i>
                    Clear
                </a>
            </div>

            <div class="helper-box">
                You can search by full name, partial ingredient name, or E-code.
            </div>
        </form>
    </div>

    <?php if ($searched): ?>
        <div class="results-header">
            <h3>Search Results</h3>
            <p>
                <?php echo count($results); ?> result(s) found for
                <strong><?php echo htmlspecialchars($search); ?></strong>
            </p>
        </div>

        <?php if (!empty($results)): ?>
            <div class="row g-4 mb-4">
                <?php foreach ($results as $item): ?>
                    <?php
                        $status = $item['halal_status'] ?? 'Doubtful';
                        $statusClass = 'status-doubtful';
                        $statusIcon = 'fa-solid fa-circle-question';
                        $resultText = 'Needs verification';

                        if ($status === 'Halal') {
                            $statusClass = 'status-halal';
                            $statusIcon = 'fa-solid fa-leaf';
                            $resultText = 'Safe for halal consumption';
                        } elseif ($status === 'Haram') {
                            $statusClass = 'status-haram';
                            $statusIcon = 'fa-solid fa-ban';
                            $resultText = 'Not halal';
                        }

                        $description = trim($item['description'] ?? '');
                        if ($description === '') {
                            $description = 'No description available for this ingredient.';
                        }
                    ?>
                    <div class="col-lg-6">
                        <div class="result-card">
                            <div class="ingredient-title">
                                <?php echo htmlspecialchars($item['ingredient_name']); ?>
                            </div>

                            <div class="meta-row">
                                <?php if (!empty($item['e_code'])): ?>
                                    <span class="meta-pill">
                                        <i class="fa-solid fa-barcode"></i>
                                        <?php echo htmlspecialchars($item['e_code']); ?>
                                    </span>
                                <?php endif; ?>

                                <span class="meta-pill">
                                    <i class="fa-solid fa-database"></i>
                                    Database Result
                                </span>
                            </div>

                            <div class="status-badge <?php echo $statusClass; ?>">
                                <i class="<?php echo $statusIcon; ?>"></i>
                                <?php echo htmlspecialchars($status); ?>
                            </div>

                            <div class="desc-box">
                                <p><strong>Result:</strong> <?php echo htmlspecialchars($resultText); ?></p>
                                <p class="mb-0"><?php echo nl2br(htmlspecialchars($description)); ?></p>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

        <?php elseif ($aiError): ?>
            <div class="empty-state mb-4">
                <i class="fa-solid fa-triangle-exclamation"></i>
                <h4 class="mb-2">AI fallback failed</h4>
                <p class="mb-0"><?php echo htmlspecialchars($aiError); ?></p>
            </div>

        <?php else: ?>
            <div class="empty-state mb-4">
                <i class="fa-solid fa-magnifying-glass"></i>
                <h4 class="mb-2">No results found</h4>
                <p class="mb-0">Try another ingredient name or E-code.</p>
            </div>
        <?php endif; ?>

    <?php else: ?>
        <div class="empty-state mb-4">
            <i class="fa-solid fa-flask"></i>
            <h4 class="mb-2">Start your search</h4>
            <p class="mb-0">Search for an ingredient or E-code to see its halal status and details.</p>
        </div>
    <?php endif; ?>
</div>

<?php include "user_bottom_navbar.php"; ?>

<script>
const ingredientSearchForm = document.getElementById('ingredientSearchForm');
const searchInput = document.getElementById('search');

if (ingredientSearchForm) {
    ingredientSearchForm.addEventListener('submit', function (e) {
        const searchValue = searchInput.value.trim();

        if (!searchValue) {
            e.preventDefault();
            Swal.fire({
                icon: 'warning',
                title: 'Missing Search',
                text: 'Please enter an ingredient name or E-code.'
            });
            return;
        }

        Swal.fire({
            title: 'Searching',
            text: 'Please wait while we search the ingredient database...',
            allowOutsideClick: false,
            allowEscapeKey: false,
            showConfirmButton: false,
            didOpen: () => {
                Swal.showLoading();
            }
        });
    });
}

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