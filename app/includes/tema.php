<?php
// ---------------------------------------------------------------
// Tema claro / oscuro. Este archivo se incluye dentro de <head>.
// Antes de dibujar la página decide el tema:
//   1) el que la persona eligió antes (guardado en el navegador), o
//   2) el que usa su celular o computador (claro u oscuro).
// Lo deja escrito en <html data-theme="light|dark"> y el CSS hace el resto.
// ---------------------------------------------------------------
?>
<script>
(function () {
    var tema = null;
    try { tema = localStorage.getItem('tema'); } catch (e) {}
    if (tema !== 'light' && tema !== 'dark') {
        tema = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
    }
    document.documentElement.setAttribute('data-theme', tema);
    document.documentElement.setAttribute('data-bs-theme', tema);   // para los componentes de Bootstrap
})();
</script>
<?php
// Botón sol / luna. $clase_extra = 'flotante' lo deja fijo arriba a la derecha (login y carta).
function boton_tema(string $clase_extra = ''): string
{
    return '<button type="button" class="btn-tema ' . $clase_extra . '" data-cambiar-tema aria-label="Cambiar entre modo claro y oscuro" title="Modo claro / oscuro">'
         . '<svg class="sol" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>'
         . '<svg class="luna" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/></svg>'
         . '</button>';
}
