<?php
/** Cabecera común. Variables opcionales: $tituloPagina, $claseBody, $refrescarCada (segundos). */
$usuario = usuarioActual();

// Menú: página => [texto, roles que la ven, páginas donde queda marcada como activa]
$menu = [
    'panel.php'        => ['Panel', ['administrador', 'garzon'], ['panel.php']],
    'pedido_nuevo.php' => ['Tomar pedido', ['administrador', 'garzon'], ['pedido_nuevo.php']],
    'mis_pedidos.php'  => ['Mis pedidos', ['administrador', 'garzon'], ['mis_pedidos.php']],
    'inventario.php'   => ['Inventario', ['administrador'], ['inventario.php']],
    'platos.php'       => ['Platos', ['administrador'], ['platos.php', 'categorias.php', 'ingredientes.php']],
    'cierre_dia.php'   => ['Cierre del día', ['administrador'], ['cierre_dia.php']],
    'cocina.php'       => ['Cocina', ['administrador', 'cocina'], ['cocina.php']],
];
$paginaActual = basename($_SERVER['SCRIPT_NAME']);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php if (!empty($refrescarCada)): ?>
        <meta http-equiv="refresh" content="<?= (int) $refrescarCada ?>">
    <?php endif; ?>
    <title><?= e($tituloPagina ?? 'GestiÓnate') ?> · GestiÓnate</title>
    <link rel="icon" type="image/svg+xml" href="img/icono-claro.svg">
    <link rel="icon" type="image/png" href="img/favicon.png"><?php // respaldo para navegadores sin favicon SVG ?>
    <link rel="apple-touch-icon" href="img/icono.png">
    <?php // ?v=fecha del archivo: si el CSS cambia, el navegador no usa la copia vieja de su caché ?>
    <link rel="stylesheet" href="css/estilos.css?v=<?= (int) filemtime(__DIR__ . '/../css/estilos.css') ?>">
</head>
<body class="<?= e($claseBody ?? '') ?>">
<?php if ($usuario): ?>
    <header class="barra">
        <a class="marca marca--chica" href="index.php">
            <img class="marca__icono" src="img/icono-oscuro.svg" alt="" width="28" height="28">Gesti<span>Ó</span>nate
        </a>
        <nav class="barra__nav">
            <?php foreach ($menu as $pagina => [$texto, $roles, $activaEn]): ?>
                <?php if (in_array($usuario['rol'], $roles, true)): ?>
                    <a href="<?= e($pagina) ?>" class="<?= in_array($paginaActual, $activaEn, true) ? 'activo' : '' ?>"><?= e($texto) ?></a>
                <?php endif; ?>
            <?php endforeach; ?>
        </nav>
        <div class="barra__usuario">
            <span><?= e($usuario['nombre']) ?> · <?= e($usuario['rol']) ?></span>
            <form method="post" action="logout.php">
                <input type="hidden" name="csrf" value="<?= e(tokenCsrf()) ?>">
                <button class="btn btn--texto" type="submit">Salir</button>
            </form>
        </div>
    </header>
<?php endif; ?>
