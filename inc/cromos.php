<?php
// Si alguien abre este archivo directamente por URL: 404 (el servidor no aplica .htaccess a los .php)
if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(404);
    exit;
}

// Cada foto cromos/N.jpg de la carpeta de datos es el cromo nº N: subirla reparte un sobre a todos

const HUECOS_ALBUM = 6; // huecos que enseña el álbum como mínimo

function archivo_cromo(int $n): string
{
    return ruta_datos('cromos') . "/$n.jpg";
}

// Números de los cromos publicados, en orden
function cromos_publicados(): array
{
    $nombres = array_map(fn($f) => basename($f, '.jpg'), glob(ruta_datos('cromos') . '/*.jpg') ?: []);
    $numeros = array_map('intval', array_filter($nombres, fn($n) => ctype_digit($n) && $n > 0));
    sort($numeros);
    return $numeros;
}

function cromos_abiertos(int $uid): array
{
    return q('SELECT numero FROM cromos WHERE usuario_id = ?', [$uid])->fetchAll(PDO::FETCH_COLUMN);
}

// El cromo más antiguo que le queda por abrir
function sobre_pendiente(int $uid): ?int
{
    return array_values(array_diff(cromos_publicados(), cromos_abiertos($uid)))[0] ?? null;
}

function abrir_cromo(int $uid, int $n): void
{
    q('INSERT OR IGNORE INTO cromos (usuario_id, numero, abierto) VALUES (?, ?, ?)', [$uid, $n, time()]);
}

function cromo(int $n): void
{ ?>
    <figure class="cromo">
        <img src="cromo.php?n=<?= $n ?>&amp;v=<?= filemtime(archivo_cromo($n)) ?>" alt="Foto del cromo nº <?= $n ?>">
        <figcaption><b><?= $n ?></b><span>Leyendas de la porra</span></figcaption>
    </figure>
<?php }

/* ---------- Cromo del campeón: solo hay uno y es suyo ---------- */

const CAPAS_CAMPEON = ['copa' => ['copa.webp', 'image/webp'], 'fondo' => ['fondo.jpg', 'image/jpeg']];

function archivo_campeon(string $capa): string
{
    return ruta_datos('cromos') . '/campeon/' . CAPAS_CAMPEON[$capa][0];
}

function hay_cromo_campeon(): bool
{
    return is_file(archivo_campeon('copa')) && is_file(archivo_campeon('fondo'));
}

// Durante un mes lo ven todos en la clasificación; los finalistas, después de ver la repetición
function campeon_a_la_vista(int $uid): ?array
{
    $c = hay_cromo_campeon() ? pen_campeon() : null;
    return $c && time() < strtotime('+1 month', $c['campeon_desde']) && !pen_sin_ver($uid) ? $c : null;
}

function trofeo_a_la_vista(int $uid): ?array
{
    return pen_a_la_vista() ? campeon_a_la_vista($uid) : null;
}

function puede_ver_campeon(int $uid): bool
{
    return campeon_a_la_vista($uid) || (hay_cromo_campeon() && (pen_campeon()['id'] ?? null) === $uid);
}

function capa_campeon(string $capa, string $clase): void
{ ?>
    <img class="<?= $clase ?>" src="cromo.php?campeon=<?= $capa ?>&amp;v=<?= filemtime(archivo_campeon($capa)) ?>" alt="">
<?php }

function cromo_campeon(array $c): void
{ ?>
    <figure class="holo" role="img" aria-label="Cromo holográfico de <?= e($c['nombre']) ?>, campeón del torneo de penaltis">
        <div class="holo-carta">
            <div class="holo-escena">
                <?php capa_campeon('fondo', 'holo-fondo') ?>
                <div class="holo-arcoiris"></div>
                <?php capa_campeon('copa', 'holo-copa') ?>
                <div class="holo-lamina"></div>
                <div class="holo-chispas"></div>
                <span class="holo-unico">1 de 1</span>
                <figcaption><b><?= e($c['nombre']) ?></b><span>Campeón de penaltis <?= date('Y', $c['campeon_desde']) ?></span></figcaption>
                <div class="holo-luz"></div>
            </div>
        </div>
    </figure>
<?php }

function ventana_campeon(array $c): void
{ ?>
    <div class="cromo-pop" id="campeon" popover>
        <?php cromo_campeon($c) ?>
        <button type="button" class="btn btn-ghost" popovertarget="campeon" popovertargetaction="hide">Cerrar</button>
    </div>
    <?php recursos_holo();
}

function recursos_holo(): void
{ ?>
    <link rel="stylesheet" href="<?= version_asset('assets/holo.css') ?>">
    <script src="<?= version_asset('assets/holo.js') ?>" defer></script>
<?php }

/* ---------- Sobre ---------- */

function sobre_cromo(int $n): void
{
    dialogo_sobre([
        'datos' => ['cromo' => $n, 'csrf' => token_csrf(), 'titulo' => '¡Cromo nuevo!', 'pista' => 'Ya lo tienes pegado en tu álbum'],
        'titulo' => 'Te ha tocado un nuevo sobre de cromos',
        'contenido' => fn() => cromo($n),
        'papel' => ['⚽', 'PORRA', 'Leyendas del fútbol', 'Contiene 1 cromo'],
        'salida' => ['album.php', 'Ver mi álbum'],
    ]);
}

// El campeón rasga su sobre; a los demás se les abre solo
function sobre_trofeo(array $c, int $uid): void
{
    $suyo = $c['id'] === $uid;
    recursos_holo();
    dialogo_sobre([
        'clase' => 'sobre-oro',
        'solo' => !$suyo,
        'datos' => $suyo
            ? ['titulo' => '¡La copa es tuya!', 'pista' => 'Solo hay una y ya está en tu álbum']
            : ['titulo' => "¡{$c['nombre']}, campeón!", 'pista' => 'Solo hay un cromo como este y es suyo'],
        'titulo' => $suyo ? '¡Has ganado el torneo de penaltis!' : 'Entrega del trofeo',
        'aviso' => "{$c['nombre']} abre el sobre del campeón",
        'contenido' => fn() => cromo_campeon($c),
        'papel' => ['🏆', 'CAMPEÓN', 'Torneo de penaltis', 'Contiene 1 copa'],
        'salida' => $suyo ? ['album.php', 'Ver mi álbum'] : ['penaltis.php', 'Ver el torneo'],
    ]);
}

function dialogo_sobre(array $s): void
{
    $solo = $s['solo'] ?? false;
    [$icono, $marca, $lema, $nota] = $s['papel']; ?>
    <dialog class="sobre-dialogo <?= $s['clase'] ?? '' ?>" id="sobre" <?php foreach ($s['datos'] as $dato => $valor) echo "data-$dato=\"" . e((string) $valor) . '" ' ?>aria-labelledby="sobre-titulo">
        <header>
            <h1 id="sobre-titulo" tabindex="-1" autofocus><?= e($s['titulo']) ?></h1>
            <p id="sobre-pista" role="status">
                <?php if ($solo): ?>
                    <?= e($s['aviso']) ?>
                <?php else: ?>
                    <span class="con-dedos">Pon dos dedos en la pantalla y sepáralos para rasgarlo</span>
                    <span class="con-raton">Haz clic en el sobre para rasgarlo</span>
                <?php endif ?>
            </p>
        </header>
        <div class="sobre">
            <div class="sobre-fondo"></div>
            <div class="sobre-cromo"><?php $s['contenido']() ?></div>
            <div class="sobre-papel sobre-cuerpo" aria-hidden="true">
                <span class="sobre-balon"><?= $icono ?></span>
                <b><?= $marca ?></b>
                <span class="sobre-lema"><?= $lema ?></span>
                <small><?= $nota ?></small>
            </div>
            <div class="sobre-papel sobre-tira"></div>
            <?php if (!$solo): ?><button type="button" class="sobre-abrir" aria-label="Abrir el sobre"></button><?php endif ?>
        </div>
        <footer><a class="btn" href="<?= $s['salida'][0] ?>"><?= $s['salida'][1] ?></a></footer>
        <form method="dialog"><button class="sobre-cerrar" aria-label="Cerrar">✕</button></form>
    </dialog>
    <script src="<?= version_asset('assets/sobre.js') ?>" defer></script>
<?php }
