
<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

requireLogin();

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

if (empty($_SESSION['booking_delete_csrf'])) {
    $_SESSION['booking_delete_csrf'] = bin2hex(random_bytes(32));
}

$deleteCsrf = $_SESSION['booking_delete_csrf'];

try {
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
        redirect('login.php');
        exit;
    }

    $_SESSION['full_name'] = $user['full_name'];
    $_SESSION['role'] = $user['role'];

    $isAdmin = strtolower($user['role']) === 'admin';
    $firstName = explode(' ', trim($user['full_name']))[0];

    $totalVehicles = (int)$pdo->query("
        SELECT COUNT(*) FROM vehicles
    ")->fetchColumn();

    $availableVehicles = (int)$pdo->query("
        SELECT COUNT(*) FROM vehicles
        WHERE status = 'Available'
    ")->fetchColumn();

    if ($isAdmin) {

        $totalCustomers = (int)$pdo->query("
            SELECT COUNT(*) FROM users
            WHERE role = 'customer'
        ")->fetchColumn();

        $totalBookings = (int)$pdo->query("
            SELECT COUNT(*) FROM bookings
        ")->fetchColumn();

        $pendingBookings = (int)$pdo->query("
            SELECT COUNT(*) FROM bookings
            WHERE booking_status = 'Pending'
        ")->fetchColumn();

        $stmt = $pdo->query("
            SELECT
                b.booking_id,
                u.full_name,
                v.vehicle_name,
                b.pickup_date,
                b.return_date,
                b.total_amount,
                b.booking_status
            FROM bookings b
            INNER JOIN users u ON b.user_id = u.user_id
            INNER JOIN vehicles v ON b.vehicle_id = v.vehicle_id
            ORDER BY b.created_at DESC
            LIMIT 5
        ");

    } else {

        $stmt = $pdo->prepare("
            SELECT COUNT(*)
            FROM bookings
            WHERE user_id = ?
        ");
        $stmt->execute([$user['user_id']]);
        $totalBookings = (int)$stmt->fetchColumn();

        $stmt = $pdo->prepare("
            SELECT
                b.booking_id,
                v.vehicle_name,
                b.pickup_date,
                b.return_date,
                b.total_amount,
                b.booking_status
            FROM bookings b
            INNER JOIN vehicles v ON b.vehicle_id = v.vehicle_id
            WHERE b.user_id = ?
            ORDER BY b.created_at DESC
            LIMIT 5
        ");
        $stmt->execute([$user['user_id']]);
    }

    $recentBookings = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    error_log(
        date('[Y-m-d H:i:s] ') . $e->getMessage() . PHP_EOL,
        3,
        __DIR__ . '/../logs/error.log'
    );

    die("Unable to load dashboard information. Please try again later.");
}

function dashboardEscape($value)
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function dashboardStatusClass($status)
{
    switch (strtolower(trim((string)$status))) {
        case 'approved':
        case 'confirmed':
            return 'status-approved';

        case 'pending':
            return 'status-pending';

        case 'completed':
            return 'status-completed';

        case 'cancelled':
        case 'rejected':
            return 'status-cancelled';

        case 'active':
        case 'ongoing':
            return 'status-active';

        default:
            return 'status-default';
    }
}

function dashboardDate($date)
{
    if (empty($date)) {
        return '-';
    }

    $timestamp = strtotime($date);

    return $timestamp ? date('M d, Y', $timestamp) : '-';
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Dashboard | RentaGo</title>

    <link rel="stylesheet" href="../assets/style.css">
    <link rel="stylesheet" href="../assets/dashboard.css">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

    <style>
        body,
        body * {
            font-family: 'Manrope', sans-serif;
        }

        .fa,
        .fas,
        .far,
        .fab,
        .fa-solid,
        .fa-regular,
        .fa-brands {
            font-family: "Font Awesome 6 Free" !important;
        }

        .fa-brands {
            font-family: "Font Awesome 6 Brands" !important;
        }

        .booking-actions {
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .delete-booking-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 7px;
            padding: 8px 12px;
            border: 1px solid rgba(239, 83, 80, .35);
            border-radius: 7px;
            background: rgba(239, 83, 80, .10);
            color: #ff7777;
            font-size: 11px;
            font-weight: 800;
            cursor: pointer;
            transition: .2s ease;
        }

        .delete-booking-btn:hover {
            background: #d94343;
            border-color: #d94343;
            color: #fff;
        }

        .delete-unavailable {
            color: #888;
            font-size: 10px;
            font-weight: 600;
        }

        .booking-actions form {
            margin: 0;
        }

        .booking-table-actions {
            min-width: 105px;
        }

        .delete-notice {
            color: #aaa;
            font-size: 11px;
            margin-top: 12px;
        }

        @media(max-width: 900px) {
            .dashboard-table-wrap {
                overflow-x: auto;
            }

            .dashboard-table {
                min-width: 850px;
            }
        }
    </style>
</head>

<body>

<div class="app-layout">

    <?php include __DIR__ . '/../includes/sidebar.php'; ?>

    <div class="sidebar-overlay" id="sidebarOverlay"></div>

    <main class="main-content dashboard-main">

        <!-- TOPBAR -->
        <header class="topbar dashboard-topbar">

            <div class="topbar-left">

                <button class="mobile-menu-btn"
                    id="menuToggle"
                    type="button"
                    aria-label="Open navigation">
                    <i class="fa-solid fa-bars"></i>
                </button>

                <div>
                    <p class="breadcrumb">
                        <i class="fa-solid fa-house"></i>
                        Pages / Dashboard
                    </p>
                    <h1>Dashboard</h1>
                </div>

            </div>

            <div class="topbar-right">

                <div class="system-status">
                    <span class="online-dot"></span>
                    System Online
                </div>

                <div class="topbar-date">
                    <i class="fa-regular fa-calendar"></i>
                    <?= date('F d, Y') ?>
                </div>

                <div class="topbar-user">

                    <div class="small-avatar">
                        <?= dashboardEscape(strtoupper(substr($user['full_name'], 0, 1))) ?>
                    </div>

                    <div>
                        <strong><?= dashboardEscape($user['full_name']) ?></strong>
                        <small><?= dashboardEscape(ucfirst($user['role'])) ?></small>
                    </div>

                </div>

            </div>

        </header>

        <!-- HERO -->
        <section class="dashboard-hero">

            <img
                src="https://images.unsplash.com/photo-1492144534655-ae79c964c9d7?auto=format&fit=crop&w=1800&q=90"
                alt="Premium vehicle"
                class="dashboard-hero-image"
            >

            <div class="dashboard-hero-overlay"></div>

            <div class="dashboard-hero-content">

                <div class="hero-eyebrow">
                    <span></span>
                    RENTA GO EXPERIENCE
                </div>

                <?php if ($isAdmin): ?>

                    <h2>
                        Welcome back,<br>
                        <?= dashboardEscape($firstName) ?>!
                    </h2>

                    <p>
                        Your rental business at a glance.
                        Manage vehicles, monitor bookings,
                        and keep everything running smoothly.
                    </p>

                    <a href="../vehicles/index.php" class="hero-action">
                        Manage Vehicles
                        <i class="fa-solid fa-arrow-right"></i>
                    </a>

                <?php else: ?>

                    <h2>
                        Your next journey<br>
                        starts here.
                    </h2>

                    <p>
                        Find your perfect ride and enjoy
                        a convenient vehicle rental experience.
                    </p>

                    <a href="../vehicles/index.php" class="hero-action">
                        Explore Vehicles
                        <i class="fa-solid fa-arrow-right"></i>
                    </a>

                <?php endif; ?>

            </div>

            <div class="hero-decoration">
                <i class="fa-solid fa-car-side"></i>
            </div>

            <div class="hero-bottom-label">
                PREMIUM VEHICLE RENTAL MANAGEMENT
            </div>

        </section>

        <!-- OVERVIEW -->
        <section class="dashboard-section">

            <div class="section-heading">

                <div>
                    <span class="section-kicker">PERFORMANCE</span>

                    <h2>
                        <?= $isAdmin ? 'Business Overview' : 'Your Rental Overview' ?>
                    </h2>

                    <p>
                        <?= $isAdmin
                            ? 'Monitor your business activities and performance.'
                            : 'Keep track of your vehicle rental activities.' ?>
                    </p>
                </div>

                <span class="overview-badge">
                    <i class="fa-solid fa-circle"></i>
                    LIVE OVERVIEW
                </span>

            </div>

            <?php if ($isAdmin): ?>

                <div class="dashboard-stats">

                    <div class="dashboard-stat-card">
                        <div class="stat-card-top">
                            <div class="dashboard-stat-icon orange-icon">
                                <i class="fa-solid fa-car-side"></i>
                            </div>
                            <span class="stat-card-label">FLEET</span>
                        </div>

                        <div class="stat-card-info">
                            <span>Total Vehicles</span>
                            <h3><?= number_format($totalVehicles) ?></h3>
                            <small>Registered vehicles</small>
                        </div>

                        <div class="stat-card-decoration">
                            <i class="fa-solid fa-car"></i>
                        </div>
                    </div>

                    <div class="dashboard-stat-card">
                        <div class="stat-card-top">
                            <div class="dashboard-stat-icon green-icon">
                                <i class="fa-solid fa-circle-check"></i>
                            </div>
                            <span class="stat-card-label">AVAILABLE</span>
                        </div>

                        <div class="stat-card-info">
                            <span>Available Vehicles</span>
                            <h3><?= number_format($availableVehicles) ?></h3>
                            <small>Ready for rental</small>
                        </div>

                        <div class="stat-card-decoration">
                            <i class="fa-solid fa-key"></i>
                        </div>
                    </div>

                    <div class="dashboard-stat-card">
                        <div class="stat-card-top">
                            <div class="dashboard-stat-icon purple-icon">
                                <i class="fa-solid fa-users"></i>
                            </div>
                            <span class="stat-card-label">CUSTOMERS</span>
                        </div>

                        <div class="stat-card-info">
                            <span>Total Customers</span>
                            <h3><?= number_format($totalCustomers) ?></h3>
                            <small>Registered customers</small>
                        </div>

                        <div class="stat-card-decoration">
                            <i class="fa-solid fa-user-group"></i>
                        </div>
                    </div>

                    <div class="dashboard-stat-card">
                        <div class="stat-card-top">
                            <div class="dashboard-stat-icon red-icon">
                                <i class="fa-solid fa-clock"></i>
                            </div>
                            <span class="stat-card-label">PENDING</span>
                        </div>

                        <div class="stat-card-info">
                            <span>Pending Bookings</span>
                            <h3><?= number_format($pendingBookings) ?></h3>
                            <small>Waiting for approval</small>
                        </div>

                        <div class="stat-card-decoration">
                            <i class="fa-solid fa-calendar-check"></i>
                        </div>
                    </div>

                </div>

            <?php else: ?>

                <div class="dashboard-stats customer-stats">

                    <div class="dashboard-stat-card">
                        <div class="stat-card-top">
                            <div class="dashboard-stat-icon green-icon">
                                <i class="fa-solid fa-car"></i>
                            </div>
                            <span class="stat-card-label">AVAILABLE</span>
                        </div>

                        <div class="stat-card-info">
                            <span>Available Vehicles</span>
                            <h3><?= number_format($availableVehicles) ?></h3>
                            <small>Ready for your next trip</small>
                        </div>
                    </div>

                    <div class="dashboard-stat-card">
                        <div class="stat-card-top">
                            <div class="dashboard-stat-icon orange-icon">
                                <i class="fa-solid fa-calendar-check"></i>
                            </div>
                            <span class="stat-card-label">BOOKINGS</span>
                        </div>

                        <div class="stat-card-info">
                            <span>My Total Bookings</span>
                            <h3><?= number_format($totalBookings) ?></h3>
                            <small>Your booking records</small>
                        </div>
                    </div>

                </div>

            <?php endif; ?>

        </section>

        <!-- RECENT BOOKINGS -->
        <section class="booking-panel">

            <div class="booking-panel-header">

                <div>
                    <span class="section-kicker">RENTAL ACTIVITY</span>

                    <h2>
                        <?= $isAdmin ? 'Recent Bookings' : 'My Recent Bookings' ?>
                    </h2>

                    <p>
                        <?= $isAdmin
                            ? 'The latest booking requests from your customers.'
                            : 'Your latest vehicle rental activities.' ?>
                    </p>
                </div>

                <a href="../bookings/index.php" class="panel-action">
                    View All
                    <i class="fa-solid fa-arrow-right"></i>
                </a>

            </div>

            <div class="dashboard-table-wrap">

                <table class="dashboard-table">

                    <thead>
                        <tr>
                            <th>BOOKING ID</th>

                            <?php if ($isAdmin): ?>
                                <th>CUSTOMER</th>
                            <?php endif; ?>

                            <th>VEHICLE</th>
                            <th>PICKUP DATE</th>
                            <th>RETURN DATE</th>
                            <th>AMOUNT</th>
                            <th>STATUS</th>
                            <th>ACTION</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if (!empty($recentBookings)): ?>

                        <?php foreach ($recentBookings as $booking): ?>

                            <tr>

                                <td>
                                    <span class="booking-number">
                                        #<?= (int)$booking['booking_id'] ?>
                                    </span>
                                </td>

                                <?php if ($isAdmin): ?>
                                    <td>
                                        <div class="customer-cell">
                                            <div class="customer-table-avatar">
                                                <?= dashboardEscape(strtoupper(substr($booking['full_name'], 0, 1))) ?>
                                            </div>
                                            <?= dashboardEscape($booking['full_name']) ?>
                                        </div>
                                    </td>
                                <?php endif; ?>

                                <td>
                                    <div class="vehicle-cell">
                                        <i class="fa-solid fa-car-side"></i>
                                        <?= dashboardEscape($booking['vehicle_name']) ?>
                                    </div>
                                </td>

                                <td><?= dashboardDate($booking['pickup_date']) ?></td>
                                <td><?= dashboardDate($booking['return_date']) ?></td>

                                <td class="booking-amount">
                                    <?= formatCurrency($booking['total_amount']) ?>
                                </td>

                                <td>
                                    <span class="booking-status <?= dashboardStatusClass($booking['booking_status']) ?>">
                                        <?= dashboardEscape($booking['booking_status']) ?>
                                    </span>
                                </td>

                                <td class="booking-table-actions">

                                    <?php
                                    $status = strtolower(trim($booking['booking_status']));
                                    $canDelete = in_array($status, ['cancelled', 'rejected'], true);
                                    ?>

                                    <?php if ($canDelete): ?>

                                        <form
                                            action="../bookings/delete.php"
                                            method="POST"
                                            onsubmit="return confirm('Permanently delete booking #<?= (int)$booking['booking_id'] ?>? This action cannot be undone.');"
                                        >
                                            <input type="hidden" name="booking_id"
                                                value="<?= (int)$booking['booking_id'] ?>">

                                            <input type="hidden" name="csrf_token"
                                                value="<?= dashboardEscape($deleteCsrf) ?>">

                                            <button type="submit" class="delete-booking-btn">
                                                <i class="fa-solid fa-trash"></i>
                                                Delete
                                            </button>
                                        </form>

                                    <?php else: ?>

                                        <span class="delete-unavailable">
                                            <?= in_array($status, ['pending', 'approved', 'confirmed', 'active', 'ongoing', 'completed'], true)
                                                ? 'Not deletable'
                                                : 'Unavailable' ?>
                                        </span>

                                    <?php endif; ?>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="<?= $isAdmin ? 8 : 7 ?>">
                                <div class="dashboard-empty">
                                    <div>
                                        <i class="fa-solid fa-car"></i>
                                    </div>

                                    <strong>No bookings yet</strong>

                                    <p>
                                        <?= $isAdmin
                                            ? 'Customer booking requests will appear here.'
                                            : 'Your booking records will appear here once you book a vehicle.' ?>
                                    </p>
                                </div>
                            </td>
                        </tr>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

            <p class="delete-notice">
                <i class="fa-solid fa-circle-info"></i>
                Only cancelled or rejected bookings can be permanently deleted.
                Bookings connected to rentals or payments cannot be deleted.
            </p>

        </section>

        <!-- FEATURED VEHICLE -->
        <section class="featured-section">

            <div class="featured-header">
                <div>
                    <span class="section-kicker">RENTA GO COLLECTION</span>

                    <h2>Every Journey Deserves a Better Ride.</h2>

                    <p>
                        Discover comfort, convenience, and freedom on every trip.
                    </p>
                </div>
            </div>

            <div class="featured-vehicle-card">

                <div class="featured-image">
                    <img
                        src="https://images.unsplash.com/photo-1503376780353-7e6692767b70?auto=format&fit=crop&w=1400&q=90"
                        alt="Premium vehicle"
                        loading="lazy"
                    >

                    <span class="featured-image-label">
                        <i class="fa-solid fa-star"></i>
                        PREMIUM DRIVING EXPERIENCE
                    </span>
                </div>

                <div class="featured-content">

                    <div class="featured-content-tag">DRIVE YOUR WAY</div>

                    <h3>
                        Find the Perfect Vehicle for Your Next Adventure.
                    </h3>

                    <p>
                        Whether it's a daily ride, business trip,
                        or weekend getaway, choose a vehicle that
                        matches your journey.
                    </p>

                    <a href="../vehicles/index.php" class="featured-button">
                        Browse Vehicles
                        <i class="fa-solid fa-arrow-right"></i>
                    </a>

                </div>

            </div>

        </section>

        <footer class="dashboard-footer">
            <span>
                © <?= date('Y') ?> RentaGo Vehicle Rental Management System.
            </span>
            <span>Built for better journeys.</span>
        </footer>

    </main>

</div>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const menuToggle = document.getElementById('menuToggle');
    const sidebar = document.querySelector('.sidebar');
    const overlay = document.getElementById('sidebarOverlay');

    function closeSidebar() {
        sidebar?.classList.remove('show');
        overlay?.classList.remove('show');
    }

    menuToggle?.addEventListener('click', function () {
        sidebar?.classList.toggle('show');
        overlay?.classList.toggle('show');
    });

    overlay?.addEventListener('click', closeSidebar);

    window.addEventListener('resize', function () {
        if (window.innerWidth > 768) {
            closeSidebar();
        }
    });

});
</script>

</body>
</html>
