
<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

requireAdmin();

/* =====================================================
   HELPER FUNCTIONS
===================================================== */

function paymentEscape($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function paymentStatusClass($status): string
{
    return match ($status) {
        'Paid' => 'status-paid',
        'Pending' => 'status-pending',
        'Failed' => 'status-failed',
        'Refunded' => 'status-refunded',
        default => 'status-default'
    };
}

function paymentFormatDate($date): string
{
    if (empty($date)) {
        return '—';
    }

    return date('M d, Y h:i A', strtotime($date));
}

function paymentCurrency($amount): string
{
    return '₱' . number_format((float)$amount, 2);
}

function paymentDisplayCode($code, $prefix, $id): string
{
    if (!empty($code)) {
        return (string)$code;
    }

    return $prefix . '-' . str_pad((string)$id, 3, '0', STR_PAD_LEFT);
}

/* =====================================================
   CSRF TOKEN
===================================================== */

if (empty($_SESSION['payment_delete_csrf'])) {
    $_SESSION['payment_delete_csrf'] = bin2hex(random_bytes(32));
}

/* =====================================================
   DELETE PAYMENT
   Deletes receipt first, then payment.
   Booking record remains untouched.
===================================================== */

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['delete_payment'])
) {
    $token = $_POST['csrf_token'] ?? '';
    $sessionToken = $_SESSION['payment_delete_csrf'] ?? '';

    if (
        empty($token) ||
        empty($sessionToken) ||
        !hash_equals($sessionToken, $token)
    ) {
        $_SESSION['payment_error'] = 'Invalid request. Please refresh and try again.';
        header('Location: index.php');
        exit;
    }

    $paymentId = filter_var(
        $_POST['payment_id'] ?? null,
        FILTER_VALIDATE_INT
    );

    if (!$paymentId || $paymentId <= 0) {
        $_SESSION['payment_error'] = 'Invalid payment ID.';
        header('Location: index.php');
        exit;
    }

    try {
        $pdo->beginTransaction();

        // Lock payment record
        $checkStmt = $pdo->prepare("
            SELECT payment_id, payment_code, payment_status
            FROM payments
            WHERE payment_id = ?
            FOR UPDATE
        ");

        $checkStmt->execute([$paymentId]);
        $paymentRecord = $checkStmt->fetch(PDO::FETCH_ASSOC);

        if (!$paymentRecord) {
            throw new Exception('Payment record was not found.');
        }

        $paymentCode = paymentDisplayCode(
            $paymentRecord['payment_code'] ?? '',
            'P',
            $paymentId
        );

        // Delete connected receipt first
        $receiptStmt = $pdo->prepare("
            DELETE FROM receipts
            WHERE payment_id = ?
        ");

        $receiptStmt->execute([$paymentId]);

        // Delete payment record
        $deleteStmt = $pdo->prepare("
            DELETE FROM payments
            WHERE payment_id = ?
        ");

        $deleteStmt->execute([$paymentId]);

        if ($deleteStmt->rowCount() !== 1) {
            throw new Exception('Unable to delete payment record.');
        }

        $pdo->commit();

        $_SESSION['payment_message'] =
            "Payment {$paymentCode} and its associated receipt were successfully deleted.";

    } catch (Throwable $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        error_log(
            '[' . date('Y-m-d H:i:s') . '] Payment deletion error [ID: ' .
            $paymentId . ']: ' . $e->getMessage() . PHP_EOL,
            3,
            __DIR__ . '/../logs/error.log'
        );

        $_SESSION['payment_error'] = 'Unable to delete payment: ' . $e->getMessage();
    }

    header('Location: index.php');
    exit;
}

/* =====================================================
   SEARCH AND FILTER
===================================================== */

$search = trim($_GET['search'] ?? '');
$status = trim($_GET['status'] ?? '');

$allowedStatuses = ['Pending', 'Paid', 'Failed', 'Refunded'];

if (!in_array($status, $allowedStatuses, true)) {
    $status = '';
}

/* =====================================================
   PAYMENT DATA
===================================================== */

$payments = [];

$totalPayments = 0;
$paidPayments = 0;
$pendingPayments = 0;
$totalRevenue = 0;

$loadError = false;

try {

    // PAYMENT STATISTICS
    $statsQuery = $pdo->query("
        SELECT
            COUNT(*) AS total_payments,
            SUM(CASE WHEN payment_status = 'Paid' THEN 1 ELSE 0 END) AS paid_payments,
            SUM(CASE WHEN payment_status = 'Pending' THEN 1 ELSE 0 END) AS pending_payments,
            SUM(CASE WHEN payment_status = 'Paid' THEN amount ELSE 0 END) AS total_revenue
        FROM payments
    ");

    $stats = $statsQuery->fetch(PDO::FETCH_ASSOC);

    if ($stats) {
        $totalPayments = (int)($stats['total_payments'] ?? 0);
        $paidPayments = (int)($stats['paid_payments'] ?? 0);
        $pendingPayments = (int)($stats['pending_payments'] ?? 0);
        $totalRevenue = (float)($stats['total_revenue'] ?? 0);
    }

    // PAYMENT LIST
    // Uses stored payment_code and booking_code.
    // Numeric IDs remain available for database relationships and actions.

    $sql = "
        SELECT
            p.payment_id,
            p.payment_code,
            p.booking_id,
            b.booking_code,
            p.amount,
            p.payment_method,
            p.payment_status,
            p.payment_date,
            p.reference_number,
            p.created_at,
            u.full_name,
            u.email,
            v.vehicle_name,
            v.brand,
            v.plate_number
        FROM payments p
        LEFT JOIN bookings b ON p.booking_id = b.booking_id
        LEFT JOIN users u ON b.user_id = u.user_id
        LEFT JOIN vehicles v ON b.vehicle_id = v.vehicle_id
        WHERE 1 = 1
    ";

    $params = [];

    if ($search !== '') {
        $sql .= "
            AND (
                u.full_name LIKE :search1
                OR u.email LIKE :search2
                OR v.vehicle_name LIKE :search3
                OR v.brand LIKE :search4
                OR v.plate_number LIKE :search5
                OR p.reference_number LIKE :search6
                OR CAST(p.payment_id AS CHAR) LIKE :search7
                OR CAST(p.booking_id AS CHAR) LIKE :search8
                OR p.payment_code LIKE :search9
                OR b.booking_code LIKE :search10
            )
        ";

        $searchValue = '%' . $search . '%';

        for ($i = 1; $i <= 10; $i++) {
            $params['search' . $i] = $searchValue;
        }
    }

    if ($status !== '') {
        $sql .= " AND p.payment_status = :status";
        $params['status'] = $status;
    }

    $sql .= " ORDER BY p.created_at DESC, p.payment_id DESC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    $payments = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // CURRENT ADMIN DETAILS
    if (!empty($_SESSION['user_id'])) {

        $adminStmt = $pdo->prepare("
            SELECT full_name, role
            FROM users
            WHERE user_id = :user_id
            LIMIT 1
        ");

        $adminStmt->execute([
            'user_id' => $_SESSION['user_id']
        ]);

        $admin = $adminStmt->fetch(PDO::FETCH_ASSOC);

        if ($admin && strtolower($admin['role']) === 'admin') {
            $_SESSION['full_name'] = $admin['full_name'];
            $_SESSION['role'] = $admin['role'];
        }
    }

} catch (PDOException $e) {

    $loadError = true;

    error_log(
        '[' . date('Y-m-d H:i:s') . '] Payments page error: ' .
        $e->getMessage() . PHP_EOL,
        3,
        __DIR__ . '/../logs/error.log'
    );
}

$adminName = $_SESSION['full_name'] ?? 'Administrator';

?>

<!DOCTYPE html>
<html lang="en">
<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Payments | RentaGo</title>

<link rel="stylesheet"
href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

<style>

:root {
    --bg: #101010;
    --panel: #191919;
    --panel-light: #202020;
    --border: #303030;
    --gold: #d6ad55;
    --gold-light: #f0cd7a;
    --text: #f5f5f5;
    --muted: #999999;
    --green: #45b879;
    --red: #e66c6c;
    --orange: #e4a84d;
}

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    background: var(--bg);
    color: var(--text);
    font-family: Arial, Helvetica, sans-serif;
    min-height: 100vh;
}

.main-content {
    margin-left: 260px;
    min-height: 100vh;
    padding: 30px;
    transition: .3s ease;
}

.topbar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    background: #191919;
    border: 1px solid var(--border);
    border-radius: 13px;
    padding: 17px 22px;
    margin-bottom: 28px;
}

.topbar-left {
    display: flex;
    align-items: center;
    gap: 15px;
}

.topbar h2 {
    font-size: 19px;
    font-weight: 700;
}

.topbar small {
    display: block;
    color: var(--muted);
    font-size: 12px;
    margin-top: 5px;
}

.admin-info {
    display: flex;
    align-items: center;
    gap: 11px;
    color: #ddd;
    font-size: 13px;
}

.admin-avatar {
    width: 38px;
    height: 38px;
    border-radius: 50%;
    background: rgba(214,173,85,.15);
    color: var(--gold-light);
    display: flex;
    align-items: center;
    justify-content: center;
    border: 1px solid rgba(214,173,85,.35);
}

.menu-toggle {
    display: none;
    background: #252525;
    color: var(--gold);
    border: 1px solid var(--border);
    width: 39px;
    height: 39px;
    border-radius: 8px;
    cursor: pointer;
    font-size: 16px;
}

.page-intro {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 20px;
    margin-bottom: 25px;
}

.eyebrow {
    color: var(--gold);
    text-transform: uppercase;
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 2px;
    margin-bottom: 9px;
}

.page-intro h1 {
    font-size: 27px;
    margin-bottom: 8px;
}

.page-intro p {
    color: var(--muted);
    font-size: 13px;
    line-height: 1.6;
}

.intro-icon {
    width: 58px;
    height: 58px;
    border-radius: 13px;
    display: flex;
    align-items: center;
    justify-content: center;
    color: var(--gold);
    font-size: 23px;
    background: rgba(214,173,85,.1);
    border: 1px solid rgba(214,173,85,.25);
}

.payment-banner {
    position: relative;
    overflow: hidden;
    min-height: 180px;
    border-radius: 15px;
    border: 1px solid rgba(214,173,85,.3);
    background:
        linear-gradient(90deg, rgba(10,10,10,.97), rgba(10,10,10,.78)),
        url('https://images.unsplash.com/photo-1492144534655-ae79c964c9d7?auto=format&fit=crop&w=1600&q=85')
        center 55% / cover;
    padding: 29px;
    display: flex;
    align-items: center;
    margin-bottom: 25px;
}

.banner-content {
    max-width: 520px;
}

.banner-label {
    color: var(--gold-light);
    text-transform: uppercase;
    letter-spacing: 2px;
    font-size: 10px;
    font-weight: 700;
    margin-bottom: 12px;
}

.banner-content h2 {
    font-size: 24px;
    margin-bottom: 9px;
}

.banner-content p {
    color: #c2c2c2;
    font-size: 13px;
    line-height: 1.6;
}

.stats-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 17px;
    margin-bottom: 27px;
}

.stat-card {
    background: var(--panel);
    border: 1px solid var(--border);
    border-radius: 13px;
    padding: 21px;
    position: relative;
    overflow: hidden;
    transition: .2s ease;
}

.stat-card:hover {
    border-color: rgba(214,173,85,.5);
    transform: translateY(-3px);
}

.stat-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 19px;
}

.stat-icon {
    width: 42px;
    height: 42px;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    background: rgba(214,173,85,.12);
    color: var(--gold);
    font-size: 17px;
}

.stat-card h3 {
    font-size: 25px;
    margin-bottom: 7px;
    overflow-wrap: anywhere;
}

.stat-card p {
    color: var(--muted);
    font-size: 12px;
}

.stat-card.revenue h3 {
    color: var(--gold-light);
    font-size: 22px;
}

.section-card {
    background: var(--panel);
    border: 1px solid var(--border);
    border-radius: 14px;
    overflow: hidden;
    margin-bottom: 25px;
}

.section-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    padding: 21px 23px;
    border-bottom: 1px solid var(--border);
}

.section-header h3 {
    font-size: 16px;
}

.section-header p {
    font-size: 12px;
    color: var(--muted);
    margin-top: 6px;
}

.section-header i {
    color: var(--gold);
    margin-right: 7px;
}

.filter-area {
    padding: 20px 23px;
    border-bottom: 1px solid var(--border);
}

.filter-form {
    display: flex;
    align-items: center;
    gap: 12px;
}

.search-box {
    flex: 1;
    position: relative;
}

.search-box i {
    position: absolute;
    left: 14px;
    top: 50%;
    transform: translateY(-50%);
    color: var(--muted);
    font-size: 13px;
}

.search-box input,
.filter-form select {
    width: 100%;
    height: 43px;
    background: #111;
    border: 1px solid #383838;
    border-radius: 8px;
    outline: none;
    color: var(--text);
    font-size: 13px;
}

.search-box input {
    padding: 0 14px 0 39px;
}

.filter-form select {
    width: 175px;
    padding: 0 12px;
}

.search-box input:focus,
.filter-form select:focus {
    border-color: var(--gold);
}

.btn {
    border: none;
    border-radius: 8px;
    min-height: 42px;
    padding: 0 17px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    text-decoration: none;
    font-size: 12px;
    font-weight: 700;
    cursor: pointer;
    transition: .2s ease;
    white-space: nowrap;
}

.btn-gold {
    background: var(--gold);
    color: #17130b;
}

.btn-gold:hover {
    background: var(--gold-light);
}

.btn-outline {
    color: var(--gold-light);
    background: transparent;
    border: 1px solid rgba(214,173,85,.45);
}

.btn-outline:hover {
    background: rgba(214,173,85,.1);
}

.table-wrap {
    width: 100%;
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 950px;
}

thead {
    background: #202020;
}

th {
    color: var(--gold-light);
    font-size: 10px;
    text-transform: uppercase;
    letter-spacing: .8px;
    font-weight: 700;
    text-align: left;
    padding: 15px 17px;
    white-space: nowrap;
}

td {
    padding: 16px 17px;
    border-top: 1px solid #2c2c2c;
    color: #dedede;
    font-size: 12px;
    vertical-align: middle;
}

tbody tr {
    transition: .2s ease;
}

tbody tr:hover {
    background: #222;
}

.payment-id {
    color: var(--gold-light);
    font-weight: 700;
}

.customer-name {
    color: #f2f2f2;
    font-weight: 700;
    margin-bottom: 5px;
}

.customer-email {
    color: var(--muted);
    font-size: 11px;
}

.vehicle-name {
    color: #eee;
    font-weight: 600;
    margin-bottom: 5px;
}

.vehicle-plate {
    color: var(--muted);
    font-size: 10px;
}

.amount {
    color: var(--gold-light);
    font-weight: 700;
    white-space: nowrap;
}

.method {
    text-transform: capitalize;
}

.status {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: 30px;
    padding: 6px 11px;
    font-size: 10px;
    font-weight: 700;
    white-space: nowrap;
}

.status-paid {
    color: #67d49b;
    background: rgba(69,184,121,.13);
    border: 1px solid rgba(69,184,121,.25);
}

.status-pending {
    color: #edc06c;
    background: rgba(228,168,77,.13);
    border: 1px solid rgba(228,168,77,.25);
}

.status-failed {
    color: #f18a8a;
    background: rgba(230,108,108,.13);
    border: 1px solid rgba(230,108,108,.25);
}

.status-refunded {
    color: #c4a4e8;
    background: rgba(155,119,190,.13);
    border: 1px solid rgba(155,119,190,.25);
}

.status-default {
    color: #ccc;
    background: #333;
}

.actions {
    display: flex;
    align-items: center;
    gap: 7px;
}

.action-btn {
    width: 32px;
    height: 32px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: 7px;
    color: var(--gold-light);
    background: #29251b;
    border: 1px solid #514329;
    text-decoration: none;
    font-size: 12px;
    transition: .2s ease;
}

.action-btn:hover {
    background: var(--gold);
    color: #17130b;
}

.action-btn.delete-btn {
    background: rgba(230,108,108,.12);
    color: #f18a8a;
    border: 1px solid rgba(230,108,108,.35);
    cursor: pointer;
}

.action-btn.delete-btn:hover {
    background: #e66c6c;
    color: #fff;
}

.delete-form {
    display: inline;
    margin: 0;
}

.empty-state {
    text-align: center;
    padding: 55px 20px;
}

.empty-state i {
    font-size: 35px;
    color: #78633b;
    margin-bottom: 15px;
}

.empty-state h3 {
    font-size: 16px;
    margin-bottom: 8px;
}

.empty-state p {
    font-size: 12px;
    color: var(--muted);
}

.alert-error,
.alert-success {
    border-radius: 9px;
    padding: 14px 17px;
    font-size: 12px;
    margin-bottom: 20px;
}

.alert-error {
    background: rgba(230,108,108,.1);
    border: 1px solid rgba(230,108,108,.3);
    color: #ff9999;
}

.alert-success {
    background: rgba(69,184,121,.12);
    border: 1px solid rgba(69,184,121,.35);
    color: #67d49b;
}

.table-footer {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 16px 22px;
    border-top: 1px solid var(--border);
    color: var(--muted);
    font-size: 11px;
}

.clear-link {
    color: var(--gold-light);
    text-decoration: none;
    font-size: 12px;
    font-weight: 700;
}

.clear-link:hover {
    text-decoration: underline;
}

@media (max-width: 1100px) {
    .stats-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 768px) {
    .main-content {
        margin-left: 0;
        padding: 17px;
    }

    .menu-toggle {
        display: flex;
        align-items: center;
        justify-content: center;
    }

    .topbar {
        padding: 13px;
    }

    .topbar h2 {
        font-size: 15px;
    }

    .admin-info span {
        display: none;
    }

    .page-intro h1 {
        font-size: 23px;
    }

    .payment-banner {
        min-height: 160px;
        padding: 22px;
    }

    .banner-content h2 {
        font-size: 20px;
    }

    .filter-form {
        flex-wrap: wrap;
    }

    .search-box {
        flex-basis: 100%;
    }

    .filter-form select {
        flex: 1;
        width: auto;
    }

    .section-header,
    .filter-area {
        padding: 17px;
    }
}

@media (max-width: 480px) {
    .stats-grid {
        grid-template-columns: 1fr 1fr;
        gap: 10px;
    }

    .stat-card {
        padding: 15px;
    }

    .stat-card h3 {
        font-size: 21px;
    }

    .stat-card.revenue h3 {
        font-size: 17px;
    }

    .stat-card p {
        font-size: 10px;
    }

    .stat-icon {
        width: 35px;
        height: 35px;
    }

    .intro-icon {
        width: 45px;
        height: 45px;
        font-size: 18px;
    }

    .table-footer {
        gap: 10px;
        flex-wrap: wrap;
    }
}

</style>

</head>

<body>

<?php
$sidebarPath = __DIR__ . '/../includes/sidebar.php';

if (file_exists($sidebarPath)) {
    require $sidebarPath;
}
?>

<div class="main-content">

    <!-- FLASH MESSAGES -->

    <?php if (!empty($_SESSION['payment_message'])): ?>
        <div class="alert-success">
            <i class="fas fa-circle-check"></i>
            <?= paymentEscape($_SESSION['payment_message']) ?>
        </div>
        <?php unset($_SESSION['payment_message']); ?>
    <?php endif; ?>

    <?php if (!empty($_SESSION['payment_error'])): ?>
        <div class="alert-error">
            <i class="fas fa-exclamation-circle"></i>
            <?= paymentEscape($_SESSION['payment_error']) ?>
        </div>
        <?php unset($_SESSION['payment_error']); ?>
    <?php endif; ?>

    <!-- TOP BAR -->

    <header class="topbar">

        <div class="topbar-left">

            <button type="button"
                    id="menuToggle"
                    class="menu-toggle"
                    aria-label="Open menu">
                <i class="fas fa-bars"></i>
            </button>

            <div>
                <h2>Payment Management</h2>
                <small>RentaGo / Administration</small>
            </div>

        </div>

        <div class="admin-info">

            <span><?= paymentEscape($adminName) ?></span>

            <div class="admin-avatar">
                <i class="fas fa-user-shield"></i>
            </div>

        </div>

    </header>

    <!-- PAGE INTRO -->

    <section class="page-intro">

        <div>

            <div class="eyebrow">Finance Center</div>

            <h1>Payment Overview</h1>

            <p>
                Monitor transactions, payment records, and rental revenue.
            </p>

        </div>

        <div class="intro-icon">
            <i class="fas fa-wallet"></i>
        </div>

    </section>

    <?php if ($loadError): ?>

        <div class="alert-error">
            <i class="fas fa-exclamation-circle"></i>
            Unable to load payment records. Please check your database connection
            and payment table structure.
        </div>

    <?php endif; ?>

    <!-- BANNER -->

    <section class="payment-banner">

        <div class="banner-content">

            <div class="banner-label">RentaGo Finance</div>

            <h2>Transaction Management</h2>

            <p>
                Keep track of customer payments and monitor your rental
                business revenue in one place.
            </p>

        </div>

    </section>

    <!-- STATISTICS -->

    <section class="stats-grid">

        <div class="stat-card">

            <div class="stat-top">
                <div class="stat-icon">
                    <i class="fas fa-receipt"></i>
                </div>
            </div>

            <h3><?= number_format($totalPayments) ?></h3>
            <p>Total Payments</p>

        </div>

        <div class="stat-card">

            <div class="stat-top">
                <div class="stat-icon">
                    <i class="fas fa-circle-check"></i>
                </div>
            </div>

            <h3><?= number_format($paidPayments) ?></h3>
            <p>Paid Payments</p>

        </div>

        <div class="stat-card">

            <div class="stat-top">
                <div class="stat-icon">
                    <i class="fas fa-clock"></i>
                </div>
            </div>

            <h3><?= number_format($pendingPayments) ?></h3>
            <p>Pending Payments</p>

        </div>

        <div class="stat-card revenue">

            <div class="stat-top">
                <div class="stat-icon">
                    <i class="fas fa-coins"></i>
                </div>
            </div>

            <h3><?= paymentCurrency($totalRevenue) ?></h3>
            <p>Total Revenue from Paid Payments</p>

        </div>

    </section>

    <!-- PAYMENT TABLE -->

    <section class="section-card">

        <div class="section-header">

            <div>
                <h3>
                    <i class="fas fa-list"></i>
                    Payment Records
                </h3>

                <p>
                    View and manage all customer payment transactions.
                </p>
            </div>

        </div>

        <!-- SEARCH AND FILTER -->

        <div class="filter-area">

            <form method="GET" action="index.php" class="filter-form">

                <div class="search-box">

                    <i class="fas fa-search"></i>

                    <input
                        type="text"
                        name="search"
                        placeholder="Search customer, vehicle, reference, payment code or booking code..."
                        value="<?= paymentEscape($search) ?>"
                    >

                </div>

                <select name="status">

                    <option value="">All Payment Status</option>

                    <?php foreach ($allowedStatuses as $paymentStatus): ?>

                        <option
                            value="<?= paymentEscape($paymentStatus) ?>"
                            <?= $status === $paymentStatus ? 'selected' : '' ?>
                        >
                            <?= paymentEscape($paymentStatus) ?>
                        </option>

                    <?php endforeach; ?>

                </select>

                <button type="submit" class="btn btn-gold">
                    <i class="fas fa-filter"></i>
                    Filter
                </button>

                <?php if ($search !== '' || $status !== ''): ?>

                    <a href="index.php" class="btn btn-outline">
                        <i class="fas fa-rotate-left"></i>
                        Reset
                    </a>

                <?php endif; ?>

            </form>

        </div>

        <!-- PAYMENT RECORDS -->

        <div class="table-wrap">

            <?php if (!empty($payments)): ?>

                <table>

                    <thead>

                        <tr>
                            <th>Payment ID</th>
                            <th>Customer</th>
                            <th>Vehicle</th>
                            <th>Amount</th>
                            <th>Method</th>
                            <th>Reference</th>
                            <th>Date</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>

                    </thead>

                    <tbody>

                        <?php foreach ($payments as $payment): ?>

                            <tr>

                                <td>

                                    <span class="payment-id">
                                        <?= paymentEscape(
                                            paymentDisplayCode(
                                                $payment['payment_code'] ?? '',
                                                'P',
                                                $payment['payment_id']
                                            )
                                        ) ?>
                                    </span>

                                    <div class="customer-email">
                                        Booking:
                                        <?= paymentEscape(
                                            paymentDisplayCode(
                                                $payment['booking_code'] ?? '',
                                                'B',
                                                $payment['booking_id']
                                            )
                                        ) ?>
                                    </div>

                                </td>

                                <td>

                                    <div class="customer-name">
                                        <?= paymentEscape(
                                            $payment['full_name'] ?: 'Unknown Customer'
                                        ) ?>
                                    </div>

                                    <div class="customer-email">
                                        <?= paymentEscape(
                                            $payment['email'] ?: 'No email'
                                        ) ?>
                                    </div>

                                </td>

                                <td>

                                    <div class="vehicle-name">
                                        <?= paymentEscape(
                                            trim(
                                                ($payment['brand'] ?? '') . ' ' .
                                                ($payment['vehicle_name'] ?? '')
                                            ) ?: 'Unknown Vehicle'
                                        ) ?>
                                    </div>

                                    <div class="vehicle-plate">
                                        <?= paymentEscape(
                                            $payment['plate_number'] ?: 'No plate number'
                                        ) ?>
                                    </div>

                                </td>

                                <td>

                                    <span class="amount">
                                        <?= paymentCurrency($payment['amount']) ?>
                                    </span>

                                </td>

                                <td>

                                    <span class="method">
                                        <?= paymentEscape(
                                            $payment['payment_method'] ?: '—'
                                        ) ?>
                                    </span>

                                </td>

                                <td>
                                    <?= paymentEscape(
                                        $payment['reference_number'] ?: '—'
                                    ) ?>
                                </td>

                                <td>

                                    <?= paymentEscape(
                                        paymentFormatDate(
                                            $payment['payment_date'] ?: $payment['created_at']
                                        )
                                    ) ?>

                                </td>

                                <td>

                                    <span class="status <?= paymentStatusClass($payment['payment_status']) ?>">
                                        <?= paymentEscape($payment['payment_status']) ?>
                                    </span>

                                </td>

                                <!-- ACTIONS -->

                                <td>

                                    <div class="actions">

                                        <!-- EDIT -->

                                        <a
                                            href="edit.php?id=<?= (int)$payment['payment_id'] ?>"
                                            class="action-btn"
                                            title="Manage Payment"
                                        >
                                            <i class="fas fa-pen"></i>
                                        </a>

                                        <!-- RECEIPT -->

                                        <?php if ($payment['payment_status'] === 'Paid'): ?>

                                            <a
                                                href="receipt.php?id=<?= (int)$payment['payment_id'] ?>"
                                                class="action-btn"
                                                title="View Receipt"
                                            >
                                                <i class="fas fa-file-invoice"></i>
                                            </a>

                                        <?php endif; ?>

                                        <!-- DELETE -->

                                        <form
                                            method="POST"
                                            action="index.php"
                                            class="delete-form"
                                            onsubmit="return confirm('Are you sure you want to permanently delete this payment and its receipt? The booking will remain unchanged.');"
                                        >

                                            <input
                                                type="hidden"
                                                name="payment_id"
                                                value="<?= (int)$payment['payment_id'] ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?= paymentEscape($_SESSION['payment_delete_csrf']) ?>"
                                            >

                                            <button
                                                type="submit"
                                                name="delete_payment"
                                                value="1"
                                                class="action-btn delete-btn"
                                                title="Delete Payment"
                                            >
                                                <i class="fas fa-trash"></i>
                                            </button>

                                        </form>

                                    </div>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            <?php else: ?>

                <div class="empty-state">

                    <i class="fas fa-file-circle-xmark"></i>

                    <h3>No Payment Records Found</h3>

                    <p>

                        <?php if ($search !== '' || $status !== ''): ?>

                            Try changing your search keyword or payment status filter.

                        <?php else: ?>

                            Payment records will appear here once transactions are created.

                        <?php endif; ?>

                    </p>

                </div>

            <?php endif; ?>

        </div>

        <!-- TABLE FOOTER -->

        <div class="table-footer">

            <span>
                Showing <?= number_format(count($payments)) ?> payment record(s)
            </span>

            <a href="index.php" class="clear-link">
                View All Payments
            </a>

        </div>

    </section>

</div>

<script>

document.addEventListener('DOMContentLoaded', function () {

    const menuToggle = document.getElementById('menuToggle');
    const sidebar = document.getElementById('sidebar');

    let overlay = document.querySelector('.sidebar-overlay');

    if (!overlay) {

        overlay = document.createElement('div');
        overlay.className = 'sidebar-overlay';

        document.body.appendChild(overlay);

    }

    if (menuToggle && sidebar) {

        menuToggle.addEventListener('click', function () {

            sidebar.classList.toggle('show');
            overlay.classList.toggle('show');

        });

        overlay.addEventListener('click', function () {

            sidebar.classList.remove('show');
            overlay.classList.remove('show');

        });

    }

});

</script>

</body>
</html>
