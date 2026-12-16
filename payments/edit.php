
<?php
require_once '../config/database.php';
require_once '../includes/functions.php';
require_once '../includes/auth.php';

requireAdmin();

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$paymentId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$paymentId || $paymentId < 1) {
    $_SESSION['error'] = 'Invalid payment ID.';
    redirect('index.php');
    exit;
}

$methods = ['Cash', 'GCash', 'Bank Transfer'];
$statuses = ['Pending', 'Paid', 'Failed', 'Refunded'];

$errors = [];
$loadError = false;
$payment = null;

function paymentEditEscape($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

/* LOAD PAYMENT INFORMATION */
try {
    $stmt = $pdo->prepare("
        SELECT
            p.*,
            b.booking_id,
            u.full_name,
            u.email,
            v.vehicle_name,
            v.brand,
            v.plate_number
        FROM payments p
        INNER JOIN bookings b ON p.booking_id = b.booking_id
        INNER JOIN users u ON b.user_id = u.user_id
        INNER JOIN vehicles v ON b.vehicle_id = v.vehicle_id
        WHERE p.payment_id = ?
        LIMIT 1
    ");

    $stmt->execute([$paymentId]);
    $payment = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$payment) {
        $_SESSION['error'] = 'Payment record not found.';
        redirect('index.php');
        exit;
    }

} catch (PDOException $e) {
    error_log(
        date('[Y-m-d H:i:s] ') .
        'Payment edit load error: ' .
        $e->getMessage() . PHP_EOL,
        3,
        __DIR__ . '/../logs/error.log'
    );

    $loadError = true;
}

/* DEFAULT VALUES */
$amount = $payment['amount'] ?? '';
$method = $payment['payment_method'] ?? 'Cash';
$status = $payment['payment_status'] ?? 'Pending';
$reference = $payment['reference_number'] ?? '';

/* PROCESS FORM */
if (!$loadError && $_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals($_SESSION['csrf_token'], $token)
    ) {
        $errors[] = 'Invalid request. Please refresh the page and try again.';
    }

    $amount = trim((string)($_POST['amount'] ?? ''));
    $method = trim((string)($_POST['payment_method'] ?? ''));
    $status = trim((string)($_POST['payment_status'] ?? ''));
    $reference = trim((string)($_POST['reference_number'] ?? ''));

    /* VALIDATE AMOUNT */
    if (
        $amount === '' ||
        !preg_match('/^\d{1,9}(?:\.\d{1,2})?$/', $amount) ||
        !is_numeric($amount) ||
        !is_finite((float)$amount) ||
        (float)$amount <= 0 ||
        (float)$amount > 999999999.99
    ) {
        $errors[] = 'Enter a valid payment amount greater than zero with up to two decimal places.';
    }

    /* VALIDATE METHOD */
    if (!in_array($method, $methods, true)) {
        $errors[] = 'Please select a valid payment method.';
    }

    /* VALIDATE STATUS */
    if (!in_array($status, $statuses, true)) {
        $errors[] = 'Please select a valid payment status.';
    }

    /* VALIDATE REFERENCE */
    if (strlen($reference) > 100) {
        $errors[] = 'Reference number must not exceed 100 characters.';
    }

    /* UPDATE PAYMENT */
    if (empty($errors)) {
        try {
            $pdo->beginTransaction();

            $lockStmt = $pdo->prepare("
                SELECT payment_id, payment_date
                FROM payments
                WHERE payment_id = ?
                FOR UPDATE
            ");

            $lockStmt->execute([$paymentId]);
            $currentPayment = $lockStmt->fetch(PDO::FETCH_ASSOC);

            if (!$currentPayment) {
                throw new RuntimeException('Payment record no longer exists.');
            }

            $paymentDate = $currentPayment['payment_date'];

            if ($status === 'Paid' && empty($paymentDate)) {
                $paymentDate = date('Y-m-d H:i:s');
            }

            if ($status !== 'Paid') {
                $paymentDate = null;
            }

            $updateStmt = $pdo->prepare("
                UPDATE payments
                SET
                    amount = ?,
                    payment_method = ?,
                    payment_status = ?,
                    reference_number = ?,
                    payment_date = ?
                WHERE payment_id = ?
            ");

            $updateStmt->execute([
                round((float)$amount, 2),
                $method,
                $status,
                $reference !== '' ? $reference : null,
                $paymentDate,
                $paymentId
            ]);

            $pdo->commit();

            $_SESSION['success'] = 'Payment information updated successfully.';
            redirect('index.php');
            exit;

        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log(
                date('[Y-m-d H:i:s] ') .
                'Payment edit update error: ' .
                $e->getMessage() . PHP_EOL,
                3,
                __DIR__ . '/../logs/error.log'
            );

            $errors[] = 'Unable to update payment. Please try again.';
        }
    }
}

$initialStatusClass = strtolower($status);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Edit Payment | RentaGo</title>

    <link rel="stylesheet" href="../assets/style.css">

    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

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
        background: var(--black) !important;
        color: var(--text);
        font-family: 'DM Sans', sans-serif;
    }

    /* MAIN LAYOUT FIX */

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
        background: var(--black) !important;
        overflow-x: hidden;
    }

    /* TOPBAR */

    .cust-topbar {
        width: 100%;
        min-height: 76px;
        display: flex;
        align-items: center;
        gap: 16px;
        padding: 15px 30px;
        background: #080808 !important;
        border-bottom: 1px solid #292929;
    }

    .cust-menu-btn {
        width: 40px;
        height: 40px;
        flex: 0 0 40px;
        display: flex;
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
        color: var(--muted);
        font-size: 11px;
        margin-bottom: 4px;
    }

    .cust-topbar-breadcrumb span {
        color: var(--gold);
    }

    .cust-topbar-title {
        margin: 0;
        color: white !important;
        font-family: 'Manrope', sans-serif;
        font-size: 21px;
        font-weight: 800;
    }

    /* PAGE */

    .payment-edit-page {
        width: 100%;
        max-width: 1450px;
        margin: 0 auto;
        padding: 30px 35px 45px;
    }

    .payment-heading {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 20px;
        margin-bottom: 25px;
    }

    .payment-eyebrow {
        color: var(--gold);
        font-size: 10px;
        font-weight: 800;
        letter-spacing: 2px;
        text-transform: uppercase;
        margin-bottom: 9px;
    }

    .payment-heading h1 {
        margin: 0 0 7px;
        color: white;
        font-family: 'Manrope', sans-serif;
        font-size: 28px;
        font-weight: 800;
    }

    .payment-heading p {
        margin: 0;
        color: var(--muted);
        font-size: 13px;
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

    /* ALERT */

    .payment-alert {
        padding: 15px 18px;
        margin-bottom: 20px;
        border-radius: 9px;
        font-size: 12px;
        font-weight: 700;
    }

    .payment-alert.error {
        color: #ff9999;
        background: rgba(220,38,38,.10);
        border: 1px solid rgba(220,38,38,.3);
    }

    .payment-alert p {
        margin: 7px 0 0;
        font-weight: 500;
    }

    /* GRID */

    .payment-edit-grid {
        display: grid;
        grid-template-columns: minmax(0, .9fr) minmax(0, 1.1fr);
        gap: 20px;
        align-items: start;
        width: 100%;
        min-width: 0;
    }

    /* CARDS */

    .payment-card {
        min-width: 0;
        overflow: hidden;
        background: var(--card);
        border: 1px solid var(--border);
        border-radius: 13px;
    }

    .payment-card-header {
        min-height: 78px;
        display: flex;
        align-items: center;
        gap: 13px;
        padding: 18px 22px;
        border-bottom: 1px solid var(--border);
    }

    .payment-card-icon {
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

    .payment-card-header h3 {
        margin: 0 0 4px;
        color: white;
        font-family: 'Manrope', sans-serif;
        font-size: 14px;
        font-weight: 800;
    }

    .payment-card-header p {
        margin: 0;
        color: var(--muted);
        font-size: 11px;
    }

    .payment-card-body {
        min-width: 0;
        padding: 22px;
    }

    /* PAYMENT ID */

    .payment-id-banner {
        padding: 19px;
        margin-bottom: 18px;
        background: linear-gradient(135deg, #17130c, #0c0c0c);
        border: 1px solid rgba(213,173,101,.28);
        border-radius: 10px;
    }

    .payment-id-banner small {
        color: var(--muted);
        font-size: 10px;
        font-weight: 800;
        letter-spacing: 1px;
        text-transform: uppercase;
    }

    .payment-id-banner h2 {
        margin: 7px 0 0;
        color: var(--gold-light);
        font-family: 'Manrope', sans-serif;
        font-size: 27px;
        font-weight: 800;
    }

    /* INFORMATION */

    .info-list {
        display: flex;
        flex-direction: column;
    }

    .info-row {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 15px;
        padding: 14px 0;
        border-bottom: 1px solid #242424;
    }

    .info-row:last-child {
        border-bottom: none;
    }

    .info-label {
        display: flex;
        align-items: center;
        gap: 9px;
        color: var(--muted);
        font-size: 11px;
    }

    .info-label i {
        width: 15px;
        color: var(--gold);
    }

    .info-value {
        max-width: 60%;
        color: #f1f1f1;
        font-size: 12px;
        font-weight: 700;
        text-align: right;
        overflow-wrap: anywhere;
    }

    .vehicle-info {
        padding: 17px;
        margin-top: 18px;
        background: #101010;
        border: 1px solid #292929;
        border-radius: 10px;
    }

    .vehicle-info-label {
        margin-bottom: 10px;
        color: var(--gold);
        font-size: 10px;
        font-weight: 800;
        letter-spacing: 1px;
        text-transform: uppercase;
    }

    .vehicle-info h4 {
        margin: 0 0 8px;
        color: white;
        font-family: 'Manrope', sans-serif;
        font-size: 16px;
        font-weight: 800;
        overflow-wrap: anywhere;
    }

    .vehicle-info p {
        margin: 0;
        color: var(--muted);
        font-size: 11px;
        overflow-wrap: anywhere;
    }

    .vehicle-info p i {
        margin-right: 5px;
        color: var(--gold);
    }

    /* FORM */

    .form-group {
        min-width: 0;
        margin-bottom: 19px;
    }

    .form-group label {
        display: block;
        margin-bottom: 9px;
        color: #e8e8e8;
        font-size: 12px;
        font-weight: 700;
    }

    .form-group label span {
        color: #ff8585;
    }

    .form-control {
        display: block;
        width: 100%;
        max-width: 100%;
        min-width: 0;
        height: 46px;
        padding: 0 13px;
        color: white;
        background: #101010 !important;
        border: 1px solid #353535 !important;
        border-radius: 8px;
        outline: none;
        font-family: 'DM Sans', sans-serif;
        font-size: 12px;
        transition: .2s;
    }

    .form-control:focus {
        border-color: var(--gold) !important;
        box-shadow: 0 0 0 3px rgba(213,173,101,.08);
    }

    .form-control::placeholder {
        color: #777;
    }

    .form-control option {
        color: white;
        background: #111;
    }

    .amount-wrapper {
        position: relative;
    }

    .amount-wrapper .currency {
        position: absolute;
        top: 50%;
        left: 14px;
        transform: translateY(-50%);
        color: var(--gold);
        font-size: 13px;
        font-weight: 800;
        pointer-events: none;
    }

    .amount-wrapper input {
        padding-left: 35px;
    }

    .form-hint {
        display: block;
        margin-top: 7px;
        color: var(--muted);
        font-size: 10px;
        line-height: 1.5;
    }

    /* STATUS PREVIEW */

    .status-preview {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        padding: 14px;
        margin-bottom: 20px;
        background: #101010;
        border: 1px solid #292929;
        border-radius: 9px;
    }

    .status-preview-label {
        color: var(--muted);
        font-size: 11px;
        font-weight: 700;
    }

    .status-badge {
        display: inline-flex;
        align-items: center;
        gap: 7px;
        padding: 7px 11px;
        border-radius: 30px;
        font-size: 10px;
        font-weight: 800;
    }

    .status-badge::before {
        content: "";
        width: 6px;
        height: 6px;
        border-radius: 50%;
        background: currentColor;
    }

    .status-badge.paid {
        color: #77dfb2;
        background: rgba(5,150,105,.15);
    }

    .status-badge.pending {
        color: #f0c879;
        background: rgba(217,153,43,.15);
    }

    .status-badge.failed {
        color: #ff9696;
        background: rgba(220,38,38,.15);
    }

    .status-badge.refunded {
        color: #c1a0ff;
        background: rgba(124,58,237,.15);
    }

    /* BUTTONS */

    .form-actions {
        display: flex;
        flex-wrap: wrap;
        gap: 10px;
        padding-top: 7px;
    }

    .save-btn,
    .cancel-btn {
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

    .save-btn {
        flex: 1;
        color: #080808;
        background: var(--gold);
        border: 1px solid var(--gold);
    }

    .save-btn:hover {
        color: #000;
        background: var(--gold-light);
        border-color: var(--gold-light);
        transform: translateY(-1px);
    }

    .cancel-btn {
        color: #ccc;
        background: transparent;
        border: 1px solid #414141;
    }

    .cancel-btn:hover {
        color: var(--gold);
        border-color: var(--gold);
    }

    /* LOAD ERROR */

    .payment-load-error {
        padding: 45px 20px;
        text-align: center;
        background: #090909;
        border: 1px solid #3b2525;
        border-radius: 12px;
    }

    .payment-load-error > i {
        margin-bottom: 13px;
        color: #ff8585;
        font-size: 34px;
    }

    .payment-load-error h3 {
        margin: 0 0 8px;
        color: white;
        font-size: 17px;
    }

    .payment-load-error p {
        margin-bottom: 20px;
        color: var(--muted);
        font-size: 12px;
    }

    /* TABLET */

    @media (max-width: 1100px) {
        .payment-edit-page {
            padding: 25px 22px 35px;
        }

        .payment-edit-grid {
            grid-template-columns: 1fr;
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

        .cust-topbar {
            position: sticky;
            top: 0;
            z-index: 50;
            min-height: 65px;
            padding: 12px 17px;
        }

        .cust-topbar-title {
            font-size: 18px;
        }

        .payment-edit-page {
            width: 100%;
            max-width: 100%;
            padding: 22px 18px 30px;
        }

        /* MOBILE SIDEBAR */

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
            background: rgba(0,0,0,.72);
            z-index: 1000;
        }

        #sidebarOverlay.show {
            display: block;
        }
    }

    /* SMALL MOBILE */

    @media (max-width: 550px) {

        .payment-edit-page {
            padding: 17px 13px 25px;
        }

        .payment-heading h1 {
            font-size: 23px;
        }

        .payment-heading p {
            font-size: 11px;
            line-height: 1.6;
        }

        .heading-icon {
            width: 45px;
            height: 45px;
            font-size: 18px;
        }

        .payment-card-header {
            padding: 16px;
        }

        .payment-card-body {
            padding: 16px;
        }

        .info-row {
            gap: 8px;
        }

        .info-value {
            max-width: 58%;
            font-size: 11px;
        }

        .form-actions {
            flex-direction: column;
        }

        .save-btn,
        .cancel-btn {
            width: 100%;
        }
    }
    </style>
</head>

<body>

<div class="app-layout">

    <?php include '../includes/sidebar.php'; ?>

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
                    Pages / Management / <span>Payments</span>
                </div>

                <h2 class="cust-topbar-title">Manage Payments</h2>
            </div>

        </header>

        <section class="payment-edit-page">

            <!-- PAGE HEADING -->
            <div class="payment-heading">

                <div>
                    <div class="payment-eyebrow">
                        Finance Center / Payment Details
                    </div>

                    <h1>Edit Payment</h1>

                    <p>
                        Manage and update customer payment information.
                    </p>
                </div>

                <div class="heading-icon">
                    <i class="fa-solid fa-file-invoice-dollar"></i>
                </div>

            </div>

            <?php if ($loadError): ?>

                <div class="payment-load-error">
                    <i class="fa-solid fa-triangle-exclamation"></i>

                    <h3>Unable to Load Payment Information</h3>

                    <p>Please try again later.</p>

                    <a href="index.php" class="cancel-btn">
                        <i class="fa-solid fa-arrow-left"></i>
                        Back to Payments
                    </a>
                </div>

            <?php else: ?>

                <!-- VALIDATION ERRORS -->
                <?php if (!empty($errors)): ?>

                    <div class="payment-alert error">
                        <i class="fa-solid fa-circle-exclamation"></i>
                        Please check the following:

                        <?php foreach ($errors as $error): ?>
                            <p><?= paymentEditEscape($error) ?></p>
                        <?php endforeach; ?>
                    </div>

                <?php endif; ?>

                <div class="payment-edit-grid">

                    <!-- BOOKING INFORMATION -->
                    <section class="payment-card">

                        <div class="payment-card-header">

                            <div class="payment-card-icon">
                                <i class="fa-solid fa-clipboard-list"></i>
                            </div>

                            <div>
                                <h3>Booking Information</h3>
                                <p>Customer and vehicle details</p>
                            </div>

                        </div>

                        <div class="payment-card-body">

                            <div class="payment-id-banner">
                                <small>Payment Transaction ID</small>

                                <h2>
                                    #<?= (int)$payment['payment_id'] ?>
                                </h2>
                            </div>

                            <div class="info-list">

                                <div class="info-row">
                                    <span class="info-label">
                                        <i class="fa-solid fa-bookmark"></i>
                                        Booking ID
                                    </span>

                                    <span class="info-value">
                                        #<?= (int)$payment['booking_id'] ?>
                                    </span>
                                </div>

                                <div class="info-row">
                                    <span class="info-label">
                                        <i class="fa-solid fa-user"></i>
                                        Customer
                                    </span>

                                    <span class="info-value">
                                        <?= paymentEditEscape($payment['full_name']) ?>
                                    </span>
                                </div>

                                <div class="info-row">
                                    <span class="info-label">
                                        <i class="fa-solid fa-envelope"></i>
                                        Email Address
                                    </span>

                                    <span class="info-value">
                                        <?= paymentEditEscape($payment['email']) ?>
                                    </span>
                                </div>

                                <div class="info-row">
                                    <span class="info-label">
                                        <i class="fa-solid fa-calendar"></i>
                                        Created Date
                                    </span>

                                    <span class="info-value">
                                        <?php
                                        $createdDate = $payment['created_at'] ?? null;

                                        echo $createdDate && strtotime($createdDate)
                                            ? paymentEditEscape(date('M d, Y', strtotime($createdDate)))
                                            : 'Not recorded';
                                        ?>
                                    </span>
                                </div>

                                <div class="info-row">
                                    <span class="info-label">
                                        <i class="fa-solid fa-money-bill-wave"></i>
                                        Payment Date
                                    </span>

                                    <span class="info-value">
                                        <?php
                                        $paidDate = $payment['payment_date'] ?? null;

                                        echo $paidDate && strtotime($paidDate)
                                            ? paymentEditEscape(date('M d, Y h:i A', strtotime($paidDate)))
                                            : 'Not paid yet';
                                        ?>
                                    </span>
                                </div>

                            </div>

                            <div class="vehicle-info">

                                <div class="vehicle-info-label">
                                    <i class="fa-solid fa-car"></i>
                                    Rented Vehicle
                                </div>

                                <h4>
                                    <?= paymentEditEscape(trim(($payment['brand'] ?? '') . ' ' . ($payment['vehicle_name'] ?? ''))) ?>
                                </h4>

                                <p>
                                    <i class="fa-solid fa-id-card"></i>
                                    Plate Number:
                                    <?= paymentEditEscape($payment['plate_number']) ?>
                                </p>

                            </div>

                        </div>

                    </section>

                    <!-- EDIT PAYMENT FORM -->
                    <section class="payment-card">

                        <div class="payment-card-header">

                            <div class="payment-card-icon">
                                <i class="fa-solid fa-pen-to-square"></i>
                            </div>

                            <div>
                                <h3>Payment Details</h3>
                                <p>Update transaction information</p>
                            </div>

                        </div>

                        <div class="payment-card-body">

                            <form method="POST" action="edit.php?id=<?= (int)$paymentId ?>">

                                <input
                                    type="hidden"
                                    name="csrf_token"
                                    value="<?= paymentEditEscape($_SESSION['csrf_token']) ?>"
                                >

                                <!-- AMOUNT -->
                                <div class="form-group">

                                    <label for="amount">
                                        Payment Amount <span>*</span>
                                    </label>

                                    <div class="amount-wrapper">

                                        <span class="currency">₱</span>

                                        <input
                                            type="number"
                                            id="amount"
                                            name="amount"
                                            class="form-control"
                                            step="0.01"
                                            min="0.01"
                                            max="999999999.99"
                                            value="<?= paymentEditEscape($amount) ?>"
                                            placeholder="Enter payment amount"
                                            required
                                        >

                                    </div>

                                    <small class="form-hint">
                                        Enter the total payment amount in Philippine Peso.
                                    </small>

                                </div>

                                <!-- PAYMENT METHOD -->
                                <div class="form-group">

                                    <label for="payment_method">
                                        Payment Method <span>*</span>
                                    </label>

                                    <select
                                        id="payment_method"
                                        name="payment_method"
                                        class="form-control"
                                        required
                                    >

                                        <?php foreach ($methods as $paymentMethod): ?>

                                            <option
                                                value="<?= paymentEditEscape($paymentMethod) ?>"
                                                <?= $method === $paymentMethod ? 'selected' : '' ?>
                                            >
                                                <?= paymentEditEscape($paymentMethod) ?>
                                            </option>

                                        <?php endforeach; ?>

                                    </select>

                                </div>

                                <!-- PAYMENT STATUS -->
                                <div class="form-group">

                                    <label for="payment_status">
                                        Payment Status <span>*</span>
                                    </label>

                                    <select
                                        id="payment_status"
                                        name="payment_status"
                                        class="form-control"
                                        required
                                    >

                                        <?php foreach ($statuses as $paymentStatus): ?>

                                            <option
                                                value="<?= paymentEditEscape($paymentStatus) ?>"
                                                <?= $status === $paymentStatus ? 'selected' : '' ?>
                                            >
                                                <?= paymentEditEscape($paymentStatus) ?>
                                            </option>

                                        <?php endforeach; ?>

                                    </select>

                                    <small class="form-hint">
                                        Setting the status to Paid records the payment date automatically.
                                    </small>

                                </div>

                                <!-- STATUS PREVIEW -->
                                <div class="status-preview">

                                    <span class="status-preview-label">
                                        Selected Payment Status
                                    </span>

                                    <span
                                        class="status-badge <?= paymentEditEscape($initialStatusClass) ?>"
                                        id="statusPreview"
                                    >
                                        <?= paymentEditEscape($status) ?>
                                    </span>

                                </div>

                                <!-- REFERENCE NUMBER -->
                                <div class="form-group">

                                    <label for="reference_number">
                                        Reference Number
                                    </label>

                                    <input
                                        type="text"
                                        id="reference_number"
                                        name="reference_number"
                                        class="form-control"
                                        maxlength="100"
                                        value="<?= paymentEditEscape($reference) ?>"
                                        placeholder="Enter transaction reference number"
                                    >

                                    <small class="form-hint">
                                        Optional for cash payments. Enter the transaction reference when available.
                                    </small>

                                </div>

                                <!-- ACTIONS -->
                                <div class="form-actions">

                                    <button type="submit" class="save-btn">
                                        <i class="fa-solid fa-floppy-disk"></i>
                                        Save Changes
                                    </button>

                                    <a href="index.php" class="cancel-btn">
                                        <i class="fa-solid fa-arrow-left"></i>
                                        Cancel
                                    </a>

                                </div>

                            </form>

                        </div>

                    </section>

                </div>

            <?php endif; ?>

        </section>

    </main>

</div>

<script>
document.addEventListener('DOMContentLoaded', function () {

    /* MOBILE SIDEBAR */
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
            menuToggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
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

    /* PAYMENT STATUS PREVIEW */
    const statusSelect = document.getElementById('payment_status');
    const statusPreview = document.getElementById('statusPreview');

    if (statusSelect && statusPreview) {

        statusSelect.addEventListener('change', function () {

            const selectedStatus = this.value;

            statusPreview.textContent = selectedStatus;
            statusPreview.className =
                'status-badge ' + selectedStatus.toLowerCase();

        });
    }

});
</script>

</body>
</html>
