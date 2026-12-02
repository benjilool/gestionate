<?php
// ---------------------------------------------------------------
// Avisos del garzón: responde la lista de SUS pedidos de hoy que la
// cocina ya marcó como "listo" y que todavía no entrega.
// No muestra una página: la app la consulta sola cada pocos segundos
// (ver assets/js/app.js) para avisar con sonido, vibración y un cartel.
// ---------------------------------------------------------------
require_once __DIR__ . '/../includes/sesion.php';
$usuario = requerir_rol(['garzon']);

// Solo los pedidos de este garzón (consulta preparada con su id)
$consulta = $pdo->prepare("SELECT id_pedido, numero_mesa, tipo_pedido
                           FROM pedidos
                           WHERE id_usuario = ? AND estado = 'listo'
                             AND DATE(fecha_hora_ingreso) = CURDATE()
                           ORDER BY fecha_listo");
$consulta->execute([$usuario['id_usuario']]);

$listos = [];
foreach ($consulta->fetchAll() as $p) {
    $listos[] = [
        'id'    => (int) $p['id_pedido'],
        // Texto del cartel, ya armado para mostrarlo tal cual
        'texto' => $p['tipo_pedido'] === 'llevar'
                    ? 'Pedido ' . $p['id_pedido'] . ' para llevar listo'
                    : 'Mesa ' . $p['numero_mesa'] . ' lista para retirar',
    ];
}

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
echo json_encode(['listos' => $listos], JSON_UNESCAPED_UNICODE);
