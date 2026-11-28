<?php
/**
 * Cierre del día (solo administrador)
 * - Resumen: pedidos del día, total vendido, platos agotados y mermas.
 * - Vendido contra preparado por ingrediente, como balance del día:
 *   al inicio + preparado + comprado − vendido − merma = sobra (stock actual).
 * - Tiempos: minutos reales contra estimados de los pedidos listos hoy.
 * - Registrar merma con sp_registrar_merma (resta stock y puede agotar platos).
 * "Hoy" es CURDATE() de MySQL, la misma hora con la que se guardan los movimientos.
 */
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/formato.php';
$usuario = requerirRol(['administrador']);
$db = obtenerConexion();

const MAX_MERMA = 9999;
const MAX_DETALLE = 200;   // motivo + detalle caben en movimientos_inventario.motivo (255)
const MOTIVOS_MERMA = ['Sobrante del día', 'Se quemó', 'Vencido'];

/** Nombres de los platos agotados ahora (para saber cuáles agotó una merma). */
function platosAgotados(PDO $db): array
{
    return $db->query("SELECT nombre FROM platos WHERE estado = 'agotado' ORDER BY nombre")
              ->fetchAll(PDO::FETCH_COLUMN);
}

$ingredientes = $db->query('SELECT id_ingrediente, nombre, unidad_medida, stock_actual
                            FROM ingredientes ORDER BY nombre')->fetchAll();
$ingredientesPorId = array_column($ingredientes, null, 'id_ingrediente');

// ---------------------------------------------------------------------
// Registrar merma (POST)
// ---------------------------------------------------------------------
$idIngrediente = 0;
$cantidadTexto = '';
$motivo        = MOTIVOS_MERMA[0];
$detalle       = '';
$error         = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $idIngrediente = filter_input(INPUT_POST, 'id_ingrediente', FILTER_VALIDATE_INT) ?: 0;
    $cantidadTexto = trim((string) filter_input(INPUT_POST, 'cantidad'));
    $motivo        = (string) filter_input(INPUT_POST, 'motivo');
    $detalle       = trim((string) filter_input(INPUT_POST, 'detalle'));
    $cantidad      = leerDecimal($cantidadTexto) ?? 0;

    if (!validarCsrf($_POST['csrf'] ?? null)) {
        $error = 'La sesión expiró. Intenta de nuevo.';
    } elseif (!isset($ingredientesPorId[$idIngrediente])) {
        $error = 'Elige un ingrediente.';
    } elseif ($cantidad <= 0 || $cantidad > MAX_MERMA) {
        $error = 'La cantidad debe ser un número mayor que 0 (ej: 0,5).';
    } elseif (!in_array($motivo, MOTIVOS_MERMA, true)) {
        $error = 'Elige el motivo de la merma.';
    } else {
        $textoMotivo = $detalle === '' ? $motivo : $motivo . ' · ' . mb_substr($detalle, 0, MAX_DETALLE);
        $agotadosAntes = platosAgotados($db);
        try {
            // El procedimiento no abre transacción: la abrimos aquí para que su
            // FOR UPDATE bloquee el stock hasta el commit
            $db->beginTransaction();
            $stmt = $db->prepare('CALL sp_registrar_merma(:ingrediente, :cantidad, :usuario, :motivo)');
            $stmt->execute([
                'ingrediente' => $idIngrediente,
                'cantidad'    => $cantidad,
                'usuario'     => $usuario['id'],
                'motivo'      => $textoMotivo,
            ]);
            $stmt->closeCursor();
            $db->commit();

            $ing = $ingredientesPorId[$idIngrediente];
            $aviso = 'Merma registrada: ' . formatoCantidad($cantidad) . ' ' . unidadCorta($ing['unidad_medida'])
                   . ' de ' . $ing['nombre'] . '.';
            // Avisar si la merma dejó platos sin stock suficiente
            $nuevosAgotados = array_diff(platosAgotados($db), $agotadosAntes);
            if ($nuevosAgotados) {
                $aviso .= ' Quedó agotado: ' . implode(', ', $nuevosAgotados) . '.';
            }
            $_SESSION['flash_cierre'] = $aviso;
            header('Location: cierre_dia.php');   // patrón PRG: recargar no repite la merma
            exit;
        } catch (PDOException $ex) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            // 45000 = regla de negocio (ej. "La merma supera el stock de ...")
            $error = $ex->getCode() === '45000' ? ($ex->errorInfo[2] ?? 'No se pudo registrar la merma.')
                                                : 'No se pudo registrar la merma. Intenta de nuevo.';
            error_log('[GestiÓnate] ' . $ex->getMessage());
        }
    }
}

$exito = $_SESSION['flash_cierre'] ?? '';
unset($_SESSION['flash_cierre']);

// ---------------------------------------------------------------------
// 1. Resumen del día (los pedidos cancelados no cuentan como venta)
// ---------------------------------------------------------------------
$hoy = $db->query('SELECT CURDATE()')->fetchColumn();

$pedidosHoy = (int) $db->query(
    "SELECT COUNT(*) FROM pedidos
     WHERE DATE(fecha_hora_ingreso) = CURDATE() AND estado <> 'cancelado'"
)->fetchColumn();

// Precio actual del plato: detalle_pedidos no guarda el precio de la venta (ver CLAUDE.md)
$totalVendido = (int) $db->query(
    "SELECT COALESCE(SUM(dp.cantidad * pl.precio), 0)
     FROM pedidos p
     JOIN detalle_pedidos dp ON dp.id_pedido = p.id_pedido
     JOIN platos pl          ON pl.id_plato  = dp.id_plato
     WHERE DATE(p.fecha_hora_ingreso) = CURDATE() AND p.estado <> 'cancelado'"
)->fetchColumn();

$agotados = platosAgotados($db);

// ---------------------------------------------------------------------
// 2. Vendido contra preparado, por ingrediente
// Las entradas se separan por motivo: inventario.php guarda "Preparación del día"
// o "Compra" (con " · detalle" opcional). Todo lo que no es preparación cuenta como compra.
// ---------------------------------------------------------------------
$balance = $db->query(
    "SELECT i.nombre, i.unidad_medida, i.stock_actual,
            COALESCE(SUM(CASE WHEN m.tipo = 'entrada' AND m.motivo LIKE 'Preparación del día%'
                              THEN m.cantidad END), 0) AS preparado,
            COALESCE(SUM(CASE WHEN m.tipo = 'entrada' AND (m.motivo IS NULL OR m.motivo NOT LIKE 'Preparación del día%')
                              THEN m.cantidad END), 0) AS comprado,
            COALESCE(SUM(CASE WHEN m.tipo = 'salida_venta' THEN m.cantidad END), 0) AS vendido,
            COALESCE(SUM(CASE WHEN m.tipo = 'merma' THEN m.cantidad END), 0) AS merma
     FROM ingredientes i
     LEFT JOIN movimientos_inventario m
            ON m.id_ingrediente = i.id_ingrediente AND DATE(m.fecha) = CURDATE()
     GROUP BY i.id_ingrediente, i.nombre, i.unidad_medida, i.stock_actual
     ORDER BY i.nombre"
)->fetchAll();

foreach ($balance as &$fila) {
    // Stock con que partió el día, despejado del balance (no hay ajustes en el sistema).
    // round() quita el error de los decimales y "?: 0.0" evita que se muestre "-0".
    $fila['inicio'] = round($fila['stock_actual'] - $fila['preparado'] - $fila['comprado']
                            + $fila['vendido'] + $fila['merma'], 2) ?: 0.0;
    $fila['con_movimiento'] = $fila['preparado'] + $fila['comprado'] + $fila['vendido'] + $fila['merma'] > 0;
}
unset($fila);

// ---------------------------------------------------------------------
// 3. Tiempos del día: pedidos que quedaron listos hoy
// ---------------------------------------------------------------------
$tiempos = $db->query(
    "SELECT t.id_pedido, t.minutos_estimados, t.minutos_reales, p.numero_mesa, p.tipo_pedido
     FROM vista_tiempos_preparacion t
     JOIN pedidos p ON p.id_pedido = t.id_pedido
     WHERE DATE(p.fecha_listo) = CURDATE()
     ORDER BY p.fecha_listo"
)->fetchAll();

$listosHoy    = count($tiempos);
$promReal     = $listosHoy ? array_sum(array_column($tiempos, 'minutos_reales')) / $listosHoy : 0;
$promEstimado = $listosHoy ? array_sum(array_column($tiempos, 'minutos_estimados')) / $listosHoy : 0;
$atrasados    = count(array_filter($tiempos, fn($t) => $t['minutos_reales'] > $t['minutos_estimados']));

// ---------------------------------------------------------------------
// 4. Mermas del día
// ---------------------------------------------------------------------
$mermas = $db->query(
    "SELECT m.fecha, m.cantidad, m.stock_resultante, m.motivo,
            i.nombre AS ingrediente, i.unidad_medida, u.nombre AS usuario
     FROM movimientos_inventario m
     JOIN ingredientes i ON i.id_ingrediente = m.id_ingrediente
     JOIN usuarios u     ON u.id_usuario     = m.id_usuario
     WHERE m.tipo = 'merma' AND DATE(m.fecha) = CURDATE()
     ORDER BY m.fecha DESC, m.id_movimiento DESC"
)->fetchAll();

$diasSemana = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];
$fechaTexto = $diasSemana[(int) date('w', strtotime($hoy))] . ' ' . date('d/m/Y', strtotime($hoy));

$tituloPagina = 'Cierre del día';
require __DIR__ . '/includes/header.php';
?>
<main class="contenedor">
    <h1>Cierre del <?= e($fechaTexto) ?></h1>

    <?php if ($exito): ?><p class="aviso-ok"><?= e($exito) ?></p><?php endif; ?>
    <?php if ($error): ?><p class="alerta"><?= e($error) ?></p><?php endif; ?>

    <section class="resumen">
        <div class="tarjeta dato">
            <span class="dato__num"><?= $pedidosHoy ?></span>
            <span class="dato__txt">pedidos del día</span>
        </div>
        <div class="tarjeta dato">
            <span class="dato__num"><?= e(formatoPesos($totalVendido)) ?></span>
            <span class="dato__txt">vendido (precio actual de cada plato)</span>
        </div>
        <div class="tarjeta dato <?= $agotados ? 'dato--alerta' : '' ?>">
            <span class="dato__num"><?= count($agotados) ?></span>
            <span class="dato__txt">platos agotados</span>
        </div>
        <div class="tarjeta dato">
            <span class="dato__num"><?= count($mermas) ?></span>
            <span class="dato__txt">mermas registradas</span>
        </div>
    </section>

    <?php if ($agotados): ?>
        <p class="alerta">Agotados: <?= e(implode(', ', $agotados)) ?>.</p>
    <?php endif; ?>

    <section class="tarjeta">
        <h2>Tiempos de preparación de hoy</h2>
        <?php if (!$listosHoy): ?>
            <p>Todavía no hay pedidos marcados como "Listo al pase" hoy.</p>
        <?php else: ?>
            <div class="resumen resumen--interno">
                <div class="dato">
                    <span class="dato__num"><?= e(formatoCantidad(round($promReal, 1))) ?> min</span>
                    <span class="dato__txt">promedio real (desde que entra hasta que sale)</span>
                </div>
                <div class="dato">
                    <span class="dato__num"><?= e(formatoCantidad(round($promEstimado, 1))) ?> min</span>
                    <span class="dato__txt">promedio estimado</span>
                </div>
                <div class="dato <?= $atrasados ? 'dato--alerta' : '' ?>">
                    <span class="dato__num"><?= $atrasados ?> de <?= $listosHoy ?></span>
                    <span class="dato__txt">se pasaron del tiempo estimado</span>
                </div>
            </div>
            <div class="tabla-scroll">
                <table class="tabla">
                    <thead><tr><th>Pedido</th><th>Destino</th><th>Estimado</th><th>Real</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($tiempos as $t): $tarde = $t['minutos_reales'] > $t['minutos_estimados']; ?>
                        <tr>
                            <td>#<?= (int) $t['id_pedido'] ?></td>
                            <td><?= $t['tipo_pedido'] === 'llevar' ? 'Para llevar' : 'Mesa ' . e($t['numero_mesa']) ?></td>
                            <td><?= (int) $t['minutos_estimados'] ?> min</td>
                            <td><?= (int) $t['minutos_reales'] ?> min</td>
                            <td><span class="etiqueta <?= $tarde ? 'etiqueta--alerta' : '' ?>"><?= $tarde ? 'Atrasado' : 'A tiempo' ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <section class="tarjeta">
        <h2>Vendido contra preparado</h2>
        <p class="nota">Por ingrediente, solo lo de hoy. Al inicio + preparado + comprado − vendido − merma = sobra.
            Las filas sin movimiento hoy se ven más claras.</p>
        <div class="tabla-scroll">
            <table class="tabla tabla--numeros">
                <thead><tr><th>Ingrediente</th><th>Al inicio</th><th>+ Preparado</th><th>+ Comprado</th>
                           <th>− Vendido</th><th>− Merma</th><th>= Sobra</th></tr></thead>
                <tbody>
                <?php foreach ($balance as $b): $u = ' ' . unidadCorta($b['unidad_medida']); ?>
                    <tr class="<?= $b['con_movimiento'] ? '' : 'fila--inactiva' ?>">
                        <td><?= e($b['nombre']) ?></td>
                        <td><?= e(formatoCantidad($b['inicio']) . $u) ?></td>
                        <td><?= e(formatoCantidad($b['preparado']) . $u) ?></td>
                        <td><?= e(formatoCantidad($b['comprado']) . $u) ?></td>
                        <td><?= e(formatoCantidad($b['vendido']) . $u) ?></td>
                        <td><?= e(formatoCantidad($b['merma']) . $u) ?></td>
                        <td><strong><?= e(formatoCantidad($b['stock_actual']) . $u) ?></strong></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="tarjeta" id="merma">
        <h2>Registrar merma</h2>
        <p class="nota">Lo que se pierde sin venderse. Resta el stock y, si ya no alcanza para un plato, lo marca agotado.</p>
        <form method="post" action="cierre_dia.php#merma" class="formulario">
            <input type="hidden" name="csrf" value="<?= e(tokenCsrf()) ?>">
            <label>
                Ingrediente
                <select name="id_ingrediente" required>
                    <option value="">Elegir…</option>
                    <?php foreach ($ingredientes as $i): $id = (int) $i['id_ingrediente']; ?>
                        <option value="<?= $id ?>" <?= $id === $idIngrediente ? 'selected' : '' ?>>
                            <?= e($i['nombre']) ?> (quedan <?= e(formatoCantidad($i['stock_actual']) . ' ' . unidadCorta($i['unidad_medida'])) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>
                Cantidad
                <input type="text" name="cantidad" value="<?= e($cantidadTexto) ?>" inputmode="decimal"
                       autocomplete="off" placeholder="Ej: 2 o 0,5" required>
            </label>
            <label>
                Motivo
                <select name="motivo">
                    <?php foreach (MOTIVOS_MERMA as $m): ?>
                        <option <?= $m === $motivo ? 'selected' : '' ?>><?= e($m) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>
                Detalle (opcional)
                <input type="text" name="detalle" value="<?= e($detalle) ?>" maxlength="<?= MAX_DETALLE ?>"
                       placeholder="Ej: se dio vuelta la olla">
            </label>
            <button class="btn btn--grande btn--peligro-fuerte" type="submit">Registrar merma</button>
        </form>
    </section>

    <section class="tarjeta">
        <h2>Mermas de hoy</h2>
        <?php if (!$mermas): ?>
            <p>No se han registrado mermas hoy.</p>
        <?php else: ?>
            <div class="tabla-scroll">
                <table class="tabla">
                    <thead><tr><th>Hora</th><th>Ingrediente</th><th>Cantidad</th><th>Queda</th><th>Motivo</th><th>Usuario</th></tr></thead>
                    <tbody>
                    <?php foreach ($mermas as $m): $u = ' ' . unidadCorta($m['unidad_medida']); ?>
                        <tr>
                            <td><?= e(date('H:i', strtotime($m['fecha']))) ?></td>
                            <td><?= e($m['ingrediente']) ?></td>
                            <td>−<?= e(formatoCantidad($m['cantidad']) . $u) ?></td>
                            <td><?= e(formatoCantidad($m['stock_resultante']) . $u) ?></td>
                            <td><?= e($m['motivo'] ?? '') ?></td>
                            <td><?= e($m['usuario']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
        <p class="nota">El historial completo de movimientos está en <a href="inventario.php#historial">Inventario</a>.</p>
    </section>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>
