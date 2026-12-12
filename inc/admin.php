<?php
// Herramienta de administración. SOLO por consola (SSH o local):
//   php inc/admin.php claves            → contraseña nueva y aleatoria para todos
//   php inc/admin.php clave Pascu       → contraseña nueva para uno
//   php inc/admin.php desbloquear       → borra los intentos fallidos de login
//   php inc/admin.php token TU_KEY      → guarda la API key de football-data.org (fuera de la web)
//   php inc/admin.php rol Carlos admin  → cambia el rol (admin | usuario)
//   php inc/admin.php roles             → lista quién es admin
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/lib.php';

function clave_aleatoria(): string
{
    $abc = 'abcdefghjkmnpqrstuvwxyz23456789'; // sin caracteres que se confunden (l, 1, o, 0, i)
    $c = '';
    for ($i = 0; $i < 10; $i++) $c .= $abc[random_int(0, strlen($abc) - 1)];
    return substr($c, 0, 5) . '-' . substr($c, 5);
}

function poner_clave(array $u): void
{
    $clave = clave_aleatoria();
    q('UPDATE usuarios SET pass = ? WHERE id = ?', [password_hash($clave, PASSWORD_DEFAULT), $u['id']]);
    printf("  %-10s %s\n", $u['nombre'], $clave);
}

$orden = $argv[1] ?? '';
switch ($orden) {
    case 'claves':
        echo "Contraseñas nuevas (se cierran las sesiones abiertas):\n";
        foreach (usuarios() as $u) poner_clave($u);
        break;
    case 'clave':
        $u = q('SELECT * FROM usuarios WHERE nombre = ?', [$argv[2] ?? ''])->fetch();
        if (!$u) exit("No existe ese usuario\n");
        poner_clave($u);
        break;
    case 'token':
        $token = trim($argv[2] ?? '');
        if (!preg_match('/^[a-f0-9]{32}$/i', $token)) exit("La key de football-data.org son 32 caracteres hexadecimales\n");
        $f = ruta_datos('football-data.token');
        file_put_contents($f, $token, LOCK_EX);
        chmod($f, 0600);
        echo "API key guardada en $f\n";
        break;
    case 'rol':
        $rol = $argv[3] ?? '';
        if (!in_array($rol, ['admin', 'usuario'], true)) exit("Rol: admin o usuario\n");
        $st = q('UPDATE usuarios SET admin = ? WHERE nombre = ?', [$rol === 'admin' ? 1 : 0, $argv[2] ?? '']);
        echo $st->rowCount() ? "{$argv[2]} ahora es $rol\n" : "No existe ese usuario\n";
        break;
    case 'roles':
        foreach (q('SELECT nombre, admin FROM usuarios ORDER BY orden') as $r) printf("  %-10s %s\n", $r['nombre'], $r['admin'] ? 'admin' : 'usuario');
        break;
    case 'desbloquear':
        q('DELETE FROM intentos');
        echo "Intentos borrados\n";
        break;
    default:
        echo "Uso: php inc/admin.php claves | clave NOMBRE | desbloquear | token KEY | rol NOMBRE admin|usuario | roles\n";
        echo 'Datos en: ' . cfg('datos') . "\n";
}
