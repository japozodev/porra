<?php
require __DIR__ . '/inc/futbol.php';
require __DIR__ . '/inc/navidad.php';
require __DIR__ . '/inc/cromos.php';

$u = requiere_login();
$jornadas = jornadas_vivas();
$usuarios = usuarios();
$medallas = [1 => 'oro', 2 => 'plata', 3 => 'bronce'];
$propuestas = es_admin($u) && api_token() ? propuestas() : [];
$aciertos = aciertos_por_usuario();
$sobre = sobre_pendiente($u['id']);

cabecera('Inicio', $u);
?>
<?php if ($propuestas): ?>
    <a class="banner" href="panel.php">
        <span>📢</span>
        <span><b><?= e(implode(' · ', array_column($propuestas, 'titulo'))) ?></b>
        <small><?= count($propuestas) === 1 ? 'Lista para crear' : 'Listas para crear' ?> · toca para verla</small></span>
    </a>
<?php endif ?>
<div class="inicio">
<section class="tabla">
    <div class="rotulo-fila">
        <h2 class="rotulo">🏆 Clasificación</h2>
        <a class="chip boton-chip" href="historico.php">📜 Histórico</a>
    </div>
    <ol>
        <?php foreach (clasificacion() as $f):
            $mios = $aciertos[$f['id']] ?? []; ?>
            <li class="<?= $f['id'] === $u['id'] ? 'es-yo' : '' ?>">
                <button type="button" class="fila-clasif" popovertarget="aciertos-<?= $f['id'] ?>">
                    <span class="pos <?= $medallas[$f['pos']] ?? '' ?>"><?= $f['pos'] ?></span>
                    <?= avatar($f) ?>
                    <span class="nombre"><?= e($f['nombre']) ?></span>
                    <?php if ($f['ultima']): ?><span class="sube">+<?= $f['ultima'] ?></span><?php endif ?>
                    <span class="puntos"><?= $f['puntos'] ?><small>pts</small></span>
                </button>
                <div class="aciertos-pop" id="aciertos-<?= $f['id'] ?>" popover>
                    <header>
                        <?= avatar($f, 'sm') ?>
                        <b><?= e($f['nombre']) ?></b>
                        <span class="chip terminada">🎯 <?= count($mios) ?></span>
                        <button type="button" class="cerrar" popovertarget="aciertos-<?= $f['id'] ?>" popovertargetaction="hide" aria-label="Cerrar">✕</button>
                    </header>
                    <?php if ($mios): ?>
                        <ul>
                            <?php foreach ($mios as $a): ?>
                                <li>
                                    <small><?= e($a['titulo']) ?> · <?= e(fecha_corta($a['inicio'])) ?></small>
                                    <span><?= e($a['local']) ?> <b><?= $a['goles_local'] ?>-<?= $a['goles_visitante'] ?></b> <?= e($a['visitante']) ?></span>
                                </li>
                            <?php endforeach ?>
                        </ul>
                    <?php else: ?>
                        <p class="pista">Aún sin aciertos en la web.</p>
                    <?php endif ?>
                    <?php if (!empty($f['puntos_iniciales'])): ?>
                        <p class="pista">+<?= (int) $f['puntos_iniciales'] ?> pts arrastrados del Keep.</p>
                    <?php endif ?>
                </div>
            </li>
        <?php endforeach ?>
    </ol>
    <?php if (es_navidad()) banner_navidad() ?>
</section>

<section>
<h2 class="rotulo">📅 Jornadas</h2>

<?php if (!$jornadas): ?>
    <div class="card vacio">
        <p>No hay jornadas en marcha.</p>
        <?php if (es_admin($u)): ?><a class="btn" href="editar.php">Crear una</a><?php endif ?>
    </div>
<?php endif ?>

<div class="grid">
    <?php foreach ($jornadas as $j) tarjeta_jornada($j, $u, $usuarios); ?>
</div>

<p class="centro"><a class="btn btn-ghost" href="historico.php">📜 Ver jornadas anteriores</a></p>
</section>
</div>
<?php if ($sobre) dialogo_sobre($sobre) ?>
<?php pie();
