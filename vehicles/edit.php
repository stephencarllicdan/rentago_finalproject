
<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/helpers.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

requireAdmin();

function e($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

$vehicleId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$vehicleId) {
    redirect('index.php');
    exit;
}

$errors = [];
$success = '';

/* Fetch vehicle */
$stmt = $pdo->prepare("SELECT * FROM vehicles WHERE vehicle_id = ?");
$stmt->execute([$vehicleId]);
$vehicle = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$vehicle) {
    redirect('index.php');
    exit;
}

/* Fetch categories */
$categoryStmt = $pdo->query(
    "SELECT category_id, category_name FROM categories ORDER BY category_name ASC"
);
$categories = $categoryStmt->fetchAll(PDO::FETCH_ASSOC);

/* CSRF token */
if (empty($_SESSION['vehicle_edit_csrf'])) {
    $_SESSION['vehicle_edit_csrf'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['vehicle_edit_csrf'];

/* Default values */
$fields = [
    'category_id',
    'vehicle_name',
    'brand',
    'model',
    'plate_number',
    'year',
    'transmission',
    'fuel_type',
    'seating_capacity',
    'price_per_day',
    'description',
    'status',
    'late_fee_per_hour',
    'fuel_price_per_liter',
    'engine_type',
    'engine_capacity_cc',
    'interior_color',
    'seat_material',
    'seat_configuration',
    'air_conditioning',
    'interior_features'
];

$form = [];

foreach ($fields as $field) {
    $form[$field] = $vehicle[$field] ?? '';
}

/* Handle form submission */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals($_SESSION['vehicle_edit_csrf'], $_POST['csrf_token'])
    ) {
        $errors[] = 'Invalid form request. Please refresh the page and try again.';
    }

    foreach ($fields as $field) {
        $form[$field] = trim($_POST[$field] ?? '');
    }

    /* Required fields */
    $requiredFields = [
        'category_id' => 'Category',
        'vehicle_name' => 'Vehicle name',
        'brand' => 'Brand',
        'model' => 'Model',
        'plate_number' => 'Plate number',
        'year' => 'Year',
        'transmission' => 'Transmission',
        'fuel_type' => 'Fuel type',
        'seating_capacity' => 'Seating capacity',
        'price_per_day' => 'Price per day',
        'status' => 'Status'
    ];

    foreach ($requiredFields as $field => $label) {
        if ($form[$field] === '') {
            $errors[] = $label . ' is required.';
        }
    }

    /* Category validation */
    $categoryCheck = $pdo->prepare(
        "SELECT COUNT(*) FROM categories WHERE category_id = ?"
    );
    $categoryCheck->execute([$form['category_id']]);

    if (
        $form['category_id'] !== '' &&
        !$categoryCheck->fetchColumn()
    ) {
        $errors[] = 'Please select a valid category.';
    }

    /* Year validation */
    if (
        $form['year'] !== '' &&
        (!ctype_digit($form['year']) ||
        (int)$form['year'] < 1900 ||
        (int)$form['year'] > ((int)date('Y') + 1))
    ) {
        $errors[] = 'Please enter a valid vehicle year.';
    }

    /* Seating validation */
    if (
        $form['seating_capacity'] !== '' &&
        (!ctype_digit($form['seating_capacity']) ||
        (int)$form['seating_capacity'] < 1 ||
        (int)$form['seating_capacity'] > 100)
    ) {
        $errors[] = 'Please enter a valid seating capacity.';
    }

    /* Price validation */
    if (
        $form['price_per_day'] !== '' &&
        (!is_numeric($form['price_per_day']) ||
        (float)$form['price_per_day'] < 0)
    ) {
        $errors[] = 'Invalid daily rental price.';
    }

    if (
        $form['late_fee_per_hour'] !== '' &&
        (!is_numeric($form['late_fee_per_hour']) ||
        (float)$form['late_fee_per_hour'] < 0)
    ) {
        $errors[] = 'Invalid late fee per hour.';
    }

    if (
        $form['fuel_price_per_liter'] !== '' &&
        (!is_numeric($form['fuel_price_per_liter']) ||
        (float)$form['fuel_price_per_liter'] < 0)
    ) {
        $errors[] = 'Invalid fuel price per liter.';
    }

    if (
        $form['engine_capacity_cc'] !== '' &&
        (!ctype_digit($form['engine_capacity_cc']) ||
        (int)$form['engine_capacity_cc'] < 0)
    ) {
        $errors[] = 'Invalid engine capacity.';
    }

    $allowedTransmissions = ['Automatic', 'Manual'];
    $allowedStatuses = ['Available', 'Rented', 'Maintenance'];

    if (
        $form['transmission'] !== '' &&
        !in_array($form['transmission'], $allowedTransmissions, true)
    ) {
        $errors[] = 'Invalid transmission type.';
    }

    if (
        $form['status'] !== '' &&
        !in_array($form['status'], $allowedStatuses, true)
    ) {
        $errors[] = 'Invalid vehicle status.';
    }

    /* Duplicate plate number */
    if ($form['plate_number'] !== '') {
        $plateCheck = $pdo->prepare(
            "SELECT COUNT(*) FROM vehicles
             WHERE plate_number = ?
             AND vehicle_id != ?"
        );

        $plateCheck->execute([
            $form['plate_number'],
            $vehicleId
        ]);

        if ($plateCheck->fetchColumn() > 0) {
            $errors[] = 'Plate number already exists.';
        }
    }

    /* Image upload */
    $newImage = $vehicle['image'] ?? '';
    $uploadedImagePath = null;

    if (
        isset($_FILES['image']) &&
        $_FILES['image']['error'] !== UPLOAD_ERR_NO_FILE
    ) {
        if ($_FILES['image']['error'] !== UPLOAD_ERR_OK) {
            $errors[] = 'Image upload failed.';
        } elseif ($_FILES['image']['size'] > 5 * 1024 * 1024) {
            $errors[] = 'Image must not exceed 5MB.';
        } else {
            $tmpFile = $_FILES['image']['tmp_name'];
            $imageInfo = @getimagesize($tmpFile);

            $allowedMimeTypes = [
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/webp' => 'webp'
            ];

            $mimeType = $imageInfo['mime'] ?? '';

            if (!$imageInfo || !isset($allowedMimeTypes[$mimeType])) {
                $errors[] = 'Only JPG, PNG, and WEBP images are allowed.';
            } else {
                $uploadDirectory = __DIR__ . '/../uploads/';

                if (!is_dir($uploadDirectory)) {
                    mkdir($uploadDirectory, 0755, true);
                }

                if (!is_writable($uploadDirectory)) {
                    $errors[] = 'The uploads folder is not writable.';
                } else {
                    $extension = $allowedMimeTypes[$mimeType];

                    $fileName = 'vehicle_' . $vehicleId . '_' .
                        bin2hex(random_bytes(8)) . '.' . $extension;

                    $destination = $uploadDirectory . $fileName;

                    if (move_uploaded_file($tmpFile, $destination)) {
                        $newImage = $fileName;
                        $uploadedImagePath = $destination;
                    } else {
                        $errors[] = 'Unable to save uploaded image.';
                    }
                }
            }
        }
    }

    /* Save changes */
    if (empty($errors)) {
        try {
            $pdo->beginTransaction();

            $sql = "UPDATE vehicles SET
                category_id = :category_id,
                vehicle_name = :vehicle_name,
                brand = :brand,
                model = :model,
                plate_number = :plate_number,
                year = :year,
                transmission = :transmission,
                fuel_type = :fuel_type,
                seating_capacity = :seating_capacity,
                price_per_day = :price_per_day,
                description = :description,
                status = :status,
                image = :image,
                late_fee_per_hour = :late_fee_per_hour,
                fuel_price_per_liter = :fuel_price_per_liter,
                engine_type = :engine_type,
                engine_capacity_cc = :engine_capacity_cc,
                interior_color = :interior_color,
                seat_material = :seat_material,
                seat_configuration = :seat_configuration,
                air_conditioning = :air_conditioning,
                interior_features = :interior_features
                WHERE vehicle_id = :vehicle_id";

            $update = $pdo->prepare($sql);

            $update->execute([
                ':category_id' => (int)$form['category_id'],
                ':vehicle_name' => $form['vehicle_name'],
                ':brand' => $form['brand'],
                ':model' => $form['model'],
                ':plate_number' => strtoupper($form['plate_number']),
                ':year' => (int)$form['year'],
                ':transmission' => $form['transmission'],
                ':fuel_type' => $form['fuel_type'],
                ':seating_capacity' => (int)$form['seating_capacity'],
                ':price_per_day' => (float)$form['price_per_day'],
                ':description' => $form['description'],
                ':status' => $form['status'],
                ':image' => $newImage,
                ':late_fee_per_hour' => $form['late_fee_per_hour'] === ''
                    ? 0 : (float)$form['late_fee_per_hour'],
                ':fuel_price_per_liter' => $form['fuel_price_per_liter'] === ''
                    ? 0 : (float)$form['fuel_price_per_liter'],
                ':engine_type' => $form['engine_type'],
                ':engine_capacity_cc' => $form['engine_capacity_cc'] === ''
                    ? null : (int)$form['engine_capacity_cc'],
                ':interior_color' => $form['interior_color'],
                ':seat_material' => $form['seat_material'],
                ':seat_configuration' => $form['seat_configuration'],
                ':air_conditioning' => $form['air_conditioning'],
                ':interior_features' => $form['interior_features'],
                ':vehicle_id' => $vehicleId
            ]);

            $pdo->commit();

            /* Remove old image after successful update */
            if (
                $uploadedImagePath &&
                !empty($vehicle['image']) &&
                $vehicle['image'] !== $newImage
            ) {
                $oldImagePath = __DIR__ . '/../uploads/' . basename($vehicle['image']);

                if (is_file($oldImagePath)) {
                    @unlink($oldImagePath);
                }
            }

            $_SESSION['vehicle_edit_csrf'] = bin2hex(random_bytes(32));

            redirect('index.php');
            exit;

        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            if ($uploadedImagePath && is_file($uploadedImagePath)) {
                @unlink($uploadedImagePath);
            }

            error_log('Vehicle update error: ' . $exception->getMessage());

            $errors[] = 'Unable to update vehicle. Please check your database fields and try again.';
        }
    }
}

/* Sidebar user information */
$user = [
    'full_name' => $_SESSION['full_name'] ?? 'Administrator',
    'role' => $_SESSION['role'] ?? 'admin'
];

$currentImage = $vehicle['image'] ?? '';
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Vehicle | RentaGo</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="../assets/js/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

    <style>
        :root {
            --gold: #d9ad58;
            --gold-light: #f0cc82;
            --dark: #101010;
            --panel: #191919;
            --panel-light: #202020;
            --border: rgba(255,255,255,.09);
            --muted: #a1a1a1;
            --white: #f7f7f7;
            --danger: #ef6464;
        }

        /* Consistent typography across the entire page */
        html,
        body,
        body *,
        input,
        select,
        textarea,
        button {
            font-family: 'Manrope', sans-serif !important;
            box-sizing: border-box;
        }

        /* Preserve Font Awesome icon font */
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

        body {
            margin: 0;
            background: var(--dark);
            color: var(--white);
            font-size: 14px;
            line-height: 1.6;
        }

        .edit-page {
            margin-left: 250px;
            width: calc(100% - 250px);
            min-height: 100vh;
            padding: 34px;
        }

        .page-container {
            max-width: 1250px;
            margin: 0 auto;
        }

        .page-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 20px;
            margin-bottom: 28px;
        }

        .heading-label {
            color: var(--gold);
            text-transform: uppercase;
            font-size: 11px;
            font-weight: 800;
            letter-spacing: 2px;
            margin-bottom: 7px;
        }

        .page-heading h1 {
            font-size: 29px;
            font-weight: 800;
            line-height: 1.25;
            margin: 0;
            letter-spacing: -.8px;
        }

        .page-heading p {
            color: var(--muted);
            font-size: 13px;
            margin: 8px 0 0;
            font-weight: 500;
        }

        .back-button {
            display: inline-flex;
            align-items: center;
            gap: 9px;
            text-decoration: none;
            color: var(--white);
            background: #242424;
            border: 1px solid var(--border);
            border-radius: 9px;
            padding: 11px 17px;
            font-size: 12px;
            font-weight: 700;
            transition: .2s ease;
        }

        .back-button:hover {
            border-color: var(--gold);
            color: var(--gold);
        }

        .form-card {
            background: var(--panel);
            border: 1px solid var(--border);
            border-radius: 15px;
            padding: 27px;
            margin-bottom: 22px;
        }

        .section-heading {
            display: flex;
            align-items: center;
            gap: 13px;
            padding-bottom: 19px;
            margin-bottom: 22px;
            border-bottom: 1px solid var(--border);
        }

        .section-icon {
            width: 40px;
            height: 40px;
            display: flex;
            justify-content: center;
            align-items: center;
            border-radius: 10px;
            background: rgba(217,173,88,.12);
            color: var(--gold);
            font-size: 16px;
        }

        .section-heading h2 {
            margin: 0;
            font-size: 15px;
            font-weight: 800;
        }

        .section-heading p {
            color: var(--muted);
            margin: 3px 0 0;
            font-size: 11px;
            font-weight: 500;
        }

        .form-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 19px 22px;
        }

        .form-group {
            min-width: 0;
        }

        .form-group.full {
            grid-column: 1 / -1;
        }

        .form-group label {
            display: block;
            color: #dedede;
            font-size: 11px;
            font-weight: 800;
            letter-spacing: .35px;
            margin-bottom: 8px;
        }

        .required {
            color: var(--gold);
        }

        .form-control {
            width: 100%;
            min-height: 46px;
            border: 1px solid #373737;
            outline: none;
            border-radius: 8px;
            padding: 11px 13px;
            background: #111;
            color: #f5f5f5;
            font-size: 12px;
            font-weight: 600;
            transition: .2s ease;
        }

        .form-control::placeholder {
            color: #707070;
            font-weight: 500;
        }

        .form-control:focus {
            border-color: var(--gold);
            box-shadow: 0 0 0 3px rgba(217,173,88,.10);
        }

        select.form-control {
            cursor: pointer;
            color-scheme: dark;
        }

        textarea.form-control {
            min-height: 110px;
            resize: vertical;
            line-height: 1.7;
        }

        .image-layout {
            display: grid;
            grid-template-columns: 220px 1fr;
            gap: 24px;
            align-items: center;
        }

        .image-preview {
            width: 100%;
            height: 150px;
            border-radius: 11px;
            border: 1px solid var(--border);
            background: #111;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
        }

        .image-preview img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .image-placeholder {
            color: #777;
            text-align: center;
            font-size: 12px;
        }

        .image-placeholder i {
            display: block;
            font-size: 30px;
            margin-bottom: 9px;
            color: var(--gold);
        }

        .image-help {
            font-size: 11px;
            color: var(--muted);
            margin-top: 9px;
        }

        .alert {
            border-radius: 9px;
            padding: 14px 17px;
            margin-bottom: 20px;
            font-size: 12px;
            font-weight: 600;
        }

        .alert-error {
            background: rgba(239,100,100,.10);
            border: 1px solid rgba(239,100,100,.25);
            color: #ff9c9c;
        }

        .alert-error ul {
            margin: 8px 0 0;
            padding-left: 20px;
        }

        .form-actions {
            display: flex;
            justify-content: flex-end;
            gap: 12px;
            margin-top: 25px;
        }

        .btn {
            display: inline-flex;
            justify-content: center;
            align-items: center;
            gap: 9px;
            min-height: 45px;
            border-radius: 8px;
            padding: 11px 20px;
            border: 1px solid transparent;
            cursor: pointer;
            text-decoration: none;
            font-size: 12px;
            font-weight: 800;
            transition: .2s ease;
        }

        .btn-primary {
            background: var(--gold);
            color: #17120a;
        }

        .btn-primary:hover {
            background: var(--gold-light);
            transform: translateY(-1px);
        }

        .btn-secondary {
            color: #ddd;
            background: #292929;
            border-color: var(--border);
        }

        .btn-secondary:hover {
            border-color: var(--gold);
            color: var(--gold);
        }

        .form-note {
            color: var(--muted);
            font-size: 11px;
            margin-top: 15px;
        }

        @media (max-width: 1000px) {
            .edit-page {
                padding: 25px;
            }
        }

        @media (max-width: 768px) {
            .edit-page {
                margin-left: 0;
                width: 100%;
                padding: 20px 15px;
            }

            .page-heading {
                align-items: flex-start;
                flex-direction: column;
            }

            .form-card {
                padding: 19px;
            }

            .image-layout {
                grid-template-columns: 1fr;
            }

            .image-preview {
                max-width: 300px;
            }
        }

        @media (max-width: 520px) {
            .form-grid {
                grid-template-columns: 1fr;
            }

            .form-group.full {
                grid-column: auto;
            }

            .page-heading h1 {
                font-size: 24px;
            }

            .form-actions {
                flex-direction: column-reverse;
            }

            .form-actions .btn {
                width: 100%;
            }
        }
    </style>
</head>

<body>

<?php
$sidebarPath = __DIR__ . '/../includes/sidebar.php';

if (file_exists($sidebarPath)) {
    require_once $sidebarPath;
}
?>

<main class="edit-page">
    <div class="page-container">

        <div class="page-heading">
            <div>
                <div class="heading-label">Vehicle Management</div>
                <h1>Edit Vehicle</h1>
                <p>Update vehicle information, specifications, and rental details.</p>
            </div>

            <a href="index.php" class="back-button">
                <i class="fa-solid fa-arrow-left"></i>
                Back to Vehicles
            </a>
        </div>

        <?php if (!empty($errors)): ?>
            <div class="alert alert-error">
                <strong>
                    <i class="fa-solid fa-circle-exclamation"></i>
                    Please check the following:
                </strong>
                <ul>
                    <?php foreach ($errors as $error): ?>
                        <li><?= e($error) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form method="POST" enctype="multipart/form-data">

            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">

            <!-- BASIC INFORMATION -->
            <section class="form-card">
                <div class="section-heading">
                    <div class="section-icon">
                        <i class="fa-solid fa-car"></i>
                    </div>
                    <div>
                        <h2>Basic Vehicle Information</h2>
                        <p>General information about the vehicle.</p>
                    </div>
                </div>

                <div class="form-grid">

                    <div class="form-group">
                        <label>Vehicle Name <span class="required">*</span></label>
                        <input class="form-control" type="text" name="vehicle_name"
                            value="<?= e($form['vehicle_name']) ?>" required>
                    </div>

                    <div class="form-group">
                        <label>Category <span class="required">*</span></label>
                        <select class="form-control" name="category_id" required>
                            <option value="">Select Category</option>
                            <?php foreach ($categories as $category): ?>
                                <option value="<?= e($category['category_id']) ?>"
                                    <?= (string)$form['category_id'] === (string)$category['category_id'] ? 'selected' : '' ?>>
                                    <?= e($category['category_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label>Brand <span class="required">*</span></label>
                        <input class="form-control" type="text" name="brand"
                            value="<?= e($form['brand']) ?>" required>
                    </div>

                    <div class="form-group">
                        <label>Model <span class="required">*</span></label>
                        <input class="form-control" type="text" name="model"
                            value="<?= e($form['model']) ?>" required>
                    </div>

                    <div class="form-group">
                        <label>Plate Number <span class="required">*</span></label>
                        <input class="form-control" type="text" name="plate_number"
                            value="<?= e($form['plate_number']) ?>" required>
                    </div>

                    <div class="form-group">
                        <label>Year <span class="required">*</span></label>
                        <input class="form-control" type="number" name="year"
                            min="1900" max="<?= date('Y') + 1 ?>"
                            value="<?= e($form['year']) ?>" required>
                    </div>

                    <div class="form-group">
                        <label>Transmission <span class="required">*</span></label>
                        <select class="form-control" name="transmission" required>
                            <option value="">Select Transmission</option>
                            <option value="Automatic" <?= $form['transmission'] === 'Automatic' ? 'selected' : '' ?>>Automatic</option>
                            <option value="Manual" <?= $form['transmission'] === 'Manual' ? 'selected' : '' ?>>Manual</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label>Fuel Type <span class="required">*</span></label>
                        <select class="form-control" name="fuel_type" required>
                            <option value="">Select Fuel Type</option>
                            <?php foreach (['Gasoline', 'Diesel', 'Electric', 'Hybrid'] as $fuel): ?>
                                <option value="<?= e($fuel) ?>"
                                    <?= $form['fuel_type'] === $fuel ? 'selected' : '' ?>>
                                    <?= e($fuel) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label>Seating Capacity <span class="required">*</span></label>
                        <input class="form-control" type="number" name="seating_capacity"
                            min="1" value="<?= e($form['seating_capacity']) ?>" required>
                    </div>

                    <div class="form-group">
                        <label>Vehicle Status <span class="required">*</span></label>
                        <select class="form-control" name="status" required>
                            <?php foreach (['Available', 'Rented', 'Maintenance'] as $status): ?>
                                <option value="<?= e($status) ?>"
                                    <?= $form['status'] === $status ? 'selected' : '' ?>>
                                    <?= e($status) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group full">
                        <label>Description</label>
                        <textarea class="form-control" name="description"
                            placeholder="Enter vehicle description..."><?= e($form['description']) ?></textarea>
                    </div>

                </div>
            </section>

            <!-- RENTAL INFORMATION -->
            <section class="form-card">
                <div class="section-heading">
                    <div class="section-icon">
                        <i class="fa-solid fa-money-bill-wave"></i>
                    </div>
                    <div>
                        <h2>Rental and Pricing Information</h2>
                        <p>Set the rental price and additional charges.</p>
                    </div>
                </div>

                <div class="form-grid">
                    <div class="form-group">
                        <label>Price Per Day (₱) <span class="required">*</span></label>
                        <input class="form-control" type="number" step="0.01"
                            min="0" name="price_per_day"
                            value="<?= e($form['price_per_day']) ?>" required>
                    </div>

                    <div class="form-group">
                        <label>Late Fee Per Hour (₱)</label>
                        <input class="form-control" type="number" step="0.01"
                            min="0" name="late_fee_per_hour"
                            value="<?= e($form['late_fee_per_hour']) ?>">
                    </div>

                    <div class="form-group">
                        <label>Fuel Price Per Liter (₱)</label>
                        <input class="form-control" type="number" step="0.01"
                            min="0" name="fuel_price_per_liter"
                            value="<?= e($form['fuel_price_per_liter']) ?>">
                    </div>
                </div>
            </section>

            <!-- ENGINE INFORMATION -->
            <section class="form-card">
                <div class="section-heading">
                    <div class="section-icon">
                        <i class="fa-solid fa-gears"></i>
                    </div>
                    <div>
                        <h2>Engine Specifications</h2>
                        <p>Technical information about the vehicle.</p>
                    </div>
                </div>

                <div class="form-grid">
                    <div class="form-group">
                        <label>Engine Type</label>
                        <input class="form-control" type="text" name="engine_type"
                            value="<?= e($form['engine_type']) ?>"
                            placeholder="Example: 4-Cylinder">
                    </div>

                    <div class="form-group">
                        <label>Engine Capacity (CC)</label>
                        <input class="form-control" type="number" min="0"
                            name="engine_capacity_cc"
                            value="<?= e($form['engine_capacity_cc']) ?>"
                            placeholder="Example: 1500">
                    </div>
                </div>
            </section>

            <!-- INTERIOR INFORMATION -->
            <section class="form-card">
                <div class="section-heading">
                    <div class="section-icon">
                        <i class="fa-solid fa-couch"></i>
                    </div>
                    <div>
                        <h2>Interior and Comfort</h2>
                        <p>Interior features and passenger comfort details.</p>
                    </div>
                </div>

                <div class="form-grid">
                    <div class="form-group">
                        <label>Interior Color</label>
                        <input class="form-control" type="text" name="interior_color"
                            value="<?= e($form['interior_color']) ?>">
                    </div>

                    <div class="form-group">
                        <label>Seat Material</label>
                        <input class="form-control" type="text" name="seat_material"
                            value="<?= e($form['seat_material']) ?>">
                    </div>

                    <div class="form-group">
                        <label>Seat Configuration</label>
                        <input class="form-control" type="text" name="seat_configuration"
                            value="<?= e($form['seat_configuration']) ?>"
                            placeholder="Example: 2-3-3">
                    </div>

                    <div class="form-group">
                        <label>Air Conditioning</label>
                        <select class="form-control" name="air_conditioning">
                            <option value="">Select Option</option>
                            <option value="Yes" <?= $form['air_conditioning'] === 'Yes' ? 'selected' : '' ?>>Yes</option>
                            <option value="No" <?= $form['air_conditioning'] === 'No' ? 'selected' : '' ?>>No</option>
                        </select>
                    </div>

                    <div class="form-group full">
                        <label>Interior Features</label>
                        <textarea class="form-control" name="interior_features"
                            placeholder="Example: Touchscreen display, Bluetooth, USB ports..."><?= e($form['interior_features']) ?></textarea>
                    </div>
                </div>
            </section>

            <!-- VEHICLE IMAGE -->
            <section class="form-card">
                <div class="section-heading">
                    <div class="section-icon">
                        <i class="fa-solid fa-image"></i>
                    </div>
                    <div>
                        <h2>Vehicle Image</h2>
                        <p>Update the displayed photo of your vehicle.</p>
                    </div>
                </div>

                <div class="image-layout">
                    <div class="image-preview" id="imagePreview">
                        <?php if (!empty($currentImage)): ?>
                            <img src="../uploads/<?= e(basename($currentImage)) ?>"
                                alt="Vehicle Image">
                        <?php else: ?>
                            <div class="image-placeholder">
                                <i class="fa-solid fa-car"></i>
                                No image available
                            </div>
                        <?php endif; ?>
                    </div>

                    <div>
                        <div class="form-group">
                            <label>Choose New Vehicle Image</label>
                            <input class="form-control" type="file" name="image"
                                id="imageInput" accept=".jpg,.jpeg,.png,.webp">
                        </div>

                        <p class="image-help">
                            Accepted formats: JPG, PNG, WEBP. Maximum file size: 5MB.
                            Leave this blank to keep the current image.
                        </p>
                    </div>
                </div>
            </section>

            <div class="form-actions">
                <a href="index.php" class="btn btn-secondary">
                    Cancel
                </a>

                <button type="submit" class="btn btn-primary">
                    <i class="fa-solid fa-floppy-disk"></i>
                    Save Changes
                </button>
            </div>

            <p class="form-note">
                <i class="fa-solid fa-lock"></i>
                Vehicle information is managed securely by the administrator.
            </p>

        </form>
    </div>
</main>

<script>
document.getElementById('imageInput').addEventListener('change', function (event) {
    const file = event.target.files[0];

    if (!file) return;

    const preview = document.getElementById('imagePreview');
    const reader = new FileReader();

    reader.onload = function (e) {
        preview.innerHTML = '';

        const image = document.createElement('img');
        image.src = e.target.result;
        image.alt = 'New vehicle image preview';

        preview.appendChild(image);
    };

    reader.readAsDataURL(file);
});
</script>

</body>
</html>
