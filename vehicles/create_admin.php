
<?php
require_once "config/database.php";

$fullName = "RentaGo Administrator";
$email = "admin@rentago.com";
$password = "Admin12345";
$phone = "09123456789";

try {
    $check = $pdo->prepare("SELECT user_id FROM users WHERE email = ?");
    $check->execute([$email]);

    if ($check->fetch()) {
        die("Admin account already exists.");
    }

    $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

    $sql = "INSERT INTO users
            (full_name, email, password, phone, role)
            VALUES (?, ?, ?, ?, 'admin')";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        $fullName,
        $email,
        $hashedPassword,
        $phone
    ]);

    echo "Admin account created successfully!";
} catch (PDOException $e) {
    error_log($e->getMessage(), 3, __DIR__ . "/logs/error.log");
    echo "Unable to create admin account.";
}
?>
