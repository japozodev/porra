<?php
// Panel: propuestas de jornada, jornadas especiales, equipos seguidos y estado de la API.
require __DIR__ . '/inc/futbol.php';

$u = requiere_admin(); // en POST también comprueba el token CSRF
$aviso = null;

if (es_post()) {
    $accion = post_texto('accion', 20);

    if ($accion === 'crear' || $accion === 'descartar') {
        $clave = post_texto('clave', 20);
        $grupo = current(array_filter(propuestas(), fn($g) => $g['clave'] === $clave));
        if ($grupo) {
            $ids = array_column($grupo['partidos'], 'api_id');
            if ($accion === 'crear') {
                $jid = crear_jornada_desde_calendario($grupo['titulo'], $ids);
                // En Liga se abre el editor para añadir los partidos que no da la API (Cultural…),
                // salvo que ya vengan del calendario de Marca
                $faltan = str_starts_with($clave, 'PD-') && equipos_a_mano()
                    && !in_array(MARCA_COMP, array_column($grupo['partidos'], 'competicion'), true);
                redirigir($faltan ? "editar.php?id=$jid&amano" : "jornada.php?id=$jid");
            }
            foreach ($ids as $aid) q('INSERT OR IGNORE INTO descartados (api_id) VALUES (?)', [$aid]);
        }
        redirigir('panel.php');
    }

    if ($accion === 'seguidos') {
        $validos = equipos_laliga();
        $ids = array_values(array_filter(array_map('intval', post_array('equipos')), fn($id) => isset($validos[$id])));
        guardar_ajuste('seguidos', $ids);
        $aviso = 'Equipos guardados ✓';
    }

    if ($accion === 'a-mano') {
        $equipos = array_values(array_filter(array_map(fn($e) => texto($e, 40), explode(',', post_texto('equipos', 300)))));
        guardar_ajuste('equipos_a_mano', array_slice($equipos, 0, 10));
        $aviso = 'Guardado ✓';
    }

    if ($accion === 'sincronizar') {
        $aviso = texto_sync(...sincronizar_ahora());
    }
}

$propuestas = api_token() ? propuestas() : [];
$pendientes = resultados_pendientes();
$aMano = equipos_a_mano();
$laliga = equipos_laliga();
$seguidos = array_flip(equipos_seguidos());
$ultima = ajuste('ultima_sync');
$error = ajuste('ultimo_error');
$marcaError = ajuste('marca_error');
$correos = q("SELECT nombre, email IS NOT NULL AND email != '' AS tiene FROM usuarios ORDER BY orden, id")->fetchAll();
$conCorreo = count(array_filter($correos, fn($c) => $c['tiene']));

cabecera('Panel', $u);
?>
<div class="estrecho panel">
    <a class="volver" href="./">← Inicio</a>
    <h1>Panel</h1>
    <?php if ($aviso): ?><p class="toast"><?= e($aviso) ?></p><?php endif ?>

    <div class="acciones">
        <a class="accion" href="especial.php"><span>🏆</span><b>Jornada especial</b><small>Mundial, Champions, Premier… elige los partidos más golosos</small></a>
        <a class="accion" href="editar.php"><span>✍️</span><b>Jornada a mano</b><small>Escribe tú los partidos (Europa League, Copa…)</small></a>
    </div>

    <h2 class="rotulo">📧 Correo puesto: <?= $conCorreo ?> de <?= count($correos) ?></h2>
    <div class="card correos">
        <?php foreach ($correos as $c): ?>
            <span class="chip <?= $c['tiene'] ? 'abierta' : '' ?>"><?= $c['tiene'] ? '✓' : '✗' ?> <?= e($c['nombre']) ?></span>
        <?php endforeach ?>
        <p class="pista">Solo a quien lo tiene en su perfil le llegan los avisos y el resumen de cada jornada.</p>
    </div>

    <?php if ($pendientes): ?>
        <h2 class="rotulo">📝 Resultados pendientes</h2>
        <div class="card pendientes">
            <form method="post"><?= campo_csrf() ?>
                <button class="btn ancho" name="accion" value="sincronizar">🔄 Traer resultados de la API</button>
            </form>
            <?php foreach ($pendientes as $p): ?>
                <a href="jornada.php?id=<?= $p['jornada_id'] ?>" class="pendiente">
                    <span><b><?= e($p['local']) ?> - <?= e($p['visitante']) ?></b>
                        <small><?= e($p['titulo']) ?> · <?= e(fecha_corta($p['inicio'])) ?></small></span>
                    <?php if (!$p['api_id']): ?><span class="chip manual">✍️ a mano</span>
                    <?php elseif ($p['competicion'] === MARCA_COMP): ?><span class="chip">📰 Marca</span>
                    <?php else: ?><span class="chip">⏳ API</span><?php endif ?>
                </a>
            <?php endforeach ?>
            <p class="pista">Los de la API y Marca llegan solos (con retraso); los "a mano" hay que ponerlos.</p>
        </div>
    <?php endif ?>

    <h2 class="rotulo">📢 Jornadas propuestas</h2>
    <?php if (!api_token()): ?>
        <div class="card vacio"><p>Falta la API key de football-data.org.<br>Pozo: <code>php inc/admin.php token TU_KEY</code></p></div>
    <?php elseif (!$propuestas): ?>
        <div class="card vacio"><p>Nada nuevo por ahora. Cuando salga la próxima jornada de vuestros equipos aparecerá aquí.</p></div>
    <?php endif ?>
    <?php foreach ($propuestas as $g): ?>
        <div class="card propuesta">
            <h3><?= e($g['titulo']) ?></h3>
            <?php if ($g['existe']): ?><p class="pista">Ya existe: se añadirán estos partidos</p><?php endif ?>
            <?php foreach ($g['partidos'] as $c): ?>
                <div class="mini-partido">
                    <span class="lado"><?= escudo($c['local'], $c['local_id']) ?><span><?= e($c['local']) ?></span></span>
                    <b class="cuando"><?= date('j/n', strtotime($c['inicio'])) ?><br><?= date('H:i', strtotime($c['inicio'])) ?></b>
                    <span class="lado der"><span><?= e($c['visitante']) ?></span><?= escudo($c['visitante'], $c['visitante_id']) ?></span>
                </div>
            <?php endforeach ?>
            <form method="post" class="botones">
                <?= campo_csrf() ?>
                <input type="hidden" name="clave" value="<?= e($g['clave']) ?>">
                <button class="btn" name="accion" value="crear"><?= $g['existe'] ? 'Añadir' : 'Crear' ?></button>
                <button class="btn btn-ghost" name="accion" value="descartar">Descartar</button>
            </form>
        </div>
    <?php endforeach ?>

    <h2 class="rotulo">⭐ Equipos de Liga que seguimos</h2>
    <?php if (!$laliga): ?>
        <div class="card vacio"><p>Aparecerán tras la primera sincronización.</p></div>
    <?php else: ?>
        <form method="post" class="card">
            <?= campo_csrf() ?>
            <input type="hidden" name="accion" value="seguidos">
            <div class="equipos-check">
                <?php foreach ($laliga as $id => $nombre): ?>
                    <label class="<?= isset($seguidos[$id]) ? 'activo' : '' ?>">
                        <input type="checkbox" name="equipos[]" value="<?= (int) $id ?>" <?= isset($seguidos[$id]) ? 'checked' : '' ?>>
                        <?= escudo($nombre, $id) ?> <span><?= e($nombre) ?></span>
                    </label>
                <?php endforeach ?>
            </div>
            <p class="pista">En Champions se proponen siempre todos los partidos de equipos españoles.</p>
            <button class="btn btn-ghost ancho">Guardar equipos</button>
        </form>
    <?php endif ?>

    <h2 class="rotulo">✍️ Equipos fuera de la API</h2>
    <form method="post" class="card form">
        <?= campo_csrf() ?>
        <input type="hidden" name="accion" value="a-mano">
        <p class="pista">Separados por comas. Sus partidos se añaden solos a la jornada de Liga desde el calendario de Marca,
            y el resultado también si Marca ya lo tiene; si no, va a mano. Si Marca falla, se os recordará añadirlos a mano.</p>
        <?php if ($marcaError): ?><p class="error">Marca: <?= e($marcaError) ?></p><?php endif ?>
        <input name="equipos" value="<?= e(implode(', ', $aMano)) ?>" maxlength="300" placeholder="Cultural Leonesa">
        <button class="btn btn-ghost">Guardar</button>
    </form>

    <h2 class="rotulo">🔄 Resultados automáticos</h2>
    <div class="card estado-api">
        <p>Última sincronización: <b><?= $ultima ? date('d/m H:i', (int) $ultima) : 'nunca' ?></b></p>
        <?php if ($error): ?><p class="error"><?= e($error) ?></p><?php endif ?>
        <p class="pista">Los resultados (con prórroga, sin penaltis) y los cambios de horario se actualizan solos cada 10 minutos
            desde football-data.org. Europa League y Copa no vienen en el plan gratuito: esas se ponen a mano.</p>
        <?php if (api_token()): ?>
            <form method="post">
                <?= campo_csrf() ?>
                <button class="btn btn-ghost ancho" name="accion" value="sincronizar">Sincronizar ahora</button>
            </form>
        <?php endif ?>
    </div>
</div>
<?php pie();
