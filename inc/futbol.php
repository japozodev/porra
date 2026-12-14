<?php
// Si alguien abre este archivo directamente por URL: 404 (el servidor no aplica .htaccess a los .php)
if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(404);
    exit;
}
// Integración con football-data.org (plan gratuito: 10 peticiones/min, 12 competiciones).
// Todo lo que toca la API vive aquí: si un día se cambia de proveedor, solo cambia este archivo.
require_once __DIR__ . '/lib.php';

const API_BASE = 'https://api.football-data.org/v4/';

// Competiciones del plan gratuito (código → nombre)
const COMPETICIONES = [
    'PD' => 'LaLiga', 'CL' => 'Champions League', 'WC' => 'Mundial', 'EC' => 'Eurocopa',
    'PL' => 'Premier League', 'SA' => 'Serie A', 'BL1' => 'Bundesliga', 'FL1' => 'Ligue 1',
    'PPL' => 'Primeira Liga', 'DED' => 'Eredivisie', 'ELC' => 'Championship', 'BSA' => 'Brasileirão',
];

// Equipos fuera de la API (Cultural…): sus partidos salen del calendario de Marca, como competición
// MARCA_COMP y con api_id negativo para no chocar con los de football-data.org. Sus ids de escudo
// van desplazados por el mismo motivo.
const MARCA_ESCUDO = 9_000_000;

// Solo se descargan escudos de estos sitios
const ORIGENES_ESCUDO = ['https://crests.football-data.org/', 'https://objetos.estaticos-marca.com/iconos/'];

// Reglas de la porra: en Liga, estos equipos; en Champions, todos los españoles
const SEGUIDOS_POR_DEFECTO = ['Real Madrid', 'Barcelona', 'Atlético', 'Athletic', 'Sevilla'];
const DIAS_PROPUESTA = 10; // proponer jornadas que empiezan en los próximos N días

// Nombres de la API (en inglés / oficiales) → como los escribís vosotros
const ALIAS = [
    'Atleti' => 'Atlético', 'Atlético Madrid' => 'Atlético', 'Barça' => 'Barcelona', 'FC Barcelona' => 'Barcelona',
    'Athletic Club' => 'Athletic', 'Real Betis' => 'Betis', 'Rayo Vallecano' => 'Rayo', 'Celta Vigo' => 'Celta',
    'RC Celta' => 'Celta', 'Deportivo La Coruña' => 'Deportivo', 'RC Deportivo' => 'Deportivo', 'Racing Santander' => 'Racing',
    'Real Racing Club' => 'Racing', 'RCD Espanyol' => 'Espanyol', 'CA Osasuna' => 'Osasuna', 'Elche CF' => 'Elche',
    'Málaga CF' => 'Málaga', 'Levante UD' => 'Levante', 'Deportivo Alavés' => 'Alavés', 'Getafe CF' => 'Getafe',
    'RCD Mallorca' => 'Mallorca', 'Valencia CF' => 'Valencia', 'Villarreal CF' => 'Villarreal', 'Sevilla FC' => 'Sevilla',
    'Girona FC' => 'Girona', 'Real Oviedo' => 'Oviedo', 'Real Madrid CF' => 'Real Madrid', 'Santander' => 'Racing',
    'Bodø/Glimt' => 'Bodo/Glimt', 'Fenerbahçe' => 'Fenerbahce', 'Shaktar' => 'Shakhtar',
    // Selecciones (Mundial / Eurocopa)
    'Spain' => 'España', 'Germany' => 'Alemania', 'France' => 'Francia', 'England' => 'Inglaterra', 'Italy' => 'Italia',
    'Portugal' => 'Portugal', 'Netherlands' => 'Países Bajos', 'Belgium' => 'Bélgica', 'Croatia' => 'Croacia',
    'Switzerland' => 'Suiza', 'Denmark' => 'Dinamarca', 'Austria' => 'Austria', 'Poland' => 'Polonia', 'Scotland' => 'Escocia',
    'Wales' => 'Gales', 'Turkey' => 'Turquía', 'Türkiye' => 'Turquía', 'Ukraine' => 'Ucrania', 'Serbia' => 'Serbia',
    'Czechia' => 'Chequia', 'Czech Republic' => 'Chequia', 'Hungary' => 'Hungría', 'Sweden' => 'Suecia', 'Norway' => 'Noruega',
    'Brazil' => 'Brasil', 'Argentina' => 'Argentina', 'Uruguay' => 'Uruguay', 'Colombia' => 'Colombia', 'Mexico' => 'México',
    'USA' => 'Estados Unidos', 'United States' => 'Estados Unidos', 'Canada' => 'Canadá', 'Japan' => 'Japón',
    'Korea Republic' => 'Corea del Sur', 'South Korea' => 'Corea del Sur', 'Morocco' => 'Marruecos', 'Senegal' => 'Senegal',
    'Saudi Arabia' => 'Arabia Saudí', 'Australia' => 'Australia', 'Ecuador' => 'Ecuador', 'Peru' => 'Perú', 'Chile' => 'Chile',
    'Paraguay' => 'Paraguay', 'Egypt' => 'Egipto', 'Nigeria' => 'Nigeria', 'Ghana' => 'Ghana', 'Cameroon' => 'Camerún',
    'Iran' => 'Irán', 'Qatar' => 'Catar', 'Tunisia' => 'Túnez', 'Algeria' => 'Argelia', 'Ivory Coast' => 'Costa de Marfil',
];

/* ---------- Cliente HTTP ---------- */

function api_token(): ?string
{
    $f = ruta_datos('football-data.token');
    $t = is_file($f) ? trim((string) file_get_contents($f)) : '';
    return $t !== '' ? $t : null;
}

// GET por HTTPS → [código, cabeceras en minúsculas, cuerpo|false, error]. Usa cURL si existe;
// si no (muchos hostings compartidos lo desactivan), los streams nativos de PHP.
// Nunca sigue redirecciones y solo admite https://.
function http_get(string $url, array $cabeceras = [], int $timeout = 20, int $max = 5_000_000): array
{
    if (!str_starts_with($url, 'https://')) return [0, [], false, 'Solo se admite HTTPS'];
    $resp = [];
    $guardar = function (string $linea) use (&$resp) {
        if (str_contains($linea, ':')) {
            [$k, $v] = explode(':', $linea, 2);
            $resp[strtolower(trim($k))] = trim($v);
        }
    };

    if (function_exists('curl_exec') && function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_HTTPHEADER => $cabeceras,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_MAXFILESIZE => $max,
            CURLOPT_HEADERFUNCTION => function ($ch, $linea) use ($guardar) { $guardar($linea); return strlen($linea); },
        ]);
        $cuerpo = curl_exec($ch);
        return [(int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE), $resp, $cuerpo, $cuerpo === false ? curl_error($ch) : ''];
    }

    if (!filter_var(ini_get('allow_url_fopen'), FILTER_VALIDATE_BOOLEAN)) {
        return [0, [], false, 'El servidor no permite conexiones salientes (ni cURL ni allow_url_fopen)'];
    }
    $ctx = stream_context_create([
        'http' => ['method' => 'GET', 'header' => $cabeceras, 'timeout' => $timeout,
                   'ignore_errors' => true, 'follow_location' => 0, 'max_redirects' => 1],
        'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
    ]);
    $cuerpo = @file_get_contents($url, false, $ctx, 0, $max + 1);
    $lineas = function_exists('http_get_last_response_headers') ? (http_get_last_response_headers() ?? []) : ($http_response_header ?? []);
    $codigo = preg_match('#^HTTP/\S+\s+(\d{3})#', $lineas[0] ?? '', $m) ? (int) $m[1] : 0;
    foreach (array_slice($lineas, 1) as $l) $guardar($l);
    return [$codigo, $resp, $cuerpo, $cuerpo === false ? (error_get_last()['message'] ?? 'Error de red') : ''];
}

// Respeta el limitador de football-data.org leyendo sus cabeceras:
//   x-requests-available-minute → peticiones que quedan este minuto
//   X-RequestCounter-Reset      → segundos hasta que se reinicia el contador
// Si se agotan, por consola espera; en la web avisa en vez de bloquear la página.
function api_get(string $ruta, array $params = [], bool $reintento = false): array
{
    static $quedan = null, $reinicio = 0;
    $token = api_token() ?? throw new RuntimeException('Falta la API key: php inc/admin.php token TU_KEY');

    if ($quedan === 0 && time() < $reinicio) {
        if (PHP_SAPI !== 'cli') throw new RuntimeException('Límite de la API alcanzado, prueba en un minuto');
        sleep(min(65, $reinicio - time() + 1));
    }

    $url = API_BASE . $ruta . ($params ? '?' . http_build_query($params) : '');
    [$codigo, $cabeceras, $cuerpo, $fallo] = http_get($url, ['X-Auth-Token: ' . $token], 20);

    if (isset($cabeceras['x-requests-available-minute'])) $quedan = (int) $cabeceras['x-requests-available-minute'];
    if (isset($cabeceras['x-requestcounter-reset'])) $reinicio = time() + (int) $cabeceras['x-requestcounter-reset'];

    if ($codigo === 429 && !$reintento) {
        $quedan = 0;
        $reinicio = max($reinicio, time() + 10);
        return api_get($ruta, $params, true); // espera (en consola) y reintenta una vez
    }
    if ($cuerpo === false || $codigo !== 200) {
        $detalle = is_string($cuerpo) ? (json_decode($cuerpo, true)['message'] ?? '') : $fallo;
        throw new RuntimeException("football-data.org ($codigo) en $ruta: $detalle");
    }
    $json = json_decode($cuerpo, true);
    if (!is_array($json)) throw new RuntimeException("Respuesta no válida de football-data.org en $ruta");
    return $json;
}

/* ---------- Traducción de partidos de la API ---------- */

function nombre_equipo(?array $t): string
{
    $n = $t['shortName'] ?? $t['name'] ?? 'Por decidir';
    return texto(ALIAS[$n] ?? ALIAS[$t['name'] ?? ''] ?? $n, 40);
}

// Clave para comparar nombres escritos a mano con los de la API
function clave_equipo(string $n): string
{
    $n = mb_strtolower(ALIAS[$n] ?? $n);
    $n = strtr($n, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n', 'ç' => 'c', 'ø' => 'o', 'ö' => 'o', 'å' => 'a', 'ä' => 'a']);
    return preg_replace('/[^a-z0-9]/', '', $n);
}

function utc_a_local(string $utc): string
{
    return (new DateTime($utc))->setTimezone(new DateTimeZone(cfg('zona_horaria')))->format('Y-m-d H:i');
}

// Resultado que cuenta: el final con prórroga, sin penaltis.
function goles_finales(array $s): array
{
    $ft = $s['fullTime'] ?? [];
    if (isset($s['regularTime']['home'], $s['regularTime']['away'])) {
        return [
            (int) $s['regularTime']['home'] + (int) ($s['extraTime']['home'] ?? 0),
            (int) $s['regularTime']['away'] + (int) ($s['extraTime']['away'] ?? 0),
        ];
    }
    if (($s['duration'] ?? '') === 'PENALTY_SHOOTOUT' && isset($s['penalties']['home'], $ft['home'])) {
        return [(int) $ft['home'] - (int) $s['penalties']['home'], (int) $ft['away'] - (int) $s['penalties']['away']];
    }
    return [isset($ft['home']) ? (int) $ft['home'] : null, isset($ft['away']) ? (int) $ft['away'] : null];
}

// Alta o actualización de un partido del calendario (de la API o de Marca)
function insertar_calendario(array $c): void
{
    q('INSERT INTO calendario (api_id, competicion, jornada_api, fase, inicio, estado, local, visitante,
                               local_id, visitante_id, goles_local, goles_visitante, actualizado)
       VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
       ON CONFLICT (api_id) DO UPDATE SET
           competicion = excluded.competicion, jornada_api = excluded.jornada_api, fase = excluded.fase,
           inicio = excluded.inicio, estado = excluded.estado, local = excluded.local, visitante = excluded.visitante,
           local_id = excluded.local_id, visitante_id = excluded.visitante_id,
           goles_local = excluded.goles_local, goles_visitante = excluded.goles_visitante, actualizado = excluded.actualizado', [
        $c['api_id'], $c['competicion'], $c['jornada_api'], $c['fase'], $c['inicio'], $c['estado'], $c['local'], $c['visitante'],
        $c['local_id'], $c['visitante_id'], $c['goles_local'], $c['goles_visitante'], time(),
    ]);
}

function guardar_calendario(array $partidos, string $competicionPorDefecto = ''): int
{
    $n = 0;
    foreach ($partidos as $m) {
        if (!is_array($m) || !isset($m['id'], $m['utcDate'], $m['status'])) continue;
        $terminado = in_array($m['status'], ['FINISHED', 'AWARDED'], true);
        [$gl, $gv] = $terminado ? goles_finales($m['score'] ?? []) : [null, null];
        insertar_calendario([
            'api_id' => (int) $m['id'],
            'competicion' => texto($m['competition']['code'] ?? $competicionPorDefecto, 10),
            'jornada_api' => isset($m['matchday']) ? (int) $m['matchday'] : null,
            'fase' => texto($m['stage'] ?? '', 30),
            'inicio' => utc_a_local($m['utcDate']),
            'estado' => texto($m['status'], 20),
            'local' => nombre_equipo($m['homeTeam'] ?? null),
            'visitante' => nombre_equipo($m['awayTeam'] ?? null),
            'local_id' => isset($m['homeTeam']['id']) ? (int) $m['homeTeam']['id'] : null,
            'visitante_id' => isset($m['awayTeam']['id']) ? (int) $m['awayTeam']['id'] : null,
            'goles_local' => $gl, 'goles_visitante' => $gv,
        ]);
        foreach (['homeTeam', 'awayTeam'] as $lado) {
            $crest = $m[$lado]['crest'] ?? null;
            if (isset($m[$lado]['id']) && is_string($crest) && str_starts_with($crest, 'https://crests.football-data.org/')) {
                q('INSERT OR REPLACE INTO escudos_url (equipo_id, url) VALUES (?, ?)', [(int) $m[$lado]['id'], $crest]);
            }
        }
        $n++;
    }
    return $n;
}

/* ---------- Sincronización (cron cada 10 min) ---------- */

function sincronizar(): array
{
    $log = [];

    // 1. Liga y Champions: de hace 3 días a dentro de 3 semanas (2 peticiones; el límite es 10/min)
    foreach (['PD', 'CL'] as $comp) {
        $r = api_get("competitions/$comp/matches", ['dateFrom' => date('Y-m-d', strtotime('-3 days')), 'dateTo' => date('Y-m-d', strtotime('+21 days'))]);
        $log[] = COMPETICIONES[$comp] . ': ' . guardar_calendario($r['matches'] ?? [], $comp) . ' partidos';
    }

    // 2. Otras competiciones con partidos pendientes en alguna jornada (jornadas especiales)
    $otras = q("SELECT competicion, MIN(inicio) AS desde, MAX(inicio) AS hasta FROM partidos
                WHERE api_id IS NOT NULL AND competicion NOT IN ('PD', 'CL') AND goles_local IS NULL AND inicio >= ?
                GROUP BY competicion LIMIT 6", [date('Y-m-d', strtotime('-5 days'))])->fetchAll();
    foreach ($otras as $c) {
        if (!isset(COMPETICIONES[$c['competicion']])) continue;
        $r = api_get("competitions/{$c['competicion']}/matches", [
            'dateFrom' => substr($c['desde'], 0, 10), 'dateTo' => date('Y-m-d', strtotime($c['hasta'] . ' +1 day')),
        ]);
        $log[] = "{$c['competicion']}: " . guardar_calendario($r['matches'] ?? [], $c['competicion']) . ' partidos';
    }

    // 3. Equipos de LaLiga (para "equipos seguidos" y "españoles en Europa"), una vez al día
    if (ajuste('equipos_pd_fecha') !== date('Y-m-d') || !ajuste('equipos_pd_escudos')) {
        $r = api_get('competitions/PD/teams');
        $equipos = [];
        foreach ($r['teams'] ?? [] as $t) {
            if (!isset($t['id'])) continue;
            $equipos[(int) $t['id']] = nombre_equipo($t);
            $crest = $t['crest'] ?? null; // escudo de cada equipo, aunque aún no tenga partido enlazado
            if (is_string($crest) && str_starts_with($crest, 'https://crests.football-data.org/')) {
                q('INSERT OR REPLACE INTO escudos_url (equipo_id, url) VALUES (?, ?)', [(int) $t['id'], $crest]);
            }
        }
        guardar_ajuste('equipos_pd_escudos', true);
        if ($equipos) {
            asort($equipos);
            guardar_ajuste('equipos_pd', $equipos);
            guardar_ajuste('equipos_pd_fecha', date('Y-m-d'));
            $log[] = 'Equipos de LaLiga: ' . count($equipos);
        }
    }

    // 4. Equipos fuera de la API, desde Marca. Si falla, se siguen metiendo a mano como siempre.
    try {
        if (marca_caducada()) $log[] = 'Marca: ' . actualizar_marca() . ' partidos';
        guardar_ajuste('marca_error', null);
    } catch (Throwable $e) {
        guardar_ajuste('marca_error', date('d/m H:i') . ' · ' . $e->getMessage());
        $log[] = 'Marca: ' . $e->getMessage();
    }

    $log[] = 'Enlazados: ' . enlazar_partidos();
    $log[] = 'Actualizados: ' . actualizar_partidos();
    $log[] = 'Escudos nuevos: ' . descargar_escudos();
    require_once __DIR__ . '/correo.php';
    array_push($log, ...enviar_resumenes());
    try {
        if (liga_caducada(datos_liga())) $log[] = 'LaLiga: ' . count(actualizar_liga()['tabla']) . ' equipos';
    } catch (Throwable $e) {
        $log[] = 'LaLiga: ' . $e->getMessage(); // no tumba el resto de la sincronización
    }
    guardar_ajuste('ultima_sync', time());
    guardar_ajuste('ultimo_error', null);
    return $log;
}

// Partidos metidos a mano (o importados) → se enlazan con la API si coinciden equipos y fecha (±6 días)
function enlazar_partidos(): int
{
    $n = 0;
    $sueltos = q('SELECT * FROM partidos WHERE api_id IS NULL AND inicio >= ?', [date('Y-m-d', strtotime('-5 days'))])->fetchAll();
    foreach ($sueltos as $p) {
        $candidatos = q('SELECT * FROM calendario WHERE inicio BETWEEN ? AND ?
                         AND api_id NOT IN (SELECT api_id FROM partidos WHERE api_id IS NOT NULL)', [
            date('Y-m-d H:i', strtotime($p['inicio'] . ' -6 days')), date('Y-m-d H:i', strtotime($p['inicio'] . ' +6 days')),
        ])->fetchAll();
        $buenos = array_values(array_filter($candidatos, fn($c) =>
            clave_equipo($c['local']) === clave_equipo($p['local']) && clave_equipo($c['visitante']) === clave_equipo($p['visitante'])));
        if (count($buenos) === 1) {
            $c = $buenos[0];
            q('UPDATE partidos SET api_id = ?, competicion = ?, local_id = ?, visitante_id = ? WHERE id = ?',
                [$c['api_id'], $c['competicion'], $c['local_id'], $c['visitante_id'], $p['id']]);
            $n++;
        }
    }
    return $n;
}

// Resultados (solo si nadie lo ha puesto ya) y cambios de horario de partidos aún no empezados
function actualizar_partidos(): int
{
    $n = 0;
    $enlazados = q('SELECT p.id, p.inicio, p.goles_local, c.inicio AS c_inicio, c.estado, c.goles_local AS c_gl, c.goles_visitante AS c_gv
                    FROM partidos p JOIN calendario c ON c.api_id = p.api_id')->fetchAll();
    foreach ($enlazados as $p) {
        if ($p['goles_local'] === null && $p['c_gl'] !== null && in_array($p['estado'], ['FINISHED', 'AWARDED'], true)) {
            q('UPDATE partidos SET goles_local = ?, goles_visitante = ? WHERE id = ?', [$p['c_gl'], $p['c_gv'], $p['id']]);
            $n++;
        } elseif ($p['inicio'] > ahora() && $p['c_inicio'] !== $p['inicio'] && in_array($p['estado'], ['SCHEDULED', 'TIMED'], true)) {
            q('UPDATE partidos SET inicio = ? WHERE id = ?', [$p['c_inicio'], $p['id']]);
            $n++;
        }
    }
    return $n;
}

// Descarga los escudos de los equipos que salen en la porra. Solo PNG o SVG sin scripts.
function descargar_escudos(int $max = 15): int
{
    $dir = ruta_datos('escudos');
    if (!is_dir($dir)) mkdir($dir, 0770, true);
    // Equipos de la porra: los enlazados con la API y los que se reconocen por el nombre
    $usados = q('SELECT local_id FROM partidos WHERE local_id IS NOT NULL UNION SELECT visitante_id FROM partidos WHERE visitante_id IS NOT NULL')->fetchAll(PDO::FETCH_COLUMN);
    foreach (equipos_conocidos() as $nombre) $usados[] = id_equipo($nombre);
    foreach (array_keys(equipos_laliga()) as $id) $usados[] = $id; // toda Primera, para la página de LaLiga
    $usados = array_values(array_unique(array_filter(array_map('intval', $usados))));
    if (!$usados) return 0;
    $ids = q('SELECT equipo_id, url FROM escudos_url WHERE equipo_id IN (' . implode(',', $usados) . ')')->fetchAll();
    $n = 0;
    foreach ($ids as $e) {
        if ($n >= $max || archivo_escudo((int) $e['equipo_id'])) continue;
        if (descargar_imagen($e['url'], "$dir/{$e['equipo_id']}")) $n++;
    }
    return $n;
}

// Baja una imagen de ORIGENES_ESCUDO y la guarda como $destino.png|.svg
// si es un PNG de verdad o un SVG sin scripts.
function descargar_imagen(string $url, string $destino): bool
{
    if (!array_filter(ORIGENES_ESCUDO, fn($o) => str_starts_with($url, $o))) return false;
    [$codigo, , $datos] = http_get($url, [], 10, 300_000);
    if (!is_string($datos) || $codigo !== 200 || strlen($datos) > 300_000) return false;
    if (str_starts_with($datos, "\x89PNG\r\n\x1a\n")) {
        $ext = 'png';
    } elseif (preg_match('/<svg[\s>]/i', $datos) && !preg_match('/<script|\son\w+\s*=|javascript:|<foreignObject/i', $datos)) {
        $ext = 'svg';
    } else {
        return false;
    }
    return file_put_contents("$destino.$ext", $datos, LOCK_EX) !== false;
}

/* ---------- LaLiga: clasificación y jornadas de Primera ---------- */

const LIGA_CADUCA = 600;       // refrescar si los datos tienen más de 10 minutos
const LIGA_CADUCA_VIVO = 180;  // ... o 3 minutos si hay partidos en juego

// Datos guardados: ['actualizado', 'tabla' => [...], 'partidos' => [...]] o null
function datos_liga(): ?array
{
    return ajuste('liga');
}

function liga_caducada(?array $d): bool
{
    if (!$d) return true;
    $vivo = (bool) array_filter($d['partidos'], fn($p) => in_array($p['estado'], ['IN_PLAY', 'PAUSED'], true));
    return time() - $d['actualizado'] > ($vivo ? LIGA_CADUCA_VIVO : LIGA_CADUCA);
}

// 2 peticiones: clasificación y todos los partidos de la temporada (≈400 KB)
function actualizar_liga(): array
{
    guardar_ajuste('liga_intento', time());
    $st = api_get('competitions/PD/standings');
    $tabla = [];
    foreach ($st['standings'][0]['table'] ?? [] as $f) {
        $id = (int) ($f['team']['id'] ?? 0);
        $crest = $f['team']['crest'] ?? null;
        if ($id && is_string($crest)) q('INSERT OR REPLACE INTO escudos_url (equipo_id, url) VALUES (?, ?)', [$id, $crest]);
        $tabla[] = [
            'pos' => (int) $f['position'], 'id' => $id, 'nombre' => nombre_equipo($f['team'] ?? null),
            'pj' => (int) $f['playedGames'], 'g' => (int) $f['won'], 'e' => (int) $f['draw'], 'p' => (int) $f['lost'],
            'gf' => (int) $f['goalsFor'], 'gc' => (int) $f['goalsAgainst'], 'dg' => (int) $f['goalDifference'], 'pts' => (int) $f['points'],
        ];
    }

    $r = api_get('competitions/PD/matches');
    $partidos = [];
    foreach ($r['matches'] ?? [] as $m) {
        if (!isset($m['matchday'], $m['utcDate'])) continue;
        [$gl, $gv] = goles_finales($m['score'] ?? []);
        $partidos[] = [
            'md' => (int) $m['matchday'], 'inicio' => utc_a_local($m['utcDate']), 'estado' => (string) ($m['status'] ?? ''),
            'local' => nombre_equipo($m['homeTeam'] ?? null), 'local_id' => (int) ($m['homeTeam']['id'] ?? 0),
            'visitante' => nombre_equipo($m['awayTeam'] ?? null), 'visitante_id' => (int) ($m['awayTeam']['id'] ?? 0),
            'gl' => $gl, 'gv' => $gv,
        ];
    }
    usort($partidos, fn($a, $b) => [$a['md'], $a['inicio']] <=> [$b['md'], $b['inicio']]);

    if (!$tabla || !$partidos) throw new RuntimeException('La API no ha devuelto la clasificación de LaLiga');
    $datos = ['actualizado' => time(), 'tabla' => $tabla, 'partidos' => $partidos];
    guardar_ajuste('liga', $datos);

    // Logo de LaLiga (una vez) y escudos que falten
    $emblema = $st['competition']['emblem'] ?? null;
    if (is_string($emblema) && !archivo_logo_liga()) descargar_imagen($emblema, ruta_datos('escudos') . '/liga');
    descargar_escudos();
    return $datos;
}

// Para la página de LaLiga: refresca si toca, sin repetir intentos fallidos más de una vez por minuto.
// Si la API falla, se sigue mostrando lo último que se guardó.
function liga_al_dia(): ?array
{
    $d = datos_liga();
    if (!liga_caducada($d) || !api_token() || time() - (int) ajuste('liga_intento', 0) < 60) return $d;
    try {
        return actualizar_liga();
    } catch (Throwable $e) {
        error_log('Porra: LaLiga: ' . $e->getMessage());
        return $d;
    }
}

// Jornada a mostrar por defecto: la última con al menos la mitad de sus partidos empezados
// (así no cuentan los partidos sueltos adelantados, como los de la Supercopa)
function jornada_liga_actual(array $partidos): int
{
    $total = $empezados = [];
    foreach ($partidos as $p) {
        $total[$p['md']] = ($total[$p['md']] ?? 0) + 1;
        if ($p['inicio'] <= ahora() && $p['estado'] !== 'POSTPONED') $empezados[$p['md']] = ($empezados[$p['md']] ?? 0) + 1;
    }
    $md = 1;
    foreach ($empezados as $j => $n) if ($n * 2 >= $total[$j]) $md = max($md, $j);
    return $md;
}

/* ---------- Equipos fuera de la API: calendario de Marca ---------- */

// Una vez cada 6 horas; en día de partido, cada 30 minutos mientras falte el resultado
function marca_caducada(): bool
{
    if (!equipos_a_mano()) return false;
    $hace = time() - (int) ajuste('marca_fecha', 0);
    if ($hace > 6 * 3600) return true;
    return $hace > 1800 && q("SELECT 1 FROM calendario WHERE competicion = ? AND goles_local IS NULL AND inicio BETWEEN ? AND ?",
        [MARCA_COMP, date('Y-m-d H:i', strtotime('-12 hours')), date('Y-m-d H:i', strtotime('-150 minutes'))])->fetchColumn();
}

// Lee la página de calendario de Marca: fechas del JSON-LD ("Local - Visitante" → UTC, sin hora
// si aún no está fijada) y escudos y marcadores de la tabla. Guarda solo los partidos de los
// equipos a mano. Devuelve cuántos.
function actualizar_marca(): int
{
    [$codigo, , $html, $fallo] = http_get(cfg('calendario_marca'), ['User-Agent: Mozilla/5.0 (Porra)'], 20);
    if (!is_string($html) || $codigo !== 200) throw new RuntimeException("Marca ($codigo) $fallo");

    $fechas = [];
    if (preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m)) {
        foreach (json_decode($m[1], true) ?: [] as $ev) {
            if (isset($ev['name'], $ev['startDate'])) $fechas[html_entity_decode($ev['name'])] = $ev['startDate'];
        }
    }
    preg_match_all('#<td class="local">(.*?)</td>\s*<td class="resultado">(.*?)</td>\s*<td class="visitante">(.*?)</td>#s', $html, $filas, PREG_SET_ORDER);
    if (!$fechas || !$filas) throw new RuntimeException('No se encuentra el calendario en la página (¿han cambiado la web?)');

    $aMano = array_map('clave_equipo', equipos_a_mano());
    $acabado = date('Y-m-d H:i', strtotime('-150 minutes'));
    $n = 0;
    foreach ($filas as [, $tdLocal, $tdResultado, $tdVisitante]) {
        $l = equipo_marca($tdLocal);
        $v = equipo_marca($tdVisitante);
        if (!$l || !$v || !array_intersect([clave_equipo($l['nombre']), clave_equipo($v['nombre'])], $aMano)) continue;
        $fecha = $fechas["{$l['nombre']} - {$v['nombre']}"] ?? '';
        if (!preg_match('/^(\d{4}-\d{2}-\d{2})T(\d{2}:\d{2})?/', $fecha, $f)) continue;

        // Sin hora todavía: a las 12:00, para que el pronóstico no se quede abierto con el partido empezado
        $conHora = isset($f[2]) && $f[2] !== '';
        $inicio = $conHora ? utc_a_local("{$f[1]}T{$f[2]}:00Z") : "{$f[1]} 12:00";
        // La tabla también enseña el marcador de los que están en juego: solo vale con el partido acabado
        $gl = $gv = null;
        if (preg_match('#resultado-partido">\s*(\d{1,2})\s*-\s*(\d{1,2})\s*<#', $tdResultado, $g) && $inicio <= $acabado) {
            [$gl, $gv] = [(int) $g[1], (int) $g[2]];
        }

        insertar_calendario([
            'api_id' => -($l['id'] * 100000 + $v['id']), // cada cruce se juega una vez por temporada
            'competicion' => MARCA_COMP, 'jornada_api' => null, 'fase' => '', 'inicio' => $inicio,
            'estado' => $gl !== null ? 'FINISHED' : ($conHora ? 'TIMED' : 'SCHEDULED'),
            'local' => $l['nombre'], 'visitante' => $v['nombre'],
            'local_id' => MARCA_ESCUDO + $l['id'], 'visitante_id' => MARCA_ESCUDO + $v['id'],
            'goles_local' => $gl, 'goles_visitante' => $gv,
        ]);
        foreach ([$l, $v] as $e) {
            if ($e['escudo']) q('INSERT OR REPLACE INTO escudos_url (equipo_id, url) VALUES (?, ?)', [MARCA_ESCUDO + $e['id'], $e['escudo']]);
        }
        $n++;
    }
    guardar_ajuste('marca_fecha', time());
    return $n;
}

// Celda de equipo de la tabla de Marca → ['id', 'nombre', 'escudo'] o null
function equipo_marca(string $td): ?array
{
    if (!preg_match('#equipo_t(\d{1,5})">([^<]+)<#', $td, $m)) return null;
    $escudo = preg_match('#src="(https://objetos\.estaticos-marca\.com/iconos/[^"]+\.png)"#', $td, $i) ? $i[1] : null;
    return ['id' => (int) $m[1], 'nombre' => texto(html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'), 40), 'escudo' => $escudo];
}

// Jornada de LaLiga que se juega alrededor de esa fecha (la que más partidos tiene entre la víspera y dos días después)
function jornada_liga_de(string $inicio): ?int
{
    $dia = substr($inicio, 0, 10);
    $md = q("SELECT jornada_api FROM calendario WHERE competicion = 'PD' AND jornada_api IS NOT NULL AND inicio >= ? AND inicio < ?
             GROUP BY jornada_api ORDER BY COUNT(*) DESC LIMIT 1",
        [date('Y-m-d', strtotime("$dia -1 day")), date('Y-m-d', strtotime("$dia +3 days"))])->fetchColumn();
    return $md === false ? null : (int) $md;
}

// ¿Ya hay ese día un partido de un equipo a mano metido a mano (sin enlazar)? Así no se propone dos veces.
function ya_metido_a_mano(array $c): bool
{
    $aMano = array_map('clave_equipo', equipos_a_mano());
    $mismoDia = q('SELECT local, visitante FROM partidos WHERE substr(inicio, 1, 10) = ?', [substr($c['inicio'], 0, 10)])->fetchAll();
    foreach ($mismoDia as $p) {
        if (array_intersect([clave_equipo($p['local']), clave_equipo($p['visitante'])], $aMano)) return true;
    }
    return false;
}

/* ---------- Propuestas de jornada ---------- */

function equipos_laliga(): array
{
    return ajuste('equipos_pd', []);
}

function equipos_seguidos(): array
{
    $ids = ajuste('seguidos');
    if (is_array($ids)) return array_map('intval', $ids);
    // Por defecto: los cinco de siempre, buscados por nombre
    return array_map('intval', array_keys(array_intersect(equipos_laliga(), SEGUIDOS_POR_DEFECTO)));
}

function titulo_europa(array $fechas): string
{
    $meses = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
    $d1 = strtotime(min($fechas));
    $d2 = strtotime(max($fechas));
    $mes = $meses[(int) date('n', $d2) - 1];
    return date('Y-m-d', $d1) === date('Y-m-d', $d2)
        ? 'Europa ' . date('j', $d1) . " $mes"
        : 'Europa ' . date('j', $d1) . ' al ' . date('j', $d2) . " $mes";
}

// Agrupa los próximos partidos que encajan con las reglas y aún no están en ninguna jornada
function propuestas(): array
{
    $seguidos = array_flip(equipos_seguidos());
    $espanoles = equipos_laliga();
    $filas = q("SELECT * FROM calendario
                WHERE inicio > ? AND inicio <= ? AND estado IN ('SCHEDULED', 'TIMED')
                  AND api_id NOT IN (SELECT api_id FROM partidos WHERE api_id IS NOT NULL)
                  AND api_id NOT IN (SELECT api_id FROM descartados)
                ORDER BY inicio", [ahora(), date('Y-m-d H:i', strtotime('+' . DIAS_PROPUESTA . ' days'))])->fetchAll();

    $grupos = [];
    foreach ($filas as $c) {
        if ($c['competicion'] === 'PD' && (isset($seguidos[$c['local_id']]) || isset($seguidos[$c['visitante_id']]))) {
            $clave = 'PD-' . $c['jornada_api'];
            $grupos[$clave]['titulo'] = 'Jornada ' . $c['jornada_api'] . ' de Liga';
        } elseif ($c['competicion'] === 'CL' && (isset($espanoles[$c['local_id']]) || isset($espanoles[$c['visitante_id']]))) {
            $clave = 'CL-' . date('o-W', strtotime($c['inicio']));
        } elseif ($c['competicion'] === MARCA_COMP && ($md = jornada_liga_de($c['inicio'])) && !ya_metido_a_mano($c)) {
            // Cultural…: dentro de la jornada de Liga de ese fin de semana
            $clave = "PD-$md";
            $grupos[$clave]['titulo'] = "Jornada $md de Liga";
        } else {
            continue;
        }
        $grupos[$clave]['clave'] = $clave;
        $grupos[$clave]['partidos'][] = $c;
    }
    foreach ($grupos as &$g) {
        if (!isset($g['titulo'])) {
            // Si ya hay una jornada "Europa…" esa misma semana, se añade a ella
            $lunes = date('Y-m-d', strtotime('monday this week', strtotime($g['partidos'][0]['inicio'])));
            $g['titulo'] = q("SELECT j.titulo FROM jornadas j JOIN partidos p ON p.jornada_id = j.id
                              WHERE j.titulo LIKE 'Europa%' AND p.inicio >= ? AND p.inicio < ? LIMIT 1",
                    [$lunes, date('Y-m-d', strtotime("$lunes +7 days"))])->fetchColumn()
                ?: titulo_europa(array_column($g['partidos'], 'inicio'));
        }
        $g['existe'] = (bool) q('SELECT 1 FROM jornadas WHERE titulo = ?', [$g['titulo']])->fetchColumn();
    }
    return array_values($grupos);
}

// Crea la jornada (o añade a la que ya tenga ese título) con partidos del calendario
function crear_jornada_desde_calendario(string $titulo, array $apiIds): int
{
    $apiIds = array_values(array_unique(array_map('intval', $apiIds)));
    db()->beginTransaction();
    $jid = (int) q('SELECT id FROM jornadas WHERE titulo = ?', [$titulo])->fetchColumn();
    if (!$jid) {
        q('INSERT INTO jornadas (titulo, creada) VALUES (?, ?)', [$titulo, ahora()]);
        $jid = (int) db()->lastInsertId();
    }
    foreach ($apiIds as $aid) {
        $c = q('SELECT * FROM calendario WHERE api_id = ? AND api_id NOT IN (SELECT api_id FROM partidos WHERE api_id IS NOT NULL)', [$aid])->fetch();
        if (!$c) continue;
        q('INSERT INTO partidos (jornada_id, local, visitante, inicio, api_id, competicion, local_id, visitante_id)
           VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$jid, $c['local'], $c['visitante'], $c['inicio'], $c['api_id'], $c['competicion'], $c['local_id'], $c['visitante_id']]);
    }
    db()->commit();
    return $jid;
}

// Botón "Sincronizar" de los admins (panel y jornadas). Como mucho una vez por minuto
// para no gastar el cupo de la API. Devuelve [ok|espera|error, resultados nuevos].
function sincronizar_ahora(): array
{
    if (time() - (int) ajuste('ultima_sync', 0) < 60) return ['espera', 0];
    $contar = fn() => (int) q('SELECT COUNT(*) FROM partidos WHERE goles_local IS NOT NULL')->fetchColumn();
    $antes = $contar();
    try {
        sincronizar();
        return ['ok', $contar() - $antes];
    } catch (Throwable $e) {
        guardar_ajuste('ultimo_error', date('d/m H:i') . ' · ' . $e->getMessage());
        return ['error', 0];
    }
}

// Texto para el aviso tras sincronizar (se recalcula aquí: nada del mensaje viene de la URL)
function texto_sync(string $estado, int $nuevos): string
{
    return match ($estado) {
        'espera' => '⏳ Se acaba de sincronizar, espera un minuto',
        'error'  => '⚠️ Error al sincronizar (detalle en el panel)',
        default  => '🔄 Sincronizado · ' . ($nuevos === 1 ? '1 resultado nuevo' : "$nuevos resultados nuevos"),
    };
}

