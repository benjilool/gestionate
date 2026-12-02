<?php
// ---------------------------------------------------------------
// Funciones para mostrar textos y números. Las usan las páginas
// internas y también la carta pública (que no necesita sesión).
// ---------------------------------------------------------------

// Escapa un texto antes de mostrarlo en pantalla (evita ataques XSS)
function e($texto): string
{
    return htmlspecialchars((string) $texto, ENT_QUOTES, 'UTF-8');
}

// Formato chileno para precios: 5500 -> $5.500
function precio($valor): string
{
    return '$' . number_format((int) $valor, 0, ',', '.');
}

// Formato chileno para números con decimales: 1.5 -> "1,5" (sin ceros de más)
function numero($valor): string
{
    $texto = number_format((float) $valor, 2, ',', '.');
    return rtrim(rtrim($texto, '0'), ',');
}

// Unidad de medida en plural cuando corresponde: 31 "unidad" -> "unidades"
function unidad($unidad, $cantidad): string
{
    return ($unidad === 'unidad' && (float) $cantidad != 1) ? 'unidades' : (string) $unidad;
}
