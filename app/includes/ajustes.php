<?php
// ---------------------------------------------------------------
// AJUSTES DEL LOCAL que se cambian desde la app con un botón.
// Se guardan en un archivo chico (config/ajustes.json), así no hace
// falta agregar otra tabla a la base de datos (siguen siendo 8).
// Si el archivo no existe todavía, se usan los valores de más abajo.
// ---------------------------------------------------------------

// Valores con que parte la app
const AJUSTES_INICIALES = [
    // true  = el reloj de cocina corre desde que el garzón envía el pedido
    // false = el reloj corre desde que la cocina aprieta "Preparar"
    'reloj_desde_envio' => true,
];

function archivo_ajustes(): string
{
    return __DIR__ . '/../config/ajustes.json';
}

// Lee un ajuste (por ejemplo: ajuste('reloj_desde_envio'))
function ajuste(string $nombre)
{
    $guardados = [];
    if (is_file(archivo_ajustes())) {
        $leido = json_decode((string) file_get_contents(archivo_ajustes()), true);
        if (is_array($leido)) {
            $guardados = $leido;
        }
    }
    return $guardados[$nombre] ?? AJUSTES_INICIALES[$nombre] ?? null;
}

// Guarda un ajuste. Solo acepta los nombres de la lista de arriba.
function guardar_ajuste(string $nombre, $valor): bool
{
    if (!array_key_exists($nombre, AJUSTES_INICIALES)) {
        return false;
    }
    $todos = [];
    foreach (AJUSTES_INICIALES as $clave => $inicial) {
        $todos[$clave] = ajuste($clave);
    }
    $todos[$nombre] = $valor;
    return file_put_contents(archivo_ajustes(), json_encode($todos, JSON_PRETTY_PRINT), LOCK_EX) !== false;
}
