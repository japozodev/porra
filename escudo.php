<?php
// Sirve los escudos descargados de la API (viven fuera de la web), solo con sesión.
require __DIR__ . '/inc/lib.php';

if (!usuario()) prohibido();

$id = filter_input(INPUT_GET, 't', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$archivo = isset($_GET['liga']) ? archivo_logo_liga() : ($id ? archivo_escudo($id) : null);
if (!$archivo) {
    http_response_code(404);
    exit;
}

$svg = str_ends_with($archivo, '.svg');
header('Content-Type: ' . ($svg ? 'image/svg+xml' : 'image/png'));
// Aunque alguien abra el SVG directamente, no puede ejecutar nada
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; sandbox");
header('Content-Length: ' . filesize($archivo));
header('Cache-Control: private, max-age=604800');
readfile($archivo);
