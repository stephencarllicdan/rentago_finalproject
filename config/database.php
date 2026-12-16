
<?php

$host = "sql313.infinityfree.com";
$dbname = "if0_43655117_rentago";
$username = "if0_43655117";
$password = "qZhMgJgBLvCEnjx";

try {

    $pdo = new PDO(
        "mysql:host=$host;port=3306;dbname=$dbname;charset=utf8mb4",
        $username,
        $password,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false
        ]
    );

} catch (PDOException $e) {

    error_log(
        date('[Y-m-d H:i:s] ') .
        $e->getMessage() .
        PHP_EOL,
        3,
        __DIR__ . '/../logs/error.log'
    );

    die("Unable to connect to the database. Please try again later.");

}

?>
