<?php
// ---------------------------------------------------------------
// Inventario: registrar entradas de mercadería (compras) y mermas
// (lo que se pierde o se bota). Las dos cosas pasan por
// procedimientos de la BD, así cada cambio queda en el historial.
// ---------------------------------------------------------------
require_once __DIR__ . '/../includes/sesion.php';
$usuario = requerir_rol(['administrador']);
$titulo  = 'Inventario';

$ingredientes = $pdo->query('SELECT id_ingrediente, nombre, unidad_medida, stock_actual, stock_minimo_alerta FROM ingredientes ORDER BY nombre')->fetchAll();
$ids_validos  = array_column($ingredientes, 'id_ingrediente');

$errores = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validar_csrf();
    $tipo           = post_texto('tipo');
    $id_ingrediente = (int) ($_POST['id_ingrediente'] ?? 0);
    $cantidad       = leer_decimal(post_texto('cantidad'));
    $motivo         = post_texto('motivo');

    if (!in_array($tipo, ['entrada', 'merma'], true)) {
        $errores[] = 'Movimiento no válido.';
    }
    if (!in_array($id_ingrediente, $ids_validos)) {
        $errores[] = 'Elige un ingrediente.';
    }
    if ($cantidad === null || $cantidad <= 0) {
        $errores[] = 'La cantidad debe ser un número mayor que 0.';
    }
    if ($tipo === 'merma' && $motivo === '') {
        $errores[] = 'Escribe el motivo de la merma (ej: vencido, se quemó).';
    }

    if (!$errores) {
        // Cada procedimiento hace varios pasos: la transacción asegura que se hagan todos o ninguno
        $procedimiento = $tipo === 'entrada' ? 'sp_registrar_entrada' : 'sp_registrar_merma';
        try {
            $pdo->beginTransaction();
            $sql = $pdo->prepare("CALL $procedimiento(?, ?, ?, ?)");
            $sql->execute([$id_ingrediente, $cantidad, $usuario['id_usuario'], mb_substr($motivo, 0, 255) ?: null]);
            $sql->closeCursor();
            $pdo->commit();
            mensaje('success', $tipo === 'entrada' ? 'Entrada registrada. Los platos que alcanzan volvieron a quedar disponibles.' : 'Merma registrada.');
            redirigir(URL_BASE . '/admin/inventario.php');
        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errores[] = mensaje_error_bd($ex);
        }
    }
}

// Historial: filtro opcional por ingrediente
$filtro = (int) ($_GET['ingrediente'] ?? 0);
$sql = 'SELECT m.fecha, i.nombre AS ingrediente, i.unidad_medida, m.tipo, m.cantidad, m.stock_resultante,
               m.motivo, m.id_pedido, u.nombre AS usuario
        FROM movimientos_inventario m
        JOIN ingredientes i ON i.id_ingrediente = m.id_ingrediente
        JOIN usuarios u     ON u.id_usuario     = m.id_usuario';
if ($filtro) {
    $historial = $pdo->prepare($sql . ' WHERE m.id_ingrediente = ? ORDER BY m.id_movimiento DESC LIMIT 100');
    $historial->execute([$filtro]);
} else {
    $historial = $pdo->prepare($sql . ' ORDER BY m.id_movimiento DESC LIMIT 100');
    $historial->execute();
}
$historial = $historial->fetchAll();

$texto_tipo = ['entrada' => 'Entrada', 'salida_venta' => 'Salida por venta', 'merma' => 'Merma', 'ajuste' => 'Ajuste'];
$color_tipo = ['entrada' => 'success', 'salida_venta' => 'secondary', 'merma' => 'danger', 'ajuste' => 'info'];

require __DIR__ . '/../includes/encabezado.php';
?>
<div class="cabecera">
    <div>
        <h1>Inventario</h1>
    </div>
</div>

<?php foreach ($errores as $err): ?>
    <div class="alert alert-danger" role="alert"><?= e($err) ?></div>
<?php endforeach; ?>

<!-- Lista de ingredientes: al tocar uno sube una hoja para anotar una compra o una merma -->
<div class="card mb-4">
    <div class="card-header"><span><?= icono('ingredientes', 18) ?> Stock</span></div>
    <ul class="lista-filas">
        <?php foreach ($ingredientes as $i): ?>
            <?php $bajo = (float) $i['stock_actual'] <= (float) $i['stock_minimo_alerta']; ?>
            <li>
                <button type="button" class="fila fila-boton" data-ingrediente="<?= e($i['id_ingrediente']) ?>"
                        data-nombre="<?= e($i['nombre']) ?>" data-unidad="<?= e($i['unidad_medida']) ?>"
                        data-stock="<?= e(numero($i['stock_actual'])) ?> <?= e(unidad($i['unidad_medida'], $i['stock_actual'])) ?>"
                        data-bs-toggle="offcanvas" data-bs-target="#hoja-movimiento">
                    <?= miniatura('ingrediente', $i['id_ingrediente'], $i['nombre']) ?>
                    <span class="flex-grow-1 min-w-0">
                        <span class="d-block fw-semibold text-truncate"><?= e($i['nombre']) ?></span>
                        <span class="detalle">Mínimo <?= e(numero($i['stock_minimo_alerta'])) ?> <?= e($i['unidad_medida']) ?></span>
                    </span>
                    <span class="text-end">
                        <span class="d-block fs-5 fw-bold <?= $bajo ? 'stock-bajo' : '' ?>"><?= e(numero($i['stock_actual'])) ?></span>
                        <span class="detalle"><?= e(unidad($i['unidad_medida'], $i['stock_actual'])) ?><?= $bajo ? ' · bajo' : '' ?></span>
                    </span>
                </button>
            </li>
        <?php endforeach; ?>
    </ul>
</div>

<!-- Hoja que sube desde abajo: compra o merma del ingrediente tocado -->
<div class="offcanvas offcanvas-bottom hoja" tabindex="-1" id="hoja-movimiento" aria-labelledby="titulo-movimiento">
    <div class="agarre" aria-hidden="true"></div>
    <div class="offcanvas-header pb-0">
        <div>
            <h2 class="h5 fw-bold mb-0" id="titulo-movimiento">Ingrediente</h2>
            <div class="small text-muted">Quedan <span id="stock-movimiento"></span></div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Cerrar"></button>
    </div>
    <div class="offcanvas-body">
        <form method="post" novalidate id="form-movimiento">
            <?= campo_csrf() ?>
            <input type="hidden" name="id_ingrediente" id="id-movimiento" value="">
            <div class="segmentado mb-3" role="radiogroup" aria-label="Tipo de movimiento">
                <input type="radio" class="btn-check" name="tipo" id="tipo-entrada" value="entrada" checked>
                <label class="btn" for="tipo-entrada"><?= icono('carrito', 18) ?> Compra</label>
                <input type="radio" class="btn-check" name="tipo" id="tipo-merma" value="merma">
                <label class="btn" for="tipo-merma"><?= icono('alerta', 18) ?> Merma</label>
            </div>
            <label class="form-label" for="cantidad-movimiento">Cantidad (<span id="unidad-movimiento"></span>)</label>
            <!-- Botones grandes para sumar o restar de a 1 sin escribir -->
            <div class="paso-rapido mb-3">
                <button type="button" data-paso="-1" aria-label="Restar 1">−</button>
                <input class="form-control" name="cantidad" id="cantidad-movimiento" inputmode="decimal" value="1" required>
                <button type="button" data-paso="1" aria-label="Sumar 1">+</button>
            </div>
            <label class="form-label" for="motivo-movimiento">Motivo <span class="text-muted" id="ayuda-motivo">(opcional)</span></label>
            <input class="form-control mb-3" name="motivo" id="motivo-movimiento" maxlength="255" placeholder="Ej: compra en la feria">
            <button class="btn btn-primario w-100 py-2" id="guardar-movimiento">Guardar compra</button>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <span><?= icono('inventario', 18) ?> Historial</span>
        <form method="get" class="d-flex gap-2">
            <select class="form-select form-select-sm" name="ingrediente" onchange="this.form.submit()" aria-label="Filtrar por ingrediente">
                <option value="0">Todos los ingredientes</option>
                <?php foreach ($ingredientes as $i): ?>
                    <option value="<?= e($i['id_ingrediente']) ?>" <?= $filtro == $i['id_ingrediente'] ? 'selected' : '' ?>><?= e($i['nombre']) ?></option>
                <?php endforeach; ?>
            </select>
        </form>
    </div>
    <div class="table-responsive">
        <table class="table mb-0 align-middle">
            <thead><tr><th>Ingrediente</th><th>Tipo</th><th class="text-end">Cantidad</th><th class="text-end">Quedó</th><th>Motivo</th></tr></thead>
            <tbody>
            <?php foreach ($historial as $m): ?>
                <tr>
                    <td>
                        <div class="celda-imagen">
                            <?= miniatura('ingrediente', 0, $m['ingrediente'], 'chica') ?>
                            <div><span class="fw-semibold"><?= e($m['ingrediente']) ?></span>
                                <div class="detalle"><?= e(date('d-m H:i', strtotime($m['fecha']))) ?> · <?= e($m['usuario']) ?></div></div>
                        </div>
                    </td>
                    <td><span class="badge text-bg-<?= $color_tipo[$m['tipo']] ?>"><?= e($texto_tipo[$m['tipo']]) ?></span></td>
                    <td class="num"><?= $m['tipo'] === 'entrada' ? '+' : '−' ?><?= e(numero($m['cantidad'])) ?> <?= e($m['unidad_medida']) ?></td>
                    <td class="num"><?= e(numero($m['stock_resultante'])) ?></td>
                    <td class="small text-muted"><?= e($m['motivo']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php require __DIR__ . '/../includes/pie.php'; ?>
