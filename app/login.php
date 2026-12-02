<?php
// ---------------------------------------------------------------
// Inicio de sesión. Revisa correo y contraseña contra la tabla usuarios
// y manda a cada persona a la página de su rol.
// ---------------------------------------------------------------
require_once __DIR__ . '/includes/sesion.php';
require_once __DIR__ . '/includes/iconos.php';

// Si ya está conectado, no tiene sentido mostrar el login
if (!empty($_SESSION['rol'])) {
    redirigir(inicio_por_rol($_SESSION['rol']));
}

$error  = '';
$correo = '';

// Para frenar a quien prueba muchas contraseñas: 5 intentos y luego esperar 1 minuto
$max_intentos = 5;
$espera_seg   = 60;
$intentos     = $_SESSION['intentos_login'] ?? 0;
$bloqueado_hasta = $_SESSION['bloqueo_login'] ?? 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validar_csrf();
    $correo = post_texto('correo');
    $clave  = (is_string($_POST['clave'] ?? null) ? $_POST['clave'] : '');

    if (time() < $bloqueado_hasta) {
        $error = 'Demasiados intentos. Espera un minuto y vuelve a probar.';
    } elseif ($correo === '' || $clave === '') {
        $error = 'Escribe tu correo y tu contraseña.';
    } else {
        // Consulta preparada: el correo va como dato aparte, nunca pegado al SQL
        $consulta = $pdo->prepare('SELECT id_usuario, nombre, password_hash, rol, activo FROM usuarios WHERE correo = ?');
        $consulta->execute([$correo]);
        $usuario = $consulta->fetch();

        // password_verify compara la clave escrita con la guardada cifrada
        if ($usuario && password_verify($clave, $usuario['password_hash'])) {
            if (!$usuario['activo']) {
                $error = 'Tu usuario está desactivado. Habla con el administrador.';
            } else {
                // Clave correcta: nuevo id de sesión (evita robo de sesión) y guardamos sus datos
                session_regenerate_id(true);
                $_SESSION['id_usuario'] = $usuario['id_usuario'];
                $_SESSION['nombre']     = $usuario['nombre'];
                $_SESSION['rol']        = $usuario['rol'];
                unset($_SESSION['intentos_login'], $_SESSION['bloqueo_login']);
                redirigir(inicio_por_rol($usuario['rol']));
            }
        } else {
            // Mismo mensaje si falla el correo o la clave: así no se sabe qué correos existen
            $error = 'Correo o contraseña incorrectos.';
            $intentos++;
            $_SESSION['intentos_login'] = $intentos;
            if ($intentos >= $max_intentos) {
                $_SESSION['bloqueo_login']  = time() + $espera_seg;
                $_SESSION['intentos_login'] = 0;
            }
        }
    }
}

// Avisos que llegan por la dirección (después de salir, por ejemplo)
$avisos = [
    'salio'    => 'Cerraste sesión correctamente.',
    'inactivo' => 'Tu sesión se cerró porque el usuario fue desactivado.',
];
$aviso = $avisos[$_GET['msg'] ?? ''] ?? '';
?>
<!doctype html>
<html lang="es">
<head>
    <?php require __DIR__ . '/includes/tema.php'; ?>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>Iniciar sesión · GestiÓnate</title>
    <link href="<?= URL_BASE ?>/assets/vendor/bootstrap/bootstrap.min.css" rel="stylesheet">
    <link href="<?= URL_BASE ?>/assets/css/estilos.css?v=3.0" rel="stylesheet">
    <link rel="icon" href="<?= URL_BASE ?>/assets/img/icono.svg" type="image/svg+xml">
</head>
<body class="fondo-login">
<?= boton_tema('flotante') ?>
<main class="container">
    <div class="login-grid">
        <!-- Lado izquierdo: la promesa del producto (en celular queda arriba y más corta) -->
        <section class="login-promesa">
            <div class="d-flex align-items-center gap-3 mb-4">
                <div class="logo-app" aria-hidden="true">Ó</div>
                <div>
                    <div class="fs-3 fw-bold" style="letter-spacing: -1px">Gesti<span style="color: var(--brand-o)">Ó</span>nate</div>
                    <div style="opacity: .85">Tu stock, claro y al día.</div>
                </div>
            </div>
            <h1 class="d-none d-lg-block mb-3">Pedidos en orden.<br>Stock al día.</h1>
            <div class="d-none d-lg-block">
                <div class="punto"><span class="mini"><img src="<?= URL_BASE ?>/assets/img/comida/guiso.webp" alt=""></span><div><strong>Cocina en orden</strong><br>Pedidos por llegada, con semáforo.</div></div>
                <div class="punto"><span class="mini"><img src="<?= URL_BASE ?>/assets/img/comida/pescado.webp" alt=""></span><div><strong>Plan del día</strong><br>Cuánto se va a vender y qué comprar.</div></div>
                <div class="punto"><span class="mini"><img src="<?= URL_BASE ?>/assets/img/comida/arroz.webp" alt=""></span><div><strong>Stock por receta</strong><br>Cada venta descuenta sus ingredientes.</div></div>
            </div>
        </section>

        <!-- Lado derecho: tarjeta blanca con el formulario -->
        <section class="tarjeta-login p-4 p-md-5" aria-labelledby="titulo-login">
            <h2 class="h4 fw-bold mb-1" id="titulo-login" style="color: var(--text-primary)">Iniciar sesión</h2>
            <div class="mb-4"></div>

            <?php if ($aviso): ?>
                <div class="alert alert-info py-2" role="status"><?= e($aviso) ?></div>
            <?php endif; ?>
            <?php if ($error): ?>
                <div class="alert alert-danger py-2" role="alert" id="error-login"><?= e($error) ?></div>
            <?php endif; ?>

            <form method="post" novalidate>
                <?= campo_csrf() ?>
                <div class="mb-3">
                    <label for="correo" class="form-label">Correo</label>
                    <input type="email" class="form-control" id="correo" name="correo" placeholder="nombre@gestionate.cl"
                           value="<?= e($correo) ?>" required autofocus autocomplete="username"
                           <?= $error ? 'aria-invalid="true" aria-describedby="error-login"' : '' ?>>
                </div>
                <div class="mb-4">
                    <label for="clave" class="form-label">Contraseña</label>
                    <div class="campo-clave">
                        <input type="password" class="form-control" id="clave" name="clave"
                               required autocomplete="current-password">
                        <!-- Botón del ojo: muestra u oculta lo escrito -->
                        <button type="button" data-ver-clave="clave" aria-label="Mostrar contraseña"><?= icono('ojo', 20) ?></button>
                    </div>
                </div>
                <button type="submit" class="btn btn-primario w-100 py-2 fs-6">Entrar</button>
            </form>

            <?php if (MODO_DEMO): ?>
                <!-- Solo en modo demostración: rellena el formulario con un usuario de prueba -->
                <div class="mt-4 pt-3 border-top">
                    <div class="small text-muted mb-2">Usuarios de prueba</div>
                    <div class="d-flex gap-2 cuentas-demo" data-clave="Gestionate2026">
                        <button type="button" data-demo="admin@gestionate.cl">Administrador</button>
                        <button type="button" data-demo="cocina@gestionate.cl">Cocina</button>
                        <button type="button" data-demo="garzon1@gestionate.cl">Garzón</button>
                    </div>
                </div>
            <?php endif; ?>
        </section>
    </div>
</main>
<script src="<?= URL_BASE ?>/assets/js/app.js?v=2.3"></script>
</body>
</html>
