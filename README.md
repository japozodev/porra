# Porra

Porra semanal entre amigos. PHP 8.1+ y SQLite, sin dependencias, sin build, sin servicios externos.

## Local

```sh
php -S localhost:8000          # http://localhost:8000
php inc/admin.php claves       # contraseñas nuevas para todos (no hay contraseña por defecto)
php inc/avisos.php --simular   # ver qué avisos por correo se mandarían ahora
php inc/admin.php token KEY    # API key de football-data.org (se guarda fuera de la web)
php inc/sync.php               # sincronizar calendario, resultados y escudos
```

## Automatización (football-data.org, plan gratuito)

- **Propuestas**: jornadas de Liga con los equipos seguidos (por defecto Madrid, Barça, Atleti,
  Athletic y Sevilla; se cambian en el Panel) y semanas de Champions con equipos españoles.
  Salen en el inicio y en el Panel → Crear / Añadir / Descartar. Si ya existe la jornada, se añaden.
- **Jornada especial** (Panel): cualquier competición del plan gratuito (Mundial, Eurocopa,
  Champions, Premier…) → marcar los partidos más golosos → crear.
- **Resultados**: final con prórroga, sin penaltis. Solo se rellenan si nadie lo ha puesto a mano.
- **Horarios**: los partidos enlazados se ajustan a la hora oficial mientras no hayan empezado.
- **Enlace automático**: los partidos escritos a mano se enlazan con la API si coinciden equipos y fecha (±6 días).
- **Escudos**: se descargan de crests.football-data.org (solo PNG o SVG sin scripts) y se sirven desde aquí.
- Europa League y Copa del Rey no están en el plan gratuito: se añaden a mano.
- **Equipos fuera de la API** (Cultural Leonesa; se cambian en el Panel): sus partidos se leen de la página
  de calendario de Marca (`calendario_marca` en `inc/config.php`) cada 6 horas, y cada 30 minutos en día de
  partido mientras falte el resultado. Entran solos en la jornada de Liga de ese fin de semana, con escudo.
  El resultado se rellena si Marca lo tiene (solo con el partido acabado y si nadie lo ha puesto a mano);
  si no, va a mano. Sin hora publicada, el partido queda a las 12:00 hasta que Marca la fije.
  Si Marca cambia la web, el error sale en el Panel y se vuelve a pedir añadirlos a mano.

## Estructura

| Ruta | Qué es |
|---|---|
| `index.php` `jornada.php` `editar.php` `perfil.php` `panel.php` `especial.php` `historico.php` `liga.php` `login.php` `salir.php` `avatar.php` `escudo.php` | Únicos PHP accesibles desde la web |
| `inc/` | Librería (`lib.php`), API de fútbol (`futbol.php`), config y tareas de consola (`admin.php`, `avisos.php`, `sync.php`). Bloqueada a la web |
| `assets/` | CSS, JS y fuentes (alojadas aquí: nada se carga de terceros) |
| `data/` | Solo en local. En Plesk los datos van a `private/porra/`, fuera de la web |

Reglas: 1 punto por resultado exacto. Todos ven los pronósticos de todos; cada uno solo edita
el suyo y solo hasta la hora de inicio. El resultado real lo pone cualquiera una vez empezado
el partido. Las jornadas con "Cuenta para la clasificación" desmarcado (históricas) no suman.

## Seguridad

- **Datos fuera de la web**: si existe `private/` de Plesk (junto a `httpdocs`), BD, clave y fotos van ahí.
- **Sin contraseña por defecto**: aleatorias por consola; mínimo 8 caracteres al cambiarlas.
- **Fuerza bruta**: 5 fallos por IP o 10 por usuario en 15 min → bloqueo (429).
- **Sesión**: cookie HttpOnly, Secure, SameSite=Lax, firmada con HMAC e invalidada al cambiar la contraseña.
- **CSRF**: token en todos los formularios + comprobación de Origin.
- **XSS**: todo escapado + CSP estricta (`script-src 'self'`, sin inline, sin terceros).
- **Subidas**: solo JPEG reales ≤1 MB, guardados fuera de la web, recodificados con GD (si existe)
  y servidos por `avatar.php` solo con sesión. Nada subido es ejecutable ni accesible por URL directa.
- **Cabeceras**: HSTS, nosniff, frame-ancestors none, noindex, no-store. HTTPS forzado.
- **Apache** (`.htaccess`): sin listado de carpetas; solo los PHP de entrada son ejecutables;
  ocultos, `.sqlite`, `.key`, `.md`, `.zip`… denegados.

## Despliegue (Plesk → https://japozo.dev/Porra)

1. Sube a `httpdocs/Porra/` todo **excepto** `data/porra.sqlite`, `data/secret.key` y cualquier zip.
2. Sube la BD local a `/private/porra/porra.sqlite` (crea la carpeta en el Administrador de archivos).
   Si no existe `private/`, súbela a `httpdocs/Porra/data/`.
3. Plesk → PHP: solo COMPROBAR que la versión es 8.1+ con `pdo_sqlite` (y `gd`). No cambies nada a nivel
   de dominio: afectaría al resto de webs del dominio. La Porra ya oculta errores y fuerza HTTPS por su cuenta.
4. (Sin cambios de dominio) El certificado SSL del dominio ya existente sirve tal cual.
5. Plesk → Tareas programadas, tipo "Ejecutar script PHP":
   - cada minuto (`* * * * *`): `httpdocs/Porra/inc/avisos.php` (revisa que `correo_remitente` sea del dominio)
   - cada 10 minutos (`*/10 * * * *`): `httpdocs/Porra/inc/sync.php`
   - Por SSH una vez: `php inc/admin.php token TU_KEY` (o crea `private/porra/football-data.token` con la key).
6. Comprueba que dan **403/404**: `/Porra/inc/config.php`, `/Porra/inc/admin.php`, `/Porra/data/`,
   `/Porra/README.md`, `/Porra/.htaccess`.
   Si Plesk sirve solo con nginx (sin Apache), los `.htaccess` no se aplican: añade en
   *Apache & nginx Settings → Additional nginx directives*:
   ```
   location ~ ^/Porra/(inc|data)/ { deny all; }
   location ~ ^/Porra/.*\.(sqlite|key|md|zip)$ { deny all; }
   location ~ ^/Porra/.*/?\. { deny all; }
   ```
   (Todas limitadas a /Porra: no tocan el resto del dominio ni /.well-known, que usa Let's Encrypt.)
   ```
   ```
7. Para resetear contraseñas con SSH: `php inc/admin.php claves` (o `clave NOMBRE`, `desbloquear`).
