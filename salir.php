<?php
require __DIR__ . '/inc/lib.php';

// Solo por POST con token (un enlace malicioso no puede cerrarte la sesión)
if (!es_post()) redirigir('perfil.php');
requiere_login();
cerrar_sesion();
redirigir('login.php');
