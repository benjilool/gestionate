<?php
// ---------------------------------------------------------------
// Categorías de platos (Fondos, Postres, Bebestibles...).
// Crear, editar y eliminar. No se puede eliminar una categoría
// que todavía tiene platos.
// ---------------------------------------------------------------
require_once __DIR__ . '/../includes/sesion.php';
$usuario = requerir_rol(['administrador']);
$titulo  = 'Categorías';

$errores = [];
$form = ['id_categoria' => 0, 'nombre_categoria' => '', 'descripcion' => ''];

// Si viene ?editar=ID, cargamos esa categoría en el formulario
if (isset($_GET['editar'])) {
    $buscar = $pdo->prepare('SELECT id_categoria, nombre_categoria, descripcion FROM categorias_platos WHERE id_categoria = ?');
    $buscar->execute([(int) $_GET['editar']]);
    $form = $buscar->fetch() ?: $form;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validar_csrf();
    $accion = post_texto('accion');

    if ($accion === 'guardar') {
        $form['id_categoria']     = (int) ($_POST['id_categoria'] ?? 0);
        $form['nombre_categoria'] = post_texto('nombre_categoria');
        $form['descripcion']      = post_texto('descripcion');

        if ($form['nombre_categoria'] === '' || mb_strlen($form['nombre_categoria']) > 50) {
            $errores[] = 'El nombre es obligatorio (máximo 50 caracteres).';
        }
        if (mb_strlen($form['descripcion']) > 255) {
            $errores[] = 'La descripción puede tener máximo 255 caracteres.';
        }

        if (!$errores) {
            try {
                $descripcion = $form['descripcion'] === '' ? null : $form['descripcion'];
                if ($form['id_categoria'] > 0) {
                    $sql = $pdo->prepare('UPDATE categorias_platos SET nombre_categoria = ?, descripcion = ? WHERE id_categoria = ?');
                    $sql->execute([$form['nombre_categoria'], $descripcion, $form['id_categoria']]);
                    mensaje('success', 'Categoría actualizada.');
                } else {
                    $sql = $pdo->prepare('INSERT INTO categorias_platos (nombre_categoria, descripcion) VALUES (?, ?)');
                    $sql->execute([$form['nombre_categoria'], $descripcion]);
                    mensaje('success', 'Categoría creada.');
                }
                redirigir(URL_BASE . '/admin/categorias.php');
            } catch (PDOException $ex) {
                $errores[] = $ex->getCode() === '23000' ? 'Ya existe una categoría con ese nombre.' : 'No se pudo guardar.';
            }
        }
    }

    if ($accion === 'eliminar') {
        try {
            $sql = $pdo->prepare('DELETE FROM categorias_platos WHERE id_categoria = ?');
            $sql->execute([(int) ($_POST['id_categoria'] ?? 0)]);
            mensaje('success', 'Categoría eliminada.');
        } catch (PDOException $ex) {
            // La BD no deja borrar si hay platos que la usan (ON DELETE RESTRICT)
            mensaje('danger', 'No se puede eliminar: la categoría tiene platos.');
        }
        redirigir(URL_BASE . '/admin/categorias.php');
    }
}

$categorias = $pdo->query('SELECT c.id_categoria, c.nombre_categoria, c.descripcion, COUNT(p.id_plato) AS total_platos
                           FROM categorias_platos c LEFT JOIN platos p ON p.id_categoria = c.id_categoria
                           GROUP BY c.id_categoria, c.nombre_categoria, c.descripcion
                           ORDER BY c.id_categoria')->fetchAll();

require __DIR__ . '/../includes/encabezado.php';
?>
<div class="cabecera">
    <div>
        <h1>Categorías</h1>
    </div>
</div>
<div class="row g-4">
    <div class="col-lg-8">
        <div class="card">
            <div class="table-responsive">
                <table class="table mb-0 align-middle">
                    <thead><tr><th>Nombre</th><th>Descripción</th><th class="text-end">Platos</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($categorias as $c): ?>
                        <tr>
                            <td><?= e($c['nombre_categoria']) ?></td>
                            <td class="text-muted"><?= e($c['descripcion']) ?></td>
                            <td class="text-end"><?= e($c['total_platos']) ?></td>
                            <td class="text-end text-nowrap">
                                <a class="btn btn-sm btn-ico btn-outline-dark" href="?editar=<?= e($c['id_categoria']) ?>" <?= atributos_icono('Editar') ?>><?= icono('editar', 18) ?></a>
                                <form method="post" class="d-inline" data-confirmar="¿Eliminar la categoría <?= e($c['nombre_categoria']) ?>?">
                                    <?= campo_csrf() ?>
                                    <input type="hidden" name="accion" value="eliminar">
                                    <input type="hidden" name="id_categoria" value="<?= e($c['id_categoria']) ?>">
                                    <button class="btn btn-sm btn-ico btn-outline-danger" <?= $c['total_platos'] > 0 ? 'disabled aria-label="Eliminar" title="No se puede eliminar: tiene platos"' : atributos_icono('Eliminar') ?>><?= icono('basura', 18) ?></button>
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
            <div class="card-header"><?= $form['id_categoria'] ? 'Editar categoría' : 'Nueva categoría' ?></div>
            <div class="card-body">
                <?php foreach ($errores as $err): ?>
                    <div class="alert alert-danger py-2" role="alert"><?= e($err) ?></div>
                <?php endforeach; ?>
                <form method="post">
                    <?= campo_csrf() ?>
                    <input type="hidden" name="accion" value="guardar">
                    <input type="hidden" name="id_categoria" value="<?= e($form['id_categoria']) ?>">
                    <div class="mb-2">
                        <label class="form-label" for="nombre_categoria">Nombre</label>
                        <input class="form-control" id="nombre_categoria" name="nombre_categoria" maxlength="50" required value="<?= e($form['nombre_categoria']) ?>">
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="descripcion">Descripción</label>
                        <input class="form-control" id="descripcion" name="descripcion" maxlength="255" value="<?= e($form['descripcion']) ?>">
                    </div>
                    <button class="btn btn-primario w-100">Guardar</button>
                    <?php if ($form['id_categoria']): ?>
                        <a class="btn btn-link w-100" href="categorias.php">Cancelar</a>
                    <?php endif; ?>
                </form>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../includes/pie.php'; ?>
