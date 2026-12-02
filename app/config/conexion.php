<?php
// ---------------------------------------------------------------
// Conexión a la base de datos gestionate_db.
// Estos son los datos que trae XAMPP por defecto (usuario root, sin clave).
// Si en otro computador cambian, se modifican solo aquí.
// ---------------------------------------------------------------

// Carpeta donde está la app dentro de htdocs (se usa para armar los enlaces)
define('URL_BASE', '/gestionate');

// Modo demostración: muestra en el login botones para entrar rápido con los
// usuarios de prueba (útil en la presentación). En un restaurante real va en false.
define('MODO_DEMO', true);

// Nombre del local
define('NOMBRE_LOCAL', 'Restaurante Sazón');

// --- Plan del día ---
// Cada cuántos días de atención compra este local: 1 = a diario, 3 = cada tres días,
// 6 = una vez por semana, 24 = una vez al mes. Es el valor con que abre el Plan del día.
define('CICLO_COMPRA_DIAS', 1);

// --- Mesas del local ---
// Cuántas mesas tiene el local. El garzón las ve como cuadros (tipo asientos
// de cine) al tomar un pedido. No hay tabla de mesas: basta este número.
define('CANTIDAD_MESAS', 12);

$servidor   = 'localhost';
$base_datos = 'gestionate_db';
$usuario_bd = 'root';
$clave_bd   = '';

// Hora de Chile para todo lo que muestre PHP
date_default_timezone_set('America/Santiago');

try {
    // PDO es la forma de PHP para hablar con MySQL.
    // utf8mb4 permite tildes y la ñ sin problemas.
    $pdo = new PDO(
        "mysql:host=$servidor;dbname=$base_datos;charset=utf8mb4",
        $usuario_bd,
        $clave_bd,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION, // si algo falla, avisa con un error
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,       // los resultados vienen como arreglos con nombre de columna
            PDO::ATTR_EMULATE_PREPARES   => false,                  // consultas preparadas reales (protege contra inyección SQL)
        ]
    );
} catch (PDOException $e) {
    // No mostramos el detalle técnico al usuario, solo un mensaje claro
    http_response_code(500);
    exit('No se pudo conectar a la base de datos. Revisa que MySQL esté encendido en XAMPP y que exista gestionate_db.');
}
