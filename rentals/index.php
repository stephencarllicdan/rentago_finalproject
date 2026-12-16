
<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

requireAdmin();

/* =====================================================
   CSRF TOKEN
===================================================== */

if (empty($_SESSION['rental_delete_csrf'])) {
    $_SESSION['rental_delete_csrf'] = bin2hex(random_bytes(32));
}

/* =====================================================
   DELETE RENTAL
===================================================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_rental'])) {

    $rentalId = filter_var($_POST['rental_id'] ?? null, FILTER_VALIDATE_INT);

    $token = $_POST['csrf_token'] ?? '';
    $sessionToken = $_SESSION['rental_delete_csrf'] ?? '';

    if (
        !$rentalId ||
        empty($token) ||
        empty($sessionToken) ||
        !hash_equals($sessionToken, $token)
    ) {
        $_SESSION['rental_error'] = 'Invalid request. Please refresh and try again.';
        header('Location: index.php');
        exit;
    }

    try {
        $pdo->beginTransaction();

        $checkStmt = $pdo->prepare("
            SELECT rental_id, rental_code, rental_status
            FROM rentals
            WHERE rental_id = ?
            FOR UPDATE
        ");

        $checkStmt->execute([$rentalId]);
        $rental = $checkStmt->fetch(PDO::FETCH_ASSOC);

        if (!$rental) {
            throw new Exception('Rental record was not found.');
        }

        if ($rental['rental_status'] !== 'Returned') {
            throw new Exception(
                'Only Returned rentals can be deleted. Ongoing and Overdue rentals are protected.'
            );
        }

        $penaltyStmt = $pdo->prepare("
            DELETE FROM rental_penalties
            WHERE rental_id = ?
        ");
        $penaltyStmt->execute([$rentalId]);

        $deleteStmt = $pdo->prepare("
            DELETE FROM rentals
            WHERE rental_id = ?
        ");
        $deleteStmt->execute([$rentalId]);

        if ($deleteStmt->rowCount() !== 1) {
            throw new Exception('Unable to delete rental record.');
        }

        $pdo->commit();

        $displayCode = $rental['rental_code']
            ?: 'R-' . str_pad($rentalId, 3, '0', STR_PAD_LEFT);

        $_SESSION['rental_message'] =
            "Rental {$displayCode} was successfully deleted.";

    } catch (Throwable $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        error_log(
            '[RentaGo Rentals Delete] ' .
            date('Y-m-d H:i:s') .
            ' - ' . $e->getMessage() .
            PHP_EOL,
            3,
            __DIR__ . '/../logs/error.log'
        );

        $_SESSION['rental_error'] = 'Unable to delete rental: ' . $e->getMessage();
    }

    header('Location: index.php');
    exit;
}

/* =====================================================
   SEARCH AND FILTER
===================================================== */

$search = trim($_GET['search'] ?? '');
$status = trim($_GET['status'] ?? '');

$allowedStatuses = ['Ongoing', 'Returned', 'Overdue'];

if (!in_array($status, $allowedStatuses, true)) {
    $status = '';
}

$totalRentals = 0;
$ongoingRentals = 0;
$returnedRentals = 0;
$overdueRentals = 0;

$rentals = [];
$loadError = false;

$escape = function ($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
};

$formatDate = function ($date) {
    if (empty($date)) {
        return '—';
    }

    $timestamp = strtotime($date);
    return $timestamp ? date('M d, Y', $timestamp) : '—';
};

$statusClass = function ($value) {
    switch ($value) {
        case 'Ongoing':
            return 'ongoing';
        case 'Returned':
            return 'returned';
        case 'Overdue':
            return 'overdue';
        default:
            return 'default';
    }
};

/* =====================================================
   LOAD RENTAL DATA
===================================================== */

try {

    $statsStmt = $pdo->query("
        SELECT
            COUNT(*) AS total_rentals,
            SUM(CASE WHEN rental_status = 'Ongoing' THEN 1 ELSE 0 END) AS ongoing_rentals,
            SUM(CASE WHEN rental_status = 'Returned' THEN 1 ELSE 0 END) AS returned_rentals,
            SUM(CASE WHEN rental_status = 'Overdue' THEN 1 ELSE 0 END) AS overdue_rentals
        FROM rentals
    ");

    $stats = $statsStmt->fetch(PDO::FETCH_ASSOC);

    $totalRentals = (int)($stats['total_rentals'] ?? 0);
    $ongoingRentals = (int)($stats['ongoing_rentals'] ?? 0);
    $returnedRentals = (int)($stats['returned_rentals'] ?? 0);
    $overdueRentals = (int)($stats['overdue_rentals'] ?? 0);

    $sql = "
        SELECT
            r.rental_id,
            COALESCE(
                NULLIF(r.rental_code, ''),
                CONCAT('R-', LPAD(r.rental_id, 3, '0'))
            ) AS rental_code,

            r.booking_id,
            COALESCE(
                NULLIF(b.booking_code, ''),
                CONCAT('B-', LPAD(b.booking_id, 3, '0'))
            ) AS booking_code,

            r.actual_pickup_date,
            r.actual_return_date,
            r.rental_status,

            b.pickup_date,
            b.return_date,

            u.full_name,

            v.vehicle_name,
            v.brand,
            v.plate_number

        FROM rentals r

        INNER JOIN bookings b
            ON r.booking_id = b.booking_id

        INNER JOIN users u
            ON b.user_id = u.user_id

        INNER JOIN vehicles v
            ON b.vehicle_id = v.vehicle_id

        WHERE 1 = 1
    ";

    $params = [];

    if ($search !== '') {

        $sql .= "
            AND (
                u.full_name LIKE ?
                OR v.vehicle_name LIKE ?
                OR v.brand LIKE ?
                OR v.plate_number LIKE ?

                OR r.rental_code LIKE ?
                OR b.booking_code LIKE ?

                OR CAST(r.rental_id AS CHAR) LIKE ?
                OR CAST(b.booking_id AS CHAR) LIKE ?
            )
        ";

        $keyword = '%' . $search . '%';
        $params = array_fill(0, 8, $keyword);
    }

    if ($status !== '') {
        $sql .= " AND r.rental_status = ?";
        $params[] = $status;
    }

    $sql .= " ORDER BY r.rental_id DESC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    $rentals = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (Throwable $e) {

    $loadError = true;

    error_log(
        '[RentaGo Rentals] ' .
        date('Y-m-d H:i:s') .
        ' - ' . $e->getMessage() .
        PHP_EOL,
        3,
        __DIR__ . '/../logs/error.log'
    );
}

$userName = $_SESSION['full_name'] ?? 'Administrator';
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Rentals | RentaGo</title>

    <link rel="stylesheet" href="../assets/style.css">

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <style>
        :root {
            --gold: #d9ad58;
            --gold-light: #edc879;
            --black: #000;
            --card: #0b0b0b;
            --border: #292929;
            --sidebar-width: 250px;
        }

        * { box-sizing: border-box; }

        html, body {
            width: 100%;
            min-height: 100%;
            margin: 0;
            background: var(--black) !important;
            color: #f5f5f5;
            font-family: 'DM Sans', sans-serif;
            overflow-x: hidden;
        }

        .app-layout {
            display: flex;
            width: 100%;
            min-height: 100vh;
            background: #000 !important;
        }

        .main-content {
            display: block;
            flex: 1 1 auto;
            width: calc(100% - var(--sidebar-width)) !important;
            min-width: 0;
            min-height: 100vh;
            margin-left: var(--sidebar-width) !important;
            padding: 0 !important;
            background: #000 !important;
            overflow-x: hidden;
        }

        .rental-topbar {
            width: 100%;
            min-height: 70px;
            display: flex;
            align-items: center;
            padding: 12px 28px;
            background: #080808 !important;
            border-bottom: 1px solid #292929;
        }

        .rental-topbar > div {
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .mobile-menu-btn {
            display: none;
            width: 40px;
            height: 40px;
            align-items: center;
            justify-content: center;
            color: var(--gold);
            background: #111;
            border: 1px solid #333;
            border-radius: 9px;
            cursor: pointer;
            font-size: 16px;
        }

        .mobile-menu-btn:hover { border-color: var(--gold); }

        .rental-page {
            width: 100%;
            max-width: 1600px;
            margin: 0 auto;
            padding: 28px;
        }

        .rental-hero {
            position: relative;
            min-height: 250px;
            overflow: hidden;
            border-radius: 17px;
            margin-bottom: 25px;
            display: flex;
            align-items: center;
            padding: 35px 40px;
            background:
                linear-gradient(
                    90deg,
                    rgba(0,0,0,.98) 0%,
                    rgba(0,0,0,.86) 48%,
                    rgba(0,0,0,.25) 100%
                ),
                url('https://images.unsplash.com/photo-1492144534655-ae79c964c9d7?auto=format&fit=crop&w=1800&q=85')
                center 55% / cover no-repeat;
            border: 1px solid rgba(217,173,88,.22);
        }

        .rental-hero-content {
            max-width: 520px;
            position: relative;
            z-index: 2;
        }

        .rental-hero-label {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            color: var(--gold-light);
            font-size: 10px;
            font-weight: 800;
            letter-spacing: 2px;
            margin-bottom: 17px;
        }

        .rental-hero h2 {
            font-family: 'Manrope', sans-serif;
            font-size: clamp(26px, 3vw, 38px);
            line-height: 1.2;
            font-weight: 800;
            color: #fff;
            margin: 0 0 13px;
        }

        .rental-hero h2 span { color: var(--gold); }

        .rental-hero p {
            color: #c3c3c3;
            font-size: 12px;
            line-height: 1.8;
            max-width: 420px;
            margin: 0;
        }

        .hero-divider {
            height: 3px;
            width: 55px;
            background: var(--gold);
            margin-top: 22px;
        }

        .rental-stats {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 15px;
            margin-bottom: 24px;
        }

        .rental-stat {
            background: var(--card);
            border: 1px solid var(--border);
            border-radius: 13px;
            padding: 20px;
            min-height: 130px;
            transition: .2s;
        }

        .rental-stat:hover {
            transform: translateY(-3px);
            border-color: rgba(217,173,88,.4);
        }

        .rental-stat.total { border-top: 3px solid var(--gold); }
        .rental-stat.ongoing { border-top: 3px solid #4b91df; }
        .rental-stat.returned { border-top: 3px solid #35b88a; }
        .rental-stat.overdue { border-top: 3px solid #e36b6b; }

        .stat-top {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 8px;
            margin-bottom: 15px;
        }

        .stat-top p {
            color: #999;
            font-size: 10px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: .6px;
            margin: 0;
        }

        .stat-icon {
            width: 37px;
            height: 37px;
            flex-shrink: 0;
            border-radius: 10px;
            background: rgba(217,173,88,.1);
            color: var(--gold-light);
            display: grid;
            place-items: center;
        }

        .stat-number {
            font-family: 'Manrope', sans-serif;
            font-size: 31px;
            font-weight: 800;
            color: white;
            margin: 0;
        }

        .rental-panel {
            background: var(--card);
            border: 1px solid var(--border);
            border-radius: 14px;
            padding: 22px;
            margin-bottom: 20px;
            min-width: 0;
        }

        .panel-heading {
            display: flex;
            align-items: center;
            gap: 10px;
            color: white;
            font-size: 14px;
            font-weight: 800;
            margin-bottom: 17px;
        }

        .panel-heading i { color: var(--gold); }

        .rental-filters {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 11px;
        }

        .rental-search {
            flex: 1;
            min-width: 220px;
            position: relative;
        }

        .rental-search i {
            position: absolute;
            top: 50%;
            left: 15px;
            transform: translateY(-50%);
            color: var(--gold);
        }

        .rental-search input,
        .rental-filters select {
            height: 45px;
            width: 100%;
            background: #050505;
            border: 1px solid #383838;
            border-radius: 8px;
            color: white;
            padding: 0 14px;
            outline: none;
            font-family: inherit;
            font-size: 12px;
        }

        .rental-search input { padding-left: 42px; }
        .rental-search input::placeholder { color: #777; }

        .rental-search input:focus,
        .rental-filters select:focus {
            border-color: var(--gold);
            box-shadow: 0 0 0 3px rgba(217,173,88,.09);
        }

        .rental-select { width: 175px; }

        .rental-filters select option {
            background: #080808;
            color: white;
        }

        .gold-btn, .clear-btn {
            height: 45px;
            padding: 0 18px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            border-radius: 8px;
            text-decoration: none;
            font-family: inherit;
            font-size: 11px;
            font-weight: 800;
            cursor: pointer;
            transition: .2s;
            white-space: nowrap;
        }

        .gold-btn {
            color: #17130b;
            background: linear-gradient(135deg, #edc879, #bd8d3d);
            border: 1px solid var(--gold);
        }

        .gold-btn:hover { filter: brightness(1.1); }

        .clear-btn {
            color: #ccc;
            background: #171717;
            border: 1px solid #414141;
        }

        .clear-btn:hover {
            color: var(--gold-light);
            border-color: var(--gold);
        }

        .records-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            margin-bottom: 19px;
        }

        .records-heading h3 {
            color: white;
            font-family: 'Manrope', sans-serif;
            font-size: 17px;
            font-weight: 800;
            margin: 0 0 5px;
        }

        .records-heading p {
            color: #929292;
            font-size: 11px;
            margin: 0;
        }

        .records-total {
            color: var(--gold-light);
            border: 1px solid rgba(217,173,88,.3);
            background: rgba(217,173,88,.08);
            padding: 8px 13px;
            border-radius: 30px;
            font-size: 10px;
            font-weight: 800;
            white-space: nowrap;
        }

        .table-scroll {
            overflow-x: auto;
            overflow-y: hidden;
            width: 100%;
            max-width: 100%;
            border: 1px solid #292929;
            border-radius: 9px;
            -webkit-overflow-scrolling: touch;
        }

        .rental-table {
            width: 100%;
            min-width: 1150px;
            border-collapse: collapse;
        }

        .rental-table th {
            background: #141414;
            color: var(--gold);
            padding: 15px 12px;
            text-align: left;
            font-size: 9px;
            font-weight: 800;
            letter-spacing: .7px;
            white-space: nowrap;
            border-bottom: 1px solid #383838;
        }

        .rental-table td {
            padding: 15px 12px;
            border-bottom: 1px solid #292929;
            color: #c8c8c8;
            font-size: 11px;
            vertical-align: middle;
        }

        .rental-table tbody tr:hover {
            background: rgba(217,173,88,.045);
        }

        .rental-table tbody tr:last-child td { border-bottom: none; }

        .id-text {
            color: var(--gold-light);
            font-weight: 800;
        }

        .customer-text {
            color: #f4f4f4;
            font-weight: 700;
        }

        .vehicle-text {
            display: block;
            color: white;
            font-weight: 800;
            margin-bottom: 5px;
        }

        .plate-text {
            color: #858585;
            font-size: 10px;
        }

        .date-text {
            white-space: nowrap;
            color: #c3c3c3;
        }

        .muted-text {
            color: #737373;
            font-style: italic;
        }

        .status-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 7px 10px;
            border-radius: 30px;
            font-size: 10px;
            font-weight: 800;
            white-space: nowrap;
        }

        .status-badge.ongoing {
            color: #8fc3ff;
            background: rgba(37,99,235,.15);
        }

        .status-badge.returned {
            color: #77dfb2;
            background: rgba(5,150,105,.15);
        }

        .status-badge.overdue {
            color: #ff9696;
            background: rgba(220,38,38,.15);
        }

        .status-badge.default {
            color: #d1d5db;
            background: rgba(148,163,184,.13);
        }

        .rental-actions {
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .manage-link {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            color: var(--gold-light);
            text-decoration: none;
            font-size: 10px;
            font-weight: 800;
            white-space: nowrap;
        }

        .manage-link:hover { color: white; }

        .delete-form {
            display: inline;
            margin: 0;
        }

        .delete-btn {
            width: 34px;
            height: 34px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: 7px;
            background: rgba(220,70,70,.12);
            color: #ff8989;
            border: 1px solid rgba(220,70,70,.35);
            cursor: pointer;
            transition: .2s;
        }

        .delete-btn:hover {
            background: #d94c4c;
            color: #fff;
            border-color: #d94c4c;
        }

        .empty-state, .error-state {
            text-align: center !important;
            padding: 55px 20px !important;
        }

        .empty-state i, .error-state i {
            display: block;
            color: var(--gold);
            font-size: 33px;
            margin-bottom: 14px;
        }

        .empty-state strong, .error-state strong {
            display: block;
            color: white;
            font-size: 13px;
            margin-bottom: 7px;
        }

        .empty-state span, .error-state p {
            color: #929292;
            font-size: 11px;
        }

        .error-state i { color: #ff9696; }

        .flash-message {
            padding: 14px 17px;
            border-radius: 9px;
            font-size: 12px;
            margin-bottom: 20px;
            line-height: 1.6;
        }

        .flash-success {
            background: rgba(53,184,138,.12);
            border: 1px solid rgba(53,184,138,.35);
            color: #77dfb2;
        }

        .flash-error {
            background: rgba(220,70,70,.12);
            border: 1px solid rgba(220,70,70,.35);
            color: #ff9696;
        }

        .rental-footer {
            display: flex;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 10px;
            padding: 18px 28px;
            border-top: 1px solid #292929;
            color: #777;
            font-size: 10px;
        }

        .rental-footer p { margin: 0; }

        @media (max-width: 1100px) {
            .rental-stats {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .rental-page { padding: 22px; }
        }

        .sidebar-overlay { display: none; }

        @media (max-width: 768px) {
            .main-content {
                width: 100% !important;
                max-width: 100% !important;
                margin-left: 0 !important;
                padding: 0 !important;
            }

            .mobile-menu-btn { display: inline-flex; }

            .rental-topbar {
                min-height: 65px;
                padding: 10px 16px;
            }

            .rental-page {
                width: 100%;
                max-width: 100%;
                padding: 18px;
            }

            .sidebar {
                position: fixed !important;
                top: 0 !important;
                left: 0 !important;
                z-index: 1001 !important;
                width: 250px !important;
                max-width: 85vw !important;
                height: 100vh !important;
                transform: translateX(-100%);
                transition: transform .25s ease;
            }

            .sidebar.show { transform: translateX(0) !important; }

            .sidebar-overlay {
                position: fixed;
                inset: 0;
                z-index: 1000;
                display: block;
                visibility: hidden;
                opacity: 0;
                background: rgba(0,0,0,.68);
                transition: opacity .25s ease, visibility .25s ease;
            }

            .sidebar-overlay.show {
                visibility: visible;
                opacity: 1;
            }

            body.sidebar-open { overflow: hidden; }

            .rental-hero {
                padding: 25px;
                min-height: 220px;
            }

            .rental-hero h2 { font-size: 28px; }

            .rental-footer { padding: 18px; }
        }

        @media (max-width: 550px) {
            .rental-page { padding: 14px; }

            .rental-stats {
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 10px;
            }

            .rental-stat {
                min-width: 0;
                min-height: 112px;
                padding: 14px;
            }

            .stat-number { font-size: 25px; }

            .stat-top { margin-bottom: 12px; }
            .stat-top p { font-size: 9px; }

            .stat-icon {
                width: 32px;
                height: 32px;
            }

            .rental-hero {
                padding: 21px;
                min-height: 200px;
                background-position: 60% center;
            }

            .rental-hero h2 { font-size: 23px; }

            .rental-hero p { font-size: 11px; }

            .rental-hero-label {
                font-size: 9px;
                letter-spacing: 1.3px;
            }

            .rental-panel {
                padding: 14px;
                border-radius: 11px;
            }

            .rental-filters {
                display: flex;
                flex-direction: column;
                align-items: stretch;
                gap: 10px;
            }

            .rental-search, .rental-select {
                flex: none;
                width: 100%;
                min-width: 0;
            }

            .rental-search input, .rental-filters select {
                height: 44px;
            }

            .gold-btn, .clear-btn {
                width: 100%;
                height: 44px;
            }

            .records-heading {
                align-items: flex-start;
                flex-direction: column;
            }

            .records-heading h3 { font-size: 15px; }
            .records-total { font-size: 9px; }

            .table-scroll { border-radius: 8px; }
            .rental-table { min-width: 1100px; }

            .rental-footer {
                flex-direction: column;
                padding: 16px;
            }
        }

        @media (max-width: 380px) {
            .rental-page { padding: 10px; }
            .rental-panel { padding: 11px; }
            .rental-stat { padding: 11px; }
            .stat-number { font-size: 22px; }
            .stat-top p { font-size: 8px; }

            .rental-hero {
                padding: 17px;
                min-height: 185px;
            }

            .rental-hero h2 { font-size: 21px; }
            .rental-hero p { font-size: 10px; }
            .panel-heading { font-size: 12px; }
            .records-heading h3 { font-size: 14px; }
        }
    </style>
</head>

<body>

<div class="app-layout">

    <?php include __DIR__ . '/../includes/sidebar.php'; ?>

    <div class="sidebar-overlay" id="sidebarOverlay"></div>

    <main class="main-content">

        <header class="topbar rental-topbar">
            <div>
                <button
                    type="button"
                    id="menuToggle"
                    class="mobile-menu-btn"
                    aria-label="Open menu"
                    aria-controls="sidebar"
                    aria-expanded="false"
                >
                    <i class="fas fa-bars"></i>
                </button>
            </div>
        </header>

        <section class="rental-page">

            <?php if (!empty($_SESSION['rental_message'])): ?>
                <div class="flash-message flash-success">
                    <i class="fas fa-circle-check"></i>
                    <?= $escape($_SESSION['rental_message']) ?>
                </div>
                <?php unset($_SESSION['rental_message']); ?>
            <?php endif; ?>

            <?php if (!empty($_SESSION['rental_error'])): ?>
                <div class="flash-message flash-error">
                    <i class="fas fa-circle-exclamation"></i>
                    <?= $escape($_SESSION['rental_error']) ?>
                </div>
                <?php unset($_SESSION['rental_error']); ?>
            <?php endif; ?>

            <section class="rental-hero">
                <div class="rental-hero-content">
                    <div class="rental-hero-label">
                        <i class="fas fa-crown"></i>
                        PREMIUM RENTAL MANAGEMENT
                    </div>

                    <h2>
                        Drive Excellence.<br>
                        <span>Manage Every Rental.</span>
                    </h2>

                    <p>
                        Your central workspace for vehicle handovers,
                        active rental monitoring, and return transactions.
                    </p>

                    <div class="hero-divider"></div>
                </div>
            </section>

            <div class="rental-stats">

                <div class="rental-stat total">
                    <div class="stat-top">
                        <p>Total Rentals</p>
                        <div class="stat-icon"><i class="fas fa-car"></i></div>
                    </div>
                    <h2 class="stat-number"><?= number_format($totalRentals) ?></h2>
                </div>

                <div class="rental-stat ongoing">
                    <div class="stat-top">
                        <p>Ongoing Rentals</p>
                        <div class="stat-icon"><i class="fas fa-key"></i></div>
                    </div>
                    <h2 class="stat-number"><?= number_format($ongoingRentals) ?></h2>
                </div>

                <div class="rental-stat returned">
                    <div class="stat-top">
                        <p>Returned</p>
                        <div class="stat-icon"><i class="fas fa-check"></i></div>
                    </div>
                    <h2 class="stat-number"><?= number_format($returnedRentals) ?></h2>
                </div>

                <div class="rental-stat overdue">
                    <div class="stat-top">
                        <p>Overdue</p>
                        <div class="stat-icon"><i class="fas fa-clock"></i></div>
                    </div>
                    <h2 class="stat-number"><?= number_format($overdueRentals) ?></h2>
                </div>

            </div>

            <section class="rental-panel">

                <div class="panel-heading">
                    <i class="fas fa-search"></i>
                    Find Rental Records
                </div>

                <form method="GET" class="rental-filters">

                    <div class="rental-search">
                        <i class="fas fa-search"></i>
                        <input
                            type="text"
                            name="search"
                            placeholder="Rental ID, booking ID, customer, vehicle, or plate..."
                            value="<?= $escape($search) ?>"
                        >
                    </div>

                    <div class="rental-select">
                        <select name="status">
                            <option value="">All Rental Status</option>

                            <?php foreach ($allowedStatuses as $rentalStatus): ?>
                                <option
                                    value="<?= $escape($rentalStatus) ?>"
                                    <?= $status === $rentalStatus ? 'selected' : '' ?>
                                >
                                    <?= $escape($rentalStatus) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <button type="submit" class="gold-btn">
                        <i class="fas fa-filter"></i>
                        Search
                    </button>

                    <a href="index.php" class="clear-btn">
                        <i class="fas fa-rotate-left"></i>
                        Clear
                    </a>

                </form>

            </section>

            <section class="rental-panel">

                <div class="records-heading">
                    <div>
                        <h3>Rental Transaction Records</h3>
                        <p>Detailed overview of customer rental transactions.</p>
                    </div>

                    <span class="records-total">
                        <i class="fas fa-database"></i>
                        <?= number_format(count($rentals)) ?> RECORDS
                    </span>
                </div>

                <?php if ($loadError): ?>

                    <div class="error-state">
                        <i class="fas fa-triangle-exclamation"></i>
                        <strong>Unable to Load Rental Records</strong>
                        <p>Check your database tables and column names, then try again.</p>
                    </div>

                <?php else: ?>

                    <div class="table-scroll">

                        <table class="rental-table">

                            <thead>
                                <tr>
                                    <th>Rental ID</th>
                                    <th>Booking ID</th>
                                    <th>Customer</th>
                                    <th>Vehicle</th>
                                    <th>Scheduled Pickup</th>
                                    <th>Actual Pickup</th>
                                    <th>Scheduled Return</th>
                                    <th>Actual Return</th>
                                    <th>Status</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>

                            <tbody>

                            <?php if (!empty($rentals)): ?>

                                <?php foreach ($rentals as $rental): ?>

                                    <tr>

                                        <td>
                                            <span class="id-text">
                                                <?= $escape($rental['rental_code']) ?>
                                            </span>
                                        </td>

                                        <td>
                                            <span class="id-text">
                                                <?= $escape($rental['booking_code']) ?>
                                            </span>
                                        </td>

                                        <td>
                                            <span class="customer-text">
                                                <?= $escape($rental['full_name']) ?>
                                            </span>
                                        </td>

                                        <td>
                                            <span class="vehicle-text">
                                                <?= $escape(
                                                    trim(
                                                        ($rental['brand'] ?? '') . ' ' .
                                                        ($rental['vehicle_name'] ?? '')
                                                    )
                                                ) ?>
                                            </span>

                                            <span class="plate-text">
                                                <i class="fas fa-id-card"></i>
                                                <?= $escape($rental['plate_number']) ?>
                                            </span>
                                        </td>

                                        <td>
                                            <span class="date-text">
                                                <?= $formatDate($rental['pickup_date']) ?>
                                            </span>
                                        </td>

                                        <td>
                                            <?php if (!empty($rental['actual_pickup_date'])): ?>
                                                <span class="date-text">
                                                    <?= $formatDate($rental['actual_pickup_date']) ?>
                                                </span>
                                            <?php else: ?>
                                                <span class="muted-text">Not recorded</span>
                                            <?php endif; ?>
                                        </td>

                                        <td>
                                            <span class="date-text">
                                                <?= $formatDate($rental['return_date']) ?>
                                            </span>
                                        </td>

                                        <td>
                                            <?php if (!empty($rental['actual_return_date'])): ?>
                                                <span class="date-text">
                                                    <?= $formatDate($rental['actual_return_date']) ?>
                                                </span>
                                            <?php else: ?>
                                                <span class="muted-text">Not returned</span>
                                            <?php endif; ?>
                                        </td>

                                        <td>
                                            <span class="status-badge <?= $statusClass($rental['rental_status']) ?>">
                                                <i class="fas fa-circle" style="font-size:6px;"></i>
                                                <?= $escape($rental['rental_status']) ?>
                                            </span>
                                        </td>

                                        <td>
                                            <div class="rental-actions">

                                                <a
                                                    href="edit.php?id=<?= (int)$rental['rental_id'] ?>"
                                                    class="manage-link"
                                                >
                                                    Manage
                                                    <i class="fas fa-arrow-right"></i>
                                                </a>

                                                <?php if ($rental['rental_status'] === 'Returned'): ?>

                                                    <form
                                                        method="POST"
                                                        action="index.php"
                                                        class="delete-form"
                                                        onsubmit="return confirm('Are you sure you want to permanently delete this returned rental and its associated penalty records? This action cannot be undone.');"
                                                    >

                                                        <input
                                                            type="hidden"
                                                            name="rental_id"
                                                            value="<?= (int)$rental['rental_id'] ?>"
                                                        >

                                                        <input
                                                            type="hidden"
                                                            name="csrf_token"
                                                            value="<?= $escape($_SESSION['rental_delete_csrf']) ?>"
                                                        >

                                                        <button
                                                            type="submit"
                                                            name="delete_rental"
                                                            value="1"
                                                            class="delete-btn"
                                                            title="Delete Returned Rental"
                                                        >
                                                            <i class="fas fa-trash"></i>
                                                        </button>

                                                    </form>

                                                <?php endif; ?>

                                            </div>
                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            <?php else: ?>

                                <tr>
                                    <td colspan="10" class="empty-state">
                                        <i class="fas fa-folder-open"></i>
                                        <strong>No Rental Records Found</strong>
                                        <span>
                                            Try changing your search or selected status.
                                        </span>
                                    </td>
                                </tr>

                            <?php endif; ?>

                            </tbody>

                        </table>

                    </div>

                <?php endif; ?>

            </section>

        </section>

        <footer class="rental-footer">
            <p>© 2026 RentaGo. Vehicle Rental Management System.</p>
            <p>Designed for convenient vehicle rentals.</p>
        </footer>

    </main>

</div>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const menuToggle = document.getElementById('menuToggle');
    const sidebar = document.getElementById('sidebar');
    const overlay = document.getElementById('sidebarOverlay');

    function openSidebar() {
        if (!sidebar || !overlay) return;

        sidebar.classList.add('show');
        overlay.classList.add('show');
        document.body.classList.add('sidebar-open');

        if (menuToggle) {
            menuToggle.setAttribute('aria-expanded', 'true');
        }
    }

    function closeSidebar() {
        if (!sidebar || !overlay) return;

        sidebar.classList.remove('show');
        overlay.classList.remove('show');
        document.body.classList.remove('sidebar-open');

        if (menuToggle) {
            menuToggle.setAttribute('aria-expanded', 'false');
        }
    }

    if (menuToggle && sidebar && overlay) {

        menuToggle.addEventListener('click', function () {
            if (sidebar.classList.contains('show')) {
                closeSidebar();
            } else {
                openSidebar();
            }
        });

        overlay.addEventListener('click', closeSidebar);

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                closeSidebar();
            }
        });

        sidebar.querySelectorAll('a').forEach(function (link) {
            link.addEventListener('click', function () {
                if (window.innerWidth <= 768) {
                    closeSidebar();
                }
            });
        });

        window.addEventListener('resize', function () {
            if (window.innerWidth > 768) {
                closeSidebar();
            }
        });
    }
});
</script>

</body>
</html>
