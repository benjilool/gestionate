<?php
// ---------------------------------------------------------------
// PLAN DEL DÍA CON PRONÓSTICO (función innovadora de GestiÓnate)
//
// Con los pedidos que ya quedaron registrados, el sistema calcula
// qué va a pasar el próximo día de atención:
//   1) Cuántas porciones de cada plato se van a vender.
//   2) En qué media hora se concentra la hora punta.
//   3) Cuánto hay que encargar de cada ingrediente.
//   4) Cuánta venta se perdería si no se repone el stock (en pesos).
//
// Se adapta a cómo trabaja cada local:
//   - Ciclo de compra: se puede planificar 1 día, varios días, la semana o el mes.
//   - Menú flexible: el administrador marca qué platos va a ofrecer; la demanda
//     de cada categoría se reparte entre los platos marcados.
//   - Ajuste manual de la demanda (feriado, lluvia, día de pago).
//
// Método (simple, para poder explicarlo): PROMEDIO de los mismos
// días de la semana anteriores. Ej: para un miércoles se promedian
// los miércoles de las últimas 8 semanas. Si todavía no hay ventas
// de ese día de la semana, se usa el promedio de todos los días.
//
// No usa tablas nuevas: lee pedidos, detalle_pedidos, platos,
// plato_ingredientes e ingredientes.
// ---------------------------------------------------------------

const PLAN_SEMANAS = 8;       // semanas hacia atrás que se miran
const PLAN_MARGEN  = 0.10;    // 10 % extra de seguridad en la compra

// Devuelve las ventas pasadas agrupadas por día, plato y tramo de media hora.
// $dia_semana: 1 = domingo ... 7 = sábado (como DAYOFWEEK de MySQL), o 0 para todos los días.
// $antes_de: solo se miran los días anteriores a esa fecha (AAAA-MM-DD).
function plan_historial(PDO $pdo, int $dia_semana, string $antes_de): array
{
    $sql = "SELECT DATE(p.fecha_hora_ingreso) AS dia,
                   dp.id_plato,
                   FLOOR(TIME_TO_SEC(TIME(p.fecha_hora_ingreso)) / 1800) AS tramo,
                   SUM(dp.cantidad) AS porciones,
                   COUNT(DISTINCT p.id_pedido) AS pedidos
            FROM pedidos p
            JOIN detalle_pedidos dp ON dp.id_pedido = p.id_pedido
            WHERE p.estado <> 'cancelado'
              AND p.fecha_hora_ingreso < ?
              AND p.fecha_hora_ingreso >= ? - INTERVAL ? WEEK"
         . ($dia_semana ? ' AND DAYOFWEEK(p.fecha_hora_ingreso) = ?' : '')
         . ' GROUP BY dia, dp.id_plato, tramo';
    $datos = [$antes_de, $antes_de, PLAN_SEMANAS];
    if ($dia_semana) {
        $datos[] = $dia_semana;
    }
    $consulta = $pdo->prepare($sql);
    $consulta->execute($datos);
    return $consulta->fetchAll();
}

// Calcula el pronóstico para una fecha.
// Devuelve: días usados, base ('dia', 'general' o 'ninguna'), porciones por plato
// (promedio, mínimo y máximo), porciones por tramo de media hora y por plato en cada tramo.
function plan_pronostico(PDO $pdo, string $fecha, ?string $antes_de = null): array
{
    $antes_de   = $antes_de ?? date('Y-m-d');          // por defecto no se cuenta el día de hoy (está incompleto)
    $dia_semana = (int) date('w', strtotime($fecha)) + 1;

    // Dos fechas con el mismo día de la semana dan el mismo resultado: se guarda para no repetir consultas
    static $guardado = [];
    $clave = $dia_semana . '|' . $antes_de;
    if (isset($guardado[$clave])) {
        return $guardado[$clave];
    }

    $filas = plan_historial($pdo, $dia_semana, $antes_de);
    $base  = 'dia';
    if (!$filas) {
        $filas = plan_historial($pdo, 0, $antes_de);
        $base  = $filas ? 'general' : 'ninguna';
    }

    // Sumar por día y plato, y por tramo
    $por_dia = [];      // [dia][id_plato] => porciones
    $tramos  = [];      // [tramo] => porciones (suma de todos los días)
    $tramos_plato = []; // [tramo][id_plato] => porciones (suma)
    foreach ($filas as $f) {
        $por_dia[$f['dia']][$f['id_plato']] = ($por_dia[$f['dia']][$f['id_plato']] ?? 0) + $f['porciones'];
        $tramos[$f['tramo']] = ($tramos[$f['tramo']] ?? 0) + $f['porciones'];
        $tramos_plato[$f['tramo']][$f['id_plato']] = ($tramos_plato[$f['tramo']][$f['id_plato']] ?? 0) + $f['porciones'];
    }
    $dias = count($por_dia);

    // Promedio, mínimo y máximo de cada plato (un día sin ventas de ese plato cuenta como 0)
    $platos = [];
    foreach ($por_dia as $ventas) {
        foreach ($ventas as $id_plato => $porciones) {
            $platos[$id_plato]['valores'][] = (float) $porciones;
        }
    }
    foreach ($platos as $id_plato => $p) {
        $valores = array_pad($p['valores'], $dias, 0.0);
        $platos[$id_plato] = [
            'promedio' => array_sum($valores) / $dias,
            'minimo'   => min($valores),
            'maximo'   => max($valores),
        ];
    }

    // Promedio por tramo de media hora
    ksort($tramos);
    foreach ($tramos as $t => $suma) {
        $tramos[$t] = $suma / $dias;
        foreach ($tramos_plato[$t] as $id_plato => $s) {
            $tramos_plato[$t][$id_plato] = $s / $dias;
        }
    }

    return $guardado[$clave] = ['dias' => $dias, 'base' => $base, 'platos' => $platos, 'tramos' => $tramos, 'tramos_plato' => $tramos_plato];
}

// Próximos días de atención, partiendo de mañana.
// Si el historial muestra que un día de la semana nunca se abre (ej: domingo), se salta.
function plan_proximos_dias(PDO $pdo, int $cantidad): array
{
    $abiertos = $pdo->query("SELECT DISTINCT DAYOFWEEK(fecha_hora_ingreso) FROM pedidos
                             WHERE fecha_hora_ingreso < CURDATE()
                               AND fecha_hora_ingreso >= CURDATE() - INTERVAL " . PLAN_SEMANAS . " WEEK")->fetchAll(PDO::FETCH_COLUMN);
    $dias_con_venta = (int) $pdo->query("SELECT COUNT(DISTINCT DATE(fecha_hora_ingreso)) FROM pedidos
                                         WHERE fecha_hora_ingreso < CURDATE()")->fetchColumn();
    $fechas = [];
    for ($n = 1; $n <= 60 && count($fechas) < $cantidad; $n++) {
        $fecha = date('Y-m-d', strtotime("+$n day"));
        $dia_semana = (int) date('w', strtotime($fecha)) + 1;
        // Solo se salta un día si ya hay al menos una semana de historial y ese día nunca tuvo ventas
        if ($dias_con_venta >= 6 && !in_array($dia_semana, $abiertos)) {
            continue;
        }
        $fechas[] = $fecha;
    }
    return $fechas;
}

// Pronóstico de un período (varios días): suma el pronóstico de cada día.
function plan_periodo(PDO $pdo, array $fechas): array
{
    $platos = [];
    $dias = 0;
    $base = 'ninguna';
    foreach ($fechas as $fecha) {
        $p = plan_pronostico($pdo, $fecha);
        $dias = max($dias, $p['dias']);
        if ($p['base'] === 'dia' || $base === 'ninguna') {
            $base = $p['base'];
        }
        foreach ($p['platos'] as $id => $v) {
            foreach (['promedio', 'minimo', 'maximo'] as $k) {
                $platos[$id][$k] = ($platos[$id][$k] ?? 0) + $v[$k];
            }
        }
    }
    return ['platos' => $platos, 'dias' => $dias, 'base' => $base];
}

// MENÚ FLEXIBLE: reparte la demanda entre los platos que el local SÍ va a ofrecer.
// La idea: la gente que llega a almorzar es más o menos la misma; si hoy no hay
// "Pastel de papas", esas personas piden otro plato de la misma categoría.
//   $platos:   pronóstico por plato (lo que se vendía históricamente)
//   $catalogo: id_plato => id_categoria de todos los platos
//   $menu:     ids de los platos que se van a ofrecer
//   $ajuste:   1.0 = normal, 1.2 = 20 % más de demanda, 0.8 = 20 % menos
function plan_repartir(array $platos, array $catalogo, array $menu, float $ajuste = 1.0): array
{
    // Demanda total de cada categoría (con todos los platos que se han vendido)
    $total_categoria = [];
    foreach ($platos as $id => $v) {
        $cat = $catalogo[$id] ?? null;
        if ($cat !== null) {
            foreach (['promedio', 'minimo', 'maximo'] as $k) {
                $total_categoria[$cat][$k] = ($total_categoria[$cat][$k] ?? 0) + $v[$k];
            }
        }
    }

    // Peso de cada plato del menú dentro de su categoría: lo que se ha vendido.
    // Un plato nuevo (sin ventas) recibe el peso promedio de sus compañeros.
    $pesos = [];
    foreach ($menu as $id) {
        $cat = $catalogo[$id] ?? null;
        if ($cat !== null) {
            $pesos[$cat][$id] = $platos[$id]['promedio'] ?? null;
        }
    }
    $resultado = [];
    foreach ($pesos as $cat => $lista) {
        $conocidos = array_filter($lista, fn($p) => $p !== null && $p > 0);
        $peso_nuevo = $conocidos ? array_sum($conocidos) / count($conocidos) : 1;
        $lista = array_map(fn($p) => ($p !== null && $p > 0) ? $p : $peso_nuevo, $lista);
        $suma  = array_sum($lista);
        foreach ($lista as $id => $peso) {
            $parte = $suma > 0 ? $peso / $suma : 0;
            $resultado[$id] = [
                'promedio' => ($total_categoria[$cat]['promedio'] ?? 0) * $parte * $ajuste,
                'minimo'   => ($total_categoria[$cat]['minimo'] ?? 0) * $parte * $ajuste,
                'maximo'   => ($total_categoria[$cat]['maximo'] ?? 0) * $parte * $ajuste,
                'nuevo'    => !isset($platos[$id]),   // true = plato sin ventas anteriores
            ];
        }
    }
    return $resultado;
}

// Convierte un número de tramo en hora: 26 -> "13:00" (cada tramo dura 30 minutos)
function plan_hora(int $tramo): string
{
    return sprintf('%02d:%02d', intdiv($tramo, 2), $tramo % 2 * 30);
}

// Redondea hacia arriba a una cantidad cómoda de comprar: medio kilo o litro, 100 gr o ml, 1 unidad
function plan_redondear_compra(float $cantidad, string $unidad): float
{
    $paso = ['kg' => 0.5, 'litro' => 0.5, 'gr' => 100, 'ml' => 100, 'unidad' => 1][$unidad] ?? 1;
    return ceil(round($cantidad / $paso, 4)) * $paso;
}

// Qué tan bien le fue al pronóstico el último día con ventas (antes de hoy):
// se calcula el pronóstico de ese día usando solo los días anteriores a él
// y se compara con lo que realmente se vendió.
function plan_acierto(PDO $pdo): ?array
{
    $ultimo = $pdo->query("SELECT DATE(MAX(fecha_hora_ingreso)) FROM pedidos
                           WHERE fecha_hora_ingreso < CURDATE() AND estado <> 'cancelado'")->fetchColumn();
    if (!$ultimo) {
        return null;
    }
    $pronostico = plan_pronostico($pdo, $ultimo, $ultimo);
    if ($pronostico['base'] === 'ninguna') {
        return null;
    }
    $consulta = $pdo->prepare("SELECT COALESCE(SUM(dp.cantidad), 0)
                               FROM pedidos p JOIN detalle_pedidos dp ON dp.id_pedido = p.id_pedido
                               WHERE DATE(p.fecha_hora_ingreso) = ? AND p.estado <> 'cancelado'");
    $consulta->execute([$ultimo]);
    $real     = (float) $consulta->fetchColumn();
    $esperado = array_sum(array_column($pronostico['platos'], 'promedio'));
    if ($real <= 0 || $esperado <= 0) {
        return null;
    }
    // Acierto = 100 % menos el error. Ej: esperaba 90 y fueron 100 -> error 10 % -> acierto 90 %
    $acierto = max(0, 100 - abs($esperado - $real) * 100 / $real);
    return ['fecha' => $ultimo, 'esperado' => $esperado, 'real' => $real, 'acierto' => $acierto];
}
