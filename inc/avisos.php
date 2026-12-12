<?php
// Avisos por correo: partidos que empiezan en <= aviso_minutos y en los que alguien
// con email no ha puesto pronóstico. Se lanza desde una tarea programada (cron) de Plesk
// cada minuto:   php /var/www/vhosts/japozo.dev/httpdocs/Porra/inc/avisos.php
// Prueba sin enviar nada:   php inc/avisos.php --simular
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/lib.php';

$simular = in_array('--simular', $argv, true);
$hasta = date('Y-m-d H:i', time() + cfg('aviso_minutos') * 60);

// Partidos inminentes sin pronóstico de cada usuario con email, no avisados aún
$filas = q("SELECT u.id AS uid, u.nombre, u.email, p.id AS pid, p.local, p.visitante, p.inicio, p.jornada_id, j.titulo
            FROM usuarios u
            JOIN partidos p ON p.inicio > ? AND p.inicio <= ?
            JOIN jornadas j ON j.id = p.jornada_id
            LEFT JOIN pronosticos pr ON pr.usuario_id = u.id AND pr.partido_id = p.id
            LEFT JOIN avisos a ON a.usuario_id = u.id AND a.partido_id = p.id
            WHERE u.email IS NOT NULL AND u.email != '' AND pr.usuario_id IS NULL AND a.usuario_id IS NULL
            ORDER BY u.id, p.inicio", [ahora(), $hasta])->fetchAll();

// Un solo correo por persona aunque le falten varios partidos
$porUsuario = [];
foreach ($filas as $f) $porUsuario[$f['uid']][] = $f;

foreach ($porUsuario as $uid => $partidos) {
    $email = $partidos[0]['email'];
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) continue;

    $lineas = array_map(fn($p) => sprintf("  ⚽ %s - %s · %s", $p['local'], $p['visitante'], date('H:i', strtotime($p['inicio']))), $partidos);
    $enlace = rtrim(cfg('url'), '/') . '/jornada.php?id=' . $partidos[0]['jornada_id'];
    $cuerpo = "¡{$partidos[0]['nombre']}, que empieza y no has puesto pronóstico!\n\n"
        . implode("\n", $lineas)
        . "\n\nRellénalo aquí antes de que se cierre:\n$enlace\n\n"
        . "— La Porra (quita el correo de tu perfil si no quieres más avisos)\n";
    $asunto = count($partidos) === 1
        ? "⏰ {$partidos[0]['local']} - {$partidos[0]['visitante']}: te falta el pronóstico"
        : '⏰ Te faltan ' . count($partidos) . ' pronósticos de la porra';

    if ($simular) {
        echo "--- Para: $email\nAsunto: $asunto\n\n$cuerpo\n";
        continue;
    }
    if (enviar_correo($email, $asunto, $cuerpo)) {
        foreach ($partidos as $p) q('INSERT OR IGNORE INTO avisos (usuario_id, partido_id) VALUES (?, ?)', [$uid, $p['pid']]);
    } else {
        error_log("Porra: no se pudo enviar el aviso a usuario $uid");
    }
}

// Limpieza: los avisos de partidos ya jugados no sirven para nada
q('DELETE FROM avisos WHERE partido_id IN (SELECT id FROM partidos WHERE inicio < ?)', [date('Y-m-d H:i', strtotime('-2 days'))]);

function enviar_correo(string $para, string $asunto, string $cuerpo): bool
{
    $remitente = cfg('correo_remitente');
    $cabeceras = implode("\r\n", [
        'From: =?UTF-8?B?' . base64_encode('La Porra ⚽') . "?= <$remitente>",
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: base64',
    ]);
    // Asunto y cuerpo codificados: ningún texto de usuario puede inyectar cabeceras
    $asunto = '=?UTF-8?B?' . base64_encode($asunto) . '?=';
    return mail($para, $asunto, chunk_split(base64_encode($cuerpo)), $cabeceras, '-f' . $remitente);
}
