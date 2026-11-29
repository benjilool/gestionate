<?php
/**
 * Mis pedidos (garzón y administrador)
 * - El garzón ve los pedidos que tomó hoy; el administrador ve los de todos.
 * - Primero los que están listos para retirar, después los que siguen en cocina.
 * - "Entregado" cierra el ciclo: listo -> entregado con sp_cambiar_estado_pedido.
 * - Se recarga sola cada 20 segundos, igual que la cocina.
 */
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/formato.php';
$usuario  = requerirRol(['administrador', 'garzon']);
$db       = obtenerConexion();
$soloMios = $usuario['rol'] === 'garzon';

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $idPedido = filter_input(INPUT_POST, 'id_pedido', FILTER_VALIDATE_INT);
    if (!validarCsrf($_POST['csrf'] ?? null)) {
        $error = 'La sesión expiró. Intenta de nuevo.';
    } elseif (!$idPedido) {
        $error = 'Acción no válida.';
    } else {
        // Un garzón solo puede entregar sus propios pedidos
        $stmt = $db->prepare('SELECT id_usuario FROM pedidos WHERE id_pedido = :id');
        $stmt->execute(['id' => $idPedido]);
        $dueno = $stmt->fetchColumn();

        if ($dueno === false || ($soloMios && (int) $dueno !== $usuario['id'])) {
            $error = 'Ese pedido no está en tu lista.';
        } else {
            try {
                // El procedimiento solo permite listo -> entregado
                $stmt = $db->prepare('CALL sp_cambiar_estado_pedido(:id, :estado)');
                $stmt->execute(['id' => $idPedido, 'estado' => 'entregado']);
                $stmt->closeCursor();
                $_SESSION['flash_mis_pedidos'] = 'Pedido #' . $idPedido . ' entregado.';
                header('Location: mis_pedidos.php');   // patrón PRG
                exit;
            } catch (PDOException $e) {
                $error = $e->getCode() === '45000' ? ($e->errorInfo[2] ?? 'No se pudo marcar como entregado.')
                                                   : 'No se pudo marcar como entregado.';
                error_log('[GestiÓnate] ' . $e->getMessage());
            }
        }
    }
}

$exito = $_SESSION['flash_mis_pedidos'] ?? '';
unset($_SESSION['flash_mis_pedidos']);

// Pedidos de hoy sin los cancelados. El total usa el precio actual del plato (igual que el cierre del día).
$sql = "SELECT p.id_pedido, p.numero_mesa, p.tipo_pedido, p.estado, p.fecha_hora_ingreso,
               u.nombre AS garzon,
               GROUP_CONCAT(CONCAT(dp.cantidad, 'x ', pl.nombre,
                            IFNULL(CONCAT(' (', dp.observaciones, ')'), ''))
                            ORDER BY dp.id_detalle SEPARATOR ' | ') AS platos,
               SUM(dp.cantidad * pl.precio) AS total
        FROM pedidos p
        JOIN usuarios u         ON u.id_usuario = p.id_usuario
        JOIN detalle_pedidos dp ON dp.id_pedido = p.id_pedido
        JOIN platos pl          ON pl.id_plato  = dp.id_plato
        WHERE DATE(p.fecha_hora_ingreso) = CURDATE()
          AND p.estado <> 'cancelado'"
     . ($soloMios ? ' AND p.id_usuario = :usuario' : '')
     . " GROUP BY p.id_pedido
        ORDER BY FIELD(p.estado, 'listo', 'en_preparacion', 'pendiente', 'entregado'),
                 p.fecha_hora_ingreso";
$stmt = $db->prepare($sql);
$stmt->execute($soloMios ? ['usuario' => $usuario['id']] : []);
$pedidos = $stmt->fetchAll();

$porRetirar = count(array_filter($pedidos, fn($p) => $p['estado'] === 'listo'));

// Texto de cada estado para el garzón
const ESTADOS = [
    'listo'          => 'Listo para retirar',
    'en_preparacion' => 'En preparación',
    'pendiente'      => 'En cola',
    'entregado'      => 'Entregado',
];

$tituloPagina  = 'Mis pedidos';
$refrescarCada = 20;
require __DIR__ . '/includes/header.php';
?>
<main class="contenedor">
    <h1><?= $soloMios ? 'Mis pedidos de hoy' : 'Pedidos de hoy' ?></h1>

    <?php if ($exito): ?><p class="aviso-ok"><?= e($exito) ?></p><?php endif; ?>
    <?php if ($error): ?><p class="alerta"><?= e($error) ?></p><?php endif; ?>

    <?php if (!$pedidos): ?>
        <section class="tarjeta">
            <p>Todavía no hay pedidos hoy.</p>
            <a class="btn btn--confirmar" href="pedido_nuevo.php">Tomar un pedido</a>
        </section>
    <?php else: ?>
        <p class="nota mis-pedidos__resumen">
            <?= $porRetirar ? $porRetirar . ' listo' . ($porRetirar > 1 ? 's' : '') . ' para retirar en el pase.' : 'Nada listo por ahora.' ?>
            La lista se actualiza sola cada 20 segundos.
        </p>

        <section class="mis-pedidos">
            <?php foreach ($pedidos as $p): ?>
                <article class="tarjeta pedido-garzon pedido-garzon--<?= e($p['estado']) ?>">
                    <header class="pedido-garzon__cab">
                        <strong><?= $p['tipo_pedido'] === 'llevar' ? 'Para llevar' : 'Mesa ' . e($p['numero_mesa']) ?></strong>
                        <span class="etiqueta etiqueta--<?= e($p['estado']) ?>"><?= e(ESTADOS[$p['estado']] ?? $p['estado']) ?></span>
                    </header>
                    <ul class="pedido-garzon__platos">
                        <?php foreach (explode(' | ', $p['platos']) as $plato): ?>
                            <li><?= e($plato) ?></li>
                        <?php endforeach; ?>
                    </ul>
                    <p class="pedido-garzon__meta">
                        Pedido <?= (int) $p['id_pedido'] ?> · <?= e(date('H:i', strtotime($p['fecha_hora_ingreso']))) ?>
                        <?php if (!$soloMios): ?> · <?= e($p['garzon']) ?><?php endif; ?>
                        · <?= e(formatoPesos($p['total'])) ?>
                    </p>
                    <?php if ($p['estado'] === 'listo'): ?>
                        <form method="post" action="mis_pedidos.php">
                            <input type="hidden" name="csrf" value="<?= e(tokenCsrf()) ?>">
                            <input type="hidden" name="id_pedido" value="<?= (int) $p['id_pedido'] ?>">
                            <button class="btn btn--grande btn--confirmar">Entregado</button>
                        </form>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        </section>
    <?php endif; ?>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>
