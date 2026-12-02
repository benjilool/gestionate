<?php
// ---------------------------------------------------------------
// Responde SOLO las partes de "Mis pedidos" que cambian (números y
// fichas). La página las consulta cada pocos segundos y reemplaza
// lo que cambió, sin recargar entera.
// ---------------------------------------------------------------
require_once __DIR__ . '/../includes/sesion.php';
$usuario = requerir_rol(['garzon', 'administrador']);
require_once __DIR__ . '/../includes/iconos.php';
require __DIR__ . '/../includes/mis_pedidos.php';

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
echo $html_numeros, $html_pedidos;
