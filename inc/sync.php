<?php
// Sincroniza calendario y resultados con football-data.org.
// Tarea programada de Plesk cada 10 minutos:   php /ruta/httpdocs/Porra/inc/sync.php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/futbol.php';

try {
    foreach (sincronizar() as $linea) echo "$linea\n";
} catch (Throwable $e) {
    guardar_ajuste('ultimo_error', date('d/m H:i') . ' · ' . $e->getMessage());
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
