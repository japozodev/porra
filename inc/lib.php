<?php
declare(strict_types=1);
// Si alguien abre este archivo directamente por URL: 404 (el servidor no aplica .htaccess a los .php)
if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(404);
    exit;
}

$CFG = require __DIR__ . '/config.php';
date_default_timezone_set($CFG['zona_horaria']);

function cfg(string $clave): mixed
{
    global $CFG;
    return $CFG[$clave];
}

function ruta_datos(string $archivo = ''): string
{
    $dir = cfg('datos');
    if (!is_dir($dir)) mkdir($dir, 0770, true);
    return $dir . ($archivo !== '' ? '/' . $archivo : '');
}

/* ---------- Blindaje de cada petición web ---------- */

function es_local(): bool
{
    $host = strtolower(preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? ''));
    $host = trim($host, '[]');
    if ($host === 'localhost') return true;
    // IP privada (probar desde el móvil en la wifi de casa)
    return filter_var($host, FILTER_VALIDATE_IP) !== false
        && filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
}

function es_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ($_SERVER['SERVER_PORT'] ?? '') === '443'
        || strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
}

function prohibido(string $msg = 'Petición no permitida'): never
{
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    exit($msg);
}

function blindar(): void
{
    if (PHP_SAPI === 'cli') return;

    // Errores: al log, nunca a la pantalla (salvo en local)
    error_reporting(E_ALL);
    ini_set('log_errors', '1');
    ini_set('display_errors', es_local() ? '1' : '0');
    set_exception_handler(function (Throwable $e) {
        error_log((string) $e);
        if (!headers_sent()) http_response_code(500);
        echo es_local() ? e((string) $e) : 'Algo ha fallado. Inténtalo otra vez.';
    });

    if (!es_https() && !es_local()) {
        header('Location: https://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'], true, 301);
        exit;
    }

    header_remove('X-Powered-By');
    header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self'; img-src 'self' data: blob:; "
        . "font-src 'self'; connect-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: same-origin');
    header('Cross-Origin-Opener-Policy: same-origin');
    header('Cross-Origin-Resource-Policy: same-origin');
    header('Permissions-Policy: geolocation=(), microphone=(), camera=(), payment=(), usb=()');
    header('X-Robots-Tag: noindex, nofollow');
    header('Cache-Control: no-store');
    if (es_https()) header('Strict-Transport-Security: max-age=31536000');

    // Los POST solo pueden venir de nuestra propia web
    if (es_post()) {
        $origen = $_SERVER['HTTP_ORIGIN'] ?? $_SERVER['HTTP_REFERER'] ?? null;
        if ($origen !== null) {
            $o = parse_url($origen);
            $hostOrigen = strtolower(($o['host'] ?? '') . (isset($o['port']) ? ':' . $o['port'] : ''));
            if ($hostOrigen !== strtolower($_SERVER['HTTP_HOST'] ?? '')) prohibido();
        }
    }
}

blindar();

/* ---------- Base de datos ---------- */

function db(): PDO
{
    static $pdo = null;
    if ($pdo) return $pdo;

    $ruta = ruta_datos('porra.sqlite');
    $nueva = !is_file($ruta);
    $pdo = new PDO('sqlite:' . $ruta, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA foreign_keys = ON');
    $pdo->exec('PRAGMA busy_timeout = 3000');
    if ($nueva) {
        @chmod($ruta, 0660);
        instalar($pdo);
    }
    migrar($pdo);
    return $pdo;
}

// Cambios de esquema incrementales (PRAGMA user_version guarda por dónde vamos)
function migrar(PDO $pdo): void
{
    $migraciones = [
        1 => 'ALTER TABLE usuarios ADD COLUMN avatar TEXT',
        2 => 'CREATE TABLE intentos (ip TEXT NOT NULL, usuario_id INTEGER, momento INTEGER NOT NULL);
              CREATE INDEX intentos_momento ON intentos(momento)',
        // 0 = jornada histórica ya incluida en los puntos iniciales: se ve pero no suma
        3 => 'ALTER TABLE jornadas ADD COLUMN cuenta INTEGER NOT NULL DEFAULT 1',
        4 => 'ALTER TABLE usuarios ADD COLUMN email TEXT',
        // Avisos ya enviados, para no mandar el mismo dos veces
        5 => 'CREATE TABLE avisos (usuario_id INTEGER NOT NULL, partido_id INTEGER NOT NULL,
              PRIMARY KEY (usuario_id, partido_id))',
        // Integración con football-data.org
        6 => 'ALTER TABLE partidos ADD COLUMN competicion TEXT;
              ALTER TABLE partidos ADD COLUMN local_id INTEGER;
              ALTER TABLE partidos ADD COLUMN visitante_id INTEGER;
              CREATE UNIQUE INDEX partidos_api ON partidos(api_id) WHERE api_id IS NOT NULL;
              CREATE TABLE calendario (
                  api_id INTEGER PRIMARY KEY, competicion TEXT NOT NULL, jornada_api INTEGER, fase TEXT,
                  inicio TEXT NOT NULL, estado TEXT NOT NULL,
                  local TEXT NOT NULL, visitante TEXT NOT NULL, local_id INTEGER, visitante_id INTEGER,
                  goles_local INTEGER, goles_visitante INTEGER, actualizado INTEGER NOT NULL);
              CREATE INDEX calendario_inicio ON calendario(inicio);
              CREATE TABLE escudos_url (equipo_id INTEGER PRIMARY KEY, url TEXT NOT NULL);
              CREATE TABLE descartados (api_id INTEGER PRIMARY KEY);
              CREATE TABLE ajustes (clave TEXT PRIMARY KEY, valor TEXT NOT NULL)',
        // Roles: los admins gestionan jornadas y resultados; el resto solo pronostica
        7 => function (PDO $pdo) {
            $pdo->exec('ALTER TABLE usuarios ADD COLUMN admin INTEGER NOT NULL DEFAULT 0');
            $pdo->exec('CREATE TABLE avisos_resultado (partido_id INTEGER PRIMARY KEY)');
            $st = $pdo->prepare('UPDATE usuarios SET admin = 1 WHERE nombre = ?');
            foreach (cfg('admins') as $nombre) $st->execute([$nombre]);
        },
        // Correo de resumen al terminar cada jornada (uno por jornada). Las que ya
        // terminaron hace días se dan por enviadas para no mandar correos viejos.
        8 => function (PDO $pdo) {
            $pdo->exec('CREATE TABLE resumenes (jornada_id INTEGER PRIMARY KEY, enviado INTEGER NOT NULL)');
            $pdo->prepare('INSERT INTO resumenes (jornada_id, enviado)
                           SELECT jornada_id, 0 FROM partidos GROUP BY jornada_id
                           HAVING SUM(goles_local IS NULL) = 0 AND MAX(inicio) < ?')
                ->execute([date('Y-m-d H:i', strtotime('-2 days'))]);
        },
        9 => "UPDATE usuarios SET nombre = 'JoseRa' WHERE nombre = 'Joserra'",
        // Cromos que ya ha sacado cada uno de su sobre
        10 => 'CREATE TABLE cromos (usuario_id INTEGER NOT NULL REFERENCES usuarios(id) ON DELETE CASCADE,
               numero INTEGER NOT NULL, abierto INTEGER NOT NULL, PRIMARY KEY (usuario_id, numero))',
        // Torneo de penaltis. tanda: 1 = cinco tiros, 2 = muerte súbita
        11 => 'ALTER TABLE usuarios ADD COLUMN tutorial_penaltis INTEGER NOT NULL DEFAULT 0;
               CREATE TABLE pen_duelos (
                   id INTEGER PRIMARY KEY, fase TEXT NOT NULL, dia TEXT NOT NULL,
                   a_id INTEGER REFERENCES usuarios(id), b_id INTEGER REFERENCES usuarios(id),
                   tanda INTEGER NOT NULL DEFAULT 1, goles_a INTEGER, goles_b INTEGER,
                   ganador_id INTEGER, motivo TEXT, resuelto INTEGER);
               CREATE TABLE pen_lanzamientos (
                   duelo_id INTEGER NOT NULL REFERENCES pen_duelos(id) ON DELETE CASCADE,
                   usuario_id INTEGER NOT NULL REFERENCES usuarios(id),
                   tipo TEXT NOT NULL, numero INTEGER NOT NULL, zona INTEGER NOT NULL, color TEXT, distancia REAL,
                   azar INTEGER NOT NULL DEFAULT 0, PRIMARY KEY (duelo_id, usuario_id, tipo, numero));
               CREATE TABLE pen_envios (duelo_id INTEGER NOT NULL REFERENCES pen_duelos(id) ON DELETE CASCADE,
                   usuario_id INTEGER NOT NULL, tanda INTEGER NOT NULL, mensaje TEXT, enviado INTEGER NOT NULL,
                   PRIMARY KEY (duelo_id, usuario_id, tanda));
               CREATE TABLE pen_vistos (duelo_id INTEGER NOT NULL REFERENCES pen_duelos(id) ON DELETE CASCADE,
                   usuario_id INTEGER NOT NULL, tanda INTEGER NOT NULL, PRIMARY KEY (duelo_id, usuario_id, tanda));
               CREATE TABLE pen_avisos (duelo_id INTEGER NOT NULL REFERENCES pen_duelos(id) ON DELETE CASCADE,
                   usuario_id INTEGER NOT NULL, tanda INTEGER NOT NULL, PRIMARY KEY (duelo_id, usuario_id, tanda))',
    ];
    $version = (int) $pdo->query('PRAGMA user_version')->fetchColumn();
    foreach ($migraciones as $v => $sql) {
        if ($v <= $version) continue;
        $sql instanceof Closure ? $sql($pdo) : $pdo->exec($sql);
        $pdo->exec("PRAGMA user_version = $v");
    }
}

function instalar(PDO $pdo): void
{
    $pdo->exec(<<<SQL
        CREATE TABLE usuarios (
            id INTEGER PRIMARY KEY,
            nombre TEXT NOT NULL UNIQUE,
            pass TEXT NOT NULL,              -- '' = sin contraseña: no puede entrar
            puntos_iniciales INTEGER NOT NULL DEFAULT 0,
            orden INTEGER NOT NULL DEFAULT 0
        );
        CREATE TABLE jornadas (
            id INTEGER PRIMARY KEY,
            titulo TEXT NOT NULL,
            creada TEXT NOT NULL
        );
        CREATE TABLE partidos (
            id INTEGER PRIMARY KEY,
            jornada_id INTEGER NOT NULL REFERENCES jornadas(id) ON DELETE CASCADE,
            local TEXT NOT NULL,
            visitante TEXT NOT NULL,
            inicio TEXT NOT NULL,            -- 'Y-m-d H:i' hora de Madrid
            goles_local INTEGER,
            goles_visitante INTEGER,
            api_id INTEGER                   -- para la automatización (fase 2)
        );
        CREATE INDEX partidos_jornada ON partidos(jornada_id);
        CREATE TABLE pronosticos (
            usuario_id INTEGER NOT NULL REFERENCES usuarios(id) ON DELETE CASCADE,
            partido_id INTEGER NOT NULL REFERENCES partidos(id) ON DELETE CASCADE,
            goles_local INTEGER NOT NULL,
            goles_visitante INTEGER NOT NULL,
            PRIMARY KEY (usuario_id, partido_id)
        );
    SQL);

    // Sin contraseña por defecto: nadie entra hasta ejecutar "php inc/admin.php claves"
    $st = $pdo->prepare("INSERT INTO usuarios (nombre, pass, puntos_iniciales, orden) VALUES (?, '', ?, ?)");
    $orden = 0;
    foreach (cfg('usuarios') as $nombre => $puntos) {
        $st->execute([$nombre, $puntos, $orden++]);
    }
}

function q(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}

/* ---------- Sesión (cookie firmada, sin sesiones PHP) ---------- */

const COOKIE = 'porra_sesion';

function secreto(): string
{
    static $s = null;
    if ($s) return $s;
    $f = ruta_datos('secret.key');
    if (!is_file($f)) {
        file_put_contents($f, bin2hex(random_bytes(32)), LOCK_EX);
        @chmod($f, 0600);
    }
    return $s = trim(file_get_contents($f));
}

function base_url(): string
{
    return rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/') . '/';
}

// Incluye el hash de la contraseña: al cambiarla se invalidan todas las sesiones viejas.
function firma(array $u): string
{
    return hash_hmac('sha256', 'sesion|' . $u['id'] . '|' . $u['pass'], secreto());
}

function opciones_cookie(int $expira): array
{
    return [
        'expires' => $expira,
        'path' => base_url(),
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => es_https(),
    ];
}

// Se renueva en cada visita: la contraseña solo se pide una vez por dispositivo.
function iniciar_sesion(array $u): void
{
    setcookie(COOKIE, $u['id'] . '.' . firma($u), opciones_cookie(time() + 400 * 86400));
}

function cerrar_sesion(): void
{
    setcookie(COOKIE, '', opciones_cookie(time() - 3600));
}

function usuario(): ?array
{
    static $u = false;
    if ($u !== false) return $u;
    $u = null;
    $cookie = $_COOKIE[COOKIE] ?? '';
    if (!is_string($cookie) || strlen($cookie) > 100) return null;
    [$id, $mac] = array_pad(explode('.', $cookie, 2), 2, '');
    if (ctype_digit($id)) {
        $fila = q('SELECT * FROM usuarios WHERE id = ?', [(int) $id])->fetch();
        if ($fila && $fila['pass'] !== '' && hash_equals(firma($fila), $mac)) $u = $fila;
    }
    return $u;
}

function requiere_login(): array
{
    $u = usuario() ?? redirigir('login.php');
    if (!headers_sent()) iniciar_sesion($u);
    if (es_post()) comprobar_csrf();
    return $u;
}

function es_admin(?array $u): bool
{
    return $u !== null && !empty($u['admin']);
}

// ¿Hay API key? (sin cargar todo futbol.php)
function api_token_existe(): bool
{
    return is_file(ruta_datos('football-data.token'));
}

// Competición de los partidos de esos equipos leídos de Marca (ver futbol.php)
const MARCA_COMP = 'PF';

// Equipos cuyos partidos no da la API gratuita: salen de Marca o se meten a mano
function equipos_a_mano(): array
{
    return ajuste('equipos_a_mano', ['Cultural Leonesa']);
}

// "Pozo o Carlos": para los textos que dicen quién pone los resultados
function nombres_admins(): string
{
    $n = q('SELECT nombre FROM usuarios WHERE admin = 1 ORDER BY orden')->fetchAll(PDO::FETCH_COLUMN);
    return count($n) > 1 ? implode(', ', array_slice($n, 0, -1)) . ' o ' . end($n) : ($n[0] ?? 'un administrador');
}

// Partidos que acabaron (≈2 h desde el inicio) y siguen sin resultado
function resultados_pendientes(): array
{
    return q('SELECT p.*, j.titulo FROM partidos p JOIN jornadas j ON j.id = p.jornada_id
              WHERE p.goles_local IS NULL AND p.inicio <= ? AND p.inicio >= ?
              ORDER BY p.inicio', [date('Y-m-d H:i', strtotime('-135 minutes')), date('Y-m-d H:i', strtotime('-30 days'))])->fetchAll();
}

// Páginas de gestión: solo Pozo y Carlos (o quien tenga el rol). Bloqueado en el servidor.
function requiere_admin(): array
{
    $u = requiere_login();
    if (!es_admin($u)) prohibido('Solo los administradores pueden entrar aquí');
    return $u;
}

/* ---------- CSRF (token sin estado, ligado a la sesión) ---------- */

function token_csrf(): string
{
    $u = usuario();
    return hash_hmac('sha256', 'csrf|' . ($u ? firma($u) : 'anonimo'), secreto());
}

function campo_csrf(): string
{
    return '<input type="hidden" name="csrf" value="' . token_csrf() . '">';
}

function comprobar_csrf(): void
{
    $t = $_POST['csrf'] ?? '';
    if (!is_string($t) || !hash_equals(token_csrf(), $t)) prohibido('Sesión caducada: recarga la página');
}

/* ---------- Límite de intentos de login ---------- */

const MAX_FALLOS_IP = 5;        // por IP en la ventana
const MAX_FALLOS_USUARIO = 10;  // por usuario, desde cualquier IP
const VENTANA_FALLOS = 900;     // 15 minutos

function ip_hash(): string
{
    return hash_hmac('sha256', $_SERVER['REMOTE_ADDR'] ?? '', secreto());
}

function login_bloqueado(int $uid): bool
{
    $desde = time() - VENTANA_FALLOS;
    q('DELETE FROM intentos WHERE momento < ?', [$desde]);
    $porIp = (int) q('SELECT COUNT(*) FROM intentos WHERE ip = ? AND momento >= ?', [ip_hash(), $desde])->fetchColumn();
    $porUsuario = (int) q('SELECT COUNT(*) FROM intentos WHERE usuario_id = ? AND momento >= ?', [$uid, $desde])->fetchColumn();
    return $porIp >= MAX_FALLOS_IP || $porUsuario >= MAX_FALLOS_USUARIO;
}

function registrar_fallo(int $uid): void
{
    q('INSERT INTO intentos (ip, usuario_id, momento) VALUES (?, ?, ?)', [ip_hash(), $uid, time()]);
}

/* ---------- Utilidades ---------- */

function redirigir(string $url): never
{
    header('Location: ' . $url);
    exit;
}

function e(mixed $s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function es_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

// Lee un campo POST como texto limpio y recortado
function post_texto(string $campo, int $max): string
{
    $v = $_POST[$campo] ?? '';
    return is_string($v) ? texto($v, $max) : '';
}

function texto(mixed $v, int $max): string
{
    if (!is_string($v)) return '';
    $v = trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $v) ?? '');
    return mb_substr($v, 0, $max);
}

function post_array(string $campo): array
{
    $v = $_POST[$campo] ?? [];
    return is_array($v) ? $v : [];
}

function goles(mixed $s): ?int
{
    if (!is_string($s)) return null;
    $s = trim($s);
    return ($s !== '' && strlen($s) <= 2 && ctype_digit($s)) ? (int) $s : null;
}

function ahora(): string
{
    return date('Y-m-d H:i');
}

function empezado(array $p): bool
{
    return $p['inicio'] <= ahora();
}

function tiene_resultado(array $p): bool
{
    return $p['goles_local'] !== null && $p['goles_visitante'] !== null;
}

function acierto(array $p, ?array $pr): bool
{
    return $pr && tiene_resultado($p)
        && (int) $pr['goles_local'] === (int) $p['goles_local']
        && (int) $pr['goles_visitante'] === (int) $p['goles_visitante'];
}

function fecha_corta(string $f): string
{
    $t = strtotime($f);
    $dias = ['Dom', 'Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb'];
    return $dias[(int) date('w', $t)] . ' ' . date('j/n', $t);
}

// Color fijo por nombre: 12 tonos como clases (sin estilos inline, por la CSP)
function tono(string $s): string
{
    return 'h' . (crc32(mb_strtolower($s)) % 12);
}

// $u: 'id', 'nombre' y opcionalmente 'avatar' (versión de la foto)
function avatar(array $u, string $clase = ''): string
{
    if (!empty($u['avatar'])) {
        $src = 'avatar.php?u=' . (int) $u['id'] . '&v=' . (int) $u['avatar'];
        return '<img class="av ' . $clase . '" src="' . e($src) . '" alt="' . e($u['nombre']) . '" loading="lazy">';
    }
    return '<span class="av ' . tono($u['nombre']) . ' ' . $clase . '">' . e(mb_substr($u['nombre'], 0, 1)) . '</span>';
}

// Escudo real (descargado de la API y servido por escudo.php) o, si no hay, uno genérico
// con las tres primeras letras y un color fijo por equipo.
function escudo(string $equipo, mixed $id = null): string
{
    $id = $id ?: id_equipo($equipo); // partidos a mano o sin enlazar: se busca por nombre
    if ($id && archivo_escudo((int) $id)) {
        return '<img class="escudo real" src="escudo.php?t=' . (int) $id . '" alt="" loading="lazy">';
    }
    $sin_tildes = strtr($equipo, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'ñ' => 'n', 'Ñ' => 'N']);
    $letras = strtoupper(substr(preg_replace('/[^a-z]/i', '', $sin_tildes), 0, 3));
    return '<span class="escudo ' . tono($equipo) . '">' . e($letras) . '</span>';
}

// Id de football-data.org de un equipo por su nombre ("Real Madrid", "Atlético"…), usando los
// equipos de LaLiga y los del calendario. null si no se conoce (Cultural, Europa League…).
function id_equipo(string $nombre): ?int
{
    static $mapa = null;
    $clave = fn(string $n) => preg_replace('/[^a-z0-9]/', '', strtr(mb_strtolower($n),
        ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n', 'ç' => 'c', 'ø' => 'o', 'ö' => 'o']));
    if ($mapa === null) {
        $mapa = [];
        $filas = q('SELECT local AS n, local_id AS id FROM calendario WHERE local_id IS NOT NULL
                    UNION SELECT visitante, visitante_id FROM calendario WHERE visitante_id IS NOT NULL')->fetchAll();
        foreach ($filas as $f) $mapa[$clave($f['n'])] = (int) $f['id'];
        foreach (ajuste('equipos_pd', []) as $id => $n) $mapa[$clave($n)] = (int) $id; // LaLiga manda
    }
    return $mapa[$clave($nombre)] ?? null;
}

function archivo_logo_liga(): ?string
{
    foreach (['png', 'svg'] as $ext) {
        $f = ruta_datos('escudos') . "/liga.$ext";
        if (is_file($f)) return $f;
    }
    return null;
}

function archivo_escudo(int $id): ?string
{
    foreach (['png', 'svg'] as $ext) {
        $f = ruta_datos('escudos') . "/$id.$ext";
        if (is_file($f)) return $f;
    }
    return null;
}

/* ---------- Ajustes (clave → JSON) ---------- */

function ajuste(string $clave, mixed $defecto = null): mixed
{
    $v = q('SELECT valor FROM ajustes WHERE clave = ?', [$clave])->fetchColumn();
    return $v === false ? $defecto : json_decode($v, true);
}

function guardar_ajuste(string $clave, mixed $valor): void
{
    q('INSERT INTO ajustes (clave, valor) VALUES (?, ?) ON CONFLICT (clave) DO UPDATE SET valor = excluded.valor',
        [$clave, json_encode($valor, JSON_UNESCAPED_UNICODE)]);
}

/* ---------- Consultas de la porra ---------- */

function usuarios(): array
{
    return q('SELECT id, nombre, avatar FROM usuarios ORDER BY orden, id')->fetchAll();
}

const MAX_JORNADAS_INICIO = 5;

// Una jornada está "viva" mientras le falte algún resultado (o no tenga partidos) y hasta
// un día después de su último partido. Las demás, y las importadas del Keep, son histórico.
function sql_jornadas(bool $vivas): string
{
    return 'SELECT j.*, MIN(p.inicio) AS desde, MAX(p.inicio) AS hasta
            FROM jornadas j LEFT JOIN partidos p ON p.jornada_id = j.id
            GROUP BY j.id
            HAVING ' . ($vivas ? '' : 'NOT ') . '(j.cuenta = 1 AND (COUNT(p.id) = 0
                   OR SUM(p.goles_local IS NULL OR p.goles_visitante IS NULL) > 0 OR MAX(p.inicio) >= :corte))';
}

// Inicio: las vivas, de la más cercana a la más lejana (como mucho 5, Liga y Europa juntas)
function jornadas_vivas(int $limite = MAX_JORNADAS_INICIO): array
{
    $sql = sql_jornadas(true) . ' ORDER BY COALESCE(MIN(p.inicio), j.creada), j.id LIMIT ' . (int) $limite;
    return con_partidos(q($sql, ['corte' => date('Y-m-d H:i', strtotime('-1 day'))])->fetchAll());
}

// Histórico: las terminadas, de la más reciente a la más antigua
function jornadas_historico(): array
{
    $sql = sql_jornadas(false) . ' ORDER BY MIN(p.inicio) DESC, j.id DESC';
    return con_partidos(q($sql, ['corte' => date('Y-m-d H:i', strtotime('-1 day'))])->fetchAll());
}

function jornada(int $id): ?array
{
    $j = q('SELECT * FROM jornadas WHERE id = ?', [$id])->fetch();
    return $j ? con_partidos([$j])[0] : null;
}

// Añade a cada jornada sus partidos, y a cada partido sus pronósticos por usuario_id.
function con_partidos(array $jornadas): array
{
    if (!$jornadas) return [];
    $ids = implode(',', array_map('intval', array_column($jornadas, 'id')));
    $partidos = q("SELECT * FROM partidos WHERE jornada_id IN ($ids) ORDER BY inicio, id")->fetchAll();

    $pron = [];
    if ($partidos) {
        $pids = implode(',', array_map('intval', array_column($partidos, 'id')));
        foreach (q("SELECT * FROM pronosticos WHERE partido_id IN ($pids)") as $r) {
            $pron[$r['partido_id']][$r['usuario_id']] = $r;
        }
    }

    $porJornada = [];
    foreach ($partidos as $p) {
        $p['pronosticos'] = $pron[$p['id']] ?? [];
        $porJornada[$p['jornada_id']][] = $p;
    }
    foreach ($jornadas as &$j) $j['partidos'] = $porJornada[$j['id']] ?? [];
    return $jornadas;
}

function estado_jornada(array $j): array
{
    $ps = $j['partidos'];
    if (!$ps) return ['vacia', 'Sin partidos'];
    if (!$j['cuenta']) return ['historica', 'Histórica'];
    if (count(array_filter($ps, 'tiene_resultado')) === count($ps)) {
        $n = aciertos_jornada($j);
        return ['terminada', '🎯 ' . ($n === 1 ? '1 acierto' : "$n aciertos")];
    }
    if (array_filter($ps, 'empezado')) return ['en-juego', 'En juego'];
    return ['abierta', 'Abierta'];
}

// Total de resultados acertados en la jornada, sumando los de todos
function aciertos_jornada(array $j): int
{
    $n = 0;
    foreach ($j['partidos'] as $p) {
        foreach ($p['pronosticos'] as $pr) $n += acierto($p, $pr) ? 1 : 0;
    }
    return $n;
}

// Aciertos de cada usuario en jornadas que puntúan (los puntos del Keep no tienen detalle)
function aciertos_por_usuario(): array
{
    $filas = q('SELECT pr.usuario_id, j.titulo, p.local, p.visitante, p.goles_local, p.goles_visitante, p.inicio
                FROM pronosticos pr
                JOIN partidos p ON p.id = pr.partido_id
                     AND p.goles_local = pr.goles_local AND p.goles_visitante = pr.goles_visitante
                JOIN jornadas j ON j.id = p.jornada_id AND j.cuenta = 1
                ORDER BY p.inicio DESC')->fetchAll();
    $por = [];
    foreach ($filas as $f) $por[$f['usuario_id']][] = $f;
    return $por;
}

// Partidos aún abiertos en los que el usuario no ha pronosticado.
function pendientes(array $j, int $uid): int
{
    return count(array_filter($j['partidos'], fn($p) => !empezado($p) && !isset($p['pronosticos'][$uid])));
}

function clasificacion(): array
{
    $filas = q('SELECT u.id, u.nombre, u.avatar, u.puntos_iniciales, u.puntos_iniciales + COUNT(p.id) AS puntos
                FROM usuarios u
                LEFT JOIN pronosticos pr ON pr.usuario_id = u.id
                LEFT JOIN partidos p ON p.id = pr.partido_id
                     AND p.goles_local = pr.goles_local AND p.goles_visitante = pr.goles_visitante
                     AND p.jornada_id IN (SELECT id FROM jornadas WHERE cuenta = 1)
                GROUP BY u.id
                ORDER BY puntos DESC, u.orden')->fetchAll();

    // Puntos ganados en la última jornada con algún resultado (el "+2" del Keep)
    $ultima = q('SELECT p.jornada_id FROM partidos p JOIN jornadas j ON j.id = p.jornada_id
                 WHERE j.cuenta = 1 AND p.goles_local IS NOT NULL ORDER BY p.inicio DESC LIMIT 1')->fetchColumn();
    $recientes = [];
    if ($ultima) {
        $st = q('SELECT pr.usuario_id, COUNT(*) AS n FROM pronosticos pr
                 JOIN partidos p ON p.id = pr.partido_id
                 WHERE p.jornada_id = ? AND p.goles_local = pr.goles_local AND p.goles_visitante = pr.goles_visitante
                 GROUP BY pr.usuario_id', [$ultima]);
        foreach ($st as $r) $recientes[$r['usuario_id']] = (int) $r['n'];
    }

    $pos = 0;
    $anterior = null;
    foreach ($filas as $i => &$f) {
        if ($f['puntos'] !== $anterior) $pos = $i + 1; // empates comparten posición
        $anterior = $f['puntos'];
        $f['pos'] = $pos;
        $f['ultima'] = $recientes[$f['id']] ?? 0;
    }
    return $filas;
}

function equipos_conocidos(): array
{
    return q('SELECT local AS e FROM partidos UNION SELECT visitante FROM partidos ORDER BY e')->fetchAll(PDO::FETCH_COLUMN);
}

/* ---------- Layout ---------- */

// Tarjeta resumen de una jornada (inicio e histórico)
function tarjeta_jornada(array $j, array $u, array $usuarios): void
{
    [$clase, $texto] = estado_jornada($j);
    $faltan = pendientes($j, $u['id']); ?>
    <a class="card jornada <?= $clase ?>" href="jornada.php?id=<?= $j['id'] ?>">
        <header>
            <h3><?= e($j['titulo']) ?></h3>
            <span class="chip <?= $clase ?>"><?= e($texto) ?></span>
        </header>
        <?php if ($faltan): ?>
            <div class="aviso">⚠️ Te falta pronosticar <?= $faltan === 1 ? '1 partido' : "$faltan partidos" ?></div>
        <?php endif ?>
        <?php foreach ($j['partidos'] as $p): ?>
            <div class="mini">
                <div class="mini-partido">
                    <span class="lado"><?= escudo($p['local'], $p['local_id']) ?><span><?= e($p['local']) ?></span></span>
                    <span class="marca">
                        <b class="<?= tiene_resultado($p) ? 'final' : '' ?>"><?= tiene_resultado($p) ? $p['goles_local'] . '-' . $p['goles_visitante'] : date('H:i', strtotime($p['inicio'])) ?></b>
                        <small><?= e(fecha_corta($p['inicio'])) ?></small>
                    </span>
                    <span class="lado der"><span><?= e($p['visitante']) ?></span><?= escudo($p['visitante'], $p['visitante_id']) ?></span>
                </div>
                <div class="mini-pron">
                    <?php foreach ($usuarios as $us):
                        $pr = $p['pronosticos'][$us['id']] ?? null; ?>
                        <span class="<?= acierto($p, $pr) ? 'acierto' : '' ?> <?= $pr ? '' : 'falta' ?>" title="<?= e($us['nombre']) ?>">
                            <?= avatar($us, 'xs') ?>
                            <?= e($us['nombre']) ?>
                            <b><?= $pr ? $pr['goles_local'] . '-' . $pr['goles_visitante'] : '–' ?></b>
                        </span>
                    <?php endforeach ?>
                </div>
            </div>
        <?php endforeach ?>
    </a>
<?php }

function version_asset(string $ruta): string
{
    return $ruta . '?v=' . filemtime(dirname(__DIR__) . '/' . $ruta);
}

function cabecera(string $titulo, ?array $u = null): void
{ ?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#0b1a12">
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="same-origin">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <title><?= e($titulo) ?> · Porra</title>
    <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>⚽</text></svg>">
    <link rel="stylesheet" href="<?= version_asset('assets/estilo.css') ?>">
</head>
<body>
<header class="top">
    <div class="wrap top-in">
        <div class="marca-top">
            <a class="logo" href="./"><span class="balon">⚽</span><span>PORRA</span></a>
            <?php if ($u): ?>
                <a class="logo-liga" href="liga.php" title="LaLiga: clasificación y resultados" aria-label="LaLiga: clasificación y resultados">
                    <?php if (archivo_logo_liga()): ?><img src="escudo.php?liga" alt=""><?php else: ?><span>LaLiga</span><?php endif ?>
                </a>
            <?php endif ?>
        </div>
        <?php if ($u): ?>
            <nav>
                <?php if (es_admin($u)): ?>
                    <a class="nuevo" href="panel.php" title="Panel de administración" aria-label="Panel de administración">+</a>
                <?php endif ?>
                <a class="yo" href="perfil.php" title="Mi perfil"><?= avatar($u) ?></a>
            </nav>
        <?php endif ?>
    </div>
</header>
<main class="wrap">
<?php }

function pie(): void
{
    $frases = [
        'Desarrollado por el que nunca da un cambio',
        'Desarrollado por el que no sabe lo que es un banquillo',
        'Desarrollado por un defensa leñero',
        'Desarrollado por el primo de Oliver y Benji',
    ]; ?>
</main>
<footer class="pie">
    <span id="firma" data-frases="<?= e(json_encode($frases, JSON_UNESCAPED_UNICODE)) ?>"><?= e($frases[0]) ?></span>
</footer>
<script src="<?= version_asset('assets/app.js') ?>"></script>
</body>
</html>
<?php }
