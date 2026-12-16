
<?php

require_once "../config/database.php";
require_once "../includes/functions.php";
require_once "../includes/auth.php";

requireAdmin();

// Generate CSRF token
if (
    empty($_SESSION["csrf_token"]) ||
    !is_string($_SESSION["csrf_token"])
) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

// Escape output
function categoryEditEscape($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

// Character length helper
function categoryEditLength($value): int
{
    return function_exists("mb_strlen")
        ? mb_strlen($value, "UTF-8")
        : strlen($value);
}

// Error logging
function categoryEditLog(string $message): void
{
    $logDirectory = __DIR__ . "/../logs";

    if (!is_dir($logDirectory)) {
        mkdir($logDirectory, 0755, true);
    }

    error_log(
        date("[Y-m-d H:i:s] ") . $message . PHP_EOL,
        3,
        $logDirectory . "/error.log"
    );
}

// Validate category ID
$categoryId = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);

if (!$categoryId || $categoryId < 1) {

    $_SESSION["category_flash"] = [
        "type" => "error",
        "message" => "Invalid category ID."
    ];

    redirect("index.php");
}

$errors = [];
$category = null;

// Load category information
try {

    $stmt = $pdo->prepare("
        SELECT category_id, category_name, description
        FROM categories
        WHERE category_id = :category_id
        LIMIT 1
    ");

    $stmt->execute([
        ":category_id" => $categoryId
    ]);

    $category = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$category) {

        $_SESSION["category_flash"] = [
            "type" => "error",
            "message" => "Category not found."
        ];

        redirect("index.php");
    }

} catch (PDOException $e) {

    categoryEditLog(
        "Category load error: " . $e->getMessage()
    );

    $_SESSION["category_flash"] = [
        "type" => "error",
        "message" => "Unable to load category information."
    ];

    redirect("index.php");
}

// Default form values
$categoryName = $category["category_name"];
$description = $category["description"] ?? "";

// Handle form submission
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // Get safe string values
    $postedName = $_POST["category_name"] ?? "";
    $postedDescription = $_POST["description"] ?? "";

    $categoryName = is_string($postedName)
        ? trim($postedName)
        : "";

    $description = is_string($postedDescription)
        ? trim($postedDescription)
        : "";

    $csrfToken = $_POST["csrf_token"] ?? "";

    // CSRF validation
    if (
        !is_string($csrfToken) ||
        !hash_equals($_SESSION["csrf_token"], $csrfToken)
    ) {
        $errors[] = "Invalid request. Please refresh the page and try again.";
    }

    // Category name validation
    if ($categoryName === "") {

        $errors[] = "Category name is required.";

    } elseif (categoryEditLength($categoryName) > 100) {

        $errors[] = "Category name must not exceed 100 characters.";

    }

    // Description validation
    if (categoryEditLength($description) > 1000) {
        $errors[] = "Description must not exceed 1000 characters.";
    }

    // Check duplicate category name
    if (empty($errors)) {

        try {

            $check = $pdo->prepare("
                SELECT category_id
                FROM categories
                WHERE LOWER(category_name) = LOWER(:category_name)
                AND category_id != :category_id
                LIMIT 1
            ");

            $check->execute([
                ":category_name" => $categoryName,
                ":category_id" => $categoryId
            ]);

            if ($check->fetch(PDO::FETCH_ASSOC)) {
                $errors[] = "Another category already uses this name.";
            }

        } catch (PDOException $e) {

            categoryEditLog(
                "Category duplicate check error: " . $e->getMessage()
            );

            $errors[] = "Unable to validate category name. Please try again.";
        }
    }

    // Update category
    if (empty($errors)) {

        try {

            $update = $pdo->prepare("
                UPDATE categories
                SET
                    category_name = :category_name,
                    description = :description
                WHERE category_id = :category_id
            ");

            $update->execute([
                ":category_name" => $categoryName,
                ":description" => $description !== ""
                    ? $description
                    : null,
                ":category_id" => $categoryId
            ]);

            // Success message for categories/index.php
            $_SESSION["category_flash"] = [
                "type" => "success",
                "message" => "Category successfully updated!"
            ];

            // Refresh CSRF token
            $_SESSION["csrf_token"] = bin2hex(random_bytes(32));

            redirect("index.php");

        } catch (PDOException $e) {

            categoryEditLog(
                "Category update error: " . $e->getMessage()
            );

            if ($e->getCode() === "23000") {

                $errors[] = "This category name already exists.";

            } else {

                $errors[] = "Unable to update category. Please try again.";

            }
        }
    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Edit Category | RentaGo</title>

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
            font-family: "Inter", sans-serif;
        }

        .app-layout {
            min-height: 100vh;
            background: var(--bg);
        }

        .main-content {
            min-height: 100vh;
            margin-left: 250px;
            padding: 35px;
            background: var(--bg);
        }

        .category-edit-page {
            max-width: 1150px;
            margin: 0 auto;
        }

        .edit-breadcrumb {
            margin-bottom: 18px;
            color: var(--muted);
            font-size: 11px;
        }

        .edit-breadcrumb a {
            color: var(--gold);
            text-decoration: none;
        }

        .edit-breadcrumb a:hover {
            color: var(--gold-light);
        }

        .edit-hero {
            position: relative;
            display: flex;
            align-items: flex-end;
            min-height: 230px;
            padding: 35px;
            margin-bottom: 28px;
            overflow: hidden;
            border: 1px solid #34302a;
            border-radius: 17px;
            background:
                linear-gradient(
                    90deg,
                    rgba(10,10,10,.96),
                    rgba(10,10,10,.65),
                    rgba(10,10,10,.2)
                ),
                url("https://images.unsplash.com/photo-1489824904134-891ab64532f1?w=1600&auto=format&fit=crop&q=85")
                center 55% / cover no-repeat;
        }

        .edit-hero-content {
            position: relative;
            z-index: 1;
            max-width: 580px;
        }

        .hero-label {
            display: inline-block;
            padding: 7px 12px;
            margin-bottom: 13px;
            border: 1px solid rgba(217,173,88,.4);
            border-radius: 30px;
            background: rgba(217,173,88,.12);
            color: #e5bd70;
            font-size: 10px;
            font-weight: 800;
            letter-spacing: 1.5px;
        }

        .edit-hero h1 {
            margin: 0 0 9px;
            color: #fff;
            font-size: clamp(27px, 4vw, 38px);
            font-weight: 800;
            letter-spacing: -1px;
        }

        .edit-hero p {
            margin: 0;
            color: #c3c3c3;
            font-size: 13px;
            line-height: 1.7;
        }

        .edit-layout {
            display: grid;
            grid-template-columns: minmax(0, 1.6fr) minmax(240px, .8fr);
            gap: 22px;
            align-items: start;
        }

        .edit-card,
        .edit-info-card {
            padding: 27px;
            border: 1px solid var(--border);
            border-radius: 15px;
            background: var(--panel);
        }

        .edit-card-header {
            padding-bottom: 20px;
            margin-bottom: 23px;
            border-bottom: 1px solid var(--border);
        }

        .edit-card-header h2 {
            margin: 0 0 7px;
            color: var(--text);
            font-size: 19px;
        }

        .edit-card-header p {
            margin: 0;
            color: #929292;
            font-size: 12px;
            line-height: 1.6;
        }

        .category-form-group {
            margin-bottom: 22px;
        }

        .category-form-group label {
            display: block;
            margin-bottom: 9px;
            color: #e5e5e5;
            font-size: 12px;
            font-weight: 700;
        }

        .required-mark {
            color: var(--danger);
        }

        .category-form-group input,
        .category-form-group textarea {
            display: block;
            width: 100%;
            padding: 13px 15px;
            border: 1px solid #383838;
            border-radius: 9px;
            outline: none;
            background: #111;
            color: var(--text);
            font-family: inherit;
            font-size: 13px;
            transition: .2s;
        }

        .category-form-group input:focus,
        .category-form-group textarea:focus {
            border-color: var(--gold);
            box-shadow: 0 0 0 3px rgba(217,173,88,.10);
        }

        .category-form-group textarea {
            min-height: 145px;
            resize: vertical;
            line-height: 1.7;
        }

        .category-form-group input::placeholder,
        .category-form-group textarea::placeholder {
            color: #737373;
        }

        .field-hint {
            display: flex;
            justify-content: space-between;
            gap: 10px;
            margin: 7px 0 0;
            color: #777;
            font-size: 10px;
        }

        .category-errors {
            padding: 15px 17px;
            margin-bottom: 22px;
            border: 1px solid rgba(239,100,100,.3);
            border-radius: 9px;
            background: rgba(239,100,100,.10);
            color: #ffaaaa;
            font-size: 12px;
        }

        .category-errors ul {
            padding-left: 20px;
            margin: 8px 0 0;
            line-height: 1.8;
        }

        .category-form-buttons {
            display: flex;
            justify-content: flex-end;
            gap: 11px;
            padding-top: 20px;
            margin-top: 10px;
            border-top: 1px solid var(--border);
        }

        .category-btn {
            display: inline-flex;
            justify-content: center;
            align-items: center;
            gap: 8px;
            min-height: 43px;
            padding: 11px 19px;
            border: 1px solid transparent;
            border-radius: 8px;
            font-family: inherit;
            font-size: 12px;
            font-weight: 800;
            text-decoration: none;
            cursor: pointer;
            transition: .2s;
        }

        .category-btn:disabled {
            opacity: .65;
            cursor: not-allowed;
        }

        .category-btn-primary {
            background: linear-gradient(135deg, #edc879, #bd8d3d);
            color: #17130b;
        }

        .category-btn-primary:hover {
            filter: brightness(1.1);
            transform: translateY(-1px);
        }

        .category-btn-secondary {
            border-color: #3a3a3a;
            background: #252525;
            color: #d0d0d0;
        }

        .category-btn-secondary:hover {
            background: #303030;
            color: white;
        }

        .edit-info-card {
            padding: 23px;
        }

        .info-icon {
            display: grid;
            place-items: center;
            width: 43px;
            height: 43px;
            margin-bottom: 17px;
            border: 1px solid rgba(217,173,88,.25);
            border-radius: 11px;
            background: rgba(217,173,88,.12);
            color: var(--gold-light);
            font-size: 20px;
        }

        .edit-info-card h3 {
            margin: 0 0 10px;
            color: var(--text);
            font-size: 15px;
        }

        .edit-info-card > p {
            margin-bottom: 20px;
            color: #929292;
            font-size: 11px;
            line-height: 1.8;
        }

        .info-list {
            display: flex;
            flex-direction: column;
            gap: 15px;
        }

        .info-item {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            color: #c5c5c5;
            font-size: 11px;
            line-height: 1.6;
        }

        .info-check {
            color: var(--gold);
            font-weight: 800;
        }

        .category-id-box {
            padding: 15px;
            margin-top: 22px;
            border: 1px solid var(--border);
            border-radius: 9px;
            background: #111;
        }

        .category-id-box small {
            display: block;
            margin-bottom: 6px;
            color: #858585;
            font-size: 10px;
        }

        .category-id-box strong {
            color: #e3bb70;
            font-size: 17px;
        }

        .main-footer {
            padding: 20px 0;
            margin-top: 35px;
            border-top: 1px solid var(--border);
            color: #777;
            font-size: 11px;
            text-align: center;
        }

        .main-footer p {
            margin: 5px 0;
        }

        @media (max-width: 1000px) {
            .main-content {
                margin-left: 0;
                padding: 25px;
            }

            .edit-layout {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 600px) {
            .main-content {
                padding: 18px 13px;
            }

            .edit-hero {
                min-height: 200px;
                padding: 23px;
            }

            .edit-card,
            .edit-info-card {
                padding: 20px;
            }

            .category-form-buttons {
                flex-direction: column-reverse;
            }

            .category-btn {
                width: 100%;
            }

            .main-footer {
                font-size: 10px;
            }
        }

    </style>

</head>

<body>

<div class="app-layout">

    <?php require_once "../includes/sidebar.php"; ?>

    <div class="sidebar-overlay" id="sidebarOverlay"></div>

    <main class="main-content">

        <div class="category-edit-page">

            <!-- BREADCRUMB -->
            <div class="edit-breadcrumb">

                <a href="../pages/dashboard.php">Dashboard</a>
                /
                <a href="index.php">Categories</a>
                / Edit Category

            </div>

            <!-- HERO -->
            <section class="edit-hero">

                <div class="edit-hero-content">

                    <span class="hero-label">
                        CATEGORY MANAGEMENT
                    </span>

                    <h1>Edit Vehicle Category</h1>

                    <p>
                        Update your vehicle classification details and keep
                        your RentaGo inventory organized.
                    </p>

                </div>

            </section>

            <div class="edit-layout">

                <!-- EDIT FORM -->
                <section class="edit-card">

                    <div class="edit-card-header">

                        <h2>Category Information</h2>

                        <p>
                            Modify the category name and description below.
                        </p>

                    </div>

                    <?php if (!empty($errors)): ?>

                        <div class="category-errors">

                            <strong>
                                <i class="fa-solid fa-circle-exclamation"></i>
                                Please check the following:
                            </strong>

                            <ul>

                                <?php foreach ($errors as $error): ?>

                                    <li>
                                        <?= categoryEditEscape($error) ?>
                                    </li>

                                <?php endforeach; ?>

                            </ul>

                        </div>

                    <?php endif; ?>

                    <form
                        method="POST"
                        action="edit.php?id=<?= (int)$categoryId ?>"
                        id="editCategoryForm"
                    >

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= categoryEditEscape($_SESSION["csrf_token"]) ?>"
                        >

                        <!-- CATEGORY NAME -->
                        <div class="category-form-group">

                            <label for="category_name">
                                Category Name
                                <span class="required-mark">*</span>
                            </label>

                            <input
                                type="text"
                                id="category_name"
                                name="category_name"
                                maxlength="100"
                                value="<?= categoryEditEscape($categoryName) ?>"
                                placeholder="Example: Sedan, SUV, Van"
                                required
                                autofocus
                            >

                            <p class="field-hint">
                                <span>Enter a unique category name.</span>
                                <span>Maximum 100 characters.</span>
                            </p>

                        </div>

                        <!-- DESCRIPTION -->
                        <div class="category-form-group">

                            <label for="description">
                                Description
                                <span style="color:#888;font-weight:400;">
                                    (Optional)
                                </span>
                            </label>

                            <textarea
                                id="description"
                                name="description"
                                maxlength="1000"
                                placeholder="Enter a short description of this vehicle category..."
                            ><?= categoryEditEscape($description) ?></textarea>

                            <p class="field-hint">
                                <span>Briefly explain the vehicle category.</span>
                                <span id="characterCount">0 / 1000</span>
                            </p>

                        </div>

                        <!-- BUTTONS -->
                        <div class="category-form-buttons">

                            <a
                                href="index.php"
                                class="category-btn category-btn-secondary"
                            >
                                <i class="fa-solid fa-arrow-left"></i>
                                Cancel
                            </a>

                            <button
                                type="submit"
                                class="category-btn category-btn-primary"
                                id="saveCategoryButton"
                            >
                                <i class="fa-solid fa-floppy-disk"></i>
                                Save Changes
                            </button>

                        </div>

                    </form>

                </section>

                <!-- INFORMATION CARD -->
                <aside class="edit-info-card">

                    <div class="info-icon">
                        <i class="fa-solid fa-layer-group"></i>
                    </div>

                    <h3>Category Guidelines</h3>

                    <p>
                        Keep category information clear and consistent
                        to make vehicle management easier.
                    </p>

                    <div class="info-list">

                        <div class="info-item">
                            <span class="info-check">✓</span>
                            <span>
                                Use a short and recognizable category name.
                            </span>
                        </div>

                        <div class="info-item">
                            <span class="info-check">✓</span>
                            <span>
                                Avoid creating duplicate category names.
                            </span>
                        </div>

                        <div class="info-item">
                            <span class="info-check">✓</span>
                            <span>
                                Write a description that explains the vehicle type.
                            </span>
                        </div>

                        <div class="info-item">
                            <span class="info-check">✓</span>
                            <span>
                                Review your changes before saving.
                            </span>
                        </div>

                    </div>

                    <div class="category-id-box">

                        <small>EDITING CATEGORY ID</small>

                        <strong>
                            #<?= (int)$categoryId ?>
                        </strong>

                    </div>

                </aside>

            </div>

        </div>

        <!-- FOOTER -->
        <footer class="main-footer">

            <p>
                © <?= date("Y") ?> RentaGo. Vehicle Rental Management System.
            </p>

            <p>
                Designed for convenient vehicle rentals.
            </p>

        </footer>

    </main>

</div>

<script>

document.addEventListener("DOMContentLoaded", function () {

    // Description character counter
    const description = document.getElementById("description");
    const characterCount = document.getElementById("characterCount");

    function updateCharacterCount() {

        if (!description || !characterCount) {
            return;
        }

        characterCount.textContent =
            description.value.length + " / 1000";

    }

    if (description) {
        description.addEventListener("input", updateCharacterCount);
        updateCharacterCount();
    }

    // Prevent accidental double submission
    const form = document.getElementById("editCategoryForm");
    const submitButton = document.getElementById("saveCategoryButton");

    if (form && submitButton) {

        form.addEventListener("submit", function () {

            if (!form.checkValidity()) {
                return;
            }

            submitButton.disabled = true;

            submitButton.innerHTML =
                '<i class="fa-solid fa-spinner fa-spin"></i> Saving Changes...';

        });

    }

    // Mobile sidebar
    const menuToggle = document.getElementById("menuToggle");
    const sidebar = document.getElementById("sidebar");
    const overlay = document.getElementById("sidebarOverlay");

    if (menuToggle && sidebar && overlay) {

        menuToggle.addEventListener("click", function () {
            sidebar.classList.toggle("show");
            overlay.classList.toggle("show");
        });

        overlay.addEventListener("click", function () {
            sidebar.classList.remove("show");
            overlay.classList.remove("show");
        });

    }

});

</script>

</body>
</html>
