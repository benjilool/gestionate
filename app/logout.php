<?php
// Cierra la sesión y vuelve al login
require_once __DIR__ . '/includes/sesion.php';

cerrar_sesion();
redirigir(URL_BASE . '/login.php?msg=salio');
