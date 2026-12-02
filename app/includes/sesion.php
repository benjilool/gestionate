<?php
// ---------------------------------------------------------------
// Funciones de sesión y seguridad que usan todas las páginas.
// ---------------------------------------------------------------
require_once __DIR__ . '/../config/conexion.php';
require_once __DIR__ . '/textos.php';
require_once __DIR__ . '/imagenes.php';

// Iniciar la sesión. La cookie no se puede leer desde JavaScript (httponly).
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
    session_start();
}

// Los 3 roles del sistema (los mismos del ENUM de la tabla usuarios)
const ROLES = [
    'administrador' => 'Administrador',
    'cocina'        => 'Cocina',
    'garzon'        => 'Garzón',
];

// Página de inicio que le corresponde a cada rol
function inicio_por_rol(string $rol): string
{
    $paginas = [
        'administrador' => '/admin/inicio.php',
        'cocina'        => '/cocina/inicio.php',
        'garzon'        => '/garzon/inicio.php',
    ];
    return URL_BASE . ($paginas[$rol] ?? '/login.php');
}

// Envía al navegador a otra página y corta la ejecución
function redirigir(string $url): void
{
    header('Location: ' . $url);
    exit;
}

// Se pone al inicio de cada página protegida.
// Revisa que haya alguien conectado y que su rol tenga permiso.
function requerir_rol(array $roles_permitidos): array
{
    global $pdo;

    if (empty($_SESSION['id_usuario'])) {
        redirigir(URL_BASE . '/login.php');
    }

    // Volvemos a leer el usuario desde la BD: si lo desactivaron o le
    // cambiaron el rol, el cambio se aplica de inmediato.
    $consulta = $pdo->prepare('SELECT id_usuario, nombre, correo, rol, activo FROM usuarios WHERE id_usuario = ?');
    $consulta->execute([$_SESSION['id_usuario']]);
    $usuario = $consulta->fetch();

    if (!$usuario || !$usuario['activo']) {
        cerrar_sesion();
        redirigir(URL_BASE . '/login.php?msg=inactivo');
    }

    if (!in_array($usuario['rol'], $roles_permitidos, true)) {
        // Está conectado, pero esta página no es para su rol
        http_response_code(403);
        $volver = e(inicio_por_rol($usuario['rol']));
        exit("<!doctype html><meta charset='utf-8'><title>Sin permiso</title>
              <div style='font-family:sans-serif;text-align:center;margin-top:15vh'>
              <h1>403</h1><p>No tienes permiso para ver esta página.</p>
              <a href='$volver'>Volver a mi inicio</a></div>");
    }

    return $usuario;
}

// Borra todos los datos de la sesión
function cerrar_sesion(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 3600, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

// Token CSRF: un código secreto que va escondido en cada formulario.
// Así ninguna otra página puede enviar formularios a nombre del usuario.
function token_csrf(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function campo_csrf(): string
{
    return '<input type="hidden" name="csrf" value="' . e(token_csrf()) . '">';
}

function validar_csrf(): void
{
    $enviado = $_POST['csrf'] ?? '';
    if (!is_string($enviado) || !hash_equals($_SESSION['csrf'] ?? '', $enviado)) {
        http_response_code(400);
        exit('Formulario vencido. Vuelve atrás y recarga la página.');
    }
}

// Mensajes que se muestran una sola vez (después de guardar algo)
function mensaje(string $tipo, string $texto): void
{
    $_SESSION['mensaje'] = ['tipo' => $tipo, 'texto' => $texto];
}

function mostrar_mensaje(): string
{
    if (empty($_SESSION['mensaje'])) {
        return '';
    }
    $m = $_SESSION['mensaje'];
    unset($_SESSION['mensaje']);
    // role="alert" hace que los lectores de pantalla lean el aviso apenas aparece
    $rol_aviso = $m['tipo'] === 'success' ? 'status' : 'alert';
    return '<div class="alert alert-' . e($m['tipo']) . ' alert-dismissible fade show" role="' . $rol_aviso . '">'
         . e($m['texto'])
         . '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button></div>';
}

// Los procedimientos de la BD avisan errores con SQLSTATE 45000.
// Esta función saca solo el texto para mostrarlo al usuario.
function mensaje_error_bd(PDOException $e): string
{
    if (($e->errorInfo[0] ?? '') === '45000' && !empty($e->errorInfo[2])) {
        return $e->errorInfo[2];
    }
    return 'Ocurrió un error al guardar. Intenta de nuevo.';
}

// Convierte un número escrito por el usuario ("1,5" o "1.5") a número.
// Si no es un número válido, devuelve null.
function leer_decimal($texto): ?float
{
    $texto = str_replace(',', '.', trim((string) $texto));
    return is_numeric($texto) ? round((float) $texto, 2) : null;
}


// Lee un texto enviado por un formulario, ya sin espacios al inicio y al final.
// Si alguien manda algo raro (por ejemplo una lista en vez de un texto),
// se trata como vacío y la validación normal lo rechaza. Así la página no se cae.
function post_texto(string $campo): string
{
    $valor = $_POST[$campo] ?? '';
    return is_string($valor) ? trim($valor) : '';
}

// Lo mismo, pero para listas (por ejemplo las cantidades del pedido)
function post_lista(string $campo): array
{
    $valor = $_POST[$campo] ?? [];
    return is_array($valor) ? $valor : [];
}
