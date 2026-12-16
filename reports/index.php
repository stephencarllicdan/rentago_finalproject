
<?php
require_once "../config/database.php";
require_once "../includes/functions.php";
require_once "../includes/auth.php";

requireLogin();

// Default date range
$defaultStart = date('Y-m-01');
$defaultEnd = date('Y-m-d');

$start_date = $_GET['start_date'] ?? $defaultStart;
$end_date = $_GET['end_date'] ?? $defaultEnd;

// Validate date range
$datePattern = '/^\d{4}-\d{2}-\d{2}$/';

$validStart = preg_match($datePattern, $start_date)
    && strtotime($start_date)
    && date('Y-m-d', strtotime($start_date)) === $start_date;

$validEnd = preg_match($datePattern, $end_date)
    && strtotime($end_date)
    && date('Y-m-d', strtotime($end_date)) === $end_date;

if (!$validStart || !$validEnd || $start_date > $end_date) {
    $start_date = $defaultStart;
    $end_date = $defaultEnd;
}

$totalRevenue = 0;
$totalRentals = 0;
$totalBookings = 0;
$totalPayments = 0;

$monthlyLabels = [];
$monthlyRevenue = [];
$bookingRecords = [];

$reportError = false;

try {
    // Total Revenue - Paid Payments Only
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(amount), 0)
        FROM payments
        WHERE payment_status = 'Paid'
        AND DATE(payment_date) BETWEEN ? AND ?
    ");
    $stmt->execute([$start_date, $end_date]);
    $totalRevenue = (float)$stmt->fetchColumn();

    // Total Rentals
    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM rentals
        WHERE DATE(created_at) BETWEEN ? AND ?
    ");
    $stmt->execute([$start_date, $end_date]);
    $totalRentals = (int)$stmt->fetchColumn();

    // Total Bookings
    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM bookings
        WHERE DATE(created_at) BETWEEN ? AND ?
    ");
    $stmt->execute([$start_date, $end_date]);
    $totalBookings = (int)$stmt->fetchColumn();

    // Total Payments
    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM payments
        WHERE DATE(payment_date) BETWEEN ? AND ?
    ");
    $stmt->execute([$start_date, $end_date]);
    $totalPayments = (int)$stmt->fetchColumn();

    // Monthly Revenue - Last 6 Months
    $stmt = $pdo->query("
        SELECT
            DATE_FORMAT(payment_date, '%b %Y') AS month_name,
            SUM(amount) AS revenue
        FROM payments
        WHERE payment_status = 'Paid'
        AND payment_date >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
        GROUP BY YEAR(payment_date), MONTH(payment_date)
        ORDER BY YEAR(payment_date), MONTH(payment_date)
    ");

    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $monthlyLabels[] = $row['month_name'];
        $monthlyRevenue[] = (float)$row['revenue'];
    }

    // Detailed Booking Records for Formal Report
    $stmt = $pdo->prepare("
        SELECT
            b.booking_id,
            b.pickup_date,
            b.return_date,
            b.total_amount,
            b.booking_status,
            u.full_name AS customer_name,
            v.vehicle_name,
            r.rental_id,
            r.rental_status,
            (
                SELECT p.payment_status
                FROM payments p
                WHERE p.booking_id = b.booking_id
                ORDER BY p.payment_date DESC, p.payment_id DESC
                LIMIT 1
            ) AS payment_status
        FROM bookings b
        LEFT JOIN users u ON b.user_id = u.user_id
        LEFT JOIN vehicles v ON b.vehicle_id = v.vehicle_id
        LEFT JOIN rentals r ON r.booking_id = b.booking_id
        WHERE DATE(b.created_at) BETWEEN ? AND ?
        ORDER BY b.created_at DESC
    ");

    $stmt->execute([$start_date, $end_date]);
    $bookingRecords = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    $reportError = true;

    error_log(
        '[' . date('Y-m-d H:i:s') . '] Reports page error: ' .
        $e->getMessage() . PHP_EOL,
        3,
        '../logs/error.log'
    );
}

function peso($amount): string
{
    return '₱' . number_format((float)$amount, 2);
}

function reportDate($date): string
{
    if (empty($date)) {
        return 'N/A';
    }

    $timestamp = strtotime($date);

    return $timestamp ? date('M d, Y', $timestamp) : 'N/A';
}

function reportStatus($status): string
{
    return !empty($status) ? ucfirst($status) : 'N/A';
}

$user = [
    'full_name' => $_SESSION['full_name'] ?? 'Administrator',
    'role' => $_SESSION['role'] ?? 'admin'
];

$isAdmin = strtolower($user['role']) === 'admin';

$generatedAt = date('M d, Y h:i A');
$generatedBy = $user['full_name'];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Reports & Analytics | RentaGo</title>

    <link rel="stylesheet" href="../assets/style.css">
    <link rel="stylesheet" href="../assets/dashboard.css">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

    <style>
        :root {
            --bg: #101010;
            --panel: #191919;
            --panel-light: #202020;
            --border: #303030;
            --gold: #d9ad58;
            --gold-light: #edc879;
            --text: #f5f5f5;
            --muted: #929292;
            --sidebar-width: 250px;
        }

        * {
            box-sizing: border-box;
        }

        html,
        body {
            margin: 0;
            min-height: 100%;
            background: var(--bg) !important;
            color: var(--text);
            font-family: 'DM Sans', sans-serif;
        }

        body {
            overflow-x: hidden;
        }

        .app-layout {
            display: flex;
            min-height: 100vh;
            width: 100%;
            background: var(--bg) !important;
        }

        .main-content {
            min-height: 100vh;
            width: calc(100% - var(--sidebar-width));
            margin-left: var(--sidebar-width);
            padding: 0;
            background: var(--bg) !important;
            flex: 1;
            min-width: 0;
        }

        .reports-page {
            width: 100%;
            max-width: 1550px;
            margin: 0 auto;
            padding: 30px 35px 45px;
        }

        /* HEADER */

        .reports-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 18px;
            margin-bottom: 24px;
        }

        .header-left {
            display: flex;
            align-items: center;
            gap: 14px;
        }

        .menu-toggle {
            display: none;
            width: 40px;
            height: 40px;
            flex-shrink: 0;
            align-items: center;
            justify-content: center;
            color: var(--gold);
            background: #191919;
            border: 1px solid var(--border);
            border-radius: 8px;
            cursor: pointer;
        }

        .reports-header h1 {
            color: var(--text);
            font-family: 'Manrope', sans-serif;
            font-size: 25px;
            font-weight: 800;
            margin: 0;
        }

        .reports-header p {
            color: var(--muted);
            font-size: 12px;
            margin-top: 6px;
        }

        .header-actions {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .system-status {
            display: flex;
            align-items: center;
            gap: 7px;
            color: #c9c9c9;
            background: #191919;
            border: 1px solid var(--border);
            border-radius: 8px;
            padding: 10px 13px;
            font-size: 10px;
            font-weight: 700;
        }

        .system-status i {
            color: var(--gold);
            font-size: 8px;
        }

        .print-btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 11px 16px;
            color: #17130b;
            background: var(--gold);
            border: 0;
            border-radius: 8px;
            font-family: inherit;
            font-size: 11px;
            font-weight: 800;
            cursor: pointer;
            transition: .2s;
        }

        .print-btn:hover {
            background: var(--gold-light);
            transform: translateY(-2px);
        }

        /* HERO */

        .reports-hero {
            position: relative;
            display: flex;
            align-items: center;
            min-height: 245px;
            padding: 35px;
            margin-bottom: 25px;
            overflow: hidden;
            border: 1px solid #38332a;
            border-radius: 16px;
            background:
                linear-gradient(
                    90deg,
                    rgba(10,10,10,.97) 0%,
                    rgba(10,10,10,.83) 48%,
                    rgba(10,10,10,.15) 100%
                ),
                url('https://images.unsplash.com/photo-1500530855697-b586d89ba3ee?w=1600&auto=format&fit=crop&q=85')
                center 55% / cover no-repeat;
        }

        .hero-content {
            max-width: 530px;
            position: relative;
            z-index: 2;
        }

        .hero-label {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            color: #e5bd70;
            background: rgba(217,173,88,.12);
            border: 1px solid rgba(217,173,88,.35);
            border-radius: 30px;
            padding: 7px 12px;
            margin-bottom: 15px;
            font-size: 9px;
            font-weight: 800;
            letter-spacing: 1.5px;
        }

        .hero-content h2 {
            color: #fff;
            font-family: 'Manrope', sans-serif;
            font-size: clamp(25px, 4vw, 35px);
            font-weight: 800;
            line-height: 1.3;
            margin: 0 0 10px;
        }

        .hero-content p {
            max-width: 420px;
            color: #c4c4c4;
            font-size: 12px;
            line-height: 1.8;
        }

        .hero-line {
            width: 55px;
            height: 4px;
            margin-top: 20px;
            border-radius: 5px;
            background: var(--gold);
        }

        /* DATE FILTER */

        .filter-panel {
            display: flex;
            justify-content: space-between;
            align-items: flex-end;
            flex-wrap: wrap;
            gap: 18px;
            padding: 21px;
            margin-bottom: 28px;
            background: var(--panel);
            border: 1px solid var(--border);
            border-radius: 13px;
        }

        .filter-title {
            color: #f2f2f2;
            font-size: 13px;
            font-weight: 800;
            margin-bottom: 14px;
        }

        .filter-title i {
            color: var(--gold);
            margin-right: 7px;
        }

        .filter-fields {
            display: flex;
            flex-wrap: wrap;
            gap: 13px;
        }

        .filter-field {
            display: flex;
            flex-direction: column;
            gap: 7px;
        }

        .filter-field label {
            color: var(--muted);
            font-size: 9px;
            font-weight: 800;
            letter-spacing: 1px;
            text-transform: uppercase;
        }

        .filter-field input {
            min-width: 175px;
            padding: 11px 13px;
            color: var(--text);
            color-scheme: dark;
            background: #111;
            border: 1px solid #383838;
            border-radius: 8px;
            outline: none;
            font-family: inherit;
            font-size: 11px;
        }

        .filter-field input:focus {
            border-color: var(--gold);
        }

        .filter-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            min-height: 40px;
            padding: 11px 18px;
            color: #17130b;
            background: var(--gold);
            border: 0;
            border-radius: 8px;
            font-family: inherit;
            font-size: 11px;
            font-weight: 800;
            cursor: pointer;
            transition: .2s;
        }

        .filter-btn:hover {
            background: var(--gold-light);
        }

        /* SECTION HEADINGS */

        .section-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            margin-bottom: 15px;
        }

        .section-heading h3 {
            color: var(--text);
            font-family: 'Manrope', sans-serif;
            font-size: 15px;
            font-weight: 800;
        }

        .section-heading span {
            color: #888;
            font-size: 10px;
        }

        /* STATISTICS */

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 15px;
            margin-bottom: 29px;
        }

        .stat-card {
            position: relative;
            overflow: hidden;
            padding: 21px;
            background: linear-gradient(145deg, #202020, #171717);
            border: 1px solid #343434;
            border-radius: 13px;
            transition: .25s;
        }

        .stat-card:hover {
            transform: translateY(-4px);
            border-color: #a8894e;
            box-shadow: 0 10px 25px rgba(0,0,0,.22);
        }

        .stat-card::after {
            content: '';
            position: absolute;
            right: -35px;
            bottom: -45px;
            width: 95px;
            height: 95px;
            border: 1px solid rgba(217,173,88,.12);
            border-radius: 50%;
            pointer-events: none;
        }

        .stat-top {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            margin-bottom: 22px;
        }

        .stat-icon {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 42px;
            height: 42px;
            color: #e4bd72;
            background: rgba(217,173,88,.12);
            border: 1px solid rgba(217,173,88,.2);
            border-radius: 10px;
            font-size: 16px;
        }

        .stat-top small {
            color: #888;
            font-size: 9px;
            font-weight: 800;
            letter-spacing: 1px;
        }

        .stat-label {
            color: #999;
            font-size: 11px;
            margin-bottom: 8px;
        }

        .stat-value {
            color: var(--text);
            font-family: 'Manrope', sans-serif;
            font-size: clamp(17px, 2vw, 24px);
            font-weight: 800;
            overflow-wrap: anywhere;
        }

        /* ANALYTICS */

        .analytics-grid {
            display: grid;
            grid-template-columns: minmax(0, 1.7fr) minmax(270px, 1fr);
            gap: 18px;
        }

        .analytics-panel {
            min-width: 0;
            padding: 23px;
            background: var(--panel);
            border: 1px solid var(--border);
            border-radius: 14px;
        }

        .panel-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            margin-bottom: 24px;
        }

        .panel-header h3 {
            color: #f2f2f2;
            font-family: 'Manrope', sans-serif;
            font-size: 13px;
            font-weight: 800;
        }

        .panel-header span {
            color: #999;
            font-size: 10px;
        }

        .panel-header span i {
            color: var(--gold);
            margin-right: 5px;
        }

        .chart-container {
            position: relative;
            height: 290px;
            width: 100%;
        }

        /* REPORT DETAILS */

        .detail-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            padding: 16px 0;
            border-bottom: 1px solid var(--border);
        }

        .detail-row:last-child {
            border-bottom: 0;
        }

        .detail-row span {
            color: var(--muted);
            font-size: 11px;
        }

        .detail-row strong {
            color: #eee;
            font-size: 11px;
            text-align: right;
        }

        .gold-text {
            color: #e4bd72 !important;
        }

        .report-note {
            display: flex;
            gap: 10px;
            padding: 13px;
            margin-top: 15px;
            color: #aaa;
            background: #111;
            border: 1px solid var(--border);
            border-radius: 8px;
            font-size: 10px;
            line-height: 1.6;
        }

        .report-note i {
            color: var(--gold);
            margin-top: 2px;
        }

        .report-error {
            padding: 14px 17px;
            margin-bottom: 20px;
            color: #ff9999;
            background: rgba(230,108,108,.1);
            border: 1px solid rgba(230,108,108,.3);
            border-radius: 9px;
            font-size: 12px;
        }

        /* FOOTER */

        .reports-footer {
            display: flex;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 10px;
            padding: 22px 0 12px;
            margin-top: 25px;
            border-top: 1px solid var(--border);
            color: #777;
            font-size: 10px;
        }

        /* FORMAL PRINT REPORT - HIDDEN ON SCREEN */

        .print-report {
            display: none;
        }

        /* SIDEBAR OVERLAY */

        .sidebar-overlay {
            display: none;
        }

        .sidebar-overlay.show {
            display: block;
            position: fixed;
            inset: 0;
            z-index: 998;
            background: rgba(0,0,0,.65);
        }

        /* RESPONSIVE */

        @media (max-width: 1150px) {
            .stats-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (max-width: 900px) {
            .main-content {
                width: 100%;
                margin-left: 0;
            }

            .reports-page {
                padding: 22px 18px 35px;
            }

            .analytics-grid {
                grid-template-columns: 1fr;
            }

            .menu-toggle {
                display: inline-flex;
            }

            #sidebar {
                position: fixed;
                top: 0;
                left: 0;
                height: 100vh;
                z-index: 999;
                transform: translateX(-100%);
                transition: transform .25s ease;
            }

            #sidebar.show {
                transform: translateX(0);
            }
        }

        @media (max-width: 600px) {
            .reports-page {
                padding: 17px 13px 28px;
            }

            .reports-header {
                align-items: flex-start;
                flex-direction: column;
            }

            .header-actions {
                width: 100%;
                justify-content: space-between;
            }

            .reports-hero {
                min-height: 220px;
                padding: 23px;
            }

            .filter-panel {
                align-items: stretch;
                padding: 17px;
            }

            .filter-fields {
                width: 100%;
            }

            .filter-field {
                flex: 1;
                min-width: 0;
            }

            .filter-field input {
                min-width: 0;
                width: 100%;
            }

            .filter-btn {
                width: 100%;
            }

            .stats-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 10px;
            }

            .stat-card {
                padding: 15px;
            }

            .stat-value {
                font-size: 16px;
            }

            .stat-top {
                margin-bottom: 17px;
            }

            .analytics-panel {
                padding: 17px;
            }

            .chart-container {
                height: 240px;
            }

            .reports-footer {
                flex-direction: column;
            }
        }

        /* PRINT */

        @media print {

            @page {
                size: A4 landscape;
                margin: 12mm;
            }

            html,
            body {
                width: 100% !important;
                min-height: 0 !important;
                margin: 0 !important;
                padding: 0 !important;
                background: #ffffff !important;
                color: #111111 !important;
                font-family: Arial, Helvetica, sans-serif !important;
                print-color-adjust: exact !important;
                -webkit-print-color-adjust: exact !important;
            }

            body {
                overflow: visible !important;
            }

            .app-layout,
            .main-content {
                display: block !important;
                width: 100% !important;
                min-height: 0 !important;
                margin: 0 !important;
                padding: 0 !important;
                background: #ffffff !important;
            }

            #sidebar,
            .sidebar,
            .sidebar-overlay,
            .reports-page {
                display: none !important;
            }

            .print-report {
                display: block !important;
                width: 100% !important;
                margin: 0 !important;
                padding: 0 !important;
                background: #ffffff !important;
                color: #111111 !important;
                font-family: Arial, Helvetica, sans-serif !important;
                font-size: 10px !important;
                line-height: 1.45 !important;
            }

            .print-report * {
                color: #111111 !important;
                opacity: 1 !important;
                text-shadow: none !important;
                box-shadow: none !important;
            }

            .print-report h1 {
                margin: 0 0 5px !important;
                font-size: 23px !important;
                font-weight: 800 !important;
                text-align: center !important;
            }

            .print-report .print-subtitle {
                margin: 3px 0 !important;
                font-size: 11px !important;
                font-weight: 600 !important;
                text-align: center !important;
            }

            .print-report .print-period {
                margin: 5px 0 22px !important;
                font-size: 10px !important;
                text-align: center !important;
            }

            .print-report h2 {
                margin: 20px 0 10px !important;
                padding-bottom: 7px !important;
                border-bottom: 2px solid #222222 !important;
                font-size: 13px !important;
                font-weight: 800 !important;
                page-break-after: avoid !important;
            }

            .print-summary {
                display: grid !important;
                grid-template-columns: repeat(4, 1fr) !important;
                gap: 10px !important;
                margin: 10px 0 20px !important;
            }

            .print-summary div {
                padding: 12px !important;
                border: 1px solid #555555 !important;
                background: #ffffff !important;
                break-inside: avoid !important;
            }

            .print-summary span {
                display: block !important;
                margin-bottom: 7px !important;
                color: #333333 !important;
                font-size: 10px !important;
                font-weight: 600 !important;
            }

            .print-summary strong {
                color: #000000 !important;
                font-size: 15px !important;
                font-weight: 800 !important;
            }

            .print-table {
                width: 100% !important;
                border-collapse: collapse !important;
                table-layout: auto !important;
                background: #ffffff !important;
                font-size: 9px !important;
            }

            .print-table thead {
                display: table-header-group !important;
            }

            .print-table tr {
                page-break-inside: avoid !important;
                break-inside: avoid !important;
            }

            .print-table th,
            .print-table td {
                padding: 8px 6px !important;
                border: 1px solid #555555 !important;
                color: #111111 !important;
                background: #ffffff !important;
                font-size: 9px !important;
                font-weight: 500 !important;
                text-align: left !important;
                vertical-align: middle !important;
                white-space: normal !important;
            }

            .print-table th {
                background: #e8e8e8 !important;
                color: #000000 !important;
                font-weight: 800 !important;
            }

            .print-report p {
                color: #222222 !important;
                font-size: 10px !important;
                line-height: 1.6 !important;
            }

            .print-footer {
                display: flex !important;
                justify-content: space-between !important;
                gap: 15px !important;
                margin-top: 35px !important;
                padding-top: 10px !important;
                border-top: 1px solid #555555 !important;
                color: #222222 !important;
                font-size: 9px !important;
            }
        }
    </style>
</head>

<body>

<div class="app-layout">

    <?php include "../includes/sidebar.php"; ?>

    <div class="sidebar-overlay" id="sidebarOverlay"></div>

    <main class="main-content">

        <!-- NORMAL DASHBOARD REPORT -->

        <div class="reports-page">

            <header class="reports-header">

                <div class="header-left">

                    <button
                        type="button"
                        class="menu-toggle"
                        id="menuToggle"
                        aria-label="Open menu"
                    >
                        <i class="fa-solid fa-bars"></i>
                    </button>

                    <div>
                        <h1>Reports & Analytics</h1>
                        <p>Business performance and rental insights</p>
                    </div>

                </div>

                <div class="header-actions">

                    <div class="system-status">
                        <i class="fa-solid fa-circle"></i>
                        System Online
                    </div>

                    <button
                        type="button"
                        class="print-btn"
                        onclick="window.print()"
                    >
                        <i class="fa-solid fa-print"></i>
                        Print Report
                    </button>

                </div>

            </header>

            <?php if ($reportError): ?>
                <div class="report-error">
                    <i class="fa-solid fa-circle-exclamation"></i>
                    Some report information could not be loaded.
                    Check your database connection and error log.
                </div>
            <?php endif; ?>

            <section class="reports-hero">

                <div class="hero-content">

                    <span class="hero-label">
                        <i class="fa-solid fa-chart-line"></i>
                        RENTAGO BUSINESS INTELLIGENCE
                    </span>

                    <h2>Drive Your Business Forward.</h2>

                    <p>
                        Monitor your rental performance, track revenue,
                        and understand your business growth through
                        RentaGo reports and analytics.
                    </p>

                    <div class="hero-line"></div>

                </div>

            </section>

            <!-- DATE FILTER -->

            <form method="GET" class="filter-panel">

                <div>
                    <div class="filter-title">
                        <i class="fa-solid fa-calendar-days"></i>
                        Report Date Range
                    </div>

                    <div class="filter-fields">

                        <div class="filter-field">
                            <label for="start_date">From</label>

                            <input
                                type="date"
                                id="start_date"
                                name="start_date"
                                value="<?= htmlspecialchars($start_date, ENT_QUOTES, 'UTF-8') ?>"
                                max="<?= htmlspecialchars($end_date, ENT_QUOTES, 'UTF-8') ?>"
                                required
                            >
                        </div>

                        <div class="filter-field">
                            <label for="end_date">To</label>

                            <input
                                type="date"
                                id="end_date"
                                name="end_date"
                                value="<?= htmlspecialchars($end_date, ENT_QUOTES, 'UTF-8') ?>"
                                min="<?= htmlspecialchars($start_date, ENT_QUOTES, 'UTF-8') ?>"
                                max="<?= date('Y-m-d') ?>"
                                required
                            >
                        </div>

                    </div>
                </div>

                <button type="submit" class="filter-btn">
                    <i class="fa-solid fa-filter"></i>
                    Generate Report
                </button>

            </form>

            <!-- BUSINESS OVERVIEW -->

            <div class="section-heading">

                <h3>Business Overview</h3>

                <span>
                    <?= reportDate($start_date) ?>
                    -
                    <?= reportDate($end_date) ?>
                </span>

            </div>

            <section class="stats-grid">

                <div class="stat-card">

                    <div class="stat-top">
                        <div class="stat-icon">
                            <i class="fa-solid fa-peso-sign"></i>
                        </div>

                        <small>REVENUE</small>
                    </div>

                    <div class="stat-label">Total Revenue</div>

                    <div class="stat-value">
                        <?= peso($totalRevenue) ?>
                    </div>

                </div>

                <div class="stat-card">

                    <div class="stat-top">
                        <div class="stat-icon">
                            <i class="fa-solid fa-car-side"></i>
                        </div>

                        <small>RENTALS</small>
                    </div>

                    <div class="stat-label">Total Rentals</div>

                    <div class="stat-value">
                        <?= number_format($totalRentals) ?>
                    </div>

                </div>

                <div class="stat-card">

                    <div class="stat-top">
                        <div class="stat-icon">
                            <i class="fa-solid fa-calendar-check"></i>
                        </div>

                        <small>BOOKINGS</small>
                    </div>

                    <div class="stat-label">Total Bookings</div>

                    <div class="stat-value">
                        <?= number_format($totalBookings) ?>
                    </div>

                </div>

                <div class="stat-card">

                    <div class="stat-top">
                        <div class="stat-icon">
                            <i class="fa-solid fa-credit-card"></i>
                        </div>

                        <small>PAYMENTS</small>
                    </div>

                    <div class="stat-label">Total Payments</div>

                    <div class="stat-value">
                        <?= number_format($totalPayments) ?>
                    </div>

                </div>

            </section>

            <!-- ANALYTICS -->

            <div class="section-heading">
                <h3>Performance Analytics</h3>
                <span>Revenue monitoring</span>
            </div>

            <section class="analytics-grid">

                <div class="analytics-panel">

                    <div class="panel-header">

                        <h3>Monthly Revenue Performance</h3>

                        <span>
                            <i class="fa-solid fa-circle"></i>
                            Revenue
                        </span>

                    </div>

                    <div class="chart-container">
                        <canvas id="revenueChart"></canvas>
                    </div>

                </div>

                <div class="analytics-panel">

                    <div class="panel-header">

                        <h3>Report Information</h3>

                        <span class="gold-text">
                            <i class="fa-solid fa-file-invoice"></i>
                        </span>

                    </div>

                    <div class="detail-row">
                        <span>Report Type</span>
                        <strong>Business Report</strong>
                    </div>

                    <div class="detail-row">
                        <span>Start Date</span>
                        <strong><?= reportDate($start_date) ?></strong>
                    </div>

                    <div class="detail-row">
                        <span>End Date</span>
                        <strong><?= reportDate($end_date) ?></strong>
                    </div>

                    <div class="detail-row">
                        <span>Total Revenue</span>
                        <strong class="gold-text"><?= peso($totalRevenue) ?></strong>
                    </div>

                    <div class="detail-row">
                        <span>Total Payments</span>
                        <strong><?= number_format($totalPayments) ?></strong>
                    </div>

                    <div class="detail-row">
                        <span>Generated On</span>
                        <strong><?= date('M d, Y') ?></strong>
                    </div>

                    <div class="report-note">

                        <i class="fa-solid fa-circle-info"></i>

                        <span>
                            The revenue chart displays monthly paid-payment
                            totals for the last six months. The summary
                            cards use your selected date range.
                        </span>

                    </div>

                </div>

            </section>

            <footer class="reports-footer">

                <span>
                    RentaGo Vehicle Rental Management System
                    &copy; <?= date('Y') ?>
                </span>

                <span>
                    Business Reports & Analytics
                </span>

            </footer>

        </div>

        <!-- FORMAL PRINT REPORT -->

        <section class="print-report">

            <header class="print-header">

                <h1>RENTA GO</h1>

                <p class="print-subtitle">
                    Vehicle Rental Management System
                </p>

                <p class="print-subtitle">
                    BUSINESS PERFORMANCE REPORT
                </p>

                <p class="print-period">
                    Reporting Period:
                    <?= reportDate($start_date) ?>
                    to
                    <?= reportDate($end_date) ?>
                </p>

            </header>

            <!-- BUSINESS SUMMARY -->

            <h2>1. Business Summary</h2>

            <div class="print-summary">

                <div>
                    <span>Total Revenue</span>
                    <strong><?= peso($totalRevenue) ?></strong>
                </div>

                <div>
                    <span>Total Rentals</span>
                    <strong><?= number_format($totalRentals) ?></strong>
                </div>

                <div>
                    <span>Total Bookings</span>
                    <strong><?= number_format($totalBookings) ?></strong>
                </div>

                <div>
                    <span>Total Payments</span>
                    <strong><?= number_format($totalPayments) ?></strong>
                </div>

            </div>

            <!-- DETAILED BOOKING RECORDS -->

            <h2>2. Detailed Booking Records</h2>

            <table class="print-table">

                <thead>
                    <tr>
                        <th>Booking ID</th>
                        <th>Rental ID</th>
                        <th>Customer</th>
                        <th>Vehicle</th>
                        <th>Pickup Date</th>
                        <th>Return Date</th>
                        <th>Amount</th>
                        <th>Booking Status</th>
                        <th>Rental Status</th>
                        <th>Payment Status</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if (!empty($bookingRecords)): ?>

                        <?php foreach ($bookingRecords as $record): ?>

                            <tr>

                                <td>
                                    <?= 'B' . str_pad((string)$record['booking_id'], 3, '0', STR_PAD_LEFT) ?>
                                </td>

                                <td>
                                    <?php if (!empty($record['rental_id'])): ?>
                                        <?= 'R' . str_pad((string)$record['rental_id'], 3, '0', STR_PAD_LEFT) ?>
                                    <?php else: ?>
                                        N/A
                                    <?php endif; ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars($record['customer_name'] ?? 'N/A', ENT_QUOTES, 'UTF-8') ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars($record['vehicle_name'] ?? 'N/A', ENT_QUOTES, 'UTF-8') ?>
                                </td>

                                <td>
                                    <?= reportDate($record['pickup_date']) ?>
                                </td>

                                <td>
                                    <?= reportDate($record['return_date']) ?>
                                </td>

                                <td>
                                    <?= peso($record['total_amount'] ?? 0) ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars(reportStatus($record['booking_status']), ENT_QUOTES, 'UTF-8') ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars(reportStatus($record['rental_status']), ENT_QUOTES, 'UTF-8') ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars(reportStatus($record['payment_status']), ENT_QUOTES, 'UTF-8') ?>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="10" style="text-align:center;">
                                No booking records found for the selected date range.
                            </td>
                        </tr>

                    <?php endif; ?>

                </tbody>

            </table>

            <!-- REPORT NOTES -->

            <h2>3. Report Notes</h2>

            <p>
                Total revenue represents payments with a Paid status
                within the selected payment date range. Total bookings
                and rentals are counted using their respective creation
                dates. Detailed booking records are based on booking
                creation dates.
            </p>

            <p>
                This report is generated from the records stored in
                the RentaGo Vehicle Rental Management System.
                All amounts are displayed in Philippine Peso (PHP).
            </p>

            <!-- PRINT FOOTER -->

            <footer class="print-footer">

                <span>
                    Generated by: <?= htmlspecialchars($generatedBy, ENT_QUOTES, 'UTF-8') ?>
                </span>

                <span>
                    Generated on: <?= htmlspecialchars($generatedAt, ENT_QUOTES, 'UTF-8') ?>
                </span>

            </footer>

        </section>

    </main>

</div>

<script>
document.addEventListener('DOMContentLoaded', function () {

    // MOBILE SIDEBAR
    const menuToggle = document.getElementById('menuToggle');
    const sidebar = document.getElementById('sidebar');
    const overlay = document.getElementById('sidebarOverlay');

    function closeSidebar() {
        if (sidebar) sidebar.classList.remove('show');
        if (overlay) overlay.classList.remove('show');
    }

    if (menuToggle && sidebar && overlay) {

        menuToggle.addEventListener('click', function () {
            sidebar.classList.toggle('show');
            overlay.classList.toggle('show');
        });

        overlay.addEventListener('click', closeSidebar);

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                closeSidebar();
            }
        });

        window.addEventListener('resize', function () {
            if (window.innerWidth > 900) {
                closeSidebar();
            }
        });
    }

    // REVENUE CHART
    const labels = <?= json_encode($monthlyLabels) ?>;
    const revenue = <?= json_encode($monthlyRevenue) ?>;

    const chartElement = document.getElementById('revenueChart');

    if (chartElement && typeof Chart !== 'undefined') {

        new Chart(chartElement, {
            type: 'bar',

            data: {
                labels: labels,

                datasets: [{
                    label: 'Revenue',
                    data: revenue,
                    backgroundColor: '#d9ad58',
                    hoverBackgroundColor: '#edc879',
                    borderRadius: 6,
                    maxBarThickness: 42
                }]
            },

            options: {
                responsive: true,
                maintainAspectRatio: false,

                plugins: {
                    legend: {
                        display: false
                    },

                    tooltip: {
                        backgroundColor: '#101010',
                        titleColor: '#ffffff',
                        bodyColor: '#e4bd72',
                        borderColor: '#383838',
                        borderWidth: 1,
                        padding: 13,

                        callbacks: {
                            label: function(context) {
                                return ' ₱' + Number(context.raw).toLocaleString('en-PH', {
                                    minimumFractionDigits: 2,
                                    maximumFractionDigits: 2
                                });
                            }
                        }
                    }
                },

                scales: {
                    x: {
                        grid: {
                            display: false
                        },

                        ticks: {
                            color: '#929292'
                        },

                        border: {
                            color: '#383838'
                        }
                    },

                    y: {
                        beginAtZero: true,

                        grid: {
                            color: '#303030'
                        },

                        ticks: {
                            color: '#929292',

                            callback: function(value) {
                                return '₱' + Number(value).toLocaleString('en-PH');
                            }
                        },

                        border: {
                            display: false
                        }
                    }
                }
            }
        });
    }

    // DATE FILTER
    const startInput = document.getElementById('start_date');
    const endInput = document.getElementById('end_date');

    if (startInput && endInput) {

        startInput.addEventListener('change', function () {
            endInput.min = this.value;

            if (endInput.value && endInput.value < this.value) {
                endInput.value = this.value;
            }
        });

        endInput.addEventListener('change', function () {
            startInput.max = this.value;

            if (startInput.value && startInput.value > this.value) {
                startInput.value = this.value;
            }
        });
    }

});
</script>

</body>
</html>