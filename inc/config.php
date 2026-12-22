<?php
// Si alguien abre este archivo directamente por URL: 404 (el servidor no aplica .htaccess a los .php)
if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(404);
    exit;
}
// Configuración de la porra.
return [
    'zona_horaria' => 'Europe/Madrid',

    // Carpeta de datos (BD, clave secreta, fotos). Si existe el directorio
    // "private" de Plesk (junto a httpdocs) se usa ese: queda FUERA de la web.
    // Si no, se usa ./data, que va protegida por .htaccess.
    'datos' => getenv('PORRA_DATOS') ?: (function () {
        $privado = dirname(__DIR__, 3) . '/private';
        return @is_dir($privado) && @is_writable($privado) ? $privado . '/porra' : dirname(__DIR__) . '/data';
    })(),

    // URL pública (para los enlaces de los correos) y remitente de los avisos
    'url' => 'https://japozo.dev/Porra/',
    'correo_remitente' => 'porra@japozo.dev',
    'aviso_minutos' => 10, // avisar si falta el pronóstico y el partido empieza en <= N minutos

    // Calendario de los equipos fuera de la API (Cultural…): página de Marca de su liga y grupo.
    // Si la Cultural cambia de categoría, se cambia aquí.
    // Va la URL final: no se siguen redirecciones.
    'calendario_marca' => 'https://www.marca.com/futbol/primera-rfef/grupo-1-calendario.shtml',

    // Administradores: crean jornadas, ponen resultados y usan el panel. Solo se aplica
    // al migrar la BD; después se cambia con: php inc/admin.php rol NOMBRE admin|usuario
    'admins' => ['Pozo', 'Carlos'],

    // nombre => puntos iniciales (clasificación arrastrada del Keep).
    // Solo se usa al crear la BD. Las contraseñas se generan con: php inc/admin.php claves
    'usuarios' => [
        'Pozo'    => 6,
        'Pascu'   => 14,
        'Edu'     => 11,
        'JoseRa'  => 10,
        'Carlos'  => 7,
    ],
];
