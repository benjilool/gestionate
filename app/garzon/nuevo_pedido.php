<?php
// ---------------------------------------------------------------
// Tomar un pedido nuevo (garzón).
// Todo se guarda en UNA transacción:
//   1) se crea el pedido, 2) se agregan sus platos,
//   3) el procedimiento sp_descontar_stock_pedido revisa la receta
//      y descuenta los ingredientes.
// Si falta algún ingrediente, se deshace todo (rollBack) y el pedido
// no queda guardado. Así nunca se vende algo que no hay.
// ---------------------------------------------------------------
require_once __DIR__ . '/../includes/sesion.php';
require_once __DIR__ . '/../includes/radar.php';
$usuario = requerir_rol(['garzon', 'administrador']);
$titulo  = 'Nuevo pedido';

// Platos que se pueden ofrecer (los inactivos no aparecen)
$platos = $pdo->query("SELECT p.id_plato, p.nombre, p.precio, p.estado, c.nombre_categoria
                       FROM platos p JOIN categorias_platos c ON c.id_categoria = p.id_categoria
                       WHERE p.estado <> 'inactivo'
                       ORDER BY c.id_categoria, p.nombre")->fetchAll();

// Mesas con un pedido de hoy que todavía no se entrega (para pintarlas como "con pedido").
// No hay tabla de mesas: se mira la tabla pedidos.
$mesas_ocupadas = $pdo->query("SELECT numero_mesa, COUNT(*) AS pedidos FROM pedidos
                               WHERE tipo_pedido = 'local' AND numero_mesa IS NOT NULL
                                 AND estado IN ('pendiente', 'en_preparacion', 'listo')
                                 AND DATE(fecha_hora_ingreso) = CURDATE()
                               GROUP BY numero_mesa")->fetchAll(PDO::FETCH_KEY_PAIR);

$errores  = [];
$rechazado = false;   // true si la BD rechazó el pedido (por ejemplo, falta stock)
$tipo     = 'local';
$mesa     = '';
$cantidades    = [];   // id_plato => cantidad
$observaciones = [];   // id_plato => texto

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validar_csrf();
    $tipo          = post_texto('tipo_pedido');
    $mesa          = post_texto('numero_mesa');
    $cantidades    = post_lista('cantidad');
    $observaciones = post_lista('observaciones');

    // 1) Revisar los datos del formulario
    if (!in_array($tipo, ['local', 'llevar'], true)) {
        $errores[] = 'Tipo de pedido no válido.';
    }
    // La mesa debe ser una de las que existen (1 a CANTIDAD_MESAS)
    if ($tipo === 'local' && !(ctype_digit($mesa) && (int) $mesa >= 1 && (int) $mesa <= CANTIDAD_MESAS)) {
        $errores[] = 'Elige la mesa.';
    } elseif ($tipo === 'local') {
        $mesa = (string) (int) $mesa;
    }
    if ($tipo === 'llevar') {
        $mesa = '';   // un pedido para llevar no tiene mesa
    }

    // Juntar solo los platos con cantidad mayor que 0
    $lineas = [];
    $ids_validos = array_column($platos, 'id_plato');
    foreach ($cantidades as $id_plato => $cant) {
        $id_plato = (int) $id_plato;
        $cant     = (int) $cant;
        if ($cant <= 0) {
            continue;
        }
        if (!in_array($id_plato, $ids_validos) || $cant > 50) {
            $errores[] = 'Hay una cantidad o un plato no válido.';
            break;
        }
        $obs = $observaciones[$id_plato] ?? '';
        $obs = is_string($obs) ? trim($obs) : '';
        $lineas[] = [$id_plato, $cant, $obs === '' ? null : mb_substr($obs, 0, 255)];
    }
    if (!$errores && !$lineas) {
        $errores[] = 'Agrega al menos un plato al pedido.';
    }

    // 2) Guardar todo en una transacción
    if (!$errores) {
        try {
            $pdo->beginTransaction();

            $nuevo = $pdo->prepare('INSERT INTO pedidos (id_usuario, numero_mesa, tipo_pedido) VALUES (?, ?, ?)');
            $nuevo->execute([$usuario['id_usuario'], $mesa === '' ? null : $mesa, $tipo]);
            $id_pedido = (int) $pdo->lastInsertId();

            $detalle = $pdo->prepare('INSERT INTO detalle_pedidos (id_pedido, id_plato, cantidad, observaciones) VALUES (?, ?, ?, ?)');
            foreach ($lineas as [$id_plato, $cant, $obs]) {
                $detalle->execute([$id_pedido, $id_plato, $cant, $obs]);
            }

            // El procedimiento revisa el stock y lo descuenta. Si no alcanza, lanza un error.
            $descontar = $pdo->prepare('CALL sp_descontar_stock_pedido(?, ?)');
            $descontar->execute([$id_pedido, $usuario['id_usuario']]);
            $descontar->closeCursor();

            $pdo->commit();   // todo salió bien: se guarda
            mensaje('success', "Pedido $id_pedido enviado a cocina.");
            redirigir(URL_BASE . '/garzon/inicio.php');
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();   // algo falló: se deshace todo, como si nunca se hubiera pedido
            }
            $errores[] = 'El pedido no se guardó. ' . mensaje_error_bd($e);
            $rechazado = true;
            // Volver a leer los platos: puede que alguno haya quedado agotado
            $platos = $pdo->query("SELECT p.id_plato, p.nombre, p.precio, p.estado, c.nombre_categoria
                                   FROM platos p JOIN categorias_platos c ON c.id_categoria = p.id_categoria
                                   WHERE p.estado <> 'inactivo'
                                   ORDER BY c.id_categoria, p.nombre")->fetchAll();
        }
    }
}

// Porciones que quedan de cada plato (según la receta y el stock)
$radar = radar_porciones($pdo);

// Si la BD rechazó el pedido, se buscan los platos pedidos que no alcanzan
$sugerencias = [];
if ($rechazado) {
    foreach ($cantidades as $id_plato => $cant) {
        $dato = $radar[(int) $id_plato] ?? null;
        if ($dato && (int) $cant > 0 && $dato['porciones'] !== null && (int) $cant > $dato['porciones']) {
            $sugerencias[] = $dato + ['pedido' => (int) $cant];
        }
    }
}

// Lista de categorías para los botones de salto rápido
$categorias = array_values(array_unique(array_column($platos, 'nombre_categoria')));

require __DIR__ . '/../includes/encabezado.php';
?>
<div class="cabecera">
    <div>
        <h1>Nuevo pedido</h1>
    </div>
</div>

<?php foreach ($errores as $err): ?>
    <div class="alert alert-danger" role="alert"><?= icono('alerta', 18) ?> <?= e($err) ?></div>
<?php endforeach; ?>

<?php foreach ($sugerencias as $s): ?>
    <div class="alert alert-info" role="status">
        <strong><?= e($s['nombre']) ?>:</strong> pediste <?= e($s['pedido']) ?> y <?= $s['porciones'] === 1 ? 'queda 1' : 'quedan ' . e($s['porciones']) ?>.
    </div>
<?php endforeach; ?>

<form method="post" id="form-pedido" novalidate>
    <?= campo_csrf() ?>
    <div class="card mb-3">
        <div class="card-body row g-3 align-items-end">
            <div class="col-12 col-md-6">
                <span class="visually-hidden" id="etiqueta-tipo">Tipo de pedido</span>
                <div class="segmentado" role="radiogroup" aria-labelledby="etiqueta-tipo">
                    <input type="radio" class="btn-check" name="tipo_pedido" id="tipo-local" value="local" <?= $tipo === 'local' ? 'checked' : '' ?>>
                    <label class="btn" for="tipo-local"><?= icono('mesa', 18) ?> En el local</label>
                    <input type="radio" class="btn-check" name="tipo_pedido" id="tipo-llevar" value="llevar" <?= $tipo === 'llevar' ? 'checked' : '' ?>>
                    <label class="btn" for="tipo-llevar"><?= icono('llevar', 18) ?> Para llevar</label>
                </div>
            </div>
            <div class="col-12 col-md-6" id="bloque-mesa">
                <!-- Botón que abre el plano de mesas (como elegir asiento en el cine) -->
                <button class="btn btn-elegir-mesa w-100" type="button" id="abrir-mesas"
                        data-bs-toggle="collapse" data-bs-target="#plano-mesas" aria-expanded="<?= $mesa === '' ? 'true' : 'false' ?>" aria-controls="plano-mesas">
                    <?= icono('mesa', 18) ?> <span id="texto-mesa"><?= $mesa === '' ? 'Elegir mesa' : 'Mesa ' . e($mesa) ?></span>
                </button>
            </div>
            <div class="col-12 collapse <?= $mesa === '' ? 'show' : '' ?>" id="plano-mesas">
                <fieldset class="plano-mesas">
                    <legend class="visually-hidden">Elige la mesa</legend>
                    <div class="mesas">
                        <?php for ($n = 1; $n <= CANTIDAD_MESAS; $n++): ?>
                            <?php $ocupada = isset($mesas_ocupadas[(string) $n]) || isset($mesas_ocupadas[$n]); ?>
                            <input class="btn-check" type="radio" name="numero_mesa" id="mesa-<?= $n ?>" value="<?= $n ?>" <?= $mesa === (string) $n ? 'checked' : '' ?>>
                            <label class="mesa <?= $ocupada ? 'ocupada' : '' ?>" for="mesa-<?= $n ?>">
                                <span class="visually-hidden">Mesa </span><?= $n ?>
                                <?php if ($ocupada): ?><span class="visually-hidden"> (con pedido en curso)</span><?php endif; ?>
                            </label>
                        <?php endfor; ?>
                    </div>
                    <div class="leyenda mt-3" aria-hidden="true">
                        <span><i class="cuadro libre"></i>Libre</span>
                        <span><i class="cuadro ocupada"></i>Con pedido</span>
                        <span><i class="cuadro elegida"></i>Elegida</span>
                    </div>
                </fieldset>
            </div>
        </div>
    </div>

    <!-- Botones para saltar a cada categoría -->
    <nav class="chips chips-claros mb-1" aria-label="Categorías">
        <?php foreach ($categorias as $n => $cat): ?>
            <?php // Foto del chip: la del primer plato de esa categoría
                  $primero = current(array_filter($platos, fn($pl) => $pl['nombre_categoria'] === $cat)); ?>
            <a class="chip" href="#categoria-<?= e($n) ?>"><?= $primero ? miniatura('plato', $primero['id_plato'], $primero['nombre'], 'chica') : '' ?><?= e($cat) ?></a>
        <?php endforeach; ?>
    </nav>

    <?php $categoria_actual = null; ?>
    <?php foreach ($platos as $p): ?>
        <?php if ($p['nombre_categoria'] !== $categoria_actual): ?>
            <?php if ($categoria_actual !== null): ?></div><?php endif; ?>
            <?php $categoria_actual = $p['nombre_categoria']; ?>
            <h2 class="categoria-titulo" id="categoria-<?= e(array_search($categoria_actual, $categorias, true)) ?>"><?= e($categoria_actual) ?></h2>
            <div class="lista-platos">
        <?php endif; ?>
        <?php
            $dato    = $radar[$p['id_plato']] ?? null;
            $agotado = $p['estado'] === 'agotado';
            // Máximo que se puede pedir: las porciones que quedan (si el plato tiene receta), hasta 50
            $maximo  = ($dato && $dato['porciones'] !== null) ? min(50, $dato['porciones']) : 50;
            $valor   = (int) ($cantidades[$p['id_plato']] ?? 0);
        ?>
        <div class="item-plato <?= $agotado ? 'sin-stock' : '' ?> <?= $valor > 0 ? 'elegido' : '' ?>">
            <?= miniatura('plato', $p['id_plato'], $p['nombre'], 'tile') ?>
            <div class="min-w-0">
                <div class="nombre-plato"><?= $agotado ? '<s>' . e($p['nombre']) . '</s>' : e($p['nombre']) ?></div>
                <div class="d-flex align-items-center gap-2 flex-wrap mt-1">
                    <span class="precio"><?= e(precio($p['precio'])) ?></span>
                    <?= $dato ? radar_etiqueta($dato) : '' ?>
                </div>
            </div>
            <?php if (!$agotado): ?>
                <div class="contador">
                    <button class="btn btn-outline-secondary" type="button" data-cambio="-1" aria-label="Quitar uno de <?= e($p['nombre']) ?>">−</button>
                    <input type="number" class="form-control" min="0" max="<?= e($maximo) ?>"
                           name="cantidad[<?= e($p['id_plato']) ?>]"
                           value="<?= e($valor) ?>"
                           data-precio="<?= e($p['precio']) ?>" data-nombre="<?= e($p['nombre']) ?>"
                           aria-label="Cantidad de <?= e($p['nombre']) ?>">
                    <button class="btn btn-outline-secondary" type="button" data-cambio="1" aria-label="Agregar uno de <?= e($p['nombre']) ?>">+</button>
                </div>
            <?php else: ?>
                <span></span>
            <?php endif; ?>

            <!-- Avisos y nota: ocupan todo el ancho, debajo -->
            <div class="extra">
                <div class="aviso-limite" aria-live="polite" hidden></div>
                <?php if (!$agotado): ?>
                    <input class="form-control form-control-sm mt-2 nota" name="observaciones[<?= e($p['id_plato']) ?>]" maxlength="255"
                           placeholder="Nota para cocina (ej: sin sal)" value="<?= e(is_string($observaciones[$p['id_plato']] ?? null) ? $observaciones[$p['id_plato']] : '') ?>"
                           aria-label="Nota para cocina de <?= e($p['nombre']) ?>">
                <?php endif; ?>
            </div>
        </div>
    <?php endforeach; ?>
    <?php if ($categoria_actual !== null): ?></div><?php endif; ?>

    <?php if (!$platos): ?>
        <div class="tarjeta-hero text-center">No hay platos en el menú. El administrador debe crearlos.</div>
    <?php endif; ?>

    <!-- Barra flotante con el total: siempre visible al bajar -->
    <div class="barra-total">
        <div aria-live="polite">
            <div class="small" style="opacity: .85" id="cantidad-platos">0 platos</div>
            <div class="fs-5 fw-bold" id="total-pedido">$0</div>
        </div>
        <button class="btn btn-lg" type="submit"><?= icono('cocina', 20) ?> Enviar a cocina</button>
    </div>
</form>
<?php require __DIR__ . '/../includes/pie.php'; ?>
