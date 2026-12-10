
<?php

$host = "sql209.infinityfree.com";
$dbname = "if0_43637320_sitio_prueba";
$user = "if0_43637320";
$pass = "Radel1993";

try {

    $conexion = new PDO(
        "mysql:host=$host;dbname=$dbname;charset=utf8mb4",
        $user,
        $pass,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
        ]
    );

} catch (PDOException $e) {

    error_log($e->getMessage());
    exit("Error de conexión con la base de datos.");

}
?>
