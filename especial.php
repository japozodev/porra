<?php
// Jornada especial: elegir competición y fechas, marcar los partidos más golosos y crear la jornada.
require __DIR__ . '/inc/futbol.php';

$u = requiere_admin(); // en POST también comprueba el token CSRF

$comp = $_GET['comp'] ?? 'CL';
if (!is_string($comp) || !isset(COMPETICIONES[$comp])) $comp = 'CL';

$fecha = fn($v, $defecto) => is_string($v) && DateTime::createFromFormat('!Y-m-d', $v) ? $v : $defecto;
$desde = $fecha($_GET['desde'] ?? null, date('Y-m-d'));
$hasta = $fecha($_GET['hasta'] ?? null, date('Y-m-d', strtotime('+7 days')));
if ($hasta < $desde) $hasta = $desde;
if (strtotime($hasta) - strtotime($desde) > 31 * 86400) $hasta = date('Y-m-d', strtotime("$desde +31 days"));

if (es_post()) {
    $titulo = post_texto('titulo', 80);
    $ids = array_slice(array_map('intval', post_array('ids')), 0, 30);
    if ($titulo !== '' && $ids) {
        redirigir('jornada.php?id=' . crear_jornada_desde_calendario($titulo, $ids));
    }
}

// Pedimos a la API como mucho una vez cada 10 minutos por búsqueda
$error = null;
if (api_token()) {
    $claveCache = "busqueda_{$comp}_{$desde}_{$hasta}";
    if (time() - (int) ajuste($claveCache, 0) > 600) {
        try {
            $r = api_get("competitions/$comp/matches", ['dateFrom' => $desde, 'dateTo' => $hasta]);
            guardar_calendario($r['matches'] ?? [], $comp);
            guardar_ajuste($claveCache, time());
        } catch (Throwable $e) {
            error_log($e->getMessage());
            $error = 'No se pudo consultar football-data.org. Inténtalo en un minuto.';
        }
    }
} else {
    $error = 'Falta configurar la API key de football-data.org.';
}

$partidos = q("SELECT c.*, (SELECT jornada_id FROM partidos p WHERE p.api_id = c.api_id) AS ya_en
               FROM calendario c
               WHERE c.competicion = ? AND c.inicio >= ? AND c.inicio < ?
               ORDER BY c.inicio", [$comp, $desde, date('Y-m-d', strtotime("$hasta +1 day"))])->fetchAll();

$porDia = [];
foreach ($partidos as $c) $porDia[fecha_corta($c['inicio'])][] = $c;

cabecera('Jornada especial', $u);
?>
<div class="estrecho especial">
    <a class="volver" href="panel.php">← Panel</a>
    <h1>Jornada especial</h1>

    <form method="get" class="card form filtros">
        <label class="campo">
            <span>Competición</span>
            <select name="comp">
                <?php foreach (COMPETICIONES as $codigo => $nombre): ?>
                    <option value="<?= $codigo ?>" <?= $codigo === $comp ? 'selected' : '' ?>><?= e($nombre) ?></option>
                <?php endforeach ?>
            </select>
        </label>
        <div class="dos">
            <label class="campo"><span>Desde</span><input type="date" name="desde" value="<?= e($desde) ?>"></label>
            <label class="campo"><span>Hasta</span><input type="date" name="hasta" value="<?= e($hasta) ?>"></label>
        </div>
        <button class="btn btn-ghost">Buscar partidos</button>
    </form>

    <?php if ($error): ?><p class="error"><?= e($error) ?></p><?php endif ?>

    <?php if ($partidos): ?>
        <form method="post" class="card form">
            <?= campo_csrf() ?>
            <label class="campo">
                <span>Título</span>
                <input name="titulo" required maxlength="80" value="<?= e(COMPETICIONES[$comp]) ?> · <?= e(date('j/n', strtotime($desde))) ?>">
            </label>
            <span class="etiqueta">Marca los más golosos</span>
            <?php foreach ($porDia as $dia => $lista): ?>
                <div class="dia"><?= e($dia) ?></div>
                <?php foreach ($lista as $c): ?>
                    <label class="goloso <?= $c['ya_en'] ? 'usado' : '' ?>">
                        <input type="checkbox" name="ids[]" value="<?= (int) $c['api_id'] ?>" <?= $c['ya_en'] ? 'disabled' : '' ?>>
                        <span class="lado"><?= escudo($c['local'], $c['local_id']) ?><span><?= e($c['local']) ?></span></span>
                        <b><?= date('H:i', strtotime($c['inicio'])) ?></b>
                        <span class="lado der"><span><?= e($c['visitante']) ?></span><?= escudo($c['visitante'], $c['visitante_id']) ?></span>
                    </label>
                <?php endforeach ?>
            <?php endforeach ?>
            <button class="btn">Crear jornada especial</button>
        </form>
    <?php elseif (!$error): ?>
        <div class="card vacio"><p>No hay partidos de <?= e(COMPETICIONES[$comp]) ?> en esas fechas.</p></div>
    <?php endif ?>
</div>
<?php pie();
