# GestiÓnate · reglas para trabajar en esta app

App web PHP + MySQL (XAMPP) para restaurantes pequeños: pedidos, cocina e inventario.
Debe funcionar sin internet: nada de CDN, fuentes externas ni imágenes remotas.
No cambiar las 8 tablas ni la lógica PHP por motivos de diseño.

Skill de diseño instalada: `oil-ui` (`.claude/skills/oil-ui`, instalada con `npx skills add oil-oil/oil-ui -a claude-code`).

Las reglas de diseño que siguen son OBLIGATORIAS (definidas por Benja el 01/12/2026).

## Dirección Visual: Cristal Cálido Culinario (Light & Dark Mode)

### 1. Arquitectura de Temas (obligatorio con CSS Variables)
- Implementa soporte nativo para **Modo Claro** y **Modo Oscuro** usando un atributo `data-theme="light" | "dark"` en el elemento raíz (`<html>`), respetando por defecto `prefers-color-scheme` y guardando la elección del usuario en `localStorage`.
- **Selector estilo App Móvil:** Coloca un interruptor táctil compacto (icono sol/luna con transición suave) accesible en la cabecera superior, sin recargar la página y con transición fluida de colores (`200ms ease`).
- **Prohibido hardcodear colores:** Todos los fondos, vidrios, bordes y textos deben usar variables CSS semánticas (`--bg-canvas`, `--glass-surface`, `--glass-border`, `--text-primary`, `--text-muted`, `--accent`, `--status-ok`, `--status-warn`, `--status-danger`).

### 2. Paleta y Materiales por Modo
- **Modo Claro (Cristal Cálido):**
  - Canvas: `#F7F4EF` con 2 degradados radiales ambientales muy suaves (durazno `#FDE8D7` y salvia `#E3EFE8`).
  - Vidrio en controles flotantes (Bottom Tab Bar, filtros, Bottom Sheets): `rgba(255, 255, 255, 0.72)` + `backdrop-filter: blur(18px)` + borde `1px solid rgba(255, 255, 255, 0.85)`.
  - Tarjetas de datos (Inventario/Cocina): `rgba(255, 255, 255, 0.84)` para máxima legibilidad.
  - Texto principal: `#1C1917` | Secundario: `#6B655E`.
- **Modo Oscuro (Cristal Ahumado):**
  - Canvas: `#121110` con degradados ambientales muy tenues (ámbar profundo `#2A1F16` y oliva oscuro `#16221C`). Prohibido degradados morados/cian neón.
  - Vidrio en controles flotantes: `rgba(28, 26, 24, 0.72)` + `backdrop-filter: blur(18px)` + borde sutil `1px solid rgba(255, 255, 255, 0.12)`.
  - Tarjetas de datos: `rgba(34, 31, 29, 0.82)` con borde `rgba(255, 255, 255, 0.08)`.
  - Texto principal: `#F5F2ED` | Secundario: `#A39D95`.

### 3. Experiencia App Móvil Interactiva (3 pestañas fijas abajo)
- Layout tipo app (`100dvh`, `overscroll-behavior: none`), **Bottom Tab Bar** cristalina flotante con 3 secciones: **Platos**, **Inventario** y **Cocina**.
- Reemplaza modales web por **Bottom Sheets** cristalinos que emerjan desde abajo al tocar un plato o ingrediente.
- Objetivos táctiles mínimos de `44x44px` (botones `+ / -` rápidos en inventario y avance de estado en un toque en cocina), respuesta táctil (`active:scale-[0.97]`) y cero dependencia de `:hover`.

## Cómo está implementado (para no romperlo)

- **Dónde viven los colores:** solo en los dos bloques de tema al inicio de `assets/css/estilos.css` (`:root, [data-theme="light"]` y `[data-theme="dark"]`). El resto del CSS, el PHP y el JS usan `var(--...)`. Para un color nuevo, se agrega la variable en LOS DOS bloques.
- **Variables extra** (además de las obligatorias): `--card-surface`, `--card-border`, `--surface-solid`, `--surface-2`, `--surface-3`, `--border`, `--border-strong`, `--accent-hover`, `--accent-soft`, `--accent-text`, `--on-accent`, `--brand-o`, `--info`, los `--status-*-soft` y `--status-*-line`, `--overlay`, `--shadow-color`.
- **Acento (decisión propuesta, las reglas no lo fijan):** claro = azul de la marca `#003463`; oscuro = ámbar `#F2A65A`. La "Ó" naranja `#FF914D` se mantiene.
- **Tema:** `includes/tema.php` (script dentro de `<head>`, evita el parpadeo) y el botón sol/luna `boton_tema()`. El cambio lo hace `assets/js/app.js` (guarda `tema` en `localStorage`). También se pone `data-bs-theme` para Bootstrap.
- **Pestañas de abajo por rol** (el control de rol de cada página no cambia): administrador = Platos, Inventario, Cocina (+ "Más"); garzón = Mis pedidos, Nuevo pedido; cocina = Cola de cocina.
- **Bottom sheets:** clase `offcanvas offcanvas-bottom hoja` (menú "Más", movimiento de inventario). Los `.modal` de Bootstrap se muestran como hoja desde abajo en celular.
- **Código:** PDO con consultas preparadas, `htmlspecialchars` al imprimir (`e()`), control de rol en cada página, comentarios simples en español.

## Ajuste 2.1 (01/12, según la imagen de referencia de Benja)

La primera versión se veía casi igual a la anterior. Con la referencia (app de comida con vidrio esmerilado) se cambió lo siguiente, que manda sobre los valores de arriba donde difieran:

- **Idea central:** vidrio esmerilado sobre un amanecer pastel; lo único con color pleno son las fotos de los platos.
- **Fondo:** cuatro manchas difuminadas más notorias (`--ambient-1` durazno, `--ambient-2` salvia, `--ambient-3` rosa, `--ambient-4` mantequilla), fijas detrás de todo (`body::before`).
- **Tarjetas:** vidrio translúcido `--glass-card` (0.56 en claro) con desenfoque, borde blanco y brillo superior `--glass-shine`, en vez del 0.84 casi opaco.
- **Platos:** foto redonda que sobresale de la tarjeta, nombre y precio centrados, − / + en píldora.
- **Chips de categoría** con foto, **saludo grande** arriba, botones tipo píldora, pestaña activa en azul, menú lateral como panel de vidrio flotante en computador.

## Ajuste 2.2: menos texto (1/12/2026, aprobado por Benja e instalado en el notebook)
- Pedido de Benja: "la menor cantidad de texto posible, reemplazandolo por fotos o iconos si es necesario, o menus desplegables, no quiero abrumar la pantalla".
- Los platos se muestran como foto redonda con la cantidad encima (`fotos_platos()` en includes/imagenes.php), no como texto.
- Botones de acción solo con ícono (`.btn-ico`), siempre con `atributos_icono('texto')` que pone aria-label y title.
- Explicaciones y datos secundarios van dentro de `<details class="ayuda">` o en el title; nunca se borran para lectores de pantalla (visually-hidden).
- Barra de abajo oscura y flotante (variables --dock-*): solo íconos, la pestaña activa muestra su nombre.
- No se cambió ninguna tabla ni la lógica: solo consultas de lectura nuevas para saber qué platos tiene cada pedido.

## Ajuste 2.3: menos funciones (1/12/2026, decisión de Benja)
- Se retiraron la página "Radar de porciones" y la "Carta viva por QR" (con el QR de seguimiento y las sugerencias de "ofrece otro plato"). Motivo de Benja: "solo quiero las funciones estrictamente utiles para la practica en un entorno real"; el garzón ya ve las porciones de cada plato al tomar el pedido y en la realidad el comensal elige, el garzón no ofrece.
- Se mantiene el cálculo de porciones (includes/radar.php): lo usan Nuevo pedido, el panel y el Plan del día.
- No agregar funciones nuevas sin que Benja las pida: prefiere pocas, sólidas y bien explicadas.

## 2.4: Resumen del día (1/12/2026, pedido por Benja)
- `admin/resumen.php`, pestaña dentro del Plan del día (no es una opción aparte del menú; usa `$pagina_menu` para dejar marcado "Plan del día").
- Idea tomada del "Cierre del día" de la app del compañero, escrita de nuevo sobre nuestras 8 tablas. No hay columna "preparado" porque nuestra base no registra producción, solo compras, ventas y mermas.

## 3.1: Cocina en vivo
- Cocina: tarjetas chicas en grilla (`.rejilla-kds`), con la franja de arriba del color del semáforo (`.cabeza-kds`; tokens `--kds-verde/-ambar/-rojo/-espera` en los dos bloques de tema). Verde bajo el 80 % del tiempo estimado, naranja hasta el 100 %, rojo después. El reloj avanza cada segundo en la pantalla (app.js, `data-seg` y `data-est`).
- Interruptor "Desde el envío / Desde Preparar" (botón `#reloj-desde-envio` en Cocina): se guarda en `config/ajustes.json` con `includes/ajustes.php` y `acciones/guardar_ajuste.php`. No se agregó ninguna tabla.
- Pantallas en vivo: las partes con `data-vivo` (cocina: `includes/cola_cocina.php` + `cocina/cola.php`; garzón: `includes/mis_pedidos.php` + `garzon/pedidos.php`) se piden cada 4 s y solo se redibujan si cambió su `data-firma`. Los botones Preparar, Listo y Entregar se envían con fetch (cambiar_estado.php responde JSON si llega `X-Requested-With: fetch`). Tras cada actualización, `body[data-vivo-vueltas]` aumenta y se lanza el evento `vivo-actualizado`.
- Modo pantalla: solo esconde el menú y usa todo el ancho; ya no pinta las tarjetas con el color de acento.
