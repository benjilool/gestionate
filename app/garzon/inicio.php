<?php
// ---------------------------------------------------------------
// Inicio del garzón: menú del día con platos disponibles o agotados
// y sus pedidos de hoy. Cuando la cocina marca "listo", aquí puede
// marcarlo como entregado.
// ---------------------------------------------------------------
require_once __DIR__ . '/../includes/sesion.php';
require_once __DIR__ . '/../includes/radar.php';
$usuario = requerir_rol(['garzon', 'administrador']);
$titulo  = 'Mis pedidos';

// Menú del día con las porciones que quedan de cada plato
$radar   = radar_porciones($pdo);
$resumen = radar_resumen($radar);

// Agrupar los platos por categoría para mostrarlos ordenados
$menu = [];
foreach ($radar as $p) {
    $menu[$p['nombre_categoria']][] = $p;
}

require __DIR__ . '/../includes/encabezado.php';
// Arma los números y las fichas de pedidos ($html_numeros y $html_pedidos)
require __DIR__ . '/../includes/mis_pedidos.php';
?>
<div class="cabecera">
    <div>
        <h1>Mis pedidos</h1>
    </div>
    <div class="acciones">
        <a class="btn btn-primario btn-ico" href="<?= URL_BASE ?>/garzon/nuevo_pedido.php" <?= atributos_icono('Nuevo pedido') ?>><?= icono('mas', 22) ?></a>
    </div>
</div>

<!-- Números del día (se actualizan solos) -->
<?= $html_numeros ?>

<div class="row g-4">
    <!-- Fichas de pedidos (se actualizan solas cuando la cocina avanza) -->
    <?= $html_pedidos ?>

    <!-- Menú del día: foto de cada plato con las porciones que quedan -->
    <div class="col-lg-5 order-lg-1">
        <details class="card menu-fotos" <?= count($mis_pedidos) > 3 ? '' : 'open' ?>>
            <summary class="card-header"><span><?= icono('platos', 18) ?> Menú</span><?= icono('flecha', 18) ?></summary>
            <div class="card-body pt-0">
                <ul class="rejilla-fotos">
                    <?php foreach ($radar as $p): ?>
                        <?php $det = $p['nombre'] . ' · ' . precio($p['precio']); ?>
                        <li class="<?= $p['nivel'] === 'agotado' ? 'agotado' : '' ?>" title="<?= e($det) ?>">
                            <?= miniatura('plato', $p['id_plato'], $p['nombre'], 'grande') ?>
                            <?= radar_etiqueta($p) ?>
                            <span class="visually-hidden"><?= e($det) ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </details>
    </div>
</div>

<?php require __DIR__ . '/../includes/pie.php'; ?>
