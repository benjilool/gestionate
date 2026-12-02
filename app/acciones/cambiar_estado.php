<?php
// ---------------------------------------------------------------
// Cambia el estado de un pedido usando el procedimiento de la BD
// sp_cambiar_estado_pedido (que además guarda las horas reales).
// Cocina: pendiente -> en preparación -> listo.
// Garzón: listo -> entregado.
// Si el botón se apretó desde una pantalla "en vivo" (cocina o Mis pedidos),
// responde corto y la pantalla se actualiza sola, sin recargar la página.
// ---------------------------------------------------------------
require_once __DIR__ . '/../includes/sesion.php';
$usuario = requerir_rol(['cocina', 'garzon', 'administrador']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    volver($usuario);
}
validar_csrf();

// Vuelve a la página desde donde se apretó el botón (si es de esta misma app);
// si no se sabe, va al inicio del rol.
function volver(array $usuario, bool $salio_bien = false): void
{
    // Pantalla en vivo: solo se responde si salió bien o no (el aviso de error queda guardado)
    if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch') {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => $salio_bien]);
        exit;
    }
    $ruta = parse_url($_SERVER['HTTP_REFERER'] ?? '', PHP_URL_PATH);
    if (is_string($ruta) && str_starts_with($ruta, URL_BASE . '/') && !str_contains($ruta, '..')) {
        redirigir($ruta);
    }
    redirigir(inicio_por_rol($usuario['rol']));
}

$id_pedido    = (int) ($_POST['id_pedido'] ?? 0);
$nuevo_estado = post_texto('nuevo_estado');

// Qué cambios puede hacer cada rol
$permitidos = [
    'cocina'        => ['en_preparacion', 'listo'],
    'garzon'        => ['entregado'],
    'administrador' => ['en_preparacion', 'listo', 'entregado'],
];

if (!in_array($nuevo_estado, $permitidos[$usuario['rol']], true)) {
    mensaje('danger', 'Tu rol no puede hacer ese cambio.');
    volver($usuario);
}

try {
    // El procedimiento revisa que el cambio siga el orden correcto
    $cambio = $pdo->prepare('CALL sp_cambiar_estado_pedido(?, ?)');
    $cambio->execute([$id_pedido, $nuevo_estado]);
    $textos = ['en_preparacion' => 'en preparación', 'listo' => 'listo', 'entregado' => 'entregado'];
    mensaje('success', "Pedido $id_pedido marcado como {$textos[$nuevo_estado]}.");
    $salio_bien = true;
} catch (PDOException $e) {
    mensaje('danger', mensaje_error_bd($e));
}

// En una pantalla en vivo el cambio se ve al tiro: no hace falta el aviso verde
if (!empty($salio_bien) && ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch') {
    unset($_SESSION['mensaje']);
}
volver($usuario, !empty($salio_bien));
