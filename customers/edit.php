
<?php
require_once '../config/database.php';
require_once '../includes/functions.php';
require_once '../includes/auth.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

requireAdmin();

/* CSRF TOKEN */
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/* GET CUSTOMER ID */
$user_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$user_id) {
    $_SESSION['error'] = "Invalid customer selected.";
    redirect('index.php');
}

/* FETCH CUSTOMER */
$stmt = $pdo->prepare("
    SELECT user_id, full_name, email, phone, address
    FROM users
    WHERE user_id = ? AND role = 'customer'
");
$stmt->execute([$user_id]);

$customer = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$customer) {
    $_SESSION['error'] = "Customer not found.";
    redirect('index.php');
}

$errors = [];

/* HANDLE FORM SUBMISSION */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (
        empty($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        $errors[] = "Invalid request. Please try again.";
    } else {

        $full_name = trim($_POST['full_name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $address = trim($_POST['address'] ?? '');

        /* VALIDATION */

        if (!requiredField($full_name)) {
            $errors[] = "Customer name is required.";
        }

        if (!validateEmail($email)) {
            $errors[] = "Please enter a valid email address.";
        }

        if (strlen($full_name) > 150) {
            $errors[] = "Customer name is too long.";
        }

        if (strlen($email) > 150) {
            $errors[] = "Email address is too long.";
        }

        if (strlen($phone) > 30) {
            $errors[] = "Phone number is too long.";
        }

        if (strlen($address) > 255) {
            $errors[] = "Address is too long.";
        }

        /* CHECK DUPLICATE EMAIL */

        if (empty($errors)) {

            $check = $pdo->prepare("
                SELECT user_id
                FROM users
                WHERE email = ?
                AND user_id != ?
            ");

            $check->execute([$email, $user_id]);

            if ($check->fetch()) {
                $errors[] = "This email address is already registered.";
            }
        }

        /* UPDATE CUSTOMER */

        if (empty($errors)) {

            try {

                $update = $pdo->prepare("
                    UPDATE users
                    SET
                        full_name = ?,
                        email = ?,
                        phone = ?,
                        address = ?
                    WHERE user_id = ?
                    AND role = 'customer'
                ");

                $update->execute([
                    $full_name,
                    $email,
                    $phone,
                    $address,
                    $user_id
                ]);

                $_SESSION['success'] =
                    "Customer information updated successfully.";

                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                redirect('index.php');

            } catch (PDOException $e) {

                error_log(
                    date('[Y-m-d H:i:s] ') .
                    $e->getMessage() .
                    PHP_EOL,
                    3,
                    __DIR__ . '/../logs/error.log'
                );

                $errors[] = "Unable to update customer information. Please try again.";
            }
        }

        /* RETAIN FORM VALUES */

        $customer['full_name'] = $full_name;
        $customer['email'] = $email;
        $customer['phone'] = $phone;
        $customer['address'] = $address;
    }
}

/* INITIAL */
$initial = !empty($customer['full_name'])
    ? strtoupper(substr(trim($customer['full_name']), 0, 1))
    : '?';
?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Edit Customer | RentaGo</title>

<link rel="stylesheet" href="../assets/style.css">

<link rel="stylesheet"
href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

<style>

:root {
    --cust-gold: #d5ad65;
    --cust-gold-light: #f0d6a4;
    --cust-bg: #000000;
    --cust-card: #090909;
    --cust-border: #303030;
    --cust-muted: #999999;
}

/* PAGE LAYOUT */

.main-content {
    min-width: 0;
}

.customers-page {
    width: 100%;
    max-width: 1600px;
    margin: 0 auto;
    padding: 28px 32px 40px;
    color: #f5f5f5;
    box-sizing: border-box;
}

/* TOPBAR - SAME AS CUSTOMERS INDEX */

.cust-topbar {
    min-height: 66px;
    width: 100%;
    display: flex;
    align-items: center;
    gap: 14px;
    padding: 10px 28px;
    background: #080808;
    border-bottom: 1px solid #292929;
    box-sizing: border-box;
}

.cust-menu-btn {
    width: 42px;
    height: 42px;
    flex: 0 0 42px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border: 1px solid #303030;
    border-radius: 10px;
    background: #111111;
    color: #d5ad65;
    font-size: 17px;
    cursor: pointer;
    transition: .2s ease;
}

.cust-menu-btn:hover {
    background: #1b1b1b;
    border-color: #d5ad65;
}

.cust-topbar-info {
    min-width: 0;
    display: flex;
    flex-direction: column;
    gap: 3px;
}

.cust-topbar-breadcrumb {
    color: #888888;
    font-size: 10px;
    line-height: 1.3;
}

.cust-topbar-breadcrumb span {
    color: var(--cust-gold);
}

.cust-topbar-title {
    margin: 0;
    color: #ffffff;
    font-size: 21px;
    line-height: 1.2;
    font-weight: 800;
}

/* HERO - SAME AS CUSTOMERS INDEX */

.cust-hero {
    min-height: 245px;
    border-radius: 15px;
    overflow: hidden;
    position: relative;
    display: flex;
    align-items: center;
    padding: 35px 40px;
    margin-bottom: 25px;
    box-sizing: border-box;
    border: 1px solid rgba(213,173,101,.2);

    background-image:
        linear-gradient(
            90deg,
            rgba(0,0,0,.97) 0%,
            rgba(0,0,0,.84) 42%,
            rgba(0,0,0,.15) 100%
        ),
        url('https://images.unsplash.com/photo-1552519507-da3b142c6e3d?auto=format&fit=crop&w=1800&q=90');

    background-position: center 55%;
    background-size: cover;
    background-repeat: no-repeat;
}

.cust-hero-content {
    max-width: 490px;
    position: relative;
    z-index: 1;
}

.cust-hero-label {
    color: var(--cust-gold-light);
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 3px;
    text-transform: uppercase;
    margin-bottom: 13px;
}

.cust-hero h1 {
    color: #ffffff;
    font-size: 36px;
    line-height: 1.2;
    margin: 0 0 12px;
}

.cust-hero p {
    color: #c4c4c4;
    font-size: 13px;
    line-height: 1.8;
    margin: 0;
}

.cust-hero-accent {
    width: 55px;
    height: 3px;
    background: var(--cust-gold);
    margin-top: 20px;
    border-radius: 5px;
}

/* ALERTS */

.cust-alert {
    padding: 13px 16px;
    margin-bottom: 20px;
    border-radius: 8px;
    font-size: 13px;
}

.cust-alert.error {
    background: rgba(220,38,38,.1);
    color: #ffaaaa;
    border: 1px solid rgba(220,38,38,.2);
}

/* FORM CARD */

.cust-form-card {
    background: var(--cust-card);
    border: 1px solid var(--cust-border);
    border-radius: 12px;
    overflow: hidden;
}

.cust-form-heading {
    min-height: 65px;
    padding: 0 22px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    border-bottom: 1px solid var(--cust-border);
    box-sizing: border-box;
}

.cust-form-heading h3 {
    color: #ffffff;
    font-size: 14px;
    margin: 0;
}

.cust-form-heading h3 i {
    color: var(--cust-gold);
    margin-right: 8px;
}

.cust-form-label {
    color: var(--cust-gold-light);
    font-size: 11px;
}

/* CUSTOMER IDENTITY */

.cust-profile-preview {
    display: flex;
    align-items: center;
    gap: 14px;
    padding: 24px;
    border-bottom: 1px solid rgba(255,255,255,.055);
}

.cust-avatar {
    width: 48px;
    height: 48px;
    flex-shrink: 0;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    background: rgba(213,173,101,.13);
    color: var(--cust-gold-light);
    font-weight: 700;
    font-size: 17px;
    border: 1px solid rgba(213,173,101,.2);
}

.cust-profile-info strong {
    display: block;
    color: #ffffff;
    font-size: 14px;
    margin-bottom: 5px;
}

.cust-profile-info span {
    display: block;
    color: #999999;
    font-size: 11px;
}

/* FORM BODY */

.cust-form-body {
    padding: 25px;
}

.cust-form-description {
    color: #999999;
    font-size: 12px;
    line-height: 1.7;
    margin-bottom: 23px;
}

.cust-form-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0 20px;
}

.cust-form-group {
    margin-bottom: 21px;
    min-width: 0;
}

.cust-form-group.full {
    grid-column: 1 / -1;
}

.cust-form-group label {
    display: block;
    color: #dddddd;
    font-size: 12px;
    font-weight: 700;
    margin-bottom: 9px;
}

.cust-form-group label .required {
    color: var(--cust-gold);
}

.cust-form-group input,
.cust-form-group textarea {
    width: 100%;
    padding: 13px 14px;
    background: #101010;
    border: 1px solid #383838;
    border-radius: 7px;
    color: #ffffff;
    outline: none;
    font-family: inherit;
    font-size: 12px;
    box-sizing: border-box;
    transition: .2s ease;
}

.cust-form-group input {
    height: 44px;
}

.cust-form-group textarea {
    min-height: 110px;
    resize: vertical;
    line-height: 1.6;
}

.cust-form-group input::placeholder,
.cust-form-group textarea::placeholder {
    color: #777777;
}

.cust-form-group input:focus,
.cust-form-group textarea:focus {
    border-color: var(--cust-gold);
    box-shadow: 0 0 0 2px rgba(213,173,101,.09);
}

/* FORM FOOTER */

.cust-form-footer {
    padding: 18px 25px;
    border-top: 1px solid var(--cust-border);
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
}

.cust-footer-note {
    color: #777777;
    font-size: 11px;
}

.cust-footer-note i {
    color: var(--cust-gold);
    margin-right: 5px;
}

.cust-form-actions {
    display: flex;
    align-items: center;
    gap: 9px;
}

.cust-btn {
    min-height: 40px;
    padding: 0 17px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    border-radius: 7px;
    font-size: 11px;
    font-weight: 700;
    text-decoration: none;
    cursor: pointer;
    transition: .2s ease;
    box-sizing: border-box;
}

.cust-btn-save {
    background: var(--cust-gold);
    color: #151515;
    border: 1px solid var(--cust-gold);
}

.cust-btn-save:hover {
    background: var(--cust-gold-light);
}

.cust-btn-cancel {
    background: transparent;
    color: #cccccc;
    border: 1px solid #444444;
}

.cust-btn-cancel:hover {
    background: #1b1b1b;
    border-color: #777777;
}

/* BOTTOM NOTE */

.cust-table-footer {
    padding: 13px 20px;
    border-top: 1px solid var(--cust-border);
    color: #777777;
    font-size: 11px;
}

/* RESPONSIVE */

@media (max-width: 900px) {
    .customers-page {
        padding: 22px 20px 30px;
    }
}

@media (max-width: 600px) {

    .cust-topbar {
        min-height: 62px;
        padding: 9px 13px;
    }

    .cust-menu-btn {
        width: 40px;
        height: 40px;
        flex-basis: 40px;
    }

    .cust-topbar-title {
        font-size: 21px;
    }

    .customers-page {
        padding: 18px 14px 30px;
    }

    .cust-hero {
        min-height: 220px;
        padding: 24px;
        margin-bottom: 19px;
        background-position: 60% center;
    }

    .cust-hero h1 {
        font-size: 27px;
    }

    .cust-hero p {
        font-size: 12px;
    }

    .cust-form-heading {
        padding: 0 15px;
    }

    .cust-form-body {
        padding: 19px 15px;
    }

    .cust-form-grid {
        grid-template-columns: 1fr;
        gap: 0;
    }

    .cust-form-group.full {
        grid-column: auto;
    }

    .cust-form-footer {
        padding: 17px 15px;
        align-items: stretch;
        flex-direction: column;
    }

    .cust-form-actions {
        display: grid;
        grid-template-columns: 1fr 1fr;
    }

    .cust-btn {
        width: 100%;
    }
}

</style>

</head>

<body>

<div class="app-layout">

    <!-- EXISTING SHARED SIDEBAR -->
    <?php include '../includes/sidebar.php'; ?>

    <div class="sidebar-overlay" id="sidebarOverlay"></div>

    <main class="main-content">

        <!-- SAME TOPBAR DESIGN -->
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
                    Pages / Management / Customers / <span>Edit Customer</span>
                </div>

                <h2 class="cust-topbar-title">Edit Customer</h2>

            </div>

        </header>

        <div class="customers-page">

            <!-- SAME HERO DESIGN -->
            <section class="cust-hero">

                <div class="cust-hero-content">

                    <div class="cust-hero-label">
                        RentaGo Administration
                    </div>

                    <h1>Edit Customer</h1>

                    <p>
                        Update customer account information and maintain
                        accurate customer records in your rental system.
                    </p>

                    <div class="cust-hero-accent"></div>

                </div>

            </section>

            <!-- ERROR MESSAGES -->
            <?php if (!empty($errors)): ?>

                <div class="cust-alert error">

                    <strong>
                        <i class="fa-solid fa-circle-exclamation"></i>
                        Please check the following:
                    </strong>

                    <?php foreach ($errors as $error): ?>
                        <p style="margin-top:7px;">
                            <?= clean($error) ?>
                        </p>
                    <?php endforeach; ?>

                </div>

            <?php endif; ?>

            <!-- EDIT CUSTOMER FORM -->
            <section class="cust-form-card">

                <div class="cust-form-heading">

                    <h3>
                        <i class="fa-solid fa-user-pen"></i>
                        Customer Information
                    </h3>

                    <span class="cust-form-label">
                        CUSTOMER #<?= (int) $customer['user_id'] ?>
                    </span>

                </div>

                <!-- CUSTOMER PROFILE -->
                <div class="cust-profile-preview">

                    <div class="cust-avatar">
                        <?= clean($initial) ?>
                    </div>

                    <div class="cust-profile-info">

                        <strong>
                            <?= clean($customer['full_name']) ?>
                        </strong>

                        <span>
                            Registered Customer
                        </span>

                    </div>

                </div>

                <!-- FORM -->
                <form method="POST">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= clean($_SESSION['csrf_token']) ?>"
                    >

                    <div class="cust-form-body">

                        <p class="cust-form-description">
                            Edit the customer's details below.
                            Fields marked with an asterisk (*) are required.
                        </p>

                        <div class="cust-form-grid">

                            <!-- FULL NAME -->
                            <div class="cust-form-group">

                                <label for="full_name">
                                    Full Name <span class="required">*</span>
                                </label>

                                <input
                                    type="text"
                                    id="full_name"
                                    name="full_name"
                                    maxlength="150"
                                    placeholder="Enter customer's full name"
                                    value="<?= clean($customer['full_name']) ?>"
                                    required
                                >

                            </div>

                            <!-- EMAIL -->
                            <div class="cust-form-group">

                                <label for="email">
                                    Email Address <span class="required">*</span>
                                </label>

                                <input
                                    type="email"
                                    id="email"
                                    name="email"
                                    maxlength="150"
                                    placeholder="Enter email address"
                                    value="<?= clean($customer['email']) ?>"
                                    required
                                >

                            </div>

                            <!-- PHONE -->
                            <div class="cust-form-group">

                                <label for="phone">
                                    Phone Number
                                </label>

                                <input
                                    type="text"
                                    id="phone"
                                    name="phone"
                                    maxlength="30"
                                    placeholder="Enter phone number"
                                    value="<?= clean($customer['phone'] ?? '') ?>"
                                >

                            </div>

                            <!-- ADDRESS -->
                            <div class="cust-form-group full">

                                <label for="address">
                                    Complete Address
                                </label>

                                <textarea
                                    id="address"
                                    name="address"
                                    maxlength="255"
                                    placeholder="Enter customer's complete address"
                                ><?= clean($customer['address'] ?? '') ?></textarea>

                            </div>

                        </div>

                    </div>

                    <!-- FORM FOOTER -->
                    <div class="cust-form-footer">

                        <div class="cust-footer-note">
                            <i class="fa-solid fa-shield-halved"></i>
                            Customer information is securely managed.
                        </div>

                        <div class="cust-form-actions">

                            <a
                                href="index.php"
                                class="cust-btn cust-btn-cancel"
                            >
                                <i class="fa-solid fa-arrow-left"></i>
                                Cancel
                            </a>

                            <button
                                type="submit"
                                class="cust-btn cust-btn-save"
                            >
                                <i class="fa-solid fa-floppy-disk"></i>
                                Save Changes
                            </button>

                        </div>

                    </div>

                </form>

                <div class="cust-table-footer">
                    <i class="fa-solid fa-shield-halved"></i>
                    RentaGo Customer Management
                </div>

            </section>

        </div>

    </main>

</div>

<!-- SAME SIDEBAR TOGGLE -->
<script>

const menuToggle = document.getElementById('menuToggle');
const sidebar = document.getElementById('sidebar');
const sidebarOverlay = document.getElementById('sidebarOverlay');

if (menuToggle && sidebar && sidebarOverlay) {

    menuToggle.addEventListener('click', function () {

        const isOpen = sidebar.classList.toggle('show');

        sidebarOverlay.classList.toggle('show');

        menuToggle.setAttribute(
            'aria-expanded',
            isOpen ? 'true' : 'false'
        );

    });

    sidebarOverlay.addEventListener('click', function () {

        sidebar.classList.remove('show');

        sidebarOverlay.classList.remove('show');

        menuToggle.setAttribute('aria-expanded', 'false');

    });

}

</script>

</body>
</html>
