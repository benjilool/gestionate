<?php
// ---------------------------------------------------------------
// Pantalla de cocina (KDS): pedidos en orden de llegada (FIFO)
// con semáforo verde, amarillo o rojo según el tiempo estimado.
// Arriba, el resumen "para cocinar ahora" suma los platos iguales
// de toda la cola (así se pueden preparar en tanda).
// La página se actualiza sola cada 30 segundos (se puede pausar)
// y tiene "Modo pantalla" para verla en la TV de la cocina.
// ---------------------------------------------------------------
require_once __DIR__ . '/../includes/sesion.php';
$usuario = requerir_rol(['cocina', 'administrador']);
$titulo  = 'Cola de cocina';

// FIFO: el primero que llegó es el primero que se muestra
$cola = $pdo->query('SELECT * FROM vista_cola_cocina ORDER BY fecha_hora_ingreso ASC')->fetchAll();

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

// Color y texto para cada luz del semáforo
$color = ['verde' => 'success', 'amarillo' => 'warning', 'rojo' => 'danger'];
$texto_semaforo = ['verde' => 'A tiempo', 'amarillo' => 'Por vencer', 'rojo' => 'Atrasado'];
$atrasados = count(array_filter($cola, fn($p) => $p['semaforo'] === 'rojo'));

require __DIR__ . '/../includes/encabezado.php';
?>
<div class="cabecera">
    <div>
        <h1>Cocina</h1>
    </div>
    <div class="acciones">
        <!-- Cuántos pedidos hay y cuántos van atrasados -->
        <span class="pastilla" title="Pedidos en la cola"><?= icono('pedidos', 18) ?> <?= count($cola) ?></span>
        <?php if ($atrasados): ?>
            <span class="pastilla peligro" title="Pedidos atrasados"><?= icono('alerta', 18) ?> <?= $atrasados ?></span>
        <?php endif; ?>
        <!-- Pausar la recarga automática (por accesibilidad: dar tiempo para leer) -->
        <button type="button" class="btn btn-vidrio btn-sm" id="pausar-recarga" aria-pressed="false" data-autorecarga="30" <?= atributos_icono('Se actualiza sola. Toca para pausar o seguir') ?>>
            <span class="punto-vivo"></span> <span id="texto-recarga"><span id="cuenta-regresiva">30</span> s</span>
        </button>
        <button type="button" class="btn btn-vidrio btn-ico" id="modo-pantalla" aria-pressed="false" <?= atributos_icono('Modo pantalla grande') ?>>
            <?= icono('pantalla', 20) ?>
        </button>
    </div>
</div>

<?php if ($resumen): ?>
    <!-- Para cocinar ahora: foto de cada plato con el total de porciones en la cola -->
    <section class="mb-4" aria-label="Para cocinar ahora">
        <?= fotos_platos(array_map(fn($r) => ['id_plato' => $r['id_plato'], 'nombre' => $r['nombre'], 'cantidad' => $r['total']], $resumen), 'grandes') ?>
    </section>
<?php endif; ?>

<?php if (!$cola): ?>
    <div class="tarjeta-hero text-center py-5">
        <span class="icono-redondo verde mb-2"><?= icono('check') ?></span>
        <p class="fs-5 fw-bold mb-0">Cocina al día</p>
    </div>
<?php endif; ?>

<div class="row g-3">
    <?php foreach ($cola as $n => $p): ?>
        <?php $llevar = $p['tipo_pedido'] === 'llevar'; ?>
        <div class="col-12 col-md-6 col-xxl-4">
            <article class="card tarjeta-kds <?= e($p['semaforo']) ?>" aria-label="Pedido <?= e($p['id_pedido']) ?>, <?= $llevar ? 'para llevar' : 'mesa ' . e($p['numero_mesa']) ?>, <?= e($texto_semaforo[$p['semaforo']]) ?>">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center mb-3 gap-2">
                        <div class="d-flex align-items-center gap-3">
                            <div class="insignia-mesa" title="<?= $llevar ? 'Para llevar' : 'Mesa ' . e($p['numero_mesa']) ?>">
                                <?= $llevar ? icono('llevar', 26) : e($p['numero_mesa']) ?>
                                <small><?= $llevar ? 'Llevar' : 'Mesa' ?></small>
                            </div>
                            <div class="small text-muted" title="Lugar en la cola, hora de llegada y garzón">
                                <div class="fw-bold">N.º <?= $n + 1 ?></div>
                                <?= e(date('H:i', strtotime($p['fecha_hora_ingreso']))) ?> · <?= e($p['garzon']) ?>
                            </div>
                        </div>
                        <div class="text-end" title="Minutos que lleva / minutos estimados">
                            <div class="reloj-kds"><?= e($p['minutos_transcurridos']) ?><small class="fs-6 text-muted">/<?= e($p['minutos_estimados']) ?>′</small></div>
                            <span class="badge text-bg-<?= $color[$p['semaforo']] ?>"><?= e($texto_semaforo[$p['semaforo']]) ?></span>
                        </div>
                    </div>
                    <!-- Cada plato: foto, cantidad grande, nombre y la nota del garzón -->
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
                </div>
                <div class="card-footer">
                    <form method="post" action="<?= URL_BASE ?>/acciones/cambiar_estado.php">
                        <?= campo_csrf() ?>
                        <input type="hidden" name="id_pedido" value="<?= e($p['id_pedido']) ?>">
                        <?php if ($p['estado'] === 'pendiente'): ?>
                            <input type="hidden" name="nuevo_estado" value="en_preparacion">
                            <button class="btn btn-primario w-100 py-2"><?= icono('cocina', 20) ?> Preparar</button>
                        <?php else: ?>
                            <input type="hidden" name="nuevo_estado" value="listo">
                            <button class="btn btn-success w-100 py-2"><?= icono('check', 20) ?> Listo</button>
                        <?php endif; ?>
                    </form>
                </div>
            </article>
        </div>
    <?php endforeach; ?>
</div>
<?php require __DIR__ . '/../includes/pie.php'; ?>
