<?php
// Jornadas terminadas (y las importadas del Keep), de la más reciente a la más antigua
require __DIR__ . '/inc/lib.php';

$u = requiere_login();
$jornadas = jornadas_historico();
$usuarios = usuarios();

cabecera('Histórico', $u);
?>
<div class="cabeza">
    <a class="volver" href="./">← Inicio</a>
    <h1>📜 Histórico</h1>
</div>

<?php if (!$jornadas): ?>
    <div class="card vacio"><p>Todavía no ha terminado ninguna jornada.</p></div>
<?php endif ?>

<div class="grid">
    <?php foreach ($jornadas as $j) tarjeta_jornada($j, $u, $usuarios); ?>
</div>
<?php pie();
