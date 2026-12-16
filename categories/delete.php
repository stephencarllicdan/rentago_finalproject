
<?php

require_once "../config/database.php";
require_once "../includes/functions.php";
require_once "../includes/auth.php";

// Admin access only
requireAdmin();

// Redirect helper
function categoryDeleteRedirect(): void
{
    header("Location: index.php");
    exit;
}

// Only allow POST requests
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    categoryDeleteRedirect();
}

// Validate CSRF token
$submittedToken = $_POST["csrf_token"] ?? "";

if (
    !is_string($submittedToken) ||
    empty($_SESSION["csrf_token"]) ||
    !hash_equals($_SESSION["csrf_token"], $submittedToken)
) {
    $_SESSION["category_flash"] = [
        "type" => "error",
        "message" => "Invalid request. Please refresh the page and try again."
    ];

    categoryDeleteRedirect();
}

// Validate category ID
$categoryId = filter_input(
    INPUT_POST,
    "category_id",
    FILTER_VALIDATE_INT
);

if (!$categoryId || $categoryId < 1) {

    $_SESSION["category_flash"] = [
        "type" => "error",
        "message" => "Invalid category selected."
    ];

    categoryDeleteRedirect();
}

try {

    // Check whether category exists
    $stmt = $pdo->prepare("
        SELECT category_id, category_name
        FROM categories
        WHERE category_id = :category_id
        LIMIT 1
    ");

    $stmt->execute([
        ":category_id" => $categoryId
    ]);

    $category = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$category) {

        $_SESSION["category_flash"] = [
            "type" => "error",
            "message" => "Category not found. It may have already been deleted."
        ];

        categoryDeleteRedirect();
    }

    // Check whether category is assigned to any vehicle
    $vehicleCheck = $pdo->prepare("
        SELECT COUNT(*)
        FROM vehicles
        WHERE category_id = :category_id
    ");

    $vehicleCheck->execute([
        ":category_id" => $categoryId
    ]);

    $vehicleCount = (int) $vehicleCheck->fetchColumn();

    if ($vehicleCount > 0) {

        $_SESSION["category_flash"] = [
            "type" => "error",
            "message" => "Cannot delete this category because it is assigned to "
                . $vehicleCount
                . " vehicle(s). Reassign those vehicles first."
        ];

        categoryDeleteRedirect();
    }

    // Delete category
    $delete = $pdo->prepare("
        DELETE FROM categories
        WHERE category_id = :category_id
    ");

    $delete->execute([
        ":category_id" => $categoryId
    ]);

    if ($delete->rowCount() > 0) {

        $_SESSION["category_flash"] = [
            "type" => "success",
            "message" => $category["category_name"] . " deleted successfully."
        ];

    } else {

        $_SESSION["category_flash"] = [
            "type" => "error",
            "message" => "Category was not deleted. Please try again."
        ];

    }

} catch (PDOException $e) {

    // Log database error
    error_log(
        date("[Y-m-d H:i:s] ")
        . "Category delete error: "
        . $e->getMessage()
        . PHP_EOL,
        3,
        __DIR__ . "/../logs/error.log"
    );

    // Handle foreign key constraint errors
    if ($e->getCode() === "23000") {

        $_SESSION["category_flash"] = [
            "type" => "error",
            "message" => "Cannot delete this category because it is being used by another record."
        ];

    } else {

        $_SESSION["category_flash"] = [
            "type" => "error",
            "message" => "Unable to delete category. Please try again."
        ];

    }

}

categoryDeleteRedirect();

?>
