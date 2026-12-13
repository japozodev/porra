<?php
// LaLiga: clasificación de Primera y resultados por jornada (todos los equipos), de football-data.org
require __DIR__ . '/inc/futbol.php';

$u = requiere_login();
$d = liga_al_dia();
$seguidos = array_flip(equipos_seguidos());

cabecera('LaLiga', $u);
?>
<div class="cabeza">
    <a class="volver" href="./">← Inicio</a>
    <h1>LaLiga</h1>
</div>

<?php if (!$d): ?>
    <div class="card vacio"><p>Aún no hay datos de LaLiga<?= api_token() ? '. Prueba en un minuto.' : ' (falta la API key).' ?></p></div>
<?php pie(); exit; endif;

$jornadas = array_values(array_unique(array_column($d['partidos'], 'md')));
$actual = jornada_liga_actual($d['partidos']);
$md = filter_input(INPUT_GET, 'j', FILTER_VALIDATE_INT) ?: $actual;
if (!in_array($md, $jornadas, true)) $md = $actual;
$partidos = array_values(array_filter($d['partidos'], fn($p) => $p['md'] === $md));
$zonas = [1 => 'champions', 2 => 'champions', 3 => 'champions', 4 => 'champions', 5 => 'europa', 6 => 'europa', 7 => 'conference', 18 => 'descenso', 19 => 'descenso', 20 => 'descenso'];
?>
<div class="liga">
<section>
    <div class="rotulo-fila">
        <?php if ($md > min($jornadas)): ?><a class="chip" href="?j=<?= $md - 1 ?>" aria-label="Jornada anterior">‹</a><?php else: ?><span></span><?php endif ?>
        <h2 class="rotulo">⚽ Jornada <?= $md ?></h2>
        <?php if ($md < max($jornadas)): ?><a class="chip" href="?j=<?= $md + 1 ?>" aria-label="Jornada siguiente">›</a><?php else: ?><span></span><?php endif ?>
    </div>
    <div class="card liga-jornada">
        <?php $dia = null;
        foreach ($partidos as $p):
            $hoy = substr($p['inicio'], 0, 10);
            $vivo = in_array($p['estado'], ['IN_PLAY', 'PAUSED'], true);
            $hay = $p['gl'] !== null && $p['gv'] !== null;
            if ($hoy !== $dia): $dia = $hoy; ?>
                <div class="dia"><?= e(fecha_corta($p['inicio'])) ?></div>
            <?php endif ?>
            <div class="mini-partido <?= isset($seguidos[$p['local_id']]) || isset($seguidos[$p['visitante_id']]) ? 'nuestro' : '' ?>">
                <span class="lado"><?= escudo($p['local'], $p['local_id']) ?><span><?= e($p['local']) ?></span></span>
                <span class="marca">
                    <?php if ($p['estado'] === 'POSTPONED'): ?>
                        <b>Aplaz.</b>
                    <?php elseif ($hay): ?>
                        <b class="<?= $vivo ? 'vivo' : 'final' ?>"><?= $p['gl'] ?>-<?= $p['gv'] ?></b>
                        <?php if ($vivo): ?><small class="vivo">● En juego</small><?php endif ?>
                    <?php else: ?>
                        <b><?= date('H:i', strtotime($p['inicio'])) ?></b>
                    <?php endif ?>
                </span>
                <span class="lado der"><span><?= e($p['visitante']) ?></span><?= escudo($p['visitante'], $p['visitante_id']) ?></span>
            </div>
        <?php endforeach ?>
    </div>
</section>

<section>
    <h2 class="rotulo">🏆 Clasificación</h2>
    <div class="card liga-tabla">
        <table>
            <thead>
                <tr><th></th><th class="izq">Equipo</th><th>PJ</th><th class="ancho">G</th><th class="ancho">E</th><th class="ancho">P</th><th class="ancho">GF</th><th class="ancho">GC</th><th>DG</th><th>Pts</th></tr>
            </thead>
            <tbody>
                <?php foreach ($d['tabla'] as $f): ?>
                    <tr class="<?= $zonas[$f['pos']] ?? '' ?> <?= isset($seguidos[$f['id']]) ? 'nuestro' : '' ?>">
                        <td class="pos"><?= $f['pos'] ?></td>
                        <td class="izq"><span class="lado"><?= escudo($f['nombre'], $f['id']) ?><span><?= e($f['nombre']) ?></span></span></td>
                        <td><?= $f['pj'] ?></td>
                        <td class="ancho"><?= $f['g'] ?></td>
                        <td class="ancho"><?= $f['e'] ?></td>
                        <td class="ancho"><?= $f['p'] ?></td>
                        <td class="ancho"><?= $f['gf'] ?></td>
                        <td class="ancho"><?= $f['gc'] ?></td>
                        <td><?= $f['dg'] > 0 ? '+' . $f['dg'] : $f['dg'] ?></td>
                        <td class="pts"><?= $f['pts'] ?></td>
                    </tr>
                <?php endforeach ?>
            </tbody>
        </table>
        <p class="leyenda">
            <span class="champions">Champions</span> <span class="europa">Europa League</span>
            <span class="conference">Conference</span> <span class="descenso">Descenso</span>
        </p>
    </div>
    <p class="pista centro">Actualizado <?= e(date('d/m H:i', $d['actualizado'])) ?> · football-data.org</p>
</section>
</div>
<?php pie();
