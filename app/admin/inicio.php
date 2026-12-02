<?php
// ---------------------------------------------------------------
// Panel del administrador: resumen de las 8 tablas, alertas de stock,
// estado de los platos y últimos movimientos de inventario.
// ---------------------------------------------------------------
require_once __DIR__ . '/../includes/sesion.php';
require_once __DIR__ . '/../includes/radar.php';
$usuario = requerir_rol(['administrador']);
$titulo  = 'Panel';

// Cuántos registros tiene cada una de las 8 tablas.
// Los nombres de tabla están escritos aquí mismo (no vienen del usuario),
// por eso es seguro ponerlos en la consulta.
$tablas = [
    'usuarios'               => 'Usuarios',
    'categorias_platos'      => 'Categorías',
    'platos'                 => 'Platos',
    'ingredientes'           => 'Ingredientes',
    'plato_ingredientes'     => 'Recetas',
    'pedidos'                => 'Pedidos',
    'detalle_pedidos'        => 'Detalle de pedidos',
    'movimientos_inventario' => 'Movimientos',
];
$conteos = [];
foreach ($tablas as $tabla => $nombre) {
    $conteos[$tabla] = $pdo->query("SELECT COUNT(*) FROM $tabla")->fetchColumn();
}

// Ingredientes en o bajo el mínimo (vista de la BD)
$alertas = $pdo->query('SELECT nombre, unidad_medida, stock_actual, stock_minimo_alerta
                        FROM vista_alertas_stock ORDER BY nombre')->fetchAll();

// Stock completo de ingredientes
$ingredientes = $pdo->query('SELECT id_ingrediente, nombre, unidad_medida, stock_actual, stock_minimo_alerta
                             FROM ingredientes ORDER BY nombre')->fetchAll();

// Porciones que quedan de cada plato: los que están por acabarse primero
$radar   = radar_porciones($pdo);
$resumen = radar_resumen($radar);
$riesgo  = array_filter($radar, fn($d) => in_array($d['nivel'], ['agotado', 'critico', 'atencion'], true));
uasort($riesgo, fn($a, $b) => ($a['porciones'] ?? 999) <=> ($b['porciones'] ?? 999));
$riesgo  = array_slice($riesgo, 0, 5, true);

// Venta estimada de hoy (cantidad x precio actual de cada plato, sin cancelados)
$venta_hoy = (int) $pdo->query("SELECT COALESCE(SUM(dp.cantidad * pl.precio), 0)
                                FROM pedidos p
                                JOIN detalle_pedidos dp ON dp.id_pedido = p.id_pedido
                                JOIN platos pl          ON pl.id_plato  = dp.id_plato
                                WHERE DATE(p.fecha_hora_ingreso) = CURDATE() AND p.estado <> 'cancelado'")->fetchColumn();

// Pedidos a tiempo hoy (vista de tiempos real vs. estimado)
$tiempos = $pdo->query("SELECT COUNT(*) AS total, COALESCE(SUM(t.minutos_reales <= t.minutos_estimados), 0) AS a_tiempo
                        FROM vista_tiempos_preparacion t JOIN pedidos p ON p.id_pedido = t.id_pedido
                        WHERE DATE(p.fecha_hora_ingreso) = CURDATE()")->fetch();

// Últimos 10 movimientos de inventario
$movimientos = $pdo->query('SELECT m.fecha, i.nombre AS ingrediente, i.unidad_medida, m.tipo,
                                   m.cantidad, m.stock_resultante, m.motivo, u.nombre AS usuario
                            FROM movimientos_inventario m
                            JOIN ingredientes i ON i.id_ingrediente = m.id_ingrediente
                            JOIN usuarios u     ON u.id_usuario     = m.id_usuario
                            ORDER BY m.id_movimiento DESC LIMIT 10')->fetchAll();

// Pedidos de hoy por estado
$pedidos_hoy = $pdo->query("SELECT estado, COUNT(*) AS total FROM pedidos
                            WHERE DATE(fecha_hora_ingreso) = CURDATE() GROUP BY estado")
                   ->fetchAll(PDO::FETCH_KEY_PAIR);
$total_hoy = array_sum($pedidos_hoy);
$en_cocina = ($pedidos_hoy['pendiente'] ?? 0) + ($pedidos_hoy['en_preparacion'] ?? 0);

// Colores de Bootstrap para cada estado de plato y tipo de movimiento
$color_tipo   = ['entrada' => 'success', 'salida_venta' => 'secondary', 'merma' => 'danger', 'ajuste' => 'info'];
$texto_tipo   = ['entrada' => 'Entrada', 'salida_venta' => 'Salida por venta', 'merma' => 'Merma', 'ajuste' => 'Ajuste'];

// Ícono, color y página de cada tabla para los cuadros del panel
$estilo_tabla = [
    'usuarios'               => ['usuarios',     'morado',  '/admin/usuarios.php'],
    'categorias_platos'      => ['categorias',   '',        '/admin/categorias.php'],
    'platos'                 => ['platos',       'naranjo', '/admin/platos.php'],
    'ingredientes'           => ['ingredientes', 'verde',   '/admin/ingredientes.php'],
    'plato_ingredientes'     => ['recetas',      '',        '/admin/recetas.php'],
    'pedidos'                => ['pedidos',      'naranjo', '/cocina/inicio.php'],
    'detalle_pedidos'        => ['pedidos',      'morado',  '/cocina/inicio.php'],
    'movimientos_inventario' => ['inventario',   'rojo',    '/admin/inventario.php'],
];

require __DIR__ . '/../includes/encabezado.php';
?>
<div class="cabecera">
    <div>
        <h1>Panel</h1>
    </div>
    <div class="acciones">
        <a class="btn btn-primario btn-ico" href="<?= URL_BASE ?>/admin/inventario.php" <?= atributos_icono('Registrar compra') ?>><?= icono('carrito', 22) ?></a>
    </div>
</div>

<!-- Números del día -->
<div class="row g-3 mb-4">
    <div class="col-6 col-xl-3">
        <a class="dato" href="<?= URL_BASE ?>/cocina/inicio.php">
            <span class="icono-redondo"><?= icono('pedidos') ?></span>
            <div class="numero"><?= e($total_hoy) ?></div>
            <div class="etiqueta">Pedidos</div>
        </a>
    </div>
    <div class="col-6 col-xl-3">
        <div class="dato">
            <span class="icono-redondo verde"><?= icono('dinero') ?></span>
            <div class="numero"><?= e(precio($venta_hoy)) ?></div>
            <div class="etiqueta">Venta</div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <a class="dato" href="<?= URL_BASE ?>/admin/inventario.php">
            <span class="icono-redondo naranjo"><?= icono('alerta') ?></span>
            <div class="numero"><?= e($resumen['agotado'] + $resumen['critico']) ?></div>
            <div class="etiqueta">Por agotarse</div>
        </a>
    </div>
    <div class="col-6 col-xl-3">
        <a class="dato" href="<?= URL_BASE ?>/admin/reportes.php">
            <span class="icono-redondo morado"><?= icono('reloj') ?></span>
            <div class="numero"><?= $tiempos['total'] ? e(round($tiempos['a_tiempo'] * 100 / $tiempos['total'])) . '%' : '—' ?></div>
            <div class="etiqueta">A tiempo</div>
        </a>
    </div>
</div>

<div class="row g-4 mb-4">
    <!-- Platos a los que les quedan pocas porciones -->
    <div class="col-lg-7">
        <div class="card h-100">
            <div class="card-header">
                <span><?= icono('platos', 18) ?> Platos por agotarse</span>
            </div>
            <div class="card-body">
                <?php if (!$riesgo): ?>
                    <p class="mb-0 text-success fw-semibold"><?= icono('check', 18) ?> Todo alcanza</p>
                <?php endif; ?>
                <?php foreach ($riesgo as $d): ?>
                    <?php $frase = radar_frase($d); ?>
                    <!-- La explicación completa aparece al tocar o pasar el mouse -->
                    <div class="d-flex align-items-center gap-3 mb-3" title="<?= e($frase) ?>">
                        <?= miniatura('plato', $d['id_plato'], $d['nombre']) ?>
                        <div class="flex-grow-1 min-w-0">
                            <div class="d-flex justify-content-between align-items-center gap-2 mb-1">
                                <span class="fw-semibold text-truncate" style="color: var(--text-primary)"><?= e($d['nombre']) ?></span>
                                <?= radar_etiqueta($d) ?>
                            </div>
                            <div class="medidor <?= e($d['nivel']) ?>"><span style="width: <?= min(100, (int) $d['porciones'] * 5) ?>%"></span></div>
                            <span class="visually-hidden"><?= e($frase) ?></span>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <!-- Alertas de stock mínimo -->
    <div class="col-lg-5">
        <div class="card h-100">
            <div class="card-header"><span><?= icono('alerta', 18) ?> Stock bajo</span><span class="badge text-bg-<?= $alertas ? 'warning' : 'success' ?>"><?= count($alertas) ?></span></div>
            <div class="card-body">
                <?php if (!$alertas): ?>
                    <p class="text-success fw-semibold mb-0"><?= icono('check', 18) ?> Todo sobre el mínimo</p>
                <?php else: ?>
                    <?php foreach ($alertas as $a): ?>
                        <div class="d-flex align-items-center gap-2 mb-2" title="Mínimo <?= e(numero($a['stock_minimo_alerta'])) ?> <?= e($a['unidad_medida']) ?>">
                            <?= miniatura('ingrediente', $a['id_ingrediente'] ?? 0, $a['nombre'], 'chica') ?>
                            <span class="fw-semibold flex-grow-1 text-truncate"><?= e($a['nombre']) ?></span>
                            <span class="badge text-bg-warning"><?= e(numero($a['stock_actual'])) ?> <?= e($a['unidad_medida']) ?></span>
                            <span class="visually-hidden">mínimo <?= e(numero($a['stock_minimo_alerta'])) ?></span>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
                <?php if ($pedidos_hoy): ?>
                    <div class="mt-3"></div>
                    <?php foreach ($pedidos_hoy as $estado => $total): ?>
                        <span class="badge text-bg-dark me-1 mb-1"><?= e(ucfirst(str_replace('_', ' ', $estado))) ?>: <?= e($total) ?></span>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Las 8 tablas de la base de datos: cada cuadro lleva a la página donde se administra -->
<details class="ayuda mb-4">
<summary>Base de datos · 8 tablas</summary>
<div class="row g-3 mt-1">
    <?php foreach ($tablas as $tabla => $nombre): ?>
        <?php [$icono, $tono, $enlace] = $estilo_tabla[$tabla]; ?>
        <div class="col-6 col-md-3">
            <a class="dato compacto" href="<?= URL_BASE . $enlace ?>">
                <span class="icono-redondo <?= $tono ?>"><?= icono($icono, 20) ?></span>
                <div class="min-w-0">
                    <div class="numero"><?= e($conteos[$tabla]) ?></div>
                    <div class="etiqueta text-truncate"><?= e($nombre) ?></div>
                    <code><?= e($tabla) ?></code>
                </div>
            </a>
        </div>
    <?php endforeach; ?>
</div>
</details>

<div class="row g-4">
    <div class="col-xl-5">
        <div class="card h-100">
            <div class="card-header"><span><?= icono('ingredientes', 18) ?> Stock</span><a class="btn btn-ico btn-sm" href="<?= URL_BASE ?>/admin/ingredientes.php" <?= atributos_icono('Administrar ingredientes') ?>><?= icono('editar', 18) ?></a></div>
            <div class="table-responsive">
                <table class="table table-sm align-middle">
                    <thead class="visually-hidden"><tr><th>Ingrediente</th><th class="num">Stock</th></tr></thead>
                    <tbody>
                    <?php foreach ($ingredientes as $i): ?>
                        <?php $bajo = $i['stock_actual'] <= $i['stock_minimo_alerta']; ?>
                        <tr>
                            <td>
                                <div class="celda-imagen">
                                    <?= miniatura('ingrediente', $i['id_ingrediente'], $i['nombre'], 'chica') ?>
                                    <div><span class="fw-semibold"><?= e($i['nombre']) ?></span><?= $bajo ? ' <span class="badge text-bg-warning">Bajo</span>' : '' ?>
</div>
                                </div>
                            </td>
                            <td class="num fw-bold"><?= e(numero($i['stock_actual'])) ?> <?= e(unidad($i['unidad_medida'], $i['stock_actual'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-xl-7">
        <div class="card h-100">
            <div class="card-header"><span><?= icono('inventario', 18) ?> Movimientos</span><a class="btn btn-ico btn-sm" href="<?= URL_BASE ?>/admin/inventario.php" <?= atributos_icono('Ver historial') ?>><?= icono('flecha', 18) ?></a></div>
            <div class="table-responsive">
                <table class="table table-sm align-middle">
                    <thead class="visually-hidden"><tr><th>Ingrediente</th><th>Tipo</th><th class="num">Cantidad</th></tr></thead>
                    <tbody>
                    <?php foreach ($movimientos as $m): ?>
                        <tr>
                            <td>
                                <div class="celda-imagen">
                                    <?= miniatura('ingrediente', 0, $m['ingrediente'], 'chica') ?>
                                    <div><span class="fw-semibold"><?= e($m['ingrediente']) ?></span>
                                        <div class="detalle"><?= e(date('d-m H:i', strtotime($m['fecha']))) ?></div></div>
                                </div>
                            </td>
                            <td><span class="badge text-bg-<?= $color_tipo[$m['tipo']] ?? 'secondary' ?>"><?= e($texto_tipo[$m['tipo']] ?? $m['tipo']) ?></span></td>
                            <td class="num"><?= $m['tipo'] === 'entrada' ? '+' : '−' ?><?= e(numero($m['cantidad'])) ?> <?= e($m['unidad_medida']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../includes/pie.php'; ?>
