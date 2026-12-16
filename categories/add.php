
<?php
require_once "../config/database.php";
require_once "../includes/functions.php";
require_once "../includes/auth.php";

requireAdmin();

// Generate CSRF token
if (
    empty($_SESSION['csrf_token']) ||
    !is_string($_SESSION['csrf_token'])
) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Escape output
function categoryAddEscape($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// Character length helper
function categoryAddLength($value): int
{
    return function_exists('mb_strlen')
        ? mb_strlen($value, 'UTF-8')
        : strlen($value);
}

// Error logging
function categoryAddLog(string $message): void
{
    $logDirectory = __DIR__ . "/../logs";

    if (!is_dir($logDirectory)) {
        mkdir($logDirectory, 0755, true);
    }

    error_log(
        date('[Y-m-d H:i:s] ') . $message . PHP_EOL,
        3,
        $logDirectory . "/error.log"
    );
}

// Form values
$category_name = '';
$description = '';
$errors = [];

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Get safe string values
    $postedName = $_POST['category_name'] ?? '';
    $postedDescription = $_POST['description'] ?? '';

    $category_name = is_string($postedName)
        ? trim($postedName)
        : '';

    $description = is_string($postedDescription)
        ? trim($postedDescription)
        : '';

    // CSRF validation
    $submittedToken = $_POST['csrf_token'] ?? '';

    if (
        !is_string($submittedToken) ||
        !hash_equals($_SESSION['csrf_token'], $submittedToken)
    ) {
        $errors[] = "Invalid request. Please refresh the page and try again.";
    }

    // Category name validation
    if ($category_name === '') {

        $errors[] = "Category name is required.";

    } elseif (categoryAddLength($category_name) > 100) {

        $errors[] = "Category name must not exceed 100 characters.";

    }

    // Description validation
    if (categoryAddLength($description) > 1000) {
        $errors[] = "Description must not exceed 1000 characters.";
    }

    // Check duplicate category
    if (empty($errors)) {

        try {

            $check = $pdo->prepare("
                SELECT category_id
                FROM categories
                WHERE category_name = :category_name
                LIMIT 1
            ");

            $check->execute([
                ':category_name' => $category_name
            ]);

            if ($check->fetch(PDO::FETCH_ASSOC)) {
                $errors[] = "This category already exists.";
            }

        } catch (PDOException $e) {

            categoryAddLog(
                "Category duplicate check error: " . $e->getMessage()
            );

            $errors[] = "Unable to check the category. Please try again.";
        }
    }

    // Insert category
    if (empty($errors)) {

        try {

            $stmt = $pdo->prepare("
                INSERT INTO categories (
                    category_name,
                    description
                ) VALUES (
                    :category_name,
                    :description
                )
            ");

            $stmt->execute([
                ':category_name' => $category_name,
                ':description' => $description !== ''
                    ? $description
                    : null
            ]);

            // Success message for categories/index.php
            $_SESSION['category_success'] =
                "Category successfully added!";

            // Refresh CSRF token
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

            header("Location: index.php");
            exit;

        } catch (PDOException $e) {

            categoryAddLog(
                "Category insert error: " . $e->getMessage()
            );

            // Duplicate database entry
            if ($e->getCode() === '23000') {

                $errors[] = "This category already exists.";

            } else {

                $errors[] = "Unable to save category. Please try again.";

            }
        }
    }
}

// User information
$userName = $_SESSION['full_name'] ?? 'Administrator';
$userInitial = strtoupper(substr($userName, 0, 1));
?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Add Category | RentaGo</title>

    <!-- RentaGo Main CSS -->
    <link rel="stylesheet" href="../assets/js/style.css">

    <!-- Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link
        href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap"
        rel="stylesheet"
    >

    <!-- Font Awesome -->
    <link
        rel="stylesheet"
        href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css"
    >

    <style>

        :root {
            --bg: #101010;
            --panel: #191919;
            --panel-light: #222;
            --border: #303030;
            --text: #f5f5f5;
            --muted: #999;
            --gold: #d9ad58;
            --gold-light: #edc879;
            --danger: #ff8585;
            --success: #70dba8;
        }

        * {
            box-sizing: border-box;
        }

        html,
        body {
            margin: 0;
            min-height: 100%;
            background: var(--bg);
            color: var(--text);
            font-family: 'Inter', sans-serif;
        }

        .main-content {
            min-height: 100vh;
            margin-left: 250px;
            padding: 35px;
        }

        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 20px;
            flex-wrap: wrap;
            margin-bottom: 30px;
        }

        .breadcrumb {
            margin-bottom: 10px;
            color: var(--muted);
            font-size: 12px;
        }

        .breadcrumb a {
            color: var(--gold);
            text-decoration: none;
        }

        .breadcrumb a:hover {
            color: var(--gold-light);
        }

        .page-title {
            margin: 0 0 8px;
            font-size: 28px;
            font-weight: 800;
        }

        .page-subtitle {
            margin: 0;
            color: var(--muted);
            font-size: 13px;
            line-height: 1.6;
        }

        .back-btn {
            display: inline-flex;
            align-items: center;
            gap: 9px;
            padding: 11px 17px;
            border: 1px solid var(--border);
            border-radius: 9px;
            color: var(--text);
            text-decoration: none;
            font-size: 12px;
            font-weight: 600;
            transition: .2s;
        }

        .back-btn:hover {
            background: var(--panel-light);
            border-color: var(--gold);
            color: var(--gold-light);
        }

        .content-grid {
            display: grid;
            grid-template-columns: minmax(0, 1.6fr) minmax(240px, .8fr);
            gap: 22px;
            align-items: start;
        }

        .form-card,
        .info-card {
            background: var(--panel);
            border: 1px solid var(--border);
            border-radius: 15px;
            padding: 26px;
        }

        .card-heading {
            margin: 0 0 7px;
            font-size: 17px;
            font-weight: 700;
        }

        .card-description {
            margin: 0 0 25px;
            color: var(--muted);
            font-size: 12px;
            line-height: 1.7;
        }

        .form-group {
            margin-bottom: 22px;
        }

        .form-group label {
            display: block;
            margin-bottom: 9px;
            font-size: 12px;
            font-weight: 700;
        }

        .required {
            color: var(--danger);
        }

        .optional {
            color: var(--muted);
            font-weight: 400;
        }

        .form-control {
            display: block;
            width: 100%;
            padding: 13px 14px;
            border: 1px solid var(--border);
            border-radius: 9px;
            outline: none;
            background: #0d0d0d;
            color: var(--text);
            font-family: inherit;
            font-size: 13px;
            transition: .2s;
        }

        .form-control:focus {
            border-color: var(--gold);
            box-shadow: 0 0 0 3px rgba(217,173,88,.10);
        }

        .form-control::placeholder {
            color: #777;
        }

        textarea.form-control {
            min-height: 140px;
            resize: vertical;
            line-height: 1.7;
        }

        .field-hint {
            display: flex;
            justify-content: space-between;
            gap: 10px;
            margin-top: 8px;
            color: var(--muted);
            font-size: 10px;
        }

        .error-box {
            padding: 15px 17px;
            margin-bottom: 22px;
            border: 1px solid rgba(239,100,100,.3);
            border-radius: 9px;
            background: rgba(239,100,100,.10);
            color: #ff9b9b;
            font-size: 12px;
        }

        .error-box strong {
            display: block;
            margin-bottom: 8px;
        }

        .error-box ul {
            margin: 0;
            padding-left: 20px;
            line-height: 1.8;
        }

        .form-actions {
            display: flex;
            justify-content: flex-end;
            gap: 12px;
            padding-top: 19px;
            border-top: 1px solid var(--border);
        }

        .btn {
            display: inline-flex;
            justify-content: center;
            align-items: center;
            gap: 8px;
            padding: 12px 20px;
            border: none;
            border-radius: 9px;
            font-family: inherit;
            font-size: 12px;
            font-weight: 700;
            text-decoration: none;
            cursor: pointer;
            transition: .2s;
        }

        .btn:disabled {
            opacity: .65;
            cursor: not-allowed;
            transform: none;
        }

        .btn-cancel {
            border: 1px solid var(--border);
            background: var(--panel-light);
            color: var(--text);
        }

        .btn-cancel:hover {
            background: #303030;
        }

        .btn-submit {
            background: linear-gradient(135deg, #edc879, #bd8d3d);
            color: #17120a;
        }

        .btn-submit:hover {
            filter: brightness(1.1);
            transform: translateY(-1px);
        }

        .info-icon {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 44px;
            height: 44px;
            margin-bottom: 17px;
            border: 1px solid rgba(217,173,88,.2);
            border-radius: 11px;
            background: rgba(217,173,88,.12);
            color: var(--gold-light);
            font-size: 20px;
        }

        .info-card h3 {
            margin: 0 0 10px;
            font-size: 14px;
        }

        .info-card p {
            margin: 0 0 20px;
            color: var(--muted);
            font-size: 11px;
            line-height: 1.8;
        }

        .example-list {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
        }

        .example-tag {
            padding: 8px 11px;
            border: 1px solid var(--border);
            border-radius: 7px;
            background: var(--panel-light);
            color: #d5d5d5;
            font-size: 10px;
        }

        .tip {
            margin-top: 22px;
            padding-top: 18px;
            border-top: 1px solid var(--border);
            color: var(--muted);
            font-size: 11px;
            line-height: 1.8;
        }

        .tip strong {
            color: var(--gold-light);
        }

        .main-footer {
            display: flex;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 10px;
            margin-top: 30px;
            padding: 20px 0;
            border-top: 1px solid #292929;
            color: #777;
            font-size: 10px;
        }

        @media (max-width: 1000px) {

            .main-content {
                margin-left: 0;
                padding: 25px;
            }

            .content-grid {
                grid-template-columns: 1fr;
            }

        }

        @media (max-width: 600px) {

            .main-content {
                padding: 18px;
            }

            .page-title {
                font-size: 23px;
            }

            .form-card,
            .info-card {
                padding: 20px;
            }

            .form-actions {
                flex-direction: column-reverse;
            }

            .form-actions .btn {
                width: 100%;
            }

            .main-footer {
                flex-direction: column;
            }

        }

    </style>

</head>

<body>

<?php require_once "../includes/sidebar.php"; ?>

<main class="main-content">

    <!-- PAGE HEADER -->
    <div class="page-header">

        <div>

            <div class="breadcrumb">

                <a href="../pages/dashboard.php">Dashboard</a>
                /
                <a href="index.php">Categories</a>
                / Add Category

            </div>

            <h1 class="page-title">Add New Category</h1>

            <p class="page-subtitle">
                Create a vehicle category to organize your rental inventory.
            </p>

        </div>

        <a href="index.php" class="back-btn">
            <i class="fa-solid fa-arrow-left"></i>
            Back to Categories
        </a>

    </div>

    <div class="content-grid">

        <!-- CATEGORY FORM -->
        <section class="form-card">

            <h2 class="card-heading">Category Information</h2>

            <p class="card-description">
                Enter the details below to add a new vehicle category to RentaGo.
            </p>

            <?php if (!empty($errors)): ?>

                <div class="error-box">

                    <strong>
                        <i class="fa-solid fa-circle-exclamation"></i>
                        Please check the following:
                    </strong>

                    <ul>

                        <?php foreach ($errors as $error): ?>

                            <li><?= categoryAddEscape($error) ?></li>

                        <?php endforeach; ?>

                    </ul>

                </div>

            <?php endif; ?>

            <form method="POST" action="add.php" autocomplete="off">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= categoryAddEscape($_SESSION['csrf_token']) ?>"
                >

                <!-- CATEGORY NAME -->
                <div class="form-group">

                    <label for="category_name">
                        Category Name
                        <span class="required">*</span>
                    </label>

                    <input
                        type="text"
                        id="category_name"
                        name="category_name"
                        class="form-control"
                        placeholder="e.g. Sedan, SUV, Van"
                        maxlength="100"
                        value="<?= categoryAddEscape($category_name) ?>"
                        required
                        autofocus
                    >

                    <div class="field-hint">

                        <span>Enter a unique category name.</span>
                        <span>Maximum 100 characters.</span>

                    </div>

                </div>

                <!-- DESCRIPTION -->
                <div class="form-group">

                    <label for="description">
                        Description
                        <span class="optional">(Optional)</span>
                    </label>

                    <textarea
                        id="description"
                        name="description"
                        class="form-control"
                        maxlength="1000"
                        placeholder="Describe the types of vehicles under this category..."
                    ><?= categoryAddEscape($description) ?></textarea>

                    <div class="field-hint">

                        <span>Provide a short description.</span>
                        <span id="characterCount">0 / 1000</span>

                    </div>

                </div>

                <!-- ACTIONS -->
                <div class="form-actions">

                    <a href="index.php" class="btn btn-cancel">

                        <i class="fa-solid fa-xmark"></i>
                        Cancel

                    </a>

                    <button type="submit" class="btn btn-submit">

                        <i class="fa-solid fa-plus"></i>
                        Save Category

                    </button>

                </div>

            </form>

        </section>

        <!-- INFORMATION CARD -->
        <aside class="info-card">

            <div class="info-icon">
                <i class="fa-solid fa-layer-group"></i>
            </div>

            <h3>About Vehicle Categories</h3>

            <p>
                Categories help organize vehicles in your rental inventory.
                Each vehicle can be assigned to a category for easier
                management and filtering.
            </p>

            <h3>Category Examples</h3>

            <div class="example-list">

                <span class="example-tag">Sedan</span>
                <span class="example-tag">SUV</span>
                <span class="example-tag">MPV</span>
                <span class="example-tag">Van</span>
                <span class="example-tag">Pickup</span>
                <span class="example-tag">Luxury</span>

            </div>

            <div class="tip">

                <strong>
                    <i class="fa-solid fa-lightbulb"></i>
                    Admin Tip
                </strong>

                <br>

                Use clear and consistent category names.
                This makes it easier to assign vehicles and
                manage your rental inventory.

            </div>

        </aside>

    </div>

    <!-- FOOTER -->
    <footer class="main-footer">

        <p>
            © <?= date('Y') ?> RentaGo. Vehicle Rental Management System.
        </p>

        <p>
            Designed for convenient vehicle rentals.
        </p>

    </footer>

</main>

<script>

document.addEventListener('DOMContentLoaded', function () {

    // Description character counter
    const description = document.getElementById('description');
    const characterCount = document.getElementById('characterCount');

    function updateCharacterCount() {

        if (!description || !characterCount) {
            return;
        }

        characterCount.textContent =
            description.value.length + ' / 1000';

    }

    if (description) {

        description.addEventListener('input', updateCharacterCount);

        updateCharacterCount();

    }

    // Prevent accidental double submission
    const form = document.querySelector('form');

    const submitButton = form
        ? form.querySelector('button[type="submit"]')
        : null;

    if (form && submitButton) {

        form.addEventListener('submit', function (event) {

            if (!form.checkValidity()) {
                return;
            }

            submitButton.disabled = true;

            submitButton.innerHTML =
                '<i class="fa-solid fa-spinner fa-spin"></i> Saving...';

        });

    }

});

</script>

</body>
</html>
