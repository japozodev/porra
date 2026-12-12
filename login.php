<?php
require __DIR__ . '/inc/lib.php';

if (usuario()) redirigir('./');

$error = null;
$elegido = filter_input(INPUT_POST, 'usuario', FILTER_VALIDATE_INT) ?: 0;

if (es_post()) {
    comprobar_csrf();
    $pass = $_POST['pass'] ?? '';
    $u = q('SELECT * FROM usuarios WHERE id = ?', [$elegido])->fetch();

    if (!$u) {
        $error = 'Elige quién eres';
    } elseif (login_bloqueado($u['id'])) {
        http_response_code(429);
        $error = 'Demasiados intentos. Espera 15 minutos.';
    } elseif (is_string($pass) && strlen($pass) <= 200 && $u['pass'] !== '' && password_verify($pass, $u['pass'])) {
        iniciar_sesion($u);
        redirigir('./');
    } else {
        registrar_fallo($u['id']);
        usleep(400_000); // frena a los bots
        $error = 'Contraseña incorrecta';
    }
}

cabecera('Entrar');
?>
<form method="post" class="login">
    <?= campo_csrf() ?>
    <div class="login-cab">
        <div class="balon-grande">⚽</div>
        <h1>¿Quién eres?</h1>
        <p class="pista">Solo te la pedimos una vez en este dispositivo</p>
    </div>
    <div class="quien">
        <?php foreach (usuarios() as $u): ?>
            <label>
                <input type="radio" name="usuario" value="<?= $u['id'] ?>" required <?= $elegido === $u['id'] ? 'checked' : '' ?>>
                <?= avatar(['id' => $u['id'], 'nombre' => $u['nombre']]) /* sin foto: las fotos solo se ven con sesión */ ?>
                <span><?= e($u['nombre']) ?></span>
            </label>
        <?php endforeach ?>
    </div>
    <input type="password" name="pass" placeholder="Contraseña" required maxlength="200" autocomplete="current-password">
    <?php if ($error): ?><p class="error"><?= e($error) ?></p><?php endif ?>
    <button class="btn">Saltar al campo</button>
</form>
<?php pie();
