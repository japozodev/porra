<?php
// GET: sirve la foto de un cromo o una capa del cromo del campeón (viven fuera de la web), solo con sesión.
// POST: apunta su sobre como abierto.
require __DIR__ . '/inc/lib.php';
require __DIR__ . '/inc/penaltis.php';
require __DIR__ . '/inc/cromos.php';

$u = usuario() ?? prohibido();

function servir_foto(string $archivo, string $tipo): never
{
    header("Content-Type: $tipo");
    header('Content-Length: ' . filesize($archivo));
    header('Content-Disposition: inline');
    header('Cache-Control: private, max-age=31536000, immutable'); // ?v= cambia si se cambia la foto
    readfile($archivo);
    exit;
}

$capa = $_GET['campeon'] ?? null;
if (is_string($capa) && isset(CAPAS_CAMPEON[$capa]) && puede_ver_campeon($u['id'])) servir_foto(archivo_campeon($capa), CAPAS_CAMPEON[$capa][1]);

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

servir_foto(archivo_cromo($n), 'image/jpeg');
