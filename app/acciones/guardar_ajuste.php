<?php
// ---------------------------------------------------------------
// Cambia un ajuste del local desde un botón de la app.
// Por ahora hay uno: desde cuándo corre el reloj de la cocina
// (desde que el garzón envía, o desde que la cocina aprieta "Preparar").
// ---------------------------------------------------------------
require_once __DIR__ . '/../includes/sesion.php';
require_once __DIR__ . '/../includes/ajustes.php';
$usuario = requerir_rol(['cocina', 'administrador']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validar_csrf();
    if (post_texto('ajuste') === 'reloj_desde_envio') {
        $nuevo = post_texto('valor') === '1';
        if (guardar_ajuste('reloj_desde_envio', $nuevo)) {
            mensaje('success', $nuevo ? 'El reloj corre desde que el garzón envía el pedido.'
                                      : 'El reloj corre desde que la cocina aprieta "Preparar".');
        } else {
            mensaje('danger', 'No se pudo guardar el ajuste. Revisa que la carpeta config permita escribir.');
        }
    }
}
redirigir(URL_BASE . '/cocina/inicio.php');
