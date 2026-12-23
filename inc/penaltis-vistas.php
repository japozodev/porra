<?php
// Si alguien abre este archivo directamente por URL: 404 (el servidor no aplica .htaccess a los .php)
if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/penaltis.php';
require_once __DIR__ . '/cromos.php';

const PEN_DORSALES = [10, 7, 4, 9, 1];
const PEN_ZONAS_NOMBRE = [
    'tiro' => ['Arriba izquierda', 'Arriba centro', 'Arriba derecha', 'Abajo izquierda', 'Abajo centro', 'Abajo derecha'],
    'parada' => ['Izquierda', 'Centro', 'Derecha'],
];

function pen_usuarios(): array
{
    static $por = null;
    return $por ??= array_column(usuarios(), null, 'id');
}

function pen_nombre(mixed $id): string
{
    return pen_usuarios()[$id]['nombre'] ?? '';
}

/* ---------- Pantalla de juego ---------- */

function pen_cabecera(string $titulo, array $u): void
{
    cabecera($titulo, $u); ?>
    <link rel="stylesheet" href="<?= version_asset('assets/penaltis.css') ?>">
<?php }

function pantalla_arcade(string $modo, array $config): void
{
    $jugadores = [];
    foreach (array_values(pen_usuarios()) as $i => $us) {
        $jugadores[$us['id']] = [
            'nombre' => $us['nombre'],
            'foto' => $us['avatar'] ? "avatar.php?u={$us['id']}&v={$us['avatar']}" : null,
            'equipacion' => $i,
            'dorsal' => PEN_DORSALES[$i],
        ];
    }
    $veces = isset($config['porTipo']) ? $config['porTipo'][1] - $config['porTipo'][0] + 1 : null;
    $turnos = ['tiro' => $veces ?? 2, 'parada' => $veces ?? 1];
    $config += ['modo' => $modo, 'csrf' => token_csrf(), 'jugadores' => $jugadores, 'verde' => PEN_VERDE, 'amarillo' => PEN_AMARILLO, 'version' => max(array_map('filemtime', glob(dirname(__DIR__) . '/assets/penaltis/*')))]; ?>
    <section class="arcade" id="arcade" data-config="<?= e(json_encode($config, JSON_UNESCAPED_UNICODE)) ?>">
        <?php if ($modo !== 'ver'): ?>
            <div class="arcade-turnos" id="turnos" aria-hidden="true">
                <?php foreach (['tiro' => ['⚽', 'Tiras', $turnos['tiro']], 'parada' => ['🧤', 'Paras', $turnos['parada']]] as $tipo => [$icono, $nombre, $veces]): ?>
                    <span data-tipo="<?= $tipo ?>"><b><?= $icono ?> <?= $nombre ?></b><span><?= str_repeat('<i></i>', $veces) ?></span></span>
                <?php endforeach ?>
            </div>
        <?php endif ?>
        <div class="arcade-pantalla">
            <canvas id="campo" width="720" height="960" aria-hidden="true"></canvas>
            <?php foreach (PEN_ZONAS_NOMBRE as $tipo => $nombres): ?>
                <div class="arcade-zonas" id="zonas-<?= $tipo ?>" role="group" aria-label="Zonas de la portería" hidden>
                    <?php foreach ($nombres as $i => $nombre): ?>
                        <button type="button" value="<?= $i + 1 ?>" aria-label="<?= $nombre ?>"></button>
                    <?php endforeach ?>
                </div>
            <?php endforeach ?>
            <div class="arcade-bocadillo" id="bocadillo" hidden><b></b><p></p></div>
            <button type="button" class="arcade-parar" id="parar" hidden>
                <span class="arcade-barra"><i id="aguja"></i></span>
                <span>¡Toca para parar!</span>
            </button>
            <button type="button" class="btn arcade-empezar" id="empezar" disabled>Cargando…</button>
        </div>
        <p class="arcade-texto" id="arcade-texto" role="status"></p>
        <div class="arcade-pie">
            <button type="button" class="chip" id="silencio">🔊 Sonido</button>
            <button type="button" class="chip" id="saltar" hidden>⏭ Saltar</button>
        </div>
    </section>
    <?php foreach (['atlas', 'figuras', 'dibujo', 'escenas', 'sonido', 'juego'] as $js): ?>
        <script src="<?= version_asset("assets/penaltis-$js.js") ?>" defer></script>
    <?php endforeach ?>
<?php }

function vista_jugar(array $d, array $u): void
{
    $uid = (int) $u['id'];
    $rival = pen_rival($d, $uid);
    $muerte = (int) $d['tanda'] === 2;
    pen_cabecera('Penaltis', $u); ?>
    <div class="estrecho">
        <a class="volver" href="penaltis.php">← Torneo</a>
        <h1 class="arcade-titulo"><?= $muerte ? 'Muerte súbita' : 'Contra ' . e(pen_nombre($rival)) ?></h1>
        <?php pantalla_arcade('jugar', [
            'duelo' => (int) $d['id'], 'yo' => $uid, 'rival' => $rival,
            'pendientes' => pen_por_lanzar($d, $uid), 'porTipo' => PEN_TANDAS[$d['tanda']],
            'recado' => pen_mensaje($d, $rival),
        ]) ?>
        <form method="post" class="card form" id="enviar" hidden>
            <?= campo_csrf() ?>
            <input type="hidden" name="accion" value="enviar">
            <input type="hidden" name="duelo" value="<?= $d['id'] ?>">
            <h2>Todo lanzado</h2>
            <label for="mensaje">Dile algo a <?= e(pen_nombre($rival)) ?> (si quieres)</label>
            <input type="text" id="mensaje" name="mensaje" maxlength="<?= PEN_MAX_MENSAJE ?>" autocomplete="off">
            <p class="pista">Máximo <?= PEN_MAX_MENSAJE ?> caracteres. <?= pen_ha_enviado($d, $rival) ? 'Saldrá en la repetición.' : 'Lo leerá antes de tirar.' ?></p>
            <button class="btn">Enviar</button>
        </form>
    </div>
<?php pie();
}

function vista_tutorial(array $d, array $u): void
{
    $uid = (int) $u['id'];
    pen_cabecera('Cómo se juega', $u); ?>
    <div class="estrecho">
        <h1 class="arcade-titulo">Calentamiento</h1>
        <?php pantalla_arcade('tutorial', ['yo' => $uid, 'rival' => pen_rival($d, $uid)]) ?>
        <form method="post" class="card form" id="enviar" hidden>
            <?= campo_csrf() ?>
            <input type="hidden" name="accion" value="tutorial">
            <input type="hidden" name="duelo" value="<?= $d['id'] ?>">
            <h2>Ya sabes jugar</h2>
            <p class="pista">Ahora va en serio: 5 tiros y 5 paradas. Cada uno se guarda al momento y no se puede repetir.</p>
            <button class="btn">A jugar</button>
        </form>
    </div>
<?php pie();
}

function vista_repeticion(array $d, array $u): void
{
    $uid = (int) $u['id'];
    pen_cabecera('Repetición', $u);
    $datos = pen_repeticion($d, $uid);
    $textos = [
        'goles' => '', 'muerte' => 'En la muerte súbita',
        'verdes' => 'Empate total: gana por tener más verdes', 'punteria' => 'Empate total: gana por puntería',
    ]; ?>
    <div class="estrecho">
        <?php if ($datos['saltable']): ?><a class="volver" href="penaltis.php">← Torneo</a><?php endif ?>
        <h1 class="arcade-titulo"><?= e(pen_nombre($d['a_id'])) ?> - <?= e(pen_nombre($d['b_id'])) ?></h1>
        <?php pantalla_arcade('ver', $datos + ['explicacion' => $textos[$datos['motivo']] ?? '']) ?>
        <div class="arcade-final" id="final" hidden>
            <?php if (pen_le_toca($d, $uid)): ?>
                <a class="btn" href="penaltis.php?jugar=<?= $d['id'] ?>">⚡ Jugar la muerte súbita</a>
            <?php endif ?>
            <?php if ($d['fase'] === 'final' && $d['resuelto'] && hay_cromo_campeon() && pen_a_la_vista()) boton_trofeo((int) $d['ganador_id'], $uid) ?>
            <a class="btn btn-ghost" href="penaltis.php">Ver el torneo</a>
        </div>
    </div>
<?php pie();
}

/* ---------- Torneo ---------- */

function boton_trofeo(int $campeon, int $uid): void
{ ?>
    <a class="btn" href="penaltis.php?trofeo=1">🏆 <?= $campeon === $uid ? 'Recoger mi trofeo' : 'Ver la entrega del trofeo' ?></a>
<?php }

function vista_torneo(array $u, bool $entrega = false): void
{
    $uid = (int) $u['id'];
    $campeon = trofeo_a_la_vista($uid);
    pen_cabecera('Torneo de penaltis', $u); ?>
    <div class="cabeza">
        <a class="volver" href="./">← Inicio</a>
        <h1>Torneo de penaltis</h1>
    </div>
    <?php if ($campeon): ?>
        <div class="card pen-campeon">
            <?= avatar($campeon, 'pen-cara') ?>
            <p><b><?= e($campeon['nombre']) ?></b> Campeón del torneo</p>
            <?php boton_trofeo($campeon['id'], $uid) ?>
        </div>
    <?php endif ?>
    <?php if (!pen_sorteado()): ?>
        <div class="card vacio">
            <p>Empieza el 24 de diciembre. Falta hacer el sorteo.</p>
            <?php if (es_admin($u)): ?>
                <form method="post" data-confirmar="El sorteo solo se hace una vez. ¿Sorteamos?">
                    <?= campo_csrf() ?>
                    <button class="btn" name="accion" value="sortear">Hacer el sorteo</button>
                </form>
            <?php endif ?>
        </div>
    <?php else:
        $porDia = [];
        foreach (pen_duelos() as $d) $porDia[$d['dia']][] = $d; ?>
        <?php if (isset($porDia[date('Y-m-d')])): ?>
            <h2 class="rotulo">Hoy</h2>
            <div class="pen-hoy"><?php foreach ($porDia[date('Y-m-d')] as $d) tarjeta_duelo($d, $u) ?></div>
        <?php endif ?>
        <div class="pen-columnas">
            <section>
                <h2 class="rotulo">Clasificación</h2>
                <?php tabla_penaltis($u) ?>
            </section>
            <section>
                <h2 class="rotulo">Calendario</h2>
                <ol class="pen-calendario">
                    <?php foreach ($porDia as $dia => $duelos): ?>
                        <li>
                            <h3><?= e(fecha_corta($dia)) ?> <small><?= PEN_FASES[$duelos[0]['fase']] ?></small></h3>
                            <?php foreach ($duelos as $d) fila_duelo($d) ?>
                        </li>
                    <?php endforeach ?>
                </ol>
            </section>
        </div>
        <?php reglas_penaltis() ?>
    <?php endif ?>
    <?php if ($entrega && $campeon) sobre_trofeo($campeon, $uid) ?>
<?php pie();
}

function tarjeta_duelo(array $d, array $u): void
{
    if (!$d['a_id']) return;
    $uid = (int) $u['id'];
    [$a, $b] = [pen_usuarios()[$d['a_id']], pen_usuarios()[$d['b_id']]];
    $cerrada = pen_tanda_cerrada($d); ?>
    <article class="card pen-duelo">
        <div class="pen-caras">
            <span><?= avatar($a, 'pen-cara') ?><b><?= e($a['nombre']) ?></b></span>
            <strong><?= $cerrada ? "{$d['goles_a']}-{$d['goles_b']}" : 'VS' ?></strong>
            <span><?= avatar($b, 'pen-cara') ?><b><?= e($b['nombre']) ?></b></span>
        </div>
        <p class="pista"><?= e(estado_duelo($d, $uid)) ?></p>
        <?php if (pen_le_toca($d, $uid)): ?>
            <a class="btn" href="penaltis.php?jugar=<?= $d['id'] ?>"><?= $cerrada ? '⚡ Jugar la muerte súbita' : '⚽ Jugar' ?></a>
        <?php endif ?>
        <?php if ($cerrada): ?><a class="btn btn-ghost" href="penaltis.php?ver=<?= $d['id'] ?>">▶ Repetición</a><?php endif ?>
    </article>
<?php }

function estado_duelo(array $d, int $uid): string
{
    if ($d['resuelto']) return 'Gana ' . pen_nombre($d['ganador_id']) . ($d['motivo'] === 'goles' ? '' : ' en el desempate');
    $enviados = array_filter([$d['a_id'], $d['b_id']], fn($id) => pen_ha_enviado($d, (int) $id));
    $texto = (int) $d['tanda'] === 2 ? 'Empate: hay muerte súbita. ' : '';
    if (!$enviados) return $texto . 'Aún no ha jugado nadie';
    $quien = reset($enviados);
    return $texto . ($quien === $uid ? 'Ya has jugado. Falta ' . pen_nombre(pen_rival($d, $uid)) : 'Ya ha jugado ' . pen_nombre($quien));
}

function fila_duelo(array $d): void
{
    $huecos = ['semi' => 'Se sabrá al acabar la liguilla', 'tercero' => 'Perdedores de las semifinales', 'final' => 'Ganadores de las semifinales'];
    if (!$d['a_id']) {
        echo '<p class="pista">' . $huecos[$d['fase']] . '</p>';
        return;
    }
    $lado = fn($id) => '<span class="' . ($d['ganador_id'] === $id ? 'gana' : '') . '">' . e(pen_nombre($id)) . '</span>';
    $cerrada = pen_tanda_cerrada($d);
    $centro = $cerrada ? "{$d['goles_a']}-{$d['goles_b']}" . ((int) $d['tanda'] === 2 ? ' ⚡' : '') : 'vs';
    $contenido = $lado($d['a_id']) . "<b>$centro</b>" . $lado($d['b_id']);
    echo $cerrada
        ? '<a class="pen-fila" href="penaltis.php?ver=' . $d['id'] . '">' . $contenido . '<i aria-label="Ver la repetición">▶</i></a>'
        : '<div class="pen-fila">' . $contenido . '<i></i></div>';
}

function tabla_penaltis(array $u): void
{ ?>
    <table class="card pen-tabla">
        <thead><tr>
            <th scope="col">#</th><th scope="col">Jugador</th>
            <th scope="col"><abbr title="Jugados">J</abbr></th><th scope="col"><abbr title="Ganados">G</abbr></th>
            <th scope="col"><abbr title="Goles a favor y en contra">Goles</abbr></th><th scope="col"><abbr title="Puntos">Pts</abbr></th>
        </tr></thead>
        <tbody>
        <?php foreach (pen_clasificacion() as $i => $f): ?>
            <tr class="<?= $f['id'] === $u['id'] ? 'es-yo' : '' ?> <?= $i === 4 ? 'fuera' : '' ?>">
                <td><?= $i + 1 ?></td>
                <th scope="row"><?= avatar($f, 'sm') ?> <?= e($f['nombre']) ?></th>
                <td><?= $f['pj'] ?></td><td><?= $f['pg'] ?></td><td><?= $f['gf'] ?>-<?= $f['gc'] ?></td><td><b><?= $f['pts'] ?></b></td>
            </tr>
        <?php endforeach ?>
        </tbody>
    </table>
<?php }

function reglas_penaltis(): void
{ ?>
    <details class="card pen-reglas">
        <summary>Reglas</summary>
        <ul>
            <li>Cada duelo se juega en su día, de 00:00 a 23:59 y a la hora que quieras. Lo que falte sale al azar.</li>
            <li>5 tiros y 5 paradas. Para tirar, eliges sitio y paras la barra: verde perfecto, amarillo dentro, rojo fuera. Para parar, solo adivinas el lado: izquierda, centro o derecha.</li>
            <li>Al jugar no se ve qué pasa con el balón. Eso queda para la repetición, cuando hayáis jugado los dos.</li>
            <li>Si el portero no acierta el lado, es gol. Si lo acierta, la para, pero un tiro verde se le cuela la mitad de las veces.</li>
            <li>Con empate, muerte súbita ese mismo día: 3 tiros y 3 paradas más. Si sigue igual, gana quien tenga más verdes en el duelo y, si no, quien haya parado la barra más cerca del centro.</li>
            <li>Ganar da 3 puntos. Desempatan el enfrentamiento directo, la diferencia de goles, los goles a favor y la letra del sorteo.</li>
            <li>El quinto queda fuera. Semifinales: 1º contra 4º y 2º contra 3º.</li>
        </ul>
    </details>
<?php }

/* ---------- Banner de la portada ---------- */

function banner_penaltis(array $u): void
{
    if (!pen_sorteado()) return;
    $uid = (int) $u['id'];
    $sinVer = pen_sin_ver($uid);
    if (!$sinVer && !pen_a_la_vista()) return;
    $campeon = trofeo_a_la_vista($uid);
    $duelos = array_filter(pen_duelos(), fn($d) => $d['a_id']);
    $hoy = array_filter($duelos, fn($d) => $d['dia'] === date('Y-m-d'));
    $mio = array_values(array_filter($hoy, fn($d) => pen_le_toca($d, $uid)))[0] ?? null;
    $jugados = array_filter($duelos, 'pen_tanda_cerrada');
    $ultimoDia = $jugados ? end($jugados)['dia'] : null;
    $resultados = array_filter($jugados, fn($d) => $d['dia'] === $ultimoDia); ?>
    <link rel="stylesheet" href="<?= version_asset('assets/penaltis.css') ?>">
    <section class="pen-banner" aria-labelledby="pen-banner-titulo">
        <a href="penaltis.php">
            <svg viewBox="0 0 32 24" shape-rendering="crispEdges" aria-hidden="true">
                <path d="M2 3h28v2H2zM2 5h2v17H2zM28 5h2v17h-2z" fill="#fff"/>
                <path d="M8 5h1v17H8zM13 5h1v17h-1zM18 5h1v17h-1zM23 5h1v17h-1zM4 9h24v1H4zM4 14h24v1H4zM4 19h24v1H4z" fill="#fff" opacity=".3"/>
                <path d="M13 12h6v1h1v6h-1v1h-6v-1h-1v-6h1z" fill="#fff"/><path d="M15 14h2v1h1v2h-1v1h-2v-1h-1v-2h1zM12 13h1v2h-1zM19 13h1v2h-1zM15 19h2v1h-2z" fill="#14213d"/>
            </svg>
            <h2 id="pen-banner-titulo">Torneo de penaltis</h2>
        </a>
        <?php if ($sinVer): ?>
            <p>Ya hay resultado contra <?= e(pen_nombre(pen_rival($sinVer, $uid))) ?></p>
            <a class="btn" href="penaltis.php?ver=<?= $sinVer['id'] ?>">▶ Ver qué ha pasado</a>
        <?php else: ?>
            <?php if ($mio): ?>
                <p>Hoy juegas contra <?= e(pen_nombre(pen_rival($mio, $uid))) ?></p>
                <a class="btn" href="penaltis.php?jugar=<?= $mio['id'] ?>"><?= (int) $mio['tanda'] === 2 ? '⚡ Muerte súbita' : '⚽ Jugar' ?></a>
            <?php endif ?>
            <?php if ($campeon): ?>
                <p><?= $campeon['id'] === $uid ? '¡Eres el campeón!' : e($campeon['nombre']) . ' es el campeón' ?></p>
                <?php boton_trofeo($campeon['id'], $uid) ?>
            <?php endif ?>
            <?php foreach ($resultados as $d) fila_duelo($d) ?>
            <?php foreach (array_diff_key($hoy, $resultados) as $d) if ($d !== $mio) fila_duelo($d) ?>
        <?php endif ?>
    </section>
<?php }
