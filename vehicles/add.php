
<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/helpers.php';

requireAdmin();

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

function e($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

/* =========================================================
   IMAGE UPLOAD
========================================================= */

function uploadDetailImage(string $field): ?string
{
    if (!isset($_FILES[$field]) || $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    $file = $_FILES[$field];

    if ($file['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Error uploading ' . $field . ' image.');
    }

    if ($file['size'] > 2 * 1024 * 1024) {
        throw new RuntimeException(ucfirst($field) . ' image must not exceed 2MB.');
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);

    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp'
    ];

    if (!isset($allowed[$mime])) {
        throw new RuntimeException('Only JPG, PNG, and WEBP images are allowed.');
    }

    $directory = __DIR__ . '/../uploads/';

    if (!is_dir($directory) && !mkdir($directory, 0755, true)) {
        throw new RuntimeException('Unable to create uploads directory.');
    }

    $filename = $field . '_' . bin2hex(random_bytes(12)) . '.' . $allowed[$mime];

    if (!move_uploaded_file($file['tmp_name'], $directory . $filename)) {
        throw new RuntimeException('Unable to save ' . $field . ' image.');
    }

    return $filename;
}

function deleteDetailImage(?string $filename): void
{
    if (!$filename) {
        return;
    }

    $path = __DIR__ . '/../uploads/' . basename($filename);

    if (is_file($path)) {
        unlink($path);
    }
}

/* =========================================================
   CATEGORIES
========================================================= */

$errors = [];
$categories = [];

try {
    $stmt = $pdo->query("
        SELECT category_id, category_name
        FROM categories
        ORDER BY category_name ASC
    ");

    $categories = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (Throwable $exception) {
    error_log(
        date('[Y-m-d H:i:s] ') .
        'Category loading error: ' .
        $exception->getMessage() . PHP_EOL,
        3,
        __DIR__ . '/../logs/error.log'
    );
}

/* =========================================================
   VEHICLE PRESETS
   These are suggested defaults. Verify model-year specs.
========================================================= */

$presets = [

    [
        'name' => 'Toyota Avanza',
        'image' => '2019-toyota-avanza-main-temp.png',
        'brand' => 'Toyota',
        'model' => 'Avanza',
        'category' => 'MPV',
        'year' => 2019,
        'transmission' => 'Automatic',
        'fuel' => 'Gasoline',
        'seats' => 7,
        'price' => '2500',
        'late_fee' => '1200',
        'fuel_price' => '100',
        'description' => 'Toyota Avanza, a spacious family MPV suitable for city driving and group travel.',
        'interior_color' => 'Black',
        'seat_material' => 'Fabric',
        'dashboard_features' => 'Digital Instrument Cluster, Touchscreen Display, Bluetooth, USB Connectivity',
        'air_conditioning' => 'Yes',
        'engine_type' => '4-Cylinder Inline',
        'engine_capacity_cc' => 1496,
        'seat_configuration' => '2-3-2',
        'foldable_rear_seats' => 'Yes'
    ],

    [
        'name' => 'Toyota SUV',
        'image' => '2025-toyota-australia-lineup-8.png',
        'brand' => 'Toyota',
        'model' => 'SUV',
        'category' => 'SUV',
        'year' => 2023,
        'transmission' => 'Automatic',
        'fuel' => 'Gasoline',
        'seats' => 5,
        'price' => '3000',
        'late_fee' => '1500',
        'fuel_price' => '120',
        'description' => 'Toyota SUV, a comfortable vehicle suitable for family trips and everyday travel.',
        'interior_color' => 'Black',
        'seat_material' => 'Fabric',
        'dashboard_features' => 'Multifunction Steering Wheel, Touchscreen Display, Bluetooth',
        'air_conditioning' => 'Yes',
        'engine_type' => '4-Cylinder Inline',
        'engine_capacity_cc' => 2000,
        'seat_configuration' => '2-3',
        'foldable_rear_seats' => 'Yes'
    ],

    [
        'name' => 'Toyota Innova',
        'image' => 'toyota-innova-2021-main-1613964865.png',
        'brand' => 'Toyota',
        'model' => 'Innova',
        'category' => 'MPV',
        'year' => 2021,
        'transmission' => 'Automatic',
        'fuel' => 'Diesel',
        'seats' => 7,
        'price' => '3500',
        'late_fee' => '1500',
        'fuel_price' => '110',
        'description' => 'Toyota Innova, a comfortable and spacious MPV for family trips.',
        'interior_color' => 'Black',
        'seat_material' => 'Fabric',
        'dashboard_features' => 'Touchscreen Display, Bluetooth, USB, Multifunction Steering Wheel',
        'air_conditioning' => 'Yes',
        'engine_type' => '4-Cylinder Inline Diesel',
        'engine_capacity_cc' => 2393,
        'seat_configuration' => '2-3-2',
        'foldable_rear_seats' => 'Yes'
    ],

    [
        'name' => 'Toyota Hilux GR',
        'image' => '1-10-scaled.png',
        'brand' => 'Toyota',
        'model' => 'Hilux GR',
        'category' => 'Pickup',
        'year' => 2023,
        'transmission' => 'Automatic',
        'fuel' => 'Diesel',
        'seats' => 5,
        'price' => '4000',
        'late_fee' => '1800',
        'fuel_price' => '120',
        'description' => 'Toyota Hilux GR, a powerful pickup truck suitable for travel and utility purposes.',
        'interior_color' => 'Black',
        'seat_material' => 'Leather',
        'dashboard_features' => 'Touchscreen Display, Bluetooth, USB, Multifunction Steering Wheel',
        'air_conditioning' => 'Yes',
        'engine_type' => '4-Cylinder Turbo Diesel',
        'engine_capacity_cc' => 2755,
        'seat_configuration' => '2-3',
        'foldable_rear_seats' => 'No'
    ],

    [
        'name' => 'Toyota Hiace',
        'image' => 'OIP (1).png',
        'brand' => 'Toyota',
        'model' => 'Hiace',
        'category' => 'Van',
        'year' => 2013,
        'transmission' => 'Manual',
        'fuel' => 'Diesel',
        'seats' => 15,
        'price' => '4500',
        'late_fee' => '1800',
        'fuel_price' => '120',
        'description' => 'Toyota Hiace, a spacious passenger van suitable for group transportation.',
        'interior_color' => 'Gray',
        'seat_material' => 'Fabric',
        'dashboard_features' => 'Standard Dashboard, Radio, Air Conditioning',
        'air_conditioning' => 'Yes',
        'engine_type' => '4-Cylinder Diesel',
        'engine_capacity_cc' => 2982,
        'seat_configuration' => '2-3-3-3-4',
        'foldable_rear_seats' => 'No'
    ],

    [
        'name' => 'Audi Sedan',
        'image' => 'asphalt-auto-automobile-244206.png',
        'brand' => 'Audi',
        'model' => 'Sedan',
        'category' => 'Sedan',
        'year' => 2016,
        'transmission' => 'Automatic',
        'fuel' => 'Gasoline',
        'seats' => 5,
        'price' => '5000',
        'late_fee' => '2000',
        'fuel_price' => '130',
        'description' => 'Audi sedan with a stylish design and comfortable interior.',
        'interior_color' => 'Black',
        'seat_material' => 'Leather',
        'dashboard_features' => 'MMI Infotainment, Bluetooth, Navigation, Multifunction Steering Wheel',
        'air_conditioning' => 'Yes',
        'engine_type' => '4-Cylinder Turbo',
        'engine_capacity_cc' => 1984,
        'seat_configuration' => '2-3',
        'foldable_rear_seats' => 'Yes'
    ],

    [
        'name' => 'Mercedes AMG GT',
        'image' => 'pexels-mikebirdy-3729464.png',
        'brand' => 'Mercedes-Benz',
        'model' => 'AMG GT',
        'category' => 'Luxury',
        'year' => 2020,
        'transmission' => 'Automatic',
        'fuel' => 'Gasoline',
        'seats' => 2,
        'price' => '8000',
        'late_fee' => '2500',
        'fuel_price' => '150',
        'description' => 'Mercedes-AMG GT, a luxury performance sports car.',
        'interior_color' => 'Black',
        'seat_material' => 'Leather',
        'dashboard_features' => 'Digital Cockpit, Touchscreen Display, Bluetooth, Premium Audio',
        'air_conditioning' => 'Yes',
        'engine_type' => 'V8 Biturbo',
        'engine_capacity_cc' => 3982,
        'seat_configuration' => '2',
        'foldable_rear_seats' => 'No'
    ]

];

/* =========================================================
   DEFAULT VEHICLE DATA
========================================================= */

$vehicle = [
    'category_id' => '',
    'vehicle_name' => '',
    'brand' => '',
    'model' => '',
    'plate_number' => '',
    'year' => date('Y'),
    'transmission' => 'Automatic',
    'fuel_type' => 'Gasoline',
    'seating_capacity' => 5,
    'price_per_day' => '',
    'late_fee_per_hour' => '1000',
    'fuel_price_per_liter' => '100',
    'description' => '',
    'status' => 'Available',

    'interior_color' => '',
    'seat_material' => '',
    'dashboard_features' => '',
    'air_conditioning' => 'Yes',

    'engine_type' => '',
    'engine_capacity_cc' => '',

    'seat_configuration' => '',
    'foldable_rear_seats' => 'Yes'
];

$selectedImage = '';

/* =========================================================
   FORM SUBMISSION
========================================================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verifyVehicleCsrf();

    foreach ($vehicle as $key => $default) {
        if (isset($_POST[$key]) && !is_array($_POST[$key])) {
            $vehicle[$key] = trim((string)$_POST[$key]);
        }
    }

    $selectedImage = isset($_POST['preset_image']) && !is_array($_POST['preset_image'])
        ? trim($_POST['preset_image'])
        : '';

    $validImages = array_column($presets, 'image');

    if ($selectedImage !== '' && !in_array($selectedImage, $validImages, true)) {
        $errors[] = 'Invalid selected vehicle image.';
        $selectedImage = '';
    }

    /* CATEGORY VALIDATION */

    $validCategoryIds = array_map(
        'strval',
        array_column($categories, 'category_id')
    );

    if (
        $vehicle['category_id'] === '' ||
        !in_array($vehicle['category_id'], $validCategoryIds, true)
    ) {
        $errors[] = 'Please select a valid vehicle category.';
    }

    /* REQUIRED FIELDS */

    $requiredFields = [
        'vehicle_name' => 'Vehicle name',
        'brand' => 'Brand',
        'model' => 'Model',
        'plate_number' => 'Plate number'
    ];

    foreach ($requiredFields as $field => $label) {
        if ($vehicle[$field] === '') {
            $errors[] = $label . ' is required.';
        }
    }

    /* YEAR */

    if (
        filter_var($vehicle['year'], FILTER_VALIDATE_INT) === false ||
        (int)$vehicle['year'] < 1900 ||
        (int)$vehicle['year'] > (int)date('Y') + 1
    ) {
        $errors[] = 'Please enter a valid vehicle year.';
    }

    /* TRANSMISSION */

    if (!in_array($vehicle['transmission'], ['Automatic', 'Manual'], true)) {
        $errors[] = 'Invalid transmission type.';
    }

    /* FUEL */

    if (!in_array($vehicle['fuel_type'], ['Gasoline', 'Diesel', 'Hybrid', 'Electric'], true)) {
        $errors[] = 'Invalid fuel type.';
    }

    /* SEATING CAPACITY */

    if (
        filter_var($vehicle['seating_capacity'], FILTER_VALIDATE_INT) === false ||
        (int)$vehicle['seating_capacity'] < 1 ||
        (int)$vehicle['seating_capacity'] > 100
    ) {
        $errors[] = 'Invalid seating capacity.';
    }

    /* PRICE */

    if (!is_numeric($vehicle['price_per_day']) || (float)$vehicle['price_per_day'] <= 0) {
        $errors[] = 'Please enter a valid rental price.';
    }

    /* LATE FEE */

    if (
        !is_numeric($vehicle['late_fee_per_hour']) ||
        (float)$vehicle['late_fee_per_hour'] < 1000
    ) {
        $errors[] = 'Late return fee must be at least ₱1,000 per hour.';
    }

    /* FUEL PRICE */

    if (
        !is_numeric($vehicle['fuel_price_per_liter']) ||
        (float)$vehicle['fuel_price_per_liter'] < 1
    ) {
        $errors[] = 'Please enter a valid fuel price per liter.';
    }

    /* STATUS */

    if (!in_array($vehicle['status'], ['Available', 'Rented', 'Maintenance'], true)) {
        $errors[] = 'Invalid vehicle status.';
    }

    /* PLATE NUMBER */

    if (strlen($vehicle['plate_number']) > 30) {
        $errors[] = 'Plate number is too long.';
    }

    /* INTERIOR */

    if (!in_array($vehicle['air_conditioning'], ['Yes', 'No'], true)) {
        $errors[] = 'Invalid air conditioning selection.';
    }

    if (
        $vehicle['seat_material'] !== '' &&
        !in_array($vehicle['seat_material'], ['Fabric', 'Leather', 'Synthetic Leather', 'Vinyl'], true)
    ) {
        $errors[] = 'Invalid seat material.';
    }

    /* ENGINE CAPACITY */

    if ($vehicle['engine_capacity_cc'] !== '') {
        if (
            filter_var($vehicle['engine_capacity_cc'], FILTER_VALIDATE_INT) === false ||
            (int)$vehicle['engine_capacity_cc'] < 1 ||
            (int)$vehicle['engine_capacity_cc'] > 20000
        ) {
            $errors[] = 'Please enter a valid engine capacity.';
        }
    }

    /* FOLDABLE SEATS */

    if (!in_array($vehicle['foldable_rear_seats'], ['Yes', 'No'], true)) {
        $errors[] = 'Invalid foldable rear seats selection.';
    }

    /* DUPLICATE PLATE CHECK */

    if (!$errors) {
        $check = $pdo->prepare("
            SELECT vehicle_id
            FROM vehicles
            WHERE plate_number = ?
            LIMIT 1
        ");

        $check->execute([
            strtoupper($vehicle['plate_number'])
        ]);

        if ($check->fetch(PDO::FETCH_ASSOC)) {
            $errors[] = 'Plate number already exists.';
        }
    }

    /* =====================================================
       SAVE VEHICLE
    ===================================================== */

    if (!$errors) {

        $uploadedFiles = [];

        try {

            $categoryCheck = $pdo->prepare("
                SELECT category_id
                FROM categories
                WHERE category_id = ?
                LIMIT 1
            ");

            $categoryCheck->execute([
                (int)$vehicle['category_id']
            ]);

            if (!$categoryCheck->fetch(PDO::FETCH_ASSOC)) {
                throw new RuntimeException('The selected category no longer exists.');
            }

            /* MAIN IMAGE */

            $mainImage = uploadVehicleImage($_FILES['image'] ?? null);

            $imageToSave = $mainImage ?: ($selectedImage ?: null);

            /* ADDITIONAL IMAGES */

            $interiorImage = uploadDetailImage('interior_image');
            $seatsImage = uploadDetailImage('seats_image');
            $engineImage = uploadDetailImage('engine_image');

            $uploadedFiles = [
                $mainImage,
                $interiorImage,
                $seatsImage,
                $engineImage
            ];

            /* DATABASE INSERT */

            $stmt = $pdo->prepare("
                INSERT INTO vehicles (

                    category_id,
                    vehicle_name,
                    brand,
                    model,
                    plate_number,
                    year,
                    transmission,
                    fuel_type,
                    seating_capacity,
                    price_per_day,
                    late_fee_per_hour,
                    fuel_price_per_liter,
                    description,
                    image,

                    interior_image,
                    seats_image,
                    engine_image,

                    interior_color,
                    seat_material,
                    dashboard_features,
                    air_conditioning,

                    engine_type,
                    engine_capacity_cc,

                    seat_configuration,
                    foldable_rear_seats,

                    status

                ) VALUES (
                    ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?,
                    ?, ?, ?,
                    ?, ?, ?, ?,
                    ?, ?,
                    ?, ?,
                    ?
                )
            ");

            $stmt->execute([

                (int)$vehicle['category_id'],
                $vehicle['vehicle_name'],
                $vehicle['brand'],
                $vehicle['model'],
                strtoupper($vehicle['plate_number']),
                (int)$vehicle['year'],
                $vehicle['transmission'],
                $vehicle['fuel_type'],
                (int)$vehicle['seating_capacity'],
                (float)$vehicle['price_per_day'],
                (float)$vehicle['late_fee_per_hour'],
                (float)$vehicle['fuel_price_per_liter'],
                $vehicle['description'],
                $imageToSave,

                $interiorImage,
                $seatsImage,
                $engineImage,

                $vehicle['interior_color'],
                $vehicle['seat_material'],
                $vehicle['dashboard_features'],
                $vehicle['air_conditioning'],

                $vehicle['engine_type'],
                $vehicle['engine_capacity_cc'] !== ''
                    ? (int)$vehicle['engine_capacity_cc']
                    : null,

                $vehicle['seat_configuration'],
                $vehicle['foldable_rear_seats'],

                $vehicle['status']

            ]);

            vehicleFlash('Vehicle added successfully!');

            redirect('index.php');
            exit;

        } catch (Throwable $exception) {

            foreach ($uploadedFiles as $file) {
                deleteDetailImage($file);
            }

            error_log(
                date('[Y-m-d H:i:s] ') .
                'Add vehicle error: ' .
                $exception->getMessage() . PHP_EOL,
                3,
                __DIR__ . '/../logs/error.log'
            );

            $errors[] = $exception instanceof RuntimeException
                ? $exception->getMessage()
                : 'Unable to save vehicle. Please check the information and try again.';
        }
    }
}

/* =========================================================
   CSRF AND CATEGORY OPTIONS
========================================================= */

$csrf = vehicleCsrfToken();

$categoryOptions = [];

foreach ($categories as $category) {
    $categoryOptions[] = [
        'id' => (int)$category['category_id'],
        'name' => $category['category_name']
    ];
}
?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Add Vehicle | RentaGo</title>

<link rel="stylesheet" href="../assets/js/style.css">

<link rel="stylesheet"
href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

<style>

:root {
    --gold:#d9ad58;
    --gold-light:#f0ca7d;
    --bg:#101010;
    --panel:#191919;
    --panel-light:#202020;
    --border:#303030;
    --muted:#929292;
    --white:#f5f5f5;
}

* {
    box-sizing:border-box;
}

html,body {
    margin:0;
    min-height:100%;
    background:var(--bg)!important;
    color:var(--white);
    font-family:Arial,Helvetica,sans-serif;
}

body {
    overflow-x:hidden;
}

.app-layout {
    min-height:100vh;
    background:var(--bg);
}

.app-layout>.main-content {
    margin-left:250px!important;
    width:calc(100% - 250px)!important;
    min-height:100vh;
    padding:32px 36px;
    background:var(--bg)!important;
}

.add-vehicle-page {
    width:100%;
    max-width:1450px;
    margin:0 auto;
}

.page-top {
    display:flex;
    justify-content:space-between;
    align-items:center;
    gap:15px;
    margin-bottom:25px;
}

.back-link {
    display:inline-flex;
    align-items:center;
    gap:9px;
    color:#aaa;
    font-size:12px;
    text-decoration:none;
}

.back-link:hover {
    color:var(--gold);
}

.page-breadcrumb {
    color:#777;
    font-size:11px;
}

.page-breadcrumb span {
    color:var(--gold);
}

.add-hero {
    position:relative;
    min-height:230px;
    display:flex;
    align-items:center;
    overflow:hidden;
    border:1px solid #333;
    border-radius:18px;
    padding:35px 42px;
    margin-bottom:26px;
    background:
    linear-gradient(90deg,rgba(10,10,10,.96),rgba(10,10,10,.75),rgba(10,10,10,.18)),
    url('../uploads/asphalt-auto-automobile-244206.png') center/cover no-repeat;
}

.hero-content {
    position:relative;
    z-index:1;
    max-width:570px;
}

.hero-tag {
    display:inline-flex;
    align-items:center;
    gap:8px;
    padding:8px 13px;
    border:1px solid rgba(217,173,88,.3);
    border-radius:30px;
    color:var(--gold-light);
    background:rgba(217,173,88,.12);
    font-size:10px;
    font-weight:bold;
    letter-spacing:1.4px;
}

.hero-content h1 {
    margin:17px 0 9px;
    color:#fff;
    font-size:clamp(28px,3vw,39px);
    font-weight:800;
}

.hero-content p {
    max-width:500px;
    margin:0;
    color:#c1c1c1;
    font-size:12px;
    line-height:1.8;
}

.form-layout {
    display:grid;
    grid-template-columns:minmax(0,1fr) 285px;
    gap:22px;
    align-items:start;
}

.form-main,.form-sidebar {
    min-width:0;
}

.form-card,.side-card {
    padding:25px;
    margin-bottom:20px;
    border:1px solid var(--border);
    border-radius:15px;
    background:var(--panel);
}

.section-heading {
    display:flex;
    align-items:center;
    gap:13px;
    margin-bottom:22px;
}

.section-icon {
    width:40px;
    height:40px;
    flex-shrink:0;
    display:grid;
    place-items:center;
    border-radius:10px;
    color:var(--gold);
    background:rgba(217,173,88,.12);
}

.section-heading h2 {
    margin:0 0 5px;
    color:#f5f5f5;
    font-size:15px;
}

.section-heading p {
    margin:0;
    color:var(--muted);
    font-size:10px;
}

.vehicle-choice-grid {
    display:grid;
    grid-template-columns:repeat(2,minmax(0,1fr));
    gap:14px;
}

.vehicle-choice-card {
    position:relative;
    display:flex;
    flex-direction:column;
    min-width:0;
    overflow:hidden;
    padding:0;
    border:1px solid #333;
    border-radius:12px;
    color:#fff;
    background:var(--panel-light);
    text-align:left;
    cursor:pointer;
    transition:.2s;
}

.vehicle-choice-card:hover {
    border-color:var(--gold);
    transform:translateY(-2px);
}

.vehicle-choice-card.selected {
    border:2px solid var(--gold);
    background:#282319;
    box-shadow:0 0 0 3px rgba(217,173,88,.08);
}

.vehicle-choice-card img {
    display:block;
    width:100%;
    height:155px;
    object-fit:contain;
    background:#111;
}

.choice-info {
    padding:13px;
}

.choice-info strong {
    display:block;
    margin-bottom:6px;
    color:#fff;
    font-size:12px;
}

.choice-info small {
    color:#999;
    font-size:10px;
}

.vehicle-choice-check {
    position:absolute;
    top:9px;
    right:9px;
    display:none;
    width:26px;
    height:26px;
    align-items:center;
    justify-content:center;
    border-radius:50%;
    color:#17130b;
    background:var(--gold);
}

.vehicle-choice-card.selected .vehicle-choice-check {
    display:flex;
}

.selected-message {
    display:flex;
    align-items:flex-start;
    gap:10px;
    padding:13px 15px;
    margin-top:17px;
    border:1px solid #493c23;
    border-radius:9px;
    color:#dfbd77;
    background:#242016;
    font-size:11px;
    line-height:1.6;
}

.vehicle-input-grid {
    display:grid;
    grid-template-columns:repeat(2,minmax(0,1fr));
    gap:0 18px;
}

.vehicle-input {
    min-width:0;
    margin-bottom:18px;
}

.vehicle-input label {
    display:block;
    margin-bottom:8px;
    color:#ccc;
    font-size:11px;
    font-weight:600;
}

.vehicle-input input,
.vehicle-input select,
.vehicle-input textarea {
    width:100%;
    min-height:44px;
    padding:11px 13px;
    outline:none;
    border:1px solid #393939;
    border-radius:8px;
    color:#f5f5f5;
    background:#111;
    font-family:inherit;
    font-size:12px;
    transition:.2s;
}

.vehicle-input textarea {
    min-height:110px;
    resize:vertical;
    line-height:1.6;
}

.vehicle-input input:focus,
.vehicle-input select:focus,
.vehicle-input textarea:focus {
    border-color:var(--gold);
    box-shadow:0 0 0 3px rgba(217,173,88,.08);
}

.vehicle-input input::placeholder,
.vehicle-input textarea::placeholder {
    color:#666;
}

.vehicle-input select option {
    color:#fff;
    background:#191919;
}

.vehicle-input input[type=file] {
    padding:9px;
    color:#aaa;
}

.vehicle-input input[type=file]::file-selector-button {
    padding:8px 12px;
    margin-right:10px;
    border:0;
    border-radius:6px;
    color:#17130b;
    background:var(--gold);
    font-size:10px;
    font-weight:bold;
    cursor:pointer;
}

.input-hint {
    display:block;
    margin-top:7px;
    color:#888;
    font-size:10px;
    line-height:1.5;
}

.vehicle-preview {
    display:none;
    overflow:hidden;
    margin-bottom:18px;
    border:1px solid #383838;
    border-radius:11px;
    background:#111;
}

.vehicle-preview.show {
    display:block;
}

.vehicle-preview img {
    display:block;
    width:100%;
    max-height:270px;
    object-fit:contain;
    background:#111;
}

.preview-caption {
    padding:11px 14px;
    color:var(--gold);
    font-size:11px;
}

.form-buttons {
    display:flex;
    justify-content:flex-end;
    align-items:center;
    gap:11px;
    padding-top:19px;
    margin-top:8px;
    border-top:1px solid #303030;
}

.btn-cancel,.btn-save {
    display:inline-flex;
    min-height:43px;
    align-items:center;
    justify-content:center;
    gap:9px;
    padding:0 20px;
    border-radius:8px;
    font-size:11px;
    font-weight:bold;
    text-decoration:none;
    cursor:pointer;
    transition:.2s;
}

.btn-cancel {
    border:1px solid #414141;
    color:#ccc;
    background:#252525;
}

.btn-cancel:hover {
    color:#fff;
    background:#303030;
}

.btn-save {
    border:0;
    color:#17130b;
    background:var(--gold);
}

.btn-save:hover {
    background:var(--gold-light);
    transform:translateY(-1px);
}

.btn-save:disabled {
    opacity:.6;
    cursor:not-allowed;
    transform:none;
}

.form-alert {
    padding:14px 17px;
    margin-bottom:20px;
    border-radius:10px;
    font-size:12px;
    line-height:1.6;
}

.form-alert-error {
    border:1px solid rgba(220,75,75,.35);
    color:#ff9999;
    background:rgba(190,55,55,.12);
}

.form-alert p {
    margin:4px 0;
}

.side-card {
    position:sticky;
    top:22px;
}

.side-card h3 {
    margin:0 0 15px;
    color:#f5f5f5;
    font-size:14px;
}

.side-tip {
    display:flex;
    align-items:flex-start;
    gap:11px;
    padding:13px 0;
    border-bottom:1px solid #303030;
}

.side-tip:last-child {
    padding-bottom:0;
    border-bottom:0;
}

.tip-icon {
    display:grid;
    width:32px;
    height:32px;
    flex-shrink:0;
    place-items:center;
    border-radius:9px;
    color:var(--gold);
    background:rgba(217,173,88,.12);
    font-size:12px;
}

.side-tip strong {
    display:block;
    margin-bottom:5px;
    color:#eee;
    font-size:10px;
}

.side-tip p {
    margin:0;
    color:#898989;
    font-size:10px;
    line-height:1.6;
}

.side-highlight {
    position:static;
    border-color:#514126;
    background:linear-gradient(145deg,#282115,#191919);
}

.highlight-icon {
    margin-bottom:12px;
    color:#e4bb6a;
    font-size:22px;
}

.side-highlight h3 {
    margin-bottom:8px;
    color:#e8c47c;
}

.side-highlight p {
    margin:0;
    color:#aaa;
    font-size:11px;
    line-height:1.7;
}

.detail-image-preview {
    display:none;
    width:100%;
    max-height:190px;
    object-fit:contain;
    margin-top:10px;
    border:1px solid #383838;
    border-radius:9px;
    background:#111;
}

.detail-image-preview.show {
    display:block;
}

@media(max-width:1150px) {
    .form-layout {
        grid-template-columns:minmax(0,1fr) 250px;
        gap:15px;
    }

    .app-layout>.main-content {
        padding:25px 22px;
    }
}

@media(max-width:950px) {
    .form-layout {
        grid-template-columns:1fr;
    }

    .form-sidebar {
        display:grid;
        grid-template-columns:repeat(2,minmax(0,1fr));
        gap:15px;
    }

    .side-card {
        position:static;
        margin-bottom:0;
    }
}

@media(max-width:768px) {
    .app-layout>.main-content {
        width:100%!important;
        margin-left:0!important;
        padding:22px 16px;
    }

    .add-hero {
        min-height:190px;
        padding:25px;
        background-position:center;
    }

    .form-card,.side-card {
        padding:19px;
    }
}

@media(max-width:520px) {
    .page-breadcrumb {
        display:none;
    }

    .vehicle-input-grid,.form-sidebar {
        grid-template-columns:1fr;
    }

    .vehicle-choice-grid {
        grid-template-columns:repeat(2,minmax(0,1fr));
        gap:9px;
    }

    .vehicle-choice-card img {
        height:105px;
    }

    .choice-info {
        padding:10px;
    }

    .form-buttons {
        flex-direction:column-reverse;
    }

    .btn-cancel,.btn-save {
        width:100%;
    }
}

</style>
</head>

<body>

<div class="app-layout">

<?php include __DIR__ . '/../includes/sidebar.php'; ?>

<div class="sidebar-overlay" id="sidebarOverlay"></div>

<main class="main-content">

<div class="add-vehicle-page">

<!-- PAGE HEADER -->

<div class="page-top">

    <a href="index.php" class="back-link">
        <i class="fa-solid fa-arrow-left"></i>
        Back to Vehicles
    </a>

    <div class="page-breadcrumb">
        Fleet Management / <span>Add Vehicle</span>
    </div>

</div>

<!-- HERO -->

<section class="add-hero">

    <div class="hero-content">

        <span class="hero-tag">
            <i class="fa-solid fa-car"></i>
            FLEET MANAGEMENT
        </span>

        <h1>Add New Vehicle</h1>

        <p>
            Expand your rental fleet by adding a new vehicle.
            Select a vehicle below to automatically fill in its details.
        </p>

    </div>

</section>

<!-- ERRORS -->

<?php if ($errors): ?>

<div class="form-alert form-alert-error">

    <strong>
        <i class="fa-solid fa-circle-exclamation"></i>
        Please check the following:
    </strong>

    <?php foreach ($errors as $error): ?>
        <p><?= e($error) ?></p>
    <?php endforeach; ?>

</div>

<?php endif; ?>

<?php if (empty($categories)): ?>

<div class="form-alert form-alert-error">

    <strong>
        <i class="fa-solid fa-triangle-exclamation"></i>
        No categories available.
    </strong>

    <p>Please create your vehicle categories before adding a vehicle.</p>

    <p>
        <a href="../categories/add.php" style="color:#e1b760;">
            Go to Add Category
        </a>
    </p>

</div>

<?php endif; ?>

<form method="POST" enctype="multipart/form-data" id="vehicleForm">

<input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">

<input type="hidden" name="preset_image" id="preset_image" value="<?= e($selectedImage) ?>">

<div class="form-layout">

<div class="form-main">

<!-- =====================================================
     CHOOSE VEHICLE
===================================================== -->

<section class="form-card">

    <div class="section-heading">

        <div class="section-icon">
            <i class="fa-solid fa-images"></i>
        </div>

        <div>
            <h2>Choose Vehicle</h2>
            <p>Select a vehicle card to automatically fill in its information.</p>
        </div>

    </div>

    <div class="vehicle-choice-grid">

        <?php foreach ($presets as $i => $preset): ?>

        <button type="button"
                class="vehicle-choice-card"
                data-index="<?= (int)$i ?>">

            <img
                src="../uploads/<?= rawurlencode($preset['image']) ?>"
                alt="<?= e($preset['name']) ?>"
                loading="lazy">

            <div class="choice-info">

                <strong><?= e($preset['name']) ?></strong>

                <small>
                    <?= e($preset['brand']) ?>
                    · <?= (int)$preset['seats'] ?> seats
                    · <?= e($preset['category']) ?>
                </small>

            </div>

            <span class="vehicle-choice-check">
                <i class="fa-solid fa-check"></i>
            </span>

        </button>

        <?php endforeach; ?>

    </div>

    <div class="selected-message" id="selectedMessage">

        <i class="fa-solid fa-circle-info"></i>

        <span>Select a vehicle above to automatically fill in the details.</span>

    </div>

</section>

<!-- =====================================================
     VEHICLE INFORMATION
===================================================== -->

<section class="form-card">

    <div class="section-heading">

        <div class="section-icon">
            <i class="fa-solid fa-clipboard-list"></i>
        </div>

        <div>
            <h2>Vehicle Information</h2>
            <p>Review the automatically filled vehicle details.</p>
        </div>

    </div>

    <div class="vehicle-input-grid">

        <div class="vehicle-input">
            <label>Vehicle Name *</label>
            <input type="text" name="vehicle_name" id="vehicle_name"
                required value="<?= e($vehicle['vehicle_name']) ?>"
                placeholder="e.g. Toyota Vios">
        </div>

        <div class="vehicle-input">
            <label>Category *</label>

            <select name="category_id" id="category_id" required>

                <option value="">Select category</option>

                <?php foreach ($categories as $category): ?>

                <option value="<?= (int)$category['category_id'] ?>"
                    <?= (string)$vehicle['category_id'] === (string)$category['category_id'] ? 'selected' : '' ?>>

                    <?= e($category['category_name']) ?>

                </option>

                <?php endforeach; ?>

            </select>
        </div>

        <div class="vehicle-input">
            <label>Brand *</label>
            <input type="text" name="brand" id="brand"
                required value="<?= e($vehicle['brand']) ?>"
                placeholder="e.g. Toyota">
        </div>

        <div class="vehicle-input">
            <label>Model *</label>
            <input type="text" name="model" id="model"
                required value="<?= e($vehicle['model']) ?>"
                placeholder="e.g. Vios 1.3 XLE">
        </div>

        <div class="vehicle-input">
            <label>Plate Number *</label>
            <input type="text" name="plate_number" id="plate_number"
                maxlength="30" required
                value="<?= e($vehicle['plate_number']) ?>"
                placeholder="ABC 1234">
            <small class="input-hint">Manual input. Must be unique.</small>
        </div>

        <div class="vehicle-input">
            <label>Year *</label>
            <input type="number" name="year" id="year"
                min="1900" max="<?= (int)date('Y') + 1 ?>"
                required value="<?= e($vehicle['year']) ?>">
        </div>

        <div class="vehicle-input">
            <label>Transmission *</label>

            <select name="transmission" id="transmission" required>

                <option value="Automatic" <?= $vehicle['transmission'] === 'Automatic' ? 'selected' : '' ?>>Automatic</option>

                <option value="Manual" <?= $vehicle['transmission'] === 'Manual' ? 'selected' : '' ?>>Manual</option>

            </select>
        </div>

        <div class="vehicle-input">
            <label>Fuel Type *</label>

            <select name="fuel_type" id="fuel_type" required>

                <?php foreach (['Gasoline','Diesel','Hybrid','Electric'] as $fuel): ?>

                <option value="<?= e($fuel) ?>"
                    <?= $vehicle['fuel_type'] === $fuel ? 'selected' : '' ?>>

                    <?= e($fuel) ?>

                </option>

                <?php endforeach; ?>

            </select>
        </div>

        <div class="vehicle-input">
            <label>Seating Capacity / Passengers *</label>
            <input type="number" name="seating_capacity" id="seating_capacity"
                min="1" max="100" required
                value="<?= e($vehicle['seating_capacity']) ?>">
        </div>

        <div class="vehicle-input">
            <label>Price Per Day (₱) *</label>
            <input type="number" name="price_per_day" id="price_per_day"
                min="0.01" step="0.01" required
                value="<?= e($vehicle['price_per_day']) ?>"
                placeholder="2500">
        </div>

        <div class="vehicle-input">
            <label>Vehicle Status *</label>

            <select name="status" id="status" required>

                <?php foreach (['Available','Rented','Maintenance'] as $status): ?>

                <option value="<?= e($status) ?>"
                    <?= $vehicle['status'] === $status ? 'selected' : '' ?>>

                    <?= e($status) ?>

                </option>

                <?php endforeach; ?>

            </select>
        </div>

    </div>

</section>

<!-- =====================================================
     INTERIOR DETAILS
===================================================== -->

<section class="form-card">

    <div class="section-heading">

        <div class="section-icon">
            <i class="fa-solid fa-couch"></i>
        </div>

        <div>
            <h2>Interior Details</h2>
            <p>Vehicle interior specifications and comfort features.</p>
        </div>

    </div>

    <div class="vehicle-input-grid">

        <div class="vehicle-input">

            <label>Interior Color</label>

            <input type="text"
                name="interior_color"
                id="interior_color"
                value="<?= e($vehicle['interior_color']) ?>"
                placeholder="e.g. Black">

        </div>

        <div class="vehicle-input">

            <label>Seat Material</label>

            <select name="seat_material" id="seat_material">

                <option value="">Select material</option>

                <?php foreach (['Fabric','Leather','Synthetic Leather','Vinyl'] as $material): ?>

                <option value="<?= e($material) ?>"
                    <?= $vehicle['seat_material'] === $material ? 'selected' : '' ?>>

                    <?= e($material) ?>

                </option>

                <?php endforeach; ?>

            </select>

        </div>

        <div class="vehicle-input">

            <label>Air Conditioning</label>

            <select name="air_conditioning" id="air_conditioning">

                <option value="Yes" <?= $vehicle['air_conditioning'] === 'Yes' ? 'selected' : '' ?>>Yes</option>

                <option value="No" <?= $vehicle['air_conditioning'] === 'No' ? 'selected' : '' ?>>No</option>

            </select>

        </div>

        <div class="vehicle-input">

            <label>Dashboard Features</label>

            <textarea name="dashboard_features"
                id="dashboard_features"
                placeholder="e.g. Touchscreen, Bluetooth, USB"><?= e($vehicle['dashboard_features']) ?></textarea>

        </div>

    </div>

</section>

<!-- =====================================================
     ENGINE DETAILS
===================================================== -->

<section class="form-card">

    <div class="section-heading">

        <div class="section-icon">
            <i class="fa-solid fa-gears"></i>
        </div>

        <div>
            <h2>Engine Details</h2>
            <p>Engine type and engine capacity specifications.</p>
        </div>

    </div>

    <div class="vehicle-input-grid">

        <div class="vehicle-input">

            <label>Engine Type</label>

            <input type="text"
                name="engine_type"
                id="engine_type"
                value="<?= e($vehicle['engine_type']) ?>"
                placeholder="e.g. 4-Cylinder Inline">

        </div>

        <div class="vehicle-input">

            <label>Engine Capacity (CC)</label>

            <input type="number"
                name="engine_capacity_cc"
                id="engine_capacity_cc"
                min="1"
                max="20000"
                value="<?= e($vehicle['engine_capacity_cc']) ?>"
                placeholder="e.g. 1496">

        </div>

    </div>

</section>

<!-- =====================================================
     SEAT DETAILS
===================================================== -->

<section class="form-card">

    <div class="section-heading">

        <div class="section-icon">
            <i class="fa-solid fa-users"></i>
        </div>

        <div>
            <h2>Seat Details</h2>
            <p>Seating arrangement and passenger comfort.</p>
        </div>

    </div>

    <div class="vehicle-input-grid">

        <div class="vehicle-input">

            <label>Seat Configuration</label>

            <input type="text"
                name="seat_configuration"
                id="seat_configuration"
                value="<?= e($vehicle['seat_configuration']) ?>"
                placeholder="e.g. 2-3-2">

        </div>

        <div class="vehicle-input">

            <label>Foldable Rear Seats</label>

            <select name="foldable_rear_seats" id="foldable_rear_seats">

                <option value="Yes" <?= $vehicle['foldable_rear_seats'] === 'Yes' ? 'selected' : '' ?>>Yes</option>

                <option value="No" <?= $vehicle['foldable_rear_seats'] === 'No' ? 'selected' : '' ?>>No</option>

            </select>

        </div>

    </div>

</section>

<!-- =====================================================
     PENALTY AND FUEL RATES
===================================================== -->

<section class="form-card">

    <div class="section-heading">

        <div class="section-icon">
            <i class="fa-solid fa-scale-balanced"></i>
        </div>

        <div>
            <h2>Penalty & Fuel Rates</h2>
            <p>Set rates for late returns and fuel shortages.</p>
        </div>

    </div>

    <div class="vehicle-input-grid">

        <div class="vehicle-input">

            <label>Late Return Fee Per Hour (₱) *</label>

            <input type="number"
                name="late_fee_per_hour"
                id="late_fee_per_hour"
                min="1000"
                step="100"
                required
                value="<?= e($vehicle['late_fee_per_hour']) ?>">

            <small class="input-hint">
                Minimum ₱1,000 per hour.
            </small>

        </div>

        <div class="vehicle-input">

            <label>Fuel Shortage Price Per Liter (₱) *</label>

            <input type="number"
                name="fuel_price_per_liter"
                id="fuel_price_per_liter"
                min="1"
                step="0.01"
                required
                value="<?= e($vehicle['fuel_price_per_liter']) ?>">

            <small class="input-hint">
                Used to calculate missing fuel.
            </small>

        </div>

    </div>

</section>

<!-- =====================================================
     MAIN VEHICLE PHOTO
===================================================== -->

<section class="form-card">

    <div class="section-heading">

        <div class="section-icon">
            <i class="fa-solid fa-camera"></i>
        </div>

        <div>
            <h2>Vehicle Photo</h2>
            <p>Preview your selected image or upload another photo.</p>
        </div>

    </div>

    <div class="vehicle-preview" id="vehiclePreview">

        <img src="" id="previewImage" alt="Vehicle preview">

        <div class="preview-caption">

            <i class="fa-solid fa-image"></i>

            <span id="previewCaption">Selected image</span>

        </div>

    </div>

    <div class="vehicle-input">

        <label>Upload Another Photo (Optional, maximum 2MB)</label>

        <input type="file"
            name="image"
            id="imageUpload"
            accept=".jpg,.jpeg,.png,.webp">

    </div>

</section>

<!-- =====================================================
     INTERIOR SEATS ENGINE PHOTOS
===================================================== -->

<section class="form-card">

    <div class="section-heading">

        <div class="section-icon">
            <i class="fa-solid fa-images"></i>
        </div>

        <div>
            <h2>Vehicle Detail Photos</h2>
            <p>Upload separate photos for the interior, seats, and engine.</p>
        </div>

    </div>

    <div class="vehicle-input-grid">

        <div class="vehicle-input">

            <label>
                <i class="fa-solid fa-car-side"></i>
                Interior Image
            </label>

            <input type="file"
                name="interior_image"
                id="interior_image"
                accept=".jpg,.jpeg,.png,.webp">

            <small class="input-hint">
                Interior photo. Maximum 2MB.
            </small>

            <img class="detail-image-preview"
                id="interiorPreview"
                alt="Interior preview">

        </div>

        <div class="vehicle-input">

            <label>
                <i class="fa-solid fa-couch"></i>
                Seats Image
            </label>

            <input type="file"
                name="seats_image"
                id="seats_image"
                accept=".jpg,.jpeg,.png,.webp">

            <small class="input-hint">
                Seats photo. Maximum 2MB.
            </small>

            <img class="detail-image-preview"
                id="seatsPreview"
                alt="Seats preview">

        </div>

        <div class="vehicle-input">

            <label>
                <i class="fa-solid fa-gears"></i>
                Engine Image
            </label>

            <input type="file"
                name="engine_image"
                id="engine_image"
                accept=".jpg,.jpeg,.png,.webp">

            <small class="input-hint">
                Engine photo. Maximum 2MB.
            </small>

            <img class="detail-image-preview"
                id="enginePreview"
                alt="Engine preview">

        </div>

    </div>

</section>

<!-- =====================================================
     DESCRIPTION
===================================================== -->

<section class="form-card">

    <div class="section-heading">

        <div class="section-icon">
            <i class="fa-solid fa-align-left"></i>
        </div>

        <div>
            <h2>Description</h2>
            <p>Add more information about this vehicle.</p>
        </div>

    </div>

    <div class="vehicle-input">

        <label>Vehicle Description</label>

        <textarea name="description"
            id="description"
            rows="4"
            placeholder="Enter vehicle details, features, or other information..."><?= e($vehicle['description']) ?></textarea>

    </div>

    <div class="form-buttons">

        <a href="index.php" class="btn-cancel">
            Cancel
        </a>

        <button type="submit"
            class="btn-save"
            id="saveButton"
            <?= empty($categories) ? 'disabled' : '' ?>>

            <i class="fa-solid fa-floppy-disk"></i>
            add Vehicle

        </button>

    </div>

</section>

</div>

<!-- =====================================================
     SIDEBAR TIPS
===================================================== -->

<aside class="form-sidebar">

    <div class="side-card">

        <h3>
            <i class="fa-solid fa-lightbulb"
                style="color:#d9ad58;margin-right:7px;"></i>
            Helpful Tips
        </h3>

        <div class="side-tip">

            <div class="tip-icon">
                <i class="fa-solid fa-car"></i>
            </div>

            <div>
                <strong>Choose a Vehicle</strong>
                <p>Select a preset to automatically fill in specifications.</p>
            </div>

        </div>

        <div class="side-tip">

            <div class="tip-icon">
                <i class="fa-solid fa-layer-group"></i>
            </div>

            <div>
                <strong>Correct Category</strong>
                <p>Assign the vehicle to the correct category.</p>
            </div>

        </div>

        <div class="side-tip">

            <div class="tip-icon">
                <i class="fa-solid fa-id-card"></i>
            </div>

            <div>
                <strong>Plate Number</strong>
                <p>Enter the correct and unique plate number.</p>
            </div>

        </div>

        <div class="side-tip">

            <div class="tip-icon">
                <i class="fa-solid fa-couch"></i>
            </div>

            <div>
                <strong>Interior Details</strong>
                <p>Provide accurate interior color and comfort features.</p>
            </div>

        </div>

        <div class="side-tip">

            <div class="tip-icon">
                <i class="fa-solid fa-gears"></i>
            </div>

            <div>
                <strong>Engine Details</strong>
                <p>Enter the correct engine type and CC.</p>
            </div>

        </div>

        <div class="side-tip">

            <div class="tip-icon">
                <i class="fa-solid fa-camera"></i>
            </div>

            <div>
                <strong>Vehicle Photos</strong>
                <p>Upload clear exterior, interior, seats, and engine photos.</p>
            </div>

        </div>

        <div class="side-tip">

            <div class="tip-icon">
                <i class="fa-solid fa-peso-sign"></i>
            </div>

            <div>
                <strong>Rental Price</strong>
                <p>Review the suggested rental price before saving.</p>
            </div>

        </div>

        <div class="side-tip">

            <div class="tip-icon">
                <i class="fa-solid fa-clock"></i>
            </div>

            <div>
                <strong>Late Return Fee</strong>
                <p>Set at least ₱1,000 per hour.</p>
            </div>

        </div>

    </div>

    <div class="side-card side-highlight">

        <div class="highlight-icon">
            <i class="fa-solid fa-shield-halved"></i>
        </div>

        <h3>Vehicle Registration</h3>

        <p>
            Review all vehicle information and penalty rates before saving.
            Each successful submission adds one vehicle record to your RentaGo fleet inventory.
        </p>

    </div>

</aside>

</div>

</form>

</div>

</main>

</div>

<!-- =====================================================
     JAVASCRIPT
===================================================== -->

<script>

const vehiclePresets = <?= json_encode(
    $presets,
    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
) ?>;

const categoryOptions = <?= json_encode(
    $categoryOptions,
    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
) ?>;

function escapeHTML(value) {

    return String(value).replace(/[&<>"']/g, char => ({
        '&':'&amp;',
        '<':'&lt;',
        '>':'&gt;',
        '"':'&quot;',
        "'":'&#039;'
    }[char]));

}

function findCategory(categoryName) {

    const target = String(categoryName).trim().toLowerCase();

    return categoryOptions.find(category =>
        String(category.name).trim().toLowerCase() === target
    );

}

/* =====================================================
   SELECT VEHICLE PRESET
===================================================== */

function chooseImage(card) {

    const index = Number(card.dataset.index);

    const vehicle = vehiclePresets[index];

    if (!vehicle) return;

    document.querySelectorAll('.vehicle-choice-card').forEach(item => {
        item.classList.remove('selected');
    });

    card.classList.add('selected');

    /* VEHICLE INFORMATION */

    document.getElementById('vehicle_name').value = vehicle.name;
    document.getElementById('brand').value = vehicle.brand;
    document.getElementById('model').value = vehicle.model;
    document.getElementById('year').value = vehicle.year;

    document.getElementById('transmission').value = vehicle.transmission;
    document.getElementById('fuel_type').value = vehicle.fuel;

    document.getElementById('seating_capacity').value = vehicle.seats;

    document.getElementById('price_per_day').value = vehicle.price;

    document.getElementById('late_fee_per_hour').value = vehicle.late_fee;

    document.getElementById('fuel_price_per_liter').value = vehicle.fuel_price;

    document.getElementById('description').value = vehicle.description;

    /* INTERIOR DETAILS */

    document.getElementById('interior_color').value =
        vehicle.interior_color || '';

    document.getElementById('seat_material').value =
        vehicle.seat_material || '';

    document.getElementById('dashboard_features').value =
        vehicle.dashboard_features || '';

    document.getElementById('air_conditioning').value =
        vehicle.air_conditioning || 'Yes';

    /* ENGINE DETAILS */

    document.getElementById('engine_type').value =
        vehicle.engine_type || '';

    document.getElementById('engine_capacity_cc').value =
        vehicle.engine_capacity_cc || '';

    /* SEAT DETAILS */

    document.getElementById('seat_configuration').value =
        vehicle.seat_configuration || '';

    document.getElementById('foldable_rear_seats').value =
        vehicle.foldable_rear_seats || 'Yes';

    /* CATEGORY */

    const categorySelect = document.getElementById('category_id');

    const matchingCategory = findCategory(vehicle.category);

    const message = document.getElementById('selectedMessage');

    if (matchingCategory) {

        categorySelect.value = matchingCategory.id;

        message.innerHTML =
            '<i class="fa-solid fa-circle-check"></i><span>' +
            escapeHTML(vehicle.name) +
            ' selected. Assigned category: ' +
            escapeHTML(matchingCategory.name) +
            '.</span>';

    } else {

        categorySelect.value = '';

        message.innerHTML =
            '<i class="fa-solid fa-triangle-exclamation"></i><span>' +
            escapeHTML(vehicle.name) +
            ' selected, but category "' +
            escapeHTML(vehicle.category) +
            '" does not exist in your database. Please select a category manually.</span>';

    }

    /* MAIN IMAGE */

    document.getElementById('preset_image').value = vehicle.image;

    document.getElementById('imageUpload').value = '';

    document.getElementById('previewImage').src =
        '../uploads/' + encodeURIComponent(vehicle.image);

    document.getElementById('previewCaption').textContent = vehicle.name;

    document.getElementById('vehiclePreview').classList.add('show');

}

/* PRESET BUTTONS */

document.querySelectorAll('.vehicle-choice-card').forEach(card => {

    card.addEventListener('click', () => chooseImage(card));

});

/* =====================================================
   MAIN IMAGE PREVIEW
===================================================== */

document.getElementById('imageUpload').addEventListener('change', function() {

    if (!this.files.length) return;

    const file = this.files[0];

    const allowedTypes = [
        'image/jpeg',
        'image/png',
        'image/webp'
    ];

    if (!allowedTypes.includes(file.type)) {

        alert('Please select a JPG, PNG, or WEBP image.');

        this.value = '';

        return;

    }

    if (file.size > 2 * 1024 * 1024) {

        alert('Image must not exceed 2MB.');

        this.value = '';

        return;

    }

    document.getElementById('preset_image').value = '';

    document.querySelectorAll('.vehicle-choice-card').forEach(item => {
        item.classList.remove('selected');
    });

    const reader = new FileReader();

    reader.onload = event => {

        document.getElementById('previewImage').src = event.target.result;

        document.getElementById('previewCaption').textContent = file.name;

        document.getElementById('vehiclePreview').classList.add('show');

        document.getElementById('selectedMessage').innerHTML =
            '<i class="fa-solid fa-circle-check"></i><span>Uploaded image selected.</span>';

    };

    reader.readAsDataURL(file);

});

/* =====================================================
   DETAIL IMAGE PREVIEWS
===================================================== */

[
    ['interior_image', 'interiorPreview'],
    ['seats_image', 'seatsPreview'],
    ['engine_image', 'enginePreview']

].forEach(([inputId, previewId]) => {

    const input = document.getElementById(inputId);

    const preview = document.getElementById(previewId);

    input.addEventListener('change', function() {

        preview.classList.remove('show');

        preview.removeAttribute('src');

        if (!this.files.length) return;

        const file = this.files[0];

        const allowedTypes = [
            'image/jpeg',
            'image/png',
            'image/webp'
        ];

        if (!allowedTypes.includes(file.type)) {

            alert('Please select a JPG, PNG, or WEBP image.');

            this.value = '';

            return;

        }

        if (file.size > 2 * 1024 * 1024) {

            alert('Image must not exceed 2MB.');

            this.value = '';

            return;

        }

        const reader = new FileReader();

        reader.onload = event => {

            preview.src = event.target.result;

            preview.classList.add('show');

        };

        reader.readAsDataURL(file);

    });

});

/* =====================================================
   RESTORE PRESET AFTER VALIDATION ERROR
===================================================== */

const previousImage = document.getElementById('preset_image').value;

if (previousImage) {

    const selectedIndex = vehiclePresets.findIndex(item =>
        item.image === previousImage
    );

    if (selectedIndex !== -1) {

        const selectedCard = document.querySelector(
            '.vehicle-choice-card[data-index="' + selectedIndex + '"]'
        );

        if (selectedCard) {

            selectedCard.classList.add('selected');

            document.getElementById('previewImage').src =
                '../uploads/' + encodeURIComponent(previousImage);

            document.getElementById('previewCaption').textContent =
                vehiclePresets[selectedIndex].name;

            document.getElementById('vehiclePreview').classList.add('show');

        }

    }

}

/* =====================================================
   PREVENT DOUBLE SUBMISSION
===================================================== */

document.getElementById('vehicleForm').addEventListener('submit', function(event) {

    const button = document.getElementById('saveButton');

    if (!this.checkValidity()) return;

    if (button.disabled) {

        event.preventDefault();

        return;

    }

    button.disabled = true;

    button.innerHTML =
        '<i class="fa-solid fa-spinner fa-spin"></i> Saving Vehicle...';

});

/* =====================================================
   MOBILE SIDEBAR
===================================================== */

const menuToggle = document.getElementById('menuToggle');

const sidebar = document.getElementById('sidebar');

const sidebarOverlay = document.getElementById('sidebarOverlay');

if (menuToggle && sidebar && sidebarOverlay) {

    menuToggle.addEventListener('click', function() {

        sidebar.classList.toggle('show');

        sidebarOverlay.classList.toggle('show');

    });

    sidebarOverlay.addEventListener('click', function() {

        sidebar.classList.remove('show');

        sidebarOverlay.classList.remove('show');

    });

    document.addEventListener('keydown', function(event) {

        if (event.key === 'Escape') {

            sidebar.classList.remove('show');

            sidebarOverlay.classList.remove('show');

        }

    });

}

</script>

</body>
</html>
