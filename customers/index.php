
<?php
require_once '../config/database.php';
require_once '../includes/functions.php';
require_once '../includes/auth.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

requireAdmin();

$search = trim($_GET['search'] ?? '');

try {
    $totalStmt = $pdo->query("
        SELECT COUNT(*)
        FROM users
        WHERE role = 'customer'
    ");
    $totalCustomers = (int) $totalStmt->fetchColumn();

    $bookingStmt = $pdo->query("
        SELECT COUNT(*)
        FROM bookings
    ");
    $totalBookings = (int) $bookingStmt->fetchColumn();

    $sql = "
        SELECT
            u.user_id,
            u.user_code,
            u.full_name,
            u.email,
            u.phone,
            u.address,
            u.created_at,
            COUNT(b.booking_id) AS total_bookings
        FROM users u
        LEFT JOIN bookings b
            ON u.user_id = b.user_id
        WHERE u.role = 'customer'
    ";

    $params = [];

    if ($search !== '') {
        $sql .= "
            AND (
                u.user_code LIKE ?
                OR u.full_name LIKE ?
                OR u.email LIKE ?
                OR u.phone LIKE ?
            )
        ";

        $keyword = "%{$search}%";
        $params = [$keyword, $keyword, $keyword, $keyword];
    }

    $sql .= "
        GROUP BY
            u.user_id,
            u.user_code,
            u.full_name,
            u.email,
            u.phone,
            u.address,
            u.created_at
        ORDER BY u.created_at DESC
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $customers = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    error_log(
        date('[Y-m-d H:i:s] ') . $e->getMessage() . PHP_EOL,
        3,
        __DIR__ . '/../logs/error.log'
    );

    die("Unable to load customers. Please try again later.");
}
?>

<!DOCTYPE html>
<html lang="en">
<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Customers | RentaGo</title>

<link rel="stylesheet" href="../assets/style.css">

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">

<style>

:root {
    --cust-gold: #d5ad65;
    --cust-gold-light: #f0d6a4;
    --cust-bg: #000000;
    --cust-card: #090909;
    --cust-border: #303030;
    --cust-muted: #999999;
}

* {
    box-sizing: border-box;
}

html,
body {
    width: 100%;
    min-height: 100%;
    margin: 0;
    padding: 0;
    background: #000000 !important;
    color: #f5f5f5;
    font-family: 'DM Sans', Arial, sans-serif;
    overflow-x: hidden;
}

.app-layout {
    width: 100%;
    min-height: 100vh;
    background: #000000 !important;
}

.main-content {
    min-width: 0;
    min-height: 100vh;
    background: #000000 !important;
    color: #f5f5f5 !important;
}

/* TOP BAR */

.cust-topbar {
    min-height: 66px;
    width: 100%;
    display: flex;
    align-items: center;
    gap: 14px;
    padding: 10px 28px;
    background: #080808;
    border-bottom: 1px solid #292929;
}

.cust-menu-btn {
    width: 42px;
    height: 42px;
    flex: 0 0 42px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border: 1px solid #303030;
    border-radius: 10px;
    background: #111111;
    color: var(--cust-gold);
    font-size: 17px;
    cursor: pointer;
    transition: .2s;
}

.cust-menu-btn:hover {
    background: #1b1b1b;
    border-color: var(--cust-gold);
}

.cust-topbar-info {
    min-width: 0;
    display: flex;
    flex-direction: column;
    gap: 3px;
}

.cust-topbar-breadcrumb {
    color: #888888;
    font-size: 10px;
    line-height: 1.3;
}

.cust-topbar-breadcrumb span {
    color: var(--cust-gold);
}

.cust-topbar-title {
    margin: 0;
    color: #ffffff;
    font-family: 'Manrope', sans-serif;
    font-size: 21px;
    line-height: 1.2;
    font-weight: 800;
}

/* PAGE */

.customers-page {
    width: 100%;
    max-width: 1600px;
    min-width: 0;
    margin: 0 auto;
    padding: 28px 32px 40px;
    color: #f5f5f5;
}

/* PAGE HEADER */

.cust-page-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 22px;
}

.cust-page-header h2 {
    margin: 0 0 5px;
    color: #ffffff;
    font-size: 21px;
    font-weight: 700;
}

.cust-breadcrumb {
    color: #888888;
    font-size: 12px;
}

.cust-breadcrumb span {
    color: var(--cust-gold);
}

/* HERO */

.cust-hero {
    width: 100%;
    min-height: 245px;
    border-radius: 15px;
    overflow: hidden;
    position: relative;
    display: flex;
    align-items: center;
    padding: 35px 40px;
    margin-bottom: 25px;
    border: 1px solid rgba(213,173,101,.2);

    background-image:
        linear-gradient(
            90deg,
            rgba(0,0,0,.97) 0%,
            rgba(0,0,0,.84) 42%,
            rgba(0,0,0,.15) 100%
        ),
        url('https://images.unsplash.com/photo-1552519507-da3b142c6e3d?auto=format&fit=crop&w=1800&q=90');

    background-position: center 55%;
    background-size: cover;
    background-repeat: no-repeat;
}

.cust-hero-content {
    width: 100%;
    max-width: 490px;
    position: relative;
    z-index: 1;
}

.cust-hero-label {
    color: var(--cust-gold-light);
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 3px;
    text-transform: uppercase;
    margin-bottom: 13px;
}

.cust-hero h1 {
    color: #ffffff;
    font-family: 'Manrope', sans-serif;
    font-size: 36px;
    line-height: 1.2;
    margin: 0 0 12px;
}

.cust-hero p {
    color: #c4c4c4;
    font-size: 13px;
    line-height: 1.8;
    margin: 0;
}

.cust-hero-accent {
    width: 55px;
    height: 3px;
    background: var(--cust-gold);
    margin-top: 20px;
    border-radius: 5px;
}

/* STATISTICS */

.cust-stats {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 18px;
    margin-bottom: 30px;
}

.cust-stat-card {
    min-width: 0;
    min-height: 105px;
    display: flex;
    align-items: center;
    gap: 17px;
    padding: 22px;
    background: linear-gradient(135deg, #151515, #080808);
    border: 1px solid var(--cust-border);
    border-radius: 12px;
    position: relative;
    overflow: hidden;
}

.cust-stat-card::before {
    content: "";
    position: absolute;
    left: 0;
    top: 0;
    bottom: 0;
    width: 3px;
    background: var(--cust-gold);
}

.cust-stat-icon {
    width: 48px;
    height: 48px;
    flex: 0 0 48px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 11px;
    color: var(--cust-gold-light);
    background: rgba(213,173,101,.12);
    font-size: 19px;
}

.cust-stat-text {
    min-width: 0;
}

.cust-stat-text p {
    color: #999999;
    font-size: 12px;
    margin: 0 0 7px;
}

.cust-stat-text h3 {
    color: #ffffff;
    font-size: 27px;
    margin: 0;
    font-weight: 700;
}

/* DIRECTORY */

.cust-directory {
    width: 100%;
    min-width: 0;
    margin-bottom: 15px;
}

.cust-directory-top {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
    margin-bottom: 17px;
}

.cust-directory-title {
    min-width: 0;
}

.cust-directory-title h3 {
    color: #ffffff;
    font-size: 18px;
    margin: 0 0 6px;
}

.cust-directory-title p {
    color: #888888;
    font-size: 12px;
    margin: 0;
}

/* SEARCH */

.cust-search {
    display: flex;
    align-items: center;
    gap: 9px;
    width: min(100%, 480px);
}

.cust-search input {
    flex: 1;
    min-width: 0;
    height: 42px;
    padding: 0 14px;
    border-radius: 7px;
    border: 1px solid #383838;
    background: #101010;
    color: #ffffff;
    outline: none;
    font-size: 12px;
}

.cust-search input:focus {
    border-color: var(--cust-gold);
}

.cust-search input::placeholder {
    color: #777777;
}

.cust-search button,
.cust-reset {
    min-height: 42px;
    padding: 0 15px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    border-radius: 7px;
    font-size: 12px;
    font-weight: 700;
    cursor: pointer;
    text-decoration: none;
    white-space: nowrap;
    flex-shrink: 0;
}

.cust-search button {
    background: var(--cust-gold);
    color: #151515;
    border: 1px solid var(--cust-gold);
}

.cust-reset {
    background: transparent;
    color: var(--cust-gold-light);
    border: 1px solid #51432c;
}

.cust-search button:hover {
    background: var(--cust-gold-light);
}

.cust-reset:hover {
    background: rgba(213,173,101,.1);
}

/* ALERTS */

.cust-alert {
    padding: 13px 16px;
    margin-bottom: 20px;
    border-radius: 8px;
    font-size: 13px;
}

.cust-alert.success {
    background: rgba(34,197,94,.1);
    color: #9ce6b3;
    border: 1px solid rgba(34,197,94,.2);
}

.cust-alert.error {
    background: rgba(220,38,38,.1);
    color: #ffaaaa;
    border: 1px solid rgba(220,38,38,.2);
}

/* TABLE CARD */

.cust-table-card {
    width: 100%;
    min-width: 0;
    background: var(--cust-card);
    border: 1px solid var(--cust-border);
    border-radius: 12px;
    overflow: hidden;
}

.cust-table-heading {
    min-height: 58px;
    padding: 0 20px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    border-bottom: 1px solid var(--cust-border);
}

.cust-table-heading h3 {
    color: #ffffff;
    font-size: 14px;
    margin: 0;
}

.cust-table-heading h3 i {
    color: var(--cust-gold);
    margin-right: 8px;
}

.cust-record-count {
    color: var(--cust-gold-light);
    font-size: 11px;
    white-space: nowrap;
}

/* TABLE SCROLL */

.cust-table-scroll {
    width: 100%;
    max-width: 100%;
    overflow-x: auto;
    overflow-y: hidden;
    -webkit-overflow-scrolling: touch;
    scrollbar-width: thin;
    scrollbar-color: var(--cust-gold) #171717;
}

.cust-table-scroll::-webkit-scrollbar {
    height: 6px;
}

.cust-table-scroll::-webkit-scrollbar-track {
    background: #171717;
}

.cust-table-scroll::-webkit-scrollbar-thumb {
    background: #80673c;
    border-radius: 10px;
}

.cust-table {
    width: 100%;
    min-width: 850px;
    border-collapse: collapse;
}

.cust-table th {
    padding: 15px 17px;
    background: #171717;
    color: var(--cust-gold-light);
    text-align: left;
    text-transform: uppercase;
    letter-spacing: .6px;
    font-size: 10px;
    font-weight: 700;
    white-space: nowrap;
}

.cust-table td {
    padding: 15px 17px;
    color: #cccccc;
    font-size: 12px;
    border-bottom: 1px solid rgba(255,255,255,.055);
    vertical-align: middle;
    white-space: nowrap;
}

.cust-table tbody tr:hover {
    background: rgba(213,173,101,.035);
}

.cust-table tbody tr:last-child td {
    border-bottom: none;
}

.cust-id {
    color: var(--cust-gold-light) !important;
    font-weight: 700;
}

.cust-name-wrap {
    display: flex;
    align-items: center;
    gap: 10px;
    min-width: 170px;
}

.cust-avatar {
    width: 34px;
    height: 34px;
    flex: 0 0 34px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    background: rgba(213,173,101,.13);
    color: var(--cust-gold-light);
    font-weight: 700;
    font-size: 12px;
}

.cust-name {
    color: #ffffff;
    font-weight: 600;
}

.cust-booking-badge {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 29px;
    padding: 5px 9px;
    border-radius: 20px;
    background: rgba(213,173,101,.12);
    color: var(--cust-gold-light);
    font-weight: 700;
}

/* ACTIONS */

.cust-actions {
    display: flex;
    align-items: center;
    gap: 7px;
}

.cust-edit {
    padding: 7px 12px;
    border-radius: 6px;
    display: inline-flex;
    align-items: center;
    gap: 5px;
    font-size: 11px;
    text-decoration: none;
    cursor: pointer;
    white-space: nowrap;
    background: rgba(213,173,101,.1);
    color: var(--cust-gold-light);
    border: 1px solid rgba(213,173,101,.2);
    transition: .2s;
}

.cust-edit:hover {
    background: rgba(213,173,101,.2);
    border-color: var(--cust-gold);
}

/* EMPTY STATE */

.cust-empty {
    text-align: center !important;
    padding: 45px 20px !important;
    color: #888888 !important;
    white-space: normal !important;
}

.cust-empty i {
    display: block;
    color: var(--cust-gold);
    font-size: 28px;
    margin-bottom: 12px;
}

/* TABLE FOOTER */

.cust-table-footer {
    padding: 13px 20px;
    border-top: 1px solid var(--cust-border);
    color: #777777;
    font-size: 11px;
}

/* TABLET RESPONSIVE */

@media (max-width: 1024px) {

    .customers-page {
        padding: 23px 20px 35px;
    }

    .cust-directory-top {
        align-items: flex-start;
        flex-direction: column;
    }

    .cust-search {
        width: 100%;
        max-width: none;
    }

}

/* MOBILE RESPONSIVE */

@media (max-width: 600px) {

    html,
    body {
        width: 100%;
        overflow-x: hidden;
    }

    .app-layout,
    .main-content {
        width: 100%;
        min-width: 0;
    }

    .cust-topbar {
        min-height: 60px;
        padding: 9px 12px;
        gap: 10px;
    }

    .cust-menu-btn {
        width: 40px;
        height: 40px;
        flex-basis: 40px;
        font-size: 15px;
    }

    .cust-topbar-info {
        flex: 1;
    }

    .cust-topbar-title {
        font-size: 18px;
    }

    .cust-topbar-breadcrumb {
        font-size: 9px;
    }

    .customers-page {
        width: 100%;
        padding: 15px 12px 28px;
    }

    .cust-hero {
        min-height: 215px;
        padding: 23px 19px;
        margin-bottom: 19px;
        border-radius: 11px;
        background-position: 60% center;
    }

    .cust-hero-content {
        max-width: 100%;
    }

    .cust-hero-label {
        margin-bottom: 10px;
        font-size: 9px;
        letter-spacing: 2px;
    }

    .cust-hero h1 {
        font-size: 26px;
        line-height: 1.3;
    }

    .cust-hero p {
        font-size: 11px;
        line-height: 1.7;
    }

    .cust-hero-accent {
        width: 42px;
        margin-top: 15px;
    }

    .cust-stats {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 10px;
        margin-bottom: 24px;
    }

    .cust-stat-card {
        min-height: 91px;
        padding: 12px 10px;
        gap: 9px;
    }

    .cust-stat-icon {
        width: 35px;
        height: 35px;
        flex-basis: 35px;
        font-size: 13px;
    }

    .cust-stat-text p {
        font-size: 9px;
        line-height: 1.4;
        margin-bottom: 5px;
    }

    .cust-stat-text h3 {
        font-size: 21px;
    }

    .cust-directory-top {
        gap: 13px;
        margin-bottom: 14px;
    }

    .cust-directory-title h3 {
        font-size: 16px;
    }

    .cust-directory-title p {
        font-size: 10px;
        line-height: 1.6;
    }

    .cust-search {
        width: 100%;
        display: grid;
        grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
        gap: 8px;
    }

    .cust-search input {
        grid-column: 1 / -1;
        width: 100%;
        height: 43px;
        font-size: 11px;
    }

    .cust-search button,
    .cust-reset {
        width: 100%;
        min-width: 0;
        height: 40px;
        min-height: 40px;
        padding: 0 7px;
        font-size: 10px;
    }

    .cust-table-card {
        border-radius: 10px;
    }

    .cust-table-heading {
        min-height: 52px;
        padding: 0 12px;
    }

    .cust-table-heading h3 {
        font-size: 12px;
    }

    .cust-record-count {
        font-size: 9px;
    }

    .cust-table {
        min-width: 800px;
    }

    .cust-table th {
        padding: 13px 12px;
        font-size: 9px;
    }

    .cust-table td {
        padding: 13px 12px;
        font-size: 11px;
    }

    .cust-name-wrap {
        min-width: 150px;
        gap: 8px;
    }

    .cust-avatar {
        width: 30px;
        height: 30px;
        flex-basis: 30px;
        font-size: 10px;
    }

    .cust-edit {
        padding: 7px 10px;
        font-size: 10px;
    }

    .cust-table-footer {
        padding: 11px 12px;
        font-size: 9px;
    }

}

/* SMALL PHONES */

@media (max-width: 380px) {

    .customers-page {
        padding-left: 9px;
        padding-right: 9px;
    }

    .cust-hero {
        min-height: 200px;
        padding: 19px 15px;
    }

    .cust-hero h1 {
        font-size: 23px;
    }

    .cust-stats {
        gap: 8px;
    }

    .cust-stat-card {
        padding: 10px 8px;
        gap: 7px;
    }

    .cust-stat-icon {
        width: 31px;
        height: 31px;
        flex-basis: 31px;
        font-size: 11px;
    }

    .cust-stat-text p {
        font-size: 8px;
    }

    .cust-stat-text h3 {
        font-size: 19px;
    }

}

/* MOBILE SIDEBAR */

.sidebar-overlay {
    display: none;
}

@media (max-width: 768px) {

    .sidebar-overlay {
        display: block;
        position: fixed;
        inset: 0;
        z-index: 998;
        background: rgba(0,0,0,.75);
        opacity: 0;
        visibility: hidden;
        pointer-events: none;
        transition: .25s ease;
    }

    .sidebar-overlay.show {
        opacity: 1;
        visibility: visible;
        pointer-events: auto;
    }

    #sidebar {
        position: fixed;
        top: 0;
        left: 0;
        bottom: 0;
        z-index: 999;
        height: 100vh;
        max-height: 100vh;
        overflow-y: auto;
        transform: translateX(-100%);
        transition: transform .25s ease;
    }

    #sidebar.show {
        transform: translateX(0);
    }

    .main-content {
        width: 100%;
        margin-left: 0 !important;
    }

}

</style>
</head>

<body>

<div class="app-layout">

    <?php include '../includes/sidebar.php'; ?>

    <div class="sidebar-overlay" id="sidebarOverlay"></div>

    <main class="main-content">

        <!-- TOP HEADER -->
        <header class="cust-topbar">

            <button
                type="button"
                class="cust-menu-btn"
                id="menuToggle"
                aria-label="Toggle sidebar"
                aria-controls="sidebar"
                aria-expanded="false"
            >
                <i class="fa-solid fa-bars"></i>
            </button>

            <div class="cust-topbar-info">

                <div class="cust-topbar-breadcrumb">
                    Pages / Management / <span>Customers</span>
                </div>

                <h2 class="cust-topbar-title">Customers</h2>

            </div>

        </header>

        <div class="customers-page">

            <!-- HERO -->
            <section class="cust-hero">

                <div class="cust-hero-content">

                    <div class="cust-hero-label">
                        RentaGo Administration
                    </div>

                    <h1>Customer Management</h1>

                    <p>
                        Manage your registered customers, view their
                        booking activity, and keep customer records
                        organized in one place.
                    </p>

                    <div class="cust-hero-accent"></div>

                </div>

            </section>

            <!-- ALERTS -->
            <?php if (!empty($_SESSION['success'])): ?>

                <div class="cust-alert success">
                    <i class="fa-solid fa-circle-check"></i>
                    <?= clean($_SESSION['success']) ?>
                </div>

                <?php unset($_SESSION['success']); ?>

            <?php endif; ?>

            <?php if (!empty($_SESSION['error'])): ?>

                <div class="cust-alert error">
                    <i class="fa-solid fa-circle-exclamation"></i>
                    <?= clean($_SESSION['error']) ?>
                </div>

                <?php unset($_SESSION['error']); ?>

            <?php endif; ?>

            <!-- STATISTICS -->
            <section class="cust-stats">

                <div class="cust-stat-card">

                    <div class="cust-stat-icon">
                        <i class="fa-solid fa-users"></i>
                    </div>

                    <div class="cust-stat-text">

                        <p>Total Customers</p>

                        <h3>
                            <?= number_format($totalCustomers) ?>
                        </h3>

                    </div>

                </div>

                <div class="cust-stat-card">

                    <div class="cust-stat-icon">
                        <i class="fa-solid fa-calendar-check"></i>
                    </div>

                    <div class="cust-stat-text">

                        <p>Total Bookings</p>

                        <h3>
                            <?= number_format($totalBookings) ?>
                        </h3>

                    </div>

                </div>

            </section>

            <!-- CUSTOMER DIRECTORY -->
            <section class="cust-directory">

                <div class="cust-directory-top">

                    <div class="cust-directory-title">

                        <h3>Registered Customers</h3>

                        <p>
                            View and manage all customer accounts.
                        </p>

                    </div>

                    <!-- SEARCH FORM -->
                    <form method="GET" class="cust-search">

                        <input
                            type="text"
                            name="search"
                            placeholder="Search customer ID, name, email, or phone..."
                            value="<?= clean($search) ?>"
                        >

                        <button type="submit">
                            <i class="fa-solid fa-magnifying-glass"></i>
                            Search
                        </button>

                        <a href="index.php" class="cust-reset">
                            <i class="fa-solid fa-rotate-left"></i>
                            Reset
                        </a>

                    </form>

                </div>

                <!-- CUSTOMER TABLE -->
                <div class="cust-table-card">

                    <div class="cust-table-heading">

                        <h3>
                            <i class="fa-solid fa-address-book"></i>
                            Customer Directory
                        </h3>

                        <span class="cust-record-count">
                            <?= count($customers) ?> Records
                        </span>

                    </div>

                    <div class="cust-table-scroll">

                        <table class="cust-table">

                            <thead>

                                <tr>
                                    <th>Customer ID</th>
                                    <th>Customer Name</th>
                                    <th>Email</th>
                                    <th>Phone</th>
                                    <th>Bookings</th>
                                    <th>Date Registered</th>
                                    <th>Actions</th>
                                </tr>

                            </thead>

                            <tbody>

                                <?php if (!empty($customers)): ?>

                                    <?php foreach ($customers as $customer): ?>

                                        <?php
                                        $fullName = trim($customer['full_name'] ?? '');

                                        $initial = $fullName !== ''
                                            ? strtoupper(substr($fullName, 0, 1))
                                            : '?';

                                        // Fallback if user_code is not populated yet.
                                        $customerCode = !empty($customer['user_code'])
                                            ? $customer['user_code']
                                            : 'U-' . str_pad(
                                                (string) $customer['user_id'],
                                                3,
                                                '0',
                                                STR_PAD_LEFT
                                            );
                                        ?>

                                        <tr>

                                            <td class="cust-id">
                                                <?= clean($customerCode) ?>
                                            </td>

                                            <td>

                                                <div class="cust-name-wrap">

                                                    <div class="cust-avatar">
                                                        <?= clean($initial) ?>
                                                    </div>

                                                    <span class="cust-name">
                                                        <?= clean($customer['full_name'] ?? 'N/A') ?>
                                                    </span>

                                                </div>

                                            </td>

                                            <td>
                                                <?= clean($customer['email'] ?? 'N/A') ?>
                                            </td>

                                            <td>
                                                <?= clean(
                                                    !empty($customer['phone'])
                                                        ? $customer['phone']
                                                        : 'N/A'
                                                ) ?>
                                            </td>

                                            <td>

                                                <span class="cust-booking-badge">
                                                    <?= (int) $customer['total_bookings'] ?>
                                                </span>

                                            </td>

                                            <td>

                                                <?php
                                                echo !empty($customer['created_at'])
                                                    ? date(
                                                        'M d, Y',
                                                        strtotime($customer['created_at'])
                                                    )
                                                    : 'N/A';
                                                ?>

                                            </td>

                                            <td>

                                                <div class="cust-actions">

                                                    <a
                                                        href="edit.php?id=<?= (int) $customer['user_id'] ?>"
                                                        class="cust-edit"
                                                    >
                                                        <i class="fa-solid fa-pen"></i>
                                                        Edit
                                                    </a>

                                                </div>

                                            </td>

                                        </tr>

                                    <?php endforeach; ?>

                                <?php else: ?>

                                    <tr>

                                        <td colspan="7" class="cust-empty">

                                            <i class="fa-solid fa-users-slash"></i>

                                            No customers found.

                                        </td>

                                    </tr>

                                <?php endif; ?>

                            </tbody>

                        </table>

                    </div>

                    <div class="cust-table-footer">
                        <i class="fa-solid fa-shield-halved"></i>
                        RentaGo Customer Records
                    </div>

                </div>

            </section>

        </div>

    </main>

</div>

<script>

const menuToggle = document.getElementById('menuToggle');
const sidebar = document.getElementById('sidebar');
const sidebarOverlay = document.getElementById('sidebarOverlay');

function closeSidebar() {

    if (sidebar) {
        sidebar.classList.remove('show');
    }

    if (sidebarOverlay) {
        sidebarOverlay.classList.remove('show');
    }

    if (menuToggle) {
        menuToggle.setAttribute('aria-expanded', 'false');
    }

}

if (menuToggle && sidebar && sidebarOverlay) {

    menuToggle.addEventListener('click', function () {

        const isOpen = sidebar.classList.toggle('show');

        sidebarOverlay.classList.toggle('show');

        menuToggle.setAttribute(
            'aria-expanded',
            isOpen ? 'true' : 'false'
        );

    });

    sidebarOverlay.addEventListener('click', closeSidebar);

}

window.addEventListener('resize', function () {

    if (window.innerWidth > 768) {
        closeSidebar();
    }

});

</script>

</body>
</html>
