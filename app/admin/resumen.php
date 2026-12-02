<?php
// ---------------------------------------------------------------
// RESUMEN DEL DÍA: la segunda mitad del Plan del día.
// El Plan dice qué se espera vender; el Resumen muestra qué pasó de
// verdad: cuánto se vendió, cómo le fue al plan plato por plato y,
// para cada ingrediente, la cuenta completa del día:
//     había al abrir + se compró - se vendió - merma = queda
// No guarda nada nuevo: todo sale de los pedidos y de los movimientos
// de inventario que el sistema ya registra.
// ---------------------------------------------------------------
require_once __DIR__ . '/../includes/sesion.php';
require_once __DIR__ . '/../includes/plan.php';
$usuario     = requerir_rol(['administrador']);
$titulo      = 'Resumen del día';
$pagina_menu = '/admin/plan.php';   // en el menú sigue marcada la opción "Plan del día"

// Día que se quiere ver (por defecto hoy). Solo se acepta una fecha válida y no futura.
$hoy   = date('Y-m-d');
$fecha = $_GET['fecha'] ?? $hoy;
$valida = DateTime::createFromFormat('Y-m-d', is_string($fecha) ? $fecha : '');
if (!$valida || $valida->format('Y-m-d') !== $fecha || $fecha > $hoy) {
    $fecha = $hoy;
}
$ayer   = date('Y-m-d', strtotime($fecha . ' -1 day'));
$manana = date('Y-m-d', strtotime($fecha . ' +1 day'));
$dias_semana = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];
$texto_fecha = ($fecha === $hoy ? 'Hoy, ' : '') . $dias_semana[(int) date('w', strtotime($fecha))] . ' ' . date('d/m', strtotime($fecha));

// Calendario propio (no depende del navegador): se arma aquí la grilla del mes.
// $mes = mes que muestra el calendario (AAAA-MM). Por defecto, el del día elegido.
$mes = $_GET['mes'] ?? '';
if (!is_string($mes) || !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $mes) || $mes > date('Y-m')) {
    $mes = substr($fecha, 0, 7);
}
$abrir_calendario = isset($_GET['cal']);           // queda abierto al cambiar de mes
$primer_dia  = $mes . '-01';
$dias_mes    = (int) date('t', strtotime($primer_dia));
$huecos      = ((int) date('N', strtotime($primer_dia))) - 1;   // casillas vacías antes del día 1 (semana parte en lunes)
$mes_antes   = date('Y-m', strtotime($primer_dia . ' -1 month'));
$mes_despues = date('Y-m', strtotime($primer_dia . ' +1 month'));
$nombres_mes = ['', 'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];
// Días de ese mes que tuvieron ventas: se marcan con un punto
$consulta = $pdo->prepare("SELECT DISTINCT DATE(fecha_hora_ingreso) FROM pedidos
                           WHERE estado <> 'cancelado' AND fecha_hora_ingreso >= ? AND fecha_hora_ingreso < ? + INTERVAL 1 MONTH");
$consulta->execute([$primer_dia, $primer_dia]);
$con_ventas = array_flip($consulta->fetchAll(PDO::FETCH_COLUMN));

// 1) Números del día: pedidos, porciones y venta (los cancelados no cuentan)
$consulta = $pdo->prepare("SELECT COUNT(DISTINCT p.id_pedido) AS pedidos,
                                  COALESCE(SUM(dp.cantidad), 0) AS porciones,
                                  COALESCE(SUM(dp.cantidad * pl.precio), 0) AS venta
                           FROM pedidos p
                           JOIN detalle_pedidos dp ON dp.id_pedido = p.id_pedido
                           JOIN platos pl          ON pl.id_plato  = dp.id_plato
                           WHERE DATE(p.fecha_hora_ingreso) = ? AND p.estado <> 'cancelado'");
$consulta->execute([$fecha]);
$totales = $consulta->fetch();

// 2) Tiempos: cuántos pedidos salieron dentro del tiempo estimado
$consulta = $pdo->prepare("SELECT COUNT(*) AS total,
                                  COALESCE(SUM(t.minutos_reales <= t.minutos_estimados), 0) AS a_tiempo,
                                  AVG(t.minutos_reales) AS promedio
                           FROM vista_tiempos_preparacion t
                           JOIN pedidos p ON p.id_pedido = t.id_pedido
                           WHERE DATE(p.fecha_hora_ingreso) = ?");
$consulta->execute([$fecha]);
$tiempos = $consulta->fetch();

// 3) Plan contra realidad, plato por plato.
//    El plan de ese día se calcula solo con los días anteriores a él.
$consulta = $pdo->prepare("SELECT pl.id_plato, pl.nombre, SUM(dp.cantidad) AS vendido
                           FROM pedidos p
                           JOIN detalle_pedidos dp ON dp.id_pedido = p.id_pedido
                           JOIN platos pl          ON pl.id_plato  = dp.id_plato
                           WHERE DATE(p.fecha_hora_ingreso) = ? AND p.estado <> 'cancelado'
                           GROUP BY pl.id_plato, pl.nombre");
$consulta->execute([$fecha]);
$vendidos = [];
foreach ($consulta->fetchAll() as $f) {
    $vendidos[$f['id_plato']] = $f;
}
$pronostico = plan_pronostico($pdo, $fecha, $fecha);
$nombres    = $pdo->query('SELECT id_plato, nombre FROM platos')->fetchAll(PDO::FETCH_KEY_PAIR);
$platos = [];
foreach ($vendidos as $id => $v) {
    $platos[$id] = ['id_plato' => $id, 'nombre' => $v['nombre'], 'vendido' => (int) $v['vendido'], 'plan' => null];
}
foreach ($pronostico['platos'] as $id => $p) {
    $plan = (int) round($p['promedio']);
    if ($plan < 1 && !isset($platos[$id])) {
        continue;
    }
    $platos[$id] = ($platos[$id] ?? ['id_plato' => $id, 'nombre' => $nombres[$id] ?? 'Plato', 'vendido' => 0]) + ['plan' => $plan];
    $platos[$id]['plan'] = $plan;
}
usort($platos, fn($a, $b) => $b['vendido'] <=> $a['vendido']);
$hay_plan   = $pronostico['base'] !== 'ninguna';
$plan_total = $hay_plan ? (int) round(array_sum(array_column($pronostico['platos'], 'promedio'))) : null;
$tope       = 1;   // la barra más larga
foreach ($platos as $p) {
    $tope = max($tope, $p['vendido'], (int) $p['plan']);
}

// 4) La cuenta de cada ingrediente que se movió ese día
$consulta = $pdo->prepare("SELECT i.id_ingrediente, i.nombre, i.unidad_medida,
                                  SUM(CASE WHEN m.tipo = 'entrada'      THEN m.cantidad ELSE 0 END) AS comprado,
                                  SUM(CASE WHEN m.tipo = 'salida_venta' THEN m.cantidad ELSE 0 END) AS vendido,
                                  SUM(CASE WHEN m.tipo = 'merma'        THEN m.cantidad ELSE 0 END) AS merma,
                                  MAX(m.id_movimiento) AS ultimo
                           FROM movimientos_inventario m
                           JOIN ingredientes i ON i.id_ingrediente = m.id_ingrediente
                           WHERE DATE(m.fecha) = ?
                           GROUP BY i.id_ingrediente, i.nombre, i.unidad_medida
                           ORDER BY i.nombre");
$consulta->execute([$fecha]);
$ingredientes = $consulta->fetchAll();
// "Queda" = el stock que dejó anotado el último movimiento del día
$quedo = $pdo->prepare('SELECT stock_resultante FROM movimientos_inventario WHERE id_movimiento = ?');
foreach ($ingredientes as $n => $i) {
    $quedo->execute([$i['ultimo']]);
    $queda = (float) $quedo->fetchColumn();
    $ingredientes[$n]['queda']  = $queda;
    // Al abrir había: lo que queda, devolviendo lo que salió y quitando lo que entró
    $ingredientes[$n]['inicio'] = $queda - $i['comprado'] + $i['vendido'] + $i['merma'];
}

// 5) Mermas del día, con su motivo
$consulta = $pdo->prepare("SELECT i.nombre, i.unidad_medida, m.cantidad, m.motivo
                           FROM movimientos_inventario m
                           JOIN ingredientes i ON i.id_ingrediente = m.id_ingrediente
                           WHERE m.tipo = 'merma' AND DATE(m.fecha) = ?
                           ORDER BY m.fecha");
$consulta->execute([$fecha]);
$mermas = $consulta->fetchAll();

$sin_datos = !$totales['pedidos'] && !$ingredientes;

require __DIR__ . '/../includes/encabezado.php';
?>
<div class="cabecera">
    <div>
        <h1>Resumen</h1>
    </div>
    <!-- Cambiar de día -->
    <nav class="acciones" aria-label="Elegir día">
        <a class="btn btn-vidrio btn-ico" href="?fecha=<?= e($ayer) ?>" <?= atributos_icono('Día anterior') ?>><span class="girado"><?= icono('flecha', 20) ?></span></a>
        <!-- Al tocar la fecha se despliega el calendario. Es propio de la app: funciona en cualquier navegador y sin internet -->
        <details class="calendario" id="calendario" <?= $abrir_calendario ? 'open' : '' ?>>
            <summary class="pastilla" <?= atributos_icono('Elegir otro día en el calendario') ?>><?= icono('plan', 18) ?> <?= e($texto_fecha) ?></summary>
            <div class="calendario-hoja">
                <div class="calendario-mes">
                    <a class="btn btn-vidrio btn-ico btn-sm" href="?fecha=<?= e($fecha) ?>&amp;mes=<?= e($mes_antes) ?>&amp;cal=1" <?= atributos_icono('Mes anterior') ?>><span class="girado"><?= icono('flecha', 18) ?></span></a>
                    <strong><?= e($nombres_mes[(int) substr($mes, 5, 2)]) ?> <?= e(substr($mes, 0, 4)) ?></strong>
                    <?php if ($mes < date('Y-m')): ?>
                        <a class="btn btn-vidrio btn-ico btn-sm" href="?fecha=<?= e($fecha) ?>&amp;mes=<?= e($mes_despues) ?>&amp;cal=1" <?= atributos_icono('Mes siguiente') ?>><?= icono('flecha', 18) ?></a>
                    <?php else: ?>
                        <span class="btn-ico btn-sm"></span>
                    <?php endif; ?>
                </div>
                <div class="calendario-dias" aria-hidden="true"><span>L</span><span>M</span><span>M</span><span>J</span><span>V</span><span>S</span><span>D</span></div>
                <div class="calendario-grilla">
                    <?php for ($h = 0; $h < $huecos; $h++): ?><span></span><?php endfor; ?>
                    <?php for ($d = 1; $d <= $dias_mes; $d++): ?>
                        <?php $dia = $mes . '-' . str_pad((string) $d, 2, '0', STR_PAD_LEFT); ?>
                        <?php if ($dia > $hoy): ?>
                            <!-- Día futuro: no se puede elegir -->
                            <span class="dia futuro"><?= $d ?></span>
                        <?php else: ?>
                            <a class="dia <?= $dia === $fecha ? 'elegido' : '' ?> <?= isset($con_ventas[$dia]) ? 'con-ventas' : '' ?> <?= $dia === $hoy ? 'hoy' : '' ?>"
                               href="?fecha=<?= e($dia) ?>" <?= $dia === $fecha ? 'aria-current="date"' : '' ?>
                               aria-label="<?= $d ?> de <?= e(strtolower($nombres_mes[(int) substr($mes, 5, 2)])) ?><?= isset($con_ventas[$dia]) ? ', con ventas' : '' ?>"><?= $d ?></a>
                        <?php endif; ?>
                    <?php endfor; ?>
                </div>
                <div class="calendario-pie"><span class="punto-venta"></span> Día con ventas <a class="btn-hoy ms-auto" href="?fecha=<?= e($hoy) ?>"><?= icono('check', 16) ?> Hoy</a></div>
            </div>
        </details>
        <?php if ($fecha < $hoy): ?>
            <a class="btn btn-vidrio btn-ico" href="?fecha=<?= e($manana) ?>" <?= atributos_icono('Día siguiente') ?>><?= icono('flecha', 20) ?></a>
        <?php endif; ?>
    </nav>
</div>

<!-- Las dos mitades del ciclo: planificar y comprobar -->
<nav class="chips mb-3 no-imprimir" aria-label="Plan y resumen">
    <a class="chip" href="<?= URL_BASE ?>/admin/plan.php"><?= icono('plan', 18) ?> Plan</a>
    <a class="chip activo" href="<?= URL_BASE ?>/admin/resumen.php" aria-current="page"><?= icono('check', 18) ?> Resumen del día</a>
</nav>

<?php if ($sin_datos): ?>
    <div class="tarjeta-hero text-center py-5">
        <span class="icono-redondo mb-2"><?= icono('pedidos') ?></span>
        <p class="fs-5 fw-bold mb-0">Sin movimiento este día</p>
    </div>
<?php else: ?>

<!-- Números del día -->
<div class="row g-3 mb-4">
    <div class="col-6 col-xl-3">
        <div class="dato">
            <span class="icono-redondo verde"><?= icono('dinero') ?></span>
            <div class="numero"><?= e(precio($totales['venta'])) ?></div>
            <div class="etiqueta">Venta</div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="dato">
            <span class="icono-redondo"><?= icono('pedidos') ?></span>
            <div class="numero"><?= e($totales['pedidos']) ?></div>
            <div class="etiqueta">Pedidos</div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="dato" title="Porciones vendidas<?= $plan_total !== null ? '. El plan esperaba ' . e($plan_total) : '' ?>">
            <span class="icono-redondo naranjo"><?= icono('platos') ?></span>
            <div class="numero"><?= e($totales['porciones']) ?><?php if ($plan_total !== null): ?><small class="de-plan">/<?= e($plan_total) ?></small><?php endif; ?></div>
            <div class="etiqueta">Porciones<?= $plan_total !== null ? ' / plan' : '' ?></div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="dato" title="Pedidos que salieron dentro del tiempo estimado<?= $tiempos['total'] ? '. Promedio: ' . e(numero(round($tiempos['promedio'], 1))) . ' min' : '' ?>">
            <span class="icono-redondo morado"><?= icono('reloj') ?></span>
            <div class="numero"><?= $tiempos['total'] ? e(round($tiempos['a_tiempo'] * 100 / $tiempos['total'])) . '%' : '—' ?></div>
            <div class="etiqueta">A tiempo</div>
        </div>
    </div>
</div>

<div class="row g-4">
    <!-- Plan contra realidad -->
    <div class="col-xl-5">
        <div class="card h-100">
            <div class="card-header">
                <span><?= icono('platos', 18) ?> Vendido</span>
                <?php if ($hay_plan): ?>
                    <span class="leyenda-plan"><i class="real"></i> Vendido <i class="plan"></i> Plan</span>
                <?php endif; ?>
            </div>
            <div class="card-body">
                <?php foreach ($platos as $p): ?>
                    <?php $texto = $p['nombre'] . ': se vendieron ' . $p['vendido'] . ($p['plan'] !== null ? ', el plan esperaba ' . $p['plan'] : ''); ?>
                    <div class="d-flex align-items-center gap-3 mb-3" title="<?= e($texto) ?>">
                        <?= miniatura('plato', $p['id_plato'], $p['nombre']) ?>
                        <div class="flex-grow-1 min-w-0">
                            <div class="d-flex justify-content-between align-items-baseline gap-2">
                                <span class="fw-semibold text-truncate"><?= e($p['nombre']) ?></span>
                                <span class="text-nowrap"><strong class="fs-5"><?= e($p['vendido']) ?></strong><?php if ($p['plan'] !== null): ?><small class="text-muted"> / <?= e($p['plan']) ?></small><?php endif; ?></span>
                            </div>
                            <!-- Barra: lo vendido; la rayita marca lo que esperaba el plan -->
                            <div class="barra-plan" aria-hidden="true">
                                <span style="width: <?= round($p['vendido'] * 100 / $tope) ?>%"></span>
                                <?php if ($p['plan'] !== null): ?><i style="left: <?= round($p['plan'] * 100 / $tope) ?>%"></i><?php endif; ?>
                            </div>
                            <span class="visually-hidden"><?= e($texto) ?></span>
                        </div>
                    </div>
                <?php endforeach; ?>
                <?php if (!$platos): ?>
                    <p class="text-muted mb-0">Sin ventas</p>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- La cuenta de cada ingrediente -->
    <div class="col-xl-7">
        <div class="card h-100">
            <div class="card-header"><span><?= icono('ingredientes', 18) ?> Ingredientes</span></div>
            <div class="card-body">
                <!-- Títulos de la cuenta: había + compra - venta - merma = queda -->
                <div class="cuenta cuenta-titulos" aria-hidden="true">
                    <span></span><span>Había</span><span class="mas">+ Compra</span><span>− Venta</span><span>− Merma</span><span>Queda</span>
                </div>
                <?php foreach ($ingredientes as $i): ?>
                    <?php $u = $i['unidad_medida']; ?>
                    <div class="cuenta" title="<?= e($i['nombre']) ?> (<?= e($u) ?>): había <?= e(numero($i['inicio'])) ?>, se compró <?= e(numero($i['comprado'])) ?>, se vendió <?= e(numero($i['vendido'])) ?>, merma <?= e(numero($i['merma'])) ?>, queda <?= e(numero($i['queda'])) ?>">
                        <span class="nombre"><?= miniatura('ingrediente', $i['id_ingrediente'], $i['nombre'], 'chica') ?> <span class="text-truncate"><?= e($i['nombre']) ?> <small class="text-muted"><?= e($u) ?></small></span></span>
                        <span><span class="visually-hidden">Había </span><?= e(numero($i['inicio'])) ?></span>
                        <span class="mas"><span class="visually-hidden">Comprado </span><?= $i['comprado'] > 0 ? '+' . e(numero($i['comprado'])) : '·' ?></span>
                        <span class="menos"><span class="visually-hidden">Vendido </span><?= $i['vendido'] > 0 ? '−' . e(numero($i['vendido'])) : '·' ?></span>
                        <span class="menos <?= $i['merma'] > 0 ? 'merma' : '' ?>"><span class="visually-hidden">Merma </span><?= $i['merma'] > 0 ? '−' . e(numero($i['merma'])) : '·' ?></span>
                        <strong><span class="visually-hidden">Queda </span><?= e(numero($i['queda'])) ?></strong>
                    </div>
                <?php endforeach; ?>
                <?php if (!$ingredientes): ?>
                    <p class="text-muted mb-0">Sin movimientos de stock</p>
                <?php endif; ?>

                <?php if ($mermas): ?>
                    <!-- Mermas del día con su motivo (se abre al tocar) -->
                    <details class="ayuda mt-3">
                        <summary>Mermas · <?= count($mermas) ?></summary>
                        <ul class="list-unstyled mb-0 mt-2">
                            <?php foreach ($mermas as $m): ?>
                                <li class="d-flex justify-content-between gap-2 py-1">
                                    <span><strong><?= e($m['nombre']) ?></strong><?= $m['motivo'] ? ' · ' . e($m['motivo']) : '' ?></span>
                                    <span class="text-nowrap">−<?= e(numero($m['cantidad'])) ?> <?= e(unidad($m['unidad_medida'], $m['cantidad'])) ?></span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </details>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>
<?php require __DIR__ . '/../includes/pie.php'; ?>
