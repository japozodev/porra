# Porra

Porra de fútbol entre amigos. Cada semana pronosticamos los resultados de los partidos que nos interesan y gana quien más resultados exactos acierta. Antes la llevábamos en una nota de Google Keep; ahora va sola.

En uso en [japozo.dev/Porra](https://japozo.dev/Porra/). Es privada, solo entra el grupo, así que aquí van unas capturas.

![Inicio en escritorio: clasificación y jornadas abiertas con los pronósticos de cada uno](.github/capturas/escritorio-inicio.webp)

![En el móvil: inicio, histórico con los aciertos en dorado y la página de LaLiga](.github/capturas/movil.webp)

PHP 8.1 y SQLite, sin dependencias, sin build y sin servicios de terceros en el navegador. Se sube por FTP a cualquier hosting con PHP y funciona.

## Qué hace

- **Jornadas que se crean solas.** Lee el calendario de [football-data.org](https://www.football-data.org/) y propone las jornadas de Liga en las que juegan nuestros equipos y las semanas de Champions con equipos españoles. Un admin las crea con un toque.
- **Jornadas especiales.** Mundial, Eurocopa, Premier... se eligen los partidos más golosos de cualquier competición del plan gratuito.
- **Resultados y horarios al día.** Los resultados se rellenan solos al acabar el partido (sin contar penaltis) y los horarios se corrigen si la liga los cambia. Si alguien lo ha puesto a mano, se respeta.
- **Equipos que no están en la API.** La Cultural Leonesa juega en Primera RFEF y no sale en football-data.org, así que sus partidos se sacan del calendario de Marca: cada 6 horas, y cada 30 minutos en día de partido mientras falte el resultado. Si Marca cambia la web, el panel avisa y se añaden a mano.
- **Avisos por correo.** Si falta tu pronóstico y el partido empieza en 10 minutos, te llega un correo. Al terminar cada jornada, un resumen con los aciertos de todos.
- **LaLiga.** Resultados por jornada y clasificación de Primera, con los equipos que seguimos destacados.
- **Histórico.** Las jornadas cerradas con los aciertos de cada uno en dorado, y en la clasificación, la lista de aciertos de cada jugador.
- **Cromos.** De vez en cuando toca un sobre con una foto de cuando jugábamos. Se rasga con dos dedos y el cromo se queda en el álbum del perfil. Para repartir uno nuevo basta con subir `cromos/N.jpg` a la carpeta de datos.
- **Torneo de penaltis.** Liguilla a doble vuelta y eliminatorias en Navidad. Cada uno tira y para cuando quiere dentro de su día, y al enviar los dos sale la repetición animada en pixel art.
- **Perfil.** Foto, correo para los avisos y cambio de contraseña.

![Página de LaLiga en escritorio: jornada y clasificación](.github/capturas/escritorio-liga.webp)

Reglas: 1 punto por resultado exacto. Todos ven los pronósticos de todos, pero cada uno solo edita el suyo y hasta que empieza el partido.

## Seguridad

Es una web pequeña, pero está en internet con datos de gente real, así que va cerrada a conciencia:

- **Datos fuera de la web.** La base de datos, la clave de sesión, el token de la API y las fotos van en una carpeta que el servidor no sirve.
- **Sin contraseñas por defecto.** Se generan aleatorias por consola; para cambiarlas, mínimo 8 caracteres.
- **Fuerza bruta.** 5 fallos por IP o 10 por usuario en 15 minutos bloquean el login (429).
- **Sesión sin estado.** Cookie `HttpOnly`, `Secure` y `SameSite=Lax`, firmada con HMAC e invalidada al cambiar la contraseña.
- **CSRF.** Token en todos los formularios y comprobación de `Origin`.
- **XSS.** Todo se escapa al pintar y la CSP es estricta: `script-src 'self'`, sin scripts inline ni de terceros. Las fuentes y los escudos se sirven desde aquí.
- **Subidas.** Solo JPEG reales de 1 MB como mucho, recodificados con GD y servidos por PHP con sesión. Nada subido se puede ejecutar ni abrir por URL.
- **SQL.** Todas las consultas van preparadas.
- **Servidor.** HSTS, `nosniff`, `frame-ancestors 'none'` y `noindex`. Solo los PHP de entrada son accesibles; `inc/` y `data/` devuelven 404 aunque el servidor ignore el `.htaccess`.
- **Escudos.** Se descargan de la API solo si son PNG o SVG sin scripts, y se sirven con una CSP que bloquea cualquier cosa ejecutable.

## Probarla en local

```sh
php -S localhost:8000          # http://localhost:8000
php inc/admin.php claves       # contraseñas para los usuarios de inc/config.php
php inc/admin.php token KEY    # API key gratuita de football-data.org (opcional)
php inc/sync.php               # calendario, resultados y escudos
php inc/avisos.php --simular   # qué correos se mandarían ahora, sin enviarlos
```

Sin API key funciona igual: las jornadas se crean a mano y los escudos salen como iniciales de color.

## Estructura

| Ruta | Qué es |
|---|---|
| `index.php`, `jornada.php`, `liga.php`, `historico.php`... | Páginas. Son los únicos PHP accesibles desde la web |
| `inc/lib.php` | Base de datos y migraciones, sesión, CSRF, cabeceras y utilidades |
| `inc/futbol.php` | football-data.org, calendario de Marca, propuestas de jornada y escudos |
| `inc/cromos.php` | Sobres y álbum de cromos |
| `inc/penaltis.php`, `inc/penaltis-vistas.php` | Torneo de penaltis: reglas, calendario y pantallas |
| `inc/correo.php` | Correos de aviso y de resumen de jornada |
| `inc/admin.php`, `inc/sync.php`, `inc/avisos.php` | Tareas de consola y del cron |
| `inc/config.php` | Usuarios iniciales, admins, URL y remitente |
| `assets/` | CSS, JS y fuentes (Barlow) |

## Despliegue

1. Subir el repo a una carpeta del hosting (sin la base de datos ni las claves de `data/` si se ha probado en local).
2. Si el hosting tiene una carpeta privada junto a la pública (en Plesk, `private/`), la porra la usa sola para los datos. Si no, usa `data/`, que va bloqueada.
3. Dos tareas programadas: `inc/avisos.php` cada minuto e `inc/sync.php` cada 10 minutos.
4. Si el servidor es solo nginx y no lee `.htaccess`, bloquear `inc/`, `data/` y los archivos ocultos en su configuración.
