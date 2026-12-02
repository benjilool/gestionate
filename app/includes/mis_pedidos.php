<?php
// ---------------------------------------------------------------
// MIS PEDIDOS (garzón): arma las dos partes que cambian solas y
// las deja en $html_numeros (los 3 números de arriba) y
// $html_pedidos (las fichas con la línea de avance).
// La usan garzon/inicio.php (la página completa) y
// garzon/pedidos.php (solo estas partes, para actualizar sin
// recargar la página cuando la cocina avanza un pedido).
// ---------------------------------------------------------------

// Pedidos de hoy tomados por este garzón (consulta preparada con su id)
$consulta = $pdo->prepare("SELECT p.id_pedido, p.numero_mesa, p.tipo_pedido, p.estado, p.fecha_hora_ingreso,
                                  GROUP_CONCAT(CONCAT(d.cantidad, 'x ', pl.nombre) SEPARATOR ', ') AS platos
                           FROM pedidos p
                           JOIN detalle_pedidos d ON d.id_pedido = p.id_pedido
                           JOIN platos pl         ON pl.id_plato = d.id_plato
                           WHERE p.id_usuario = ? AND DATE(p.fecha_hora_ingreso) = CURDATE()
                           GROUP BY p.id_pedido
                           ORDER BY p.fecha_hora_ingreso DESC");
$consulta->execute([$usuario['id_usuario']]);
$mis_pedidos = $consulta->fetchAll();

// Platos de cada pedido (para mostrarlos como fotos con su cantidad)
$consulta = $pdo->prepare("SELECT d.id_pedido, d.id_plato, pl.nombre, d.cantidad
                           FROM detalle_pedidos d
                           JOIN pedidos p  ON p.id_pedido = d.id_pedido
                           JOIN platos pl  ON pl.id_plato = d.id_plato
                           WHERE p.id_usuario = ? AND DATE(p.fecha_hora_ingreso) = CURDATE()");
$consulta->execute([$usuario['id_usuario']]);
$platos_de = [];
foreach ($consulta->fetchAll() as $fila) {
    $platos_de[$fila['id_pedido']][] = $fila;
}
// Ícono de cada estado (acompaña a la palabra)
$icono_estado = ['pendiente' => 'reloj', 'en_preparacion' => 'cocina', 'listo' => 'check', 'entregado' => 'check', 'cancelado' => 'alerta'];

$color_estado = [
    'pendiente'      => 'secondary',
    'en_preparacion' => 'warning',
    'listo'          => 'success',
    'entregado'      => 'dark',
    'cancelado'      => 'danger',
];

$texto_estado = [
    'pendiente'      => 'Pendiente',
    'en_preparacion' => 'En preparación',
    'listo'          => 'Listo',
    'entregado'      => 'Entregado',
    'cancelado'      => 'Cancelado',
];

// Números para las tarjetas de arriba
$total_hoy   = count($mis_pedidos);
$por_entregar = count(array_filter($mis_pedidos, fn($p) => $p['estado'] === 'listo'));
$en_cocina   = count(array_filter($mis_pedidos, fn($p) => in_array($p['estado'], ['pendiente', 'en_preparacion'], true)));

// Pasos que recorre un pedido (para la barrita de avance)
// Nombre corto de cada etapa (va en gris bajo la línea de avance)
$nombres_paso = [1 => 'Recibido', 2 => 'Preparando', 3 => 'Listo', 4 => 'Entregado'];
$iconos_paso  = [1 => 'pedidos', 2 => 'cocina', 3 => 'campana', 4 => 'check'];
$pasos = ['pendiente' => 1, 'en_preparacion' => 2, 'listo' => 3, 'entregado' => 4, 'cancelado' => 0];

// ---------- Parte 1: números del día, cada uno con su ícono ----------
ob_start();
?>
    <?php foreach ([['pedidos', '', $total_hoy, 'Hoy'], ['cocina', 'naranjo', $en_cocina, 'En cocina'], ['check', 'verde', $por_entregar, 'Listos']] as [$ic, $col, $num, $txt]): ?>
        <div class="col-4">
            <div class="dato text-center" title="<?= e($txt) ?>">
                <span class="icono-redondo <?= $col ?>"><?= icono($ic) ?></span>
                <div class="numero"><?= e($num) ?></div>
                <div class="etiqueta"><?= e($txt) ?></div>
            </div>
        </div>
    <?php endforeach; ?>
<?php
$html_numeros = ob_get_clean();
// "Firma": código corto que cambia solo si cambió el contenido (así la página sabe si debe redibujar)
$html_numeros = '<div class="row g-3 mb-3" data-vivo="numeros" data-firma="' . md5($html_numeros) . '">' . $html_numeros . '</div>';

// ---------- Parte 2: fichas de los pedidos ----------
ob_start();
?>
        <?php if (!$mis_pedidos): ?>
            <div class="tarjeta-hero text-center py-4">
                <span class="icono-redondo mb-2"><?= icono('pedidos') ?></span>
                <p class="mb-2 fw-semibold">Sin pedidos hoy</p>
                <a class="btn btn-primario" href="<?= URL_BASE ?>/garzon/nuevo_pedido.php"><?= icono('mas', 18) ?> Tomar pedido</a>
            </div>
        <?php endif; ?>
        <?php foreach ($mis_pedidos as $p): ?>
            <?php $llevar = $p['tipo_pedido'] === 'llevar'; ?>
            <article class="card ficha-pedido mb-3 estado-<?= e($p['estado']) ?>" id="pedido-<?= e($p['id_pedido']) ?>"
                     aria-label="Pedido <?= e($p['id_pedido']) ?>, <?= $llevar ? 'para llevar' : 'mesa ' . e($p['numero_mesa']) ?>, <?= e($texto_estado[$p['estado']]) ?>">
                <div class="card-body">
                    <div class="d-flex align-items-center gap-3">
                        <!-- Cuadro grande con el número de mesa (o la bolsa si es para llevar) -->
                        <div class="insignia-mesa" title="<?= $llevar ? 'Para llevar' : 'Mesa ' . e($p['numero_mesa']) ?>">
                            <?= $llevar ? icono('llevar', 26) : e($p['numero_mesa']) ?>
                            <small><?= $llevar ? 'Llevar' : 'Mesa' ?></small>
                        </div>
                        <div class="flex-grow-1 min-w-0">
                            <?= fotos_platos($platos_de[$p['id_pedido']] ?? []) ?>
                        </div>
                        <div class="text-end">
                            <span class="badge text-bg-<?= $color_estado[$p['estado']] ?>"><?= icono($icono_estado[$p['estado']], 14) ?> <?= e($texto_estado[$p['estado']]) ?></span>
                            <div class="small text-muted mt-1"><?= e(date('H:i', strtotime($p['fecha_hora_ingreso']))) ?> · #<?= e($p['id_pedido']) ?></div>
                        </div>
                    </div>

                    <!-- Línea de avance: 4 etapas, cada una con su color e ícono. Se pintan las cumplidas y se resalta la actual -->
                    <?php if ($p['estado'] !== 'cancelado'): ?>
                        <?php $paso = $pasos[$p['estado']]; ?>
                        <div class="pasos" role="img" aria-label="Etapa <?= e($paso) ?> de 4: <?= e($nombres_paso[$paso]) ?>">
                            <?php for ($n = 1; $n <= 4; $n++): ?>
                                <span class="p<?= $n ?> <?= $n <= $paso ? 'hecho' : '' ?> <?= $n === $paso ? 'actual' : '' ?>"></span>
                            <?php endfor; ?>
                        </div>
                        <div class="pasos-texto" aria-hidden="true">
                            <?php for ($n = 1; $n <= 4; $n++): ?>
                                <span class="p<?= $n ?> <?= $n === $paso ? 'actual' : ($n < $paso ? 'hecho' : 'pendiente') ?>"><?= icono($iconos_paso[$n], 16) ?><?= e($nombres_paso[$n]) ?></span>
                            <?php endfor; ?>
                        </div>
                    <?php endif; ?>

                    <?php if ($p['estado'] === 'listo'): ?>
                        <form method="post" action="<?= URL_BASE ?>/acciones/cambiar_estado.php" class="mt-3">
                            <?= campo_csrf() ?>
                            <input type="hidden" name="id_pedido" value="<?= e($p['id_pedido']) ?>">
                            <input type="hidden" name="nuevo_estado" value="entregado">
                            <button class="btn btn-success w-100"><?= icono('check', 18) ?> Entregar</button>
                        </form>
                    <?php endif; ?>
                </div>
            </article>
        <?php endforeach; ?>
<?php
$html_pedidos = ob_get_clean();
$html_pedidos = '<div class="col-lg-7 order-lg-2" data-vivo="pedidos" data-firma="' . md5($html_pedidos) . '" data-vivo-url="' . URL_BASE . '/garzon/pedidos.php">' . $html_pedidos . '</div>';
