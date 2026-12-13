<?php
require __DIR__ . '/inc/lib.php';

$u = requiere_login();
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: 0;
$j = jornada($id);
if (!$j) {
    http_response_code(404);
    redirigir('./');
}

// Admins: traer ya los resultados de la API sin esperar a la tarea programada
if (es_post() && post_texto('accion', 20) === 'sincronizar') {
    if (!es_admin($u)) prohibido('Solo los administradores');
    require __DIR__ . '/inc/futbol.php';
    [$estado, $nuevos] = sincronizar_ahora();
    redirigir("jornada.php?id=$id&sync=$estado&n=$nuevos");
}

if (es_post()) { // el token CSRF ya lo ha comprobado requiere_login()
    $partidos = array_column($j['partidos'], null, 'id');
    $vacio = fn($x) => !is_string($x) || trim($x) === '';
    db()->beginTransaction();

    // Mis pronósticos: solo en partidos de ESTA jornada que no han empezado
    foreach (post_array('pron') as $pid => $g) {
        $p = $partidos[(int) $pid] ?? null;
        if (!$p || empezado($p) || !is_array($g)) continue;
        $l = goles($g['l'] ?? null);
        $v = goles($g['v'] ?? null);
        if ($l !== null && $v !== null) {
            q('INSERT INTO pronosticos (usuario_id, partido_id, goles_local, goles_visitante) VALUES (?, ?, ?, ?)
               ON CONFLICT (usuario_id, partido_id) DO UPDATE
               SET goles_local = excluded.goles_local, goles_visitante = excluded.goles_visitante',
                [$u['id'], $p['id'], $l, $v]);
        } elseif ($vacio($g['l'] ?? null) && $vacio($g['v'] ?? null)) {
            q('DELETE FROM pronosticos WHERE usuario_id = ? AND partido_id = ?', [$u['id'], $p['id']]);
        }
    }

    // Resultado real: solo los admins, y solo una vez empezado el partido
    foreach (es_admin($u) ? post_array('res') : [] as $pid => $g) {
        $p = $partidos[(int) $pid] ?? null;
        if (!$p || !empezado($p) || !is_array($g)) continue;
        $l = goles($g['l'] ?? null);
        $v = goles($g['v'] ?? null);
        $borrar = $vacio($g['l'] ?? null) && $vacio($g['v'] ?? null);
        if (($l !== null && $v !== null) || $borrar) {
            q('UPDATE partidos SET goles_local = ?, goles_visitante = ? WHERE id = ?', [$l, $v, $p['id']]);
        }
    }

    db()->commit();
    if (es_admin($u)) { // si con esto se ha completado la jornada, sale el correo de resumen
        require_once __DIR__ . '/inc/correo.php';
        enviar_resumenes();
    }
    redirigir("jornada.php?id=$id&ok");
}

$usuarios = usuarios();
[$clase, $texto] = estado_jornada($j);
$sinResultado = array_filter($j['partidos'], fn($p) => empezado($p) && !tiene_resultado($p));
$editable = (bool) array_filter($j['partidos'], fn($p) => !empezado($p) || es_admin($u));

function casillas(string $campo, int $pid, ?array $valores, array $p): string
{
    $l = e($valores['goles_local'] ?? '');
    $v = e($valores['goles_visitante'] ?? '');
    return "<span class=\"goles\">
        <input name=\"{$campo}[$pid][l]\" value=\"$l\" inputmode=\"numeric\" pattern=\"[0-9]*\" maxlength=\"2\" placeholder=\"-\" aria-label=\"Goles " . e($p['local']) . "\">
        <i>:</i>
        <input name=\"{$campo}[$pid][v]\" value=\"$v\" inputmode=\"numeric\" pattern=\"[0-9]*\" maxlength=\"2\" placeholder=\"-\" aria-label=\"Goles " . e($p['visitante']) . "\">
    </span>";
}

cabecera($j['titulo'], $u);
?>
<div class="cabeza">
    <a class="volver" href="./">← Inicio</a>
    <h1><?= e($j['titulo']) ?></h1>
    <div class="chips">
        <span class="chip <?= $clase ?>"><?= $texto ?></span>
        <?php if (es_admin($u)): ?>
            <a class="chip" href="editar.php?id=<?= $j['id'] ?>">✎ Editar</a>
            <a class="chip" href="editar.php?id=<?= $j['id'] ?>&amp;anadir">+ Partido</a>
        <?php endif ?>
        <?php if (es_admin($u) && $sinResultado && api_token_existe()): ?>
            <form method="post" class="en-linea"><?= campo_csrf() ?>
                <button class="chip boton-chip" name="accion" value="sincronizar">🔄 Traer resultados</button>
            </form>
        <?php endif ?>
    </div>
</div>

<?php if (isset($_GET['ok'])): ?><p class="toast">⚽ ¡Guardado!</p><?php endif ?>
<?php if (es_admin($u) && in_array($_GET['sync'] ?? '', ['ok', 'espera', 'error'], true)):
    require_once __DIR__ . '/inc/futbol.php';
    $manuales = array_filter($sinResultado, fn($p) => !$p['api_id']); ?>
    <p class="toast"><?= e(texto_sync($_GET['sync'], max(0, (int) ($_GET['n'] ?? 0)))) ?>
        <?php if ($manuales): ?><br>✍️ Faltan a mano: <?= e(implode(', ', array_map(fn($p) => "{$p['local']} - {$p['visitante']}", $manuales))) ?><?php endif ?>
    </p>
<?php endif ?>

<form method="post">
    <?= campo_csrf() ?>
    <div class="partidos">
        <?php foreach ($j['partidos'] as $p):
            $cerrado = empezado($p);
            $hay = tiene_resultado($p);
            $mio = $p['pronosticos'][$u['id']] ?? null; ?>
            <article class="partido">
                <div class="marcador-estadio">
                    <div class="equipo"><?= escudo($p['local'], $p['local_id']) ?><span><?= e($p['local']) ?></span></div>
                    <div class="centro-marcador">
                        <span class="fecha"><?= e(fecha_corta($p['inicio'])) ?><?= $hay ? ' · ' . date('H:i', strtotime($p['inicio'])) : '' ?></span>
                        <?php if ($hay): ?>
                            <div class="digitos"><?= $p['goles_local'] ?><i>-</i><?= $p['goles_visitante'] ?></div>
                            <span class="estado final">Final</span>
                        <?php else: ?>
                            <div class="digitos hora"><?= date('H:i', strtotime($p['inicio'])) ?></div>
                            <span class="estado <?= $cerrado ? 'vivo' : '' ?>"><?= $cerrado ? '● En juego' : 'Abierto' ?></span>
                        <?php endif ?>
                    </div>
                    <div class="equipo"><?= escudo($p['visitante'], $p['visitante_id']) ?><span><?= e($p['visitante']) ?></span></div>
                </div>

                <div class="mi-pron <?= acierto($p, $mio) ? 'acierto' : '' ?>">
                    <?= avatar($u) ?>
                    <span class="nombre">Tu pronóstico</span>
                    <?php if (!$cerrado): ?>
                        <?= casillas('pron', $p['id'], $mio, $p) ?>
                    <?php else: ?>
                        <span class="res"><?= $mio ? $mio['goles_local'] . ' : ' . $mio['goles_visitante'] : '<em>no pusiste 😬</em>' ?></span>
                        <span class="candado" title="Cerrado">🔒</span>
                    <?php endif ?>
                </div>

                <ul class="pron">
                    <?php foreach ($usuarios as $us):
                        if ($us['id'] === $u['id']) continue;
                        $pr = $p['pronosticos'][$us['id']] ?? null; ?>
                        <li class="<?= acierto($p, $pr) ? 'acierto' : '' ?>">
                            <?= avatar($us, 'sm') ?>
                            <span class="nombre"><?= e($us['nombre']) ?></span>
                            <span class="res"><?= $pr ? $pr['goles_local'] . ' : ' . $pr['goles_visitante'] : '<em>pendiente</em>' ?></span>
                        </li>
                    <?php endforeach ?>
                </ul>

                <?php if ($cerrado && es_admin($u)): ?>
                    <details class="resultado" <?= $hay ? '' : 'open' ?>>
                        <summary>
                            <?= $hay ? 'Corregir resultado' : '📝 Poner resultado final' ?>
                            <?php if (!$p['api_id']): ?><span class="chip manual">✍️ a mano</span><?php endif ?>
                        </summary>
                        <?= casillas('res', $p['id'], $p, $p) ?>
                    </details>
                <?php elseif ($cerrado && !$hay): ?>
                    <p class="esperando"><?= $p['api_id'] ? '⏳ El resultado llegará solo' : '⏳ ' . e(nombres_admins()) . ' pondrá el resultado' ?></p>
                <?php endif ?>
            </article>
        <?php endforeach ?>
    </div>

    <?php if (!$j['partidos']): ?>
        <div class="card vacio">
            <p>Esta jornada aún no tiene partidos.</p>
            <?php if (es_admin($u)): ?><a class="btn" href="editar.php?id=<?= $j['id'] ?>">Añadir partidos</a><?php endif ?>
        </div>
    <?php elseif ($editable): ?>
        <div class="barra-guardar"><button class="btn">Guardar</button></div>
    <?php endif ?>
</form>
<?php pie();
