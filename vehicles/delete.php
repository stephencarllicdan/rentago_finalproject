
<?php

require_once "../config/database.php";
require_once "../includes/functions.php";
require_once "../includes/auth.php";
require_once "helpers.php";

requireAdmin();


// Only allow POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect("index.php");
}


// Verify CSRF Token
verifyVehicleCsrf();


// Validate Vehicle ID
$id = filter_input(INPUT_POST, 'vehicle_id', FILTER_VALIDATE_INT);

if (!$id || $id < 1) {
    vehicleFlash("Invalid vehicle selected.", "error");
    redirect("index.php");
}


try {

    // Get vehicle information before deleting
    $stmt = $pdo->prepare("
        SELECT vehicle_id, vehicle_name, image
        FROM vehicles
        WHERE vehicle_id = ?
        LIMIT 1
    ");

    $stmt->execute([$id]);
    $vehicle = $stmt->fetch(PDO::FETCH_ASSOC);


    // Check if vehicle exists
    if (!$vehicle) {
        vehicleFlash("Vehicle not found.", "error");
        redirect("index.php");
    }


    // Delete vehicle record
    $delete = $pdo->prepare("
        DELETE FROM vehicles
        WHERE vehicle_id = ?
    ");

    $delete->execute([$id]);


    // Delete uploaded image only after successful database deletion
    if (!empty($vehicle['image'])) {
        deleteVehicleImage($vehicle['image']);
    }


    // Success message
    vehicleFlash(
        $vehicle['vehicle_name'] . " has been deleted successfully!",
        "success"
    );


} catch (PDOException $e) {

    // Save error details in log file
    error_log(
        date('[Y-m-d H:i:s] ') . $e->getMessage() . PHP_EOL,
        3,
        __DIR__ . '/../logs/error.log'
    );


    // Handle foreign key constraint errors
    if ($e->getCode() === '23000') {

        vehicleFlash(
            "This vehicle cannot be deleted because it has existing booking records.",
            "error"
        );

    } else {

        vehicleFlash(
            "Unable to delete vehicle. Please try again.",
            "error"
        );

    }

}


// Return to Vehicle Inventory
redirect("index.php");

?>
