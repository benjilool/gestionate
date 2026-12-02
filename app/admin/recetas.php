<?php
// ---------------------------------------------------------------
// Recetas: cuánto de cada ingrediente usa UNA porción de un plato.
// Con esto el sistema sabe qué descontar cuando se vende el plato.
// ---------------------------------------------------------------
require_once __DIR__ . '/../includes/sesion.php';
$usuario = requerir_rol(['administrador']);
$titulo  = 'Recetas';

$platos = $pdo->query("SELECT id_plato, nombre, estado FROM platos ORDER BY estado = 'inactivo', nombre")->fetchAll();
$ingredientes = $pdo->query('SELECT id_ingrediente, nombre, unidad_medida FROM ingredientes ORDER BY nombre')->fetchAll();

$id_plato = (int) ($_GET['id_plato'] ?? ($_POST['id_plato'] ?? ($platos[0]['id_plato'] ?? 0)));
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validar_csrf();
    $accion         = post_texto('accion');
    $id_ingrediente = (int) ($_POST['id_ingrediente'] ?? 0);

    if ($accion === 'guardar') {
        $cantidad = leer_decimal(post_texto('cantidad_requerida'));
        if ($cantidad === null || $cantidad <= 0) {
            $error = 'La cantidad debe ser un número mayor que 0.';
        } elseif (!in_array($id_ingrediente, array_column($ingredientes, 'id_ingrediente'))) {
            $error = 'Elige un ingrediente.';
        } else {
            // Si el ingrediente ya estaba en la receta, se actualiza la cantidad
            $sql = $pdo->prepare('INSERT INTO plato_ingredientes (id_plato, id_ingrediente, cantidad_requerida) VALUES (?, ?, ?)
                                  ON DUPLICATE KEY UPDATE cantidad_requerida = VALUES(cantidad_requerida)');
            $sql->execute([$id_plato, $id_ingrediente, $cantidad]);
        }
    }

    if ($accion === 'quitar') {
        $sql = $pdo->prepare('DELETE FROM plato_ingredientes WHERE id_plato = ? AND id_ingrediente = ?');
        $sql->execute([$id_plato, $id_ingrediente]);
    }

    if (!$error) {
        // La receta cambió: revisar si el plato sigue alcanzando con el stock
        $pdo->query('CALL sp_actualizar_disponibilidad()')->closeCursor();
        mensaje('success', 'Receta actualizada.');
        redirigir(URL_BASE . '/admin/recetas.php?id_plato=' . $id_plato);
    }
}

// Datos del plato elegido y su receta
$plato = null;
foreach ($platos as $p) {
    if ($p['id_plato'] == $id_plato) {
        $plato = $p;
    }
}
$receta = $pdo->prepare('SELECT pi.id_ingrediente, i.nombre, i.unidad_medida, i.stock_actual, pi.cantidad_requerida,
                                FLOOR(i.stock_actual / pi.cantidad_requerida) AS porciones
                         FROM plato_ingredientes pi JOIN ingredientes i ON i.id_ingrediente = pi.id_ingrediente
                         WHERE pi.id_plato = ? ORDER BY i.nombre');
$receta->execute([$id_plato]);
$receta = $receta->fetchAll();

// Cuántas porciones alcanzan: las del ingrediente que se acaba primero
$porciones = $receta ? min(array_column($receta, 'porciones')) : null;

require __DIR__ . '/../includes/encabezado.php';
?>
<div class="cabecera">
    <div>
        <h1>Recetas</h1>
    </div>
</div>

<form method="get" class="mb-4" style="max-width: 420px">
    <label class="form-label" for="elegir">Plato</label>
    <select class="form-select" id="elegir" name="id_plato" onchange="this.form.submit()">
        <?php foreach ($platos as $p): ?>
            <option value="<?= e($p['id_plato']) ?>" <?= $p['id_plato'] == $id_plato ? 'selected' : '' ?>>
                <?= e($p['nombre']) ?><?= $p['estado'] === 'inactivo' ? ' (inactivo)' : '' ?>
            </option>
        <?php endforeach; ?>
    </select>
</form>

<?php if ($plato): ?>
<div class="row g-4">
    <div class="col-lg-8">
        <div class="card">
            <div class="card-header">
                <span class="fw-semibold">Ingredientes para 1 porción de <?= e($plato['nombre']) ?></span>
                <?php if ($porciones !== null): ?>
                    <span class="badge <?= $porciones > 0 ? 'text-bg-success' : 'text-bg-danger' ?>">Alcanza para <?= e($porciones) ?> porciones</span>
                <?php endif; ?>
            </div>
            <div class="table-responsive">
                <table class="table mb-0 align-middle">
                    <thead><tr><th>Ingrediente</th><th class="text-end">Por porción</th><th class="text-end">Stock</th><th></th></tr></thead>
                    <tbody>
                    <?php if (!$receta): ?>
                        <tr><td colspan="4" class="text-muted">Este plato aún no tiene receta: al venderlo no se descuenta stock.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($receta as $r): ?>
                        <tr>
                            <td><div class="celda-imagen"><?= miniatura('ingrediente', $r['id_ingrediente'] ?? 0, $r['nombre'], 'chica') ?><span class="fw-semibold"><?= e($r['nombre']) ?></span></div></td>
                            <td class="text-end"><?= e(numero($r['cantidad_requerida'])) ?> <?= e(unidad($r['unidad_medida'], $r['cantidad_requerida'])) ?></td>
                            <td class="text-end"><?= e(numero($r['stock_actual'])) ?> <?= e(unidad($r['unidad_medida'], $r['stock_actual'])) ?></td>
                            <td class="text-end">
                                <form method="post" class="d-inline">
                                    <?= campo_csrf() ?>
                                    <input type="hidden" name="id_plato" value="<?= e($id_plato) ?>">
                                    <input type="hidden" name="id_ingrediente" value="<?= e($r['id_ingrediente']) ?>">
                                    <button class="btn btn-sm btn-outline-danger" name="accion" value="quitar">Quitar</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="card">
            <div class="card-header">Agregar o cambiar ingrediente</div>
            <div class="card-body">
                <?php if ($error): ?>
                    <div class="alert alert-danger py-2" role="alert"><?= e($error) ?></div>
                <?php endif; ?>
                <form method="post">
                    <?= campo_csrf() ?>
                    <input type="hidden" name="accion" value="guardar">
                    <input type="hidden" name="id_plato" value="<?= e($id_plato) ?>">
                    <div class="mb-2">
                        <label class="form-label" for="id_ingrediente">Ingrediente</label>
                        <select class="form-select" id="id_ingrediente" name="id_ingrediente">
                            <?php foreach ($ingredientes as $i): ?>
                                <option value="<?= e($i['id_ingrediente']) ?>"><?= e($i['nombre']) ?> (<?= e($i['unidad_medida']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="cantidad">Cantidad por porción</label>
                        <input class="form-control" id="cantidad" name="cantidad_requerida" inputmode="decimal" required placeholder="Ej: 0,25">
                        <div class="form-text">En la unidad del ingrediente. Si ya está en la receta, se reemplaza la cantidad.</div>
                    </div>
                    <button class="btn btn-primario w-100">Guardar</button>
                </form>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>
<?php require __DIR__ . '/../includes/pie.php'; ?>
