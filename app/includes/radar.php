<?php
// ---------------------------------------------------------------
// PORCIONES DISPONIBLES
//
// Calcula, para cada plato del menú, cuántas porciones quedan según la
// receta y el stock actual, y a qué hora se agotaría al ritmo de venta
// de la última hora. Lo usan "Nuevo pedido" (garzón), el panel del
// administrador y el Plan del día.
//
// No necesita tablas nuevas: usa platos, plato_ingredientes, ingredientes
// y movimientos_inventario (las salidas por venta).
// ---------------------------------------------------------------

// Minutos hacia atrás que se miran para calcular el ritmo de venta
const RADAR_VENTANA_MIN = 60;
// Mínimo de minutos para el cálculo (evita predicciones exageradas
// cuando recién se vendió el primer plato del día)
const RADAR_VENTANA_MINIMA = 15;
// Porciones extra que se sugieren comprar para los platos en riesgo
const RADAR_PORCIONES_COMPRA = 10;

// $incluir_inactivos = true agrega también los platos fuera del menú (sirve para
// ver qué se podría ofrecer con el stock que hay).
function radar_porciones(PDO $pdo, bool $incluir_inactivos = false): array
{
    // 1) Platos activos con su categoría
    $platos = $pdo->query("SELECT p.id_plato, p.nombre, p.precio, p.estado, p.id_categoria, c.nombre_categoria
                           FROM platos p JOIN categorias_platos c ON c.id_categoria = p.id_categoria
                           " . ($incluir_inactivos ? '' : "WHERE p.estado <> 'inactivo'") . "
                           ORDER BY c.id_categoria, p.nombre")->fetchAll();

    // 2) Recetas con el stock de cada ingrediente
    $filas = $pdo->query('SELECT pi.id_plato, pi.id_ingrediente, pi.cantidad_requerida,
                                 i.nombre, i.unidad_medida, i.stock_actual
                          FROM plato_ingredientes pi
                          JOIN ingredientes i ON i.id_ingrediente = pi.id_ingrediente')->fetchAll();
    $recetas = [];
    foreach ($filas as $f) {
        $recetas[$f['id_plato']][] = $f;
    }

    // 3) Ritmo de venta: cuánto salió de cada ingrediente en la última hora
    $consulta = $pdo->prepare("SELECT id_ingrediente, SUM(cantidad) AS usado
                               FROM movimientos_inventario
                               WHERE tipo = 'salida_venta' AND fecha >= NOW() - INTERVAL ? MINUTE
                               GROUP BY id_ingrediente");
    $consulta->execute([RADAR_VENTANA_MIN]);
    $usado = $consulta->fetchAll(PDO::FETCH_KEY_PAIR);

    // ¿Hace cuántos minutos fue la primera venta de esa hora? (para no dividir por 60 si recién partimos)
    $consulta = $pdo->prepare("SELECT TIMESTAMPDIFF(SECOND, MIN(fecha), NOW()) / 60
                               FROM movimientos_inventario
                               WHERE tipo = 'salida_venta' AND fecha >= NOW() - INTERVAL ? MINUTE");
    $consulta->execute([RADAR_VENTANA_MIN]);
    $minutos_con_ventas = (float) $consulta->fetchColumn();
    $ventana = max(RADAR_VENTANA_MINIMA, min(RADAR_VENTANA_MIN, $minutos_con_ventas));

    // 4) Calcular cada plato
    $resultado = [];
    foreach ($platos as $p) {
        $receta = $recetas[$p['id_plato']] ?? [];
        $dato = $p + [
            'porciones'    => null,   // null = sin receta (no se controla stock)
            'limitante'    => null,   // ingrediente que se acaba primero
            'minutos'      => null,   // minutos que faltan para agotarse (null = sin ventas recientes)
            'hora_agotado' => null,
            'compra'       => [],     // qué comprar para tener más porciones
            'reemplazo'    => null,
        ];

        if ($receta) {
            $porciones = PHP_INT_MAX;
            foreach ($receta as $r) {
                // Porciones que alcanzan con este ingrediente (se redondea hacia abajo)
                $alcanza = (int) floor(round($r['stock_actual'] / $r['cantidad_requerida'], 4));
                if ($alcanza < $porciones) {
                    $porciones = $alcanza;
                    $dato['limitante'] = $r['nombre'];
                }

                // Ritmo de este ingrediente por minuto y minutos hasta que no alcance para 1 porción
                $ritmo = (float) ($usado[$r['id_ingrediente']] ?? 0) / $ventana;
                if ($ritmo > 0) {
                    $min = max(0, ($r['stock_actual'] - $r['cantidad_requerida']) / $ritmo);
                    if ($dato['minutos'] === null || $min < $dato['minutos']) {
                        $dato['minutos'] = $min;
                    }
                }

                // Compra sugerida: lo que falta para llegar a 10 porciones más
                $falta = RADAR_PORCIONES_COMPRA * $r['cantidad_requerida'] - $r['stock_actual'];
                if ($falta > 0) {
                    $dato['compra'][] = ['nombre' => $r['nombre'], 'cantidad' => ceil($falta * 10) / 10, 'unidad' => $r['unidad_medida']];
                }
            }
            $dato['porciones'] = $p['estado'] === 'agotado' ? 0 : $porciones;
            if ($dato['minutos'] !== null && $dato['porciones'] > 0) {
                $dato['hora_agotado'] = date('H:i', time() + (int) round($dato['minutos'] * 60));
            }
        }

        $dato['nivel'] = radar_nivel($dato);
        $resultado[$p['id_plato']] = $dato;
    }

    // 5) Reemplazo: para cada plato agotado o crítico, el de su misma categoría con más porciones
    foreach ($resultado as $id => $dato) {
        if (!in_array($dato['nivel'], ['agotado', 'critico'], true)) {
            continue;
        }
        $resultado[$id]['reemplazo'] = radar_reemplazo($resultado, $dato);
    }

    return $resultado;
}

// Busca qué ofrecer en lugar de un plato: el de su misma categoría
// que no esté en riesgo y al que le queden más porciones.
function radar_reemplazo(array $radar, array $dato): ?array
{
    $mejor = null;
    foreach ($radar as $otro) {
        if ($otro['id_plato'] === $dato['id_plato'] || $otro['id_categoria'] !== $dato['id_categoria']) {
            continue;
        }
        if (!in_array($otro['nivel'], ['ok', 'atencion', 'sin_receta'], true)) {
            continue;
        }
        // Un plato sin receta cuenta como "hay", pero se prefiere uno con porciones conocidas
        $puntaje = $otro['porciones'] ?? 5;
        if ($mejor === null || $puntaje > $mejor[1]) {
            $mejor = [$otro, $puntaje];
        }
    }
    return $mejor ? ['nombre' => $mejor[0]['nombre'], 'porciones' => $mejor[0]['porciones']] : null;
}

// Nivel de riesgo del plato (sirve para el color)
//  agotado: ya no se puede vender
//  critico: quedan 3 porciones o menos, o se agota en 30 minutos o menos
//  atencion: quedan 8 o menos, o se agota en 90 minutos o menos
//  ok: alcanza tranquilo
function radar_nivel(array $dato): string
{
    if ($dato['porciones'] === null) {
        return 'sin_receta';
    }
    if ($dato['porciones'] <= 0) {
        return 'agotado';
    }
    $min = $dato['minutos'];
    if ($dato['porciones'] <= 3 || ($min !== null && $min <= 30)) {
        return 'critico';
    }
    if ($dato['porciones'] <= 8 || ($min !== null && $min <= 90)) {
        return 'atencion';
    }
    return 'ok';
}

// Textos y colores de cada nivel (los usan todas las pantallas)
const RADAR_TEXTO = [
    'agotado'    => 'Agotado',
    'critico'    => 'Por agotarse',
    'atencion'   => 'Atención',
    'ok'         => 'Alcanza',
    'sin_receta' => 'Sin receta',
];

// Frase corta para mostrar debajo del plato. Ej: "Quedan 4 · se agota cerca de las 14:20"
function radar_frase(array $dato): string
{
    if ($dato['nivel'] === 'sin_receta') {
        return 'Sin receta: no descuenta stock';
    }
    if ($dato['nivel'] === 'agotado') {
        return $dato['limitante'] ? 'Sin stock: falta ' . $dato['limitante'] : 'Sin stock';
    }
    $frase = $dato['porciones'] === 1 ? 'Queda 1 porción' : 'Quedan ' . $dato['porciones'] . ' porciones';
    if ($dato['hora_agotado'] && $dato['minutos'] <= 240) {
        $frase .= ' · se agota cerca de las ' . $dato['hora_agotado'];
    }
    return $frase;
}

// Etiqueta de color lista para imprimir
function radar_etiqueta(array $dato): string
{
    if ($dato['nivel'] === 'sin_receta') {
        return '';
    }
    $texto = $dato['nivel'] === 'agotado' ? 'Agotado' : ($dato['porciones'] > 99 ? '+99' : $dato['porciones']) . ' porc.';
    return '<span class="etiqueta-radar ' . e($dato['nivel']) . '">' . e($texto) . '</span>';
}

// Cuenta los platos en cada nivel (para los resúmenes)
function radar_resumen(array $radar): array
{
    $resumen = ['agotado' => 0, 'critico' => 0, 'atencion' => 0, 'ok' => 0, 'sin_receta' => 0];
    foreach ($radar as $dato) {
        $resumen[$dato['nivel']]++;
    }
    return $resumen;
}
