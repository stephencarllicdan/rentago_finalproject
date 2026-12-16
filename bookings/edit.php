<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

requireAdmin();

/* =========================
   HELPER FUNCTIONS
========================= */

function bookingEscape($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function bookingMoney($value): string
{
    return '₱' . number_format((float)$value, 2);
}

function bookingValidDate($date): bool
{
    if (!is_string($date) || $date === '') {
        return false;
    }

    $parsed = DateTime::createFromFormat('!Y-m-d', $date);

    return $parsed && $parsed->format('Y-m-d') === $date;
}

function bookingLogError($message): void
{
    error_log(
        date('[Y-m-d H:i:s] ') . $message . PHP_EOL,
        3,
        __DIR__ . '/../logs/error.log'
    );
}

/* =========================
   BOOKING ID
========================= */

$bookingId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$bookingId || $bookingId < 1) {
    $_SESSION['error'] = 'Invalid booking ID.';
    redirect('index.php');
    exit;
}

/* =========================
   CSRF TOKEN
========================= */

if (empty($_SESSION['booking_edit_csrf'])) {
    $_SESSION['booking_edit_csrf'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['booking_edit_csrf'];

$errors = [];
$success = '';

$allowedStatuses = [
    'Pending',
    'Approved',
    'Rejected',
    'Cancelled',
    'Completed'
];

$booking = null;
$rental = null;

/* =========================
   LOAD BOOKING
========================= */

try {
    $stmt = $pdo->prepare("
        SELECT
            b.*,
            u.full_name,
            u.email,
            u.phone,
            v.vehicle_name,
            v.brand,
            v.plate_number,
            v.price_per_day
        FROM bookings b
        INNER JOIN users u ON b.user_id = u.user_id
        INNER JOIN vehicles v ON b.vehicle_id = v.vehicle_id
        WHERE b.booking_id = ?
        LIMIT 1
    ");

    $stmt->execute([$bookingId]);
    $booking = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$booking) {
        $_SESSION['error'] = 'Booking record not found.';
        redirect('index.php');
        exit;
    }

    $rentalStmt = $pdo->prepare("
        SELECT rental_id, rental_status
        FROM rentals
        WHERE booking_id = ?
        LIMIT 1
    ");

    $rentalStmt->execute([$bookingId]);
    $rental = $rentalStmt->fetch(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    bookingLogError('Booking edit load error: ' . $e->getMessage());
    die('Unable to load booking information. Please check the error log.');
}

/* =========================
   RENTAL STATUS CHECK
========================= */

$isRentalStarted = $rental &&
    in_array($rental['rental_status'], ['Ongoing', 'Overdue'], true);

$isRentalReturned = $rental &&
    $rental['rental_status'] === 'Returned';

/* =========================
   PROCESS FORM
========================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $postedToken = $_POST['csrf_token'] ?? '';

    if (
        !is_string($postedToken) ||
        !hash_equals($csrfToken, $postedToken)
    ) {
        $errors[] = 'Invalid security token. Please refresh the page and try again.';
    }

    $pickupDate = trim((string)($_POST['pickup_date'] ?? ''));
    $returnDate = trim((string)($_POST['return_date'] ?? ''));
    $newStatus = trim((string)($_POST['booking_status'] ?? ''));

    /* VALIDATE STATUS */
    if (!in_array($newStatus, $allowedStatuses, true)) {
        $errors[] = 'Please select a valid booking status.';
    }

    /* VALIDATE DATES */
    if (!bookingValidDate($pickupDate)) {
        $errors[] = 'Please enter a valid pickup date.';
    }

    if (!bookingValidDate($returnDate)) {
        $errors[] = 'Please enter a valid return date.';
    }

    if (!$errors) {
        $pickup = new DateTime($pickupDate);
        $return = new DateTime($returnDate);

        if ($return <= $pickup) {
            $errors[] = 'Return date must be later than pickup date.';
        }
    }

    /* LOCK DATES AFTER RETURN */
    if (
        $isRentalReturned &&
        (
            $pickupDate !== $booking['pickup_date'] ||
            $returnDate !== $booking['return_date']
        )
    ) {
        $errors[] = 'Dates cannot be changed because this rental has already been returned.';
    }

    /* LOCK PICKUP DATE AFTER RENTAL STARTS */
    if (
        $isRentalStarted &&
        $pickupDate !== $booking['pickup_date']
    ) {
        $errors[] = 'Pickup date cannot be changed after the rental has started.';
    }

    /* UPDATE BOOKING */
    if (empty($errors)) {

        try {
            $pdo->beginTransaction();

            /* LOCK BOOKING */
            $lockStmt = $pdo->prepare("
                SELECT *
                FROM bookings
                WHERE booking_id = ?
                FOR UPDATE
            ");

            $lockStmt->execute([$bookingId]);
            $lockedBooking = $lockStmt->fetch(PDO::FETCH_ASSOC);

            if (!$lockedBooking) {
                throw new RuntimeException('Booking record was not found.');
            }

            /* LOCK RENTAL */
            $rentalLockStmt = $pdo->prepare("
                SELECT rental_id, rental_status
                FROM rentals
                WHERE booking_id = ?
                FOR UPDATE
            ");

            $rentalLockStmt->execute([$bookingId]);
            $lockedRental = $rentalLockStmt->fetch(PDO::FETCH_ASSOC);

            $rentalStartedNow = $lockedRental &&
                in_array(
                    $lockedRental['rental_status'],
                    ['Ongoing', 'Overdue'],
                    true
                );

            $rentalReturnedNow = $lockedRental &&
                $lockedRental['rental_status'] === 'Returned';

            /* RECHECK DATE RESTRICTIONS */
            if (
                $rentalReturnedNow &&
                (
                    $pickupDate !== $lockedBooking['pickup_date'] ||
                    $returnDate !== $lockedBooking['return_date']
                )
            ) {
                throw new RuntimeException(
                    'Dates cannot be changed because this rental has already been returned.'
                );
            }

            if (
                $rentalStartedNow &&
                $pickupDate !== $lockedBooking['pickup_date']
            ) {
                throw new RuntimeException(
                    'Pickup date cannot be changed after the rental has started.'
                );
            }

            /* RECHECK DATE FORMAT */
            if (
                !bookingValidDate($pickupDate) ||
                !bookingValidDate($returnDate)
            ) {
                throw new RuntimeException('Please enter valid rental dates.');
            }

            $pickup = new DateTime($pickupDate);
            $return = new DateTime($returnDate);

            if ($return <= $pickup) {
                throw new RuntimeException(
                    'Return date must be later than pickup date.'
                );
            }

            $totalDays = (int)$pickup->diff($return)->days;

            if ($totalDays < 1) {
                throw new RuntimeException(
                    'Rental duration must be at least one day.'
                );
            }

            /* CHECK BOOKING OVERLAP */
            if (in_array($newStatus, ['Pending', 'Approved'], true)) {

                $overlapStmt = $pdo->prepare("
                    SELECT booking_id
                    FROM bookings
                    WHERE vehicle_id = ?
                      AND booking_id <> ?
                      AND booking_status IN ('Pending', 'Approved')
                      AND pickup_date < ?
                      AND return_date > ?
                    LIMIT 1
                ");

                $overlapStmt->execute([
                    $lockedBooking['vehicle_id'],
                    $bookingId,
                    $returnDate,
                    $pickupDate
                ]);

                if ($overlapStmt->fetch()) {
                    throw new RuntimeException(
                        'This vehicle already has another pending or approved booking during the selected dates.'
                    );
                }
            }

            /* GET VEHICLE PRICE */
            $priceStmt = $pdo->prepare("
                SELECT price_per_day
                FROM vehicles
                WHERE vehicle_id = ?
                LIMIT 1
            ");

            $priceStmt->execute([$lockedBooking['vehicle_id']]);
            $vehicle = $priceStmt->fetch(PDO::FETCH_ASSOC);

            if (!$vehicle) {
                throw new RuntimeException(
                    'Vehicle information could not be found.'
                );
            }

            $pricePerDay = (float)$vehicle['price_per_day'];

            if (!is_finite($pricePerDay) || $pricePerDay <= 0) {
                throw new RuntimeException(
                    'The vehicle has an invalid daily rental rate.'
                );
            }

            $totalAmount = round($totalDays * $pricePerDay, 2);

            /* UPDATE BOOKING */
            $updateStmt = $pdo->prepare("
                UPDATE bookings
                SET
                    pickup_date = ?,
                    return_date = ?,
                    total_days = ?,
                    total_amount = ?,
                    booking_status = ?
                WHERE booking_id = ?
            ");

            $updateStmt->execute([
                $pickupDate,
                $returnDate,
                $totalDays,
                $totalAmount,
                $newStatus,
                $bookingId
            ]);

            /* CREATE RENTAL IF APPROVED */
            if ($newStatus === 'Approved' && !$lockedRental) {

                $createRentalStmt = $pdo->prepare("
                    INSERT INTO rentals (
                        booking_id,
                        actual_pickup_date,
                        actual_return_date,
                        rental_status,
                        remarks,
                        created_at
                    ) VALUES (?, NULL, NULL, 'Ongoing', ?, NOW())
                ");

                $createRentalStmt->execute([
                    $bookingId,
                    'Rental created after booking approval.'
                ]);
            }

            $pdo->commit();

            $_SESSION['booking_edit_success'] =
                'Booking updated successfully. Rental days and total price have been recalculated.';

            redirect('edit.php?id=' . $bookingId);
            exit;

        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            bookingLogError(
                'Booking edit update error: ' . $e->getMessage()
            );

            $errors[] = $e instanceof PDOException
                ? 'Unable to update booking. Please check the database and try again.'
                : $e->getMessage();
        }
    }
}

/* =========================
   SUCCESS MESSAGE
========================= */

if (!empty($_SESSION['booking_edit_success'])) {
    $success = $_SESSION['booking_edit_success'];
    unset($_SESSION['booking_edit_success']);
}

/* =========================
   REFRESH BOOKING DATA
========================= */

try {
    $stmt = $pdo->prepare("
        SELECT
            b.*,
            u.full_name,
            u.email,
            u.phone,
            v.vehicle_name,
            v.brand,
            v.plate_number,
            v.price_per_day
        FROM bookings b
        INNER JOIN users u ON b.user_id = u.user_id
        INNER JOIN vehicles v ON b.vehicle_id = v.vehicle_id
        WHERE b.booking_id = ?
        LIMIT 1
    ");

    $stmt->execute([$bookingId]);
    $booking = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$booking) {
        $_SESSION['error'] = 'Booking record not found.';
        redirect('index.php');
        exit;
    }

    $rentalStmt = $pdo->prepare("
        SELECT rental_id, rental_status
        FROM rentals
        WHERE booking_id = ?
        LIMIT 1
    ");

    $rentalStmt->execute([$bookingId]);
    $rental = $rentalStmt->fetch(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    bookingLogError('Booking edit refresh error: ' . $e->getMessage());
    die('Unable to refresh booking information.');
}

/* =========================
   DISPLAY VALUES
========================= */

$isRentalStarted = $rental &&
    in_array($rental['rental_status'], ['Ongoing', 'Overdue'], true);

$isRentalReturned = $rental &&
    $rental['rental_status'] === 'Returned';

$displayPickup = $_POST['pickup_date'] ?? $booking['pickup_date'];
$displayReturn = $_POST['return_date'] ?? $booking['return_date'];
$displayStatus = $_POST['booking_status'] ?? $booking['booking_status'];

/* FIXED PICKUP LOCATION */
$displayPickupLocation = 'RentaGo Store';

$displayDays = (int)$booking['total_days'];
$displayAmount = (float)$booking['total_amount'];

if (
    bookingValidDate($displayPickup) &&
    bookingValidDate($displayReturn) &&
    $displayReturn > $displayPickup
) {
    $displayDays = (int)(
        (new DateTime($displayPickup))->diff(
            new DateTime($displayReturn)
        )->days
    );

    $displayAmount = $displayDays * (float)$booking['price_per_day'];
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Edit Booking | RentaGo</title>

    <link rel="stylesheet" href="../assets/style.css">

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <style>
        :root {
            --gold: #d5ad65;
            --gold-light: #f0d6a4;
            --black: #000000;
            --card: #090909;
            --card-light: #111111;
            --border: #303030;
            --text: #f5f5f5;
            --muted: #999999;
            --sidebar-size: 250px;
        }

        * {
            box-sizing: border-box;
        }

        html,
        body {
            width: 100%;
            min-height: 100%;
            margin: 0;
            background: var(--black) !important;
            color: var(--text);
            font-family: 'DM Sans', sans-serif;
            overflow-x: hidden;
        }

        /* MAIN LAYOUT */

        .app-layout {
            display: flex;
            width: 100%;
            min-height: 100vh;
            background: var(--black);
        }

        .main-content {
            display: block;
            flex: 1 1 auto;
            width: calc(100% - var(--sidebar-size)) !important;
            min-width: 0;
            min-height: 100vh;
            margin-left: var(--sidebar-size) !important;
            padding: 0 !important;
            background: var(--black) !important;
            overflow-x: hidden;
        }

        /* TOPBAR */

        .cust-topbar {
            position: relative;
            z-index: 2;
            width: 100%;
            min-height: 78px;
            display: flex;
            align-items: center;
            gap: 15px;
            padding: 15px 30px;
            background: #080808;
            border-bottom: 1px solid #292929;
        }

        .cust-menu-btn {
            display: none;
            flex-shrink: 0;
            width: 40px;
            height: 40px;
            align-items: center;
            justify-content: center;
            color: var(--gold);
            background: #111;
            border: 1px solid var(--border);
            border-radius: 9px;
            cursor: pointer;
            font-size: 17px;
        }

        .cust-menu-btn:hover {
            color: var(--gold-light);
            border-color: var(--gold);
        }

        .cust-topbar-info {
            min-width: 0;
        }

        .cust-topbar-breadcrumb {
            margin-bottom: 4px;
            color: var(--muted);
            font-size: 11px;
        }

        .cust-topbar-breadcrumb span {
            color: var(--gold);
        }

        .cust-topbar-title {
            margin: 0;
            color: #fff !important;
            font-family: 'Manrope', sans-serif;
            font-size: 21px;
            font-weight: 800;
        }

        /* PAGE CONTAINER */

        .booking-edit-page {
            width: 100%;
            max-width: 1250px;
            min-width: 0;
            margin: 0 auto;
            padding: 30px;
        }

        .booking-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 20px;
            margin-bottom: 25px;
        }

        .booking-eyebrow {
            margin-bottom: 9px;
            color: var(--gold);
            font-size: 10px;
            font-weight: 800;
            letter-spacing: 2px;
            text-transform: uppercase;
        }

        .booking-heading h1 {
            margin: 0 0 7px;
            color: white;
            font-family: 'Manrope', sans-serif;
            font-size: 28px;
            font-weight: 800;
        }

        .booking-heading p {
            margin: 0;
            color: var(--muted);
            font-size: 13px;
            line-height: 1.6;
        }

        .heading-icon {
            width: 55px;
            height: 55px;
            flex-shrink: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--gold);
            background: rgba(213,173,101,.09);
            border: 1px solid rgba(213,173,101,.3);
            border-radius: 13px;
            font-size: 22px;
        }

        /* ALERTS */

        .booking-alert {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            padding: 15px 18px;
            margin-bottom: 20px;
            border-radius: 9px;
            font-size: 12px;
            font-weight: 700;
            line-height: 1.6;
        }

        .booking-alert.success {
            color: #8ee0a5;
            background: rgba(22,101,52,.13);
            border: 1px solid rgba(34,197,94,.3);
        }

        .booking-alert.error {
            color: #ff9999;
            background: rgba(220,38,38,.10);
            border: 1px solid rgba(220,38,38,.3);
        }

        .booking-alert-content {
            min-width: 0;
        }

        .booking-alert-content p {
            margin: 5px 0 0;
            font-weight: 500;
        }

        /* CARDS */

        .booking-card {
            width: 100%;
            overflow: hidden;
            margin-bottom: 20px;
            background: var(--card);
            border: 1px solid var(--border);
            border-radius: 13px;
        }

        .booking-card-header {
            min-height: 76px;
            display: flex;
            align-items: center;
            gap: 13px;
            padding: 18px 22px;
            border-bottom: 1px solid var(--border);
        }

        .booking-card-icon {
            width: 42px;
            height: 42px;
            flex-shrink: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--gold);
            background: rgba(213,173,101,.09);
            border: 1px solid rgba(213,173,101,.18);
            border-radius: 10px;
            font-size: 16px;
        }

        .booking-card-header h2 {
            margin: 0 0 4px;
            color: white;
            font-family: 'Manrope', sans-serif;
            font-size: 14px;
            font-weight: 800;
        }

        .booking-card-header p {
            margin: 0;
            color: var(--muted);
            font-size: 11px;
            line-height: 1.5;
        }

        .booking-card-body {
            padding: 22px;
        }

        /* INFORMATION GRID */

        .booking-info-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 13px;
        }

        .booking-info-item {
            min-width: 0;
            padding: 16px;
            background: #101010;
            border: 1px solid #292929;
            border-radius: 9px;
        }

        .booking-info-item small {
            display: block;
            margin-bottom: 8px;
            color: var(--muted);
            font-size: 10px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: .5px;
        }

        .booking-info-item strong {
            display: block;
            color: #f3f3f3;
            font-size: 13px;
            font-weight: 700;
            overflow-wrap: anywhere;
        }

        .booking-info-item.highlight {
            background: #17130c;
            border-color: rgba(213,173,101,.35);
        }

        .booking-info-item.highlight strong {
            color: var(--gold-light);
        }

        .booking-info-item.total strong {
            color: var(--gold-light);
            font-family: 'Manrope', sans-serif;
            font-size: 23px;
        }

        .booking-info-note {
            margin-top: 7px;
            color: var(--muted);
            font-size: 10px;
            line-height: 1.5;
        }

        /* FORM */

        .booking-form-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 20px;
        }

        .booking-form-group {
            min-width: 0;
            display: flex;
            flex-direction: column;
            gap: 9px;
        }

        .booking-form-group label {
            color: #e8e8e8;
            font-size: 12px;
            font-weight: 700;
        }

        .booking-form-group label span {
            color: #ff8585;
        }

        .booking-form-control {
            width: 100%;
            max-width: 100%;
            height: 46px;
            padding: 0 13px;
            color: white;
            background: #101010;
            border: 1px solid #353535;
            border-radius: 8px;
            outline: none;
            font-family: 'DM Sans', sans-serif;
            font-size: 12px;
        }

        .booking-form-control:focus {
            border-color: var(--gold);
            box-shadow: 0 0 0 3px rgba(213,173,101,.08);
        }

        .booking-form-control:disabled {
            color: #999;
            background: #171717;
            border-color: #292929;
            cursor: not-allowed;
            opacity: 1;
        }

        /* READ-ONLY PICKUP LOCATION */

        .booking-form-control[readonly] {
            color: var(--gold-light);
            background: #17130c;
            border-color: rgba(213,173,101,.3);
            cursor: not-allowed;
        }

        .booking-form-control option {
            color: white;
            background: #111;
        }

        .booking-form-hint {
            color: var(--muted);
            font-size: 10px;
            line-height: 1.5;
        }

        /* TOTAL PREVIEW */

        .booking-total-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 13px;
            margin-top: 20px;
        }

        /* ACTIONS */

        .booking-actions {
            display: flex;
            justify-content: flex-end;
            gap: 10px;
            margin-top: 22px;
            padding-top: 20px;
            border-top: 1px solid #292929;
        }

        .booking-btn {
            min-height: 45px;
            padding: 0 19px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            border-radius: 8px;
            font-family: 'DM Sans', sans-serif;
            font-size: 12px;
            font-weight: 800;
            text-decoration: none;
            cursor: pointer;
            transition: .2s;
        }

        .booking-btn.primary {
            color: #080808;
            background: var(--gold);
            border: 1px solid var(--gold);
        }

        .booking-btn.primary:hover {
            color: #000;
            background: var(--gold-light);
            border-color: var(--gold-light);
            transform: translateY(-1px);
        }

        .booking-btn.secondary {
            color: #ccc;
            background: transparent;
            border: 1px solid #414141;
        }

        .booking-btn.secondary:hover {
            color: var(--gold);
            border-color: var(--gold);
        }

        /* MOBILE OVERLAY */

        .sidebar-overlay {
            display: none;
        }

        /* TABLET */

        @media (max-width: 1024px) {
            .booking-edit-page {
                padding: 25px 22px;
            }

            .booking-total-grid {
                grid-template-columns: repeat(3, minmax(0, 1fr));
            }
        }

        /* MOBILE SIDEBAR AND CONTENT */

        @media (max-width: 768px) {
            .main-content {
                width: 100% !important;
                max-width: 100% !important;
                margin-left: 0 !important;
                padding: 0 !important;
            }

            .cust-menu-btn {
                display: inline-flex;
            }

            .cust-topbar {
                min-height: 68px;
                padding: 12px 16px;
            }

            .cust-topbar-title {
                font-size: 18px;
            }

            .booking-edit-page {
                width: 100%;
                max-width: 100%;
                margin: 0 auto;
                padding: 22px 18px;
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

            .sidebar.show {
                transform: translateX(0) !important;
            }

            .sidebar-overlay {
                position: fixed;
                inset: 0;
                z-index: 1000;
                display: block;
                visibility: hidden;
                opacity: 0;
                background: rgba(0,0,0,.65);
                transition: opacity .25s ease, visibility .25s ease;
            }

            .sidebar-overlay.show {
                visibility: visible;
                opacity: 1;
            }

            body.sidebar-open {
                overflow: hidden;
            }
        }

        /* SMALL TABLET / LARGE PHONE */

        @media (max-width: 600px) {
            .booking-edit-page {
                padding: 18px 14px;
            }

            .booking-heading {
                align-items: flex-start;
                gap: 12px;
                margin-bottom: 20px;
            }

            .booking-heading h1 {
                font-size: 23px;
            }

            .booking-heading p {
                font-size: 11px;
            }

            .heading-icon {
                width: 45px;
                height: 45px;
                font-size: 18px;
            }

            .booking-card-header {
                padding: 15px;
            }

            .booking-card-body {
                padding: 15px;
            }

            .booking-info-grid,
            .booking-form-grid {
                grid-template-columns: 1fr;
            }

            .booking-total-grid {
                grid-template-columns: 1fr;
            }

            .booking-actions {
                flex-direction: column-reverse;
            }

            .booking-btn {
                width: 100%;
            }
        }

        /* VERY SMALL PHONES */

        @media (max-width: 380px) {
            .cust-topbar {
                padding: 11px 12px;
                gap: 10px;
            }

            .cust-topbar-title {
                font-size: 16px;
            }

            .cust-topbar-breadcrumb {
                font-size: 9px;
            }

            .booking-edit-page {
                padding: 15px 10px;
            }

            .booking-heading h1 {
                font-size: 21px;
            }

            .booking-card-header h2 {
                font-size: 13px;
            }

            .booking-card-header p {
                font-size: 10px;
            }

            .booking-card-body {
                padding: 12px;
            }

            .booking-info-item {
                padding: 13px;
            }
        }
    </style>
</head>

<body>

<div class="app-layout">

    <?php include __DIR__ . '/../includes/sidebar.php'; ?>

    <div class="sidebar-overlay" id="sidebarOverlay"></div>

    <main class="main-content">

        <!-- TOPBAR -->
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
                    Pages / Management / <span>Bookings</span>
                </div>

                <h2 class="cust-topbar-title">Manage Bookings</h2>
            </div>

        </header>

        <section class="booking-edit-page">

            <!-- PAGE HEADING -->
            <div class="booking-heading">

                <div>
                    <div class="booking-eyebrow">
                        Reservation Center / Booking Details
                    </div>

                    <h1>Edit Booking</h1>

                    <p>
                        Manage customer reservations, rental dates, and booking status.
                    </p>
                </div>

                <div class="heading-icon">
                    <i class="fa-solid fa-calendar-check"></i>
                </div>

            </div>

            <!-- SUCCESS MESSAGE -->
            <?php if ($success): ?>

                <div class="booking-alert success">
                    <i class="fa-solid fa-circle-check"></i>

                    <div class="booking-alert-content">
                        <?= bookingEscape($success) ?>
                    </div>
                </div>

            <?php endif; ?>

            <!-- ERROR MESSAGES -->
            <?php if (!empty($errors)): ?>

                <div class="booking-alert error">
                    <i class="fa-solid fa-circle-exclamation"></i>

                    <div class="booking-alert-content">
                        <strong>Please check the following:</strong>

                        <?php foreach ($errors as $error): ?>
                            <p><?= bookingEscape($error) ?></p>
                        <?php endforeach; ?>
                    </div>
                </div>

            <?php endif; ?>

            <form method="POST" action="edit.php?id=<?= (int)$bookingId ?>">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= bookingEscape($csrfToken) ?>"
                >

                <!-- CUSTOMER INFORMATION -->
                <section class="booking-card">

                    <div class="booking-card-header">

                        <div class="booking-card-icon">
                            <i class="fa-solid fa-user"></i>
                        </div>

                        <div>
                            <h2>Customer Information</h2>
                            <p>Customer details associated with this booking</p>
                        </div>

                    </div>

                    <div class="booking-card-body">

                        <div class="booking-info-grid">

                            <div class="booking-info-item">
                                <small>Customer Name</small>
                                <strong>
                                    <?= bookingEscape($booking['full_name']) ?>
                                </strong>
                            </div>

                            <div class="booking-info-item">
                                <small>Email Address</small>
                                <strong>
                                    <?= bookingEscape($booking['email']) ?>
                                </strong>
                            </div>

                            <div class="booking-info-item">
                                <small>Phone Number</small>
                                <strong>
                                    <?= bookingEscape($booking['phone'] ?: 'Not provided') ?>
                                </strong>
                            </div>

                            <div class="booking-info-item highlight">
                                <small>Booking ID</small>
                                <strong>
                                    #<?= (int)$booking['booking_id'] ?>
                                </strong>
                            </div>

                        </div>

                    </div>

                </section>

                <!-- VEHICLE INFORMATION -->
                <section class="booking-card">

                    <div class="booking-card-header">

                        <div class="booking-card-icon">
                            <i class="fa-solid fa-car"></i>
                        </div>

                        <div>
                            <h2>Vehicle Information</h2>
                            <p>Vehicle assigned to this reservation</p>
                        </div>

                    </div>

                    <div class="booking-card-body">

                        <div class="booking-info-grid">

                            <div class="booking-info-item">
                                <small>Vehicle</small>
                                <strong>
                                    <?= bookingEscape(
                                        trim(
                                            ($booking['brand'] ?? '') . ' ' .
                                            ($booking['vehicle_name'] ?? '')
                                        )
                                    ) ?>
                                </strong>
                            </div>

                            <div class="booking-info-item">
                                <small>Plate Number</small>
                                <strong>
                                    <?= bookingEscape($booking['plate_number']) ?>
                                </strong>
                            </div>

                            <div class="booking-info-item">
                                <small>Price Per Day</small>
                                <strong>
                                    <?= bookingMoney($booking['price_per_day']) ?>
                                </strong>

                                <div class="booking-info-note">
                                    Fixed vehicle rate. Editing this booking will not change the vehicle's daily price.
                                </div>
                            </div>

                            <div class="booking-info-item">
                                <small>Rental Status</small>
                                <strong>
                                    <?= bookingEscape($rental['rental_status'] ?? 'Not started') ?>
                                </strong>
                            </div>

                        </div>

                    </div>

                </section>

                <!-- RENTAL INFORMATION -->
                <section class="booking-card">

                    <div class="booking-card-header">

                        <div class="booking-card-icon">
                            <i class="fa-solid fa-calendar-days"></i>
                        </div>

                        <div>
                            <h2>Rental Information</h2>
                            <p>Update the scheduled pickup and return dates</p>
                        </div>

                    </div>

                    <div class="booking-card-body">

                        <div class="booking-form-grid">

                            <!-- PICKUP DATE -->
                            <div class="booking-form-group">

                                <label for="pickup_date">
                                    Pickup Date <span>*</span>
                                </label>

                                <?php if ($isRentalStarted || $isRentalReturned): ?>

                                    <input
                                        type="date"
                                        class="booking-form-control"
                                        value="<?= bookingEscape($booking['pickup_date']) ?>"
                                        disabled
                                    >

                                    <input
                                        type="hidden"
                                        name="pickup_date"
                                        value="<?= bookingEscape($booking['pickup_date']) ?>"
                                    >

                                    <small class="booking-form-hint">
                                        Pickup date is locked because the rental has already started.
                                    </small>

                                <?php else: ?>

                                    <input
                                        type="date"
                                        id="pickup_date"
                                        name="pickup_date"
                                        class="booking-form-control"
                                        value="<?= bookingEscape($displayPickup) ?>"
                                        required
                                    >

                                    <small class="booking-form-hint">
                                        Select the scheduled vehicle pickup date.
                                    </small>

                                <?php endif; ?>

                            </div>

                            <!-- RETURN DATE -->
                            <div class="booking-form-group">

                                <label for="return_date">
                                    Return Date <span>*</span>
                                </label>

                                <?php if ($isRentalReturned): ?>

                                    <input
                                        type="date"
                                        class="booking-form-control"
                                        value="<?= bookingEscape($booking['return_date']) ?>"
                                        disabled
                                    >

                                    <input
                                        type="hidden"
                                        name="return_date"
                                        value="<?= bookingEscape($booking['return_date']) ?>"
                                    >

                                    <small class="booking-form-hint">
                                        Return date is locked because this rental has already been returned.
                                    </small>

                                <?php else: ?>

                                    <input
                                        type="date"
                                        id="return_date"
                                        name="return_date"
                                        class="booking-form-control"
                                        value="<?= bookingEscape($displayReturn) ?>"
                                        required
                                    >

                                    <small class="booking-form-hint">
                                        Select a return date later than the pickup date.
                                    </small>

                                <?php endif; ?>

                            </div>

                            <!-- PICKUP LOCATION -->
                            <div class="booking-form-group">

                                <label for="pickup_location">
                                    Pickup Location
                                </label>

                                <input
                                    type="text"
                                    id="pickup_location"
                                    class="booking-form-control"
                                    value="<?= bookingEscape($displayPickupLocation) ?>"
                                    readonly
                                    aria-readonly="true"
                                >

                                <small class="booking-form-hint">
                                    All vehicles must be picked up at the RentaGo Store.
                                </small>

                            </div>

                        </div>

                        <!-- TOTAL PREVIEW -->
                        <div class="booking-total-grid">

                            <div class="booking-info-item">
                                <small>Total Rental Days</small>

                                <strong id="totalDays">
                                    <?= (int)$displayDays ?>
                                    <?= $displayDays === 1 ? 'day' : 'days' ?>
                                </strong>
                            </div>

                            <div class="booking-info-item">
                                <small>Daily Rental Rate</small>

                                <strong>
                                    <?= bookingMoney($booking['price_per_day']) ?>
                                </strong>
                            </div>

                            <div class="booking-info-item total highlight">
                                <small>Updated Total Amount</small>

                                <strong id="totalAmount">
                                    <?= bookingMoney($displayAmount) ?>
                                </strong>

                                <div class="booking-info-note">
                                    Rental days × fixed vehicle price per day.
                                </div>
                            </div>

                        </div>

                    </div>

                </section>

                <!-- BOOKING STATUS -->
                <section class="booking-card">

                    <div class="booking-card-header">

                        <div class="booking-card-icon">
                            <i class="fa-solid fa-list-check"></i>
                        </div>

                        <div>
                            <h2>Booking Status</h2>
                            <p>Manage the current reservation status</p>
                        </div>

                    </div>

                    <div class="booking-card-body">

                        <div class="booking-form-group">

                            <label for="booking_status">
                                Select Booking Status <span>*</span>
                            </label>

                            <select
                                name="booking_status"
                                id="booking_status"
                                class="booking-form-control"
                                required
                            >

                                <?php foreach ($allowedStatuses as $statusOption): ?>

                                    <option
                                        value="<?= bookingEscape($statusOption) ?>"
                                        <?= $displayStatus === $statusOption ? 'selected' : '' ?>
                                    >
                                        <?= bookingEscape($statusOption) ?>
                                    </option>

                                <?php endforeach; ?>

                            </select>

                            <small class="booking-form-hint">
                                Approving a booking automatically creates a rental record if one does not already exist.
                            </small>

                        </div>

                        <div class="booking-actions">

                            <a href="index.php" class="booking-btn secondary">
                                <i class="fa-solid fa-arrow-left"></i>
                                Cancel
                            </a>

                            <button type="submit" class="booking-btn primary">
                                <i class="fa-solid fa-floppy-disk"></i>
                                Save Changes
                            </button>

                        </div>

                    </div>

                </section>

            </form>

        </section>

    </main>

</div>

<script>
document.addEventListener('DOMContentLoaded', function () {

    /* =========================
       LIVE RENTAL TOTAL
    ========================= */

    const pickupInput = document.querySelector('[name="pickup_date"]');
    const returnInput = document.querySelector('[name="return_date"]');

    const totalDaysElement = document.getElementById('totalDays');
    const totalAmountElement = document.getElementById('totalAmount');

    const pricePerDay = <?= json_encode((float)$booking['price_per_day']) ?>;

    function updateRentalTotal() {

        if (!pickupInput || !returnInput) return;

        if (!pickupInput.value || !returnInput.value) return;

        const pickup = new Date(pickupInput.value + 'T00:00:00');
        const returned = new Date(returnInput.value + 'T00:00:00');

        const difference = returned.getTime() - pickup.getTime();
        const days = Math.round(difference / 86400000);

        if (days < 1) {
            totalDaysElement.textContent = 'Invalid dates';
            totalAmountElement.textContent = '—';
            return;
        }

        const amount = days * pricePerDay;

        totalDaysElement.textContent =
            days + (days === 1 ? ' day' : ' days');

        totalAmountElement.textContent =
            new Intl.NumberFormat('en-PH', {
                style: 'currency',
                currency: 'PHP'
            }).format(amount);
    }

    if (pickupInput && !pickupInput.disabled) {
        pickupInput.addEventListener('change', updateRentalTotal);
    }

    if (returnInput && !returnInput.disabled) {
        returnInput.addEventListener('change', updateRentalTotal);
    }

    updateRentalTotal();

    /* =========================
       MOBILE SIDEBAR
    ========================= */

    const menuToggle = document.getElementById('menuToggle');
    const sidebar = document.getElementById('sidebar');
    const overlay = document.getElementById('sidebarOverlay');

    function closeSidebar() {

        if (!sidebar || !overlay || !menuToggle) return;

        sidebar.classList.remove('show');
        overlay.classList.remove('show');
        document.body.classList.remove('sidebar-open');

        menuToggle.setAttribute('aria-expanded', 'false');
    }

    function openSidebar() {

        if (!sidebar || !overlay || !menuToggle) return;

        sidebar.classList.add('show');
        overlay.classList.add('show');
        document.body.classList.add('sidebar-open');

        menuToggle.setAttribute('aria-expanded', 'true');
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