
<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

requireAdmin();

// POST request only
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

// Validate CSRF token
$csrfToken = $_POST['csrf_token'] ?? '';
$sessionToken = $_SESSION['booking_delete_csrf'] ?? '';

if (
    empty($csrfToken) ||
    empty($sessionToken) ||
    !hash_equals($sessionToken, $csrfToken)
) {
    $_SESSION['booking_error'] = 'Invalid request. Please try again.';
    header('Location: index.php');
    exit;
}

// Validate booking ID
$bookingId = filter_input(INPUT_POST, 'booking_id', FILTER_VALIDATE_INT);

if (!$bookingId || $bookingId <= 0) {
    $_SESSION['booking_error'] = 'Invalid booking ID.';
    header('Location: index.php');
    exit;
}

try {
    $pdo->beginTransaction();

    // Lock booking record
    $stmt = $pdo->prepare("
        SELECT booking_id, booking_status
        FROM bookings
        WHERE booking_id = ?
        FOR UPDATE
    ");

    $stmt->execute([$bookingId]);
    $booking = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$booking) {
        throw new Exception('Booking record was not found.');
    }

    // Only Cancelled and Rejected bookings can be deleted
    if (!in_array(
        $booking['booking_status'],
        ['Cancelled', 'Rejected'],
        true
    )) {
        throw new Exception(
            'Only Cancelled or Rejected bookings can be deleted.'
        );
    }

    // Check for existing rental
    $rentalStmt = $pdo->prepare("
        SELECT rental_id
        FROM rentals
        WHERE booking_id = ?
        LIMIT 1
    ");

    $rentalStmt->execute([$bookingId]);

    if ($rentalStmt->fetch()) {
        throw new Exception(
            'Cannot delete this booking because it has an existing rental record.'
        );
    }

    // Check for existing payment
    $paymentStmt = $pdo->prepare("
        SELECT payment_id
        FROM payments
        WHERE booking_id = ?
        LIMIT 1
    ");

    $paymentStmt->execute([$bookingId]);

    if ($paymentStmt->fetch()) {
        throw new Exception(
            'Cannot delete this booking because it has a payment record. Keep the payment history for accounting purposes.'
        );
    }

    // Delete booking
    $deleteStmt = $pdo->prepare("
        DELETE FROM bookings
        WHERE booking_id = ?
    ");

    $deleteStmt->execute([$bookingId]);

    if ($deleteStmt->rowCount() !== 1) {
        throw new Exception('Unable to delete the booking.');
    }

    $pdo->commit();

    $_SESSION['booking_message'] =
        "Booking #{$bookingId} was successfully deleted.";

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log(
        "Booking deletion error [ID: {$bookingId}]: " .
        $e->getMessage()
    );

    $_SESSION['booking_error'] = $e->getMessage();
}

header('Location: index.php');
exit;
