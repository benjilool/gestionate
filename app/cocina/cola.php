<?php
// ---------------------------------------------------------------
// Responde SOLO las partes de la cocina que cambian (resumen y
// tarjetas). La pantalla de cocina la consulta cada pocos segundos
// y reemplaza esas partes, sin recargar la página entera.
// ---------------------------------------------------------------
require_once __DIR__ . '/../includes/sesion.php';
$usuario = requerir_rol(['cocina', 'administrador']);
require_once __DIR__ . '/../includes/iconos.php';
require __DIR__ . '/../includes/cola_cocina.php';

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
echo $html_resumen, $html_cola;
