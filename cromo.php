<?php
// GET: sirve la foto de un cromo (viven fuera de la web), solo con sesión. POST: apunta su sobre como abierto.
require __DIR__ . '/inc/lib.php';
require __DIR__ . '/inc/cromos.php';

$u = usuario() ?? prohibido();

$n = filter_input(es_post() ? INPUT_POST : INPUT_GET, 'n', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$n || !is_file(archivo_cromo($n))) {
    http_response_code(404);
    exit;
}

if (es_post()) {
    comprobar_csrf();
    abrir_cromo($u['id'], $n);
    exit('ok');
}

header('Content-Type: image/jpeg');
header('Content-Length: ' . filesize(archivo_cromo($n)));
header('Content-Disposition: inline; filename="cromo.jpg"');
header('Cache-Control: private, max-age=31536000, immutable'); // ?v= cambia si se cambia la foto
readfile(archivo_cromo($n));
