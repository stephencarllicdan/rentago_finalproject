
<?php
require_once '../config/database.php';
require_once '../includes/functions.php';
require_once '../includes/auth.php';

requireAdmin();

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$paymentId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$paymentId || $paymentId < 1) {
    $_SESSION['error'] = 'Invalid payment ID.';
    redirect('index.php');
    exit;
}

$payment = null;
$receipt = null;
$errors = [];

function receiptEscape($value)
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function receiptDate($value, $format = 'M d, Y')
{
    if (empty($value)) {
        return 'N/A';
    }

    $timestamp = strtotime($value);

    return $timestamp ? date($format, $timestamp) : 'N/A';
}

function receiptLogError($message)
{
    error_log(
        date('[Y-m-d H:i:s] ') . $message . PHP_EOL,
        3,
        __DIR__ . '/../logs/error.log'
    );
}

/*
|--------------------------------------------------------------------------
| LOAD PAYMENT INFORMATION
|--------------------------------------------------------------------------
*/

try {
    $stmt = $pdo->prepare("
        SELECT
            p.payment_id,
            p.booking_id,
            p.amount,
            p.payment_method,
            p.payment_status,
            p.payment_date,
            p.reference_number,
            p.created_at AS payment_created_at,
            u.full_name,
            u.email,
            u.phone,
            v.brand,
            v.vehicle_name,
            v.plate_number,
            b.pickup_date,
            b.return_date
        FROM payments p
        INNER JOIN bookings b
            ON p.booking_id = b.booking_id
        INNER JOIN users u
            ON b.user_id = u.user_id
        INNER JOIN vehicles v
            ON b.vehicle_id = v.vehicle_id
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
    receiptLogError('Receipt payment load error: ' . $e->getMessage());

    die('Unable to load payment information. Please try again later.');
}

/*
|--------------------------------------------------------------------------
| GENERATE RECEIPT
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals($_SESSION['csrf_token'], $token)
    ) {
        $errors[] = 'Invalid request. Please refresh the page and try again.';

    } else {

        try {
            $pdo->beginTransaction();

            /*
             * Lock the payment row and verify its latest status.
             * This prevents generating a receipt using an outdated status.
             */
            $stmt = $pdo->prepare("
                SELECT payment_status
                FROM payments
                WHERE payment_id = ?
                FOR UPDATE
            ");

            $stmt->execute([$paymentId]);
            $lockedPayment = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$lockedPayment) {
                throw new RuntimeException('Payment record not found.');

            } elseif ($lockedPayment['payment_status'] !== 'Paid') {
                throw new RuntimeException(
                    'A receipt can only be generated for paid transactions.'
                );
            }

            // Check if a receipt already exists.
            $stmt = $pdo->prepare("
                SELECT receipt_id
                FROM receipts
                WHERE payment_id = ?
                LIMIT 1
            ");

            $stmt->execute([$paymentId]);
            $existingReceipt = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$existingReceipt) {

                $receiptNumber = 'RGO-' .
                    date('Ymd') . '-' .
                    strtoupper(bin2hex(random_bytes(4)));

                $stmt = $pdo->prepare("
                    INSERT INTO receipts (
                        payment_id,
                        receipt_number,
                        issued_at,
                        notes
                    )
                    VALUES (?, ?, NOW(), ?)
                ");

                $stmt->execute([
                    $paymentId,
                    $receiptNumber,
                    'Official payment receipt'
                ]);
            }

            $pdo->commit();

            // Prevent accidental form resubmission.
            redirect('receipt.php?id=' . $paymentId);
            exit;

        } catch (RuntimeException $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $errors[] = $e->getMessage();

        } catch (PDOException $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            receiptLogError('Receipt generation error: ' . $e->getMessage());

            $errors[] = 'Unable to generate receipt. Please try again.';
        }
    }
}

/*
|--------------------------------------------------------------------------
| RELOAD LATEST PAYMENT AND RECEIPT DATA
|--------------------------------------------------------------------------
*/

try {
    $stmt = $pdo->prepare("
        SELECT payment_status
        FROM payments
        WHERE payment_id = ?
        LIMIT 1
    ");

    $stmt->execute([$paymentId]);
    $latestPayment = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($latestPayment) {
        $payment['payment_status'] = $latestPayment['payment_status'];
    }

    $stmt = $pdo->prepare("
        SELECT
            receipt_id,
            payment_id,
            receipt_number,
            issued_at,
            notes
        FROM receipts
        WHERE payment_id = ?
        LIMIT 1
    ");

    $stmt->execute([$paymentId]);
    $receipt = $stmt->fetch(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    receiptLogError('Receipt reload error: ' . $e->getMessage());

    $errors[] = 'Unable to retrieve the latest receipt information.';
}

$canShowReceipt = (
    $payment['payment_status'] === 'Paid' &&
    !empty($receipt)
);

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Payment Receipt | RentaGo</title>

    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

    <link rel="stylesheet" href="../assets/style.css">

    <style>
        :root {
            --receipt-black: #101114;
            --receipt-dark: #17191e;
            --receipt-panel: #1c1f25;
            --receipt-gold: #d6b46a;
            --receipt-gold-light: #f0d99e;
            --receipt-text: #f5f5f5;
            --receipt-muted: #969ba5;
            --receipt-border: rgba(255,255,255,.08);
        }

        * {
            box-sizing: border-box;
        }

        body {
            background: var(--receipt-black) !important;
            color: var(--receipt-text);
            font-family: 'DM Sans', sans-serif;
        }

        .main-content {
            min-width: 0;
            background: var(--receipt-black) !important;
        }

        .receipt-topbar {
            background: #15171c !important;
            border-bottom: 1px solid var(--receipt-border);
        }

        .receipt-topbar h2 {
            color: white !important;
            font-family: 'Manrope', sans-serif;
            font-size: 18px;
            font-weight: 800;
        }

        .receipt-topbar small {
            color: var(--receipt-muted) !important;
        }

        .receipt-page {
            max-width: 1150px;
            margin: auto;
            padding: 28px;
        }

        /* PAGE HEADING */

        .receipt-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            margin-bottom: 24px;
        }

        .receipt-eyebrow {
            color: var(--receipt-gold);
            font-size: 10px;
            font-weight: 800;
            letter-spacing: 2px;
            text-transform: uppercase;
            margin-bottom: 9px;
        }

        .receipt-heading h1 {
            color: white;
            font-family: 'Manrope', sans-serif;
            font-size: 28px;
            font-weight: 800;
            margin: 0 0 7px;
        }

        .receipt-heading p {
            color: var(--receipt-muted);
            font-size: 13px;
            margin: 0;
        }

        .receipt-heading-icon {
            width: 55px;
            height: 55px;
            display: flex;
            align-items: center;
            justify-content: center;
            border: 1px solid rgba(214,180,106,.35);
            border-radius: 15px;
            background: rgba(214,180,106,.07);
            color: var(--receipt-gold);
            font-size: 22px;
        }

        /* ALERTS */

        .receipt-alert {
            padding: 14px 17px;
            border-radius: 9px;
            margin-bottom: 18px;
            font-size: 12px;
            font-weight: 700;
        }

        .receipt-alert.error {
            background: rgba(220,38,38,.13);
            border: 1px solid rgba(220,38,38,.3);
            color: #ff9696;
        }

        .receipt-alert.warning {
            background: rgba(217,153,43,.12);
            border: 1px solid rgba(217,153,43,.3);
            color: #f0c879;
        }

        .receipt-alert p {
            margin: 5px 0;
        }

        /* PAYMENT STATUS */

        .receipt-status-card {
            background: var(--receipt-panel);
            border: 1px solid var(--receipt-border);
            border-radius: 14px;
            padding: 20px;
            margin-bottom: 22px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 15px;
        }

        .receipt-status-info {
            display: flex;
            align-items: center;
            gap: 14px;
        }

        .receipt-status-icon {
            width: 45px;
            height: 45px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 12px;
            background: rgba(214,180,106,.1);
            color: var(--receipt-gold);
            font-size: 18px;
        }

        .receipt-status-info h3 {
            color: white;
            font-size: 14px;
            margin: 0 0 5px;
        }

        .receipt-status-info p {
            color: var(--receipt-muted);
            font-size: 11px;
            margin: 0;
        }

        .receipt-status-badge {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            padding: 8px 12px;
            border-radius: 30px;
            background: rgba(5,150,105,.15);
            color: #77dfb2;
            font-size: 10px;
            font-weight: 800;
            white-space: nowrap;
        }

        .receipt-status-badge.unpaid {
            background: rgba(217,153,43,.15);
            color: #f0c879;
        }

        /* GENERATE CARD */

        .generate-card {
            max-width: 650px;
            margin: 35px auto;
            padding: 35px;
            text-align: center;
            background: var(--receipt-panel);
            border: 1px solid rgba(214,180,106,.25);
            border-radius: 17px;
        }

        .generate-icon {
            width: 75px;
            height: 75px;
            margin: 0 auto 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 20px;
            background: rgba(214,180,106,.1);
            color: var(--receipt-gold);
            font-size: 30px;
        }

        .generate-card h2 {
            color: white;
            font-family: 'Manrope', sans-serif;
            font-size: 22px;
            margin: 0 0 10px;
        }

        .generate-card p {
            color: var(--receipt-muted);
            font-size: 13px;
            line-height: 1.7;
        }

        .generate-amount {
            color: var(--receipt-gold-light);
            font-family: 'Manrope', sans-serif;
            font-size: 29px;
            font-weight: 800;
            margin: 20px 0;
        }

        .generate-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 9px;
            min-height: 46px;
            padding: 0 23px;
            border: 1px solid var(--receipt-gold);
            border-radius: 9px;
            background: var(--receipt-gold);
            color: #171717;
            font-family: inherit;
            font-size: 12px;
            font-weight: 800;
            cursor: pointer;
            transition: .2s;
        }

        .generate-btn:hover {
            background: var(--receipt-gold-light);
            transform: translateY(-2px);
        }

        /* RECEIPT PAPER */

        .receipt-paper-wrap {
            max-width: 800px;
            margin: 25px auto;
        }

        .receipt-paper {
            background: #ffffff;
            color: #252525;
            padding: 42px;
            border-radius: 4px;
            box-shadow: 0 15px 50px rgba(0,0,0,.25);
        }

        .paper-header {
            text-align: center;
            padding-bottom: 25px;
            margin-bottom: 25px;
            border-bottom: 2px dashed #d6d6d6;
        }

        .paper-logo {
            color: #17191e;
            font-family: 'Manrope', sans-serif;
            font-size: 31px;
            font-weight: 800;
            letter-spacing: 3px;
            margin: 0;
        }

        .paper-logo span {
            color: #b18a3e;
        }

        .paper-subtitle {
            color: #777;
            font-size: 11px;
            margin: 5px 0 20px;
        }

        .paper-title {
            color: #252525;
            font-family: 'Manrope', sans-serif;
            font-size: 19px;
            font-weight: 800;
            letter-spacing: 1px;
            margin: 0 0 9px;
        }

        .paper-receipt-number {
            color: #9b7938;
            font-size: 12px;
            font-weight: 800;
            margin: 0 0 6px;
        }

        .paper-issued-date {
            color: #777;
            font-size: 11px;
            margin: 0;
        }

        .paper-section {
            margin-bottom: 27px;
        }

        .paper-section h3 {
            color: #9b7938;
            font-family: 'Manrope', sans-serif;
            font-size: 12px;
            font-weight: 800;
            letter-spacing: 1px;
            text-transform: uppercase;
            border-bottom: 1px solid #e8e8e8;
            padding-bottom: 10px;
            margin: 0 0 8px;
        }

        .paper-row {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 15px;
            padding: 11px 0;
            border-bottom: 1px solid #f0f0f0;
            font-size: 12px;
        }

        .paper-row span {
            color: #777;
        }

        .paper-row strong {
            color: #292929;
            text-align: right;
            max-width: 60%;
            overflow-wrap: anywhere;
        }

        .paper-total {
            margin-top: 12px;
            padding-top: 17px;
            border-top: 2px solid #b18a3e;
            border-bottom: none;
            font-size: 15px;
        }

        .paper-total span,
        .paper-total strong {
            color: #8e6c2d;
            font-size: 16px;
            font-weight: 800;
        }

        .paper-paid-mark {
            display: inline-block;
            margin-top: 12px;
            padding: 7px 17px;
            border: 2px solid #27966d;
            border-radius: 4px;
            color: #27966d;
            font-size: 12px;
            font-weight: 800;
            letter-spacing: 2px;
            transform: rotate(-3deg);
        }

        .paper-footer {
            text-align: center;
            border-top: 2px dashed #d6d6d6;
            padding-top: 23px;
            margin-top: 30px;
        }

        .paper-footer h3 {
            color: #9b7938;
            font-family: 'Manrope', sans-serif;
            font-size: 15px;
            margin: 0 0 7px;
        }

        .paper-footer p {
            color: #777;
            font-size: 11px;
            margin: 0 0 8px;
        }

        .paper-footer small {
            color: #999;
            font-size: 10px;
        }

        /* BUTTONS */

        .receipt-actions {
            display: flex;
            justify-content: center;
            flex-wrap: wrap;
            gap: 10px;
            margin-top: 22px;
        }

        .receipt-action {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            min-height: 43px;
            padding: 0 19px;
            border-radius: 8px;
            text-decoration: none;
            font-family: inherit;
            font-size: 12px;
            font-weight: 800;
            cursor: pointer;
            transition: .2s;
        }

        .print-btn {
            background: var(--receipt-gold);
            border: 1px solid var(--receipt-gold);
            color: #171717;
        }

        .back-btn {
            background: transparent;
            border: 1px solid #424650;
            color: #d1d5dc;
        }

        .edit-btn {
            background: rgba(214,180,106,.12);
            border: 1px solid rgba(214,180,106,.3);
            color: var(--receipt-gold-light);
        }

        .receipt-action:hover {
            filter: brightness(1.15);
            transform: translateY(-2px);
        }

        /* RESPONSIVE */

        @media(max-width: 768px) {
            .receipt-page {
                padding: 18px;
            }

            .receipt-paper {
                padding: 28px 22px;
            }

            .receipt-heading h1 {
                font-size: 24px;
            }
        }

        @media(max-width: 550px) {
            .receipt-page {
                padding: 14px;
            }

            .receipt-status-card {
                align-items: flex-start;
                flex-direction: column;
            }

            .generate-card {
                padding: 25px 18px;
            }

            .receipt-paper {
                padding: 25px 17px;
            }

            .paper-logo {
                font-size: 26px;
            }

            .paper-row {
                font-size: 11px;
            }

            .receipt-actions {
                flex-direction: column;
            }

            .receipt-action {
                width: 100%;
            }
        }

        /* PRINT */

        @media print {
            @page {
                size: A4;
                margin: 15mm;
            }

            body {
                background: #ffffff !important;
                color: #222 !important;
            }

            .sidebar,
            .sidebar-overlay,
            .topbar,
            .receipt-heading,
            .receipt-status-card,
            .receipt-actions,
            .no-print {
                display: none !important;
            }

            .app-layout,
            .main-content,
            .receipt-page,
            .receipt-paper-wrap {
                display: block !important;
                width: 100% !important;
                max-width: 100% !important;
                margin: 0 !important;
                padding: 0 !important;
                background: #ffffff !important;
            }

            .receipt-paper {
                width: 100% !important;
                padding: 10px !important;
                margin: 0 !important;
                border: none !important;
                border-radius: 0 !important;
                box-shadow: none !important;
                color: #222 !important;
                background: #ffffff !important;
            }

            .paper-section,
            .paper-header,
            .paper-footer,
            .paper-row {
                break-inside: avoid;
            }

            * {
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }
        }
    </style>

</head>

<body>

<div class="app-layout">

    <?php include '../includes/sidebar.php'; ?>

    <div class="sidebar-overlay" id="sidebarOverlay"></div>

    <main class="main-content">

        <header class="topbar receipt-topbar no-print">

            <div style="display:flex;align-items:center;gap:15px;">

                <button
                    type="button"
                    id="menuToggle"
                    class="menu-toggle"
                    aria-label="Open menu"
                >
                    <i class="fas fa-bars"></i>
                </button>

                <div>
                    <h2>Payment Receipt</h2>
                    <small>RentaGo / Finance Center</small>
                </div>

            </div>

        </header>

        <section class="receipt-page">

            <div class="receipt-heading no-print">

                <div>
                    <div class="receipt-eyebrow">
                        Finance Center / Official Document
                    </div>

                    <h1>Payment Receipt</h1>

                    <p>
                        View and generate official receipts for paid transactions.
                    </p>
                </div>

                <div class="receipt-heading-icon">
                    <i class="fas fa-file-invoice-dollar"></i>
                </div>

            </div>

            <!-- ERRORS -->

            <?php if (!empty($errors)): ?>

                <div class="receipt-alert error no-print">

                    <i class="fas fa-circle-exclamation"></i>

                    <?php foreach ($errors as $error): ?>
                        <p><?= receiptEscape($error) ?></p>
                    <?php endforeach; ?>

                </div>

            <?php endif; ?>

            <!-- PAYMENT STATUS -->

            <div class="receipt-status-card no-print">

                <div class="receipt-status-info">

                    <div class="receipt-status-icon">
                        <i class="fas fa-wallet"></i>
                    </div>

                    <div>
                        <h3>
                            Payment #<?= (int)$payment['payment_id'] ?>
                        </h3>

                        <p>
                            Booking #<?= (int)$payment['booking_id'] ?>
                            &nbsp; | &nbsp;
                            <?= receiptEscape($payment['full_name']) ?>
                        </p>
                    </div>

                </div>

                <span class="receipt-status-badge <?= $payment['payment_status'] === 'Paid' ? '' : 'unpaid' ?>">
                    <i class="fas <?= $payment['payment_status'] === 'Paid' ? 'fa-circle-check' : 'fa-clock' ?>"></i>
                    <?= receiptEscape($payment['payment_status']) ?>
                </span>

            </div>

            <!-- NOT PAID -->

            <?php if ($payment['payment_status'] !== 'Paid'): ?>

                <div class="receipt-alert warning no-print">

                    <i class="fas fa-triangle-exclamation"></i>

                    This payment is currently marked as
                    <strong><?= receiptEscape($payment['payment_status']) ?></strong>.

                    An official receipt can only be generated when the payment status is Paid.

                </div>

                <div class="receipt-actions no-print">

                    <a
                        href="edit.php?id=<?= (int)$paymentId ?>"
                        class="receipt-action edit-btn"
                    >
                        <i class="fas fa-pen-to-square"></i>
                        Update Payment
                    </a>

                    <a href="index.php" class="receipt-action back-btn">
                        <i class="fas fa-arrow-left"></i>
                        Back to Payments
                    </a>

                </div>

            <!-- GENERATE RECEIPT -->

            <?php elseif (!$receipt): ?>

                <div class="generate-card no-print">

                    <div class="generate-icon">
                        <i class="fas fa-file-circle-plus"></i>
                    </div>

                    <h2>Generate Official Receipt</h2>

                    <p>
                        This transaction is marked as Paid.
                        You can now generate its official RentaGo payment receipt.
                    </p>

                    <div class="generate-amount">
                        <?= formatCurrency($payment['amount']) ?>
                    </div>

                    <form method="POST">

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= receiptEscape($_SESSION['csrf_token']) ?>"
                        >

                        <button type="submit" class="generate-btn">
                            <i class="fas fa-file-circle-check"></i>
                            Generate Receipt
                        </button>

                    </form>

                </div>

                <div class="receipt-actions no-print">

                    <a href="index.php" class="receipt-action back-btn">
                        <i class="fas fa-arrow-left"></i>
                        Back to Payments
                    </a>

                </div>

            <!-- OFFICIAL RECEIPT -->

            <?php elseif ($canShowReceipt): ?>

                <div class="receipt-paper-wrap">

                    <div class="receipt-paper" id="receiptPaper">

                        <div class="paper-header">

                            <h1 class="paper-logo">
                                RENTA<span>GO</span>
                            </h1>

                            <p class="paper-subtitle">
                                Vehicle Rental Management System
                            </p>

                            <h2 class="paper-title">
                                OFFICIAL PAYMENT RECEIPT
                            </h2>

                            <p class="paper-receipt-number">
                                Receipt No:
                                <?= receiptEscape($receipt['receipt_number']) ?>
                            </p>

                            <p class="paper-issued-date">
                                Date Issued:
                                <?= receiptDate($receipt['issued_at'], 'F d, Y h:i A') ?>
                            </p>

                            <div class="paper-paid-mark">
                                PAID
                            </div>

                        </div>

                        <!-- CUSTOMER INFORMATION -->

                        <div class="paper-section">

                            <h3>
                                <i class="fas fa-user"></i>
                                Customer Information
                            </h3>

                            <div class="paper-row">
                                <span>Customer Name</span>
                                <strong>
                                    <?= receiptEscape($payment['full_name']) ?>
                                </strong>
                            </div>

                            <div class="paper-row">
                                <span>Email Address</span>
                                <strong>
                                    <?= receiptEscape($payment['email']) ?>
                                </strong>
                            </div>

                            <div class="paper-row">
                                <span>Phone Number</span>
                                <strong>
                                    <?= receiptEscape($payment['phone'] ?: 'N/A') ?>
                                </strong>
                            </div>

                        </div>

                        <!-- RENTAL INFORMATION -->

                        <div class="paper-section">

                            <h3>
                                <i class="fas fa-car"></i>
                                Rental Information
                            </h3>

                            <div class="paper-row">
                                <span>Booking ID</span>
                                <strong>
                                    #<?= (int)$payment['booking_id'] ?>
                                </strong>
                            </div>

                            <div class="paper-row">
                                <span>Vehicle</span>
                                <strong>
                                    <?= receiptEscape(trim($payment['brand'] . ' ' . $payment['vehicle_name'])) ?>
                                </strong>
                            </div>

                            <div class="paper-row">
                                <span>Plate Number</span>
                                <strong>
                                    <?= receiptEscape($payment['plate_number']) ?>
                                </strong>
                            </div>

                            <div class="paper-row">
                                <span>Pickup Date</span>
                                <strong>
                                    <?= receiptDate($payment['pickup_date']) ?>
                                </strong>
                            </div>

                            <div class="paper-row">
                                <span>Return Date</span>
                                <strong>
                                    <?= receiptDate($payment['return_date']) ?>
                                </strong>
                            </div>

                        </div>

                        <!-- PAYMENT DETAILS -->

                        <div class="paper-section">

                            <h3>
                                <i class="fas fa-credit-card"></i>
                                Payment Details
                            </h3>

                            <div class="paper-row">
                                <span>Payment ID</span>
                                <strong>
                                    #<?= (int)$payment['payment_id'] ?>
                                </strong>
                            </div>

                            <div class="paper-row">
                                <span>Payment Method</span>
                                <strong>
                                    <?= receiptEscape($payment['payment_method']) ?>
                                </strong>
                            </div>

                            <div class="paper-row">
                                <span>Reference Number</span>
                                <strong>
                                    <?= receiptEscape($payment['reference_number'] ?: 'N/A') ?>
                                </strong>
                            </div>

                            <div class="paper-row">
                                <span>Payment Date</span>
                                <strong>
                                    <?= receiptDate($payment['payment_date'], 'F d, Y h:i A') ?>
                                </strong>
                            </div>

                            <div class="paper-row">
                                <span>Payment Status</span>
                                <strong>Paid</strong>
                            </div>

                            <div class="paper-row paper-total">
                                <span>Total Paid</span>
                                <strong>
                                    <?= formatCurrency($payment['amount']) ?>
                                </strong>
                            </div>

                        </div>

                        <!-- FOOTER -->

                        <div class="paper-footer">

                            <h3>Thank You for Choosing RentaGo!</h3>

                            <p>
                                This receipt serves as proof of payment
                                for the transaction stated above.
                            </p>

                            <?php if (!empty($receipt['notes'])): ?>
                                <small>
                                    <?= receiptEscape($receipt['notes']) ?>
                                </small>
                            <?php endif; ?>

                        </div>

                    </div>

                </div>

                <!-- ACTIONS -->

                <div class="receipt-actions no-print">

                    <button
                        type="button"
                        class="receipt-action print-btn"
                        onclick="window.print()"
                    >
                        <i class="fas fa-print"></i>
                        Print Receipt
                    </button>

                    <a href="index.php" class="receipt-action back-btn">
                        <i class="fas fa-arrow-left"></i>
                        Back to Payments
                    </a>

                </div>

            <?php endif; ?>

        </section>

    </main>

</div>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const menuToggle = document.getElementById('menuToggle');
    const sidebar = document.getElementById('sidebar');
    const overlay = document.getElementById('sidebarOverlay');

    if (menuToggle && sidebar && overlay) {

        menuToggle.addEventListener('click', function () {
            sidebar.classList.toggle('show');
            overlay.classList.toggle('show');
        });

        overlay.addEventListener('click', function () {
            sidebar.classList.remove('show');
            overlay.classList.remove('show');
        });

        window.addEventListener('resize', function () {
            if (window.innerWidth > 768) {
                sidebar.classList.remove('show');
                overlay.classList.remove('show');
            }
        });

    }

});
</script>

</body>
</html>
