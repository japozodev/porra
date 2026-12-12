<?php
require __DIR__ . '/inc/lib.php';

$u = requiere_admin();
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: 0;
$j = $id ? q('SELECT * FROM jornadas WHERE id = ?', [$id])->fetch() : ['id' => 0, 'titulo' => '', 'cuenta' => 1];
if (!$j) redirigir('./');

const MAX_PARTIDOS = 20;

if (es_post()) { // el token CSRF ya lo ha comprobado requiere_login()
    if (isset($_POST['borrar']) && $id) {
        q('DELETE FROM jornadas WHERE id = ?', [$id]);
        redirigir('./');
    }

    $titulo = post_texto('titulo', 80);
    if ($titulo === '') redirigir("editar.php?id=$id");
    $cuenta = isset($_POST['cuenta']) ? 1 : 0;

    db()->beginTransaction();
    if ($id) {
        q('UPDATE jornadas SET titulo = ?, cuenta = ? WHERE id = ?', [$titulo, $cuenta, $id]);
    } else {
        q('INSERT INTO jornadas (titulo, creada, cuenta) VALUES (?, ?, ?)', [$titulo, ahora(), $cuenta]);
        $id = (int) db()->lastInsertId();
    }

    $actuales = q('SELECT * FROM partidos WHERE jornada_id = ?', [$id])->fetchAll();
    $existentes = array_map('intval', array_column($actuales, 'id'));
    // Los partidos ya empezados no se tocan ni se borran desde aquí (tienen pronósticos cerrados
    // y quizá resultado): así se puede añadir un partido a una jornada en marcha sin riesgo.
    $bloqueados = array_map(fn($p) => (int) $p['id'], array_filter($actuales, 'empezado'));
    $conservar = $bloqueados;
    foreach (array_slice(post_array('p'), 0, MAX_PARTIDOS) as $fila) {
        if (!is_array($fila)) continue;
        $local = texto($fila['local'] ?? '', 40);
        $visitante = texto($fila['visitante'] ?? '', 40);
        $inicio = str_replace('T', ' ', texto($fila['inicio'] ?? '', 16));
        $fecha = DateTime::createFromFormat('Y-m-d H:i', $inicio);
        if ($local === '' || $visitante === '' || !$fecha || $fecha->format('Y-m-d H:i') !== $inicio) continue;

        $pid = (int) ($fila['id'] ?? 0);
        if (in_array($pid, $bloqueados, true)) continue;
        if (in_array($pid, $existentes, true)) {
            q('UPDATE partidos SET local = ?, visitante = ?, inicio = ? WHERE id = ?', [$local, $visitante, $inicio, $pid]);
            $conservar[] = $pid;
        } else {
            q('INSERT INTO partidos (jornada_id, local, visitante, inicio) VALUES (?, ?, ?, ?)', [$id, $local, $visitante, $inicio]);
        }
    }

    // Las filas quitadas en el formulario se borran (con sus pronósticos, por cascada)
    foreach (array_diff($existentes, $conservar) as $pid) {
        q('DELETE FROM partidos WHERE id = ?', [$pid]);
    }
    db()->commit();
    redirigir("jornada.php?id=$id");
}

$partidos = $id ? q('SELECT * FROM partidos WHERE jornada_id = ? ORDER BY inicio, id', [$id])->fetchAll() : [];
$anadir = isset($_GET['anadir']) || isset($_GET['amano']);
// Hueco para el partido nuevo, con la fecha del último partido (suele ser el mismo finde)
if (!$partidos || $anadir) $partidos[] = ['id' => 0, 'local' => '', 'visitante' => '', 'inicio' => end($partidos)['inicio'] ?? '', 'nueva' => true];

function fila_partido(string $i, array $p): void
{
    if ($p['id'] && empezado($p)): ?>
    <div class="fila bloqueada">
        <b><?= e($p['local']) ?> - <?= e($p['visitante']) ?></b>
        <small>🔒 <?= e(fecha_corta($p['inicio'])) ?> · ya ha empezado, no se puede cambiar</small>
    </div>
    <?php return; endif ?>
    <div class="fila" data-tiene-pron="<?= $p['id'] ? 1 : 0 ?>">
        <input type="hidden" name="p[<?= $i ?>][id]" value="<?= (int) $p['id'] ?>">
        <input name="p[<?= $i ?>][local]" value="<?= e($p['local']) ?>" placeholder="Local" list="equipos" required maxlength="40" <?= !empty($p['nueva']) && $GLOBALS['anadir'] ? 'autofocus' : '' ?>>
        <input name="p[<?= $i ?>][visitante]" value="<?= e($p['visitante']) ?>" placeholder="Visitante" list="equipos" required maxlength="40">
        <input type="datetime-local" name="p[<?= $i ?>][inicio]" value="<?= e(str_replace(' ', 'T', $p['inicio'])) ?>" required>
        <button type="button" class="quitar" title="Quitar partido">✕</button>
    </div>
<?php }

cabecera($id ? 'Editar jornada' : 'Nueva jornada', $u);
?>
<div class="estrecho">
    <div class="cabeza">
        <a class="volver" href="<?= $id ? "jornada.php?id=$id" : './' ?>">← Volver</a>
        <h1><?= $id ? 'Editar jornada' : 'Nueva jornada' ?></h1>
    </div>

    <?php if (isset($_GET['amano']) && ($aMano = equipos_a_mano())): ?>
        <div class="banner aviso-mano">
            <span>✍️</span>
            <span><b>Añade a mano: <?= e(implode(', ', $aMano)) ?></b>
            <small>La API gratuita no tiene sus partidos. Rellena el hueco que hay al final de la lista.</small></span>
        </div>
    <?php endif ?>

    <form method="post" class="card form" id="form-jornada">
        <?= campo_csrf() ?>
        <label class="campo">
            <span>Título</span>
            <input name="titulo" value="<?= e($j['titulo']) ?>" placeholder="Jornada 24 de Liga" required maxlength="80" <?= $anadir ? '' : 'autofocus' ?>>
        </label>

        <label class="check">
            <input type="checkbox" name="cuenta" value="1" <?= $j['cuenta'] ? 'checked' : '' ?>>
            <span>Cuenta para la clasificación <small>(desmárcalo en jornadas antiguas ya sumadas a mano)</small></span>
        </label>

        <span class="etiqueta">Partidos</span>
        <div id="filas">
            <?php foreach ($partidos as $i => $p) fila_partido((string) $i, $p); ?>
        </div>
        <template id="plantilla-fila"><?php fila_partido('__i__', ['id' => 0, 'local' => '', 'visitante' => '', 'inicio' => '']) ?></template>
        <button type="button" class="btn btn-ghost" id="anadir">+ Añadir partido</button>

        <datalist id="equipos">
            <?php foreach (equipos_conocidos() as $eq): ?><option value="<?= e($eq) ?>"><?php endforeach ?>
        </datalist>

        <button class="btn">Guardar jornada</button>
    </form>

    <?php if ($id): ?>
        <form method="post" data-confirmar="¿Borrar la jornada con todos sus pronósticos?">
            <?= campo_csrf() ?>
            <button class="btn btn-peligro" name="borrar" value="1">Borrar jornada</button>
        </form>
    <?php endif ?>
</div>
<?php pie();
