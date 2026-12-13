<?php
// Envío de correos: avisos (texto) y resumen de fin de jornada (HTML con su versión en texto)
if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/lib.php';

function enviar_correo(string $para, string $asunto, string $cuerpo, ?string $html = null): bool
{
    $remitente = cfg('correo_remitente');
    $cabeceras = [
        'From: =?UTF-8?B?' . base64_encode('La Porra ⚽') . "?= <$remitente>",
        'MIME-Version: 1.0',
    ];
    $parte = fn(string $tipo, string $txt) => "Content-Type: $tipo; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
        . chunk_split(base64_encode($txt));

    if ($html === null) {
        $cabeceras[] = 'Content-Type: text/plain; charset=UTF-8';
        $cabeceras[] = 'Content-Transfer-Encoding: base64';
        $mensaje = chunk_split(base64_encode($cuerpo));
    } else {
        $limite = 'porra-' . bin2hex(random_bytes(12));
        $cabeceras[] = "Content-Type: multipart/alternative; boundary=\"$limite\"";
        $mensaje = "--$limite\r\n" . $parte('text/plain', $cuerpo)
            . "--$limite\r\n" . $parte('text/html', $html)
            . "--$limite--\r\n";
    }
    // Asunto y cuerpo codificados: ningún texto de usuario puede inyectar cabeceras
    $asunto = '=?UTF-8?B?' . base64_encode($asunto) . '?=';
    return mail($para, $asunto, $mensaje, implode("\r\n", $cabeceras), '-f' . $remitente);
}

/* ---------- Resumen al terminar una jornada ---------- */

// Jornadas que puntúan, con todos sus resultados puestos y sin resumen enviado aún
function jornadas_para_resumen(): array
{
    $ids = q('SELECT p.jornada_id FROM partidos p JOIN jornadas j ON j.id = p.jornada_id
              WHERE j.cuenta = 1 AND p.jornada_id NOT IN (SELECT jornada_id FROM resumenes)
              GROUP BY p.jornada_id
              HAVING SUM(p.goles_local IS NULL OR p.goles_visitante IS NULL) = 0')->fetchAll(PDO::FETCH_COLUMN);
    return array_filter(array_map(fn($id) => jornada((int) $id), $ids));
}

// Manda el resumen de cada jornada recién terminada a todos los que tienen email.
// Se llama desde el cron de avisos, al sincronizar y al guardar resultados a mano.
// Devuelve líneas de log.
function enviar_resumenes(bool $simular = false): array
{
    $log = [];
    foreach (jornadas_para_resumen() as $j) {
        // Se marca ANTES de enviar: si el cron y un admin coinciden, solo uno lo manda
        if (!$simular && q('INSERT OR IGNORE INTO resumenes (jornada_id, enviado) VALUES (?, ?)', [$j['id'], time()])->rowCount() === 0) {
            continue;
        }
        $destinos = q("SELECT id, nombre, email FROM usuarios WHERE email IS NOT NULL AND email != '' ORDER BY orden")->fetchAll();
        $n = 0;
        foreach ($destinos as $d) {
            if (!filter_var($d['email'], FILTER_VALIDATE_EMAIL)) continue;
            [$asunto, $texto, $html] = resumen_jornada($j, $d);
            if ($simular) {
                echo "--- Para: {$d['email']}\nAsunto: $asunto\n\n$texto\n";
                $n++;
                continue;
            }
            if (enviar_correo($d['email'], $asunto, $texto, $html)) $n++;
            else error_log("Porra: no se pudo enviar el resumen de la jornada {$j['id']} al usuario {$d['id']}");
        }
        $log[] = "Resumen de «{$j['titulo']}»: $n correos";
    }
    return $log;
}

// [asunto, texto plano, html] del resumen de la jornada $j para el usuario $para
function resumen_jornada(array $j, array $para): array
{
    $usuarios = usuarios();
    $porUsuario = [];
    foreach ($j['partidos'] as $p) {
        foreach ($p['pronosticos'] as $uid => $pr) {
            if (acierto($p, $pr)) $porUsuario[$uid][] = "{$p['local']} {$p['goles_local']}-{$p['goles_visitante']} {$p['visitante']}";
        }
    }
    $nombres = array_column($usuarios, 'nombre', 'id');
    $ganadores = [];
    uksort($porUsuario, fn($a, $b) => count($porUsuario[$b]) <=> count($porUsuario[$a])); // más aciertos primero
    foreach ($porUsuario as $uid => $lista) $ganadores[] = ($nombres[$uid] ?? '?') . ' (' . count($lista) . ')';
    $total = aciertos_jornada($j);

    if (!$ganadores) {
        $felicitacion = 'Nadie ha acertado ningún resultado esta jornada. ¡A la próxima! 😅';
    } elseif (isset($porUsuario[$para['id']])) {
        $n = count($porUsuario[$para['id']]);
        $otros = array_values(array_filter($ganadores, fn($g) => !str_starts_with($g, $para['nombre'] . ' (')));
        $felicitacion = "🎉 ¡Enhorabuena, {$para['nombre']}! Has clavado " . ($n === 1 ? '1 resultado' : "$n resultados") . '.'
            . ($otros ? ' También han acertado: ' . implode(', ', $otros) . '.' : ' ¡Y nadie más!');
    } else {
        $felicitacion = '🎉 Enhorabuena a ' . lista_y($ganadores) . ' por sus aciertos.';
    }

    $asunto = "🏁 {$j['titulo']}: " . ($total === 1 ? '1 acierto' : "$total aciertos");
    $enlace = rtrim(cfg('url'), '/') . '/jornada.php?id=' . $j['id'];
    $clasif = clasificacion();

    // Texto plano
    $t = "¡Hola, {$para['nombre']}! Se ha terminado «{$j['titulo']}».\n\n$felicitacion\n\n";
    foreach ($j['partidos'] as $p) {
        $t .= "⚽ {$p['local']} {$p['goles_local']}-{$p['goles_visitante']} {$p['visitante']}\n";
        foreach ($usuarios as $us) {
            $pr = $p['pronosticos'][$us['id']] ?? null;
            $t .= sprintf("   %s %s: %s\n", acierto($p, $pr) ? '🎯' : '  ', $us['nombre'], $pr ? "{$pr['goles_local']}-{$pr['goles_visitante']}" : '–');
        }
    }
    $t .= "\n🏆 Clasificación\n";
    foreach ($clasif as $f) $t .= "  {$f['pos']}. {$f['nombre']} · {$f['puntos']} pts\n";
    $t .= "\nVer la jornada: $enlace\n\n— La Porra (quita el correo de tu perfil si no quieres más avisos)\n";

    // HTML con estilos en línea (los clientes de correo ignoran las hojas de estilo)
    $oro = '#ffc93c';
    $h = '<!DOCTYPE html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"></head>'
        . '<body style="margin:0;padding:0;background:#0b1a12;font-family:Arial,Helvetica,sans-serif;color:#eef3ee">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#0b1a12"><tr><td align="center" style="padding:20px 10px">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:520px">'
        . '<tr><td style="padding:0 4px 14px;font-size:22px;font-weight:800;letter-spacing:1px">⚽ PORRA</td></tr>'
        . '<tr><td style="background:#13261b;border:1px solid #23392b;border-radius:16px;padding:18px">'
        . '<div style="font-size:24px;font-weight:800;text-transform:uppercase;font-style:italic">' . e($j['titulo']) . '</div>'
        . '<div style="margin:6px 0 14px;color:#93a59a;font-size:14px">🏁 Terminada · 🎯 ' . e($total === 1 ? '1 acierto' : "$total aciertos") . '</div>'
        . '<div style="background:rgba(255,201,60,.12);color:' . $oro . ';border-radius:10px;padding:10px 12px;font-weight:700;font-size:15px;margin-bottom:6px">' . e($felicitacion) . '</div>';

    foreach ($j['partidos'] as $p) {
        $h .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-top:1px solid #23392b;margin-top:10px"><tr>'
            . '<td style="padding:12px 0 8px;font-weight:700;font-size:15px;width:42%">' . e($p['local']) . '</td>'
            . '<td align="center" style="padding:12px 0 8px"><span style="background:#050805;color:' . $oro . ';border-radius:8px;padding:4px 10px;font-weight:800;font-size:18px;white-space:nowrap">'
            . (int) $p['goles_local'] . '-' . (int) $p['goles_visitante'] . '</span></td>'
            . '<td align="right" style="padding:12px 0 8px;font-weight:700;font-size:15px;width:42%">' . e($p['visitante']) . '</td>'
            . '</tr><tr><td colspan="3" style="padding-bottom:4px">';
        foreach ($usuarios as $us) {
            $pr = $p['pronosticos'][$us['id']] ?? null;
            $ok = acierto($p, $pr);
            $estilo = $ok
                ? "background:rgba(255,201,60,.15);color:$oro;border:2px solid $oro"
                : 'background:#1b3124;color:#93a59a;border:2px solid #1b3124';
            $h .= '<span style="display:inline-block;margin:3px 2px;padding:3px 9px;border-radius:99px;font-size:13px;' . $estilo . '">'
                . ($ok ? '🎯 ' : '') . e($us['nombre']) . ' <b style="color:' . ($ok ? $oro : '#eef3ee') . '">'
                . ($pr ? (int) $pr['goles_local'] . '-' . (int) $pr['goles_visitante'] : '–') . '</b></span>';
        }
        $h .= '</td></tr></table>';
    }

    $h .= '</td></tr><tr><td style="padding-top:14px"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#13261b;border:1px solid #23392b;border-radius:16px">'
        . '<tr><td colspan="3" style="padding:14px 16px 6px;color:#93a59a;font-size:13px;font-weight:700;letter-spacing:2px">🏆 CLASIFICACIÓN</td></tr>';
    $medallas = [1 => $oro, 2 => '#d5dde3', 3 => '#d08a4f'];
    foreach ($clasif as $f) {
        $sube = isset($porUsuario[$f['id']]) ? ' <span style="color:#c8f43a;font-size:13px">+' . count($porUsuario[$f['id']]) . '</span>' : '';
        $h .= '<tr><td style="padding:7px 0 7px 16px;width:30px"><span style="display:inline-block;width:24px;height:24px;line-height:24px;text-align:center;border-radius:50%;font-weight:800;font-size:13px;'
            . 'background:' . ($medallas[$f['pos']] ?? '#1b3124') . ';color:' . (isset($medallas[$f['pos']]) ? '#2a2000' : '#eef3ee') . '">' . (int) $f['pos'] . '</span></td>'
            . '<td style="padding:7px 8px;font-weight:700">' . e($f['nombre']) . $sube . '</td>'
            . '<td align="right" style="padding:7px 16px 7px 0;font-weight:800;font-size:20px">' . (int) $f['puntos'] . ' <span style="font-size:12px;color:#93a59a">pts</span></td></tr>';
    }
    $h .= '<tr><td colspan="3" style="height:8px"></td></tr></table></td></tr>'
        . '<tr><td align="center" style="padding:20px 0 8px"><a href="' . e($enlace) . '" style="display:inline-block;background:#c8f43a;color:#0b1a12;font-weight:800;text-decoration:none;padding:12px 22px;border-radius:12px">Ver la jornada</a></td></tr>'
        . '<tr><td align="center" style="color:#93a59a;font-size:12px;padding:8px">Quita el correo de tu perfil si no quieres más avisos.</td></tr>'
        . '</table></td></tr></table></body></html>';

    return [$asunto, $t, $h];
}

// "A, B y C"
function lista_y(array $x): string
{
    return count($x) > 1 ? implode(', ', array_slice($x, 0, -1)) . ' y ' . end($x) : ($x[0] ?? '');
}
