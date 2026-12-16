
<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

requireAdmin();

$user = [
    'full_name' => $_SESSION['full_name'] ?? 'Administrator',
    'role' => $_SESSION['role'] ?? 'admin'
];

$isAdmin = true;

/* CSRF TOKEN */
if (empty($_SESSION['booking_delete_csrf'])) {
    $_SESSION['booking_delete_csrf'] = bin2hex(random_bytes(32));
}

$deleteCsrfToken = $_SESSION['booking_delete_csrf'];

/* FLASH MESSAGES */
$successMessage = $_SESSION['booking_message'] ?? '';
$errorMessage = $_SESSION['booking_error'] ?? '';

unset($_SESSION['booking_message'], $_SESSION['booking_error']);

/* ALLOWED STATUSES */
$allowedStatuses = [
    'Pending',
    'Approved',
    'Rejected',
    'Cancelled',
    'Completed'
];

/* SEARCH AND FILTER */
$search = trim($_GET['search'] ?? '');
$status = trim($_GET['status'] ?? '');

if ($status !== '' && !in_array($status, $allowedStatuses, true)) {
    $status = '';
}

/* ESCAPE OUTPUT */
function bookingEscape($value): string
{
    return htmlspecialchars(
        (string)($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

/* BOOKING STATISTICS */
try {
    $statsStmt = $pdo->query("
        SELECT
            COUNT(*) AS total,
            SUM(booking_status = 'Pending') AS pending,
            SUM(booking_status = 'Approved') AS approved,
            SUM(booking_status = 'Rejected') AS rejected,
            SUM(booking_status = 'Completed') AS completed
        FROM bookings
    ");

    $stats = $statsStmt->fetch(PDO::FETCH_ASSOC) ?: [];

} catch (PDOException $e) {
    error_log("Booking statistics error: " . $e->getMessage());
    $stats = [];
}

$totalBookings = (int)($stats['total'] ?? 0);
$pendingBookings = (int)($stats['pending'] ?? 0);
$approvedBookings = (int)($stats['approved'] ?? 0);
$rejectedBookings = (int)($stats['rejected'] ?? 0);
$completedBookings = (int)($stats['completed'] ?? 0);

/* FETCH BOOKINGS */
$pageError = '';

try {
    $sql = "
        SELECT
            b.booking_id,
            b.booking_code,
            b.user_id,
            b.vehicle_id,
            b.pickup_date,
            b.return_date,
            b.pickup_location,
            b.total_days,
            b.total_amount,
            b.booking_status,
            b.created_at,

            u.full_name,
            u.email,
            u.phone,

            v.vehicle_name,
            v.brand,
            v.model

        FROM bookings b

        LEFT JOIN users u
            ON b.user_id = u.user_id

        LEFT JOIN vehicles v
            ON b.vehicle_id = v.vehicle_id

        WHERE 1=1
    ";

    $params = [];

    if ($search !== '') {
        $sql .= "
            AND (
                b.booking_code LIKE ?
                OR CAST(b.booking_id AS CHAR) LIKE ?
                OR u.full_name LIKE ?
                OR u.email LIKE ?
                OR u.phone LIKE ?
                OR v.vehicle_name LIKE ?
                OR v.brand LIKE ?
                OR v.model LIKE ?
            )
        ";

        $keyword = "%{$search}%";

        $params = [
            $keyword,
            $keyword,
            $keyword,
            $keyword,
            $keyword,
            $keyword,
            $keyword,
            $keyword
        ];
    }

    if ($status !== '') {
        $sql .= " AND b.booking_status = ?";
        $params[] = $status;
    }

    $sql .= " ORDER BY b.created_at DESC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    $bookings = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    error_log("Bookings loading error: " . $e->getMessage());

    $bookings = [];
    $pageError = "Unable to load booking records. Please try again.";
}

$displayedBookings = count($bookings);
?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Bookings | RentaGo</title>

    <link rel="stylesheet" href="../assets/style.css">

    <link rel="stylesheet"
        href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700;800&display=swap"
        rel="stylesheet">

    <style>

        * {
            box-sizing: border-box;
        }

        html,
        body {
            background: #101010 !important;
            color: #f5f5f5;
            max-width: 100%;
            overflow-x: hidden;
        }

        .app-layout {
            min-height: 100vh;
            width: 100%;
            background: #101010;
            overflow-x: hidden;
        }

        .main-content {
            min-width: 0;
            width: 100%;
            background: #101010 !important;
            overflow-x: hidden;
        }

        .booking-page {
            display: flex;
            flex-direction: column;
            gap: 23px;
            padding: 0 25px 25px;
            width: 100%;
            min-width: 0;
        }

        /* TOPBAR */

        .topbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            padding: 20px 25px;
            margin-bottom: 25px;
            background: #080808;
            border-bottom: 1px solid #292929;
        }

        .topbar h1 {
            margin-top: 5px;
            color: #fff;
            font-family: 'Manrope', sans-serif;
            font-size: 21px;
            font-weight: 800;
        }

        .breadcrumb {
            color: #888;
            font-size: 10px;
        }

        .topbar-right {
            display: flex;
            align-items: center;
            gap: 22px;
        }

        .today-label {
            color: #70dba8;
            font-size: 10px;
            font-weight: 700;
        }

        .today-label span {
            color: #70dba8;
        }

        .topbar-user {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .topbar-user strong {
            display: block;
            color: #eee;
            font-size: 11px;
        }

        .topbar-user small {
            color: #999;
            font-size: 9px;
        }

        .small-avatar {
            display: grid;
            place-items: center;
            width: 34px;
            height: 34px;
            border-radius: 50%;
            background: #d5ad65;
            color: #111;
            font-weight: 800;
        }

        .mobile-menu-btn {
            display: none;
            width: 38px;
            height: 38px;
            border: 1px solid #333;
            border-radius: 8px;
            background: #181818;
            color: #d5ad65;
            cursor: pointer;
        }

        /* HERO */

        .booking-hero {
            position: relative;
            min-height: 225px;
            display: flex;
            align-items: center;
            padding: 35px 38px;
            overflow: hidden;
            border: 1px solid #373128;
            border-radius: 16px;
            background:
                linear-gradient(
                    90deg,
                    rgba(10,10,10,.98) 0%,
                    rgba(10,10,10,.87) 48%,
                    rgba(10,10,10,.25) 100%
                ),
                url('https://images.unsplash.com/photo-1485291571150-772bcfc10da5?w=1600&auto=format&fit=crop&q=85')
                center 55% / cover no-repeat;
        }

        .booking-hero-content {
            position: relative;
            z-index: 2;
            max-width: 520px;
        }

        .hero-label {
            display: flex;
            align-items: center;
            gap: 9px;
            margin-bottom: 13px;
            color: #edc879;
            font-size: 10px;
            font-weight: 800;
            letter-spacing: 2px;
        }

        .booking-hero h2 {
            color: #fff;
            font-family: 'Manrope', sans-serif;
            font-size: clamp(27px, 3vw, 37px);
            font-weight: 800;
            letter-spacing: -1.3px;
            line-height: 1.2;
        }

        .booking-hero h2 span {
            color: #d9ad58;
        }

        .booking-hero p {
            max-width: 420px;
            margin-top: 12px;
            color: #b5b5b5;
            font-size: 12px;
            line-height: 1.8;
        }

        /* SECTION HEADER */

        .section-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
        }

        .section-heading h2 {
            color: #f5f5f5;
            font-family: 'Manrope', sans-serif;
            font-size: 19px;
            font-weight: 800;
        }

        .section-heading p {
            margin-top: 5px;
            color: #929292;
            font-size: 11px;
        }

        .section-tag {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 9px 12px;
            border: 1px solid rgba(217,173,88,.25);
            border-radius: 7px;
            background: rgba(217,173,88,.08);
            color: #edc879;
            font-size: 9px;
            font-weight: 800;
            letter-spacing: 1px;
            white-space: nowrap;
        }

        .section-tag i {
            font-size: 8px;
        }

        /* STATISTICS */

        .booking-stats {
            display: grid;
            grid-template-columns: repeat(5, minmax(0, 1fr));
            gap: 15px;
        }

        .booking-stat {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            min-height: 120px;
            padding: 19px;
            background: #191919;
            border: 1px solid #303030;
            border-radius: 13px;
            transition: .2s ease;
        }

        .booking-stat:hover {
            border-color: rgba(217,173,88,.45);
            transform: translateY(-3px);
        }

        .stat-label {
            color: #999;
            font-size: 10px;
            font-weight: 600;
        }

        .stat-value {
            margin-top: 8px;
            color: #edc879;
            font-family: 'Manrope', sans-serif;
            font-size: 28px;
            font-weight: 800;
        }

        .stat-description {
            display: block;
            margin-top: 4px;
            color: #777;
            font-size: 9px;
        }

        .stat-icon {
            width: 42px;
            height: 42px;
            flex-shrink: 0;
            display: grid;
            place-items: center;
            border: 1px solid rgba(217,173,88,.2);
            border-radius: 12px;
            background: rgba(217,173,88,.11);
            color: #edc879;
            font-size: 16px;
        }

        /* MAIN PANEL */

        .booking-panel {
            padding: 23px;
            background: #181818;
            border: 1px solid #303030;
            border-radius: 14px;
            box-shadow: 0 5px 20px rgba(0,0,0,.16);
        }

        .panel-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            margin-bottom: 20px;
        }

        .panel-heading h2 {
            color: #f5f5f5;
            font-family: 'Manrope', sans-serif;
            font-size: 16px;
            font-weight: 800;
        }

        .panel-heading h2 i {
            margin-right: 8px;
            color: #d9ad58;
        }

        .panel-heading p {
            margin-top: 5px;
            color: #888;
            font-size: 10px;
        }

        .booking-count {
            padding: 8px 12px;
            border: 1px solid rgba(217,173,88,.2);
            border-radius: 7px;
            background: rgba(217,173,88,.08);
            color: #edc879;
            font-size: 10px;
            font-weight: 800;
            white-space: nowrap;
        }

        /* TOOLBAR */

        .booking-toolbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
            margin-bottom: 19px;
        }

        .booking-search {
            display: flex;
            align-items: center;
            gap: 9px;
            flex: 1;
            flex-wrap: wrap;
            max-width: 650px;
        }

        .search-input-wrap {
            position: relative;
            flex: 1;
            min-width: 180px;
        }

        .search-input-wrap i {
            position: absolute;
            top: 50%;
            left: 13px;
            transform: translateY(-50%);
            color: #888;
            font-size: 12px;
        }

        .booking-search input,
        .booking-search select {
            width: 100%;
            min-width: 0;
            padding: 12px 13px;
            border: 1px solid #383838;
            border-radius: 8px;
            outline: none;
            background: #222;
            color: #f5f5f5;
            font-family: inherit;
            font-size: 11px;
        }

        .booking-search input {
            padding-left: 36px;
        }

        .booking-search select {
            width: 155px;
            cursor: pointer;
        }

        .booking-search input:focus,
        .booking-search select:focus {
            border-color: #d9ad58;
            box-shadow: 0 0 0 3px rgba(217,173,88,.09);
        }

        .booking-search input::placeholder {
            color: #777;
        }

        .booking-search select option {
            background: #222;
            color: #fff;
        }

        .gold-btn,
        .reset-btn {
            display: inline-flex;
            justify-content: center;
            align-items: center;
            gap: 8px;
            padding: 12px 16px;
            border-radius: 8px;
            font-size: 11px;
            font-weight: 800;
            text-decoration: none;
            white-space: nowrap;
            cursor: pointer;
            transition: .2s;
        }

        .gold-btn {
            border: 1px solid #d9ad58;
            background: linear-gradient(135deg, #edc879, #bd8d3d);
            color: #17130b;
        }

        .gold-btn:hover {
            filter: brightness(1.1);
            transform: translateY(-1px);
        }

        .reset-btn {
            border: 1px solid #414141;
            background: #252525;
            color: #ccc;
        }

        .reset-btn:hover {
            border-color: #d9ad58;
            color: #edc879;
        }

        /* TABLE */

        .table-wrapper {
            width: 100%;
            overflow-x: auto;
            border: 1px solid #303030;
            border-radius: 10px;
            -webkit-overflow-scrolling: touch;
        }

        .booking-table {
            width: 100%;
            min-width: 950px;
            border-collapse: collapse;
        }

        .booking-table th {
            padding: 15px 14px;
            background: #222;
            color: #aaa;
            font-size: 9px;
            font-weight: 800;
            letter-spacing: .8px;
            text-align: left;
            white-space: nowrap;
        }

        .booking-table td {
            padding: 16px 14px;
            border-bottom: 1px solid #303030;
            color: #bbb;
            font-size: 11px;
            vertical-align: middle;
        }

        .booking-table tbody tr {
            transition: background .2s;
        }

        .booking-table tbody tr:hover {
            background: rgba(217,173,88,.045);
        }

        .booking-table tbody tr:last-child td {
            border-bottom: none;
        }

        .booking-id {
            color: #d9ad58 !important;
            font-weight: 800;
            white-space: nowrap;
        }

        .customer-name,
        .vehicle-name {
            display: block;
            color: #f2f2f2;
            font-size: 11px;
            font-weight: 800;
            margin-bottom: 5px;
        }

        .customer-email,
        .vehicle-details {
            display: block;
            color: #888;
            font-size: 9px;
        }

        .booking-date {
            color: #bbb;
            white-space: nowrap;
        }

        .booking-amount {
            color: #e8c477 !important;
            font-weight: 800;
            white-space: nowrap;
        }

        /* STATUS */

        .status-badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            min-width: 80px;
            padding: 7px 11px;
            border: 1px solid transparent;
            border-radius: 20px;
            font-size: 9px;
            font-weight: 800;
            white-space: nowrap;
        }

        .status-pending {
            color: #edc879;
            background: rgba(217,173,88,.11);
            border-color: rgba(217,173,88,.22);
        }

        .status-approved {
            color: #70dba8;
            background: rgba(22,163,106,.12);
            border-color: rgba(22,163,106,.25);
        }

        .status-rejected,
        .status-cancelled {
            color: #ff9292;
            background: rgba(220,76,76,.12);
            border-color: rgba(220,76,76,.25);
        }

        .status-completed {
            color: #8dbdff;
            background: rgba(80,140,220,.12);
            border-color: rgba(80,140,220,.25);
        }

        /* ACTION BUTTONS */

        .action-buttons {
            display: flex;
            align-items: center;
            gap: 7px;
        }

        .manage-btn {
            display: inline-flex;
            justify-content: center;
            align-items: center;
            gap: 7px;
            padding: 9px 12px;
            border: 1px solid rgba(217,173,88,.2);
            border-radius: 7px;
            background: rgba(217,173,88,.12);
            color: #edc879;
            font-size: 10px;
            font-weight: 800;
            text-decoration: none;
            white-space: nowrap;
            transition: .2s;
        }

        .manage-btn:hover {
            background: #d9ad58;
            color: #17130b;
        }

        .delete-btn {
            display: inline-flex;
            justify-content: center;
            align-items: center;
            gap: 7px;
            padding: 9px 12px;
            border: 1px solid rgba(220,76,76,.3);
            border-radius: 7px;
            background: rgba(220,76,76,.10);
            color: #ff9292;
            font-size: 10px;
            font-weight: 800;
            cursor: pointer;
            white-space: nowrap;
            transition: .2s;
        }

        .delete-btn:hover {
            background: #dc4c4c;
            color: #fff;
        }

        .delete-form {
            margin: 0;
        }

        /* EMPTY STATE */

        .empty-state {
            padding: 55px 15px !important;
            text-align: center;
            color: #888 !important;
        }

        .empty-state i {
            display: block;
            margin-bottom: 13px;
            color: #d9ad58;
            font-size: 29px;
        }

        .empty-state strong {
            display: block;
            margin-bottom: 6px;
            color: #ddd;
            font-size: 13px;
        }

        .empty-state span {
            color: #888;
            font-size: 10px;
        }

        /* ALERTS */

        .booking-error,
        .booking-success {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 14px 17px;
            border-radius: 9px;
            font-size: 11px;
        }

        .booking-error {
            border: 1px solid rgba(220,76,76,.3);
            background: rgba(220,76,76,.13);
            color: #ff9292;
        }

        .booking-success {
            border: 1px solid rgba(22,163,106,.3);
            background: rgba(22,163,106,.12);
            color: #70dba8;
        }

        /* FOOTER */

        .footer-note {
            display: flex;
            align-items: center;
            gap: 8px;
            color: #777;
            font-size: 10px;
        }

        .footer-note i {
            color: #d9ad58;
        }

        .main-footer {
            display: flex;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 10px;
            padding: 20px 25px;
            border-top: 1px solid #292929;
            color: #777;
            font-size: 10px;
        }

        /* TABLET RESPONSIVE */

        @media (max-width: 1200px) {
            .booking-stats {
                grid-template-columns: repeat(3, minmax(0, 1fr));
            }
        }

        @media (max-width: 900px) {
            .booking-page {
                padding-left: 18px;
                padding-right: 18px;
            }

            .booking-hero {
                min-height: 205px;
                padding: 28px;
            }

            .booking-panel {
                padding: 18px;
            }

            .booking-stats {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .booking-stat:last-child {
                grid-column: span 2;
            }
        }

        /* MOBILE RESPONSIVE */

        @media (max-width: 700px) {

            .main-content {
                margin-left: 0 !important;
                width: 100% !important;
            }

            .mobile-menu-btn {
                display: grid;
                place-items: center;
                flex-shrink: 0;
            }

            .topbar {
                padding: 14px 15px;
                margin-bottom: 18px;
                min-height: 70px;
            }

            .topbar h1 {
                font-size: 17px;
            }

            .breadcrumb {
                font-size: 9px;
            }

            .topbar-right {
                display: none;
            }

            .booking-page {
                padding: 0 14px 20px;
                gap: 17px;
            }

            .booking-hero {
                min-height: 190px;
                padding: 24px 20px;
                border-radius: 12px;
                background-position: 60% center;
            }

            .booking-hero h2 {
                font-size: 25px;
            }

            .booking-hero p {
                max-width: 310px;
                font-size: 10px;
                line-height: 1.7;
            }

            .hero-label {
                font-size: 9px;
                letter-spacing: 1.5px;
            }

            .section-heading {
                align-items: flex-start;
                flex-direction: column;
                gap: 10px;
            }

            .section-heading h2 {
                font-size: 17px;
            }

            .section-heading p {
                font-size: 10px;
            }

            .section-tag {
                font-size: 8px;
            }

            .booking-stats {
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 10px;
            }

            .booking-stat,
            .booking-stat:last-child {
                grid-column: auto;
                min-height: 100px;
                padding: 12px;
                gap: 6px;
            }

            .stat-label {
                font-size: 9px;
            }

            .stat-value {
                margin-top: 6px;
                font-size: 22px;
            }

            .stat-description {
                font-size: 8px;
            }

            .stat-icon {
                width: 33px;
                height: 33px;
                border-radius: 9px;
                font-size: 13px;
            }

            .booking-panel {
                width: 100%;
                padding: 14px;
                border-radius: 11px;
            }

            .panel-heading {
                align-items: flex-start;
                flex-direction: column;
                gap: 10px;
                margin-bottom: 16px;
            }

            .panel-heading h2 {
                font-size: 14px;
            }

            .panel-heading p {
                font-size: 9px;
                line-height: 1.6;
            }

            .booking-count {
                font-size: 9px;
            }

            .booking-toolbar {
                width: 100%;
                align-items: stretch;
                flex-direction: column;
                margin-bottom: 14px;
            }

            .booking-search {
                width: 100%;
                max-width: none;
                display: grid;
                grid-template-columns: 1fr 1fr;
                gap: 9px;
            }

            .search-input-wrap {
                grid-column: 1 / -1;
                width: 100%;
                min-width: 0;
            }

            .booking-search input {
                width: 100%;
                min-height: 43px;
                font-size: 10px;
            }

            .booking-search select {
                width: 100%;
                min-height: 43px;
                font-size: 10px;
            }

            .booking-search .gold-btn,
            .booking-search .reset-btn {
                width: 100%;
                min-height: 42px;
                padding: 10px;
                font-size: 10px;
            }

            .table-wrapper {
                display: block;
                width: 100%;
                max-width: 100%;
                overflow-x: auto;
                overflow-y: hidden;
                border-radius: 8px;
                -webkit-overflow-scrolling: touch;
                scrollbar-width: thin;
            }

            .booking-table {
                width: 950px;
                min-width: 950px;
                table-layout: auto;
            }

            .booking-table th {
                padding: 13px 11px;
                font-size: 8px;
            }

            .booking-table td {
                padding: 13px 11px;
                font-size: 10px;
            }

            .customer-name,
            .vehicle-name {
                font-size: 10px;
            }

            .customer-email,
            .vehicle-details {
                font-size: 8px;
            }

            .manage-btn,
            .delete-btn {
                padding: 8px 10px;
                font-size: 9px;
            }

            .booking-error,
            .booking-success {
                padding: 12px;
                font-size: 10px;
                line-height: 1.5;
            }

            .footer-note {
                font-size: 9px;
                line-height: 1.6;
            }

            .main-footer {
                flex-direction: column;
                padding: 15px;
                font-size: 9px;
                line-height: 1.6;
            }
        }

        /* SMALL MOBILE */

        @media (max-width: 380px) {

            .booking-page {
                padding-left: 10px;
                padding-right: 10px;
            }

            .booking-hero {
                min-height: 170px;
                padding: 18px 15px;
            }

            .booking-hero h2 {
                font-size: 22px;
            }

            .booking-hero p {
                font-size: 9px;
            }

            .booking-stat,
            .booking-stat:last-child {
                min-height: 92px;
                padding: 9px;
            }

            .stat-value {
                font-size: 19px;
            }

            .stat-icon {
                width: 29px;
                height: 29px;
                font-size: 11px;
            }

            .booking-panel {
                padding: 11px;
            }

            .booking-search {
                grid-template-columns: 1fr;
            }

            .search-input-wrap {
                grid-column: auto;
            }
        }

        /* MOBILE SIDEBAR */

        @media (max-width: 700px) {

            .sidebar-overlay {
                position: fixed;
                inset: 0;
                z-index: 999;
                background: rgba(0, 0, 0, .7);
                opacity: 0;
                visibility: hidden;
                transition: .25s ease;
            }

            .sidebar-overlay.show {
                opacity: 1;
                visibility: visible;
            }

            #sidebar {
                position: fixed !important;
                top: 0;
                left: 0;
                bottom: 0;
                z-index: 1000;
                width: 260px;
                max-width: 85vw;
                height: 100vh;
                overflow-y: auto;
                transform: translateX(-100%);
                transition: transform .25s ease;
            }

            #sidebar.show {
                transform: translateX(0);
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

            <div style="display:flex;align-items:center;gap:13px;">

                <button
                    type="button"
                    class="mobile-menu-btn"
                    id="menuToggle"
                    aria-label="Open navigation menu"
                    aria-controls="sidebar"
                    aria-expanded="false"
                >
                    <i class="fa-solid fa-bars"></i>
                </button>

                <div>
                    <p class="breadcrumb">
                        Pages / Management / Bookings
                    </p>

                    <h1>Manage Bookings</h1>
                </div>

            </div>

            <div class="topbar-right">

                <div class="today-label">
                    <span>●</span> System Online
                </div>

                <div class="topbar-user">

                    <div class="small-avatar">
                        <?= bookingEscape(strtoupper(substr($user['full_name'], 0, 1))) ?>
                    </div>

                    <div>
                        <strong>
                            <?= bookingEscape($user['full_name']) ?>
                        </strong>

                        <small>Administrator</small>
                    </div>

                </div>

            </div>

        </header>

        <div class="booking-page">

            <!-- HERO -->

            <section class="booking-hero">

                <div class="booking-hero-content">

                    <div class="hero-label">
                        <i class="fa-solid fa-calendar-check"></i>
                        RENTAGO MANAGEMENT
                    </div>

                    <h2>
                        Manage Customer<br>
                        <span>Bookings.</span>
                    </h2>

                    <p>
                        Review customer rental requests, monitor booking
                        activities, and manage reservation statuses
                        through your RentaGo administration panel.
                    </p>

                </div>

            </section>

            <!-- SECTION HEADER -->

            <section class="section-heading">

                <div>
                    <h2>Booking Overview</h2>

                    <p>
                        Monitor and manage all customer rental reservations.
                    </p>
                </div>

                <span class="section-tag">
                    <i class="fa-solid fa-circle"></i>
                    BOOKING MANAGEMENT
                </span>

            </section>

            <!-- STATISTICS -->

            <section class="booking-stats">

                <div class="booking-stat">
                    <div>
                        <div class="stat-label">Total Bookings</div>
                        <div class="stat-value">
                            <?= number_format($totalBookings) ?>
                        </div>
                        <small class="stat-description">
                            All customer reservations
                        </small>
                    </div>
                    <div class="stat-icon">
                        <i class="fa-solid fa-calendar-days"></i>
                    </div>
                </div>

                <div class="booking-stat">
                    <div>
                        <div class="stat-label">Pending Bookings</div>
                        <div class="stat-value">
                            <?= number_format($pendingBookings) ?>
                        </div>
                        <small class="stat-description">
                            Waiting for approval
                        </small>
                    </div>
                    <div class="stat-icon">
                        <i class="fa-solid fa-clock"></i>
                    </div>
                </div>

                <div class="booking-stat">
                    <div>
                        <div class="stat-label">Approved Bookings</div>
                        <div class="stat-value">
                            <?= number_format($approvedBookings) ?>
                        </div>
                        <small class="stat-description">
                            Confirmed reservations
                        </small>
                    </div>
                    <div class="stat-icon">
                        <i class="fa-solid fa-circle-check"></i>
                    </div>
                </div>

                <div class="booking-stat">
                    <div>
                        <div class="stat-label">Rejected Bookings</div>
                        <div class="stat-value">
                            <?= number_format($rejectedBookings) ?>
                        </div>
                        <small class="stat-description">
                            Declined requests
                        </small>
                    </div>
                    <div class="stat-icon">
                        <i class="fa-solid fa-circle-xmark"></i>
                    </div>
                </div>

                <div class="booking-stat">
                    <div>
                        <div class="stat-label">Completed Bookings</div>
                        <div class="stat-value">
                            <?= number_format($completedBookings) ?>
                        </div>
                        <small class="stat-description">
                            Finished reservations
                        </small>
                    </div>
                    <div class="stat-icon">
                        <i class="fa-solid fa-flag-checkered"></i>
                    </div>
                </div>

            </section>

            <!-- ALERTS -->

            <?php if ($pageError !== ''): ?>
                <div class="booking-error">
                    <i class="fa-solid fa-circle-exclamation"></i>
                    <?= bookingEscape($pageError) ?>
                </div>
            <?php endif; ?>

            <?php if ($successMessage !== ''): ?>
                <div class="booking-success">
                    <i class="fa-solid fa-circle-check"></i>
                    <?= bookingEscape($successMessage) ?>
                </div>
            <?php endif; ?>

            <?php if ($errorMessage !== ''): ?>
                <div class="booking-error">
                    <i class="fa-solid fa-circle-exclamation"></i>
                    <?= bookingEscape($errorMessage) ?>
                </div>
            <?php endif; ?>

            <!-- BOOKING LIST -->

            <section class="booking-panel">

                <div class="panel-heading">

                    <div>
                        <h2>
                            <i class="fa-solid fa-list-check"></i>
                            All Bookings
                        </h2>

                        <p>
                            View, search, filter, and manage customer bookings.
                        </p>
                    </div>

                    <span class="booking-count">
                        <?= number_format($displayedBookings) ?> RECORDS
                    </span>

                </div>

                <!-- SEARCH AND FILTER -->

                <div class="booking-toolbar">

                    <form method="GET" class="booking-search">

                        <div class="search-input-wrap">
                            <i class="fa-solid fa-magnifying-glass"></i>

                            <input
                                type="text"
                                name="search"
                                placeholder="Search booking ID, customer, or vehicle..."
                                value="<?= bookingEscape($search) ?>"
                            >
                        </div>

                        <select name="status">
                            <option value="">All Status</option>

                            <?php foreach ($allowedStatuses as $bookingStatus): ?>
                                <option
                                    value="<?= bookingEscape($bookingStatus) ?>"
                                    <?= $status === $bookingStatus ? 'selected' : '' ?>
                                >
                                    <?= bookingEscape($bookingStatus) ?>
                                </option>
                            <?php endforeach; ?>

                        </select>

                        <button type="submit" class="gold-btn">
                            <i class="fa-solid fa-magnifying-glass"></i>
                            Search
                        </button>

                        <?php if ($search !== '' || $status !== ''): ?>
                            <a href="index.php" class="reset-btn">
                                <i class="fa-solid fa-rotate-left"></i>
                                Reset
                            </a>
                        <?php endif; ?>

                    </form>

                </div>

                <!-- BOOKINGS TABLE -->

                <div class="table-wrapper">

                    <table class="booking-table">

                        <thead>
                            <tr>
                                <th>BOOKING ID</th>
                                <th>CUSTOMER</th>
                                <th>VEHICLE</th>
                                <th>PICKUP DATE</th>
                                <th>RETURN DATE</th>
                                <th>AMOUNT</th>
                                <th>STATUS</th>
                                <th>ACTIONS</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php if (!empty($bookings)): ?>

                                <?php foreach ($bookings as $booking): ?>

                                    <?php
                                        $bookingStatus = $booking['booking_status'] ?? 'Pending';

                                        $statusClass = strtolower(
                                            str_replace(' ', '-', $bookingStatus)
                                        );

                                        $vehicleName = $booking['vehicle_name']
                                            ?: 'Unknown Vehicle';

                                        $customerName = $booking['full_name']
                                            ?: 'Unknown Customer';

                                        $bookingCode = !empty($booking['booking_code'])
                                            ? $booking['booking_code']
                                            : 'B-' . str_pad(
                                                (string)$booking['booking_id'],
                                                3,
                                                '0',
                                                STR_PAD_LEFT
                                            );

                                        $canDelete = in_array(
                                            $bookingStatus,
                                            ['Rejected', 'Cancelled'],
                                            true
                                        );
                                    ?>

                                    <tr>

                                        <!-- FORMATTED BOOKING ID -->

                                        <td class="booking-id">
                                            <?= bookingEscape($bookingCode) ?>
                                        </td>

                                        <!-- CUSTOMER -->

                                        <td>
                                            <span class="customer-name">
                                                <?= bookingEscape($customerName) ?>
                                            </span>

                                            <span class="customer-email">
                                                <?= bookingEscape($booking['email']) ?>
                                            </span>
                                        </td>

                                        <!-- VEHICLE -->

                                        <td>
                                            <span class="vehicle-name">
                                                <?= bookingEscape($vehicleName) ?>
                                            </span>

                                            <span class="vehicle-details">
                                                <?= bookingEscape(
                                                    trim(
                                                        ($booking['brand'] ?? '') . ' ' .
                                                        ($booking['model'] ?? '')
                                                    ) ?: 'Rental Vehicle'
                                                ) ?>
                                            </span>
                                        </td>

                                        <!-- PICKUP DATE -->

                                        <td class="booking-date">
                                            <?= !empty($booking['pickup_date'])
                                                ? bookingEscape(date(
                                                    'M d, Y',
                                                    strtotime($booking['pickup_date'])
                                                ))
                                                : 'N/A' ?>
                                        </td>

                                        <!-- RETURN DATE -->

                                        <td class="booking-date">
                                            <?= !empty($booking['return_date'])
                                                ? bookingEscape(date(
                                                    'M d, Y',
                                                    strtotime($booking['return_date'])
                                                ))
                                                : 'N/A' ?>
                                        </td>

                                        <!-- AMOUNT -->

                                        <td class="booking-amount">
                                            ₱<?= number_format(
                                                (float)$booking['total_amount'],
                                                2
                                            ) ?>
                                        </td>

                                        <!-- STATUS -->

                                        <td>
                                            <span class="status-badge status-<?= bookingEscape($statusClass) ?>">
                                                <i class="fa-solid fa-circle"></i>
                                                <?= bookingEscape($bookingStatus) ?>
                                            </span>
                                        </td>

                                        <!-- ACTIONS -->

                                        <td>

                                            <div class="action-buttons">

                                                <a
                                                    href="edit.php?id=<?= (int)$booking['booking_id'] ?>"
                                                    class="manage-btn"
                                                >
                                                    <i class="fa-solid fa-pen-to-square"></i>
                                                    Manage
                                                </a>

                                                <?php if ($canDelete): ?>

                                                    <form
                                                        method="POST"
                                                        action="delete.php"
                                                        class="delete-form"
                                                        onsubmit="return confirm('Are you sure you want to permanently delete booking <?= bookingEscape($bookingCode) ?>? This action cannot be undone.');"
                                                    >

                                                        <input
                                                            type="hidden"
                                                            name="booking_id"
                                                            value="<?= (int)$booking['booking_id'] ?>"
                                                        >

                                                        <input
                                                            type="hidden"
                                                            name="csrf_token"
                                                            value="<?= bookingEscape($deleteCsrfToken) ?>"
                                                        >

                                                        <button
                                                            type="submit"
                                                            class="delete-btn"
                                                        >
                                                            <i class="fa-solid fa-trash"></i>
                                                            Delete
                                                        </button>

                                                    </form>

                                                <?php endif; ?>

                                            </div>

                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            <?php else: ?>

                                <tr>
                                    <td colspan="8" class="empty-state">
                                        <i class="fa-solid fa-calendar-xmark"></i>

                                        <strong>No bookings found</strong>

                                        <span>
                                            <?= ($search !== '' || $status !== '')
                                                ? 'Try changing your search or filter.'
                                                : 'Customer booking records will appear here.' ?>
                                        </span>
                                    </td>
                                </tr>

                            <?php endif; ?>

                        </tbody>

                    </table>

                </div>

            </section>

            <!-- FOOTER NOTE -->

            <div class="footer-note">
                <i class="fa-solid fa-shield-halved"></i>
                Booking information is managed through the RentaGo administrator panel.
            </div>

        </div>

        <!-- FOOTER -->

        <footer class="main-footer">
            <p>
                © 2026 RentaGo. Vehicle Rental Management System.
            </p>

            <p>
                Designed for convenient vehicle rentals.
            </p>
        </footer>

    </main>

</div>

<!-- MOBILE SIDEBAR SCRIPT -->

<script>
document.addEventListener('DOMContentLoaded', function () {

    const menuToggle = document.getElementById('menuToggle');
    const sidebar = document.getElementById('sidebar');
    const sidebarOverlay = document.getElementById('sidebarOverlay');

    if (!menuToggle || !sidebar || !sidebarOverlay) {
        return;
    }

    function openSidebar() {
        sidebar.classList.add('show');
        sidebarOverlay.classList.add('show');
        menuToggle.setAttribute('aria-expanded', 'true');
    }

    function closeSidebar() {
        sidebar.classList.remove('show');
        sidebarOverlay.classList.remove('show');
        menuToggle.setAttribute('aria-expanded', 'false');
    }

    menuToggle.addEventListener('click', function () {
        if (sidebar.classList.contains('show')) {
            closeSidebar();
        } else {
            openSidebar();
        }
    });

    sidebarOverlay.addEventListener('click', closeSidebar);

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            closeSidebar();
        }
    });

});
</script>

</body>
</html>
