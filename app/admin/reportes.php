<?php
// ---------------------------------------------------------------
// Reporte de tiempo real vs. estimado (indicador del Impacto esperado).
// Usa la vista vista_tiempos_preparacion de la BD:
//   minutos_estimados = el plato más lento del pedido
//   minutos_reales    = desde que llegó el pedido hasta que cocina lo marcó "listo"
// Un pedido está "a tiempo" si el real es menor o igual al estimado.
// ---------------------------------------------------------------
require_once __DIR__ . '/../includes/sesion.php';
$usuario = requerir_rol(['administrador']);
$titulo  = 'Tiempos de preparación';

// Período elegido (solo se aceptan estos tres valores)
$periodos = ['hoy' => 'Hoy', '7' => 'Últimos 7 días', 'todo' => 'Todo'];
$periodo  = $_GET['periodo'] ?? 'hoy';
if (!is_string($periodo) || !isset($periodos[$periodo])) {
    $periodo = 'hoy';
}
$filtro = [
    'hoy'  => 'AND DATE(p.fecha_hora_ingreso) = CURDATE()',
    '7'    => 'AND p.fecha_hora_ingreso >= CURDATE() - INTERVAL 6 DAY',
    'todo' => '',
][$periodo];   // texto fijo escrito aquí, no viene del usuario

// Pedidos terminados con sus tiempos
$pedidos = $pdo->query("SELECT t.id_pedido, t.minutos_estimados, t.minutos_reales,
                               p.fecha_hora_ingreso, p.numero_mesa, p.tipo_pedido,
                               TIMESTAMPDIFF(MINUTE, p.fecha_hora_ingreso, p.fecha_inicio_preparacion) AS minutos_espera
                        FROM vista_tiempos_preparacion t
                        JOIN pedidos p ON p.id_pedido = t.id_pedido
                        WHERE 1 = 1 $filtro
                        ORDER BY p.fecha_hora_ingreso DESC")->fetchAll();

$total     = count($pedidos);
$a_tiempo  = count(array_filter($pedidos, fn($p) => $p['minutos_reales'] <= $p['minutos_estimados']));
$porcentaje = $total ? round($a_tiempo * 100 / $total) : 0;
$prom_real  = $total ? array_sum(array_column($pedidos, 'minutos_reales')) / $total : 0;
$prom_est   = $total ? array_sum(array_column($pedidos, 'minutos_estimados')) / $total : 0;
$esperas    = array_filter(array_column($pedidos, 'minutos_espera'), fn($m) => $m !== null);
$prom_espera = $esperas ? array_sum($esperas) / count($esperas) : 0;

// Por plato: se miran los pedidos donde ese plato es el más lento (el que fija el
// tiempo estimado del pedido) y se compara su promedio real con su tiempo estimado.
$por_plato = $pdo->query("SELECT pl.nombre, pl.tiempo_preparacion_minutos AS estimado,
                                 COUNT(DISTINCT p.id_pedido) AS pedidos,
                                 AVG(t.minutos_reales) AS real_prom
                          FROM vista_tiempos_preparacion t
                          JOIN pedidos p          ON p.id_pedido  = t.id_pedido
                          JOIN detalle_pedidos dp ON dp.id_pedido = p.id_pedido
                          JOIN platos pl          ON pl.id_plato  = dp.id_plato
                          WHERE pl.tiempo_preparacion_minutos = t.minutos_estimados $filtro
                          GROUP BY pl.id_plato, pl.nombre, pl.tiempo_preparacion_minutos
                          ORDER BY pl.nombre")->fetchAll();

// Escala de las barras: el valor más grande ocupa el 100 %
$maximo = 1;
foreach ($pedidos as $p) {
    $maximo = max($maximo, $p['minutos_reales'], $p['minutos_estimados']);
}
$ultimos = array_slice($pedidos, 0, 15);

require __DIR__ . '/../includes/encabezado.php';
?>
<div class="cabecera">
    <div>
        <h1>Tiempos</h1>
    </div>
    <nav class="acciones chips" aria-label="Período">
        <?php foreach ($periodos as $clave => $texto): ?>
            <a class="chip <?= $periodo === (string) $clave ? 'activo' : '' ?>" href="?periodo=<?= e($clave) ?>" <?= $periodo === (string) $clave ? 'aria-current="page"' : '' ?>><?= e($texto) ?></a>
        <?php endforeach; ?>
    </nav>
</div>

<?php if (!$total): ?>
    <div class="tarjeta-hero text-center py-5">
        <span class="icono-redondo mb-2"><?= icono('reloj') ?></span>
        <p class="fs-5 fw-bold mb-1">Aún no hay pedidos terminados en este período.</p>
        <p class="text-muted mb-0">Cuando cocina marque un pedido como "listo", su tiempo aparece aquí.</p>
    </div>
<?php else: ?>
    <div class="row g-3 mb-4">
        <div class="col-12 col-md-4">
            <div class="dato d-flex align-items-center gap-3">
                <div class="anillo" style="--valor: <?= e($porcentaje) ?>" role="img" aria-label="<?= e($porcentaje) ?> por ciento a tiempo"><span><?= e($porcentaje) ?>%</span></div>
                <div>
                    <div class="fw-bold" style="color: var(--text-primary)">Pedidos a tiempo</div>
                    <div class="small text-muted"><?= e($a_tiempo) ?> de <?= e($total) ?> listos dentro del tiempo estimado</div>
                </div>
            </div>
        </div>
        <div class="col-4 col-md-2">
            <div class="dato"><div class="numero"><?= e($total) ?></div><div class="etiqueta">Terminados</div></div>
        </div>
        <div class="col-4 col-md-2">
            <div class="dato"><div class="numero"><?= e(numero(round($prom_real, 1))) ?></div><div class="etiqueta" title="Minutos reales, en promedio">Min. reales</div></div>
        </div>
        <div class="col-4 col-md-2">
            <div class="dato"><div class="numero"><?= e(numero(round($prom_est, 1))) ?></div><div class="etiqueta" title="Minutos estimados, en promedio">Min. estimados</div></div>
        </div>
        <div class="col-12 col-md-2">
            <div class="dato"><div class="numero"><?= e(numero(round($prom_espera, 1))) ?></div><div class="etiqueta" title="Minutos en cola antes de empezar a preparar">Min. en cola</div></div>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-xl-7">
            <div class="card h-100">
                <div class="card-header">
                    <span><?= icono('inventario', 18) ?> Últimos pedidos</span>
                    <div class="leyenda">
                        <span><i style="background: linear-gradient(90deg, var(--accent), var(--info))"></i>Real a tiempo</span>
                        <span><i style="background: linear-gradient(90deg, var(--status-warn-fill), var(--status-danger))"></i>Real atrasado</span>
                        <span><i style="background: var(--text-primary); width: 3px"></i>Estimado</span>
                    </div>
                </div>
                <div class="card-body barras">
                    <?php foreach ($ultimos as $p): ?>
                        <?php $tarde = $p['minutos_reales'] > $p['minutos_estimados']; ?>
                        <div class="fila-barra">
                            <span class="text-truncate">Pedido <?= e($p['id_pedido']) ?> · <?= e(date('H:i', strtotime($p['fecha_hora_ingreso']))) ?></span>
                            <div class="pista" role="img" aria-label="Real <?= e($p['minutos_reales']) ?> minutos, estimado <?= e($p['minutos_estimados']) ?>">
                                <div class="real <?= $tarde ? 'tarde' : '' ?>" style="width: <?= max(2, round($p['minutos_reales'] * 100 / $maximo)) ?>%"></div>
                                <div class="meta" style="left: calc(<?= round($p['minutos_estimados'] * 100 / $maximo) ?>% - 2px)"></div>
                            </div>
                            <span class="num fw-bold <?= $tarde ? 'text-danger' : '' ?>"><?= e($p['minutos_reales']) ?>/<?= e($p['minutos_estimados']) ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
        <div class="col-xl-5">
            <div class="card h-100">
                <div class="card-header"><span><?= icono('platos', 18) ?> Por plato</span></div>
                <div class="table-responsive">
                    <table class="table align-middle">
                        <thead><tr><th>Plato</th><th class="num">Pedidos</th><th class="num">Estimado</th><th class="num">Real prom.</th></tr></thead>
                        <tbody>
                        <?php foreach ($por_plato as $f): ?>
                            <?php $tarde = $f['real_prom'] > $f['estimado']; ?>
                            <tr>
                                <td><?= e($f['nombre']) ?></td>
                                <td class="num"><?= e($f['pedidos']) ?></td>
                                <td class="num"><?= e($f['estimado']) ?> min</td>
                                <td class="num"><span class="badge <?= $tarde ? 'text-bg-danger' : 'text-bg-success' ?>"><?= e(numero(round($f['real_prom'], 1))) ?> min</span></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <div class="card-body small text-muted pt-0 mt-2">
                    Si un plato sale siempre atrasado, conviene ajustar su tiempo estimado en <a href="<?= URL_BASE ?>/admin/platos.php">Platos</a> con el tiempo cronometrado.
                </div>
            </div>
        </div>
    </div>
<?php endif; ?>
<?php require __DIR__ . '/../includes/pie.php'; ?>
