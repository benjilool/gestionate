# GestiÓnate · contexto para Claude Code

Sistema web para restaurantes pequeños de menú del día: pantalla de cocina (KDS) con pedidos en orden de llegada (FIFO), descuento automático de stock según la receta y semáforo de tiempos de preparación.

Proyecto de Especialidad TPE401 · Técnico en Programación y Análisis de Sistemas · AIEP La Serena.

- **Benjamín Mayea** (usuario de GitHub `benjilool`): base de datos y backend PHP.
- **Benjamín Ibacache**: interfaz, landing page y pruebas.
- Repositorio: https://github.com/benjilool/gestionate

## Fechas

- **30/11/2026 (lunes)**: presentación de avance (se movió desde el 25/11) y cierre del informe y los anexos, a mediana escala: con lo que se pide para ese día.
- **2/12/2026 (miércoles)**: examen final ante jurado, la última instancia. Son 7 láminas del formato "Resumen Ejecutivo" y una demo en vivo de 3 minutos de la función central, de principio a fin. Para ese día todo integrado: rediseño, capturas nuevas, video publicitario y landing.

## Rediseño en curso (rama `rediseno`, desde el 28/11/2026)

- La app adopta la **paleta azul de la landing** de Ibacache (`--azul #24497B`, `--azul-noche #003463`, `--azul-medio #406195`, `--turquesa #29A2BA`, `--amarillo #FFBD59`, `--naranjo #FF914D`, fondo `#F4FAFC`), con tarjetas redondeadas y sombras suaves. La base de datos y las funciones NO cambian: es solo CSS y HTML.
- El rojo, el amarillo y el verde quedan reservados para el semáforo y las alertas; por eso la marca deja de ser roja.
- El logo (la "Ó" como reloj de cocina) se mantiene igual de forma; solo cambian sus colores.
- La cocina sigue oscura, con alto contraste y botones grandes (se lee a distancia).
- Lema: pendiente de acordar con Ibacache. Mayea prefiere "Pedidos y stock de tu cocina, en orden."; la landing usa "Tu stock, claro y al día."
- `main` queda lista para la presentación del lunes; `rediseno` se une a `main` antes del examen. Después del rediseño hay que volver a sacar las capturas (informe y landing): las actuales de la landing muestran otra interfaz y el menú ficticio antiguo.

## Cómo levantar el proyecto (Windows + XAMPP, PowerShell)

Apache de XAMPP ya funciona en este computador (antes fallaba con el error 0xc0e90002 en `libaprutil-1.dll`). Se usan Apache y MySQL de XAMPP:

```powershell
# 1. Encender Apache y MySQL desde el panel de XAMPP.
# 2. Importar o reiniciar la base de datos (borra y recrea gestionate_db):
cmd /c "C:\xampp\mysql\bin\mysql.exe -u root --default-character-set=utf8mb4 < C:\xampp\htdocs\gestionate\database\Base_de_datos.sql"
# 3. Abrir http://localhost/gestionate/app/
```

- Alternativa si Apache vuelve a fallar: dejar abierta una terminal con `C:\xampp\php\php.exe -S localhost:8000 -t C:\xampp\htdocs\gestionate\app` y abrir http://localhost:8000. La app usa solo rutas relativas, así que funciona igual en los dos.
- En PowerShell `<` no funciona: hay que usar `cmd /c "..."`.
- Usuarios de prueba: `admin@gestionate.cl`, `cocina@gestionate.cl` y `garzon1@gestionate.cl`, todos con la contraseña `Gestionate2026`.
- `app/config.php` NO se sube a Git (está en `.gitignore`). Se crea copiando `app/config.example.php`. En XAMPP el usuario es `root` y no tiene contraseña.
- Para probar consultas: `C:\xampp\mysql\bin\mysql.exe -u root gestionate_db -e "SELECT ..."`.

## Estructura

```
database/Base_de_datos.sql   8 tablas, procedimientos, vistas y datos de prueba (menú real)
app/
  config.example.php         plantilla de conexión
  includes/conexion.php      obtenerConexion(): PDO único, ERRMODE_EXCEPTION, sin emulación de prepares
  includes/auth.php          sesión, requerirRol([...]), tokenCsrf(), validarCsrf(), e() para escapar HTML
  includes/header.php        barra superior (menú según rol). Variables: $tituloPagina, $claseBody, $refrescarCada
  includes/footer.php
  includes/formato.php       formatoCantidad() ("2,5"), formatoPesos() ("$4.700"), unidadCorta() y leerDecimal() (acepta coma)
  includes/menu_catalogo.php pestañas Platos / Categorías / Ingredientes. Variable: $seccionCatalogo
  includes/sin_permiso.php   página 403 con el diseño de la app (la muestra requerirRol); tema oscuro para cocina
  login.php / logout.php     login con password_verify, bloqueo de 60 s tras 5 intentos, logout por POST + CSRF
  index.php                  redirige según rol
  panel.php                  administrador y garzón: resumen del turno, agotados, alertas de stock y accesos a los módulos
  pedido_nuevo.php           garzón y administrador: mesa o para llevar, platos con cantidad y observación (oculta agotados);
                             confirma con transacción + sp_descontar_stock_pedido y muestra "Stock insuficiente de: X" si falla
  mis_pedidos.php            garzón (solo los suyos) y administrador (todos): pedidos de hoy, los listos primero; el botón
                             Entregado cierra el ciclo (listo → entregado con sp_cambiar_estado_pedido). Se recarga cada 20 s
  inventario.php             administrador: stock con alertas, entradas con sp_registrar_entrada e historial de movimientos_inventario
                             (filtrable con ?ver=id). El motivo se guarda como "Preparación del día" o "Compra", y si hay
                             detalle, "Compra · <detalle>": para filtrar usar LIKE 'Compra%'
  platos.php                 administrador: platos con su receta (cantidad por porción de cada ingrediente); "eliminar" un plato
                             con ventas = inactivo, sin ventas = se borra; los inactivos se pueden reactivar
  categorias.php             administrador: crear, renombrar y eliminar categorías (solo si no tienen platos)
  ingredientes.php           administrador: nombre, unidad y stock mínimo. El stock no se edita aquí (solo entradas y ventas);
                             la unidad se bloquea si está en recetas o tiene movimientos; solo se elimina si no tiene uso
  cocina.php                 administrador y cocina: KDS desde vista_cola_cocina, botones Empezar / Listo al pase
  cierre_dia.php             administrador: resumen del día (sin cancelados), tiempos reales vs. estimados, balance por ingrediente
                             (al inicio + preparado + comprado − vendido − merma = sobra) y registro de mermas con sp_registrar_merma
  css/estilos.css            claro en el panel, oscuro (.modo-cocina) en la cocina. header.php lo enlaza con ?v=fecha del
                             archivo para que el navegador no use una copia vieja
  img/                       la "Ó" como reloj de cocina: icono-claro.svg (fondos claros: login, favicon) e icono-oscuro.svg
                             (barra y cocina), redibujados con la geometría exacta del logo original; favicon.png (64 px) e
                             icono.png (192 px) son respaldos en PNG para navegadores y celulares
landing/                     landing page (a cargo de Ibacache)
docs/                        Modelo_ER (png, pdf, mmd) y Casos_prueba_cierre_dia.md (tabla para la Sección 7 del portafolio)
.claude/skills/              skill del proyecto: cierre-dia-y-pruebas. Las de auditoría (auditoria-portafolio-tpe401) y guion
                             del examen (guion-examen-tpe401) están en la cuenta de claude.ai: no duplicarlas aquí
.htaccess                    con Apache, bloquea database/, .git/, .claude/, los .md/.sql y el listado de carpetas
```

Ojo: `detalle_pedidos` no guarda el precio de la venta. El total del día se calcula con el precio actual del plato; si se cambia un precio, cambian también los totales de días anteriores.

## Base de datos (MySQL/MariaDB, `gestionate_db`)

Tablas: `usuarios`, `categorias_platos`, `platos` (`tiempo_preparacion_minutos`, `estado` disponible/agotado/inactivo), `ingredientes` (`stock_actual`, `stock_minimo_alerta`), `plato_ingredientes` (la receta), `pedidos` (`fecha_hora_ingreso` = orden FIFO, `fecha_inicio_preparacion`, `fecha_listo`), `detalle_pedidos` y `movimientos_inventario` (entrada / salida_venta / merma / ajuste).

Procedimientos. **La lógica de stock vive aquí: no hay que duplicarla en PHP.**
- `sp_descontar_stock_pedido(id_pedido, id_usuario)`: valida y descuenta según la receta. Lanza SIGNAL 45000 ("Stock insuficiente de: X") si falta algo. **No abre transacción propia.** En PHP el orden es `beginTransaction()` → INSERT pedido → INSERT detalles → CALL → `commit()`, y si hay error, `rollBack()`.
- `sp_registrar_entrada(id_ingrediente, cantidad, id_usuario, motivo)`: suma stock, registra el movimiento y reactiva los platos.
- `sp_registrar_merma(id_ingrediente, cantidad, id_usuario, motivo)`: valida cantidad > 0 y que no supere el stock (`SELECT … FOR UPDATE`), resta, registra `tipo = 'merma'` y actualiza la disponibilidad. **No abre transacción propia** (igual que el descuento por venta): PHP hace `beginTransaction()` → CALL → `commit()`.
- `sp_cambiar_estado_pedido(id_pedido, estado)`: solo pendiente → en_preparacion → listo → entregado, y guarda las horas.
- `sp_actualizar_disponibilidad()`: marca los platos agotados o disponibles según el stock.

Vistas: `vista_cola_cocina` (FIFO + semáforo), `vista_alertas_stock` y `vista_tiempos_preparacion` (tiempo real contra estimado).

Errores de negocio: capturar `PDOException` con código `'45000'` y mostrar `errorInfo[2]` al usuario. Los demás errores se registran con `error_log`, sin mostrar detalles.

Si cambias el esquema: actualiza `Base_de_datos.sql`, verifica que importe limpio dos veces seguidas y actualiza `docs/Modelo_ER.mmd`. Deben ser 8 tablas como mínimo, con FK.

## Datos reales del restaurante piloto (entrevista a la dueña, 23/11/2026)

- Restaurante de menú del día (resto bar) del centro de La Serena. Atiende de 80 a 100 clientes al día. La hora punta va de 12:00 a 15:00, con 30 a 50 personas. Los clientes son trabajadores con unos 30 minutos para almorzar.
- El almuerzo cuesta **$4.700**. Fondos: cazuela de vacuno, pollo arvejado y pescado frito. Agregados incluidos: arroz, fideos y puré. Bebestibles: bebida en lata, vino tinto en botella y cerveza en botella (los precios de estos son referenciales).
- Tiempos: cazuela y pollo, unos 5 minutos. El pescado y las frituras son lo más lento; los 12 minutos que tiene el pescado en la base son **provisionales, por cronometrar**.
- Cada mañana preparan porciones fijas (por ejemplo, 3 kg de arroz o 15 pollos). La carne, el pollo y el pescado se compran a diario; las bebidas y el alcohol, dos veces por semana. La dueña controla el stock a mano y quiere "algo fácil, como Excel" para controlar bebidas y almuerzo.
- La garzona prefiere la comanda en papel. El pedido puede ingresarse desde la caja; la pantalla es para la cocina, con botones grandes y una capacitación. Aun así, la propuesta es tomar el pedido desde el celular, porque queda registrado de inmediato en caja y en cocina.
- No reportan comandas perdidas ni reclamos. **No hay que atribuirle ese problema al piloto.** En la landing y el informe se pueden mencionar el desorden en hora punta o los clientes que cambian de plato como problemas frecuentes de los locales pequeños en general, no como algo que dijo la dueña.

## Modelo de negocio (planes)

- Piloto gratis con el restaurante con el que se trabajó desde el comienzo; luego, suscripción mensual por local.
- Planes de la landing (precios referenciales, + IVA): Cocina $14.990, Cocina + Stock $24.990 y Completo $34.990.
- Los límites por plan (por ejemplo "hasta 4 usuarios"), el respaldo diario y el soporte prioritario son parte del modelo de negocio futuro: **no están implementados** en el sistema. Si el jurado pregunta, se explican así.

## Reglas de código

- PHP 8 sin frameworks, PDO con consultas preparadas siempre (nunca concatenar input en SQL).
- Toda página empieza con `require_once __DIR__ . '/includes/auth.php';` y `requerirRol([...])`.
- Todo formulario POST lleva `csrf` y se valida con `validarCsrf()`. Usar el patrón PRG (redirect después del POST).
- Toda salida de datos va escapada con `e()`.
- Validar entradas con `filter_input` / `filter_var`; con datos vacíos o erróneos la app no debe caerse.
- Diseño responsive, botones grandes en las vistas de cocina y caja, textos en español de Chile.
- Comentarios en español, breves, que expliquen el porqué. El código tiene que poder defenderse en el examen: nada mágico ni innecesario.

## Cierre del día (hecho el 26/11/2026)

Implementado en `cierre_dia.php` según esta especificación; casos de prueba en `docs/Casos_prueba_cierre_dia.md` (17 aprobados). No quedan funciones pendientes de código. Mejoras posibles, solo si sobra tiempo: guardar `precio_unitario` en `detalle_pedidos` y un botón para cancelar pedidos.

**Cierre del día** (`cierre_dia.php`, solo administrador; tarjeta en `panel.php` y enlace en `header.php`):

1. **Vendido contra preparado (hoy):** por ingrediente, la suma de entradas del día (revisar en `inventario.php` qué valor guarda `motivo` para "Preparación del día" y "Compra"), las salidas por venta (`tipo = 'salida_venta'`), las mermas (`tipo = 'merma'`) y el stock actual que sobra.
2. **Registrar merma:** formulario (ingrediente, cantidad, motivo: "Sobrante del día", "Se quemó", "Vencido"…). Debe pasar por un procedimiento nuevo, `sp_registrar_merma(id_ingrediente, cantidad, id_usuario, motivo)`, con el mismo estilo de `sp_registrar_entrada`: valida cantidad > 0 y que no supere el stock (con `SELECT … FOR UPDATE`), resta el stock, inserta en `movimientos_inventario` con `tipo = 'merma'` y `stock_resultante`, y llama a `sp_actualizar_disponibilidad()`. Agregarlo a `database/Base_de_datos.sql`.
3. **Tiempos del día:** promedio de minutos reales contra estimados de los pedidos listos hoy (`vista_tiempos_preparacion` unida a `pedidos` para filtrar por `DATE(fecha_listo) = CURDATE()`), y cuántos se pasaron del tiempo.
4. **Resumen arriba:** pedidos del día, total vendido en $ (precio × cantidad de `detalle_pedidos`), platos agotados y merma registrada. Los pedidos del día y el total vendido deben excluir los pedidos anulados (`WHERE p.estado <> 'cancelado'`), para no sumar ventas que no ocurrieron.

Al terminar: casos de prueba del módulo (merma válida, merma mayor al stock rechazada, merma que deja un plato agotado) con su resultado real, en una tabla Markdown: ID | Módulo | Acción | Resultado esperado | Resultado obtenido | Estado.

## Verificación (Claude Code ejecuta estos comandos directamente)

El sistema es Windows y la terminal es **PowerShell**. Usa siempre rutas completas. **Nunca uses `<` en PowerShell**: para redirigir, envuélvelo en `cmd /c "..."`. Después de cada cambio, verifica por tu cuenta, sin pedirle al usuario que copie comandos:

```powershell
# Sintaxis de cada archivo PHP que editaste
C:\xampp\php\php.exe -l C:\xampp\htdocs\gestionate\app\cierre_dia.php

# Reimportar la base (borra y recrea gestionate_db) después de cambiar el .sql; debe pasar dos veces seguidas sin error
cmd /c "C:\xampp\mysql\bin\mysql.exe -u root --default-character-set=utf8mb4 < C:\xampp\htdocs\gestionate\database\Base_de_datos.sql"

# Probar consultas y procedimientos
C:\xampp\mysql\bin\mysql.exe -u root gestionate_db -e "CALL sp_registrar_merma(3, 1, 1, 'Prueba'); SELECT nombre, stock_actual FROM ingredientes;"

# Probar en el navegador: http://localhost/gestionate/app/ (Apache encendido en XAMPP).
# Si Apache no responde, levantar el servidor de PHP en segundo plano y usar http://localhost:8000:
C:\xampp\php\php.exe -S localhost:8000 -t C:\xampp\htdocs\gestionate\app
```

- Apache y MySQL se encienden desde el panel de XAMPP. Si una conexión falla, avísale al usuario que los encienda; no intentes arrancar ni reconfigurar los servicios de XAMPP por tu cuenta.
- Reimportar la base borra los pedidos y movimientos de prueba: avisa antes de hacerlo si el usuario está por grabar o presentar.

## Git

- Antes de trabajar: `git pull`. Commits chicos con mensajes en español ("Agrega toma de pedidos con descuento de stock").
- No subir `app/config.php` ni respaldos.
- Ibacache trabaja en la misma rama: revisar conflictos antes de hacer push.

## Documentos y presentación

- No inventar datos, cifras, citas, normativas ni funciones que no existan. Si falta un dato, dejarlo como `[pendiente]`.
- Redacción simple y directa, sin palabras infladas ("crucial", "trascendental"). Hay que mantener la coherencia con el informe: público objetivo, modelo (piloto gratis y luego suscripción mensual por local), funciones y tecnologías.
- Normativa: Ley 19.628 y Ley 21.719 (datos personales); Reglamento Sanitario de los Alimentos (DS 977/96); Código Sanitario (DFL 725/1967).
