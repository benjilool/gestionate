<?php
// ---------------------------------------------------------------
// Parte de arriba de todas las páginas internas.
// En computador: menú lateral a la izquierda (como un panel profesional).
// En celular: barra de arriba, menú fijo abajo (estilo app) y hoja "Más".
// Lo que se ve depende del rol. Antes de incluirlo, la página debe
// tener $usuario y $titulo.
// ---------------------------------------------------------------
require_once __DIR__ . '/iconos.php';

// Menú de cada rol: texto => [dirección, ícono, ¿va en la barra de abajo del celular?]
$menus = [
    'administrador' => [
        'Panel'        => ['/admin/inicio.php',       'inicio',       false],
        'Plan del día' => ['/admin/plan.php',         'plan',         false],
        'Inventario'   => ['/admin/inventario.php',   'inventario',   true],
        'Cocina'       => ['/cocina/inicio.php',      'cocina',       true],
        'Tiempos'      => ['/admin/reportes.php',     'reloj',        false],
        'Platos'       => ['/admin/platos.php',       'platos',       true],
        'Recetas'      => ['/admin/recetas.php',      'recetas',      false],
        'Ingredientes' => ['/admin/ingredientes.php', 'ingredientes', false],
        'Categorías'   => ['/admin/categorias.php',   'categorias',   false],
        'Usuarios'     => ['/admin/usuarios.php',     'usuarios',     false],
    ],
    'cocina' => [
        'Cola de cocina' => ['/cocina/inicio.php', 'cocina', true],
    ],
    'garzon' => [
        'Mis pedidos'  => ['/garzon/inicio.php',       'pedidos', true],
        'Nuevo pedido' => ['/garzon/nuevo_pedido.php', 'nuevo',   true],
    ],
];
$mi_menu       = $menus[$usuario['rol']];
// Una página puede pedir que en el menú quede marcada otra opción (ej: el Resumen marca "Plan del día")
$pagina_actual = $pagina_menu ?? ($_SERVER['SCRIPT_NAME'] ?? '');
// Pestañas de la barra de abajo (celular). Al administrador se le ordenan
// como Platos, Inventario y Cocina; el resto de sus opciones va en "Más".
$barra = array_filter($mi_menu, fn($m) => $m[2]);
if ($usuario['rol'] === 'administrador') {
    $barra = array_merge(array_flip(['Platos', 'Inventario', 'Cocina']), $barra);
}
// El administrador tiene más opciones de las que caben abajo: lleva botón "Más"
$con_boton_mas = count(array_filter($mi_menu, fn($m) => !$m[2])) > 0;

// Iniciales del nombre para el círculo de perfil (ej: "Benja Mayea" -> "BM")
$iniciales = '';
foreach (array_slice(preg_split('/\s+/', trim($usuario['nombre'])), 0, 2) as $parte) {
    $iniciales .= mb_strtoupper(mb_substr($parte, 0, 1));
}

// Saludo según la hora del día
$hora   = (int) date('G');
$saludo = $hora < 12 ? 'Buenos días' : ($hora < 20 ? 'Buenas tardes' : 'Buenas noches');

// ¿Este enlace es la página que se está viendo?
function es_actual(string $ruta, string $pagina_actual): bool
{
    return str_ends_with($pagina_actual, $ruta);
}
?>
<!doctype html>
<html lang="es">
<head>
    <?php require __DIR__ . '/tema.php'; ?>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="description" content="GestiÓnate: pedidos en orden y stock al día para restaurantes de menú del día.">
    <title><?= e($titulo ?? 'GestiÓnate') ?> · GestiÓnate</title>
    <link rel="icon" href="<?= URL_BASE ?>/assets/img/icono.svg" type="image/svg+xml">
    <link href="<?= URL_BASE ?>/assets/vendor/bootstrap/bootstrap.min.css" rel="stylesheet">
    <link href="<?= URL_BASE ?>/assets/css/estilos.css?v=3.0" rel="stylesheet">
</head>
<body class="app rol-<?= e($usuario['rol']) ?>"<?php if ($usuario['rol'] === 'garzon'): ?> data-avisos="<?= URL_BASE ?>/garzon/avisos.php" data-mis-pedidos="<?= URL_BASE ?>/garzon/inicio.php"<?php endif; ?>>
<?php if ($usuario['rol'] === 'garzon'): ?>
<!-- Aquí aparecen los carteles "Mesa X lista para retirar" (los pone app.js) -->
<div id="avisos-listo" class="avisos-listo" role="status" aria-live="assertive"></div>
<?php endif; ?>

<!-- Enlace para quien usa teclado o lector de pantalla: salta el menú -->
<a class="saltar" href="#contenido">Saltar al contenido</a>

<!-- ===== Menú lateral (solo en computador) ===== -->
<aside class="lateral" aria-label="Menú principal">
    <a class="marca" href="<?= e(inicio_por_rol($usuario['rol'])) ?>">
        <span class="logo-mini" aria-hidden="true">Ó</span>
        <span>Gesti<span class="o">Ó</span>nate</span>
    </a>
    <nav class="lateral-menu">
        <?php foreach ($mi_menu as $texto => [$ruta, $icono]): ?>
            <?php $actual = es_actual($ruta, $pagina_actual); ?>
            <a class="<?= $actual ? 'activo' : '' ?>" href="<?= URL_BASE . $ruta ?>" title="<?= e($texto) ?>" <?= $actual ? 'aria-current="page"' : '' ?>>
                <?= icono($icono, 20) ?> <span><?= e($texto) ?></span>
                <?php if ($ruta === '/admin/plan.php'): ?><span class="nuevo-tag">Nuevo</span><?php endif; ?>
            </a>
        <?php endforeach; ?>
    </nav>
    <div class="lateral-usuario">
        <span class="avatar" aria-hidden="true"><?= e($iniciales) ?></span>
        <div class="flex-grow-1 overflow-hidden">
            <div class="fw-semibold text-truncate"><?= e($usuario['nombre']) ?></div>
            <div class="small text-truncate" style="opacity: .75"><?= e(ROLES[$usuario['rol']]) ?></div>
        </div>
        <a class="btn-icono" href="<?= URL_BASE ?>/logout.php" title="Cerrar sesión" aria-label="Cerrar sesión"><?= icono('salir', 20) ?></a>
    </div>
</aside>

<div class="area">
    <!-- ===== Barra de arriba: marca (celular), saludo y perfil ===== -->
    <header class="barra-app" id="barra-app">
        <div class="contenido-ancho d-flex align-items-center justify-content-between gap-3">
            <div class="min-w-0">
                <a class="marca d-lg-none" href="<?= e(inicio_por_rol($usuario['rol'])) ?>">Gesti<span class="o">Ó</span>nate</a>
                <!-- Saludo grande, como en las apps de comida -->
                <div class="saludo">
                    <span class="hola">Hola, <?= e($usuario['nombre']) ?></span>
                    <strong class="momento"><?= e($saludo) ?></strong>
                </div>
            </div>
            <div class="d-flex align-items-center gap-2">
                <span class="reloj-barra d-none d-sm-inline" data-reloj aria-hidden="true"><?= date('H:i') ?></span>
                <?= boton_tema() ?>
                <button class="avatar" type="button" data-bs-toggle="offcanvas" data-bs-target="#hoja-menu" aria-label="Abrir menú y perfil">
                    <?= e($iniciales) ?>
                </button>
            </div>
        </div>
    </header>

    <!-- ===== Menú de abajo (solo en celular), como en las apps ===== -->
    <nav class="nav-abajo" aria-label="Menú inferior">
        <?php foreach ($barra as $texto => [$ruta, $icono]): ?>
            <?php $es_nuevo = $ruta === '/garzon/nuevo_pedido.php'; $actual = es_actual($ruta, $pagina_actual); ?>
            <a class="<?= $actual ? 'activo' : '' ?> <?= $es_nuevo ? 'destacado' : '' ?>" href="<?= URL_BASE . $ruta ?>" title="<?= e($texto) ?>" <?= $actual ? 'aria-current="page"' : '' ?>>
                <?php if ($es_nuevo): ?>
                    <span class="burbuja"><?= icono('nuevo', 26) ?></span>
                <?php else: ?>
                    <?= icono($icono) ?>
                <?php endif; ?>
                <span><?= e($texto) ?></span>
            </a>
        <?php endforeach; ?>
        <?php if ($con_boton_mas): ?>
            <button type="button" data-bs-toggle="offcanvas" data-bs-target="#hoja-menu" title="Más opciones">
                <?= icono('menu') ?>
                <span>Más</span>
            </button>
        <?php endif; ?>
    </nav>

    <!-- ===== Hoja que sube desde abajo: perfil, todas las opciones y cerrar sesión ===== -->
    <div class="offcanvas offcanvas-bottom hoja" tabindex="-1" id="hoja-menu" aria-labelledby="titulo-hoja">
        <div class="agarre" aria-hidden="true"></div>
        <div class="offcanvas-header pb-2">
            <div class="d-flex align-items-center gap-3">
                <span class="avatar" aria-hidden="true" style="cursor: default"><?= e($iniciales) ?></span>
                <div>
                    <div class="fw-bold" id="titulo-hoja"><?= e($usuario['nombre']) ?></div>
                    <div class="small text-muted"><?= e($usuario['correo']) ?> · <?= e(ROLES[$usuario['rol']]) ?></div>
                </div>
            </div>
            <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Cerrar"></button>
        </div>
        <div class="offcanvas-body pt-2">
            <nav class="mosaico mb-3" aria-label="Todas las opciones">
                <?php foreach ($mi_menu as $texto => [$ruta, $icono]): ?>
                    <?php $actual = es_actual($ruta, $pagina_actual); ?>
                    <a class="<?= $actual ? 'activo' : '' ?>" href="<?= URL_BASE . $ruta ?>" title="<?= e($texto) ?>" <?= $actual ? 'aria-current="page"' : '' ?>>
                        <?= icono($icono, 26) ?>
                        <?= e($texto) ?>
                    </a>
                <?php endforeach; ?>
            </nav>
            <a class="btn btn-outline-danger w-100 py-2" href="<?= URL_BASE ?>/logout.php"><?= icono('salir', 18) ?> Cerrar sesión</a>
        </div>
    </div>

    <main class="contenido contenido-ancho" id="contenido" tabindex="-1">
    <?= mostrar_mensaje() ?>
