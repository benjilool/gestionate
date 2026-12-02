<?php
// ---------------------------------------------------------------
// COLA DE COCINA: arma las dos partes que cambian solas en la
// pantalla de cocina y las deja en $html_resumen y $html_cola.
//   - resumen: cuántos pedidos hay y qué platos hay que cocinar
//   - cola: una tarjeta chica por pedido, con su semáforo
// La usan cocina/inicio.php (la página completa) y cocina/cola.php
// (solo estas partes, para actualizar sin recargar la página).
//
// SEMÁFORO: compara el tiempo que lleva el pedido con el tiempo
// estimado de su plato más lento.
//   verde   = lleva menos del 80 % del tiempo estimado
//   naranja = entre el 80 % y el 100 %
//   rojo    = ya se pasó del tiempo estimado
// ---------------------------------------------------------------
require_once __DIR__ . '/ajustes.php';
require_once __DIR__ . '/imagenes.php';

// Ajuste del local: ¿el reloj corre desde que el garzón envía el pedido?
$desde_envio = (bool) ajuste('reloj_desde_envio');

// FIFO: el primero que llegó es el primero que se muestra.
// Se piden los segundos que lleva cada pedido desde el envío y desde "Preparar".
$cola = $pdo->query("SELECT v.*,
                            TIMESTAMPDIFF(SECOND, p.fecha_hora_ingreso, NOW())       AS seg_envio,
                            TIMESTAMPDIFF(SECOND, p.fecha_inicio_preparacion, NOW()) AS seg_preparando
                     FROM vista_cola_cocina v
                     JOIN pedidos p ON p.id_pedido = v.id_pedido
                     ORDER BY v.fecha_hora_ingreso ASC")->fetchAll();

// Resumen para cocinar: cuántas porciones de cada plato hay en toda la cola
$resumen = $pdo->query("SELECT pl.id_plato, pl.nombre, SUM(dp.cantidad) AS total
                        FROM pedidos p
                        JOIN detalle_pedidos dp ON dp.id_pedido = p.id_pedido
                        JOIN platos pl          ON pl.id_plato  = dp.id_plato
                        WHERE p.estado IN ('pendiente', 'en_preparacion')
                        GROUP BY pl.id_plato, pl.nombre
                        ORDER BY total DESC, pl.nombre")->fetchAll();

// Platos de cada pedido de la cola, con su foto, cantidad y observación
$platos_de = [];
$detalle = $pdo->query("SELECT dp.id_pedido, pl.id_plato, pl.nombre, dp.cantidad, dp.observaciones
                        FROM detalle_pedidos dp
                        JOIN pedidos p  ON p.id_pedido = dp.id_pedido
                        JOIN platos pl  ON pl.id_plato = dp.id_plato
                        WHERE p.estado IN ('pendiente', 'en_preparacion')
                        ORDER BY dp.id_detalle")->fetchAll();
foreach ($detalle as $fila) {
    $platos_de[$fila['id_pedido']][] = $fila;
}

// Texto de cada luz del semáforo
$texto_semaforo = ['verde' => 'A tiempo', 'amarillo' => 'Por vencer', 'rojo' => 'Atrasado', 'espera' => 'En espera'];

// Calcula el reloj y la luz de cada pedido
$atrasados = 0;
foreach ($cola as $i => $p) {
    $estimado = max(1, (int) $p['minutos_estimados']) * 60;   // en segundos
    if ($desde_envio || $p['estado'] === 'en_preparacion') {
        $segundos = max(0, (int) ($desde_envio ? $p['seg_envio'] : $p['seg_preparando']));
        $luz = $segundos < $estimado * 0.8 ? 'verde' : ($segundos <= $estimado ? 'amarillo' : 'rojo');
    } else {
        // El reloj parte con "Preparar": mientras tanto se muestra cuánto lleva esperando, sin semáforo
        $segundos = max(0, (int) $p['seg_envio']);
        $luz = 'espera';
    }
    $cola[$i]['segundos'] = $segundos;
    $cola[$i]['luz'] = $luz;
    if ($luz === 'rojo') {
        $atrasados++;
    }
}

// "Firma": un código corto que cambia solo cuando cambia la cola.
// La página lo compara para saber si tiene que volver a dibujar las tarjetas.
$firma_cola = md5(json_encode([$desde_envio, array_map(fn($p) => [$p['id_pedido'], $p['estado']], $cola), $detalle]));

// ---------- Parte 1: resumen ----------
ob_start();
?>
<div class="resumen-kds">
    <!-- Cuántos pedidos hay y cuántos van atrasados -->
    <span class="pastilla" title="Pedidos en la cola"><?= icono('pedidos', 18) ?> <?= count($cola) ?></span>
    <span class="pastilla peligro" data-atrasados title="Pedidos atrasados" <?= $atrasados ? '' : 'hidden' ?>><?= icono('alerta', 18) ?> <b><?= $atrasados ?></b></span>
    <?php if ($resumen): ?>
        <!-- Para cocinar ahora: foto de cada plato con el total de porciones en la cola -->
        <div class="flex-grow-1 min-w-0" role="group" aria-label="Para cocinar ahora">
            <?= fotos_platos(array_map(fn($r) => ['id_plato' => $r['id_plato'], 'nombre' => $r['nombre'], 'cantidad' => $r['total']], $resumen), 'grandes') ?>
        </div>
    <?php endif; ?>
</div>
<?php
$html_resumen = ob_get_clean();
$html_resumen = '<section class="mb-3" data-vivo="resumen" data-firma="' . md5($html_resumen) . '">' . $html_resumen . '</section>';

// ---------- Parte 2: tarjetas de la cola ----------
ob_start();
?>
<section data-vivo="cola" data-firma="<?= e($firma_cola) ?>" data-vivo-url="<?= URL_BASE ?>/cocina/cola.php" aria-label="Pedidos en cola">
    <?php if (!$cola): ?>
        <div class="tarjeta-hero text-center py-5">
            <span class="icono-redondo verde mb-2"><?= icono('check') ?></span>
            <p class="fs-5 fw-bold mb-0">Cocina al día</p>
        </div>
    <?php endif; ?>
    <div class="rejilla-kds">
        <?php foreach ($cola as $n => $p): ?>
            <?php
            $llevar = $p['tipo_pedido'] === 'llevar';
            $min = intdiv($p['segundos'], 60);
            $seg = $p['segundos'] % 60;
            ?>
            <!-- data-seg: segundos que lleva; data-est: minutos estimados. Con eso el reloj avanza solo en la pantalla -->
            <article class="card tarjeta-kds <?= e($p['luz']) ?>" data-pedido="<?= e($p['id_pedido']) ?>"
                     data-seg="<?= e($p['segundos']) ?>" data-est="<?= e($p['minutos_estimados']) ?>" data-corre="<?= $p['luz'] === 'espera' ? '0' : '1' ?>"
                     aria-label="Pedido <?= e($p['id_pedido']) ?>, <?= $llevar ? 'para llevar' : 'mesa ' . e($p['numero_mesa']) ?>, <?= e($texto_semaforo[$p['luz']]) ?>">
                <!-- Franja de color del semáforo: mesa, lugar en la cola y reloj -->
                <header class="cabeza-kds">
                    <div class="insignia-mesa" title="<?= $llevar ? 'Para llevar' : 'Mesa ' . e($p['numero_mesa']) ?>">
                        <?= $llevar ? icono('llevar', 20) : e($p['numero_mesa']) ?>
                        <small><?= $llevar ? 'Llevar' : 'Mesa' ?></small>
                    </div>
                    <div class="quien" title="Lugar en la cola, hora de llegada y garzón">
                        <b>N.º <?= $n + 1 ?></b>
                        <span><?= e(date('H:i', strtotime($p['fecha_hora_ingreso']))) ?> · <?= e($p['garzon']) ?></span>
                    </div>
                    <div class="tiempo" title="Tiempo que lleva / minutos estimados">
                        <div class="reloj-kds"><span data-reloj><?= $min ?>:<?= str_pad((string) $seg, 2, '0', STR_PAD_LEFT) ?></span><small>/<?= e($p['minutos_estimados']) ?>′</small></div>
                        <span class="luz" data-luz><?= e($texto_semaforo[$p['luz']]) ?></span>
                    </div>
                </header>
                <!-- Cada plato: foto, cantidad, nombre y la nota del garzón -->
                <ul class="list-unstyled platos-kds mb-0">
                    <?php foreach ($platos_de[$p['id_pedido']] ?? [] as $pl): ?>
                        <li>
                            <?= miniatura('plato', $pl['id_plato'], $pl['nombre']) ?>
                            <b class="cantidad"><?= e($pl['cantidad']) ?></b>
                            <span class="flex-grow-1"><?= e($pl['nombre']) ?>
                                <?php if ($pl['observaciones']): ?><span class="obs"><?= icono('alerta', 14) ?> <?= e($pl['observaciones']) ?></span><?php endif; ?>
                            </span>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <form method="post" action="<?= URL_BASE ?>/acciones/cambiar_estado.php" class="pie-kds">
                    <?= campo_csrf() ?>
                    <input type="hidden" name="id_pedido" value="<?= e($p['id_pedido']) ?>">
                    <?php if ($p['estado'] === 'pendiente'): ?>
                        <input type="hidden" name="nuevo_estado" value="en_preparacion">
                        <button class="btn btn-primario w-100"><?= icono('cocina', 18) ?> Preparar</button>
                    <?php else: ?>
                        <input type="hidden" name="nuevo_estado" value="listo">
                        <button class="btn btn-success w-100"><?= icono('check', 18) ?> Listo</button>
                    <?php endif; ?>
                </form>
            </article>
        <?php endforeach; ?>
    </div>
</section>
<?php
$html_cola = ob_get_clean();
