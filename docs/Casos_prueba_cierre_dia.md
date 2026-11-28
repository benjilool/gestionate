# Casos de prueba · Módulo Cierre del día

- **Fecha de ejecución:** jueves 26/11/2026
- **Entorno:** Windows + XAMPP (Apache 2.4.58 y MySQL/MariaDB), base `gestionate_db` recién importada desde `database/Base_de_datos.sql`.
- **Datos de partida:** los de prueba del script: 3 pedidos (mesa 4, para llevar y mesa 2), 3 filetes de pescado y 2,85 kg de arroz.
- **Usuarios:** `admin@gestionate.cl`, `cocina@gestionate.cl` y `garzon1@gestionate.cl`.
- **Casos simulados:** CD-14 y CD-15 cambian datos directamente en MySQL, porque la app no tiene forma de producirlos en el momento: esperar 8 minutos reales y cancelar un pedido (la app todavía no tiene esa función). Está indicado en cada fila.

| ID Prueba | Módulo | Acción / Entrada | Resultado esperado | Resultado obtenido | Estado |
|---|---|---|---|---|---|
| CD-01 | Seguridad | Entrar a `cierre_dia.php` como garzón y como cocina | Página "No tienes permiso" (HTTP 403) | 403 para ambos roles; el administrador entra (200) | Aprobado |
| CD-02 | Seguridad | Entrar a `cierre_dia.php` sin iniciar sesión | Redirige al login | Redirección 302 a `login.php` | Aprobado |
| CD-03 | Resumen | Abrir el cierre con la base recién importada | 3 pedidos del día y total igual a la suma precio × cantidad calculada en SQL | 3 pedidos y $21.200 (SQL directo: 21200) | Aprobado |
| CD-04 | Vendido vs. preparado | Revisar la fila "Cazuela de vacuno (porción)" | Al inicio + preparado − vendido = sobra | 0 + 20 − 2 = 18 u., igual al stock real | Aprobado |
| CD-05 | Merma | Registrar 0,5 kg de arroz, motivo "Sobrante del día", detalle "fin del turno" | Mensaje de confirmación, el stock baja y la merma aparece en la tabla y en el balance | "Merma registrada: 0,5 kg de Arroz."; stock 2,85 → 2,35 kg; balance 0 + 3 − 0,15 − 0,5 = 2,35 kg | Aprobado |
| CD-06 | Merma | Recargar la página después de registrar la merma (patrón PRG) | No se registra dos veces | 1 sola merma en `movimientos_inventario` | Aprobado |
| CD-07 | Merma | Registrar 5 filetes de pescado cuando quedan 3 | Rechazo con mensaje y stock sin cambios | "La merma supera el stock de Pescado (filete) (quedan 3.00)"; stock sigue en 3; 0 movimientos nuevos | Aprobado |
| CD-08 | Merma | Registrar 3 filetes de pescado, motivo "Se quemó" | Stock en 0, "Pescado frito" queda agotado y deja de aparecer al tomar pedido | "Merma registrada: 3 u. de Pescado (filete). Quedó agotado: Pescado frito."; estado `agotado`; no aparece en "Tomar pedido" del garzón; resumen: 1 plato agotado | Aprobado |
| CD-09 | Merma + Inventario | Registrar una entrada de 4 filetes en Inventario | El plato vuelve a estar disponible y el balance sigue cuadrando | Estado `disponible`; fila pescado: 0 + 8 comprados − 1 vendido − 3 merma = 4 u. | Aprobado |
| CD-10 | Validación | Merma con cantidad 0, −1 y "abc" | Rechazo sin guardar nada | "La cantidad debe ser un número mayor que 0 (ej: 0,5)." en los 3 casos; sin movimientos nuevos | Aprobado |
| CD-11 | Validación | Merma con ingrediente vacío, ingrediente 999, datos enviados como arreglo y motivo "Regalo" | Rechazo sin guardar nada y sin caerse | "Elige un ingrediente." y "Elige el motivo de la merma."; sin movimientos nuevos | Aprobado |
| CD-12 | Seguridad | Enviar el formulario con un token CSRF inválido | Rechazo | "La sesión expiró. Intenta de nuevo."; sin movimientos nuevos | Aprobado |
| CD-13 | Seguridad | Escribir `<script>x</script>` en el detalle | El texto se muestra escapado, sin ejecutarse | Se muestra como `&lt;script&gt;x&lt;/script&gt;` | Aprobado |
| CD-14 | Tiempos | (Simulado) El pedido #1 ingresó hace 8 min (estimado 5 min). En cocina: Empezar y Listo al pase en los pedidos #1 y #2 | Promedio real contra estimado y cantidad de pedidos atrasados | Promedio real 4 min contra 5 min estimado; "1 de 2 se pasaron"; #1 Atrasado (8 min), #2 A tiempo (0 min) | Aprobado |
| CD-15 | Resumen | (Simulado) Cambiar el pedido #3 ($4.700) a `cancelado` | Los pedidos y el total del día no lo cuentan | Pedidos 3 → 2; total $21.200 → $16.500 | Aprobado |
| CD-16 | Base de datos | Llamar a `sp_registrar_merma` directo en MySQL con cantidad 0, cantidad −1 e ingrediente 999 | Error de negocio (SQLSTATE 45000) | "La cantidad debe ser mayor que cero" (2 casos) e "Ingrediente no existe" | Aprobado |
| CD-17 | Base de datos | Importar `Base_de_datos.sql` dos veces seguidas | Importa sin errores | Ambas importaciones terminan con código 0; 8 tablas y 5 procedimientos | Aprobado |
