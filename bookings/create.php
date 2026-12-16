
<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

requireCustomer();

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

if (!function_exists('e')) {
    function e($value): string {
        return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

/* =========================================
   IMAGE URL
========================================= */

function bookingImageUrl($image): ?string
{
    if (empty($image)) {
        return null;
    }

    $image = trim((string)$image);

    if (
        filter_var($image, FILTER_VALIDATE_URL) &&
        parse_url($image, PHP_URL_SCHEME) === 'https' &&
        parse_url($image, PHP_URL_HOST) === 'images.unsplash.com'
    ) {
        return $image;
    }

    $image = str_replace('\\', '/', $image);
    $image = ltrim($image, '/');

    if (strpos($image, '..') !== false) {
        return null;
    }

    $physicalPath = dirname(__DIR__) . '/uploads/' . $image;

    if (!is_file($physicalPath)) {
        return null;
    }

    return '../uploads/' . implode(
        '/',
        array_map('rawurlencode', explode('/', $image))
    );
}

/* =========================================
   VEHICLE
========================================= */

$vehicleId = filter_input(INPUT_GET, 'vehicle_id', FILTER_VALIDATE_INT);

if (!$vehicleId) {
    header('Location: ../vehicles/index.php');
    exit;
}

$stmt = $pdo->prepare("
    SELECT v.*, c.category_name
    FROM vehicles v
    INNER JOIN categories c
        ON c.category_id = v.category_id
    WHERE v.vehicle_id = ?
    LIMIT 1
");

$stmt->execute([$vehicleId]);
$vehicle = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$vehicle) {
    header('Location: ../vehicles/index.php');
    exit;
}

if ($vehicle['status'] !== 'Available') {
    $_SESSION['booking_error'] = 'This vehicle is currently unavailable.';
    header('Location: ../vehicles/index.php');
    exit;
}

/* =========================================
   CUSTOMER INFORMATION
========================================= */

$userId = (int)$_SESSION['user_id'];

$userStmt = $pdo->prepare("
    SELECT
        full_name,
        email,
        phone,
        address,
        license_number,
        license_expiry,
        license_type,
        emergency_contact_name,
        emergency_contact_relationship,
        emergency_contact_phone
    FROM users
    WHERE user_id = ?
    LIMIT 1
");

$userStmt->execute([$userId]);
$customer = $userStmt->fetch(PDO::FETCH_ASSOC);

if (!$customer) {
    header('Location: ../pages/dashboard.php');
    exit;
}

/* =========================================
   VEHICLE IMAGES
========================================= */

$mainImage = bookingImageUrl($vehicle['image'] ?? null);

$detailPhotos = [
    [
        'title' => 'Interior Photo',
        'field' => 'interior_image',
        'description' => 'View the vehicle interior.',
        'icon' => 'fa-car-side'
    ],
    [
        'title' => 'Seats Photo',
        'field' => 'seats_image',
        'description' => 'View the passenger seating.',
        'icon' => 'fa-couch'
    ],
    [
        'title' => 'Engine Photo',
        'field' => 'engine_image',
        'description' => 'View the vehicle engine.',
        'icon' => 'fa-gears'
    ]
];

foreach ($detailPhotos as &$photo) {
    $photo['url'] = bookingImageUrl(
        $vehicle[$photo['field']] ?? null
    );
}
unset($photo);

/* =========================================
   BOOKING FORM
========================================= */

$errors = [];

$pickupDate = '';
$returnDate = '';

/*
 * FIXED PICKUP LOCATION
 * Customers can only pick up vehicles at RentaGo Store.
 */
$pickupLocation = 'RentaGo Store';

$paymentMethod = 'Cash';

$phone = $customer['phone'] ?? '';
$address = $customer['address'] ?? '';

$licenseNumber = $customer['license_number'] ?? '';
$licenseExpiry = $customer['license_expiry'] ?? '';
$licenseType = $customer['license_type'] ?? '';

$emergencyName = $customer['emergency_contact_name'] ?? '';
$emergencyRelationship = $customer['emergency_contact_relationship'] ?? '';
$emergencyPhone = $customer['emergency_contact_phone'] ?? '';

$insuranceOption = 'No Additional Coverage';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (
        empty($_SESSION['csrf_token']) ||
        !is_string($token) ||
        !hash_equals($_SESSION['csrf_token'], $token)
    ) {
        $errors[] = 'Invalid request. Please refresh the page.';
    }

    $pickupDate = trim($_POST['pickup_date'] ?? '');
    $returnDate = trim($_POST['return_date'] ?? '');

    /*
     * Always use the fixed store location.
     * Do not accept pickup location from the customer.
     */
    $pickupLocation = 'RentaGo Store';

    $paymentMethod = trim($_POST['payment_method'] ?? 'Cash');

    /* CUSTOMER DETAILS */

    $phone = trim($_POST['phone'] ?? '');
    $address = trim($_POST['address'] ?? '');

    /* DRIVER LICENSE DETAILS */

    $licenseNumber = trim($_POST['license_number'] ?? '');
    $licenseExpiry = trim($_POST['license_expiry'] ?? '');
    $licenseType = trim($_POST['license_type'] ?? '');

    /* EMERGENCY CONTACT */

    $emergencyName = trim($_POST['emergency_contact_name'] ?? '');
    $emergencyRelationship = trim($_POST['emergency_contact_relationship'] ?? '');
    $emergencyPhone = trim($_POST['emergency_contact_phone'] ?? '');

    /* RENTAL PROTECTION */

    $insuranceOption = trim(
        $_POST['insurance_option'] ?? 'No Additional Coverage'
    );

    /* =====================================
       CUSTOMER VALIDATION
    ===================================== */

    if ($phone === '') {
        $errors[] = 'Please enter your contact number.';
    }

    if (strlen($phone) > 30) {
        $errors[] = 'Contact number is too long.';
    }

    if ($address === '') {
        $errors[] = 'Please enter your complete address.';
    }

    if (strlen($address) > 255) {
        $errors[] = 'Address must not exceed 255 characters.';
    }

    /* =====================================
       DRIVER LICENSE VALIDATION
    ===================================== */

    if ($licenseNumber === '') {
        $errors[] = 'Please enter your driver’s license number.';
    }

    if (strlen($licenseNumber) > 100) {
        $errors[] = 'Driver’s license number is too long.';
    }

    if (!in_array($licenseType, [
        'Non-Professional',
        'Professional'
    ], true)) {
        $errors[] = 'Please select a valid driver’s license type.';
    }

    if ($licenseExpiry === '') {
        $errors[] = 'Please enter your license expiration date.';
    } else {
        $expiryDate = DateTimeImmutable::createFromFormat(
            '!Y-m-d',
            $licenseExpiry
        );

        if (
            !$expiryDate ||
            $expiryDate->format('Y-m-d') !== $licenseExpiry
        ) {
            $errors[] = 'Please enter a valid license expiration date.';
        } elseif ($licenseExpiry < date('Y-m-d')) {
            $errors[] = 'Your driver’s license is already expired.';
        }
    }

    /* =====================================
       EMERGENCY CONTACT VALIDATION
    ===================================== */

    if ($emergencyName === '') {
        $errors[] = 'Please enter your emergency contact name.';
    }

    if (strlen($emergencyName) > 150) {
        $errors[] = 'Emergency contact name is too long.';
    }

    if ($emergencyRelationship === '') {
        $errors[] = 'Please enter your emergency contact relationship.';
    }

    if (strlen($emergencyRelationship) > 100) {
        $errors[] = 'Emergency contact relationship is too long.';
    }

    if ($emergencyPhone === '') {
        $errors[] = 'Please enter your emergency contact number.';
    }

    if (strlen($emergencyPhone) > 30) {
        $errors[] = 'Emergency contact number is too long.';
    }

    /* =====================================
       PAYMENT VALIDATION
    ===================================== */

    if (!in_array($paymentMethod, ['Cash', 'GCash', 'Bank Transfer'], true)) {
        $errors[] = 'Please select a valid payment method.';
    }

    /* =====================================
       PROTECTION VALIDATION
    ===================================== */

    if (!in_array($insuranceOption, [
        'No Additional Coverage',
        'Basic Coverage',
        'Full Coverage'
    ], true)) {
        $errors[] = 'Please select a valid rental protection plan.';
    }

    /* =====================================
       BOOKING VALIDATION
    ===================================== */

    if ($pickupDate === '' || $returnDate === '') {
        $errors[] = 'Please select your pickup and return dates.';
    }

    $pickupTimestamp = strtotime($pickupDate);
    $returnTimestamp = strtotime($returnDate);
    $today = strtotime(date('Y-m-d'));

    if (!$pickupTimestamp || !$returnTimestamp) {
        $errors[] = 'Please enter valid rental dates.';
    } else {
        if ($pickupTimestamp < $today) {
            $errors[] = 'Pickup date cannot be in the past.';
        }

        if ($returnTimestamp <= $pickupTimestamp) {
            $errors[] = 'Return date must be after pickup date.';
        }
    }

    $days = 0;
    $totalAmount = 0;

    if (empty($errors)) {
        $days = (int)(($returnTimestamp - $pickupTimestamp) / 86400);

        if ($days < 1) {
            $errors[] = 'Rental duration must be at least one day.';
        } else {
            $totalAmount = $days * (float)$vehicle['price_per_day'];
        }
    }

    /* =====================================
       SAVE BOOKING
    ===================================== */

    if (empty($errors)) {
        try {
            $pdo->beginTransaction();

            $lockStmt = $pdo->prepare("
                SELECT status
                FROM vehicles
                WHERE vehicle_id = ?
                FOR UPDATE
            ");

            $lockStmt->execute([$vehicleId]);
            $currentVehicle = $lockStmt->fetch(PDO::FETCH_ASSOC);

            if (!$currentVehicle || $currentVehicle['status'] !== 'Available') {
                throw new RuntimeException('This vehicle is no longer available.');
            }

            $checkStmt = $pdo->prepare("
                SELECT COUNT(*)
                FROM bookings
                WHERE vehicle_id = ?
                AND booking_status IN ('Pending', 'Approved')
                AND pickup_date < ?
                AND return_date > ?
            ");

            $checkStmt->execute([
                $vehicleId,
                $returnDate,
                $pickupDate
            ]);

            if ((int)$checkStmt->fetchColumn() > 0) {
                throw new RuntimeException(
                    'This vehicle is already booked for the selected dates.'
                );
            }

            /* UPDATE CUSTOMER INFORMATION */

            $updateCustomer = $pdo->prepare("
                UPDATE users
                SET
                    phone = ?,
                    address = ?,
                    license_number = ?,
                    license_expiry = ?,
                    license_type = ?,
                    emergency_contact_name = ?,
                    emergency_contact_relationship = ?,
                    emergency_contact_phone = ?
                WHERE user_id = ?
            ");

            $updateCustomer->execute([
                $phone,
                $address,
                $licenseNumber,
                $licenseExpiry,
                $licenseType,
                $emergencyName,
                $emergencyRelationship,
                $emergencyPhone,
                $userId
            ]);

            /* INSERT BOOKING */

            $insertBooking = $pdo->prepare("
                INSERT INTO bookings (
                    user_id,
                    vehicle_id,
                    pickup_date,
                    return_date,
                    pickup_location,
                    total_amount,
                    insurance_option,
                    booking_status,
                    created_at
                )
                VALUES (?, ?, ?, ?, ?, ?, ?, 'Pending', NOW())
            ");

            $insertBooking->execute([
                $userId,
                $vehicleId,
                $pickupDate,
                $returnDate,
                $pickupLocation,
                $totalAmount,
                $insuranceOption
            ]);

            $bookingId = $pdo->lastInsertId();

            /* INSERT PAYMENT */

            $insertPayment = $pdo->prepare("
                INSERT INTO payments (
                    booking_id,
                    payment_method,
                    amount,
                    payment_status,
                    created_at
                )
                VALUES (?, ?, ?, 'Pending', NOW())
            ");

            $insertPayment->execute([
                $bookingId,
                $paymentMethod,
                $totalAmount
            ]);

            $pdo->commit();

            $_SESSION['booking_success'] =
                'Your booking has been submitted successfully!';

            header('Location: index.php');
            exit;

        } catch (Throwable $exception) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log('Booking Error: ' . $exception->getMessage());

            $errors[] = $exception instanceof RuntimeException
                ? $exception->getMessage()
                : 'Unable to create booking. Please try again.';
        }
    }
}

/* =========================================
   CSRF
========================================= */

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_token'];

$pricePerDay = (float)$vehicle['price_per_day'];

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Book Vehicle | RentaGo</title>

<link rel="stylesheet"
href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

<style>

:root {
    --bg:#101010;
    --panel:#191919;
    --panel2:#222222;
    --gold:#d5a84f;
    --gold-light:#f1cb79;
    --text:#f5f5f5;
    --muted:#999999;
    --border:#333333;
}

* {
    box-sizing:border-box;
    margin:0;
    padding:0;
}

body {
    background:var(--bg);
    color:var(--text);
    font-family:Arial,Helvetica,sans-serif;
}

a {
    color:inherit;
    text-decoration:none;
}

.page {
    width:100%;
    max-width:1300px;
    margin:auto;
    padding:30px 24px 60px;
}

.topbar {
    display:flex;
    align-items:center;
    justify-content:space-between;
    margin-bottom:35px;
}

.brand {
    font-size:26px;
    font-weight:900;
}

.brand span {
    color:var(--gold);
}

.back-link {
    color:var(--gold-light);
    font-size:13px;
}

.heading {
    margin-bottom:28px;
}

.heading h1 {
    font-size:32px;
    margin-bottom:9px;
}

.heading p {
    color:var(--muted);
    font-size:13px;
}

.layout {
    display:grid;
    grid-template-columns:1.1fr .9fr;
    gap:24px;
    align-items:start;
}

.panel {
    background:var(--panel);
    border:1px solid var(--border);
    border-radius:15px;
    padding:24px;
    margin-bottom:22px;
}

.section-title {
    font-size:17px;
    margin-bottom:20px;
    display:flex;
    align-items:center;
    gap:10px;
}

.section-title i {
    color:var(--gold);
}

.main-image {
    width:100%;
    height:300px;
    object-fit:cover;
    border-radius:11px;
    background:var(--panel2);
    display:block;
}

.image-placeholder {
    height:300px;
    border-radius:11px;
    background:var(--panel2);
    display:flex;
    align-items:center;
    justify-content:center;
    flex-direction:column;
    gap:12px;
    color:var(--muted);
}

.image-placeholder i {
    font-size:45px;
    color:var(--gold);
}

.category {
    color:var(--gold);
    font-size:11px;
    font-weight:bold;
    letter-spacing:1.5px;
    text-transform:uppercase;
    margin-top:22px;
}

.vehicle-name {
    font-size:26px;
    margin-top:8px;
}

.description {
    color:var(--muted);
    font-size:13px;
    line-height:1.8;
    margin-top:12px;
}

.spec-grid {
    display:grid;
    grid-template-columns:repeat(2,1fr);
    gap:11px;
    margin-top:20px;
}

.spec {
    padding:14px;
    border-radius:9px;
    background:var(--panel2);
    border:1px solid var(--border);
    min-width:0;
}

.spec-label {
    color:var(--muted);
    font-size:10px;
    text-transform:uppercase;
    margin-bottom:8px;
}

.spec-value {
    color:#f5f5f5;
    font-size:13px;
    font-weight:bold;
    overflow-wrap:anywhere;
}

.price-box {
    margin-top:20px;
    padding:18px;
    background:rgba(213,168,79,.10);
    border:1px solid rgba(213,168,79,.3);
    border-radius:11px;
}

.price-box small {
    color:var(--muted);
    font-size:11px;
}

.price {
    color:var(--gold-light);
    font-size:28px;
    font-weight:900;
    margin-top:7px;
}

/* DETAIL SECTIONS */

.detail-section {
    margin-top:25px;
    padding-top:23px;
    border-top:1px solid var(--border);
}

.detail-heading {
    display:flex;
    align-items:center;
    gap:11px;
    margin-bottom:17px;
}

.detail-heading-icon {
    width:38px;
    height:38px;
    display:grid;
    place-items:center;
    color:var(--gold);
    background:rgba(213,168,79,.12);
    border-radius:9px;
}

.detail-heading h3 {
    font-size:15px;
    margin-bottom:4px;
}

.detail-heading p {
    color:var(--muted);
    font-size:10px;
}

.detail-photo {
    width:100%;
    height:190px;
    object-fit:cover;
    display:block;
    margin-top:16px;
    border-radius:10px;
    background:#111;
}

.photo-gallery {
    display:grid;
    grid-template-columns:repeat(2,1fr);
    gap:13px;
    margin-top:17px;
}

.photo-card {
    overflow:hidden;
    background:var(--panel2);
    border:1px solid var(--border);
    border-radius:10px;
}

.photo-card img {
    width:100%;
    height:135px;
    object-fit:cover;
    display:block;
}

.photo-caption {
    padding:11px;
    color:var(--gold-light);
    font-size:11px;
    font-weight:bold;
}

.empty-photo {
    height:100px;
    display:flex;
    align-items:center;
    justify-content:center;
    flex-direction:column;
    gap:8px;
    color:#777;
    font-size:11px;
}

.empty-photo i {
    font-size:23px;
    color:var(--gold);
}

.form-group {
    margin-bottom:18px;
}

.form-group label {
    display:block;
    font-size:12px;
    font-weight:bold;
    margin-bottom:9px;
}

.form-group input,
.form-group select {
    width:100%;
    padding:14px;
    border-radius:8px;
    border:1px solid var(--border);
    outline:none;
    color:#fff;
    background:var(--panel2);
    font-size:13px;
}

.form-group input:focus,
.form-group select:focus {
    border-color:var(--gold);
}

.form-group input[readonly] {
    background:#292929;
    color:#aaa;
    cursor:not-allowed;
}

.form-group select option {
    background:#222;
    color:#fff;
}

input[type=date]::-webkit-calendar-picker-indicator {
    filter:invert(1);
}

.form-row {
    display:grid;
    grid-template-columns:1fr 1fr;
    gap:13px;
}

/* ADDED DETAILS */

.form-divider {
    border:0;
    border-top:1px solid var(--border);
    margin:25px 0;
}

.form-subtitle {
    font-size:14px;
    font-weight:bold;
    margin-bottom:17px;
    display:flex;
    align-items:center;
    gap:9px;
}

.form-subtitle i {
    color:var(--gold);
}

.required {
    color:var(--gold-light);
}

.field-note {
    display:block;
    color:var(--muted);
    font-size:10px;
    line-height:1.6;
    margin-top:7px;
}

.protection-options {
    display:grid;
    grid-template-columns:1fr;
    gap:10px;
}

.protection-option input {
    position:absolute;
    opacity:0;
}

.protection-card {
    display:block;
    padding:15px;
    border:1px solid var(--border);
    background:var(--panel2);
    border-radius:9px;
    cursor:pointer;
    transition:.2s;
}

.protection-option input:checked + .protection-card {
    border-color:var(--gold);
    background:rgba(213,168,79,.10);
}

.protection-card strong {
    display:block;
    font-size:12px;
    margin-bottom:6px;
}

.protection-card span {
    display:block;
    font-size:11px;
    color:var(--muted);
    line-height:1.6;
}

.protection-card i {
    color:var(--gold);
    margin-right:7px;
}

.summary {
    padding:17px;
    border-radius:10px;
    background:var(--panel2);
    margin:22px 0;
}

.summary-row {
    display:flex;
    justify-content:space-between;
    gap:12px;
    margin-bottom:13px;
    color:var(--muted);
    font-size:12px;
}

.summary-row:last-child {
    margin-bottom:0;
    padding-top:13px;
    border-top:1px solid var(--border);
    color:var(--gold-light);
    font-size:16px;
    font-weight:bold;
}

.submit-btn {
    width:100%;
    padding:16px;
    border:0;
    border-radius:8px;
    background:var(--gold);
    color:#17120a;
    font-size:13px;
    font-weight:900;
    cursor:pointer;
}

.submit-btn:hover {
    background:var(--gold-light);
}

.notice {
    margin-top:14px;
    color:var(--muted);
    font-size:11px;
    line-height:1.7;
}

.error-box {
    margin-bottom:20px;
    padding:15px;
    border:1px solid rgba(239,100,100,.4);
    border-radius:9px;
    background:rgba(239,100,100,.1);
    color:#ffaaaa;
    font-size:12px;
    line-height:1.8;
}

@media(max-width:900px) {
    .layout {
        grid-template-columns:1fr;
    }
}

@media(max-width:520px) {
    .page {
        padding:20px 13px 40px;
    }

    .panel {
        padding:17px;
    }

    .heading h1 {
        font-size:25px;
    }

    .form-row {
        grid-template-columns:1fr;
        gap:0;
    }

    .photo-gallery {
        grid-template-columns:1fr 1fr;
    }

    .main-image {
        height:220px;
    }
}

</style>

</head>

<body>

<div class="page">

<header class="topbar">

    <a href="../pages/dashboard.php" class="brand">
        Renta<span>Go.</span>
    </a>

    <a href="../vehicles/index.php" class="back-link">
        <i class="fa-solid fa-arrow-left"></i>
        Back to Vehicles
    </a>

</header>

<div class="heading">

    <h1>Book Your Vehicle</h1>

    <p>Review vehicle information and complete your rental details.</p>

</div>

<div class="layout">

<!-- =====================================
     LEFT: VEHICLE INFORMATION
===================================== -->

<div>

<section class="panel">

    <h2 class="section-title">
        <i class="fa-solid fa-car"></i>
        Vehicle Overview
    </h2>

    <?php if ($mainImage): ?>

        <img
            src="<?= e($mainImage) ?>"
            alt="<?= e($vehicle['vehicle_name']) ?>"
            class="main-image">

    <?php else: ?>

        <div class="image-placeholder">
            <i class="fa-solid fa-car-side"></i>
            <span>No vehicle photo available</span>
        </div>

    <?php endif; ?>

    <div class="category">
        <?= e($vehicle['category_name']) ?>
    </div>

    <h2 class="vehicle-name">
        <?= e($vehicle['vehicle_name']) ?>
    </h2>

    <p class="description">
        <?= e($vehicle['description'] ?: 'No vehicle description available.') ?>
    </p>

    <div class="spec-grid">

        <div class="spec">
            <div class="spec-label">Brand</div>
            <div class="spec-value"><?= e($vehicle['brand']) ?></div>
        </div>

        <div class="spec">
            <div class="spec-label">Model</div>
            <div class="spec-value"><?= e($vehicle['model']) ?></div>
        </div>

        <div class="spec">
            <div class="spec-label">Model Year</div>
            <div class="spec-value"><?= e($vehicle['year']) ?></div>
        </div>

        <div class="spec">
            <div class="spec-label">Plate Number</div>
            <div class="spec-value"><?= e($vehicle['plate_number']) ?></div>
        </div>

        <div class="spec">
            <div class="spec-label">Category</div>
            <div class="spec-value"><?= e($vehicle['category_name']) ?></div>
        </div>

        <div class="spec">
            <div class="spec-label">Transmission</div>
            <div class="spec-value"><?= e($vehicle['transmission']) ?></div>
        </div>

        <div class="spec">
            <div class="spec-label">Fuel Type</div>
            <div class="spec-value"><?= e($vehicle['fuel_type']) ?></div>
        </div>

        <div class="spec">
            <div class="spec-label">Seating Capacity</div>
            <div class="spec-value">
                <?= e($vehicle['seating_capacity']) ?> Passengers
            </div>
        </div>

    </div>

    <div class="price-box">
        <small>Rental Price Per Day</small>
        <div class="price">
            ₱<?= number_format($pricePerDay, 2) ?>
        </div>
    </div>

    <!-- INTERIOR DETAILS -->

    <div class="detail-section">

        <div class="detail-heading">

            <div class="detail-heading-icon">
                <i class="fa-solid fa-car-side"></i>
            </div>

            <div>
                <h3>Interior Details</h3>
                <p>Interior features and passenger comfort</p>
            </div>

        </div>

        <div class="spec-grid">

            <div class="spec">
                <div class="spec-label">Interior Color</div>
                <div class="spec-value">
                    <?= e($vehicle['interior_color'] ?: 'Not specified') ?>
                </div>
            </div>

            <div class="spec">
                <div class="spec-label">Seat Material</div>
                <div class="spec-value">
                    <?= e($vehicle['seat_material'] ?: 'Not specified') ?>
                </div>
            </div>

            <div class="spec">
                <div class="spec-label">Air Conditioning</div>
                <div class="spec-value">
                    <?= e($vehicle['air_conditioning'] ?: 'Not specified') ?>
                </div>
            </div>

            <div class="spec">
                <div class="spec-label">Dashboard Features</div>
                <div class="spec-value">
                    <?= e($vehicle['dashboard_features'] ?: 'Not specified') ?>
                </div>
            </div>

        </div>

        <?php
        $interiorUrl = bookingImageUrl($vehicle['interior_image'] ?? null);
        ?>

        <?php if ($interiorUrl): ?>

            <img
                src="<?= e($interiorUrl) ?>"
                alt="Vehicle interior"
                class="detail-photo">

        <?php else: ?>

            <div class="empty-photo">
                <i class="fa-regular fa-image"></i>
                Interior photo not uploaded
            </div>

        <?php endif; ?>

    </div>

    <!-- ENGINE DETAILS -->

    <div class="detail-section">

        <div class="detail-heading">

            <div class="detail-heading-icon">
                <i class="fa-solid fa-gears"></i>
            </div>

            <div>
                <h3>Engine Details</h3>
                <p>Vehicle engine specifications</p>
            </div>

        </div>

        <div class="spec-grid">

            <div class="spec">
                <div class="spec-label">Engine Type</div>
                <div class="spec-value">
                    <?= e($vehicle['engine_type'] ?: 'Not specified') ?>
                </div>
            </div>

            <div class="spec">
                <div class="spec-label">Engine Capacity</div>
                <div class="spec-value">
                    <?= $vehicle['engine_capacity_cc']
                        ? number_format((int)$vehicle['engine_capacity_cc']) . ' CC'
                        : 'Not specified' ?>
                </div>
            </div>

        </div>

        <?php
        $engineUrl = bookingImageUrl($vehicle['engine_image'] ?? null);
        ?>

        <?php if ($engineUrl): ?>

            <img
                src="<?= e($engineUrl) ?>"
                alt="Vehicle engine"
                class="detail-photo">

        <?php else: ?>

            <div class="empty-photo">
                <i class="fa-regular fa-image"></i>
                Engine photo not uploaded
            </div>

        <?php endif; ?>

    </div>

    <!-- SEAT DETAILS -->

    <div class="detail-section">

        <div class="detail-heading">

            <div class="detail-heading-icon">
                <i class="fa-solid fa-users"></i>
            </div>

            <div>
                <h3>Seat Details</h3>
                <p>Seating configuration and passenger capacity</p>
            </div>

        </div>

        <div class="spec-grid">

            <div class="spec">
                <div class="spec-label">Seating Capacity</div>
                <div class="spec-value">
                    <?= e($vehicle['seating_capacity']) ?> Passengers
                </div>
            </div>

            <div class="spec">
                <div class="spec-label">Seat Configuration</div>
                <div class="spec-value">
                    <?= e($vehicle['seat_configuration'] ?: 'Not specified') ?>
                </div>
            </div>

            <div class="spec">
                <div class="spec-label">Foldable Rear Seats</div>
                <div class="spec-value">
                    <?= e($vehicle['foldable_rear_seats'] ?: 'Not specified') ?>
                </div>
            </div>

            <div class="spec">
                <div class="spec-label">Seat Material</div>
                <div class="spec-value">
                    <?= e($vehicle['seat_material'] ?: 'Not specified') ?>
                </div>
            </div>

        </div>

        <?php
        $seatsUrl = bookingImageUrl($vehicle['seats_image'] ?? null);
        ?>

        <?php if ($seatsUrl): ?>

            <img
                src="<?= e($seatsUrl) ?>"
                alt="Vehicle seats"
                class="detail-photo">

        <?php else: ?>

            <div class="empty-photo">
                <i class="fa-regular fa-image"></i>
                Seats photo not uploaded
            </div>

        <?php endif; ?>

    </div>

    <!-- OTHER DETAIL PHOTOS -->

    <div class="detail-section">

        <div class="detail-heading">

            <div class="detail-heading-icon">
                <i class="fa-solid fa-images"></i>
            </div>

            <div>
                <h3>Vehicle Photo Gallery</h3>
                <p>Uploaded vehicle photos</p>
            </div>

        </div>

        <div class="photo-gallery">

            <?php foreach ($detailPhotos as $photo): ?>

                <div class="photo-card">

                    <?php if ($photo['url']): ?>

                        <img
                            src="<?= e($photo['url']) ?>"
                            alt="<?= e($photo['title']) ?>">

                    <?php else: ?>

                        <div class="empty-photo">
                            <i class="fa-regular fa-image"></i>
                            No photo
                        </div>

                    <?php endif; ?>

                    <div class="photo-caption">
                        <?= e($photo['title']) ?>
                    </div>

                </div>

            <?php endforeach; ?>

        </div>

    </div>

</section>

</div>

<!-- =====================================
     RIGHT: BOOKING FORM
===================================== -->

<div>

<section class="panel">

    <h2 class="section-title">
        <i class="fa-solid fa-calendar-check"></i>
        Rental Information
    </h2>

    <?php if ($errors): ?>

        <div class="error-box">

            <strong>Please check the following:</strong>

            <ul style="padding-left:20px;margin-top:8px;">

                <?php foreach ($errors as $error): ?>

                    <li><?= e($error) ?></li>

                <?php endforeach; ?>

            </ul>

        </div>

    <?php endif; ?>

    <form method="POST" action="">

        <input
            type="hidden"
            name="csrf_token"
            value="<?= e($csrfToken) ?>">

        <!-- CUSTOMER DETAILS -->

        <h3 class="form-subtitle">
            <i class="fa-solid fa-user"></i>
            Customer Details
        </h3>

        <div class="form-group">

            <label>Full Name</label>

            <input
                type="text"
                value="<?= e($customer['full_name']) ?>"
                readonly>

        </div>

        <div class="form-group">

            <label>Email Address</label>

            <input
                type="email"
                value="<?= e($customer['email']) ?>"
                readonly>

        </div>

        <div class="form-group">

            <label for="phone">
                Contact Number <span class="required">*</span>
            </label>

            <input
                type="text"
                name="phone"
                id="phone"
                maxlength="30"
                placeholder="Enter your contact number"
                value="<?= e($phone) ?>"
                required>

        </div>

        <div class="form-group">

            <label for="address">
                Complete Address <span class="required">*</span>
            </label>

            <input
                type="text"
                name="address"
                id="address"
                maxlength="255"
                placeholder="Enter your complete address"
                value="<?= e($address) ?>"
                required>

        </div>

        <hr class="form-divider">

        <!-- DRIVER LICENSE DETAILS -->

        <h3 class="form-subtitle">
            <i class="fa-solid fa-id-card"></i>
            Driver's License Details
        </h3>

        <div class="form-group">

            <label for="license_number">
                License Number <span class="required">*</span>
            </label>

            <input
                type="text"
                name="license_number"
                id="license_number"
                maxlength="100"
                placeholder="Enter driver's license number"
                value="<?= e($licenseNumber) ?>"
                required>

        </div>

        <div class="form-group">

            <label for="license_type">
                License Type <span class="required">*</span>
            </label>

            <select
                name="license_type"
                id="license_type"
                required>

                <option value="">Select License Type</option>

                <option
                    value="Non-Professional"
                    <?= $licenseType === 'Non-Professional' ? 'selected' : '' ?>>
                    Non-Professional
                </option>

                <option
                    value="Professional"
                    <?= $licenseType === 'Professional' ? 'selected' : '' ?>>
                    Professional
                </option>

            </select>

        </div>

        <div class="form-group">

            <label for="license_expiry">
                License Expiration Date <span class="required">*</span>
            </label>

            <input
                type="date"
                name="license_expiry"
                id="license_expiry"
                min="<?= date('Y-m-d') ?>"
                value="<?= e($licenseExpiry) ?>"
                required>

        </div>

        <hr class="form-divider">

        <!-- EMERGENCY CONTACT -->

        <h3 class="form-subtitle">
            <i class="fa-solid fa-phone-volume"></i>
            Emergency Contact
        </h3>

        <div class="form-group">

            <label for="emergency_contact_name">
                Contact Person <span class="required">*</span>
            </label>

            <input
                type="text"
                name="emergency_contact_name"
                id="emergency_contact_name"
                maxlength="150"
                placeholder="Emergency contact full name"
                value="<?= e($emergencyName) ?>"
                required>

        </div>

        <div class="form-group">

            <label for="emergency_contact_relationship">
                Relationship <span class="required">*</span>
            </label>

            <input
                type="text"
                name="emergency_contact_relationship"
                id="emergency_contact_relationship"
                maxlength="100"
                placeholder="Example: Parent, Sibling, Spouse"
                value="<?= e($emergencyRelationship) ?>"
                required>

        </div>

        <div class="form-group">

            <label for="emergency_contact_phone">
                Contact Number <span class="required">*</span>
            </label>

            <input
                type="text"
                name="emergency_contact_phone"
                id="emergency_contact_phone"
                maxlength="30"
                placeholder="Emergency contact number"
                value="<?= e($emergencyPhone) ?>"
                required>

        </div>

        <hr class="form-divider">

        <!-- RENTAL PROTECTION PLAN -->

        <h3 class="form-subtitle">
            <i class="fa-solid fa-shield-halved"></i>
            Rental Protection Plan
        </h3>

        <div class="protection-options">

            <div class="protection-option">

                <input
                    type="radio"
                    name="insurance_option"
                    id="no_coverage"
                    value="No Additional Coverage"
                    <?= $insuranceOption === 'No Additional Coverage' ? 'checked' : '' ?>>

                <label for="no_coverage" class="protection-card">

                    <strong>
                        <i class="fa-solid fa-car"></i>
                        No Additional Coverage
                    </strong>

                    <span>
                        Continue with the standard rental arrangement.
                    </span>

                </label>

            </div>

            <div class="protection-option">

                <input
                    type="radio"
                    name="insurance_option"
                    id="basic_coverage"
                    value="Basic Coverage"
                    <?= $insuranceOption === 'Basic Coverage' ? 'checked' : '' ?>>

                <label for="basic_coverage" class="protection-card">

                    <strong>
                        <i class="fa-solid fa-shield"></i>
                        Basic Coverage
                    </strong>

                    <span>
                        Select the basic protection option for your rental request.
                    </span>

                </label>

            </div>

            <div class="protection-option">

                <input
                    type="radio"
                    name="insurance_option"
                    id="full_coverage"
                    value="Full Coverage"
                    <?= $insuranceOption === 'Full Coverage' ? 'checked' : '' ?>>

                <label for="full_coverage" class="protection-card">

                    <strong>
                        <i class="fa-solid fa-shield-heart"></i>
                        Full Coverage
                    </strong>

                    <span>
                        Select the full protection option for your rental request.
                    </span>

                </label>

            </div>

        </div>

        <p class="field-note">
            Protection options are for the RentaGo project demonstration.
            Actual coverage and fees must be confirmed by the rental provider.
            No additional protection fee is currently included.
        </p>

        <hr class="form-divider">

        <!-- RENTAL INFORMATION -->

        <h3 class="form-subtitle">
            <i class="fa-solid fa-calendar-check"></i>
            Rental Information
        </h3>

        <div class="form-row">

            <div class="form-group">

                <label for="pickup_date">Pickup Date</label>

                <input
                    type="date"
                    name="pickup_date"
                    id="pickup_date"
                    min="<?= date('Y-m-d') ?>"
                    value="<?= e($pickupDate) ?>"
                    required>

            </div>

            <div class="form-group">

                <label for="return_date">Return Date</label>

                <input
                    type="date"
                    name="return_date"
                    id="return_date"
                    min="<?= date('Y-m-d', strtotime('+1 day')) ?>"
                    value="<?= e($returnDate) ?>"
                    required>

            </div>

        </div>

        <!-- FIXED PICKUP LOCATION -->

        <div class="form-group">

            <label for="pickup_location">Pickup Location</label>

            <input
                type="text"
                id="pickup_location"
                value="RentaGo Store"
                readonly>

            <small class="field-note">
                All vehicles must be picked up at the RentaGo Store.
            </small>

        </div>

        <div class="form-group">

            <label for="payment_method">Payment Method</label>

            <select
                name="payment_method"
                id="payment_method"
                required>

                <option value="Cash"
                    <?= $paymentMethod === 'Cash' ? 'selected' : '' ?>>
                    Cash
                </option>

                <option value="GCash"
                    <?= $paymentMethod === 'GCash' ? 'selected' : '' ?>>
                    GCash
                </option>

                <option value="Bank Transfer"
                    <?= $paymentMethod === 'Bank Transfer' ? 'selected' : '' ?>>
                    Bank Transfer
                </option>

            </select>

        </div>

        <div class="summary">

            <div class="summary-row">
                <span>Vehicle</span>
                <strong><?= e($vehicle['vehicle_name']) ?></strong>
            </div>

            <div class="summary-row">
                <span>Price Per Day</span>
                <strong>₱<?= number_format($pricePerDay, 2) ?></strong>
            </div>

            <div class="summary-row">
                <span>Rental Duration</span>
                <strong id="rentalDays">0 Days</strong>
            </div>

            <div class="summary-row">
                <span>Total Amount</span>
                <strong id="totalAmount">₱0.00</strong>
            </div>

        </div>

        <button type="submit" class="submit-btn">
            <i class="fa-solid fa-calendar-check"></i>
            Submit Booking
        </button>

        <p class="notice">
            Your booking will be submitted with Pending status.
            The administrator must review your request before confirmation.
        </p>

    </form>

</section>

</div>

</div>

</div>

<script>

const pickupInput = document.getElementById('pickup_date');
const returnInput = document.getElementById('return_date');

const rentalDays = document.getElementById('rentalDays');
const totalAmount = document.getElementById('totalAmount');

const pricePerDay = <?= json_encode($pricePerDay) ?>;

function updateRentalSummary() {

    const pickup = pickupInput.value;
    const returning = returnInput.value;

    let days = 0;

    if (pickup && returning) {

        const start = new Date(pickup + 'T00:00:00');
        const end = new Date(returning + 'T00:00:00');

        days = Math.round((end - start) / 86400000);

        if (days < 1) {
            days = 0;
        }

    }

    rentalDays.textContent =
        days + (days === 1 ? ' Day' : ' Days');

    totalAmount.textContent = '₱' +
        (days * pricePerDay).toLocaleString('en-PH', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });

}

pickupInput.addEventListener('change', function() {

    if (pickupInput.value) {

        const minDate = new Date(pickupInput.value + 'T00:00:00');

        minDate.setDate(minDate.getDate() + 1);

        const year = minDate.getFullYear();
        const month = String(minDate.getMonth() + 1).padStart(2, '0');
        const day = String(minDate.getDate()).padStart(2, '0');

        returnInput.min = `${year}-${month}-${day}`;

        if (returnInput.value && returnInput.value <= pickupInput.value) {
            returnInput.value = '';
        }

    }

    updateRentalSummary();

});

returnInput.addEventListener('change', updateRentalSummary);

updateRentalSummary();

</script>

</body>
</html>
