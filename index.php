<?php
require __DIR__ . '/inc/futbol.php';

$u = requiere_login();
$todas = isset($_GET['todas']);
$jornadas = jornadas($todas ? null : 12);
$usuarios = usuarios();
$medallas = [1 => 'oro', 2 => 'plata', 3 => 'bronce'];
$propuestas = es_admin($u) && api_token() ? propuestas() : [];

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
    <h2 class="rotulo">🏆 Clasificación</h2>
    <ol>
        <?php foreach (clasificacion() as $f): ?>
            <li class="<?= $f['id'] === $u['id'] ? 'es-yo' : '' ?>">
                <span class="pos <?= $medallas[$f['pos']] ?? '' ?>"><?= $f['pos'] ?></span>
                <?= avatar($f) ?>
                <span class="nombre"><?= e($f['nombre']) ?></span>
                <?php if ($f['ultima']): ?><span class="sube">+<?= $f['ultima'] ?></span><?php endif ?>
                <span class="puntos"><?= $f['puntos'] ?><small>pts</small></span>
            </li>
        <?php endforeach ?>
    </ol>
</section>

<section>
<h2 class="rotulo">📅 Jornadas</h2>

<?php if (!$jornadas): ?>
    <div class="card vacio">
        <p>Aún no hay jornadas.</p>
        <?php if (es_admin($u)): ?><a class="btn" href="editar.php">Crear la primera</a><?php endif ?>
    </div>
<?php endif ?>

<div class="grid">
    <?php foreach ($jornadas as $j):
        [$clase, $texto] = estado_jornada($j);
        $faltan = pendientes($j, $u['id']); ?>
        <a class="card jornada <?= $clase ?>" href="jornada.php?id=<?= $j['id'] ?>">
            <header>
                <h3><?= e($j['titulo']) ?></h3>
                <span class="chip <?= $clase ?>"><?= $texto ?></span>
            </header>
            <?php if ($faltan): ?>
                <div class="aviso">⚠️ Te falta pronosticar <?= $faltan === 1 ? '1 partido' : "$faltan partidos" ?></div>
            <?php endif ?>
            <?php foreach ($j['partidos'] as $p): ?>
                <div class="mini">
                    <div class="mini-partido">
                        <span class="lado"><?= escudo($p['local'], $p['local_id']) ?><span><?= e($p['local']) ?></span></span>
                        <b class="<?= tiene_resultado($p) ? 'final' : '' ?>"><?= tiene_resultado($p) ? $p['goles_local'] . '-' . $p['goles_visitante'] : date('H:i', strtotime($p['inicio'])) ?></b>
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
    <?php endforeach ?>
</div>

<?php if (!$todas && count($jornadas) === 12): ?>
    <p class="centro"><a class="btn btn-ghost" href="?todas">Ver todas las jornadas</a></p>
<?php endif ?>
</section>
</div>
<?php pie();
