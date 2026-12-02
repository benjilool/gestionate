<?php
// ---------------------------------------------------------------
// Platos del menú: crear, editar, desactivar y reactivar.
// Un plato que ya se vendió no se borra (se pierde el historial):
// se deja "inactivo". Solo se puede borrar si nunca se pidió.
// ---------------------------------------------------------------
require_once __DIR__ . '/../includes/sesion.php';
$usuario = requerir_rol(['administrador']);
$titulo  = 'Platos';

$categorias = $pdo->query('SELECT id_categoria, nombre_categoria FROM categorias_platos ORDER BY id_categoria')->fetchAll();

$errores = [];
$vacio = ['id_plato' => 0, 'id_categoria' => $categorias[0]['id_categoria'] ?? 0, 'nombre' => '',
          'descripcion' => '', 'precio' => '', 'tiempo_preparacion_minutos' => 10];
$form = $vacio;

if (isset($_GET['editar'])) {
    $buscar = $pdo->prepare('SELECT id_plato, id_categoria, nombre, descripcion, precio, tiempo_preparacion_minutos FROM platos WHERE id_plato = ?');
    $buscar->execute([(int) $_GET['editar']]);
    $form = $buscar->fetch() ?: $vacio;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validar_csrf();
    $accion   = post_texto('accion');
    $id_plato = (int) ($_POST['id_plato'] ?? 0);

    // Subir o quitar la foto (no toca la base de datos: la foto es un archivo)
    if ($accion === 'foto' || $accion === 'quitar_foto') {
        if ($accion === 'quitar_foto') {
            borrar_foto('plato', $id_plato);
            mensaje('success', 'Foto quitada.');
        } else {
            $error_foto = guardar_foto('plato', $id_plato, $_FILES['foto'] ?? null);
            mensaje($error_foto ? 'danger' : 'success', $error_foto ?? 'Foto guardada.');
        }
        redirigir(URL_BASE . '/admin/platos.php?editar=' . $id_plato);
    }

    if ($accion === 'guardar') {
        $form = [
            'id_plato'                   => $id_plato,
            'id_categoria'               => (int) ($_POST['id_categoria'] ?? 0),
            'nombre'                     => post_texto('nombre'),
            'descripcion'                => post_texto('descripcion'),
            'precio'                     => post_texto('precio'),
            'tiempo_preparacion_minutos' => post_texto('tiempo_preparacion_minutos'),
        ];

        if ($form['nombre'] === '' || mb_strlen($form['nombre']) > 100) {
            $errores[] = 'El nombre es obligatorio (máximo 100 caracteres).';
        }
        if (!in_array($form['id_categoria'], array_column($categorias, 'id_categoria'))) {
            $errores[] = 'Elige una categoría.';
        }
        if (!ctype_digit($form['precio']) || (int) $form['precio'] <= 0) {
            $errores[] = 'El precio debe ser un número entero mayor que 0 (sin puntos).';
        }
        if (!ctype_digit($form['tiempo_preparacion_minutos']) || (int) $form['tiempo_preparacion_minutos'] <= 0) {
            $errores[] = 'El tiempo de preparación debe ser de al menos 1 minuto.';
        }

        if (!$errores) {
            $datos = [$form['id_categoria'], $form['nombre'], $form['descripcion'] === '' ? null : $form['descripcion'],
                      (int) $form['precio'], (int) $form['tiempo_preparacion_minutos']];
            if ($id_plato > 0) {
                $sql = $pdo->prepare('UPDATE platos SET id_categoria = ?, nombre = ?, descripcion = ?, precio = ?, tiempo_preparacion_minutos = ? WHERE id_plato = ?');
                $sql->execute([...$datos, $id_plato]);
                mensaje('success', 'Plato actualizado.');
                redirigir(URL_BASE . '/admin/platos.php');
            } else {
                $sql = $pdo->prepare('INSERT INTO platos (id_categoria, nombre, descripcion, precio, tiempo_preparacion_minutos) VALUES (?, ?, ?, ?, ?)');
                $sql->execute($datos);
                $nuevo_id = $pdo->lastInsertId();
                mensaje('success', 'Plato creado. Ahora agrega sus ingredientes (receta) para que descuente stock.');
                redirigir(URL_BASE . '/admin/recetas.php?id_plato=' . $nuevo_id);
            }
        }
    }

    if ($accion === 'desactivar') {
        $sql = $pdo->prepare("UPDATE platos SET estado = 'inactivo' WHERE id_plato = ?");
        $sql->execute([$id_plato]);
        mensaje('success', 'Plato desactivado: ya no aparece para los garzones.');
        redirigir(URL_BASE . '/admin/platos.php');
    }

    if ($accion === 'reactivar') {
        // Se deja como "agotado" y el procedimiento decide si alcanza el stock para dejarlo "disponible"
        $sql = $pdo->prepare("UPDATE platos SET estado = 'agotado' WHERE id_plato = ? AND estado = 'inactivo'");
        $sql->execute([$id_plato]);
        $pdo->query('CALL sp_actualizar_disponibilidad()')->closeCursor();
        mensaje('success', 'Plato reactivado.');
        redirigir(URL_BASE . '/admin/platos.php');
    }

    if ($accion === 'eliminar') {
        try {
            $sql = $pdo->prepare('DELETE FROM platos WHERE id_plato = ?');
            $sql->execute([$id_plato]);
            mensaje('success', 'Plato eliminado.');
        } catch (PDOException $ex) {
            mensaje('danger', 'No se puede eliminar: el plato ya tiene pedidos. Desactívalo.');
        }
        redirigir(URL_BASE . '/admin/platos.php');
    }
}

// Lista de platos con su categoría, cuántos ingredientes tiene la receta y si tiene pedidos
$platos = $pdo->query('SELECT p.id_plato, p.nombre, p.precio, p.tiempo_preparacion_minutos, p.estado, c.nombre_categoria,
                              (SELECT COUNT(*) FROM plato_ingredientes pi WHERE pi.id_plato = p.id_plato) AS ingredientes,
                              (SELECT COUNT(*) FROM detalle_pedidos d WHERE d.id_plato = p.id_plato) AS veces_pedido
                       FROM platos p JOIN categorias_platos c ON c.id_categoria = p.id_categoria
                       ORDER BY p.estado = \'inactivo\', c.id_categoria, p.nombre')->fetchAll();

$color_estado = ['disponible' => 'success', 'agotado' => 'danger', 'inactivo' => 'secondary'];

require __DIR__ . '/../includes/encabezado.php';
?>
<div class="cabecera">
    <div>
        <h1>Platos</h1>
    </div>
</div>
<div class="row g-4">
    <div class="col-lg-8">
        <div class="card">
            <div class="table-responsive">
                <table class="table mb-0 align-middle tabla-apilada">
                    <thead class="visually-hidden"><tr><th>Plato</th><th>Precio</th><th>Estado</th><th>Acciones</th></tr></thead>
                    <tbody>
                    <?php foreach ($platos as $p): ?>
                        <tr class="<?= $p['estado'] === 'inactivo' ? 'text-muted' : '' ?>">
                            <td>
                                <div class="celda-imagen">
                                    <?= miniatura('plato', $p['id_plato'], $p['nombre']) ?>
                                    <div>
                                        <span class="fw-bold" style="color: var(--text-primary)"><?= e($p['nombre']) ?></span>
                                        <?php if (!$p['ingredientes']): ?>
                                            <span class="badge text-bg-warning" title="No descuenta stock">Sin receta</span>
                                        <?php endif; ?>
                                        <div class="detalle"><?= e($p['nombre_categoria']) ?> · <?= e($p['tiempo_preparacion_minutos']) ?> min</div>
                                    </div>
                                </div>
                            </td>
                            <td class="num fw-bold"><?= e(precio($p['precio'])) ?></td>
                            <td><span class="badge text-bg-<?= $color_estado[$p['estado']] ?>"><?= e(ucfirst($p['estado'])) ?></span></td>
                            <td class="text-end text-nowrap">
                                <a class="btn btn-sm btn-ico btn-outline-dark" href="?editar=<?= e($p['id_plato']) ?>" <?= atributos_icono('Editar') ?>><?= icono('editar', 18) ?></a>
                                <a class="btn btn-sm btn-ico btn-outline-dark" href="recetas.php?id_plato=<?= e($p['id_plato']) ?>" <?= atributos_icono('Receta') ?>><?= icono('recetas', 18) ?></a>
                                <form method="post" class="d-inline">
                                    <?= campo_csrf() ?>
                                    <input type="hidden" name="id_plato" value="<?= e($p['id_plato']) ?>">
                                    <?php if ($p['estado'] === 'inactivo'): ?>
                                        <button class="btn btn-sm btn-ico btn-outline-success" name="accion" value="reactivar" <?= atributos_icono('Volver a activar') ?>><?= icono('play', 18) ?></button>
                                    <?php else: ?>
                                        <button class="btn btn-sm btn-ico btn-outline-secondary" name="accion" value="desactivar" <?= atributos_icono('Desactivar (sacar del menú)') ?>><?= icono('apagar', 18) ?></button>
                                    <?php endif; ?>
                                </form>
                                <?php if (!$p['veces_pedido']): ?>
                                    <form method="post" class="d-inline" data-confirmar="¿Eliminar el plato <?= e($p['nombre']) ?>?">
                                        <?= campo_csrf() ?>
                                        <input type="hidden" name="id_plato" value="<?= e($p['id_plato']) ?>">
                                        <button class="btn btn-sm btn-ico btn-outline-danger" name="accion" value="eliminar" <?= atributos_icono('Eliminar') ?>><?= icono('basura', 18) ?></button>
                                    </form>
                                <?php endif; ?>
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
            <div class="card-header"><?= $form['id_plato'] ? 'Editar plato' : 'Nuevo plato' ?></div>
            <div class="card-body">
                <?php foreach ($errores as $err): ?>
                    <div class="alert alert-danger py-2" role="alert"><?= e($err) ?></div>
                <?php endforeach; ?>
                <form method="post">
                    <?= campo_csrf() ?>
                    <input type="hidden" name="accion" value="guardar">
                    <input type="hidden" name="id_plato" value="<?= e($form['id_plato']) ?>">
                    <div class="mb-2">
                        <label class="form-label" for="nombre">Nombre</label>
                        <input class="form-control" id="nombre" name="nombre" maxlength="100" required value="<?= e($form['nombre']) ?>">
                    </div>
                    <div class="mb-2">
                        <label class="form-label" for="id_categoria">Categoría</label>
                        <select class="form-select" id="id_categoria" name="id_categoria">
                            <?php foreach ($categorias as $c): ?>
                                <option value="<?= e($c['id_categoria']) ?>" <?= $form['id_categoria'] == $c['id_categoria'] ? 'selected' : '' ?>><?= e($c['nombre_categoria']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-2">
                        <label class="form-label" for="descripcion">Descripción</label>
                        <textarea class="form-control" id="descripcion" name="descripcion" rows="2"><?= e($form['descripcion']) ?></textarea>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label" for="precio">Precio ($)</label>
                            <input class="form-control" id="precio" name="precio" inputmode="numeric" required value="<?= e($form['precio']) ?>">
                        </div>
                        <div class="col-6">
                            <label class="form-label" for="tiempo">Tiempo (min)</label>
                            <input class="form-control" id="tiempo" name="tiempo_preparacion_minutos" inputmode="numeric" required value="<?= e($form['tiempo_preparacion_minutos']) ?>">
                        </div>
                    </div>
                    <button class="btn btn-primario w-100">Guardar</button>
                    <?php if ($form['id_plato']): ?>
                        <a class="btn btn-link w-100" href="platos.php">Cancelar</a>
                    <?php endif; ?>
                </form>
                <?php if ($form['id_plato']): ?>
                    <!-- Foto: se guarda como archivo en assets/img/fotos -->
                    <form method="post" enctype="multipart/form-data" class="mt-3 pt-3 border-top">
                        <?= campo_csrf() ?>
                        <input type="hidden" name="id_plato" value="<?= e($form['id_plato']) ?>">
                        <div class="d-flex align-items-center gap-3 mb-2">
                            <?= miniatura('plato', $form['id_plato'], $form['nombre'], 'grande') ?>
                            <label class="form-label mb-0" for="foto">Foto</label>
                        </div>
                        <input class="form-control mb-2" type="file" id="foto" name="foto" accept="image/jpeg,image/png,image/webp">
                        <div class="d-flex gap-2">
                            <button class="btn btn-outline-dark flex-grow-1" name="accion" value="foto">Subir foto</button>
                            <button class="btn btn-outline-danger" name="accion" value="quitar_foto">Quitar</button>
                        </div>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../includes/pie.php'; ?>
