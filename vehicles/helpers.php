
<?php

// Generate CSRF Token
function vehicleCsrfToken() {
    if (empty($_SESSION['vehicle_csrf'])) {
        $_SESSION['vehicle_csrf'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['vehicle_csrf'];
}


// Verify CSRF Token
function verifyVehicleCsrf() {
    $token = $_POST['csrf_token'] ?? '';

    if (
        empty($_SESSION['vehicle_csrf']) ||
        !is_string($token) ||
        !hash_equals($_SESSION['vehicle_csrf'], $token)
    ) {
        die("Invalid request. Please refresh the page and try again.");
    }
}


// Vehicle Presets
function vehiclePresets() {
    return [
        [
            'name' => 'Toyota Vios',
            'brand' => 'Toyota',
            'model' => 'Vios',
            'category' => 'Sedan',
            'transmission' => 'Automatic',
            'fuel' => 'Gasoline',
            'seats' => 5,
            'image' => 'https://images.unsplash.com/photo-1492144534655-ae79c964c9d7?w=900&auto=format&fit=crop&q=85',
            'description' => 'Comfortable and fuel-efficient sedan, ideal for city driving and everyday travel.'
        ],
        [
            'name' => 'Toyota Fortuner',
            'brand' => 'Toyota',
            'model' => 'Fortuner',
            'category' => 'SUV',
            'transmission' => 'Automatic',
            'fuel' => 'Diesel',
            'seats' => 7,
            'image' => 'https://images.unsplash.com/photo-1519641471654-76ce0107ad1b?w=900&auto=format&fit=crop&q=85',
            'description' => 'Spacious SUV suitable for family trips and long-distance travel.'
        ],
        [
            'name' => 'Toyota Hiace',
            'brand' => 'Toyota',
            'model' => 'Hiace',
            'category' => 'Van',
            'transmission' => 'Manual',
            'fuel' => 'Diesel',
            'seats' => 12,
            'image' => 'https://images.unsplash.com/photo-1566933293069-b55c7f326dd4?w=900&auto=format&fit=crop&q=85',
            'description' => 'Passenger van with generous space for group transportation.'
        ],
        [
            'name' => 'Ford Ranger',
            'brand' => 'Ford',
            'model' => 'Ranger',
            'category' => 'Pickup',
            'transmission' => 'Automatic',
            'fuel' => 'Diesel',
            'seats' => 5,
            'image' => 'https://images.unsplash.com/photo-1533473359331-0135ef1b58bf?w=900&auto=format&fit=crop&q=85',
            'description' => 'Versatile pickup truck for travel, cargo, and outdoor activities.'
        ]
    ];
}


// Upload Vehicle Image
function uploadVehicleImage($file) {
    if (!$file || !isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    if ($file['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException("There was a problem uploading the image.");
    }

    if (!isset($file['tmp_name'], $file['size'])) {
        throw new RuntimeException("Invalid uploaded image.");
    }

    if ($file['size'] > 2 * 1024 * 1024) {
        throw new RuntimeException("Image must not exceed 2MB.");
    }

    $allowedTypes = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp'
    ];

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);

    if (!isset($allowedTypes[$mime])) {
        throw new RuntimeException("Only JPG, PNG, and WEBP images are allowed.");
    }

    $directory = __DIR__ . '/../uploads/vehicles/';

    if (!is_dir($directory)) {
        if (!mkdir($directory, 0755, true)) {
            throw new RuntimeException("Unable to create upload folder.");
        }
    }

    $filename = bin2hex(random_bytes(16)) . '.' . $allowedTypes[$mime];

    if (!move_uploaded_file($file['tmp_name'], $directory . $filename)) {
        throw new RuntimeException("Unable to save the uploaded image.");
    }

    return 'vehicles/' . $filename;
}


// Get Vehicle Image URL
function vehicleImageUrl($image) {
    if (empty($image)) {
        return '';
    }

    // Allow valid HTTPS Unsplash image URLs
    if (
        filter_var($image, FILTER_VALIDATE_URL) &&
        parse_url($image, PHP_URL_SCHEME) === 'https' &&
        parse_url($image, PHP_URL_HOST) === 'images.unsplash.com'
    ) {
        return $image;
    }

    return '../uploads/' . ltrim($image, '/');
}


// Delete Vehicle Image
function deleteVehicleImage($image) {
    if (empty($image) || strpos($image, 'vehicles/') !== 0) {
        return;
    }

    $base = realpath(__DIR__ . '/../uploads/vehicles');
    $file = realpath(__DIR__ . '/../uploads/' . $image);

    if (
        $base &&
        $file &&
        strpos($file, $base . DIRECTORY_SEPARATOR) === 0 &&
        is_file($file)
    ) {
        unlink($file);
    }
}


// Vehicle Flash Message
function vehicleFlash($message, $type = 'success') {
    $_SESSION['vehicle_message'] = $message;
    $_SESSION['vehicle_message_type'] = $type;
}

?>
