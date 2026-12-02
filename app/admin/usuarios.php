<?php
// ---------------------------------------------------------------
// Usuarios: el administrador ve la lista, crea usuarios nuevos
// y puede activarlos o desactivarlos.
// ---------------------------------------------------------------
require_once __DIR__ . '/../includes/sesion.php';
$usuario = requerir_rol(['administrador']);
$titulo  = 'Usuarios';

$errores = [];
$form = ['nombre' => '', 'correo' => '', 'rol' => 'garzon'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validar_csrf();
    $accion = post_texto('accion');

    if ($accion === 'crear') {
        $form['nombre'] = post_texto('nombre');
        $form['correo'] = post_texto('correo');
        $form['rol']    = post_texto('rol');
        $clave          = (is_string($_POST['clave'] ?? null) ? $_POST['clave'] : '');

        // Revisar los datos antes de guardar
        if ($form['nombre'] === '' || mb_strlen($form['nombre']) > 100) {
            $errores[] = 'El nombre es obligatorio (máximo 100 caracteres).';
        }
        if (!filter_var($form['correo'], FILTER_VALIDATE_EMAIL) || mb_strlen($form['correo']) > 100) {
            $errores[] = 'El correo no es válido.';
        }
        if (!array_key_exists($form['rol'], ROLES)) {
            $errores[] = 'Elige un rol válido.';
        }
        if (mb_strlen($clave) < 8) {
            $errores[] = 'La contraseña debe tener al menos 8 caracteres.';
        }

        if (!$errores) {
            try {
                // password_hash cifra la clave: en la BD nunca queda la clave real
                $guardar = $pdo->prepare('INSERT INTO usuarios (nombre, correo, password_hash, rol) VALUES (?, ?, ?, ?)');
                $guardar->execute([$form['nombre'], $form['correo'], password_hash($clave, PASSWORD_DEFAULT), $form['rol']]);
                mensaje('success', 'Usuario creado: ' . $form['correo']);
                redirigir(URL_BASE . '/admin/usuarios.php');
            } catch (PDOException $ex) {
                // 23000 = el correo ya existe (es UNIQUE en la tabla)
                $errores[] = $ex->getCode() === '23000' ? 'Ya existe un usuario con ese correo.' : 'No se pudo guardar el usuario.';
            }
        }
    }

    if ($accion === 'cambiar_activo') {
        $id = (int) ($_POST['id_usuario'] ?? 0);
        if ($id === (int) $usuario['id_usuario']) {
            mensaje('warning', 'No puedes desactivar tu propio usuario.');
        } else {
            $cambiar = $pdo->prepare('UPDATE usuarios SET activo = NOT activo WHERE id_usuario = ?');
            $cambiar->execute([$id]);
            mensaje('success', 'Estado del usuario actualizado.');
        }
        redirigir(URL_BASE . '/admin/usuarios.php');
    }
}

$usuarios = $pdo->query('SELECT id_usuario, nombre, correo, rol, activo, creado_en FROM usuarios ORDER BY rol, nombre')->fetchAll();

require __DIR__ . '/../includes/encabezado.php';
?>
<div class="cabecera">
    <div>
        <h1>Usuarios</h1>
    </div>
</div>
<div class="row g-4">
    <div class="col-lg-8">
        <div class="card">
            <div class="table-responsive">
                <table class="table mb-0 align-middle">
                    <thead><tr><th>Nombre</th><th>Correo</th><th>Rol</th><th>Estado</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($usuarios as $u): ?>
                        <tr class="<?= $u['activo'] ? '' : 'text-muted' ?>">
                            <td><?= e($u['nombre']) ?></td>
                            <td><?= e($u['correo']) ?></td>
                            <td><?= e(ROLES[$u['rol']]) ?></td>
                            <td><?= $u['activo'] ? '<span class="badge text-bg-success">Activo</span>' : '<span class="badge text-bg-secondary">Inactivo</span>' ?></td>
                            <td class="text-end">
                                <?php if ($u['id_usuario'] != $usuario['id_usuario']): ?>
                                    <form method="post" class="d-inline">
                                        <?= campo_csrf() ?>
                                        <input type="hidden" name="accion" value="cambiar_activo">
                                        <input type="hidden" name="id_usuario" value="<?= e($u['id_usuario']) ?>">
                                        <button class="btn btn-sm btn-ico btn-outline-<?= $u['activo'] ? 'secondary' : 'success' ?>" <?= atributos_icono($u['activo'] ? 'Desactivar usuario' : 'Activar usuario') ?>><?= icono($u['activo'] ? 'apagar' : 'play', 18) ?></button>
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
            <div class="card-header">Crear usuario</div>
            <div class="card-body">
                <?php foreach ($errores as $err): ?>
                    <div class="alert alert-danger py-2" role="alert"><?= e($err) ?></div>
                <?php endforeach; ?>
                <form method="post">
                    <?= campo_csrf() ?>
                    <input type="hidden" name="accion" value="crear">
                    <div class="mb-2">
                        <label class="form-label" for="nombre">Nombre</label>
                        <input class="form-control" id="nombre" name="nombre" maxlength="100" required value="<?= e($form['nombre']) ?>">
                    </div>
                    <div class="mb-2">
                        <label class="form-label" for="correo">Correo</label>
                        <input class="form-control" type="email" id="correo" name="correo" maxlength="100" required value="<?= e($form['correo']) ?>">
                    </div>
                    <div class="mb-2">
                        <label class="form-label" for="rol">Rol</label>
                        <select class="form-select" id="rol" name="rol">
                            <?php foreach (ROLES as $valor => $texto): ?>
                                <option value="<?= e($valor) ?>" <?= $form['rol'] === $valor ? 'selected' : '' ?>><?= e($texto) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="clave">Contraseña</label>
                        <input class="form-control" type="password" id="clave" name="clave" minlength="8" required autocomplete="new-password">
                        <div class="form-text">Mínimo 8 caracteres.</div>
                    </div>
                    <button class="btn btn-primario w-100">Crear usuario</button>
                </form>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../includes/pie.php'; ?>
