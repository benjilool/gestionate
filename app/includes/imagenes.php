<?php
// ---------------------------------------------------------------
// IMÁGENES DE PLATOS E INGREDIENTES
//
// Cada plato o ingrediente se muestra con una imagen al lado del nombre.
// No se necesita ninguna columna nueva en la base de datos:
//   1) Si existe una foto propia en assets/img/fotos/ (plato_5.jpg,
//      ingrediente_3.png...), se usa esa.
//   2) Si no, se elige una ilustración según las palabras del nombre
//      (ej: "Pollo a la Plancha" -> ilustración de pollo).
//   3) Si ninguna palabra calza, se usa una ilustración genérica.
// Todas las imágenes están dentro de la app: funciona sin internet.
// ---------------------------------------------------------------

// Palabra que se busca en el nombre => archivo de la ilustración.
// El orden importa: se usa la PRIMERA que calza, por eso lo más específico va arriba.
const IMAGENES_POR_PALABRA = [
    'pastel de papa' => 'pastel',   'papas fritas' => 'papas_fritas', 'leche asada' => 'flan',
    'carne al jugo'  => 'guiso',    'huevo frito'  => 'huevo_frito',
    'reineta' => 'pescado', 'merluza' => 'pescado', 'salmon' => 'pescado', 'pescado' => 'pescado', 'congrio' => 'pescado',
    'camaron' => 'camaron', 'marisco' => 'paila',   'paila' => 'paila',
    'pollo'   => 'pollo',   'pavo'    => 'pollo',
    'empanada' => 'empanada', 'hamburguesa' => 'hamburguesa', 'completo' => 'completo', 'sandwich' => 'sandwich', 'pizza' => 'pizza',
    'cazuela' => 'cazuela', 'estofado' => 'guiso', 'guiso' => 'guiso', 'charquican' => 'guiso', 'sopa' => 'sopa', 'consome' => 'sopa',
    'tallarin' => 'fideos', 'fideo' => 'fideos', 'pasta' => 'fideos',
    'poroto' => 'porotos', 'lenteja' => 'porotos', 'garbanzo' => 'porotos',
    'ensalada' => 'ensalada', 'lechuga' => 'lechuga',
    'flan' => 'flan', 'torta' => 'torta', 'kuchen' => 'torta', 'queque' => 'torta', 'helado' => 'helado',
    'bebida' => 'bebida', 'gaseosa' => 'bebida', 'jugo' => 'jugo', 'nectar' => 'jugo', 'agua' => 'agua',
    'cafe' => 'cafe', 'te ' => 'cafe', 'cerveza' => 'cerveza', 'vino' => 'vino',
    'pino' => 'asado', 'costilla' => 'asado', 'asado' => 'asado', 'chuleta' => 'asado',
    'carne' => 'carne', 'posta' => 'carne', 'vacuno' => 'carne', 'lomo' => 'carne', 'bistec' => 'carne', 'cerdo' => 'carne',
    'pastel' => 'pastel', 'papa' => 'papa', 'pure' => 'pure',
    'arroz' => 'arroz', 'cebolla' => 'cebolla', 'tomate' => 'tomate', 'zanahoria' => 'zanahoria',
    'choclo' => 'choclo', 'ajo' => 'ajo', 'aji' => 'aji', 'limon' => 'limon', 'palta' => 'palta', 'manzana' => 'manzana',
    'aceituna' => 'aceituna', 'aceite' => 'aceituna',
    'huevo' => 'huevo', 'leche' => 'leche', 'queso' => 'queso', 'mantequilla' => 'mantequilla',
    'pan' => 'pan', 'sal' => 'sal', 'conserva' => 'conserva', 'salsa' => 'conserva',
];

// Devuelve la dirección de la imagen de un plato o ingrediente.
//   $tipo: 'plato' o 'ingrediente'
function imagen_de(string $tipo, int $id, string $nombre): string
{
    // 1) Foto propia guardada en la carpeta de fotos
    foreach (['jpg', 'png', 'webp'] as $extension) {
        $archivo = "/assets/img/fotos/{$tipo}_{$id}.{$extension}";
        if (is_file(__DIR__ . '/..' . $archivo)) {
            return URL_BASE . $archivo;
        }
    }

    // 2) Ilustración según el nombre (en minúsculas y sin tildes para comparar)
    $texto = ' ' . strtr(mb_strtolower($nombre), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']) . ' ';
    foreach (IMAGENES_POR_PALABRA as $palabra => $ilustracion) {
        if (str_contains($texto, $palabra)) {
            return URL_BASE . "/assets/img/comida/$ilustracion.webp";
        }
    }

    // 3) Ilustración genérica
    return URL_BASE . '/assets/img/comida/' . ($tipo === 'plato' ? 'plato' : 'caja') . '.webp';
}

// Cuadrito con la imagen, listo para imprimir al lado del nombre.
//   $clase: '' (48 px), 'grande' (72 px) o 'chica' (36 px)
// El texto alternativo va vacío porque el nombre siempre está escrito al lado.
function miniatura(string $tipo, $id, string $nombre, string $clase = ''): string
{
    $foto = str_contains($ruta = imagen_de($tipo, (int) $id, $nombre), '/fotos/');
    return '<span class="mini ' . e($clase) . ($foto ? ' foto' : '') . '"><img src="' . e($ruta) . '" alt="" loading="lazy" width="72" height="72"></span>';
}

// Guarda la foto que el administrador sube para un plato o ingrediente.
// Devuelve null si todo salió bien, o un texto con el error.
// Reglas de seguridad: solo JPG, PNG o WEBP reales (se revisa el contenido,
// no el nombre), máximo 4 MB, y el archivo se guarda con un nombre fijo
// (plato_5.jpg) para que nadie pueda subir un archivo con otro nombre.
function guardar_foto(string $tipo, int $id, ?array $archivo): ?string
{
    if ($id <= 0 || !$archivo || ($archivo['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return 'Elige una foto.';
    }
    if ($archivo['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($archivo['tmp_name'])) {
        return 'No se pudo subir la foto. Prueba con una más liviana.';
    }
    if ($archivo['size'] > 4 * 1024 * 1024) {
        return 'La foto pesa más de 4 MB.';
    }
    // Se mira el contenido real del archivo para saber si es una imagen
    $datos = @getimagesize($archivo['tmp_name']);
    $extensiones = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
    if (!$datos || !isset($extensiones[$datos[2]])) {
        return 'La foto debe ser JPG, PNG o WEBP.';
    }
    $carpeta = __DIR__ . '/../assets/img/fotos';
    borrar_foto($tipo, $id);   // se quita la anterior (puede tener otra extensión)
    if (!move_uploaded_file($archivo['tmp_name'], "$carpeta/{$tipo}_{$id}." . $extensiones[$datos[2]])) {
        return 'No se pudo guardar la foto en la carpeta assets/img/fotos.';
    }
    return null;
}

// Quita la foto propia de un plato o ingrediente (vuelve a la imagen genérica)
function borrar_foto(string $tipo, int $id): void
{
    foreach (['jpg', 'png', 'webp'] as $extension) {
        $archivo = __DIR__ . "/../assets/img/fotos/{$tipo}_{$id}.{$extension}";
        if (is_file($archivo)) {
            unlink($archivo);
        }
    }
}

// Fila de fotos redondas de platos con la cantidad encima (reemplaza al texto
// "2x Carne al Jugo, 1x Leche Asada"). El nombre queda al tocar o pasar el mouse
// y lo leen los lectores de pantalla.
// $platos: lista de ['id_plato' => .., 'nombre' => .., 'cantidad' => ..]
function fotos_platos(array $platos, string $clase = ''): string
{
    $html = '<ul class="fotos-platos ' . $clase . '">';
    foreach ($platos as $pl) {
        $texto = (int) $pl['cantidad'] . ' ' . $pl['nombre'];
        $html .= '<li title="' . e($texto) . '">' . miniatura('plato', (int) $pl['id_plato'], $pl['nombre'])
               . '<b aria-hidden="true">' . (int) $pl['cantidad'] . '</b>'
               . '<span class="visually-hidden">' . e($texto) . '</span></li>';
    }
    return $html . '</ul>';
}

// Botón redondo que muestra solo un ícono. El texto va en aria-label y title,
// así se entiende al tocarlo y lo leen los lectores de pantalla.
function atributos_icono(string $texto): string
{
    return 'aria-label="' . e($texto) . '" title="' . e($texto) . '"';
}
