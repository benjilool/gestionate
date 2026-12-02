<?php
// ---------------------------------------------------------------
// PLAN DEL DÍA (función innovadora): pantalla del administrador.
// El administrador elige para cuántos días compra, qué platos va a
// ofrecer y si espera más o menos gente. El sistema responde: porciones
// por plato, hora punta, compra sugerida y la venta que se perdería
// si no se repone el stock. Los cálculos están en includes/plan.php.
// ---------------------------------------------------------------
require_once __DIR__ . '/../includes/sesion.php';
require_once __DIR__ . '/../includes/radar.php';
require_once __DIR__ . '/../includes/plan.php';
$usuario = requerir_rol(['administrador']);
$titulo  = 'Plan del día';

$dias_semana = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];

// ---- Lo que elige el administrador (llega por la dirección de la página) ----

// a) Para cuántos días de atención se compra. Cada local trabaja distinto.
$ciclos = [1 => 'Solo mañana', 3 => '3 días', 6 => 'La semana', 24 => 'El mes'];
$dias_plan = filter_var($_GET['dias'] ?? CICLO_COMPRA_DIAS, FILTER_VALIDATE_INT);
if (!isset($ciclos[$dias_plan])) {
    $dias_plan = isset($ciclos[CICLO_COMPRA_DIAS]) ? CICLO_COMPRA_DIAS : 1;
}

// b) Ajuste de la demanda: feriado, lluvia, día de pago...
$ajustes = [-30 => '30 % menos', -20 => '20 % menos', -10 => '10 % menos', 0 => 'Normal',
            10 => '10 % más', 20 => '20 % más', 30 => '30 % más', 50 => '50 % más'];
$ajuste = filter_var($_GET['ajuste'] ?? 0, FILTER_VALIDATE_INT);
if (!isset($ajustes[$ajuste])) {
    $ajuste = 0;
}

// c) Menú que se va a ofrecer. Se miran TODOS los platos, también los que hoy están fuera de la carta.
$radar    = radar_porciones($pdo, true);
$catalogo = array_map(fn($p) => (int) $p['id_categoria'], $radar);   // id_plato => id_categoria
if (isset($_GET['armado'])) {
    // El administrador marcó los platos a mano
    $marcados = is_array($_GET['menu'] ?? null) ? $_GET['menu'] : [];
    $menu = array_values(array_filter(array_map('intval', array_filter($marcados, 'is_scalar')), fn($id) => isset($radar[$id])));
} else {
    // Por defecto: la carta de hoy (los platos que no están inactivos)
    $menu = array_keys(array_filter($radar, fn($p) => $p['estado'] !== 'inactivo'));
}

// 1) Pronóstico del período: se suma el de cada día y se reparte entre los platos del menú
$fechas     = plan_proximos_dias($pdo, $dias_plan);
$fecha      = $fechas[0];
$nombre_dia = $dias_semana[(int) date('w', strtotime($fecha))];
$es_manana  = $fecha === date('Y-m-d', strtotime('+1 day'));
$periodo    = plan_periodo($pdo, $fechas);
$hay_datos  = $periodo['base'] !== 'ninguna';
$reparto    = plan_repartir($periodo['platos'], $catalogo, $menu, 1 + $ajuste / 100);
// El primer día por separado: sirve para la hora punta y para saber si lo que hay alcanza para un día
$pronostico = plan_pronostico($pdo, $fecha);
$primer_dia = plan_repartir($pronostico['platos'], $catalogo, $menu, 1 + $ajuste / 100);

// Texto del período. Ej: "mañana miércoles 02/12" o "los próximos 3 días de atención (02/12 al 04/12)"
$texto_periodo = $dias_plan === 1
    ? ($es_manana ? 'mañana ' : 'el ') . $nombre_dia . ' ' . date('d/m', strtotime($fecha))
    : 'los próximos ' . count($fechas) . ' días de atención (' . date('d/m', strtotime($fecha)) . ' al ' . date('d/m', strtotime(end($fechas))) . ')';

// 2) Cada plato del menú: lo que se espera vender y lo que alcanza con el stock de ahora
$filas_platos = [];
$total_porciones = 0;
$venta_esperada  = 0;
$venta_en_riesgo = 0;
foreach ($reparto as $id => $p) {
    $plato    = $radar[$id];
    $esperado = (int) round($p['promedio']);
    // Faltan = lo que se espera vender menos lo que alcanza con el stock actual
    $alcanza  = $plato['porciones'];                       // null = plato sin receta
    $faltan   = $alcanza === null ? 0 : max(0, $esperado - $alcanza);
    $filas_platos[] = $plato + ['esperado' => $esperado, 'minimo' => (int) round($p['minimo']), 'maximo' => (int) round($p['maximo']),
                                'nuevo' => $p['nuevo'], 'faltan' => $faltan, 'riesgo' => $faltan * $plato['precio']];
    $total_porciones += $esperado;
    $venta_esperada  += $esperado * $plato['precio'];
    $venta_en_riesgo += $faltan * $plato['precio'];
}
usort($filas_platos, fn($a, $b) => $b['esperado'] <=> $a['esperado']);

// 3) Hora punta de un día: la media hora con más porciones, y qué dejar avanzado para ese momento
$tramos = array_map(fn($c) => $c * (1 + $ajuste / 100), $pronostico['tramos']);
$tramo_peak = $tramos ? array_keys($tramos, max($tramos))[0] : null;
$max_tramo  = $tramos ? max($tramos) : 1;
$avanzar    = [];   // porciones por plato en la media hora punta
// Solo platos que se cocinan (5 minutos o más): una bebida o un postre listo no se "avanza"
$minutos_plato = $pdo->query('SELECT id_plato, tiempo_preparacion_minutos FROM platos')->fetchAll(PDO::FETCH_KEY_PAIR);
if ($tramo_peak !== null) {
    // Parte del día que se vende en esa media hora (ej: 0,25 = la cuarta parte)
    $parte_punta = $tramos[$tramo_peak] / array_sum($tramos);
    foreach ($primer_dia as $id => $p) {
        $cantidad = (int) round($p['promedio'] * $parte_punta);
        if ($cantidad >= 1 && ($minutos_plato[$id] ?? 0) >= 5) {
            $avanzar[$radar[$id]['nombre']] = $cantidad;
        }
    }
    arsort($avanzar);
}

// 4) Compra sugerida: lo que usan las porciones esperadas (según receta) + margen - stock actual
$recetas = $pdo->query('SELECT id_plato, id_ingrediente, cantidad_requerida FROM plato_ingredientes')->fetchAll();
$necesidad = [];   // id_ingrediente => cantidad que se usará
foreach ($recetas as $r) {
    $porciones = $reparto[$r['id_plato']]['promedio'] ?? 0;
    $necesidad[$r['id_ingrediente']] = ($necesidad[$r['id_ingrediente']] ?? 0) + $porciones * $r['cantidad_requerida'];
}
$ingredientes = $pdo->query('SELECT id_ingrediente, nombre, unidad_medida, stock_actual, stock_minimo_alerta
                             FROM ingredientes ORDER BY nombre')->fetchAll();
$compras = [];
foreach ($ingredientes as $i) {
    $uso       = $necesidad[$i['id_ingrediente']] ?? 0;
    // Nunca menos que el stock mínimo, pero solo para ingredientes que este menú usa
    $necesario = $uso > 0 ? max($uso * (1 + PLAN_MARGEN), (float) $i['stock_minimo_alerta']) : 0;
    $falta     = $necesario - (float) $i['stock_actual'];
    $compras[] = $i + ['uso' => $uso, 'encargar' => $falta > 0 ? plan_redondear_compra($falta, $i['unidad_medida']) : 0];
}
usort($compras, fn($a, $b) => [$b['encargar'] > 0, $a['nombre']] <=> [$a['encargar'] > 0, $b['nombre']]);
$por_encargar = array_filter($compras, fn($c) => $c['encargar'] > 0);

// 5) "¿Qué puedo ofrecer con lo que tengo?": para cada plato, si el stock de ahora
//    alcanza para lo que se vendería en un día normal.
$por_categoria = [];
foreach ($radar as $id => $plato) {
    $un_dia = isset($primer_dia[$id]) ? (int) round($primer_dia[$id]['promedio']) : null;   // null = no está en el menú elegido
    if ($plato['porciones'] === null) {
        $alcance = 'libre';                                   // sin receta: no depende del stock
    } elseif ($plato['porciones'] <= 0) {
        $alcance = 'nada';
    } elseif ($un_dia !== null && $plato['porciones'] < $un_dia) {
        $alcance = 'parte';
    } else {
        $alcance = 'todo';
    }
    $por_categoria[$plato['nombre_categoria']][] = $plato + ['en_menu' => in_array($id, $menu), 'un_dia' => $un_dia, 'alcance' => $alcance];
}

// Texto listo para mandar al proveedor
$texto_pedido = 'Pedido ' . NOMBRE_LOCAL . ' para ' . $texto_periodo . ":\n";
foreach ($por_encargar as $c) {
    $texto_pedido .= '- ' . $c['nombre'] . ': ' . numero($c['encargar']) . ' ' . unidad($c['unidad_medida'], $c['encargar']) . "\n";
}

// 5) Qué tan bien le fue al pronóstico el último día
$acierto = plan_acierto($pdo);

require __DIR__ . '/../includes/encabezado.php';
?>
<div class="cabecera">
    <div>
        <h1>Plan del día</h1>
        <p class="subtitulo">Para <strong><?= e($texto_periodo) ?></strong></p>
    </div>
</div>

<!-- Las dos mitades del ciclo: planificar y comprobar -->
<nav class="chips mb-3 no-imprimir" aria-label="Plan y resumen">
    <a class="chip activo" href="<?= URL_BASE ?>/admin/plan.php" aria-current="page"><?= icono('plan', 18) ?> Plan</a>
    <a class="chip" href="<?= URL_BASE ?>/admin/resumen.php"><?= icono('check', 18) ?> Resumen del día</a>
</nav>

<!-- El administrador arma el plan a su manera: cada local compra y cocina distinto -->
<form method="get" class="card mb-4 no-imprimir" id="armar-plan">
    <input type="hidden" name="armado" value="1">
    <div class="card-header">
        <span><?= icono('plan', 18) ?> Arma tu plan</span>
        
    </div>
    <div class="card-body">
        <div class="row g-3 mb-3">
            <div class="col-sm-6 col-lg-4">
                <label class="form-label fw-semibold" for="dias">¿Para cuánto compras?</label>
                <select class="form-select" id="dias" name="dias">
                    <?php foreach ($ciclos as $valor => $texto): ?>
                        <option value="<?= e($valor) ?>" <?= $valor === $dias_plan ? 'selected' : '' ?>><?= e($texto) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-sm-6 col-lg-4">
                <label class="form-label fw-semibold" for="ajuste">¿Cuánta gente esperas?</label>
                <select class="form-select" id="ajuste" name="ajuste" aria-describedby="ayuda-ajuste">
                    <?php foreach ($ajustes as $valor => $texto): ?>
                        <option value="<?= e($valor) ?>" <?= $valor === $ajuste ? 'selected' : '' ?>><?= e($texto) ?></option>
                    <?php endforeach; ?>
                </select>
                <div class="form-text" id="ayuda-ajuste">Feriado, lluvia, día de pago.</div>
            </div>
        </div>

        <fieldset>
            <legend class="form-label fw-semibold fs-6 mb-1">¿Qué vas a ofrecer?</legend>
            <?php foreach ($por_categoria as $categoria => $platos_cat): ?>
                <div class="grupo-menu">
                    <span class="nombre-grupo"><?= e($categoria) ?></span>
                    <div class="d-flex flex-wrap gap-2">
                        <?php foreach ($platos_cat as $pl): ?>
                            <input class="btn-check" type="checkbox" name="menu[]" value="<?= e($pl['id_plato']) ?>" id="menu-<?= e($pl['id_plato']) ?>"
                                   data-alcance="<?= e($pl['alcance']) ?>" <?= $pl['en_menu'] ? 'checked' : '' ?>>
                            <label class="chip-plato <?= e($pl['alcance']) ?>" for="menu-<?= e($pl['id_plato']) ?>">
                                <span class="marca-chip" aria-hidden="true"></span>
                                <?= miniatura('plato', $pl['id_plato'], $pl['nombre'], 'chica') ?>
                                <span><?= e($pl['nombre']) ?><?php if ($pl['estado'] === 'inactivo'): ?> <small>(fuera de la carta)</small><?php endif; ?></span>
                                <span class="porc">
                                    <?php if ($pl['alcance'] === 'libre'): ?>sin receta
                                    <?php elseif ($pl['alcance'] === 'nada'): ?>no alcanza<?= $pl['limitante'] ? ': falta ' . e(mb_strtolower($pl['limitante'])) : '' ?>
                                    <?php else: ?><?= e($pl['porciones'] > 999 ? '+999' : $pl['porciones']) ?> porc.
                                    <?php endif; ?>
                                </span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </fieldset>

        <div class="d-flex flex-wrap gap-2 mt-3">
            <button class="btn btn-primario" type="submit"><?= icono('check', 18) ?> Calcular plan</button>
            <button class="btn btn-outline-dark" type="button" id="solo-lo-que-hay" title="Marca solo los platos que se pueden preparar con el stock actual">
                <?= icono('inventario', 18) ?> ¿Qué puedo ofrecer con lo que tengo?
            </button>
            <a class="btn btn-link" href="<?= URL_BASE ?>/admin/plan.php">Volver a la carta de hoy</a>
        </div>
    </div>
</form>

<?php if (!$menu): ?>
    <div class="tarjeta-hero text-center py-5">
        <span class="icono-redondo naranjo mb-2"><?= icono('alerta') ?></span>
        <p class="fs-5 fw-bold mb-1">No hay ningún plato marcado.</p>
        <p class="text-muted mb-0">Marca al menos un plato en "¿Qué vas a ofrecer?" y presiona "Calcular plan".</p>
    </div>
<?php elseif (!$hay_datos): ?>
    <div class="tarjeta-hero text-center py-5">
        <span class="icono-redondo mb-2"><?= icono('plan') ?></span>
        <p class="fs-5 fw-bold mb-1">Todavía no hay días de venta para calcular el plan.</p>
        <p class="text-muted mb-0">El pronóstico aparece solo desde el segundo día de uso. Para verlo ahora con datos de prueba, importa <code>bd/Historial_de_prueba.sql</code>.</p>
    </div>
<?php else: ?>

<!-- Resumen del pronóstico -->
<div class="row g-3 mb-4">
    <div class="col-6 col-xl-3">
        <div class="dato">
            <span class="icono-redondo"><?= icono('platos') ?></span>
            <div class="numero"><?= e($total_porciones) ?></div>
            <div class="etiqueta">Porciones esperadas<?= $dias_plan > 1 ? ' en ' . e(count($fechas)) . ' días' : '' ?></div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="dato">
            <span class="icono-redondo naranjo"><?= icono('reloj') ?></span>
            <div class="numero"><?= $tramo_peak !== null ? e(plan_hora((int) $tramo_peak)) : '—' ?></div>
            <div class="etiqueta">Hora punta</div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="dato">
            <span class="icono-redondo verde"><?= icono('dinero') ?></span>
            <div class="numero"><?= e(precio($venta_esperada)) ?></div>
            <div class="etiqueta">Venta esperada</div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="dato <?= $venta_en_riesgo > 0 ? 'en-riesgo' : '' ?>">
            <span class="icono-redondo <?= $venta_en_riesgo > 0 ? 'rojo' : 'verde' ?>"><?= icono($venta_en_riesgo > 0 ? 'alerta' : 'check') ?></span>
            <div class="numero"><?= e(precio($venta_en_riesgo)) ?></div>
            <div class="etiqueta">Venta en riesgo</div>
        </div>
    </div>
</div>

<div class="row g-4 mb-4">
    <!-- Porciones por plato -->
    <div class="col-xl-7">
        <div class="card h-100">
            <div class="card-header">
                <span><?= icono('platos', 18) ?> Qué se va a vender</span>
                <span class="small text-muted fw-normal">
                    <?php if ($dias_plan > 1): ?>
                        Suma de <?= e(count($fechas)) ?> días, según lo vendido los mismos días de la semana
                    <?php elseif ($pronostico['base'] === 'dia'): ?>
                        <?= 'Promedio de ' . e($pronostico['dias']) . ' ' . e($nombre_dia) . ($pronostico['dias'] > 1 && !str_ends_with($nombre_dia, 's') ? 's' : '') . ' anterior' . ($pronostico['dias'] > 1 ? 'es' : '') ?>
                    <?php else: ?>
                        <?= 'Promedio de ' . e($pronostico['dias']) . ' días (aún no hay ' . e($nombre_dia) . ' anteriores)' ?>
                    <?php endif; ?>
                </span>
            </div>
            <div class="table-responsive">
                <table class="table align-middle">
                    <thead><tr><th>Plato</th><th class="num">Se esperan</th><th class="num">Rango</th><th class="num">Hay para</th><th class="num">Faltan</th></tr></thead>
                    <tbody>
                    <?php foreach ($filas_platos as $f): ?>
                        <tr>
                            <td class="fw-semibold"><div class="celda-imagen"><?= miniatura('plato', $f['id_plato'], $f['nombre'], 'chica') ?><span><?= e($f['nombre']) ?></span></div><?php if ($f['nuevo']): ?> <span class="badge text-bg-warning">sin historial</span><?php endif; ?></td>
                            <td class="num"><strong class="fs-5" style="color: var(--text-primary)"><?= e($f['esperado']) ?></strong></td>
                            <td class="num text-muted"><?= e($f['minimo']) ?> a <?= e($f['maximo']) ?></td>
                            <td class="num"><?= $f['porciones'] === null ? '<span class="text-muted">sin receta</span>' : e($f['porciones']) ?></td>
                            <td class="num">
                                <?php if ($f['faltan'] > 0): ?>
                                    <span class="badge text-bg-danger"><?= e($f['faltan']) ?></span>
                                    <div class="small text-danger fw-semibold"><?= e(precio($f['riesgo'])) ?></div>
                                <?php else: ?>
                                    <span class="badge text-bg-success">Alcanza</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <details class="ayuda card-body small text-muted pt-2">
                <summary>¿Cómo leer esta tabla?</summary>
                Es una guía, no una orden: "Rango" muestra entre cuánto y cuánto se ha movido la venta y "Hay para" las porciones que da el stock de ahora. Si sacas un plato del menú, su demanda se reparte entre los otros de la misma categoría. "Faltan" son las porciones que no se podrían vender con el stock de ahora, y su valor.
                <?php if (array_filter($filas_platos, fn($f) => $f['nuevo'])): ?>
                    Un plato "sin historial" todavía no tiene ventas: se le calcula lo mismo que al promedio de su categoría.
                <?php endif; ?>
            </details>
        </div>
    </div>

    <!-- Hora punta por media hora -->
    <div class="col-xl-5">
        <div class="card h-100">
            <div class="card-header"><span><?= icono('reloj', 18) ?> Cuándo viene la hora punta</span><span class="small text-muted fw-normal"><?= $dias_plan > 1 ? 'el ' . e($nombre_dia) . ', ' : '' ?>porciones cada 30 min</span></div>
            <div class="card-body">
                <div class="columnas" role="img" aria-label="Porciones esperadas por cada media hora. La hora punta empieza a las <?= e(plan_hora((int) $tramo_peak)) ?>">
                    <?php foreach ($tramos as $t => $cantidad): ?>
                        <div class="columna <?= $t === $tramo_peak ? 'punta' : '' ?>">
                            <span class="valor"><?= e(round($cantidad)) ?></span>
                            <div class="barra" style="height: <?= max(4, round($cantidad * 100 / $max_tramo)) ?>%"></div>
                            <span class="hora"><?= e(plan_hora((int) $t)) ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
                <?php if ($avanzar): ?>
                    <div class="reemplazo mt-3 align-items-start">
                        <?= icono('cocina', 18) ?>
                        <span>
                            <strong>Deja avanzado antes de las <?= e(plan_hora((int) $tramo_peak)) ?>:</strong>
                            <?php $partes = []; foreach ($avanzar as $nombre => $cantidad) { $partes[] = e($cantidad) . ' ' . e($nombre); } echo implode(', ', $partes); ?>.
                        </span>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div class="row g-4">
    <!-- Compra sugerida -->
    <div class="col-xl-7">
        <div class="card h-100">
            <div class="card-header">
                <span><?= icono('carrito', 18) ?> Qué encargar</span>
                
            </div>
            <div class="table-responsive">
                <table class="table align-middle">
                    <thead><tr><th>Ingrediente</th><th class="num">Se va a usar</th><th class="num">Hay ahora</th><th class="num">Encargar</th></tr></thead>
                    <tbody>
                    <?php foreach ($compras as $c): ?>
                        <tr>
                            <td class="fw-semibold"><div class="celda-imagen"><?= miniatura('ingrediente', $c['id_ingrediente'], $c['nombre'], 'chica') ?><span><?= e($c['nombre']) ?></span></div></td>
                            <td class="num"><?= $c['uso'] > 0 ? e(numero(round($c['uso'], 1))) . ' ' . e(unidad($c['unidad_medida'], $c['uso'])) : '—' ?></td>
                            <td class="num"><?= e(numero($c['stock_actual'])) ?> <?= e(unidad($c['unidad_medida'], $c['stock_actual'])) ?></td>
                            <td class="num">
                                <?php if ($c['encargar'] > 0): ?>
                                    <span class="badge text-bg-primary fs-6"><?= e(numero($c['encargar'])) ?> <?= e(unidad($c['unidad_medida'], $c['encargar'])) ?></span>
                                <?php else: ?>
                                    <span class="badge text-bg-success">Alcanza</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-xl-5">
        <div class="card mb-4">
            <div class="card-header"><span><?= icono('pedidos', 18) ?> Pedido listo para enviar</span></div>
            <div class="card-body">
                <?php if (!$por_encargar): ?>
                    <p class="text-success fw-semibold mb-0"><?= icono('check', 18) ?> Con el stock actual alcanza para <?= e($texto_periodo) ?>.</p>
                <?php else: ?>
                    <pre class="texto-pedido" id="texto-pedido"><?= e($texto_pedido) ?></pre>
                    <div class="d-flex gap-2 flex-wrap no-imprimir">
                        <button class="btn btn-primario flex-grow-1" type="button" data-copiar="#texto-pedido">Copiar pedido</button>
                        <a class="btn btn-outline-success" href="https://wa.me/?text=<?= rawurlencode($texto_pedido) ?>" target="_blank" rel="noopener">WhatsApp</a>
                        <button class="btn btn-outline-dark" type="button" onclick="window.print()">Imprimir</button>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Qué tan confiable es el pronóstico -->
        <div class="card">
            <div class="card-header"><span><?= icono('ayuda', 18) ?> ¿Se puede confiar?</span></div>
            <div class="card-body">
                <?php if ($acierto): ?>
                    <div class="d-flex align-items-center gap-3 mb-3">
                        <div class="anillo" style="--valor: <?= e(round($acierto['acierto'])) ?>; width: 96px; height: 96px" role="img" aria-label="Acierto de <?= e(round($acierto['acierto'])) ?> por ciento">
                            <span style="width: 72px; height: 72px; font-size: 1.25rem"><?= e(round($acierto['acierto'])) ?>%</span>
                        </div>
                        <div>
                            <div class="fw-bold" style="color: var(--text-primary)">Acierto del último día (<?= e(date('d/m', strtotime($acierto['fecha']))) ?>)</div>
                            <div class="small text-muted">Se esperaban <?= e(round($acierto['esperado'])) ?> porciones y se vendieron <?= e(round($acierto['real'])) ?>.</div>
                        </div>
                    </div>
                <?php endif; ?>
                <p class="small text-muted mb-0">
                    El plan promedia los mismos días de la semana de las últimas <?= PLAN_SEMANAS ?> semanas, con los pedidos que el garzón ya registra. Nadie tiene que anotar nada extra, y mientras más días de uso, mejor calcula.
                </p>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>
<?php require __DIR__ . '/../includes/pie.php'; ?>
