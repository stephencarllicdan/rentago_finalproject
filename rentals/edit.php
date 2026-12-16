
<?php
require_once '../config/database.php';
require_once '../includes/functions.php';
require_once '../includes/auth.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

requireAdmin();

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/* =========================
   HELPER FUNCTIONS
========================= */

function rentalEditEscape($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function rentalEditDate($date): string
{
    if (empty($date)) {
        return 'N/A';
    }

    $timestamp = strtotime($date);

    return $timestamp ? date('M d, Y h:i A', $timestamp) : 'N/A';
}

function rentalEditCurrency($amount): string
{
    return '₱' . number_format((float)$amount, 2);
}

function rentalEditDateTimeInput($value): string
{
    if (empty($value)) {
        return '';
    }

    $timestamp = strtotime($value);

    return $timestamp ? date('Y-m-d\TH:i', $timestamp) : '';
}

/* =========================
   GET RENTAL ID
========================= */

$rental_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$rental_id) {
    $_SESSION['error'] = 'Invalid rental selected.';
    redirect('index.php');
}

$allowedStatuses = ['Ongoing', 'Returned', 'Overdue'];
$errors = [];

/* =========================
   FETCH RENTAL INFORMATION
========================= */

try {
    $stmt = $pdo->prepare("
        SELECT
            r.*,
            b.booking_id,
            b.pickup_date,
            b.return_date,
            b.scheduled_return_time,
            b.total_amount,
            b.vehicle_id,
            u.full_name,
            u.email,
            u.phone,
            v.vehicle_name,
            v.brand,
            v.plate_number,
            v.late_fee_per_hour AS vehicle_late_fee,
            v.fuel_price_per_liter AS vehicle_fuel_price
        FROM rentals r
        INNER JOIN bookings b ON r.booking_id = b.booking_id
        INNER JOIN users u ON b.user_id = u.user_id
        INNER JOIN vehicles v ON b.vehicle_id = v.vehicle_id
        WHERE r.rental_id = ?
        LIMIT 1
    ");

    $stmt->execute([$rental_id]);
    $rental = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$rental) {
        $_SESSION['error'] = 'Rental record not found.';
        redirect('index.php');
    }

} catch (PDOException $e) {
    error_log(
        date('[Y-m-d H:i:s] ') . $e->getMessage() . PHP_EOL,
        3,
        __DIR__ . '/../logs/error.log'
    );

    die('Unable to load rental information.');
}

/* =========================
   UPDATE RENTAL
========================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $actualPickup = trim($_POST['actual_pickup_date'] ?? '');
    $actualReturn = trim($_POST['actual_return_date'] ?? '');
    $pickupFuel = trim($_POST['pickup_fuel_liters'] ?? '');
    $returnFuel = trim($_POST['return_fuel_liters'] ?? '');
    $rentalStatus = trim($_POST['rental_status'] ?? '');
    $remarks = trim($_POST['remarks'] ?? '');

    /* CSRF CHECK */

    if (
        empty($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        $errors[] = 'Invalid request. Please refresh the page and try again.';
    }

    /* STATUS VALIDATION */

    if (!in_array($rentalStatus, $allowedStatuses, true)) {
        $errors[] = 'Please select a valid rental status.';
    }

    /* REMARKS VALIDATION */

    if (strlen($remarks) > 1000) {
        $errors[] = 'Remarks must not exceed 1000 characters.';
    }

    /* DATE VALIDATION */

    $pickupObject = null;
    $returnObject = null;

    if ($actualPickup === '') {
        $errors[] = 'Actual pickup date and time is required.';
    } else {
        $pickupObject = DateTime::createFromFormat(
            '!Y-m-d\TH:i',
            $actualPickup
        );

        if (
            !$pickupObject ||
            $pickupObject->format('Y-m-d\TH:i') !== $actualPickup
        ) {
            $errors[] = 'Invalid actual pickup date and time.';
        }
    }

    if ($actualReturn !== '') {
        $returnObject = DateTime::createFromFormat(
            '!Y-m-d\TH:i',
            $actualReturn
        );

        if (
            !$returnObject ||
            $returnObject->format('Y-m-d\TH:i') !== $actualReturn
        ) {
            $errors[] = 'Invalid actual return date and time.';
        }
    }

    if ($rentalStatus === 'Returned' && $actualReturn === '') {
        $errors[] = 'Actual return date and time is required when the rental is Returned.';
    }

    if (
        in_array($rentalStatus, ['Ongoing', 'Overdue'], true) &&
        $actualReturn !== ''
    ) {
        $errors[] = 'Clear the actual return date while the rental is Ongoing or Overdue.';
    }

    if (
        $pickupObject &&
        $returnObject &&
        $returnObject < $pickupObject
    ) {
        $errors[] = 'Actual return cannot be earlier than actual pickup.';
    }

    /* PICKUP FUEL VALIDATION */

    if (
        $pickupFuel === '' ||
        !is_numeric($pickupFuel) ||
        !is_finite((float)$pickupFuel) ||
        (float)$pickupFuel < 0
    ) {
        $errors[] = 'Enter a valid pickup fuel amount in liters.';
    }

    /* RETURN FUEL VALIDATION */

    if ($rentalStatus === 'Returned') {

        if (
            $returnFuel === '' ||
            !is_numeric($returnFuel) ||
            !is_finite((float)$returnFuel) ||
            (float)$returnFuel < 0
        ) {
            $errors[] = 'Enter a valid return fuel amount in liters.';
        }

    } elseif ($returnFuel !== '') {

        if (
            !is_numeric($returnFuel) ||
            !is_finite((float)$returnFuel) ||
            (float)$returnFuel < 0
        ) {
            $errors[] = 'Return fuel must be a valid non-negative number.';
        }
    }

    /* =========================
       SAVE TO DATABASE
    ========================= */

    if (empty($errors)) {

        try {
            $pdo->beginTransaction();

            $lock = $pdo->prepare("
                SELECT
                    r.rental_id,
                    b.return_date,
                    b.scheduled_return_time,
                    b.vehicle_id,
                    v.late_fee_per_hour,
                    v.fuel_price_per_liter
                FROM rentals r
                INNER JOIN bookings b ON r.booking_id = b.booking_id
                INNER JOIN vehicles v ON b.vehicle_id = v.vehicle_id
                WHERE r.rental_id = ?
                FOR UPDATE
            ");

            $lock->execute([$rental_id]);
            $current = $lock->fetch(PDO::FETCH_ASSOC);

            if (!$current) {
                throw new Exception('Rental record not found.');
            }

            $lateRate = (float)$current['late_fee_per_hour'];
            $fuelRate = (float)$current['fuel_price_per_liter'];

            $lateFee = 0;
            $fuelCharge = 0;

            /* CALCULATE FEES */

            if ($rentalStatus === 'Returned') {

                $scheduledTime = !empty($current['scheduled_return_time'])
                    ? $current['scheduled_return_time']
                    : '23:59:59';

                $scheduledReturn = new DateTime(
                    $current['return_date'] . ' ' . $scheduledTime
                );

                if ($returnObject > $scheduledReturn) {

                    $lateSeconds =
                        $returnObject->getTimestamp() -
                        $scheduledReturn->getTimestamp();

                    $lateHours = (int)ceil($lateSeconds / 3600);

                    $lateFee = $lateHours * $lateRate;
                }

                $missingFuel = max(
                    0,
                    (float)$pickupFuel - (float)$returnFuel
                );

                $fuelCharge = $missingFuel * $fuelRate;
            }

            /* UPDATE RENTAL */

            $update = $pdo->prepare("
                UPDATE rentals
                SET
                    actual_pickup_date = ?,
                    actual_return_date = ?,
                    pickup_fuel_liters = ?,
                    return_fuel_liters = ?,
                    late_fee_per_hour = ?,
                    fuel_price_per_liter = ?,
                    late_fee = ?,
                    fuel_charge = ?,
                    rental_status = ?,
                    remarks = ?
                WHERE rental_id = ?
            ");

            $update->execute([
                str_replace('T', ' ', $actualPickup) . ':00',

                $actualReturn !== ''
                    ? str_replace('T', ' ', $actualReturn) . ':00'
                    : null,

                (float)$pickupFuel,

                $returnFuel !== ''
                    ? (float)$returnFuel
                    : null,

                $lateRate,
                $fuelRate,
                $lateFee,
                $fuelCharge,
                $rentalStatus,
                $remarks,
                $rental_id
            ]);

            /* UPDATE VEHICLE STATUS */

            $vehicleStatus = $rentalStatus === 'Returned'
                ? 'Available'
                : 'Rented';

            $vehicleUpdate = $pdo->prepare("
                UPDATE vehicles
                SET status = ?
                WHERE vehicle_id = ?
            ");

            $vehicleUpdate->execute([
                $vehicleStatus,
                $current['vehicle_id']
            ]);

            $pdo->commit();

            $_SESSION['success'] =
                'Rental updated successfully. Late fee: ' .
                rentalEditCurrency($lateFee) .
                ' | Fuel charge: ' .
                rentalEditCurrency($fuelCharge);

            redirect('index.php');

        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log(
                date('[Y-m-d H:i:s] ') . $e->getMessage() . PHP_EOL,
                3,
                __DIR__ . '/../logs/error.log'
            );

            $errors[] = 'Unable to update rental. Please check the database and try again.';
        }
    }

    /* RETAIN FORM VALUES */

    $rental['actual_pickup_date'] = $actualPickup;
    $rental['actual_return_date'] = $actualReturn;
    $rental['pickup_fuel_liters'] = $pickupFuel;
    $rental['return_fuel_liters'] = $returnFuel;
    $rental['rental_status'] = $rentalStatus;
    $rental['remarks'] = $remarks;
}

/* DISPLAY RATES */

$displayLateRate =
    $rental['late_fee_per_hour'] ?? $rental['vehicle_late_fee'];

$displayFuelRate =
    $rental['fuel_price_per_liter'] ?? $rental['vehicle_fuel_price'];

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Manage Rental | RentaGo</title>

    <link rel="stylesheet" href="../assets/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <style>
        :root {
            --cust-gold: #d5ad65;
            --cust-gold-light: #f0d6a4;
            --cust-bg: #000000;
            --cust-card: #090909;
            --cust-panel: #151515;
            --cust-panel-light: #1d1d1d;
            --cust-border: #303030;
            --cust-muted: #999999;
            --cust-text: #f5f5f5;
            --sidebar-width: 250px;
        }

        * {
            box-sizing: border-box;
        }

        html {
            width: 100%;
            min-height: 100%;
            overflow-x: hidden;
        }

        body {
            margin: 0;
            width: 100%;
            min-height: 100vh;
            overflow-x: hidden;
            background: var(--cust-bg) !important;
            color: var(--cust-text);
            font-family: 'DM Sans', sans-serif;
        }

        .app-layout {
            display: flex;
            width: 100%;
            min-height: 100vh;
            background: #000;
            overflow-x: clip;
        }

        .main-content {
            flex: 1 1 auto;
            min-width: 0;
            width: calc(100% - var(--sidebar-width)) !important;
            margin-left: var(--sidebar-width) !important;
            min-height: 100vh;
            padding: 0 !important;
            background: #000 !important;
            overflow-x: hidden;
        }

        /* TOPBAR */

        .rental-topbar {
            min-height: 66px;
            width: 100%;
            display: flex;
            align-items: center;
            gap: 14px;
            padding: 10px 28px;
            background: #080808 !important;
            border-bottom: 1px solid #292929;
        }

        .rental-menu-btn {
            width: 42px;
            height: 42px;
            flex: 0 0 42px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border: 1px solid #303030;
            border-radius: 10px;
            background: #111;
            color: var(--cust-gold);
            font-size: 17px;
            cursor: pointer;
            transition: .2s ease;
        }

        .rental-menu-btn:hover {
            background: #1b1b1b;
            border-color: var(--cust-gold);
        }

        .rental-topbar-info {
            display: flex;
            flex-direction: column;
            gap: 3px;
            min-width: 0;
        }

        .rental-breadcrumb {
            color: #888;
            font-size: 10px;
        }

        .rental-breadcrumb span {
            color: var(--cust-gold);
        }

        .rental-topbar-title {
            margin: 0;
            color: #fff;
            font-family: 'Manrope', sans-serif;
            font-size: 21px;
            font-weight: 800;
        }

        /* PAGE */

        .manage-container {
            width: 100%;
            max-width: 1450px;
            margin: 0 auto;
            padding: 30px 35px 45px;
            color: var(--cust-text);
        }

        .page-intro {
            margin-bottom: 23px;
        }

        .eyebrow {
            color: var(--cust-gold);
            font-size: 10px;
            font-weight: 800;
            letter-spacing: 2px;
            text-transform: uppercase;
            margin-bottom: 9px;
        }

        .page-intro h1 {
            color: #fff;
            font-family: 'Manrope', sans-serif;
            font-size: 29px;
            font-weight: 800;
            margin: 0 0 7px;
        }

        .page-intro p {
            color: var(--cust-muted);
            font-size: 13px;
            line-height: 1.7;
            margin: 0;
        }

        /* MAIN CARD */

        .manage-card {
            width: 100%;
            min-width: 0;
            background: var(--cust-card);
            border: 1px solid var(--cust-border);
            border-radius: 12px;
            overflow: hidden;
        }

        .card-header {
            min-height: 75px;
            padding: 19px 23px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
            border-bottom: 1px solid var(--cust-border);
            background: #0b0b0b;
        }

        .card-header h2 {
            color: #fff;
            font-family: 'Manrope', sans-serif;
            font-size: 18px;
            font-weight: 800;
            margin: 0 0 6px;
        }

        .card-header p {
            color: var(--cust-muted);
            font-size: 12px;
            margin: 0;
            line-height: 1.6;
        }

        .rental-number {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 10px 15px;
            background: rgba(213,173,101,.1);
            color: var(--cust-gold-light);
            border: 1px solid rgba(213,173,101,.3);
            border-radius: 7px;
            font-size: 11px;
            font-weight: 800;
            white-space: nowrap;
        }

        .card-body {
            min-width: 0;
            padding: 25px;
        }

        /* SECTION TITLES */

        .section-title {
            color: var(--cust-gold-light);
            font-family: 'Manrope', sans-serif;
            font-size: 14px;
            font-weight: 800;
            margin: 27px 0 15px;
        }

        .section-title:first-child {
            margin-top: 0;
        }

        .section-title i {
            color: var(--cust-gold);
            margin-right: 8px;
        }

        /* DETAILS */

        .rental-details {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 13px;
        }

        .detail-item {
            min-width: 0;
            padding: 16px;
            background: #111;
            border: 1px solid #292929;
            border-radius: 9px;
        }

        .detail-item small {
            display: block;
            color: var(--cust-muted);
            font-size: 10px;
            margin-bottom: 8px;
        }

        .detail-item strong {
            display: block;
            color: #f5f5f5;
            font-size: 13px;
            font-weight: 700;
            overflow-wrap: anywhere;
            line-height: 1.6;
        }

        .detail-item .amount {
            color: var(--cust-gold-light);
            font-size: 15px;
        }

        /* RATE NOTE */

        .rate-note {
            margin: 18px 0 22px;
            padding: 15px 17px;
            background: rgba(213,173,101,.07);
            border: 1px solid rgba(213,173,101,.2);
            border-radius: 8px;
            color: var(--cust-gold-light);
            font-size: 12px;
            line-height: 1.9;
        }

        .rate-note strong {
            color: var(--cust-gold);
        }

        /* FORM */

        .rental-form {
            width: 100%;
            min-width: 0;
            margin-top: 28px;
            padding-top: 5px;
            border-top: 1px solid var(--cust-border);
        }

        .form-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 17px;
        }

        .form-group {
            min-width: 0;
            margin-bottom: 5px;
        }

        .form-group.full-width {
            grid-column: 1 / -1;
        }

        .form-group label {
            display: block;
            color: #eee;
            font-size: 12px;
            font-weight: 700;
            margin-bottom: 9px;
        }

        .required {
            color: #e88c8c;
        }

        .form-group input,
        .form-group select,
        .form-group textarea {
            display: block;
            width: 100%;
            max-width: 100%;
            min-width: 0;
            min-height: 44px;
            padding: 12px 14px;
            background: #101010 !important;
            color: #fff !important;
            border: 1px solid #383838 !important;
            border-radius: 7px;
            outline: none;
            font-family: inherit;
            font-size: 12px;
            transition: .2s;
        }

        .form-group input:focus,
        .form-group select:focus,
        .form-group textarea:focus {
            border-color: var(--cust-gold) !important;
            box-shadow: 0 0 0 3px rgba(213,173,101,.09);
        }

        .form-group input::placeholder,
        .form-group textarea::placeholder {
            color: #777;
        }

        .form-group input::-webkit-calendar-picker-indicator {
            cursor: pointer;
            filter: invert(1);
        }

        .form-group select option {
            background: #151515;
            color: #fff;
        }

        .form-group textarea {
            min-height: 110px;
            resize: vertical;
        }

        .form-help {
            color: #888;
            font-size: 10px;
            line-height: 1.6;
            margin-top: 7px;
        }

        .char-counter {
            display: block;
            text-align: right;
            color: #888;
            font-size: 10px;
            margin-top: 6px;
        }

        /* STATUS GUIDE */

        .status-guide {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 12px;
            margin-top: 23px;
        }

        .guide-item {
            min-width: 0;
            padding: 15px;
            background: #111;
            border: 1px solid #303030;
            border-radius: 8px;
        }

        .guide-item strong {
            display: block;
            color: var(--cust-gold-light);
            font-size: 12px;
            margin-bottom: 7px;
        }

        .guide-item strong i {
            color: var(--cust-gold);
            margin-right: 5px;
        }

        .guide-item span {
            display: block;
            color: #999;
            font-size: 10px;
            line-height: 1.7;
        }

        /* BUTTONS */

        .form-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-top: 24px;
            padding-top: 20px;
            border-top: 1px solid var(--cust-border);
        }

        .save-btn,
        .cancel-btn {
            min-height: 44px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 11px 20px;
            border-radius: 7px;
            font-family: inherit;
            font-size: 12px;
            font-weight: 800;
            text-decoration: none;
            cursor: pointer;
            transition: .2s ease;
        }

        .save-btn {
            background: var(--cust-gold);
            color: #151515;
            border: 1px solid var(--cust-gold);
        }

        .save-btn:hover {
            background: var(--cust-gold-light);
            border-color: var(--cust-gold-light);
        }

        .cancel-btn {
            background: #202020;
            color: #eee;
            border: 1px solid #414141;
        }

        .cancel-btn:hover {
            background: #303030;
            border-color: #555;
        }

        /* ERROR */

        .error-box {
            padding: 14px 17px;
            margin: 20px 0;
            background: rgba(220,38,38,.1);
            border: 1px solid rgba(220,38,38,.3);
            border-radius: 8px;
            color: #ffaaaa;
            font-size: 12px;
            line-height: 1.7;
        }

        .error-box strong {
            display: block;
            margin-bottom: 8px;
        }

        .error-box p {
            margin: 5px 0;
        }

        /* TABLET */

        @media (max-width: 1100px) {
            .manage-container {
                padding: 25px 22px 35px;
            }

            .status-guide {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        /* MOBILE */

        @media (max-width: 768px) {

            .main-content {
                width: 100% !important;
                max-width: 100% !important;
                margin-left: 0 !important;
                padding: 0 !important;
            }

            .rental-topbar {
                position: sticky;
                top: 0;
                z-index: 50;
                min-height: 62px;
                padding: 9px 15px;
                gap: 11px;
            }

            .rental-menu-btn {
                width: 40px;
                height: 40px;
                flex: 0 0 40px;
            }

            .rental-topbar-title {
                font-size: 18px;
            }

            .manage-container {
                width: 100%;
                max-width: 100%;
                padding: 20px 15px 30px;
            }

            .page-intro {
                margin-bottom: 18px;
            }

            .page-intro h1 {
                font-size: 24px;
            }

            .page-intro p {
                font-size: 12px;
            }

            .card-header {
                padding: 17px;
            }

            .card-body {
                padding: 18px;
            }

            .rental-details {
                grid-template-columns: 1fr;
                gap: 10px;
            }

            .form-grid {
                grid-template-columns: 1fr;
                gap: 14px;
            }

            .form-group.full-width {
                grid-column: auto;
            }

            .status-guide {
                grid-template-columns: 1fr;
                gap: 10px;
            }

            .form-actions {
                flex-direction: column;
            }

            .save-btn,
            .cancel-btn {
                width: 100%;
            }

            /* Mobile sidebar */

            #sidebar {
                position: fixed !important;
                top: 0 !important;
                left: 0 !important;
                bottom: 0 !important;
                width: 250px !important;
                max-width: 85vw !important;
                height: 100vh !important;
                z-index: 1001 !important;
                transform: translateX(-100%);
                transition: transform .3s ease;
                overflow-y: auto;
            }

            #sidebar.show {
                transform: translateX(0);
            }

            #sidebarOverlay {
                display: none;
                position: fixed;
                inset: 0;
                width: 100%;
                height: 100%;
                background: rgba(0, 0, 0, .72);
                z-index: 1000;
            }

            #sidebarOverlay.show {
                display: block;
            }
        }

        /* SMALL MOBILE */

        @media (max-width: 480px) {

            .rental-topbar {
                padding: 9px 12px;
            }

            .rental-breadcrumb {
                font-size: 9px;
            }

            .rental-topbar-title {
                font-size: 16px;
            }

            .manage-container {
                padding: 16px 11px 25px;
            }

            .page-intro h1 {
                font-size: 22px;
            }

            .eyebrow {
                font-size: 9px;
                letter-spacing: 1.5px;
            }

            .card-header {
                align-items: flex-start;
                flex-direction: column;
                gap: 12px;
                padding: 15px;
            }

            .card-header h2 {
                font-size: 16px;
            }

            .card-header p {
                font-size: 11px;
            }

            .rental-number {
                width: 100%;
                justify-content: center;
            }

            .card-body {
                padding: 14px;
            }

            .section-title {
                font-size: 13px;
                margin-top: 23px;
            }

            .detail-item {
                padding: 14px;
            }

            .detail-item strong {
                font-size: 12px;
            }

            .rate-note {
                padding: 13px;
                font-size: 11px;
            }

            .form-group input,
            .form-group select,
            .form-group textarea {
                font-size: 12px;
            }

            .save-btn,
            .cancel-btn {
                min-height: 45px;
            }
        }
    </style>
</head>

<body>

<div class="app-layout">

    <?php include '../includes/sidebar.php'; ?>

    <div class="sidebar-overlay" id="sidebarOverlay"></div>

    <main class="main-content">

        <header class="rental-topbar">

            <button
                type="button"
                class="rental-menu-btn"
                id="menuToggle"
                aria-label="Toggle sidebar"
                aria-controls="sidebar"
                aria-expanded="false"
            >
                <i class="fa-solid fa-bars"></i>
            </button>

            <div class="rental-topbar-info">
                <div class="rental-breadcrumb">
                    Pages / Management / <span>Rentals</span>
                </div>

                <h2 class="rental-topbar-title">Manage Rental</h2>
            </div>

        </header>

        <section class="manage-container">

            <div class="page-intro">
                <div class="eyebrow">RENTA GO ADMINISTRATION</div>

                <h1>Manage Rental</h1>

                <p>
                    Update vehicle handover, fuel monitoring,
                    return information, and rental fees.
                </p>
            </div>

            <div class="manage-card">

                <div class="card-header">

                    <div>
                        <h2>Rental Information</h2>
                        <p>Review the booking and update the rental transaction.</p>
                    </div>

                    <span class="rental-number">
                        <i class="fa-solid fa-file-invoice"></i>
                        RENTAL #<?= (int)$rental['rental_id'] ?>
                    </span>

                </div>

                <div class="card-body">

                    <?php if (!empty($errors)): ?>
                        <div class="error-box">

                            <strong>
                                <i class="fa-solid fa-circle-exclamation"></i>
                                Please check the following:
                            </strong>

                            <?php foreach ($errors as $error): ?>
                                <p><?= rentalEditEscape($error) ?></p>
                            <?php endforeach; ?>

                        </div>
                    <?php endif; ?>

                    <!-- CUSTOMER INFORMATION -->

                    <h3 class="section-title">
                        <i class="fa-solid fa-user"></i>
                        Customer Information
                    </h3>

                    <div class="rental-details">

                        <div class="detail-item">
                            <small>Booking ID</small>
                            <strong>#<?= (int)$rental['booking_id'] ?></strong>
                        </div>

                        <div class="detail-item">
                            <small>Customer Name</small>
                            <strong><?= rentalEditEscape($rental['full_name']) ?></strong>
                        </div>

                        <div class="detail-item">
                            <small>Email Address</small>
                            <strong><?= rentalEditEscape($rental['email']) ?></strong>
                        </div>

                        <div class="detail-item">
                            <small>Phone Number</small>
                            <strong><?= rentalEditEscape($rental['phone'] ?: 'N/A') ?></strong>
                        </div>

                    </div>

                    <!-- VEHICLE INFORMATION -->

                    <h3 class="section-title">
                        <i class="fa-solid fa-car"></i>
                        Vehicle Information
                    </h3>

                    <div class="rental-details">

                        <div class="detail-item">
                            <small>Vehicle</small>
                            <strong>
                                <?= rentalEditEscape(
                                    $rental['brand'] . ' ' . $rental['vehicle_name']
                                ) ?>
                            </strong>
                        </div>

                        <div class="detail-item">
                            <small>Plate Number</small>
                            <strong><?= rentalEditEscape($rental['plate_number']) ?></strong>
                        </div>

                        <div class="detail-item">
                            <small>Scheduled Pickup</small>
                            <strong><?= rentalEditDate($rental['pickup_date']) ?></strong>
                        </div>

                        <div class="detail-item">
                            <small>Scheduled Return</small>
                            <strong>
                                <?= rentalEditDate(
                                    $rental['return_date'] . ' ' .
                                    ($rental['scheduled_return_time'] ?: '23:59:59')
                                ) ?>
                            </strong>
                        </div>

                        <div class="detail-item">
                            <small>Total Booking Amount</small>
                            <strong class="amount">
                                <?= rentalEditCurrency($rental['total_amount']) ?>
                            </strong>
                        </div>

                        <div class="detail-item">
                            <small>Current Rental Status</small>
                            <strong><?= rentalEditEscape($rental['rental_status']) ?></strong>
                        </div>

                    </div>

                    <!-- RENTAL RATES -->

                    <h3 class="section-title">
                        <i class="fa-solid fa-calculator"></i>
                        Rental Fee Rates
                    </h3>

                    <div class="rental-details">

                        <div class="detail-item">
                            <small>Late Fee per Hour</small>
                            <strong class="amount">
                                <?= rentalEditCurrency($displayLateRate) ?>
                            </strong>
                        </div>

                        <div class="detail-item">
                            <small>Fuel Price per Liter</small>
                            <strong class="amount">
                                <?= rentalEditCurrency($displayFuelRate) ?>
                            </strong>
                        </div>

                        <div class="detail-item">
                            <small>Previously Computed Late Fee</small>
                            <strong class="amount">
                                <?= rentalEditCurrency($rental['late_fee']) ?>
                            </strong>
                        </div>

                        <div class="detail-item">
                            <small>Previously Computed Fuel Charge</small>
                            <strong class="amount">
                                <?= rentalEditCurrency($rental['fuel_charge']) ?>
                            </strong>
                        </div>

                    </div>

                    <div class="rate-note">
                        <strong>
                            <i class="fa-solid fa-circle-info"></i>
                            Fee Computation
                        </strong>
                        <br>
                        Late fee = Late hours × Hourly rate.
                        <br>
                        Fuel charge = Missing liters × Fuel price per liter.
                        <br>
                        Partial late hours are rounded up to the next full hour.
                    </div>

                    <!-- UPDATE FORM -->

                    <form method="POST" class="rental-form" id="rentalForm">

                        <h3 class="section-title">
                            <i class="fa-solid fa-clipboard-list"></i>
                            Rental Transaction Update
                        </h3>

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= rentalEditEscape($_SESSION['csrf_token']) ?>"
                        >

                        <div class="form-grid">

                            <div class="form-group">

                                <label for="actual_pickup_date">
                                    Actual Pickup Date and Time
                                    <span class="required">*</span>
                                </label>

                                <input
                                    type="datetime-local"
                                    name="actual_pickup_date"
                                    id="actual_pickup_date"
                                    required
                                    value="<?= rentalEditEscape(
                                        rentalEditDateTimeInput(
                                            $rental['actual_pickup_date'] ?? ''
                                        )
                                    ) ?>"
                                >

                                <div class="form-help">
                                    Record when the customer received the vehicle.
                                </div>

                            </div>

                            <div class="form-group">

                                <label for="actual_return_date">
                                    Actual Return Date and Time
                                </label>

                                <input
                                    type="datetime-local"
                                    name="actual_return_date"
                                    id="actual_return_date"
                                    value="<?= rentalEditEscape(
                                        rentalEditDateTimeInput(
                                            $rental['actual_return_date'] ?? ''
                                        )
                                    ) ?>"
                                >

                                <div class="form-help">
                                    Required when setting the rental status to Returned.
                                </div>

                            </div>

                            <div class="form-group">

                                <label for="pickup_fuel_liters">
                                    Pickup Fuel (Liters)
                                    <span class="required">*</span>
                                </label>

                                <input
                                    type="number"
                                    name="pickup_fuel_liters"
                                    id="pickup_fuel_liters"
                                    min="0"
                                    step="0.01"
                                    required
                                    value="<?= rentalEditEscape(
                                        $rental['pickup_fuel_liters'] ?? ''
                                    ) ?>"
                                    placeholder="e.g. 40.00"
                                >

                                <div class="form-help">
                                    Enter the fuel amount when the vehicle was released.
                                </div>

                            </div>

                            <div class="form-group">

                                <label for="return_fuel_liters">
                                    Return Fuel (Liters)
                                </label>

                                <input
                                    type="number"
                                    name="return_fuel_liters"
                                    id="return_fuel_liters"
                                    min="0"
                                    step="0.01"
                                    value="<?= rentalEditEscape(
                                        $rental['return_fuel_liters'] ?? ''
                                    ) ?>"
                                    placeholder="e.g. 30.00"
                                >

                                <div class="form-help">
                                    Required when returning the vehicle.
                                </div>

                            </div>

                            <div class="form-group full-width">

                                <label for="rental_status">
                                    Rental Status
                                    <span class="required">*</span>
                                </label>

                                <select
                                    name="rental_status"
                                    id="rental_status"
                                    required
                                >

                                    <?php foreach ($allowedStatuses as $status): ?>

                                        <option
                                            value="<?= rentalEditEscape($status) ?>"
                                            <?= ($rental['rental_status'] === $status) ? 'selected' : '' ?>
                                        >
                                            <?= rentalEditEscape($status) ?>
                                        </option>

                                    <?php endforeach; ?>

                                </select>

                                <div class="form-help">
                                    Select the current condition of the rental transaction.
                                </div>

                            </div>

                            <div class="form-group full-width">

                                <label for="remarks">Remarks</label>

                                <textarea
                                    name="remarks"
                                    id="remarks"
                                    maxlength="1000"
                                    placeholder="Enter additional rental notes..."
                                ><?= rentalEditEscape($rental['remarks'] ?? '') ?></textarea>

                                <span class="char-counter">
                                    <span id="charCount">
                                        <?= strlen($rental['remarks'] ?? '') ?>
                                    </span>/1000 characters
                                </span>

                            </div>

                        </div>

                        <!-- STATUS GUIDE -->

                        <div class="status-guide">

                            <div class="guide-item">
                                <strong>
                                    <i class="fa-solid fa-key"></i>
                                    Ongoing
                                </strong>

                                <span>
                                    Vehicle is currently being rented.
                                    Vehicle status remains Rented.
                                </span>
                            </div>

                            <div class="guide-item">
                                <strong>
                                    <i class="fa-solid fa-circle-check"></i>
                                    Returned
                                </strong>

                                <span>
                                    Vehicle has been returned.
                                    Fees are computed and vehicle becomes Available.
                                </span>
                            </div>

                            <div class="guide-item">
                                <strong>
                                    <i class="fa-solid fa-clock"></i>
                                    Overdue
                                </strong>

                                <span>
                                    Vehicle has not yet been returned.
                                    Vehicle status remains Rented.
                                </span>
                            </div>

                        </div>

                        <!-- ACTION BUTTONS -->

                        <div class="form-actions">

                            <button type="submit" class="save-btn">
                                <i class="fa-solid fa-floppy-disk"></i>
                                Save Changes
                            </button>

                            <a href="index.php" class="cancel-btn">
                                <i class="fa-solid fa-arrow-left"></i>
                                Back to Rentals
                            </a>

                        </div>

                    </form>

                </div>
            </div>

        </section>

    </main>

</div>

<script>
document.addEventListener('DOMContentLoaded', function () {

    /* SIDEBAR TOGGLE */

    const menuToggle = document.getElementById('menuToggle');
    const sidebar = document.getElementById('sidebar');
    const overlay = document.getElementById('sidebarOverlay');

    function closeSidebar() {
        if (sidebar) {
            sidebar.classList.remove('show');
        }

        if (overlay) {
            overlay.classList.remove('show');
        }

        if (menuToggle) {
            menuToggle.setAttribute('aria-expanded', 'false');
        }
    }

    if (menuToggle && sidebar && overlay) {

        menuToggle.addEventListener('click', function () {

            const isOpen = sidebar.classList.toggle('show');

            overlay.classList.toggle('show', isOpen);

            menuToggle.setAttribute(
                'aria-expanded',
                isOpen ? 'true' : 'false'
            );

        });

        overlay.addEventListener('click', closeSidebar);

        window.addEventListener('resize', function () {

            if (window.innerWidth > 768) {
                closeSidebar();
            }

        });

        document.addEventListener('keydown', function (event) {

            if (event.key === 'Escape') {
                closeSidebar();
            }

        });
    }

    /* REMARKS CHARACTER COUNTER */

    const remarksField = document.getElementById('remarks');
    const charCount = document.getElementById('charCount');

    if (remarksField && charCount) {

        remarksField.addEventListener('input', function () {
            charCount.textContent = this.value.length;
        });

    }

    /* RETURN FIELD REQUIREMENTS */

    const statusField = document.getElementById('rental_status');
    const returnFuel = document.getElementById('return_fuel_liters');
    const returnDate = document.getElementById('actual_return_date');

    function updateReturnRequirements() {

        if (!statusField || !returnFuel || !returnDate) {
            return;
        }

        const isReturned = statusField.value === 'Returned';

        returnFuel.required = isReturned;
        returnDate.required = isReturned;

    }

    if (statusField && returnFuel && returnDate) {

        statusField.addEventListener(
            'change',
            updateReturnRequirements
        );

        updateReturnRequirements();

    }

    /* FORM CONFIRMATION */

    const rentalForm = document.getElementById('rentalForm');

    if (rentalForm && statusField) {

        rentalForm.addEventListener('submit', function (event) {

            const confirmed = confirm(
                'Are you sure you want to update this rental to "' +
                statusField.value +
                '"?'
            );

            if (!confirmed) {
                event.preventDefault();
            }

        });

    }

});
</script>

</body>
</html>
