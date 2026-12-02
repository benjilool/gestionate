<?php
// ---------------------------------------------------------------
// Ingredientes: crear y editar (nombre, unidad y stock mínimo).
// El stock NO se edita aquí a mano: se cambia en "Inventario"
// con entradas y mermas, para que todo quede en el historial.
// ---------------------------------------------------------------
require_once __DIR__ . '/../includes/sesion.php';
$usuario = requerir_rol(['administrador']);
$titulo  = 'Ingredientes';

// Unidades permitidas (las mismas del ENUM de la tabla)
$unidades = ['kg', 'gr', 'litro', 'ml', 'unidad'];

$errores = [];
$vacio = ['id_ingrediente' => 0, 'nombre' => '', 'unidad_medida' => 'kg', 'stock_minimo_alerta' => '1', 'stock_inicial' => ''];
$form  = $vacio;

if (isset($_GET['editar'])) {
    $buscar = $pdo->prepare('SELECT id_ingrediente, nombre, unidad_medida, stock_minimo_alerta FROM ingredientes WHERE id_ingrediente = ?');
    $buscar->execute([(int) $_GET['editar']]);
    $form = ($buscar->fetch() ?: []) + $vacio;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validar_csrf();
    $accion = post_texto('accion');
    $id     = (int) ($_POST['id_ingrediente'] ?? 0);

    // Subir o quitar la foto (no toca la base de datos: la foto es un archivo)
    if ($accion === 'foto' || $accion === 'quitar_foto') {
        if ($accion === 'quitar_foto') {
            borrar_foto('ingrediente', $id);
            mensaje('success', 'Foto quitada.');
        } else {
            $error_foto = guardar_foto('ingrediente', $id, $_FILES['foto'] ?? null);
            mensaje($error_foto ? 'danger' : 'success', $error_foto ?? 'Foto guardada.');
        }
        redirigir(URL_BASE . '/admin/ingredientes.php?editar=' . $id);
    }

    if ($accion === 'guardar') {
        $form = [
            'id_ingrediente'      => $id,
            'nombre'              => post_texto('nombre'),
            'unidad_medida'       => post_texto('unidad_medida'),
            'stock_minimo_alerta' => post_texto('stock_minimo_alerta'),
            'stock_inicial'       => post_texto('stock_inicial'),
        ];
        $minimo  = leer_decimal($form['stock_minimo_alerta']);
        $inicial = trim($form['stock_inicial']) === '' ? 0 : leer_decimal($form['stock_inicial']);

        if ($form['nombre'] === '' || mb_strlen($form['nombre']) > 100) {
            $errores[] = 'El nombre es obligatorio (máximo 100 caracteres).';
        }
        if (!in_array($form['unidad_medida'], $unidades, true)) {
            $errores[] = 'Elige una unidad de medida.';
        }
        if ($minimo === null || $minimo < 0) {
            $errores[] = 'El stock mínimo debe ser un número igual o mayor que 0.';
        }
        if ($inicial === null || $inicial < 0) {
            $errores[] = 'El stock inicial debe ser un número igual o mayor que 0.';
        }

        if (!$errores) {
            try {
                if ($id > 0) {
                    $sql = $pdo->prepare('UPDATE ingredientes SET nombre = ?, unidad_medida = ?, stock_minimo_alerta = ? WHERE id_ingrediente = ?');
                    $sql->execute([$form['nombre'], $form['unidad_medida'], $minimo, $id]);
                    mensaje('success', 'Ingrediente actualizado.');
                } else {
                    // Crear el ingrediente y, si trae stock inicial, registrarlo como entrada
                    $pdo->beginTransaction();
                    $sql = $pdo->prepare('INSERT INTO ingredientes (nombre, unidad_medida, stock_minimo_alerta) VALUES (?, ?, ?)');
                    $sql->execute([$form['nombre'], $form['unidad_medida'], $minimo]);
                    $nuevo_id = (int) $pdo->lastInsertId();
                    if ($inicial > 0) {
                        $entrada = $pdo->prepare('CALL sp_registrar_entrada(?, ?, ?, ?)');
                        $entrada->execute([$nuevo_id, $inicial, $usuario['id_usuario'], 'Inventario inicial']);
                        $entrada->closeCursor();
                    }
                    $pdo->commit();
                    mensaje('success', 'Ingrediente creado.');
                }
                redirigir(URL_BASE . '/admin/ingredientes.php');
            } catch (PDOException $ex) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $errores[] = $ex->getCode() === '23000' ? 'Ya existe un ingrediente con ese nombre.' : mensaje_error_bd($ex);
            }
        }
    }

    if ($accion === 'eliminar') {
        try {
            $sql = $pdo->prepare('DELETE FROM ingredientes WHERE id_ingrediente = ?');
            $sql->execute([$id]);
            mensaje('success', 'Ingrediente eliminado.');
        } catch (PDOException $ex) {
            mensaje('danger', 'No se puede eliminar: el ingrediente está en una receta o tiene movimientos.');
        }
        redirigir(URL_BASE . '/admin/ingredientes.php');
    }
}

$ingredientes = $pdo->query('SELECT i.*,
                                    (SELECT COUNT(*) FROM plato_ingredientes pi WHERE pi.id_ingrediente = i.id_ingrediente) AS en_recetas,
                                    (SELECT COUNT(*) FROM movimientos_inventario m WHERE m.id_ingrediente = i.id_ingrediente) AS movimientos
                             FROM ingredientes i ORDER BY i.nombre')->fetchAll();

require __DIR__ . '/../includes/encabezado.php';
?>
<div class="cabecera">
    <div>
        <h1>Ingredientes</h1>
    </div>
</div>
<div class="row g-4">
    <div class="col-lg-8">
        <div class="card">
            <ul class="lista-filas">
                <?php foreach ($ingredientes as $i): ?>
                    <?php $bajo = $i['stock_actual'] <= $i['stock_minimo_alerta']; ?>
                    <li class="fila <?= $bajo ? 'bajo' : '' ?>">
                        <?= miniatura('ingrediente', $i['id_ingrediente'], $i['nombre']) ?>
                        <div class="texto">
                            <div class="nombre">
                                <?= e($i['nombre']) ?>
                                <?php if ($bajo): ?><span class="badge text-bg-warning">Bajo</span><?php endif; ?>
                            </div>
                            <div class="detalle">Mínimo <?= e(numero($i['stock_minimo_alerta'])) ?> <?= e(unidad($i['unidad_medida'], $i['stock_minimo_alerta'])) ?> · <?= e($i['en_recetas']) ?> <?= $i['en_recetas'] == 1 ? 'receta' : 'recetas' ?></div>
                        </div>
                        <div class="valor"><?= e(numero($i['stock_actual'])) ?><small><?= e(unidad($i['unidad_medida'], $i['stock_actual'])) ?></small></div>
                        <div class="acciones-fila">
                            <a class="btn btn-sm btn-ico btn-outline-dark" href="?editar=<?= e($i['id_ingrediente']) ?>" <?= atributos_icono('Editar') ?>><?= icono('editar', 18) ?></a>
                            <?php if (!$i['en_recetas'] && !$i['movimientos']): ?>
                                <form method="post" class="d-inline" data-confirmar="¿Eliminar <?= e($i['nombre']) ?>?">
                                    <?= campo_csrf() ?>
                                    <input type="hidden" name="id_ingrediente" value="<?= e($i['id_ingrediente']) ?>">
                                    <button class="btn btn-sm btn-ico btn-outline-danger" name="accion" value="eliminar" <?= atributos_icono('Eliminar') ?>><?= icono('basura', 18) ?></button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
        <p class="small text-muted mt-2">El stock se suma o resta en <a href="inventario.php">Inventario</a>.</p>
    </div>
    <div class="col-lg-4">
        <div class="card">
            <div class="card-header"><?= $form['id_ingrediente'] ? 'Editar ingrediente' : 'Nuevo ingrediente' ?></div>
            <div class="card-body">
                <?php foreach ($errores as $err): ?>
                    <div class="alert alert-danger py-2" role="alert"><?= e($err) ?></div>
                <?php endforeach; ?>
                <form method="post">
                    <?= campo_csrf() ?>
                    <input type="hidden" name="accion" value="guardar">
                    <input type="hidden" name="id_ingrediente" value="<?= e($form['id_ingrediente']) ?>">
                    <div class="mb-2">
                        <label class="form-label" for="nombre">Nombre</label>
                        <input class="form-control" id="nombre" name="nombre" maxlength="100" required value="<?= e($form['nombre']) ?>">
                    </div>
                    <div class="mb-2">
                        <label class="form-label" for="unidad_medida">Unidad</label>
                        <select class="form-select" id="unidad_medida" name="unidad_medida">
                            <?php foreach ($unidades as $u): ?>
                                <option <?= $form['unidad_medida'] === $u ? 'selected' : '' ?>><?= e($u) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-2">
                        <label class="form-label" for="minimo">Stock mínimo (alerta)</label>
                        <input class="form-control" id="minimo" name="stock_minimo_alerta" inputmode="decimal" required value="<?= e($form['stock_minimo_alerta']) ?>">
                    </div>
                    <?php if (!$form['id_ingrediente']): ?>
                        <div class="mb-3">
                            <label class="form-label" for="inicial">Stock inicial</label>
                            <input class="form-control" id="inicial" name="stock_inicial" inputmode="decimal" placeholder="0" value="<?= e($form['stock_inicial']) ?>">
                                                    </div>
                    <?php endif; ?>
                    <button class="btn btn-primario w-100 mt-2">Guardar</button>
                    <?php if ($form['id_ingrediente']): ?>
                        <a class="btn btn-link w-100" href="ingredientes.php">Cancelar</a>
                    <?php endif; ?>
                </form>
                <?php if ($form['id_ingrediente']): ?>
                    <!-- Foto: se guarda como archivo en assets/img/fotos -->
                    <form method="post" enctype="multipart/form-data" class="mt-3 pt-3 border-top">
                        <?= campo_csrf() ?>
                        <input type="hidden" name="id_ingrediente" value="<?= e($form['id_ingrediente']) ?>">
                        <div class="d-flex align-items-center gap-3 mb-2">
                            <?= miniatura('ingrediente', $form['id_ingrediente'], $form['nombre'], 'grande') ?>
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
