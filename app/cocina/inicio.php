<?php
// ---------------------------------------------------------------
// Pantalla de cocina (KDS): pedidos en orden de llegada (FIFO),
// en tarjetas chicas para verlos todos de una mirada, cada una con
// su semáforo (verde, naranja o rojo) según el tiempo estimado.
// Arriba, "para cocinar ahora" suma los platos iguales de la cola.
// La pantalla se actualiza sola, sin recargar la página (ver
// includes/cola_cocina.php y assets/js/app.js), y tiene "Modo
// pantalla" para verla en la TV de la cocina.
// ---------------------------------------------------------------
require_once __DIR__ . '/../includes/sesion.php';
$usuario = requerir_rol(['cocina', 'administrador']);
$titulo  = 'Cola de cocina';

require __DIR__ . '/../includes/encabezado.php';
require __DIR__ . '/../includes/cola_cocina.php';   // deja listos $html_resumen, $html_cola y $desde_envio
?>
<div class="cabecera">
    <div>
        <h1>Cocina</h1>
    </div>
    <div class="acciones">
        <!-- Interruptor: desde cuándo corre el reloj (al enviar el garzón, o al apretar "Preparar") -->
        <form method="post" action="<?= URL_BASE ?>/acciones/guardar_ajuste.php">
            <?= campo_csrf() ?>
            <input type="hidden" name="ajuste" value="reloj_desde_envio">
            <input type="hidden" name="valor" value="<?= $desde_envio ? '0' : '1' ?>">
            <button class="btn btn-vidrio btn-sm interruptor <?= $desde_envio ? 'activo' : '' ?>" id="reloj-desde-envio" role="switch" aria-checked="<?= $desde_envio ? 'true' : 'false' ?>"
                    title="Desde cuándo corre el reloj. Encendido: desde que el garzón envía el pedido. Apagado: desde que la cocina aprieta Preparar.">
                <span class="perilla" aria-hidden="true"></span> <?= icono('reloj', 16) ?> <?= $desde_envio ? 'Desde el envío' : 'Desde Preparar' ?>
            </button>
        </form>
        <!-- En vivo: la cola se actualiza sola. Se puede pausar (por accesibilidad: dar tiempo para leer) -->
        <button type="button" class="btn btn-vidrio btn-sm" id="pausar-vivo" aria-pressed="false" <?= atributos_icono('Se actualiza sola. Toca para pausar o seguir') ?>>
            <span class="punto-vivo"></span> <span id="texto-vivo">En vivo</span>
        </button>
        <button type="button" class="btn btn-vidrio btn-ico" id="modo-pantalla" aria-pressed="false" <?= atributos_icono('Modo pantalla grande') ?>>
            <?= icono('pantalla', 20) ?>
        </button>
    </div>
</div>

<?= $html_resumen ?>
<?= $html_cola ?>
<?php require __DIR__ . '/../includes/pie.php'; ?>
