<?php
// Página de entrada: si ya inició sesión va a su inicio; si no, al login.
require_once __DIR__ . '/includes/sesion.php';

if (!empty($_SESSION['rol'])) {
    redirigir(inicio_por_rol($_SESSION['rol']));
}
redirigir(URL_BASE . '/login.php');
