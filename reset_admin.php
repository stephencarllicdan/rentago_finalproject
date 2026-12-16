
<?php
require_once 'config/database.php';

$newPassword = 'Admin@12345';
$hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);

$stmt = $pdo->prepare("
    UPDATE users
    SET password = ?
    WHERE email = ?
    AND role = 'admin'
");

$stmt->execute([
    $hashedPassword,
    'admin@rentago.com'
]);

if ($stmt->rowCount() > 0) {
    echo "Admin password successfully reset!";
} else {
    echo "No account updated. Check the email and role.";
}
?>
