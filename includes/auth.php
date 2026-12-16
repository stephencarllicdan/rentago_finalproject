
<?php

// Start session if not yet started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check if user is logged in
function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

// Require user login
function requireLogin() {
    if (!isLoggedIn()) {
        header("Location: /rentago/pages/login.php");
        exit();
    }
}

// Check user's role
function hasRole($role) {
    return isset($_SESSION['role']) &&
           $_SESSION['role'] === $role;
}

// Require admin access
function requireAdmin() {
    requireLogin();

    if (!hasRole('admin')) {
        header("Location: /rentago/pages/dashboard.php");
        exit();
    }
}

// Require customer access
function requireCustomer() {
    requireLogin();

    if (!hasRole('customer')) {
        header("Location: /rentago/pages/dashboard.php");
        exit();
    }
}

// Destroy session and logout
function logoutUser() {
    $_SESSION = [];

    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();

        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }

    session_destroy();
}

?>
