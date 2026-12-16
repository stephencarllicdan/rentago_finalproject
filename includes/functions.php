
<?php

// Display safe output to prevent XSS
function clean($value) {
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        'UTF-8'
    );
}

// Validate email address
function validateEmail($email) {
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

// Validate required fields
function requiredField($value) {
    return !empty(trim($value));
}

// Hash password before saving to database
function hashPassword($password) {
    return password_hash($password, PASSWORD_DEFAULT);
}

// Verify user password during login
function verifyPassword($password, $hashedPassword) {
    return password_verify($password, $hashedPassword);
}

// Redirect user to another page
function redirect($url) {
    header("Location: " . $url);
    exit();
}

// Format currency into Philippine Peso
function formatCurrency($amount) {
    return "₱" . number_format((float) $amount, 2);
}

// Calculate rental total amount
function calculateRentalTotal($pricePerDay, $totalDays) {
    return (float) $pricePerDay * (int) $totalDays;
}

?>
