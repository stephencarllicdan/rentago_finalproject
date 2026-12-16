
<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/* =====================================
   USER INFORMATION
===================================== */

if (!isset($user) || !is_array($user)) {
    $user = [
        'full_name' => $_SESSION['full_name'] ?? 'User',
        'role' => $_SESSION['role'] ?? 'customer'
    ];
}

$userName = $user['full_name'] ?? 'User';
$userRole = $user['role'] ?? 'customer';

$isAdmin = strtolower(trim($userRole)) === 'admin';

$userInitial = strtoupper(substr(trim($userName), 0, 1));

/* =====================================
   CURRENT PAGE
===================================== */

$currentPage = basename($_SERVER['PHP_SELF']);
$currentFolder = basename(dirname($_SERVER['PHP_SELF']));

function sidebarActive($section, $currentPage, $currentFolder)
{
    if ($section === 'dashboard') {
        return $currentPage === 'dashboard.php' ? 'active' : '';
    }

    return $currentFolder === $section ? 'active' : '';
}

function sidebarEscape($value)
{
    return htmlspecialchars(
        (string) ($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

?>

<style>

/* =========================================
   RENTAGO SIDEBAR
   PREMIUM BLACK & GOLD
========================================= */

.sidebar {
    position: fixed !important;
    top: 0;
    left: 0;
    width: 250px;
    height: 100vh;
    z-index: 1000;

    display: flex;
    flex-direction: column;

    padding: 25px 17px 18px;

    overflow-y: auto;
    overflow-x: hidden;

    background: #151515 !important;
    border-right: 1px solid #303030 !important;
    color: #f5f5f5 !important;

    scrollbar-width: thin;
    scrollbar-color: #484038 #151515;
}

.sidebar::-webkit-scrollbar {
    width: 4px;
}

.sidebar::-webkit-scrollbar-thumb {
    background: #484038;
    border-radius: 10px;
}

/* BRAND */

.sidebar .brand {
    display: flex !important;
    align-items: center;
    gap: 12px;

    padding: 3px 8px 25px;
    margin-bottom: 22px;

    text-decoration: none !important;
    border-bottom: 1px solid #303030;
}

.sidebar .brand-icon {
    width: 43px;
    height: 43px;

    display: grid;
    place-items: center;

    flex-shrink: 0;

    background: linear-gradient(145deg, #edc879, #bd8d3d);
    color: #17130b !important;

    font-family: 'Manrope', sans-serif;
    font-size: 23px;
    font-weight: 900;

    border-radius: 12px;
    box-shadow: 0 5px 17px rgba(217,173,88,.16);
}

.sidebar .brand h2 {
    margin: 0;

    color: #fff !important;

    font-family: 'Manrope', sans-serif;
    font-size: 21px;
    font-weight: 900;
    letter-spacing: -.8px;
}

.sidebar .brand h2 span {
    color: #d9ad58 !important;
}

.sidebar .brand small {
    display: block;
    margin-top: 4px;

    color: #858585 !important;

    font-size: 8px;
    letter-spacing: 2px;
    font-weight: 700;
}

/* PROFILE */

.sidebar .profile-box {
    display: flex !important;
    align-items: center;
    gap: 11px;

    padding: 14px 12px;
    margin-bottom: 25px;

    background: #202020 !important;
    border: 1px solid #343434 !important;
    border-radius: 12px;
}

.sidebar .profile-avatar {
    width: 39px;
    height: 39px;

    flex-shrink: 0;

    display: grid;
    place-items: center;

    border-radius: 50%;

    background: linear-gradient(145deg, #edc879, #bd8d3d);
    color: #17130b !important;

    font-size: 15px;
    font-weight: 900;
}

.sidebar .profile-info {
    min-width: 0;
    flex: 1;
}

.sidebar .profile-info strong {
    display: block;

    color: #f5f5f5 !important;

    font-size: 11px;
    font-weight: 700;

    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.sidebar .profile-info small {
    display: block;

    color: #d9ad58 !important;

    font-size: 9px;
    margin-top: 5px;
    text-transform: capitalize;
}

/* MENU HEADING */

.sidebar .menu-heading {
    color: #777 !important;

    font-size: 9px;
    font-weight: 800;
    letter-spacing: 1.8px;

    margin: 0 0 11px;
    padding: 0 10px;
}

/* NAVIGATION */

.sidebar .sidebar-nav {
    display: flex;
    flex-direction: column;
    gap: 5px;

    flex: 1;
}

.sidebar .nav-link {
    position: relative;

    display: flex !important;
    align-items: center;
    gap: 13px;

    min-height: 44px;
    padding: 11px 13px;

    border-radius: 9px;
    border-left: 3px solid transparent;

    color: #aaa !important;
    background: transparent !important;

    text-decoration: none !important;

    font-size: 11px;
    font-weight: 600;

    transition: all .22s ease;
}

.sidebar .nav-link:hover {
    color: #edc879 !important;
    background: rgba(217,173,88,.08) !important;
    transform: translateX(3px);
}

.sidebar .nav-link.active {
    color: #edc879 !important;
    background: rgba(217,173,88,.13) !important;

    border-left-color: #d9ad58 !important;

    font-weight: 800;
}

.sidebar .nav-icon {
    width: 21px;
    height: 21px;

    display: inline-grid;
    place-items: center;

    flex-shrink: 0;

    color: #999 !important;
    font-size: 15px;
    text-align: center;
}

.sidebar .nav-link:hover .nav-icon,
.sidebar .nav-link.active .nav-icon {
    color: #d9ad58 !important;
}

/* BOTTOM SECTION */

.sidebar .sidebar-bottom {
    margin-top: auto;
    padding-top: 18px;

    border-top: 1px solid #303030 !important;
}

.sidebar .support-box {
    padding: 13px;
    margin-bottom: 14px;

    background: #202020 !important;
    border: 1px solid #343434 !important;
    border-radius: 10px;
}

.sidebar .support-box span {
    display: block;

    color: #e6c47c !important;

    font-size: 10px;
    font-weight: 800;

    margin-bottom: 6px;
}

.sidebar .support-box small {
    display: block;

    color: #888 !important;

    font-size: 9px;
    line-height: 1.6;
}

/* LOGOUT */

.sidebar .sidebar-bottom form {
    margin: 0;
}

.sidebar .logout-btn {
    width: 100%;
    min-height: 43px;

    display: flex !important;
    align-items: center;
    justify-content: center;
    gap: 10px;

    border: 1px solid rgba(217,173,88,.3) !important;
    border-radius: 9px;

    background: rgba(217,173,88,.09) !important;
    color: #edc879 !important;

    font-family: inherit;
    font-size: 11px;
    font-weight: 800;

    cursor: pointer;

    transition: .22s;
}

.sidebar .logout-btn span {
    color: #d9ad58 !important;
    font-size: 16px;
}

.sidebar .logout-btn:hover {
    background: #d9ad58 !important;
    color: #17130b !important;
}

.sidebar .logout-btn:hover span {
    color: #17130b !important;
}

/* VERSION */

.sidebar .sidebar-version {
    color: #666 !important;

    font-size: 8px;
    font-weight: 700;
    letter-spacing: 1.5px;

    text-align: center;
    margin: 17px 0 0;
}

/* MOBILE */

@media(max-width: 768px) {

    .sidebar {
        transform: translateX(-100%);
        transition: transform .3s ease;

        box-shadow: 10px 0 35px rgba(0,0,0,.35);
    }

    .sidebar.show {
        transform: translateX(0) !important;
    }

}

</style>

<!-- =====================================
     SIDEBAR STRUCTURE
===================================== -->

<aside class="sidebar" id="sidebar">

    <!-- BRAND -->

    <a href="/rentago/pages/dashboard.php" class="brand">

        <div class="brand-icon">R</div>

        <div>
            <h2>RentaGo<span>.</span></h2>
            <small>VEHICLE RENTAL</small>
        </div>

    </a>

    <!-- USER PROFILE -->

    <div class="profile-box">

        <div class="profile-avatar">
            <?= sidebarEscape($userInitial) ?>
        </div>

        <div class="profile-info">

            <strong>
                <?= sidebarEscape($userName) ?>
            </strong>

            <small>
                <?= sidebarEscape(ucfirst($userRole)) ?> Account
            </small>

        </div>

    </div>

    <!-- MAIN MENU -->

    <p class="menu-heading">MAIN MENU</p>

    <nav class="sidebar-nav">

        <!-- DASHBOARD -->

        <a
            href="/rentago/pages/dashboard.php"
            class="nav-link <?= sidebarActive('dashboard', $currentPage, $currentFolder) ?>"
            <?= $currentPage === 'dashboard.php' ? 'aria-current="page"' : '' ?>
        >

            <span class="nav-icon">
                <i class="fa-solid fa-house"></i>
            </span>

            Dashboard

        </a>

        <?php if ($isAdmin): ?>

            <!-- ADMIN MENU -->

            <p class="menu-heading" style="margin-top:22px;">
                MANAGEMENT
            </p>

            <a
                href="/rentago/vehicles/index.php"
                class="nav-link <?= sidebarActive('vehicles', $currentPage, $currentFolder) ?>"
            >
                <span class="nav-icon">
                    <i class="fa-solid fa-car"></i>
                </span>
                Vehicles
            </a>

            <a
                href="/rentago/categories/index.php"
                class="nav-link <?= sidebarActive('categories', $currentPage, $currentFolder) ?>"
            >
                <span class="nav-icon">
                    <i class="fa-solid fa-layer-group"></i>
                </span>
                Categories
            </a>

            <a
                href="/rentago/customers/index.php"
                class="nav-link <?= sidebarActive('customers', $currentPage, $currentFolder) ?>"
            >
                <span class="nav-icon">
                    <i class="fa-solid fa-users"></i>
                </span>
                Customers
            </a>

            <a
                href="/rentago/bookings/index.php"
                class="nav-link <?= sidebarActive('bookings', $currentPage, $currentFolder) ?>"
            >
                <span class="nav-icon">
                    <i class="fa-solid fa-calendar-check"></i>
                </span>
                Bookings
            </a>

            <a
                href="/rentago/rentals/index.php"
                class="nav-link <?= sidebarActive('rentals', $currentPage, $currentFolder) ?>"
            >
                <span class="nav-icon">
                    <i class="fa-solid fa-key"></i>
                </span>
                Rentals
            </a>

            <a
                href="/rentago/payments/index.php"
                class="nav-link <?= sidebarActive('payments', $currentPage, $currentFolder) ?>"
            >
                <span class="nav-icon">
                    <i class="fa-solid fa-wallet"></i>
                </span>
                Payments
            </a>

            <a
                href="/rentago/reports/index.php"
                class="nav-link <?= sidebarActive('reports', $currentPage, $currentFolder) ?>"
            >
                <span class="nav-icon">
                    <i class="fa-solid fa-chart-column"></i>
                </span>
                Reports
            </a>

        <?php else: ?>

            <!-- CUSTOMER MENU -->

            <p class="menu-heading" style="margin-top:22px;">
                MY ACCOUNT
            </p>

            <a
                href="/rentago/vehicles/index.php"
                class="nav-link <?= sidebarActive('vehicles', $currentPage, $currentFolder) ?>"
            >
                <span class="nav-icon">
                    <i class="fa-solid fa-car"></i>
                </span>
                Browse Vehicles
            </a>

            <a
                href="/rentago/bookings/index.php"
                class="nav-link <?= sidebarActive('bookings', $currentPage, $currentFolder) ?>"
            >
                <span class="nav-icon">
                    <i class="fa-solid fa-calendar-check"></i>
                </span>
                My Bookings
            </a>

        <?php endif; ?>

    </nav>

    <!-- BOTTOM SECTION -->

    <div class="sidebar-bottom">

        <div class="support-box">

            <span>
                <i class="fa-solid fa-headset"></i>
                Need assistance?
            </span>

            <small>
                Contact your RentaGo administrator.
            </small>

        </div>

        <!-- LOGOUT -->

        <form action="/rentago/pages/logout.php" method="POST">

            <button type="submit" class="logout-btn">

                <span>
                    <i class="fa-solid fa-right-from-bracket"></i>
                </span>

                Sign Out

            </button>

        </form>

        <p class="sidebar-version">
            RENTAGO © <?= date('Y') ?>
        </p>

    </div>

</aside>
