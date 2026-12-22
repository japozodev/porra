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

function dialogo_sobre(int $n): void
{ ?>
    <dialog class="sobre-dialogo" id="sobre" data-cromo="<?= $n ?>" data-csrf="<?= token_csrf() ?>" aria-labelledby="sobre-titulo">
        <header>
            <h1 id="sobre-titulo" tabindex="-1" autofocus>Te ha tocado un nuevo sobre de cromos</h1>
            <p id="sobre-pista" role="status">
                <span class="con-dedos">Pon dos dedos en la pantalla y sepáralos para rasgarlo</span>
                <span class="con-raton">Haz clic en el sobre para rasgarlo</span>
            </p>
        </header>
        <div class="sobre">
            <div class="sobre-fondo"></div>
            <div class="sobre-cromo"><?php cromo($n) ?></div>
            <div class="sobre-papel sobre-cuerpo" aria-hidden="true">
                <span class="sobre-balon">⚽</span>
                <b>PORRA</b>
                <span class="sobre-lema">Leyendas del fútbol</span>
                <small>Contiene 1 cromo</small>
            </div>
            <div class="sobre-papel sobre-tira"></div>
            <button type="button" class="sobre-abrir" aria-label="Abrir el sobre"></button>
        </div>
        <footer><a class="btn" href="album.php">Ver mi álbum</a></footer>
        <form method="dialog"><button class="sobre-cerrar" aria-label="Cerrar">✕</button></form>
    </dialog>
    <script src="<?= version_asset('assets/sobre.js') ?>" defer></script>
<?php }
