# GestiÓnate · Aplicación web (versión 1.0, 01/12/2026)

Sistema KDS (pantalla de cocina) + control de inventario para restaurantes pequeños de menú del día.
PHP + MySQL (XAMPP) + Bootstrap 5 (incluido en la carpeta, funciona sin internet).

## 1. Instalar en XAMPP (5 minutos)

1. Copiar la carpeta `gestionate` dentro de `C:\xampp\htdocs\` (debe quedar `C:\xampp\htdocs\gestionate\index.php`).
2. Abrir el panel de XAMPP y encender **Apache** y **MySQL**.
3. Entrar a http://localhost/phpmyadmin, pestaña **Importar**, elegir `gestionate/bd/Base_de_datos.sql` y presionar **Importar**.
   El script crea la base `gestionate_db` con las 8 tablas, los procedimientos, las vistas y datos de prueba.
4. Abrir http://localhost/gestionate

Si la carpeta tiene otro nombre, cambiar `URL_BASE` en `config/conexion.php`.
Si MySQL tiene clave, cambiar `$clave_bd` en el mismo archivo.

Antes de la demo conviene volver a importar el script: deja los datos limpios y los pedidos de prueba con la hora del momento.

## 1b. Novedades de la versión 1.0 (para el examen)

### Función innovadora principal: Plan del día con pronóstico (`admin/plan.php`, cálculos en `includes/plan.php`)
Con los pedidos que el garzón ya registra, el sistema calcula qué va a pasar el próximo día de atención:
1. **Qué se va a vender:** porciones esperadas de cada plato (promedio de los mismos días de la semana, últimas 8 semanas) y entre cuánto ha variado.
2. **Cuándo viene la hora punta:** porciones por cada media hora, y qué dejar avanzado antes de la media hora más cargada.
3. **Qué encargar:** porciones esperadas × receta + 10 % de margen − stock actual, redondeado a una cantidad cómoda. Deja el pedido listo para copiar, mandar por WhatsApp o imprimir.
4. **Cuánto vale:** la venta esperada y la **venta que se pierde si no se repone** (porciones que faltarían × precio).
5. **¿Se puede confiar?:** compara el pronóstico del último día con lo que se vendió de verdad (porcentaje de acierto).

No cambia la base de datos (mismas 8 tablas) y nadie anota nada extra. Para verlo con datos hay que importar `bd/Historial_de_prueba.sql` (punto 1c).

Argumentos para "¿por qué es innovadora?":
- **Pasa de registrar a anticipar.** Los sistemas revisados el 28/11 (Toteat, Fudo, Loyverse) muestran reportes de lo que ya se vendió y alertas de stock mínimo; el Plan del día dice cuánto preparar y encargar mañana. (Revisar sus páginas antes de afirmar que no lo tienen.)
- **Calza con el menú del día.** El local encarga su stock a diario y hoy lo decide de memoria; aquí sale solo de la receta y de las ventas.
- **Se mide en pesos.** Muestra la venta que se perdería por falta de stock, así el dueño ve lo que gana con el sistema.

### Porciones disponibles (`includes/radar.php`)
Calcula las porciones que quedan de cada plato (stock ÷ receta, manda el ingrediente que alcanza para menos). El garzón las ve en cada plato de "Nuevo pedido" y no puede marcar más porciones de las que quedan; el administrador ve en su panel los platos por agotarse.

### El plan se adapta a cada local

No todos los restaurantes trabajan igual, así que el administrador arma el plan a su manera, sin tocar la base de datos:

- **Ciclo de compra**: mañana, 3 días, la semana o el mes (valor inicial en `CICLO_COMPRA_DIAS` de `config/conexion.php`).
- **Menú flexible**: marca qué platos va a ofrecer. Si saca un plato, su demanda se reparte entre los demás de la misma categoría. Un plato sin ventas anteriores recibe el promedio de su categoría.
- **¿Qué puedo ofrecer con lo que tengo?**: deja marcados solo los platos que alcanzan con el stock actual.
- **Ajuste de demanda**: de 30 % menos a 50 % más (feriado, lluvia, día de pago).

## 1c. Datos de prueba
- `bd/Base_de_datos.sql`: tiempos de los platos según lo informado por el restaurante (6 a 7 minutos; la Reineta Frita, 12).
- `bd/Historial_de_prueba.sql` (opcional): **datos ficticios** de 14 días (sin domingos) con 80 a 100 personas entre las 12:00 y las 15:00 y compra diaria de stock. Se importa después del script principal. Sirve para mostrar el Plan del día y el reporte de Tiempos. En la presentación hay que decir que son datos de prueba. Con el historial cargado, los pedidos nuevos parten cerca del número 630.

### Otras mejoras
- Diseño renovado: menú lateral en computador, login de dos columnas, tarjetas de plato con porciones, colores con contraste suficiente (accesibilidad AA), botones de 44 px, contorno visible al usar teclado, enlace "Saltar al contenido", avisos leídos por lector de pantalla y menos animación si el sistema lo pide.
- **Tiempos** (administrador): tiempo real vs. estimado con `vista_tiempos_preparacion`: % de pedidos a tiempo, promedios, barras por pedido y tabla por plato (Hoy, 7 días o Todo).
- **Panel**: pedidos de hoy, venta estimada, platos en riesgo, % a tiempo y las 8 tablas.
- **Cocina**: resumen "Para cocinar ahora" (suma los platos iguales de la cola), **Modo pantalla** oscuro para la TV y botón para pausar la recarga.
- Login con botones de usuarios de prueba (`MODO_DEMO` en `config/conexion.php`; en un local real va en `false`).
- Validaciones más firmes: si alguien manda datos raros en un formulario, la página no se cae (`post_texto`, `post_lista`).

## 2. Usuarios de prueba (uno por rol)

| Rol           | Correo                  | Contraseña     | Llega a                      |
|---------------|-------------------------|----------------|------------------------------|
| Administrador | admin@gestionate.cl     | Gestionate2026 | Panel (8 tablas, stock, platos, movimientos) |
| Cocina        | cocina@gestionate.cl    | Gestionate2026 | Cola de cocina FIFO con semáforo |
| Garzón        | garzon1@gestionate.cl   | Gestionate2026 | Menú del día y sus pedidos   |

Para crear más usuarios: entrar como administrador > **Usuarios** > formulario "Crear usuario".
La contraseña se guarda cifrada con `password_hash()`; en la tabla nunca queda la clave real.

## 3. Qué hace esta versión

- Inicio de sesión con los 3 roles y página de inicio distinta para cada uno.
- Control de rol en cada página: si un garzón escribe la dirección del panel de administrador, ve "403 sin permiso".
- **Garzón:** toma pedidos nuevos (en el local con número de mesa, o para llevar), con botones + y −, observaciones por plato y total en pesos. Ve el menú (agotados tachados) y sus pedidos de hoy; marca "entregado" cuando cocina lo deja "listo".
- **Cocina:** pedidos en orden de llegada (vista `vista_cola_cocina`), semáforo verde, amarillo o rojo, botones "Empezar a preparar" y "Marcar como listo" (procedimiento `sp_cambiar_estado_pedido`, que guarda las horas reales). Se actualiza sola cada 30 segundos.
- **Administrador:**
  - Panel con las 8 tablas, alertas de stock, platos y últimos movimientos.
  - Platos: crear, editar, desactivar o reactivar (un plato con ventas no se borra, queda "inactivo").
  - Categorías e ingredientes: crear, editar y eliminar (solo si no se están usando).
  - Recetas: qué ingredientes usa cada plato y cuántas porciones alcanzan con el stock actual.
  - Inventario: entradas de mercadería y mermas, con historial filtrable por ingrediente.
  - Usuarios: crear, activar y desactivar.

### Cómo se guarda un pedido (para explicarlo en el examen)

`garzon/nuevo_pedido.php` hace todo dentro de una transacción:

1. `beginTransaction()`: desde aquí, nada queda guardado hasta el final.
2. `INSERT` en `pedidos` y un `INSERT` en `detalle_pedidos` por cada plato.
3. `CALL sp_descontar_stock_pedido`: revisa la receta de cada plato, suma lo que se necesita, bloquea esos ingredientes para que otro garzón no venda lo mismo al mismo tiempo y descuenta el stock. Si un plato ya no alcanza, lo marca "agotado".
4. Si todo está bien: `commit()`. Si falta un ingrediente, el procedimiento lanza un error y PHP hace `rollBack()`: el pedido no se guarda y el garzón ve "Stock insuficiente de: ...".

## 4. Demo sugerida (3 minutos)

1. Mostrar phpMyAdmin con las 8 tablas de `gestionate_db`.
2. Garzón: "Nuevo pedido", mesa 7, tocar + en Pastel de Papas: se detiene en 4 y avisa "Solo quedan 4 porciones".
3. Enviar los 4: se guarda, y el Pastel queda "Agotado" para todos.
4. Cocina: ver el pedido en la cola, "Empezar a preparar" y "Marcar como listo".
5. Garzón: marcarlo como entregado.
5c. Plan del día: mostrar las porciones esperadas para mañana, la hora punta, la venta en riesgo y el botón "Copiar pedido".
6. Administrador > Inventario: registrar una entrada de Pino. El Pastel vuelve a estar disponible. Mostrar el historial de movimientos.
7. Seguridad: con la sesión de garzón escribir `localhost/gestionate/admin/inicio.php` y mostrar el 403.

## 5. Carpetas

```
gestionate/
├── index.php              Entrada: manda al login o al inicio según el rol
├── login.php              Inicio de sesión
├── logout.php             Cerrar sesión
├── config/conexion.php    Conexión PDO a gestionate_db (único lugar con los datos de conexión)
├── includes/
│   ├── sesion.php         Sesión, control de rol, token CSRF, escape de textos
│   ├── encabezado.php     Barra de arriba, menú de abajo y hoja "Más" (cambian según el rol)
│   ├── iconos.php         Íconos dibujados en SVG (funcionan sin internet)
│   └── pie.php            Pie de página y scripts
├── admin/                 inicio, plan, reportes, platos, categorias, ingredientes, recetas, inventario, usuarios
├── cocina/                Pantalla de cocina (inicio.php)
├── garzon/                inicio.php y nuevo_pedido.php
├── acciones/              cambiar_estado.php (avanza el estado de un pedido)
├── assets/                CSS, JavaScript y Bootstrap
└── bd/Base_de_datos.sql   Script de la base de datos
```

## 5b. Diseño estilo app (versión 0.3)

- **Paleta:** sacada de la presentación "Propuesta GestiÓnate" (Canva): azul #24497B, azul noche #003463, azul medio #406195, turquesa #29A2BA de la portada y los acentos verde #00BF63, amarillo #FFBD59, naranjo #FF914D y rojo #FF3131. Todos los colores están como variables al inicio de `assets/css/estilos.css`: si se cambia uno ahí, cambia en toda la app.
- **Fondo:** degradado azul arriba que se funde al blanco; tarjetas, botones y campos con bordes redondeados.
- **Navegación:** en celular, barra fija abajo como en las apps (el garzón tiene el botón central "Nuevo pedido") y un botón "Más" que abre una hoja con todas las opciones, el perfil y cerrar sesión. En computador, el mismo menú se ve arriba como botones redondos.
- **Interacción:** el pedido muestra total y cantidad en una barra flotante, el plato elegido se pinta de celeste y el total "salta" al cambiar; los pedidos del garzón muestran una barrita de avance (recibido, preparando, listo, entregado); la cocina muestra cuenta regresiva y las tarjetas atrasadas laten en rojo; el login tiene botón para ver la contraseña; los avisos verdes se esconden solos.
- **Lo que no cambió:** consultas, transacción del pedido, procedimientos de la BD, control de rol y CSRF siguen iguales.

## 6. Seguridad (para explicarla al docente)

- **Inyección SQL:** todas las consultas con datos del usuario usan consultas preparadas de PDO (`prepare` + `execute` con `?`).
- **Contraseñas:** `password_hash()` al crear y `password_verify()` al entrar.
- **XSS:** todo texto que se muestra pasa por `e()`, que usa `htmlspecialchars()`.
- **Permisos:** cada página parte con `requerir_rol([...])`, que además revisa en la BD que el usuario siga activo.
- **Formularios:** cada formulario lleva un token CSRF secreto; si no calza, se rechaza.
- **Sesión:** se cambia el id de sesión al entrar (`session_regenerate_id`) y la cookie es `httponly`.
- **Fuerza bruta:** después de 5 intentos fallidos hay que esperar 1 minuto.
- **Stock:** `stock_actual` solo cambia por los procedimientos de la BD (`sp_descontar_stock_pedido`, `sp_registrar_entrada`, `sp_registrar_merma`), así todo queda en `movimientos_inventario`.
- **Transacciones:** pedidos, entradas y mermas se guardan completos o no se guardan.

## 7. Próximos pasos

1. Cancelar un pedido devolviendo el stock.
2. Subir el código a GitHub.


## Estilo limpio 1.1 (01/12)

Rediseño al estilo de una app móvil: fondo claro, tarjetas blancas con borde fino, menos texto y una imagen al lado de cada plato e ingrediente.

- **Imágenes**: `includes/imagenes.php` elige la imagen según el nombre (ej: "Pollo a la Plancha" usa la ilustración de pollo). No hay columnas nuevas en la base de datos.
- **Ilustraciones**: están en `assets/img/comida/` (Fluent Emoji de Microsoft, licencia MIT). Funcionan sin internet.
- **Fotos propias**: guardar el archivo en `assets/img/fotos/` como `plato_<id>.jpg` o `ingrediente_<id>.jpg` (también .png o .webp). Si existe, reemplaza a la ilustración.
- La lógica PHP, las 8 tablas, los procedimientos y las vistas no cambiaron.

## Plano de mesas (v1.3)

Al tomar un pedido, el garzón ya no escribe el número de mesa: toca un cuadro del plano, como al elegir asiento en el cine.

- La cantidad de mesas se cambia en `config/conexion.php` (`CANTIDAD_MESAS`, hoy 12).
- Las mesas con un pedido de hoy sin entregar se pintan de amarillo ("Con pedido"). Se pueden volver a elegir para agregar otro pedido.
- No se creó ninguna tabla: la mesa se sigue guardando en `pedidos.numero_mesa`.

## Aviso al garzón: pedido listo (v1.4)

Cuando la cocina marca un pedido como listo, el garzón que lo tomó recibe un aviso en su pantalla, esté donde esté dentro de la app: suena un timbre corto, el celular vibra y aparece un cartel verde "Mesa 3 lista para retirar".

- Cada garzón recibe solo los avisos de sus propios pedidos.
- La pantalla pregunta al servidor cada 5 segundos (`garzon/avisos.php`, protegido por rol). No se creó ninguna tabla.
- El cartel se quita al cerrarlo o cuando el pedido se marca como entregado.
- El sonido se genera en el navegador (sin archivos ni internet). Los navegadores solo dejan sonar después de que la persona tocó la página al menos una vez; si el aviso llega antes, suena con el primer toque.
- La vibración funciona en celulares Android. El iPhone no permite vibrar desde una página web.
- El celular debe estar con la pantalla encendida y la app abierta para recibir el aviso.

## Diseño "Cristal Cálido" con modo claro y oscuro (v2.0)

- Botón sol / luna arriba a la derecha: cambia entre modo claro y oscuro sin recargar. La primera vez usa el modo del celular o computador; después recuerda la elección en ese navegador.
- Todos los colores están en dos bloques al inicio de `assets/css/estilos.css` (uno por modo). El resto del código solo usa variables, por eso cambiar un color es cambiar una línea.
- En celular la barra de abajo es de "vidrio" y flota. Administrador: Platos, Inventario, Cocina y "Más". Garzón y cocina conservan sus pestañas.
- Inventario: se toca un ingrediente y sube una hoja con Compra / Merma y botones − y + grandes. Usa los mismos procedimientos de antes (no cambió la base de datos).
- Las reglas de diseño están en `CLAUDE.md`.

## Versión 2.3 (1/12/2026)
Se retiraron la página Radar de porciones y la Carta viva por QR para dejar solo las funciones de uso diario. Las porciones disponibles de cada plato siguen a la vista en "Nuevo pedido". La base de datos no cambió.

## Versión 2.4 (1/12/2026): Resumen del día
Dentro de **Plan del día** hay dos pestañas: "Plan" (qué se espera vender y qué comprar) y "Resumen del día" (`admin/resumen.php`, qué pasó de verdad). El resumen muestra la venta, los pedidos, las porciones vendidas frente a las que esperaba el plan, el porcentaje de pedidos a tiempo y, para cada ingrediente, la cuenta del día: **había + compra − venta − merma = queda**. Con las flechas o tocando la fecha (se despliega un calendario propio de la app, con los días con ventas marcados) se revisan días anteriores; no deja elegir días futuros. No guarda nada nuevo ni cambia la base: lee `pedidos`, `detalle_pedidos` y `movimientos_inventario`.

## Versión 3.1: cocina en vivo
- La pantalla de cocina muestra los pedidos en tarjetas chicas, para verlos todos de una mirada. La franja de arriba de cada tarjeta es el semáforo: verde (a tiempo), naranja (por vencer, desde el 80 % del tiempo estimado) y rojo (atrasado).
- El reloj de cada pedido avanza a la vista. Con el interruptor "Desde el envío" se elige si corre desde que el garzón envía el pedido o desde que la cocina aprieta "Preparar". El ajuste se guarda en config/ajustes.json (la base sigue con 8 tablas).
- Cocina y "Mis pedidos" se actualizan solas cada 4 segundos, sin recargar la página.
