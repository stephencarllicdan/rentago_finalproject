
<?php
require_once "../config/database.php";
require_once "../includes/functions.php";
require_once "../includes/auth.php";
require_once "helpers.php";

requireLogin();

/* USER INFORMATION */
$stmt = $pdo->prepare("
    SELECT user_id, full_name, email, role
    FROM users
    WHERE user_id = ?
    LIMIT 1
");
$stmt->execute([$_SESSION['user_id']]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    logoutUser();
    redirect("/rentago/pages/login.php");
    exit;
}

$_SESSION['full_name'] = $user['full_name'];
$_SESSION['role'] = $user['role'];

$isAdmin = strtolower($user['role']) === 'admin';
$isCustomer = strtolower($user['role']) === 'customer';

if (!$isAdmin && !$isCustomer) {
    logoutUser();
    redirect("/rentago/pages/login.php");
    exit;
}

/* HELPER FUNCTIONS */
function vehiclePageEscape($value)
{
    return htmlspecialchars(
        (string)($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

function vehiclePageStatusClass($status)
{
    switch (strtolower((string)$status)) {
        case 'available':
            return 'status-available';

        case 'rented':
            return 'status-rented';

        case 'maintenance':
            return 'status-maintenance';

        default:
            return 'status-default';
    }
}

/*
|--------------------------------------------------------------------------
| UPLOADED VEHICLE IMAGE
|--------------------------------------------------------------------------
*/

function vehiclePageUploadedImage($image)
{
    if (empty($image)) {
        return null;
    }

    $filename = basename(str_replace('\\', '/', $image));

    if ($filename === '' || $filename === '.' || $filename === '..') {
        return null;
    }

    $physicalPath = __DIR__ . '/../uploads/' . $filename;

    if (!is_file($physicalPath)) {
        return null;
    }

    return '/rentago/uploads/' . rawurlencode($filename);
}

/* SEARCH AND FILTER */
$search = trim($_GET['search'] ?? '');
$categoryFilter = trim($_GET['category'] ?? '');
$statusFilter = trim($_GET['status'] ?? '');

/* CATEGORIES */
$categories = $pdo->query("
    SELECT category_id, category_name
    FROM categories
    ORDER BY category_name ASC
")->fetchAll(PDO::FETCH_ASSOC);

/* VEHICLE QUERY */
$sql = "
    SELECT
        v.*,
        COALESCE(c.category_name, 'Uncategorized') AS category_name
    FROM vehicles v
    LEFT JOIN categories c
        ON v.category_id = c.category_id
    WHERE 1 = 1
";

$params = [];

if ($isCustomer) {
    $sql .= " AND v.status = 'Available'";
}

if ($search !== '') {
    $sql .= "
        AND (
            v.vehicle_name LIKE ?
            OR v.brand LIKE ?
            OR v.model LIKE ?
    ";

    $term = "%{$search}%";

    $params[] = $term;
    $params[] = $term;
    $params[] = $term;

    if ($isAdmin) {
        $sql .= " OR v.plate_number LIKE ?";
        $params[] = $term;
    }

    $sql .= ")";
}

if ($categoryFilter !== '' && ctype_digit($categoryFilter)) {
    $sql .= " AND v.category_id = ?";
    $params[] = (int)$categoryFilter;
}

if (
    $isAdmin &&
    in_array($statusFilter, ['Available', 'Rented', 'Maintenance'], true)
) {
    $sql .= " AND v.status = ?";
    $params[] = $statusFilter;
}

$sql .= " ORDER BY v.created_at DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);

$vehicles = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* VEHICLE STATISTICS */
$stats = $pdo->query("
    SELECT
        COUNT(*) AS total,
        COALESCE(SUM(CASE WHEN status = 'Available' THEN 1 ELSE 0 END), 0) AS available,
        COALESCE(SUM(CASE WHEN status = 'Rented' THEN 1 ELSE 0 END), 0) AS rented,
        COALESCE(SUM(CASE WHEN status = 'Maintenance' THEN 1 ELSE 0 END), 0) AS maintenance
    FROM vehicles
")->fetch(PDO::FETCH_ASSOC);

/* MESSAGES */
$message = $_SESSION['vehicle_message'] ?? '';
$messageType = $_SESSION['vehicle_message_type'] ?? 'success';

unset(
    $_SESSION['vehicle_message'],
    $_SESSION['vehicle_message_type']
);

/* CSRF TOKEN */
$csrfToken = '';

if ($isAdmin) {
    $csrfToken = vehicleCsrfToken();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title><?= $isAdmin ? 'Vehicle Management' : 'Browse Vehicles' ?> | RentaGo</title>

<link rel="stylesheet" href="../assets/style.css">

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

<style>

:root {
    --gold: #d5ad65;
    --gold-light: #f0d6a4;
    --page-bg: #000000;
    --panel: #101010;
    --panel-light: #181818;
    --border: #292929;
    --muted: #999999;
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
    min-height: 100vh;
    min-width: 0;
    background: #000000 !important;
    color: #f5f5f5 !important;
}

/* TOP HEADER */

.vehicle-topbar {
    min-height: 66px;
    width: 100%;
    display: flex;
    align-items: center;
    gap: 14px;
    padding: 10px 28px;
    background: #080808;
    border-bottom: 1px solid #292929;
}

.vehicle-menu-btn {
    width: 42px;
    height: 42px;
    flex: 0 0 42px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border: 1px solid #303030;
    border-radius: 10px;
    background: #111111;
    color: var(--gold);
    font-size: 17px;
    cursor: pointer;
    transition: .2s;
}

.vehicle-menu-btn:hover {
    background: #1b1b1b;
    border-color: var(--gold);
}

.vehicle-topbar-info {
    min-width: 0;
    display: flex;
    flex-direction: column;
    gap: 3px;
}

.vehicle-topbar-breadcrumb {
    color: #888888;
    font-size: 10px;
}

.vehicle-topbar-breadcrumb span {
    color: var(--gold);
}

.vehicle-topbar-title {
    margin: 0;
    color: #ffffff;
    font-family: 'Manrope', sans-serif;
    font-size: 21px;
    font-weight: 800;
}

/* PAGE */

.vehicle-page {
    width: 100%;
    max-width: 1600px;
    min-height: 100vh;
    margin: 0 auto;
    padding: 28px 32px 45px;
    background: #000000;
}

/* HERO */

.vehicle-hero {
    min-height: 260px;
    padding: 38px 42px;
    margin-bottom: 27px;
    display: flex;
    align-items: center;
    overflow: hidden;
    position: relative;
    border: 1px solid rgba(213,173,101,.25);
    border-radius: 15px;
    background-color: #080808;
    background-image:
        linear-gradient(
            90deg,
            rgba(0,0,0,.97) 0%,
            rgba(0,0,0,.85) 43%,
            rgba(0,0,0,.18) 100%
        ),
        url('https://images.unsplash.com/photo-1552519507-da3b142c6e3d?auto=format&fit=crop&w=1800&q=90');
    background-position: center 55%;
    background-size: cover;
    background-repeat: no-repeat;
}

.vehicle-hero-content {
    max-width: 510px;
    position: relative;
    z-index: 1;
}

.vehicle-hero-label {
    margin-bottom: 13px;
    color: var(--gold-light);
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 3px;
}

.vehicle-hero h1 {
    margin: 0 0 12px;
    color: #ffffff;
    font-family: 'Manrope', sans-serif;
    font-size: 37px;
    line-height: 1.2;
}

.vehicle-hero p {
    max-width: 450px;
    margin: 0 0 22px;
    color: #c5c5c5;
    font-size: 13px;
    line-height: 1.8;
}

.vehicle-add-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 9px;
    padding: 12px 19px;
    border: 1px solid var(--gold);
    border-radius: 7px;
    background: var(--gold);
    color: #151515;
    font-size: 12px;
    font-weight: 800;
    text-decoration: none;
    transition: .2s;
}

.vehicle-add-btn:hover {
    background: var(--gold-light);
    transform: translateY(-2px);
}

/* ALERT */

.vehicle-alert {
    padding: 13px 16px;
    margin-bottom: 20px;
    border-radius: 8px;
    font-size: 13px;
}

.vehicle-alert.success {
    color: #9ce6b3;
    background: #101a13;
    border: 1px solid #285b39;
}

.vehicle-alert.error {
    color: #ffaaaa;
    background: #1c1010;
    border: 1px solid #663030;
}

/* STATISTICS */

.vehicle-stats {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 17px;
    margin-bottom: 32px;
}

.vehicle-stat-card {
    min-height: 112px;
    padding: 20px;
    display: flex;
    align-items: center;
    gap: 15px;
    position: relative;
    overflow: hidden;
    border: 1px solid var(--border);
    border-radius: 12px;
    background: #101010;
}

.vehicle-stat-card::before {
    content: "";
    position: absolute;
    top: 0;
    bottom: 0;
    left: 0;
    width: 3px;
    background: var(--gold);
}

.vehicle-stat-icon {
    width: 46px;
    height: 46px;
    flex-shrink: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 10px;
    color: var(--gold-light);
    background: #241e13;
    font-size: 18px;
}

.vehicle-stat-info span {
    display: block;
    margin-bottom: 7px;
    color: #aaaaaa;
    font-size: 11px;
}

.vehicle-stat-info strong {
    display: block;
    color: #ffffff;
    font-size: 27px;
    line-height: 1;
}

.vehicle-stat-info small {
    display: block;
    margin-top: 7px;
    color: #777777;
    font-size: 10px;
}

/* INVENTORY */

.vehicle-inventory-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    margin-bottom: 17px;
}

.vehicle-inventory-heading h3 {
    margin: 0 0 6px;
    color: #ffffff;
    font-size: 19px;
    font-weight: 800;
}

.vehicle-inventory-heading p {
    margin: 0;
    color: #888888;
    font-size: 12px;
}

.vehicle-result-count {
    color: var(--gold-light);
    font-size: 12px;
    white-space: nowrap;
}

/* FILTER */

.vehicle-filter {
    display: grid;
    grid-template-columns: minmax(180px, 1.7fr) minmax(140px, 1fr) minmax(140px, 1fr) auto auto;
    gap: 10px;
    padding: 17px;
    margin-bottom: 23px;
    border: 1px solid var(--border);
    border-radius: 11px;
    background: #101010;
}

.vehicle-filter input,
.vehicle-filter select {
    width: 100%;
    min-width: 0;
    height: 43px;
    padding: 0 12px;
    border: 1px solid #383838;
    border-radius: 7px;
    outline: none;
    background: #181818;
    color: #eeeeee;
    font-size: 12px;
}

.vehicle-filter input::placeholder {
    color: #777777;
}

.vehicle-filter input:focus,
.vehicle-filter select:focus {
    border-color: var(--gold);
}

.vehicle-filter select option {
    background: #181818;
    color: #ffffff;
}

.vehicle-filter button,
.vehicle-reset {
    height: 43px;
    padding: 0 16px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    border-radius: 7px;
    white-space: nowrap;
    font-size: 12px;
    font-weight: 700;
    cursor: pointer;
    text-decoration: none;
}

.vehicle-filter button {
    border: 1px solid var(--gold);
    background: var(--gold);
    color: #151515;
}

.vehicle-reset {
    border: 1px solid #51432c;
    background: transparent;
    color: var(--gold-light);
}

/* VEHICLE GRID */

.vehicle-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 21px;
}

.vehicle-card {
    min-width: 0;
    overflow: hidden;
    border: 1px solid var(--border);
    border-radius: 12px;
    background: #101010;
    transition: .2s;
}

.vehicle-card:hover {
    transform: translateY(-3px);
    border-color: rgba(213,173,101,.5);
}

/* VEHICLE IMAGE */

.vehicle-image {
    height: 195px;
    position: relative;
    overflow: hidden;
    background: #181818;
}

.vehicle-image img {
    display: block;
    width: 100%;
    height: 100%;
    object-fit: cover;
    transition: transform .35s;
}

.vehicle-card:hover .vehicle-image img {
    transform: scale(1.04);
}

.vehicle-no-image {
    width: 100%;
    height: 100%;
    display: flex;
    align-items: center;
    justify-content: center;
    color: var(--gold);
    font-size: 48px;
    background: #181818;
}

/* STATUS */

.vehicle-status {
    position: absolute;
    top: 13px;
    right: 13px;
    padding: 7px 11px;
    border-radius: 20px;
    font-size: 10px;
    font-weight: 700;
    text-transform: uppercase;
    backdrop-filter: blur(8px);
}

.status-available {
    color: #ffffff;
    background: rgba(22,163,74,.92);
}

.status-rented {
    color: #ffffff;
    background: rgba(217,119,6,.92);
}

.status-maintenance {
    color: #ffffff;
    background: rgba(220,38,38,.92);
}

.status-default {
    color: #ffffff;
    background: rgba(100,100,100,.92);
}

/* VEHICLE DETAILS */

.vehicle-details {
    padding: 19px;
    background: #101010;
}

.vehicle-category {
    display: inline-block;
    margin-bottom: 8px;
    color: var(--gold-light);
    font-size: 10px;
    font-weight: 700;
    letter-spacing: 1px;
    text-transform: uppercase;
}

.vehicle-details h3 {
    margin: 0 0 6px;
    color: #ffffff;
    font-size: 17px;
}

.vehicle-subtitle {
    margin: 0;
    color: #929292;
    font-size: 11px;
}

.vehicle-specs {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 7px;
    padding: 15px 0;
    margin-top: 14px;
    border-top: 1px solid #303030;
    border-bottom: 1px solid #303030;
}

.vehicle-specs span {
    display: flex;
    align-items: center;
    gap: 6px;
    min-width: 0;
    color: #aaaaaa;
    font-size: 10px;
}

.vehicle-specs i {
    color: var(--gold);
    font-size: 11px;
}

.vehicle-bottom {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    padding: 15px 0;
}

.vehicle-price strong {
    display: block;
    color: var(--gold-light);
    font-size: 19px;
}

.vehicle-price small {
    display: block;
    margin-top: 4px;
    color: #888888;
    font-size: 10px;
}

.vehicle-plate {
    padding: 7px 9px;
    border: 1px solid #393939;
    border-radius: 5px;
    background: #181818;
    color: #bbbbbb;
    font-size: 10px;
    font-weight: 700;
}

/* ACTIONS */

.vehicle-actions {
    display: grid;
    grid-template-columns: 1fr auto;
    gap: 9px;
    padding-top: 13px;
    border-top: 1px solid #303030;
}

.vehicle-actions form {
    margin: 0;
}

.vehicle-edit-btn,
.vehicle-delete-btn,
.vehicle-book-btn {
    min-height: 39px;
    padding: 0 12px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    border-radius: 6px;
    font-size: 11px;
    font-weight: 700;
    cursor: pointer;
    text-decoration: none;
    transition: .2s;
}

.vehicle-edit-btn {
    border: 1px solid rgba(213,173,101,.25);
    background: #241e13;
    color: var(--gold-light);
}

.vehicle-delete-btn {
    border: 1px solid rgba(220,38,38,.2);
    background: #241313;
    color: #ffaaaa;
}

.vehicle-delete-btn:hover {
    filter: brightness(1.2);
}

.vehicle-book-btn {
    width: 100%;
    min-height: 43px;
    border: 1px solid var(--gold);
    background: var(--gold);
    color: #151515;
    font-size: 12px;
}

.vehicle-book-btn:hover {
    background: var(--gold-light);
    transform: translateY(-1px);
}

/* EMPTY STATE */

.vehicle-empty {
    padding: 55px 20px;
    text-align: center;
    border: 1px solid var(--border);
    border-radius: 12px;
    background: #101010;
}

.vehicle-empty-icon {
    margin-bottom: 15px;
    color: var(--gold);
    font-size: 42px;
}

.vehicle-empty h3 {
    margin: 0 0 8px;
    color: #ffffff;
}

.vehicle-empty p {
    margin: 0 0 20px;
    color: #888888;
    font-size: 12px;
}

/* FOOTER */

.vehicle-footer {
    display: flex;
    justify-content: space-between;
    gap: 15px;
    margin-top: 35px;
    padding-top: 18px;
    border-top: 1px solid #292929;
    color: #777777;
    font-size: 10px;
}

/* =========================================
   TABLET RESPONSIVE
========================================= */

@media (max-width: 1200px) {

    .vehicle-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .vehicle-stats {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .vehicle-filter {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .vehicle-filter input {
        grid-column: 1 / -1;
    }

}

@media (max-width: 900px) {

    .vehicle-page {
        padding: 20px 18px 35px;
    }

    .vehicle-hero {
        min-height: 230px;
        padding: 30px;
        background-position: center;
    }

    .vehicle-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 15px;
    }

    .vehicle-filter {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .vehicle-filter input {
        grid-column: 1 / -1;
    }

}

/* =========================================
   MOBILE RESPONSIVE
========================================= */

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

    /* TOP HEADER */

    .vehicle-topbar {
        width: 100%;
        min-height: 60px;
        padding: 9px 12px;
        gap: 10px;
    }

    .vehicle-menu-btn {
        width: 40px;
        height: 40px;
        flex: 0 0 40px;
        font-size: 15px;
    }

    .vehicle-topbar-info {
        flex: 1;
    }

    .vehicle-topbar-title {
        font-size: 17px;
    }

    .vehicle-topbar-breadcrumb {
        font-size: 9px;
    }

    /* PAGE */

    .vehicle-page {
        width: 100%;
        min-height: auto;
        padding: 15px 12px 28px;
    }

    /* HERO */

    .vehicle-hero {
        width: 100%;
        min-height: 220px;
        padding: 23px 19px;
        margin-bottom: 20px;
        border-radius: 11px;
        background-position: center;
    }

    .vehicle-hero-content {
        max-width: 100%;
    }

    .vehicle-hero-label {
        margin-bottom: 10px;
        font-size: 9px;
        letter-spacing: 2px;
    }

    .vehicle-hero h1 {
        font-size: 25px;
        line-height: 1.3;
    }

    .vehicle-hero p {
        margin-bottom: 16px;
        font-size: 11px;
        line-height: 1.7;
    }

    .vehicle-add-btn {
        padding: 11px 14px;
        font-size: 11px;
    }

    /* STATISTICS */

    .vehicle-stats {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 10px;
        margin-bottom: 25px;
    }

    .vehicle-stat-card {
        width: 100%;
        min-width: 0;
        min-height: 90px;
        padding: 12px 10px;
        gap: 9px;
    }

    .vehicle-stat-icon {
        width: 34px;
        height: 34px;
        font-size: 12px;
    }

    .vehicle-stat-info {
        min-width: 0;
    }

    .vehicle-stat-info span {
        font-size: 9px;
    }

    .vehicle-stat-info strong {
        font-size: 20px;
    }

    .vehicle-stat-info small {
        font-size: 8px;
    }

    /* INVENTORY HEADING */

    .vehicle-inventory-heading {
        align-items: flex-start;
        flex-direction: column;
        gap: 8px;
        margin-bottom: 14px;
    }

    .vehicle-inventory-heading h3 {
        font-size: 17px;
    }

    .vehicle-inventory-heading p {
        font-size: 10px;
        line-height: 1.5;
    }

    .vehicle-result-count {
        font-size: 10px;
    }

    /* FILTER */

    .vehicle-filter {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 9px;
        padding: 12px;
        margin-bottom: 18px;
    }

    .vehicle-filter input,
    .vehicle-filter select {
        grid-column: 1 / -1;
        width: 100%;
        min-width: 0;
        height: 42px;
        padding: 0 10px;
        font-size: 11px;
    }

    .vehicle-filter button,
    .vehicle-reset {
        width: 100%;
        min-width: 0;
        height: 40px;
        padding: 0 7px;
        font-size: 10px;
    }

    /* VEHICLE GRID */

    .vehicle-grid {
        width: 100%;
        grid-template-columns: minmax(0, 1fr);
        gap: 15px;
    }

    .vehicle-card {
        width: 100%;
        min-width: 0;
        border-radius: 11px;
    }

    .vehicle-card:hover {
        transform: none;
    }

    /* VEHICLE IMAGE */

    .vehicle-image {
        width: 100%;
        height: 210px;
    }

    .vehicle-image img {
        width: 100%;
        height: 100%;
        object-fit: cover;
    }

    .vehicle-status {
        top: 10px;
        right: 10px;
        padding: 6px 9px;
        font-size: 9px;
    }

    /* VEHICLE DETAILS */

    .vehicle-details {
        width: 100%;
        padding: 15px;
    }

    .vehicle-category {
        font-size: 9px;
    }

    .vehicle-details h3 {
        font-size: 16px;
    }

    .vehicle-subtitle {
        font-size: 10px;
        line-height: 1.5;
    }

    .vehicle-specs {
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 5px;
        padding: 13px 0;
    }

    .vehicle-specs span {
        font-size: 9px;
        gap: 4px;
    }

    .vehicle-specs i {
        font-size: 10px;
    }

    .vehicle-bottom {
        padding: 13px 0;
    }

    .vehicle-price strong {
        font-size: 17px;
    }

    .vehicle-price small {
        font-size: 9px;
    }

    .vehicle-plate {
        padding: 6px 8px;
        font-size: 9px;
    }

    /* ACTION BUTTONS */

    .vehicle-actions {
        grid-template-columns: 1fr;
        gap: 9px;
    }

    .vehicle-actions form {
        width: 100%;
    }

    .vehicle-edit-btn,
    .vehicle-delete-btn,
    .vehicle-book-btn {
        width: 100%;
        min-height: 42px;
        font-size: 11px;
    }

    /* EMPTY STATE */

    .vehicle-empty {
        padding: 35px 15px;
    }

    .vehicle-empty-icon {
        font-size: 35px;
    }

    .vehicle-empty h3 {
        font-size: 17px;
    }

    .vehicle-empty p {
        font-size: 11px;
        line-height: 1.6;
    }

    /* FOOTER */

    .vehicle-footer {
        flex-direction: column;
        gap: 8px;
        margin-top: 25px;
        font-size: 9px;
    }

}

/* =========================================
   SMALL PHONES
========================================= */

@media (max-width: 380px) {

    .vehicle-page {
        padding-left: 9px;
        padding-right: 9px;
    }

    .vehicle-hero {
        padding: 20px 15px;
    }

    .vehicle-hero h1 {
        font-size: 22px;
    }

    .vehicle-stat-card {
        padding: 10px 8px;
        gap: 7px;
    }

    .vehicle-stat-info strong {
        font-size: 18px;
    }

    .vehicle-image {
        height: 180px;
    }

    .vehicle-details {
        padding: 12px;
    }

}

/* =========================================
   SIDEBAR MOBILE OVERLAY
========================================= */

@media (max-width: 768px) {

    .sidebar-overlay {
        position: fixed;
        inset: 0;
        z-index: 998;
        background: rgba(0, 0, 0, .75);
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

    <?php include "../includes/sidebar.php"; ?>

    <div class="sidebar-overlay" id="sidebarOverlay"></div>

    <main class="main-content">

        <!-- TOP HEADER -->
        <header class="vehicle-topbar">

            <button
                type="button"
                class="vehicle-menu-btn"
                id="menuToggle"
                aria-label="Toggle sidebar"
                aria-controls="sidebar"
                aria-expanded="false"
            >
                <i class="fa-solid fa-bars"></i>
            </button>

            <div class="vehicle-topbar-info">

                <div class="vehicle-topbar-breadcrumb">
                    Pages / Management /
                    <span><?= $isAdmin ? 'Vehicles' : 'Browse Vehicles' ?></span>
                </div>

                <h2 class="vehicle-topbar-title">
                    <?= $isAdmin ? 'Vehicles' : 'Browse Vehicles' ?>
                </h2>

            </div>

        </header>

        <div class="vehicle-page">

            <!-- HERO -->
            <section class="vehicle-hero">

                <div class="vehicle-hero-content">

                    <div class="vehicle-hero-label">
                        RENTA GO / VEHICLE COLLECTION
                    </div>

                    <?php if ($isAdmin): ?>

                        <h1>Manage Your Fleet</h1>

                        <p>
                            Manage your rental vehicles, monitor availability,
                            and keep your entire fleet organized in one place.
                        </p>

                        <a href="add.php" class="vehicle-add-btn">
                            <i class="fa-solid fa-plus"></i>
                            Add New Vehicle
                        </a>

                    <?php else: ?>

                        <h1>Find Your Perfect Ride.</h1>

                        <p>
                            Explore our available vehicles and choose
                            the perfect ride for your next journey.
                            Convenient, comfortable, and reliable.
                        </p>

                        <a href="#vehicleInventory" class="vehicle-add-btn">
                            <i class="fa-solid fa-car"></i>
                            Explore Vehicles
                        </a>

                    <?php endif; ?>

                </div>

            </section>

            <!-- ALERT -->
            <?php if ($message): ?>

                <div class="vehicle-alert <?= $messageType === 'error' ? 'error' : 'success' ?>">

                    <i class="fa-solid <?= $messageType === 'error' ? 'fa-circle-exclamation' : 'fa-circle-check' ?>"></i>

                    <?= vehiclePageEscape($message) ?>

                </div>

            <?php endif; ?>

            <!-- STATISTICS -->
            <section class="vehicle-stats">

                <div class="vehicle-stat-card">

                    <div class="vehicle-stat-icon">
                        <i class="fa-solid fa-car"></i>
                    </div>

                    <div class="vehicle-stat-info">

                        <span><?= $isAdmin ? 'Total Vehicles' : 'Available Vehicles' ?></span>

                        <strong>
                            <?= number_format((int)($isAdmin ? $stats['total'] : $stats['available'])) ?>
                        </strong>

                        <small>
                            <?= $isAdmin ? 'Registered fleet' : 'Ready for booking' ?>
                        </small>

                    </div>

                </div>

                <div class="vehicle-stat-card">

                    <div class="vehicle-stat-icon">
                        <i class="fa-solid fa-circle-check"></i>
                    </div>

                    <div class="vehicle-stat-info">

                        <span>Available</span>

                        <strong>
                            <?= number_format((int)($stats['available'] ?? 0)) ?>
                        </strong>

                        <small>Ready for booking</small>

                    </div>

                </div>

                <?php if ($isAdmin): ?>

                    <div class="vehicle-stat-card">

                        <div class="vehicle-stat-icon">
                            <i class="fa-solid fa-key"></i>
                        </div>

                        <div class="vehicle-stat-info">

                            <span>Rented</span>

                            <strong>
                                <?= number_format((int)($stats['rented'] ?? 0)) ?>
                            </strong>

                            <small>Currently rented</small>

                        </div>

                    </div>

                    <div class="vehicle-stat-card">

                        <div class="vehicle-stat-icon">
                            <i class="fa-solid fa-screwdriver-wrench"></i>
                        </div>

                        <div class="vehicle-stat-info">

                            <span>Maintenance</span>

                            <strong>
                                <?= number_format((int)($stats['maintenance'] ?? 0)) ?>
                            </strong>

                            <small>Under maintenance</small>

                        </div>

                    </div>

                <?php else: ?>

                    <div class="vehicle-stat-card">

                        <div class="vehicle-stat-icon">
                            <i class="fa-solid fa-road"></i>
                        </div>

                        <div class="vehicle-stat-info">
                            <span>Rental Service</span>
                            <strong>24/7</strong>
                            <small>Explore your next ride</small>
                        </div>

                    </div>

                    <div class="vehicle-stat-card">

                        <div class="vehicle-stat-icon">
                            <i class="fa-solid fa-calendar-check"></i>
                        </div>

                        <div class="vehicle-stat-info">
                            <span>Easy Booking</span>
                            <strong>Fast</strong>
                            <small>Simple rental request</small>
                        </div>

                    </div>

                <?php endif; ?>

            </section>

            <!-- VEHICLE INVENTORY -->
            <section class="vehicle-inventory" id="vehicleInventory">

                <div class="vehicle-inventory-heading">

                    <div>

                        <h3>
                            <?= $isAdmin ? 'Vehicle Inventory' : 'Available Vehicles' ?>
                        </h3>

                        <p>
                            <?= $isAdmin
                                ? 'Browse and manage all registered vehicles.'
                                : 'Choose from our available rental vehicles.' ?>
                        </p>

                    </div>

                    <span class="vehicle-result-count">
                        <?= count($vehicles) ?> vehicles found
                    </span>

                </div>

                <!-- FILTER -->
                <form method="GET" class="vehicle-filter">

                    <input
                        type="text"
                        name="search"
                        placeholder="Search vehicle, brand or model..."
                        value="<?= vehiclePageEscape($search) ?>"
                    >

                    <select name="category">

                        <option value="">All Categories</option>

                        <?php foreach ($categories as $category): ?>

                            <option
                                value="<?= (int)$category['category_id'] ?>"
                                <?= $categoryFilter == $category['category_id'] ? 'selected' : '' ?>
                            >
                                <?= vehiclePageEscape($category['category_name']) ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                    <?php if ($isAdmin): ?>

                        <select name="status">

                            <option value="">All Status</option>

                            <?php foreach (['Available', 'Rented', 'Maintenance'] as $status): ?>

                                <option
                                    value="<?= vehiclePageEscape($status) ?>"
                                    <?= $statusFilter === $status ? 'selected' : '' ?>
                                >
                                    <?= vehiclePageEscape($status) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>

                    <?php endif; ?>

                    <button type="submit">
                        <i class="fa-solid fa-magnifying-glass"></i>
                        Search
                    </button>

                    <a href="index.php" class="vehicle-reset">
                        <i class="fa-solid fa-rotate-left"></i>
                        Reset
                    </a>

                </form>

                <!-- VEHICLE CARDS -->
                <?php if (!empty($vehicles)): ?>

                    <div class="vehicle-grid">

                        <?php foreach ($vehicles as $vehicle): ?>

                            <?php
                            $uploadedVehicleImage = vehiclePageUploadedImage(
                                $vehicle['image'] ?? ''
                            );
                            ?>

                            <article class="vehicle-card">

                                <div class="vehicle-image">

                                    <?php if ($uploadedVehicleImage): ?>

                                        <img
                                            src="<?= vehiclePageEscape($uploadedVehicleImage) ?>"
                                            alt="<?= vehiclePageEscape($vehicle['vehicle_name']) ?>"
                                            loading="lazy"
                                            onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';"
                                        >

                                        <div class="vehicle-no-image" style="display:none;">
                                            <i class="fa-solid fa-car"></i>
                                        </div>

                                    <?php else: ?>

                                        <div class="vehicle-no-image">
                                            <i class="fa-solid fa-car"></i>
                                        </div>

                                    <?php endif; ?>

                                    <span class="vehicle-status <?= vehiclePageStatusClass($vehicle['status']) ?>">
                                        <?= vehiclePageEscape($vehicle['status']) ?>
                                    </span>

                                </div>

                                <div class="vehicle-details">

                                    <span class="vehicle-category">
                                        <?= vehiclePageEscape($vehicle['category_name']) ?>
                                    </span>

                                    <h3>
                                        <?= vehiclePageEscape($vehicle['vehicle_name']) ?>
                                    </h3>

                                    <p class="vehicle-subtitle">
                                        <?= vehiclePageEscape($vehicle['brand']) ?>
                                        ·
                                        <?= vehiclePageEscape($vehicle['model']) ?>
                                        ·
                                        <?= vehiclePageEscape($vehicle['year']) ?>
                                    </p>

                                    <div class="vehicle-specs">

                                        <span>
                                            <i class="fa-solid fa-gears"></i>
                                            <?= vehiclePageEscape($vehicle['transmission']) ?>
                                        </span>

                                        <span>
                                            <i class="fa-solid fa-gas-pump"></i>
                                            <?= vehiclePageEscape($vehicle['fuel_type']) ?>
                                        </span>

                                        <span>
                                            <i class="fa-solid fa-users"></i>
                                            <?= (int)$vehicle['seating_capacity'] ?> seats
                                        </span>

                                    </div>

                                    <div class="vehicle-bottom">

                                        <div class="vehicle-price">

                                            <strong>
                                                ₱<?= number_format((float)$vehicle['price_per_day'], 2) ?>
                                            </strong>

                                            <small>Rental price / day</small>

                                        </div>

                                        <?php if ($isAdmin): ?>

                                            <span class="vehicle-plate">
                                                <?= vehiclePageEscape($vehicle['plate_number']) ?>
                                            </span>

                                        <?php else: ?>

                                            <span class="vehicle-plate">
                                                <i class="fa-solid fa-circle-check"></i>
                                                Available
                                            </span>

                                        <?php endif; ?>

                                    </div>

                                    <?php if ($isAdmin): ?>

                                        <div class="vehicle-actions">

                                            <a
                                                href="edit.php?id=<?= (int)$vehicle['vehicle_id'] ?>"
                                                class="vehicle-edit-btn"
                                            >
                                                <i class="fa-solid fa-pen"></i>
                                                Edit Vehicle
                                            </a>

                                            <form
                                                method="POST"
                                                action="delete.php"
                                                onsubmit="return confirm('Are you sure you want to delete this vehicle?');"
                                            >

                                                <input
                                                    type="hidden"
                                                    name="csrf_token"
                                                    value="<?= vehiclePageEscape($csrfToken) ?>"
                                                >

                                                <input
                                                    type="hidden"
                                                    name="vehicle_id"
                                                    value="<?= (int)$vehicle['vehicle_id'] ?>"
                                                >

                                                <button
                                                    type="submit"
                                                    class="vehicle-delete-btn"
                                                >
                                                    <i class="fa-solid fa-trash"></i>
                                                    Delete
                                                </button>

                                            </form>

                                        </div>

                                    <?php elseif ($isCustomer && $vehicle['status'] === 'Available'): ?>

                                        <div class="vehicle-actions">

                                            <a
                                                href="../bookings/create.php?vehicle_id=<?= (int)$vehicle['vehicle_id'] ?>"
                                                class="vehicle-book-btn"
                                            >
                                                <i class="fa-solid fa-calendar-check"></i>
                                                Book This Vehicle
                                                <i class="fa-solid fa-arrow-right"></i>
                                            </a>

                                        </div>

                                    <?php endif; ?>

                                </div>

                            </article>

                        <?php endforeach; ?>

                    </div>

                <?php else: ?>

                    <div class="vehicle-empty">

                        <div class="vehicle-empty-icon">
                            <i class="fa-solid fa-car-side"></i>
                        </div>

                        <h3>
                            <?= $isAdmin ? 'No Vehicles Found' : 'No Available Vehicles' ?>
                        </h3>

                        <p>
                            <?= $isAdmin
                                ? 'Try another search or add a new vehicle to your fleet.'
                                : 'There are currently no vehicles matching your search. Please try another category or search.' ?>
                        </p>

                        <?php if ($isAdmin): ?>

                            <a href="add.php" class="vehicle-add-btn">
                                <i class="fa-solid fa-plus"></i>
                                Add Your First Vehicle
                            </a>

                        <?php else: ?>

                            <a href="index.php" class="vehicle-add-btn">
                                <i class="fa-solid fa-rotate-left"></i>
                                View All Vehicles
                            </a>

                        <?php endif; ?>

                    </div>

                <?php endif; ?>

            </section>

            <footer class="vehicle-footer">

                <span>
                    © <?= date('Y') ?> RentaGo Vehicle Rental Management System.
                </span>

                <span>
                    Built for better journeys.
                </span>

            </footer>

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