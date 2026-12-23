<?php
require __DIR__ . '/inc/lib.php';
require __DIR__ . '/inc/penaltis.php';
require __DIR__ . '/inc/cromos.php';

$u = requiere_login();
$publicados = cromos_publicados();
$abiertos = cromos_abiertos($u['id']);
$huecos = max(HUECOS_ALBUM, ...$publicados);
$campeon = pen_sin_ver($u['id']) ? null : pen_campeon();
$esCampeon = ($campeon['id'] ?? null) === $u['id'];

cabecera('Álbum de cromos', $u);
?>
<div class="cabeza">
    <a class="volver" href="perfil.php">← Mi perfil</a>
    <h1>Álbum de cromos</h1>
    <p class="pista"><?= count($abiertos) === 1 ? 'Tienes 1 cromo' : 'Tienes ' . count($abiertos) . ' cromos' ?>. De vez en cuando cae un sobre nuevo.</p>
</div>

<ol class="album">
    <?php if (hay_cromo_campeon()): ?>
        <li>
            <?php if ($esCampeon): ?>
                <button type="button" class="ver-cromo" popovertarget="campeon"><?php cromo_campeon($campeon) ?></button>
            <?php else: ?>
                <div class="hueco"><b>🏆</b><span><?= $campeon ? 'Lo tiene ' . e($campeon['nombre']) : 'Solo para el campeón' ?></span></div>
            <?php endif ?>
        </li>
    <?php endif ?>
    <?php for ($n = 1; $n <= $huecos; $n++): ?>
        <li>
            <?php if (!in_array($n, $publicados, true)): ?>
                <div class="hueco"><b><?= $n ?></b></div>
            <?php elseif (in_array($n, $abiertos, true)): ?>
                <button type="button" class="ver-cromo" popovertarget="cromo-<?= $n ?>"><?php cromo($n) ?></button>
                <div class="cromo-pop" id="cromo-<?= $n ?>" popover>
                    <?php cromo($n) ?>
                    <button type="button" class="btn btn-ghost" popovertarget="cromo-<?= $n ?>" popovertargetaction="hide">Cerrar</button>
                </div>
            <?php else: ?>
                <a class="hueco cerrado" href="./"><b><?= $n ?></b><span>Sobre sin abrir</span></a>
            <?php endif ?>
        </li>
    <?php endfor ?>
</ol>
<?php if ($esCampeon && hay_cromo_campeon()) ventana_campeon($campeon) ?>
<?php pie();
