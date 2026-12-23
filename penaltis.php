<?php
require __DIR__ . '/inc/penaltis.php';
require __DIR__ . '/inc/penaltis-vistas.php';

$u = requiere_login();
$uid = (int) $u['id'];
pen_poner_al_dia();

$rango = fn(int $min, int $max) => ['options' => ['min_range' => $min, 'max_range' => $max]];

if (es_post()) {
    $duelo = filter_input(INPUT_POST, 'duelo', FILTER_VALIDATE_INT) ?: 0;
    switch (post_texto('accion', 20)) {
        case 'sortear':
            es_admin($u) || prohibido('Solo los administradores pueden hacer el sorteo');
            pen_sortear();
            redirigir('penaltis.php');
        case 'tutorial':
            q('UPDATE usuarios SET tutorial_penaltis = 1 WHERE id = ?', [$uid]);
            redirigir($duelo ? "penaltis.php?jugar=$duelo" : 'penaltis.php');
        case 'lanzar':
            $numero = filter_input(INPUT_POST, 'numero', FILTER_VALIDATE_INT, $rango(1, PEN_TANDAS[2][1]));
            $zona = filter_input(INPUT_POST, 'zona', FILTER_VALIDATE_INT, $rango(1, PEN_ZONAS['tiro']));
            $posicion = filter_input(INPUT_POST, 'posicion', FILTER_VALIDATE_FLOAT, $rango(0, 100));
            $valido = $numero && $zona && $posicion !== false
                && pen_lanzar($duelo, $uid, post_texto('tipo', 10), $numero, $zona, $posicion);
            http_response_code($valido ? 204 : 409);
            exit;
        case 'enviar':
            pen_enviar($duelo, $uid, post_texto('mensaje', PEN_MAX_MENSAJE));
            redirigir('penaltis.php');
        case 'visto':
            $d = pen_duelo($duelo);
            if ($d && pen_tanda_cerrada($d)) pen_marcar_visto($d, $uid);
            http_response_code(204);
            exit;
    }
    prohibido();
}

$jugar = pen_duelo(filter_input(INPUT_GET, 'jugar', FILTER_VALIDATE_INT) ?: 0);
$ver = pen_duelo(filter_input(INPUT_GET, 'ver', FILTER_VALIDATE_INT) ?: 0);

// Primero hay que ver la repetición del duelo propio: ni clasificación ni más tiros hasta entonces
$sinVer = pen_sin_ver($uid);
if ($sinVer && $sinVer['id'] !== ($ver['id'] ?? null)) redirigir('penaltis.php?ver=' . $sinVer['id']);

if ($ver && pen_tanda_cerrada($ver)) {
    vista_repeticion($ver, $u);
} elseif ($jugar && pen_le_toca($jugar, $uid)) {
    $u['tutorial_penaltis'] ? vista_jugar($jugar, $u) : vista_tutorial($jugar, $u);
} elseif ($jugar || $ver) {
    redirigir('penaltis.php');
} else {
    vista_torneo($u, isset($_GET['trofeo']));
}
