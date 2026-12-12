<?php
// Sirve las fotos de perfil, que viven fuera de la web, solo a usuarios con sesión.
require __DIR__ . '/inc/lib.php';

if (!usuario()) prohibido();

$id = filter_input(INPUT_GET, 'u', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$archivo = $id ? ruta_datos('avatares') . "/$id.jpg" : '';
if (!$id || !is_file($archivo)) {
    http_response_code(404);
    exit;
}

header('Content-Type: image/jpeg');
header('Content-Length: ' . filesize($archivo));
header('Content-Disposition: inline; filename="avatar.jpg"');
header('Cache-Control: private, max-age=31536000, immutable'); // ?v= cambia con cada foto nueva
readfile($archivo);
