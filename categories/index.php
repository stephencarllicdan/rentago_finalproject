
<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

requireAdmin();

/* =========================================
   RENTAGO - CATEGORY MANAGEMENT
========================================= */

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function categoryEscape($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

$search = '';

if (isset($_GET['search']) && is_string($_GET['search'])) {
    $search = trim($_GET['search']);
    $search = function_exists('mb_substr')
        ? mb_substr($search, 0, 100, 'UTF-8')
        : substr($search, 0, 100);
}

$categories = [];
$totalCategories = 0;
$totalVehicles = 0;
$uncategorizedVehicles = 0;
$pageError = '';

/* =========================================
   DATABASE
========================================= */

try {
    $sql = "
        SELECT
            c.category_id,
            c.category_code,
            c.category_name,
            c.description,
            c.created_at,
            (
                SELECT COUNT(*)
                FROM vehicles v
                WHERE v.category_id = c.category_id
            ) AS total_vehicles
        FROM categories c
    ";

    $params = [];

    if ($search !== '') {
        $sql .= "
            WHERE c.category_code LIKE ?
            OR c.category_name LIKE ?
            OR c.description LIKE ?
        ";

        $keyword = '%' . $search . '%';
        $params = [$keyword, $keyword, $keyword];
    }

    $sql .= " ORDER BY c.category_name ASC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $categories = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $totalCategories = (int)$pdo
        ->query("SELECT COUNT(*) FROM categories")
        ->fetchColumn();

    $totalVehicles = (int)$pdo
        ->query("SELECT COUNT(*) FROM vehicles")
        ->fetchColumn();

    $uncategorizedVehicles = (int)$pdo->query("
        SELECT COUNT(*)
        FROM vehicles v
        LEFT JOIN categories c
            ON c.category_id = v.category_id
        WHERE c.category_id IS NULL
    ")->fetchColumn();

} catch (Throwable $e) {

    $logDirectory = __DIR__ . '/../logs';

    if (!is_dir($logDirectory)) {
        @mkdir($logDirectory, 0755, true);
    }

    error_log(
        '[' . date('Y-m-d H:i:s') . '] Categories index error: ' .
        $e->getMessage() . PHP_EOL,
        3,
        $logDirectory . '/error.log'
    );

    $pageError = 'Unable to load categories. Please check your database connection.';
}

/* =========================================
   FLASH MESSAGES
========================================= */

$flash = $_SESSION['category_flash'] ?? null;
unset($_SESSION['category_flash']);

if (!is_array($flash) && isset($_SESSION['category_success'])) {
    $flash = [
        'type' => 'success',
        'message' => $_SESSION['category_success']
    ];

    unset($_SESSION['category_success']);
}

if (!is_array($flash)) {
    $flash = null;
}

/* =========================================
   ADMIN INFORMATION
========================================= */

$userName = $_SESSION['full_name'] ?? 'Administrator';

$userInitial = function_exists('mb_substr')
    ? mb_substr(trim((string)$userName), 0, 1, 'UTF-8')
    : substr(trim((string)$userName), 0, 1);

$userInitial = $userInitial !== ''
    ? strtoupper($userInitial)
    : 'A';

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Categories | RentaGo</title>

    <link rel="stylesheet" href="../assets/style.css">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

    <style>
        :root {
            --page: #0b0b0b;
            --surface: #141414;
            --surface-2: #1b1b1b;
            --surface-3: #222222;
            --gold: #d7ad5b;
            --gold-light: #f2d596;
            --gold-soft: rgba(215,173,91,.12);
            --text: #f4f4f4;
            --muted: #999999;
            --line: #303030;
            --green: #54d6a0;
            --red: #ff7777;
            --shadow: 0 15px 35px rgba(0,0,0,.25);
        }

        * {
            box-sizing: border-box;
        }

        html, body {
            margin: 0;
            min-height: 100%;
            background: var(--page) !important;
            color: var(--text);
            font-family: 'DM Sans', sans-serif;
        }

        body {
            background-image:
                radial-gradient(
                    ellipse at 85% 0%,
                    rgba(215,173,91,.055),
                    transparent 35%
                );
        }

        .app-layout {
            min-height: 100vh;
            background: transparent;
        }

        .main-content {
            min-width: 0;
            min-height: 100vh;
            padding: 0 30px 28px;
            background: transparent !important;
        }

        /* TOPBAR */

        .topbar {
            min-height: 85px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 18px;
            margin-bottom: 26px;
            border-bottom: 1px solid var(--line);
        }

        .topbar-left,
        .topbar-right,
        .topbar-user {
            display: flex;
            align-items: center;
        }

        .topbar-left {
            gap: 14px;
        }

        .topbar-right {
            gap: 22px;
        }

        .topbar-user {
            gap: 10px;
        }

        .breadcrumb {
            margin: 0 0 6px;
            color: var(--muted);
            font-size: 11px;
        }

        .topbar h1 {
            margin: 0;
            color: #fff;
            font-family: 'Manrope', sans-serif;
            font-size: 24px;
            font-weight: 800;
        }

        .system-status {
            display: flex;
            align-items: center;
            gap: 8px;
            color: var(--muted);
            font-size: 11px;
        }

        .system-status i {
            color: var(--green);
            font-size: 8px;
        }

        .small-avatar {
            width: 39px;
            height: 39px;
            display: grid;
            place-items: center;
            flex-shrink: 0;
            border: 1px solid rgba(215,173,91,.4);
            border-radius: 50%;
            background: var(--gold-soft);
            color: var(--gold-light);
            font-weight: 800;
        }

        .topbar-user strong {
            display: block;
            color: #fff;
            font-size: 11px;
        }

        .topbar-user small {
            display: block;
            margin-top: 4px;
            color: var(--muted);
            font-size: 10px;
        }

        .mobile-menu-btn {
            display: none;
            width: 39px;
            height: 39px;
            place-items: center;
            border: 1px solid var(--line);
            border-radius: 9px;
            background: var(--surface);
            color: var(--gold-light);
            cursor: pointer;
        }

        /* PAGE */

        .category-page {
            display: flex;
            flex-direction: column;
            gap: 23px;
        }

        /* HERO */

        .hero {
            position: relative;
            min-height: 220px;
            display: flex;
            align-items: center;
            overflow: hidden;
            padding: 35px;
            border: 1px solid rgba(215,173,91,.24);
            border-radius: 15px;
            background:
                linear-gradient(
                    90deg,
                    rgba(0,0,0,.97) 0%,
                    rgba(0,0,0,.83) 50%,
                    rgba(0,0,0,.25) 100%
                ),
                url('https://images.unsplash.com/photo-1511919884226-fd3cad34687c?w=1600&auto=format&fit=crop&q=85')
                center 55% / cover no-repeat;
            box-shadow: var(--shadow);
        }

        .hero-content {
            position: relative;
            z-index: 1;
            max-width: 530px;
        }

        .hero-label {
            display: flex;
            align-items: center;
            gap: 9px;
            margin-bottom: 13px;
            color: var(--gold-light);
            font-size: 10px;
            font-weight: 800;
            letter-spacing: 2px;
        }

        .hero h2 {
            margin: 0;
            color: #fff;
            font-family: 'Manrope', sans-serif;
            font-size: clamp(28px, 3vw, 38px);
            font-weight: 800;
            letter-spacing: -1px;
            line-height: 1.2;
        }

        .hero h2 span {
            color: var(--gold);
        }

        .hero p {
            max-width: 440px;
            margin: 12px 0 0;
            color: #c5c5c5;
            font-size: 12px;
            line-height: 1.8;
        }

        /* SECTION HEADING */

        .section-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
        }

        .section-heading h2 {
            margin: 0;
            color: #fff;
            font-family: 'Manrope', sans-serif;
            font-size: 19px;
            font-weight: 800;
        }

        .section-heading p {
            margin: 6px 0 0;
            color: var(--muted);
            font-size: 11px;
        }

        .section-tag {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 9px 12px;
            border: 1px solid rgba(215,173,91,.25);
            border-radius: 7px;
            background: var(--gold-soft);
            color: var(--gold-light);
            font-size: 9px;
            font-weight: 800;
            letter-spacing: 1px;
        }

        /* ALERTS */

        .alert {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 14px 17px;
            border-radius: 9px;
            font-size: 12px;
            font-weight: 600;
        }

        .alert-success {
            background: rgba(22,163,106,.12);
            color: var(--green);
            border: 1px solid rgba(22,163,106,.28);
        }

        .alert-error {
            background: rgba(220,76,76,.12);
            color: #ff9292;
            border: 1px solid rgba(220,76,76,.28);
        }

        /* STATISTICS */

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0,1fr));
            gap: 17px;
        }

        .stat-card {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            min-height: 125px;
            padding: 23px;
            background: linear-gradient(145deg, #181818, #101010);
            border: 1px solid var(--line);
            border-radius: 13px;
            box-shadow: var(--shadow);
            transition: .2s;
        }

        .stat-card:hover {
            border-color: rgba(215,173,91,.45);
            transform: translateY(-2px);
        }

        .stat-label {
            color: var(--muted);
            font-size: 11px;
            font-weight: 600;
        }

        .stat-value {
            margin-top: 8px;
            color: var(--gold-light);
            font-family: 'Manrope', sans-serif;
            font-size: 31px;
            font-weight: 800;
        }

        .stat-description {
            display: block;
            margin-top: 4px;
            color: #858585;
            font-size: 9px;
        }

        .stat-icon {
            width: 49px;
            height: 49px;
            display: grid;
            place-items: center;
            flex-shrink: 0;
            border: 1px solid rgba(215,173,91,.25);
            border-radius: 13px;
            background: var(--gold-soft);
            color: var(--gold-light);
            font-size: 19px;
        }

        /* CATEGORY PANEL */

        .category-panel {
            padding: 23px;
            background: var(--surface);
            border: 1px solid var(--line);
            border-radius: 14px;
            box-shadow: var(--shadow);
        }

        .panel-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            margin-bottom: 20px;
        }

        .panel-heading h2 {
            margin: 0;
            color: #fff;
            font-size: 16px;
            font-weight: 800;
        }

        .panel-heading h2 i {
            margin-right: 8px;
            color: var(--gold);
        }

        .panel-heading p {
            margin: 6px 0 0;
            color: var(--muted);
            font-size: 10px;
        }

        /* SEARCH */

        .toolbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
            margin-bottom: 19px;
        }

        .search-form {
            display: flex;
            align-items: center;
            flex: 1;
            max-width: 560px;
            gap: 9px;
        }

        .search-wrap {
            position: relative;
            flex: 1;
            min-width: 0;
        }

        .search-wrap i {
            position: absolute;
            top: 50%;
            left: 13px;
            transform: translateY(-50%);
            color: #999;
            font-size: 12px;
        }

        .search-wrap input {
            width: 100%;
            padding: 12px 13px 12px 36px;
            border: 1px solid #383838;
            border-radius: 8px;
            outline: none;
            background: #202020;
            color: #fff;
            font-family: inherit;
            font-size: 11px;
        }

        .search-wrap input:focus {
            border-color: var(--gold);
            box-shadow: 0 0 0 3px rgba(215,173,91,.09);
        }

        .search-wrap input::placeholder {
            color: #777;
        }

        .gold-btn,
        .reset-btn {
            display: inline-flex;
            justify-content: center;
            align-items: center;
            gap: 8px;
            padding: 12px 16px;
            border-radius: 8px;
            font-family: inherit;
            font-size: 11px;
            font-weight: 800;
            text-decoration: none;
            white-space: nowrap;
            cursor: pointer;
            transition: .2s;
        }

        .gold-btn {
            border: 1px solid #e0b965;
            background: linear-gradient(135deg, #f0cf86, #c99a48);
            color: #17130b;
        }

        .gold-btn:hover {
            filter: brightness(1.08);
            transform: translateY(-1px);
        }

        .reset-btn {
            border: 1px solid #444;
            background: #202020;
            color: #ddd;
        }

        .reset-btn:hover {
            border-color: var(--gold);
            color: var(--gold-light);
        }

        /* NOTICE */

        .uncategorized-notice {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            padding: 13px 15px;
            margin-bottom: 18px;
            border: 1px solid rgba(215,173,91,.3);
            border-radius: 8px;
            background: rgba(215,173,91,.08);
            color: var(--gold-light);
            font-size: 11px;
            line-height: 1.7;
        }

        .uncategorized-notice i {
            margin-top: 2px;
        }

        /* TABLE */

        .table-wrapper {
            width: 100%;
            overflow-x: auto;
            border: 1px solid var(--line);
            border-radius: 10px;
        }

        .category-table {
            width: 100%;
            min-width: 790px;
            border-collapse: collapse;
        }

        .category-table th {
            padding: 15px 14px;
            background: #222;
            color: #c5c5c5;
            font-size: 9px;
            font-weight: 800;
            letter-spacing: .8px;
            text-align: left;
            white-space: nowrap;
        }

        .category-table td {
            padding: 16px 14px;
            border-bottom: 1px solid var(--line);
            color: #c5c5c5;
            font-size: 11px;
            vertical-align: middle;
        }

        .category-table tbody tr {
            transition: background .2s;
        }

        .category-table tbody tr:hover {
            background: rgba(215,173,91,.045);
        }

        .category-table tbody tr:last-child td {
            border-bottom: none;
        }

        .category-id {
            color: var(--gold-light) !important;
            font-weight: 800;
            white-space: nowrap;
        }

        .category-name {
            color: #fff !important;
            font-weight: 800;
        }

        .category-description {
            max-width: 230px;
            color: #999 !important;
            line-height: 1.6;
        }

        .vehicle-count {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 7px 10px;
            border: 1px solid rgba(215,173,91,.2);
            border-radius: 20px;
            background: var(--gold-soft);
            color: var(--gold-light);
            font-size: 10px;
            font-weight: 700;
            white-space: nowrap;
        }

        .category-date {
            color: #999 !important;
            white-space: nowrap;
        }

        /* ACTIONS */

        .actions {
            display: flex;
            align-items: center;
            gap: 7px;
        }

        .actions form {
            margin: 0;
        }

        .action-btn {
            display: inline-flex;
            justify-content: center;
            align-items: center;
            gap: 6px;
            padding: 8px 11px;
            border-radius: 7px;
            font-size: 10px;
            font-weight: 700;
            text-decoration: none;
            white-space: nowrap;
            transition: .2s;
        }

        .edit-btn {
            border: 1px solid rgba(215,173,91,.25);
            background: var(--gold-soft);
            color: var(--gold-light);
        }

        .edit-btn:hover {
            background: var(--gold);
            color: #17130b;
        }

        .delete-btn {
            border: 1px solid rgba(255,119,119,.25);
            background: rgba(255,119,119,.09);
            color: var(--red);
            cursor: pointer;
        }

        .delete-btn:hover {
            background: #b83f3f;
            color: #fff;
        }

        /* EMPTY STATE */

        .empty-state {
            padding: 55px 15px !important;
            text-align: center;
            color: #999 !important;
        }

        .empty-state i {
            display: block;
            margin-bottom: 13px;
            color: var(--gold);
            font-size: 29px;
        }

        .empty-state strong {
            display: block;
            margin-bottom: 6px;
            color: #eee;
            font-size: 13px;
        }

        .empty-state span {
            color: #999;
            font-size: 10px;
        }

        /* FOOTER */

        .footer-note {
            display: flex;
            align-items: center;
            gap: 8px;
            color: #999;
            font-size: 10px;
        }

        .footer-note i {
            color: var(--gold);
        }

        .main-footer {
            display: flex;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 10px;
            margin-top: 28px;
            padding: 20px 0;
            border-top: 1px solid var(--line);
            color: #888;
            font-size: 10px;
        }

        .main-footer p {
            margin: 0;
        }

        /* RESPONSIVE */

        @media (max-width: 900px) {
            .main-content {
                padding: 0 22px 22px;
            }

            .category-panel {
                padding: 18px;
            }
        }

        @media (max-width: 768px) {
            .main-content {
                width: 100%;
                margin-left: 0;
                padding: 0 15px 20px;
            }

            .sidebar {
                transform: translateX(-100%);
                transition: transform .3s ease;
                z-index: 1000;
            }

            .sidebar.show {
                transform: translateX(0);
            }

            .mobile-menu-btn {
                display: grid;
            }

            .sidebar-overlay {
                display: none;
                position: fixed;
                inset: 0;
                background: rgba(0,0,0,.7);
                z-index: 999;
            }

            .sidebar-overlay.show {
                display: block;
            }

            .topbar {
                min-height: 75px;
            }

            .topbar-right {
                gap: 10px;
            }

            .system-status {
                display: none;
            }

            .stats-grid {
                grid-template-columns: 1fr;
                gap: 12px;
            }

            .toolbar {
                align-items: stretch;
                flex-direction: column;
            }

            .search-form {
                max-width: none;
            }

            .toolbar > .gold-btn {
                width: 100%;
            }

            .section-heading {
                align-items: flex-start;
                flex-direction: column;
            }

            .hero {
                min-height: 195px;
                padding: 25px 22px;
                background-position: 60% center;
            }
        }

        @media (max-width: 480px) {
            .hero h2 {
                font-size: 25px;
            }

            .hero p {
                font-size: 10px;
            }

            .stat-card {
                padding: 18px;
            }

            .category-panel {
                padding: 14px;
            }

            .search-form {
                align-items: stretch;
                flex-direction: column;
            }

            .search-form .gold-btn,
            .search-form .reset-btn {
                width: 100%;
            }

            .main-footer {
                flex-direction: column;
            }

            .topbar-user strong {
                max-width: 95px;
                overflow: hidden;
                text-overflow: ellipsis;
                white-space: nowrap;
            }
        }
    </style>
</head>

<body>

<div class="app-layout">

    <?php include __DIR__ . '/../includes/sidebar.php'; ?>

    <div class="sidebar-overlay" id="sidebarOverlay"></div>

    <main class="main-content">

        <header class="topbar">

            <div class="topbar-left">

                <button
                    type="button"
                    class="mobile-menu-btn"
                    id="menuToggle"
                    aria-label="Open navigation menu"
                >
                    <i class="fa-solid fa-bars"></i>
                </button>

                <div>
                    <p class="breadcrumb">
                        Pages / Management / Categories
                    </p>

                    <h1>Categories</h1>
                </div>

            </div>

            <div class="topbar-right">

                <div class="system-status">
                    <i class="fa-solid fa-circle"></i>
                    System Online
                </div>

                <div class="topbar-user">

                    <div class="small-avatar">
                        <?= categoryEscape($userInitial) ?>
                    </div>

                    <div>
                        <strong><?= categoryEscape($userName) ?></strong>
                        <small>Administrator</small>
                    </div>

                </div>

            </div>

        </header>

        <div class="category-page">

            <section class="hero">

                <div class="hero-content">

                    <div class="hero-label">
                        <i class="fa-solid fa-layer-group"></i>
                        RENTAGO MANAGEMENT
                    </div>

                    <h2>
                        Organize Your<br>
                        Vehicle <span>Categories.</span>
                    </h2>

                    <p>
                        Manage your vehicle classifications in one place.
                        Keep your rental inventory organized and easy to navigate.
                    </p>

                </div>

            </section>

            <section class="section-heading">

                <div>
                    <h2>Category Overview</h2>
                    <p>
                        Monitor and manage your vehicle classifications.
                    </p>
                </div>

                <span class="section-tag">
                    <i class="fa-solid fa-circle"></i>
                    CATEGORY MANAGEMENT
                </span>

            </section>

            <?php if ($flash): ?>

                <?php
                $flashType = ($flash['type'] ?? '') === 'success'
                    ? 'success'
                    : 'error';

                $flashMessage = $flash['message'] ?? 'Operation completed.';
                ?>

                <div class="alert alert-<?= $flashType ?>">

                    <i class="fa-solid <?= $flashType === 'success'
                        ? 'fa-circle-check'
                        : 'fa-circle-exclamation' ?>"></i>

                    <?= categoryEscape($flashMessage) ?>

                </div>

            <?php endif; ?>

            <?php if ($pageError !== ''): ?>

                <div class="alert alert-error">
                    <i class="fa-solid fa-circle-exclamation"></i>
                    <?= categoryEscape($pageError) ?>
                </div>

            <?php endif; ?>

            <section class="stats-grid">

                <div class="stat-card">

                    <div>
                        <div class="stat-label">Total Categories</div>

                        <div class="stat-value">
                            <?= number_format($totalCategories) ?>
                        </div>

                        <small class="stat-description">
                            Registered vehicle classifications
                        </small>
                    </div>

                    <div class="stat-icon">
                        <i class="fa-solid fa-layer-group"></i>
                    </div>

                </div>

                <div class="stat-card">

                    <div>
                        <div class="stat-label">
                            Total Registered Vehicles
                        </div>

                        <div class="stat-value">
                            <?= number_format($totalVehicles) ?>
                        </div>

                        <small class="stat-description">
                            All vehicles in your inventory
                        </small>
                    </div>

                    <div class="stat-icon">
                        <i class="fa-solid fa-car-side"></i>
                    </div>

                </div>

            </section>

            <section class="category-panel">

                <div class="panel-heading">

                    <div>
                        <h2>
                            <i class="fa-solid fa-list"></i>
                            Category List
                        </h2>

                        <p>
                            View, search, edit, and manage all vehicle categories.
                        </p>
                    </div>

                </div>

                <?php if ($uncategorizedVehicles > 0): ?>

                    <div class="uncategorized-notice">

                        <i class="fa-solid fa-triangle-exclamation"></i>

                        <div>
                            <strong>
                                <?= number_format($uncategorizedVehicles) ?>
                                vehicle(s) need category assignment.
                            </strong>

                            <br>

                            These vehicles have a NULL or invalid category_id.
                            They are included in Total Registered Vehicles but
                            not in any category count.
                        </div>

                    </div>

                <?php endif; ?>

                <div class="toolbar">

                    <form
                        method="GET"
                        action="index.php"
                        class="search-form"
                    >

                        <div class="search-wrap">

                            <i class="fa-solid fa-magnifying-glass"></i>

                            <input
                                type="text"
                                name="search"
                                placeholder="Search category ID, name, or description..."
                                value="<?= categoryEscape($search) ?>"
                                maxlength="100"
                            >

                        </div>

                        <button type="submit" class="gold-btn">
                            <i class="fa-solid fa-magnifying-glass"></i>
                            Search
                        </button>

                        <?php if ($search !== ''): ?>

                            <a href="index.php" class="reset-btn">
                                <i class="fa-solid fa-rotate-left"></i>
                                Reset
                            </a>

                        <?php endif; ?>

                    </form>

                    <a href="add.php" class="gold-btn">
                        <i class="fa-solid fa-plus"></i>
                        Add Category
                    </a>

                </div>

                <div class="table-wrapper">

                    <table class="category-table">

                        <thead>
                            <tr>
                                <th>CATEGORY ID</th>
                                <th>CATEGORY NAME</th>
                                <th>DESCRIPTION</th>
                                <th>VEHICLES</th>
                                <th>DATE CREATED</th>
                                <th>ACTIONS</th>
                            </tr>
                        </thead>

                        <tbody>

                        <?php if (!empty($categories)): ?>

                            <?php foreach ($categories as $category): ?>

                                <tr>

                                    <td class="category-id">
                                        <?= categoryEscape(
                                            $category['category_code']
                                        ) ?>
                                    </td>

                                    <td class="category-name">
                                        <?= categoryEscape($category['category_name']) ?>
                                    </td>

                                    <td class="category-description">
                                        <?= categoryEscape(
                                            $category['description'] ?: 'No description'
                                        ) ?>
                                    </td>

                                    <td>
                                        <span class="vehicle-count">
                                            <i class="fa-solid fa-car"></i>

                                            <?= number_format(
                                                (int)$category['total_vehicles']
                                            ) ?>

                                            Vehicles
                                        </span>
                                    </td>

                                    <td class="category-date">

                                        <?php
                                        if (!empty($category['created_at'])) {
                                            $timestamp = strtotime($category['created_at']);

                                            echo $timestamp
                                                ? categoryEscape(date('M d, Y', $timestamp))
                                                : 'N/A';
                                        } else {
                                            echo 'N/A';
                                        }
                                        ?>

                                    </td>

                                    <td>

                                        <div class="actions">

                                            <a
                                                href="edit.php?id=<?= (int)$category['category_id'] ?>"
                                                class="action-btn edit-btn"
                                            >
                                                <i class="fa-solid fa-pen"></i>
                                                Edit
                                            </a>

                                            <form
                                                action="delete.php"
                                                method="POST"
                                                onsubmit="return confirm('Are you sure you want to delete this category? This action cannot be undone.');"
                                            >

                                                <input
                                                    type="hidden"
                                                    name="category_id"
                                                    value="<?= (int)$category['category_id'] ?>"
                                                >

                                                <input
                                                    type="hidden"
                                                    name="csrf_token"
                                                    value="<?= categoryEscape($_SESSION['csrf_token']) ?>"
                                                >

                                                <button
                                                    type="submit"
                                                    class="action-btn delete-btn"
                                                >
                                                    <i class="fa-solid fa-trash"></i>
                                                    Delete
                                                </button>

                                            </form>

                                        </div>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php else: ?>

                            <tr>

                                <td colspan="6" class="empty-state">

                                    <i class="fa-solid fa-folder-open"></i>

                                    <strong>No categories found</strong>

                                    <span>
                                        <?= $search !== ''
                                            ? 'Try another search keyword.'
                                            : 'Start by adding your first vehicle category.' ?>
                                    </span>

                                </td>

                            </tr>

                        <?php endif; ?>

                        </tbody>

                    </table>

                </div>

            </section>

            <div class="footer-note">

                <i class="fa-solid fa-shield-halved"></i>

                Category information is managed through the RentaGo administrator panel.

            </div>

        </div>

        <footer class="main-footer">

            <p>
                © <?= date('Y') ?> RentaGo. Vehicle Rental Management System.
            </p>

            <p>
                Designed for convenient vehicle rentals.
            </p>

        </footer>

    </main>

</div>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const menuToggle = document.getElementById('menuToggle');
    const sidebar = document.getElementById('sidebar');
    const sidebarOverlay = document.getElementById('sidebarOverlay');

    if (menuToggle && sidebar && sidebarOverlay) {

        function closeSidebar() {
            sidebar.classList.remove('show');
            sidebarOverlay.classList.remove('show');
        }

        menuToggle.addEventListener('click', function () {
            sidebar.classList.toggle('show');
            sidebarOverlay.classList.toggle('show');
        });

        sidebarOverlay.addEventListener('click', closeSidebar);

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                closeSidebar();
            }
        });
    }

});
</script>

</body>
</html>
