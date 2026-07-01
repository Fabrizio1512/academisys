<?php

define('DB_HOST', 'localhost');
define('DB_NAME', 'academisys');
define('DB_USER', 'root');
define('DB_PASS', '');  // En XAMPP por defecto no hay contraseña

try {
    $pdo = new PDO(
        "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4",
        DB_USER,
        DB_PASS,
        [
            // Lanza excepciones ante cualquier error SQL
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            // Devuelve filas como arrays asociativos
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            // Desactiva emulación de prepared statements (más seguro)
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]
    );
} catch (PDOException $e) {
    // nunca mostrar el error real
    error_log("Error de conexión: " . $e->getMessage());
    die(json_encode(['error' => 'Error de conexión a la base de datos.']));
}