<?php
// Si alguien abre este archivo directamente por URL: 404 (el servidor no aplica .htaccess a los .php)
if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/lib.php';

// Torneo de penaltis: liguilla a doble vuelta, semifinales, tercer puesto y final

const PEN_INICIO = '2026-12-24';
const PEN_LETRAS = ['A', 'B', 'C', 'D', 'E'];
// Cada fila es un día: juegan cuatro y descansa uno. La vuelta repite el orden con los lados cambiados.
const PEN_JORNADAS = [['BE', 'CD'], ['AE', 'BC'], ['AD', 'EC'], ['AC', 'DB'], ['AB', 'DE']];
const PEN_FASES = ['liga' => 'Liguilla', 'semi' => 'Semifinal', 'tercero' => 'Tercer puesto', 'final' => 'Final'];

const PEN_TIPOS = ['tiro', 'parada'];
// Se tira a 6 zonas (1-3 arriba, 4-6 abajo) y se para a 3 lados (izquierda, centro y derecha)
const PEN_ZONAS = ['tiro' => 6, 'parada' => 3];
// Números de lanzamiento de cada tanda: 1 = los cinco de siempre, 2 = muerte súbita
const PEN_TANDAS = [1 => [1, 5], 2 => [6, 8]];
// Barra de 0 a 100: verde cerca del centro, amarillo alrededor, rojo en las puntas
const PEN_VERDE = 6;
const PEN_AMARILLO = 24;
const PEN_MAX_MENSAJE = 80;
const PEN_HORA_AVISO = 20;

/* ---------- Reglas ---------- */

function pen_color(float $distancia): string
{
    if ($distancia <= PEN_VERDE) return 'verde';
    return $distancia <= PEN_AMARILLO ? 'amarillo' : 'rojo';
}

// Distancia al centro de la barra cuando decide el azar: 20 % verde, 55 % amarillo y 25 % rojo
function pen_distancia_azar(): float
{
    $n = random_int(1, 100);
    [$min, $max] = $n <= 20 ? [0, PEN_VERDE] : ($n <= 75 ? [PEN_VERDE, PEN_AMARILLO] : [PEN_AMARILLO, 50]);
    return random_int($min * 1000 + 1, $max * 1000) / 1000;
}

// 'gol' | 'parada' | 'fuera'. Si el portero acierta el lado de un tiro verde, decide la moneda
function pen_resultado(array $tiro, array $parada, bool $moneda): string
{
    if ($tiro['color'] === 'rojo') return 'fuera';
    if (pen_lado((int) $tiro['zona']) !== (int) $parada['zona']) return 'gol';
    return $tiro['color'] === 'verde' && $moneda ? 'gol' : 'parada';
}

function pen_lado(int $zona): int
{
    return ($zona - 1) % 3 + 1;
}

// Cara o cruz al 50 %, siempre la misma para cada tiro: el resultado se calcula cada vez que se consulta
function pen_moneda(int $duelo, int $tirador, int $numero): bool
{
    return ord(hash_hmac('sha256', "penalti-$duelo-$tirador-$numero", secreto(), true)) % 2 === 1;
}

/* ---------- Duelos ---------- */

function pen_sorteado(): bool
{
    return (bool) q('SELECT 1 FROM pen_duelos LIMIT 1')->fetchColumn();
}

// Reparte las letras y crea el calendario entero. Solo funciona una vez.
function pen_sortear(string $inicio = PEN_INICIO): void
{
    pen_transaccion(function () use ($inicio) {
        if (pen_sorteado()) return;
        $ids = array_map('intval', array_column(usuarios(), 'id'));
        if (count($ids) !== count(PEN_LETRAS)) throw new RuntimeException('El torneo es para ' . count(PEN_LETRAS) . ' jugadores');
        for ($i = count($ids) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$ids[$i], $ids[$j]] = [$ids[$j], $ids[$i]];
        }
        $letras = array_combine(PEN_LETRAS, $ids);
        guardar_ajuste('pen_letras', $letras);

        $dia = new DateTimeImmutable($inicio);
        foreach ([false, true] as $vuelta) {
            foreach (PEN_JORNADAS as $cruces) {
                foreach ($cruces as $cruce) {
                    [$a, $b] = str_split($vuelta ? strrev($cruce) : $cruce);
                    pen_crear_duelo('liga', $dia, $letras[$a], $letras[$b]);
                }
                $dia = $dia->modify('+1 day');
            }
        }
        foreach (['semi', 'semi', 'tercero', 'final'] as $fase) {
            pen_crear_duelo($fase, $dia);
            $dia = $dia->modify('+1 day');
        }
    });
}

function pen_crear_duelo(string $fase, DateTimeImmutable $dia, ?int $a = null, ?int $b = null): void
{
    q('INSERT INTO pen_duelos (fase, dia, a_id, b_id) VALUES (?, ?, ?, ?)', [$fase, $dia->format('Y-m-d'), $a, $b]);
}

function pen_duelos(): array
{
    return q('SELECT * FROM pen_duelos ORDER BY dia, id')->fetchAll();
}

function pen_duelo(int $id): ?array
{
    return q('SELECT * FROM pen_duelos WHERE id = ?', [$id])->fetch() ?: null;
}

function pen_juega(array $d, int $uid): bool
{
    return $uid === (int) $d['a_id'] || $uid === (int) $d['b_id'];
}

function pen_rival(array $d, int $uid): int
{
    return (int) ($uid === (int) $d['a_id'] ? $d['b_id'] : $d['a_id']);
}

// Última tanda con resultado: 0 = ninguna, 1 = los cinco tiros, 2 = muerte súbita
function pen_tanda_cerrada(array $d): int
{
    return $d['resuelto'] && (int) $d['tanda'] === 2 ? 2 : ($d['resuelto'] || (int) $d['tanda'] === 2 ? 1 : 0);
}

/* ---------- Lanzamientos ---------- */

// [usuario][tipo][número] => lanzamiento
function pen_lanzamientos(int $duelo): array
{
    $por = [];
    foreach (q('SELECT * FROM pen_lanzamientos WHERE duelo_id = ? ORDER BY numero', [$duelo]) as $l) {
        $por[$l['usuario_id']][$l['tipo']][$l['numero']] = $l;
    }
    return $por;
}

// Lo que le queda por lanzar al jugador en la tanda en curso: primero los tiros y luego las paradas
function pen_por_lanzar(array $d, int $uid): array
{
    $hechos = pen_lanzamientos((int) $d['id'])[$uid] ?? [];
    $faltan = [];
    foreach (PEN_TIPOS as $tipo) {
        foreach (range(...PEN_TANDAS[$d['tanda']]) as $n) {
            if (!isset($hechos[$tipo][$n])) $faltan[] = ['tipo' => $tipo, 'numero' => $n];
        }
    }
    return $faltan;
}

function pen_ha_enviado(array $d, int $uid): bool
{
    return (bool) q('SELECT 1 FROM pen_envios WHERE duelo_id = ? AND usuario_id = ? AND tanda = ?', [$d['id'], $uid, $d['tanda']])->fetchColumn();
}

// Lo que ha escrito al enviar la tanda en curso
function pen_mensaje(array $d, int $uid): ?string
{
    return q('SELECT mensaje FROM pen_envios WHERE duelo_id = ? AND usuario_id = ? AND tanda = ?', [$d['id'], $uid, $d['tanda']])->fetchColumn() ?: null;
}

function pen_abierto(array $d): bool
{
    return !$d['resuelto'] && $d['a_id'] && $d['b_id'] && $d['dia'] === date('Y-m-d');
}

function pen_le_toca(array $d, int $uid): bool
{
    return pen_abierto($d) && pen_juega($d, $uid) && !pen_ha_enviado($d, $uid);
}

// Guarda el lanzamiento si es el que toca. Los tiros llevan zona y punto de la barra; las paradas, solo el lado.
function pen_lanzar(int $duelo, int $uid, string $tipo, int $numero, int $zona, ?float $posicion): bool
{
    return pen_transaccion(function () use ($duelo, $uid, $tipo, $numero, $zona, $posicion) {
        $d = pen_duelo($duelo);
        if (!$d || !pen_le_toca($d, $uid) || ($tipo === 'tiro') !== ($posicion !== null)) return false;
        if ($zona < 1 || $zona > (PEN_ZONAS[$tipo] ?? 0)) return false;
        if ((pen_por_lanzar($d, $uid)[0] ?? null) !== ['tipo' => $tipo, 'numero' => $numero]) return false;
        pen_guardar_lanzamiento($duelo, $uid, $tipo, $numero, $zona, $posicion === null ? null : abs($posicion - 50));
        return true;
    });
}

function pen_guardar_lanzamiento(int $duelo, int $uid, string $tipo, int $numero, int $zona, ?float $distancia, bool $azar = false): void
{
    q('INSERT INTO pen_lanzamientos (duelo_id, usuario_id, tipo, numero, zona, color, distancia, azar) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
        [$duelo, $uid, $tipo, $numero, $zona, $distancia === null ? null : pen_color($distancia), $distancia, (int) $azar]);
}

function pen_enviar(int $duelo, int $uid, string $mensaje): bool
{
    return pen_transaccion(function () use ($duelo, $uid, $mensaje) {
        $d = pen_duelo($duelo);
        if (!$d || !pen_le_toca($d, $uid) || pen_por_lanzar($d, $uid)) return false;
        q('INSERT INTO pen_envios (duelo_id, usuario_id, tanda, mensaje, enviado) VALUES (?, ?, ?, ?, ?)',
            [$duelo, $uid, $d['tanda'], $mensaje !== '' ? $mensaje : null, time()]);
        pen_cerrar_tanda($d);
        return true;
    });
}

/* ---------- Resolución ---------- */

// Cierra los duelos de días pasados y rellena las eliminatorias. Se llama en cada visita y desde el cron.
function pen_poner_al_dia(): void
{
    if (!pen_vencidos() && !pen_cruces_pendientes()) return;
    pen_transaccion(function () {
        do {
            foreach (pen_vencidos() as $d) pen_vencer($d);
            $rellenadas = pen_rellenar_eliminatorias();
        } while ($rellenadas && pen_vencidos());
    });
}

function pen_vencidos(): array
{
    return q('SELECT * FROM pen_duelos WHERE resuelto IS NULL AND a_id IS NOT NULL AND dia < ? ORDER BY dia, id', [date('Y-m-d')])->fetchAll();
}

function pen_cruces_pendientes(): bool
{
    return (bool) q('SELECT 1 FROM pen_duelos WHERE a_id IS NULL
                     AND NOT EXISTS (SELECT 1 FROM pen_duelos WHERE a_id IS NOT NULL AND resuelto IS NULL) LIMIT 1')->fetchColumn();
}

// Se acabó el día: lo que falte sale al azar, también en la muerte súbita si hace falta
function pen_vencer(array $d): void
{
    while (!$d['resuelto']) {
        foreach ([(int) $d['a_id'], (int) $d['b_id']] as $uid) {
            foreach (pen_por_lanzar($d, $uid) as $l) {
                pen_guardar_lanzamiento((int) $d['id'], $uid, $l['tipo'], $l['numero'], random_int(1, PEN_ZONAS[$l['tipo']]), $l['tipo'] === 'tiro' ? pen_distancia_azar() : null, true);
            }
            q('INSERT OR IGNORE INTO pen_envios (duelo_id, usuario_id, tanda, enviado) VALUES (?, ?, ?, ?)', [$d['id'], $uid, $d['tanda'], time()]);
        }
        pen_cerrar_tanda($d);
        $d = pen_duelo((int) $d['id']);
    }
}

// Si ya han enviado los dos, resuelve la tanda: hay ganador o se pasa a la muerte súbita
function pen_cerrar_tanda(array $d): void
{
    $enviados = (int) q('SELECT COUNT(*) FROM pen_envios WHERE duelo_id = ? AND tanda = ?', [$d['id'], $d['tanda']])->fetchColumn();
    if ($enviados < 2) return;

    [$a, $b] = [(int) $d['a_id'], (int) $d['b_id']];
    $tanda = (int) $d['tanda'];
    $goles = pen_contar_goles(pen_jugadas($d, $tanda), $a, $b);

    if ($tanda === 1) {
        q('UPDATE pen_duelos SET goles_a = ?, goles_b = ? WHERE id = ?', [$goles[$a], $goles[$b], $d['id']]);
        if ($goles[$a] === $goles[$b]) {
            q('UPDATE pen_duelos SET tanda = 2 WHERE id = ?', [$d['id']]);
            return;
        }
        $motivo = 'goles';
    } elseif ($goles[$a] !== $goles[$b]) {
        $motivo = 'muerte';
    } else {
        $goles = pen_contar_verdes((int) $d['id'], $a, $b);
        $motivo = 'verdes';
        if ($goles[$a] === $goles[$b]) {
            $goles = pen_punteria((int) $d['id'], $a, $b);
            $motivo = 'punteria';
        }
    }
    q('UPDATE pen_duelos SET ganador_id = ?, motivo = ?, resuelto = ? WHERE id = ?',
        [$goles[$a] > $goles[$b] ? $a : $b, $motivo, time(), $d['id']]);
}

// Secuencia de tiros de una tanda en el orden en que se ven. La muerte súbita se corta al decidirse.
function pen_jugadas(array $d, int $tanda): array
{
    [$a, $b] = [(int) $d['a_id'], (int) $d['b_id']];
    $l = pen_lanzamientos((int) $d['id']);
    $jugadas = [];
    foreach (range(...PEN_TANDAS[$tanda]) as $n) {
        $ronda = [];
        foreach ([[$a, $b], [$b, $a]] as [$tirador, $portero]) {
            $tiro = $l[$tirador]['tiro'][$n];
            $parada = $l[$portero]['parada'][$n];
            $ronda[] = [
                'tirador' => $tirador, 'portero' => $portero, 'tanda' => $tanda,
                'tiro' => ['zona' => (int) $tiro['zona'], 'color' => $tiro['color']],
                // El portero se estira a la altura del balón
                'parada' => ['zona' => (int) $parada['zona'] + ($tiro['zona'] > 3 ? 3 : 0)],
                'azar' => (bool) $tiro['azar'],
                'resultado' => pen_resultado($tiro, $parada, pen_moneda((int) $d['id'], $tirador, $n)),
            ];
        }
        array_push($jugadas, ...$ronda);
        if ($tanda === 2 && ($ronda[0]['resultado'] === 'gol') !== ($ronda[1]['resultado'] === 'gol')) break;
    }
    return $jugadas;
}

function pen_contar_goles(array $jugadas, int $a, int $b): array
{
    $goles = [$a => 0, $b => 0];
    foreach ($jugadas as $j) $goles[$j['tirador']] += $j['resultado'] === 'gol' ? 1 : 0;
    return $goles;
}

function pen_contar_verdes(int $duelo, int $a, int $b): array
{
    $verdes = q("SELECT usuario_id, COUNT(*) FROM pen_lanzamientos WHERE duelo_id = ? AND color = 'verde' GROUP BY usuario_id", [$duelo])
        ->fetchAll(PDO::FETCH_KEY_PAIR);
    return [$a => (int) ($verdes[$a] ?? 0), $b => (int) ($verdes[$b] ?? 0)];
}

// De 0 a 100: 100 es clavar el centro de la barra en todos los tiros del duelo
function pen_punteria(int $duelo, int $a, int $b): array
{
    $media = q('SELECT usuario_id, 100 - 2 * AVG(distancia) FROM pen_lanzamientos WHERE duelo_id = ? GROUP BY usuario_id', [$duelo])
        ->fetchAll(PDO::FETCH_KEY_PAIR);
    return [$a => (float) $media[$a], $b => (float) $media[$b]];
}

// Cartel del desempate para la repetición: rótulo y cifra de cada jugador
function pen_desempate(array $d): ?array
{
    [$id, $a, $b] = [(int) $d['id'], (int) $d['a_id'], (int) $d['b_id']];
    if ($d['motivo'] === 'verdes') return ['rotulo' => 'por verdes', 'cifras' => array_values(pen_contar_verdes($id, $a, $b))];
    if ($d['motivo'] !== 'punteria') return null;
    return ['rotulo' => 'por puntería', 'cifras' => array_map(fn($p) => number_format($p, 2, ',', '') . '%', array_values(pen_punteria($id, $a, $b)))];
}

function pen_rellenar_eliminatorias(): bool
{
    $por = [];
    foreach (pen_duelos() as $d) $por[$d['fase']][] = $d;
    if (!$por) return false;
    $acabada = fn(string $fase) => !array_filter($por[$fase], fn($d) => !$d['resuelto']);
    $perdedor = fn(array $d) => pen_rival($d, (int) $d['ganador_id']);
    $cambios = false;
    $poner = function (array $d, int $a, int $b) use (&$cambios) {
        q('UPDATE pen_duelos SET a_id = ?, b_id = ? WHERE id = ?', [$a, $b, $d['id']]);
        $cambios = true;
    };

    [$semi1, $semi2] = $por['semi'];
    if (!$semi1['a_id'] && $acabada('liga')) {
        $orden = array_column(pen_clasificacion(), 'id');
        $poner($semi1, $orden[0], $orden[3]);
        $poner($semi2, $orden[1], $orden[2]);
    }
    if (!$por['final'][0]['a_id'] && $acabada('semi')) {
        $poner($por['tercero'][0], $perdedor($semi1), $perdedor($semi2));
        $poner($por['final'][0], (int) $semi1['ganador_id'], (int) $semi2['ganador_id']);
    }
    return $cambios;
}

// Quien ganó la final y cuándo, o null si aún no se ha jugado
function pen_campeon(): ?array
{
    return q("SELECT u.*, d.resuelto AS campeon_desde FROM pen_duelos d JOIN usuarios u ON u.id = d.ganador_id
              WHERE d.fase = 'final' AND d.resuelto IS NOT NULL")->fetch() ?: null;
}

// Los resultados se quedan en la portada una semana después de la final
function pen_a_la_vista(): bool
{
    $c = pen_campeon();
    return !$c || time() < strtotime('+1 week', $c['campeon_desde']);
}

/* ---------- Clasificación ---------- */

// Puntos, enfrentamiento directo, diferencia de goles, goles a favor y, por último, la letra del sorteo.
// Los goles de la muerte súbita deciden el duelo pero no cuentan aquí.
function pen_clasificacion(): array
{
    $letras = array_flip(ajuste('pen_letras', []));
    $tabla = [];
    foreach (usuarios() as $u) {
        $tabla[$u['id']] = $u + ['letra' => $letras[$u['id']] ?? '', 'pj' => 0, 'pg' => 0, 'gf' => 0, 'gc' => 0, 'pts' => 0];
    }
    $duelos = array_filter(pen_duelos(), fn($d) => $d['fase'] === 'liga' && $d['resuelto']);
    foreach ($duelos as $d) {
        foreach ([['a', 'b'], ['b', 'a']] as [$yo, $otro]) {
            $f = &$tabla[$d["{$yo}_id"]];
            $f['pj']++;
            $f['gf'] += $d["goles_$yo"];
            $f['gc'] += $d["goles_$otro"];
            if ($d['ganador_id'] === $d["{$yo}_id"]) {
                $f['pg']++;
                $f['pts'] += 3;
            }
            unset($f);
        }
    }
    // Victorias en los duelos contra los que tienen los mismos puntos
    foreach ($tabla as &$f) {
        $f['directo'] = count(array_filter($duelos, fn($d) => $d['ganador_id'] === $f['id']
            && $tabla[pen_rival($d, $f['id'])]['pts'] === $f['pts']));
    }
    unset($f);
    $clave = fn(array $f) => [-$f['pts'], -$f['directo'], $f['gc'] - $f['gf'], -$f['gf'], $f['letra']];
    usort($tabla, fn($x, $y) => $clave($x) <=> $clave($y));
    return $tabla;
}

/* ---------- Repetición obligatoria ---------- */

function pen_tanda_vista(int $duelo, int $uid): int
{
    return (int) q('SELECT MAX(tanda) FROM pen_vistos WHERE duelo_id = ? AND usuario_id = ?', [$duelo, $uid])->fetchColumn();
}

// El duelo más antiguo del jugador con un resultado que aún no ha visto en la repetición
function pen_sin_ver(int $uid): ?array
{
    foreach (q('SELECT * FROM pen_duelos WHERE a_id = ? OR b_id = ? ORDER BY dia', [$uid, $uid])->fetchAll() as $d) {
        if (pen_tanda_cerrada($d) > pen_tanda_vista((int) $d['id'], $uid)) return $d;
    }
    return null;
}

function pen_marcar_visto(array $d, int $uid): void
{
    if (!pen_juega($d, $uid)) return;
    foreach (range(1, pen_tanda_cerrada($d)) as $t) {
        q('INSERT OR IGNORE INTO pen_vistos (duelo_id, usuario_id, tanda) VALUES (?, ?, ?)', [$d['id'], $uid, $t]);
    }
}

// Todo lo que necesita la repetición, desde la primera tanda que toca ver
function pen_repeticion(array $d, int $uid): array
{
    $cerrada = pen_tanda_cerrada($d);
    $vista = pen_tanda_vista((int) $d['id'], $uid);
    $desde = $vista > 0 && $vista < $cerrada ? $vista + 1 : 1;
    $mensajes = [];
    foreach (q('SELECT * FROM pen_envios WHERE duelo_id = ? AND mensaje IS NOT NULL', [$d['id']]) as $m) {
        if ($m['tanda'] <= $cerrada) $mensajes[$m['tanda']][$m['usuario_id']] = $m['mensaje'];
    }
    $jugadas = [];
    for ($t = $desde; $t <= $cerrada; $t++) array_push($jugadas, ...pen_jugadas($d, $t));
    return [
        'duelo' => (int) $d['id'],
        'a' => (int) $d['a_id'],
        'b' => (int) $d['b_id'],
        'marcador' => $desde === 2 ? [(int) $d['goles_a'], (int) $d['goles_b']] : [0, 0],
        'jugadas' => $jugadas,
        'mensajes' => (object) $mensajes,
        'ganador' => $d['resuelto'] ? (int) $d['ganador_id'] : null,
        'motivo' => $d['resuelto'] ? $d['motivo'] : null,
        'desempate' => $d['resuelto'] ? pen_desempate($d) : null,
        'fiesta' => crc32('fiesta' . $d['id'] . $d['resuelto']),
        'saltable' => !pen_juega($d, $uid) || $vista >= $cerrada,
    ];
}

/* ---------- Avisos por correo ---------- */

// Desde las 20:00, a quien juegue hoy y le falte enviar. Uno por persona y tanda: si el empate
// llega más tarde, el aviso de la muerte súbita sale en cuanto se sepa.
function pen_avisos_pendientes(): array
{
    if ((int) date('G') < PEN_HORA_AVISO) return [];
    return q("SELECT d.id AS duelo_id, d.tanda, u.id AS uid, u.nombre, u.email, r.nombre AS rival
              FROM pen_duelos d
              JOIN usuarios u ON u.id IN (d.a_id, d.b_id)
              JOIN usuarios r ON r.id IN (d.a_id, d.b_id) AND r.id != u.id
              LEFT JOIN pen_envios e ON e.duelo_id = d.id AND e.usuario_id = u.id AND e.tanda = d.tanda
              LEFT JOIN pen_avisos v ON v.duelo_id = d.id AND v.usuario_id = u.id AND v.tanda = d.tanda
              WHERE d.dia = ? AND d.resuelto IS NULL AND e.usuario_id IS NULL AND v.usuario_id IS NULL
                AND u.email IS NOT NULL AND u.email != ''", [date('Y-m-d')])->fetchAll();
}

function pen_correo(array $f): array
{
    $enlace = rtrim(cfg('url'), '/') . '/penaltis.php?jugar=' . $f['duelo_id'];
    [$asunto, $texto] = (int) $f['tanda'] === 2
        ? ["⚡ Muerte súbita contra {$f['rival']}", "Has empatado con {$f['rival']} y os vais a la muerte súbita: 3 tiros y 3 paradas más."]
        : ["🥅 Hoy tiras penaltis contra {$f['rival']}", "Hoy juegas contra {$f['rival']} y aún no has enviado tus tiros y tus paradas."];
    return [$asunto, "¡{$f['nombre']}!\n\n$texto\n\nTienes hasta las 23:59. Lo que falte saldrá al azar.\n$enlace\n\n"
        . "— La Porra (quita el correo de tu perfil si no quieres más avisos)\n"];
}

function pen_enviar_avisos(bool $simular = false): void
{
    foreach (pen_avisos_pendientes() as $f) {
        if (!filter_var($f['email'], FILTER_VALIDATE_EMAIL)) continue;
        [$asunto, $cuerpo] = pen_correo($f);
        if ($simular) {
            echo "--- Para: {$f['email']}\nAsunto: $asunto\n\n$cuerpo\n";
        } elseif (enviar_correo($f['email'], $asunto, $cuerpo)) {
            q('INSERT OR IGNORE INTO pen_avisos (duelo_id, usuario_id, tanda) VALUES (?, ?, ?)', [$f['duelo_id'], $f['uid'], $f['tanda']]);
        } else {
            error_log("Porra: no se pudo enviar el aviso de penaltis al usuario {$f['uid']}");
        }
    }
}

/* ---------- Utilidades ---------- */

// Bloquea la escritura desde el principio: dos envíos a la vez no pueden resolver el duelo dos veces
function pen_transaccion(callable $f): mixed
{
    db()->exec('BEGIN IMMEDIATE');
    try {
        $r = $f();
        db()->exec('COMMIT');
        return $r;
    } catch (Throwable $e) {
        db()->exec('ROLLBACK');
        throw $e;
    }
}
