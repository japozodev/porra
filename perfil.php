<?php
require __DIR__ . '/inc/lib.php';

$u = requiere_login(); // en POST también comprueba el token CSRF
$msg = $error = $msgEmail = $errorEmail = null;

if (es_post()) {
    $accion = post_texto('accion', 20);

    if ($accion === 'foto') {
        guardar_foto($u, $_FILES['foto'] ?? null) || prohibido('Imagen no válida');
        exit('ok');
    }

    if ($accion === 'quitar-foto') {
        @unlink(ruta_datos('avatares') . '/' . $u['id'] . '.jpg');
        q('UPDATE usuarios SET avatar = NULL WHERE id = ?', [$u['id']]);
        redirigir('perfil.php');
    }

    if ($accion === 'email') {
        $email = post_texto('email', 120);
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errorEmail = 'Ese correo no parece válido';
        } else {
            q('UPDATE usuarios SET email = ? WHERE id = ?', [$email ?: null, $u['id']]);
            $u['email'] = $email ?: null;
            $msgEmail = $email ? 'Te avisaremos ' . cfg('aviso_minutos') . ' min antes si te falta un pronóstico ✓' : 'Avisos desactivados';
        }
    }

    if ($accion === 'pass') {
        $nueva = $_POST['nueva'] ?? '';
        if (!is_string($nueva) || !password_verify((string) ($_POST['actual'] ?? ''), $u['pass'])) {
            $error = 'La contraseña actual no es correcta';
        } elseif (strlen($nueva) < 8 || strlen($nueva) > 200) {
            $error = 'Mínimo 8 caracteres';
        } elseif ($nueva !== ($_POST['repetir'] ?? '')) {
            $error = 'Las contraseñas no coinciden';
        } else {
            $u['pass'] = password_hash($nueva, PASSWORD_DEFAULT);
            q('UPDATE usuarios SET pass = ? WHERE id = ?', [$u['pass'], $u['id']]);
            iniciar_sesion($u); // la firma depende del hash: se cierran las demás sesiones
            $msg = 'Contraseña cambiada ✓';
        }
    }
}

/**
 * Guarda la foto FUERA de la web. Solo se aceptan JPEG reales de tamaño razonable;
 * si el servidor tiene GD se vuelve a codificar desde los píxeles, lo que elimina
 * cualquier contenido escondido en el archivo (y los metadatos EXIF/GPS).
 */
function guardar_foto(array $u, mixed $f): bool
{
    if (!is_array($f) || ($f['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) return false;
    if ($f['size'] > 1_000_000) return false;
    $info = @getimagesize($f['tmp_name']);
    if (!$info || $info[2] !== IMAGETYPE_JPEG || $info[0] > 2000 || $info[1] > 2000) return false;

    $dir = ruta_datos('avatares');
    if (!is_dir($dir)) mkdir($dir, 0770, true);
    $destino = "$dir/{$u['id']}.jpg";
    $tmp = "$destino.tmp";

    if (function_exists('imagecreatefromjpeg')) {
        $img = @imagecreatefromjpeg($f['tmp_name']);
        if (!$img) return false;
        $lado = min(imagesx($img), imagesy($img));
        $limpia = imagecreatetruecolor(320, 320);
        imagecopyresampled($limpia, $img, intdiv(imagesx($img) - $lado, 2), intdiv(imagesy($img) - $lado, 2), 0, 0, 320, 320, $lado, $lado);
        $ok = imagejpeg($limpia, $tmp, 85);
        if (!$ok) return false;
    } elseif (!move_uploaded_file($f['tmp_name'], $tmp)) {
        return false;
    }

    @chmod($tmp, 0640);
    rename($tmp, $destino);
    q('UPDATE usuarios SET avatar = ? WHERE id = ?', [time(), $u['id']]);
    return true;
}

cabecera('Mi perfil', $u);
?>
<div class="estrecho perfil">
    <a class="volver" href="./">← Inicio</a>

    <div class="ficha">
        <label class="foto" title="Cambiar foto">
            <?= avatar($u, 'grande') ?>
            <span class="camara">📷</span>
            <input type="file" accept="image/*" id="subir-foto" data-csrf="<?= token_csrf() ?>" hidden>
        </label>
        <h1><?= e($u['nombre']) ?></h1>
        <p class="pista" id="estado-foto">Toca la foto para cambiarla</p>
        <?php if ($u['avatar']): ?>
            <form method="post">
                <?= campo_csrf() ?>
                <button class="enlace" name="accion" value="quitar-foto">Quitar foto</button>
            </form>
        <?php endif ?>
    </div>

    <a class="accion" href="album.php">
        <span>🃏</span><b>Álbum de cromos</b><small>Los que te han ido tocando en los sobres</small>
    </a>

    <form method="post" class="card form avisos">
        <?= campo_csrf() ?>
        <input type="hidden" name="accion" value="email">
        <h2>🔔 Avisos por correo</h2>
        <p class="pista">Si un partido va a empezar y no has puesto pronóstico, te escribimos <?= (int) cfg('aviso_minutos') ?> minutos antes. Déjalo vacío para no recibir nada.</p>
        <input type="email" name="email" value="<?= e($u['email'] ?? '') ?>" placeholder="tu@correo.com" maxlength="120" autocomplete="email">
        <?php if ($errorEmail): ?><p class="error"><?= e($errorEmail) ?></p><?php endif ?>
        <?php if ($msgEmail): ?><p class="ok"><?= e($msgEmail) ?></p><?php endif ?>
        <button class="btn btn-ghost">Guardar correo</button>
    </form>

    <details class="card" <?= $error || $msg ? 'open' : '' ?>>
        <summary>🔑 Cambiar contraseña</summary>
        <form method="post" class="form">
            <?= campo_csrf() ?>
            <input type="hidden" name="accion" value="pass">
            <input type="password" name="actual" placeholder="Contraseña actual" required maxlength="200" autocomplete="current-password">
            <input type="password" name="nueva" placeholder="Nueva (mínimo 8 caracteres)" required minlength="8" maxlength="200" autocomplete="new-password">
            <input type="password" name="repetir" placeholder="Repite la nueva" required minlength="8" maxlength="200" autocomplete="new-password">
            <?php if ($error): ?><p class="error"><?= e($error) ?></p><?php endif ?>
            <?php if ($msg): ?><p class="ok"><?= e($msg) ?></p><?php endif ?>
            <button class="btn">Guardar</button>
        </form>
    </details>

    <form method="post" action="salir.php">
        <?= campo_csrf() ?>
        <button class="btn btn-ghost ancho">Cerrar sesión en este móvil</button>
    </form>
</div>
<?php pie();
