---
name: cierre-dia-y-pruebas
description: Implementa el módulo de cierre del día y mermas de GestiÓnate y genera la tabla de casos de prueba para el portafolio final. Usar cuando se trabaje en cierre_dia.php, registro de mermas o pruebas del sistema.
---

# Cierre del día y casos de prueba · GestiÓnate

1. **Reglas de arquitectura:** Respeta `CLAUDE.md` (PHP 8 puro, PDO preparado, `requerirRol(['administrador'])`, CSRF, patrón PRG y salida escapada con `e()`). El detalle de lo que debe mostrar el módulo está en la sección "Pendiente de código" de `CLAUDE.md`; si algo aquí no calza con eso, manda `CLAUDE.md`.
2. **Mermas y cierre:**
   - El descuento de stock por merma debe pasar por un procedimiento almacenado (`sp_registrar_merma`) usando `FOR UPDATE`, registrando en `movimientos_inventario` con `tipo = 'merma'` y llamando a `sp_actualizar_disponibilidad()`.
   - `cierre_dia.php` debe mostrar: vendido contra preparado por ingrediente (entradas del día, salidas por venta, mermas y stock que sobra), mermas del día, formulario para registrar nueva merma y promedio de tiempos reales vs. estimados usando `vista_tiempos_preparacion`.
3. **Verificación y tabla de evidencias:**
   - Revisa sintaxis con `C:\xampp\php\php.exe -l`.
   - Prueba las consultas en MySQL (`C:\xampp\mysql\bin\mysql.exe -u root gestionate_db`) y entrega una tabla en Markdown con: **ID Prueba | Módulo | Acción / Entrada | Resultado esperado | Resultado obtenido | Estado** lista para pegar en la Sección 7 del Portafolio Final.
