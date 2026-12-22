<?php
// Si alguien abre este archivo directamente por URL: 404 (el servidor no aplica .htaccess a los .php)
if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(404);
    exit;
}

// Del 1 de diciembre al 6 de enero
function es_navidad(): bool
{
    $dia = date('md');
    return $dia >= '1201' || $dia <= '0106';
}

function banner_navidad(): void
{ ?>
    <section class="navidad" aria-label="Felicitación de Navidad">
        <svg viewBox="0 0 184 236" aria-hidden="true">
        <ellipse cx="84" cy="228" rx="66" ry="7" fill="#000" opacity=".28"/>
        <path d="M54 180h26v30H54Z" fill="#b01c30"/><path d="M50 205h31v21H40q-3-13 10-14Z" fill="#1b2420"/>
        <path d="M90 180h26v14H90Z" fill="#b01c30"/>
        <svg x="98" y="194" width="34" height="34" viewBox="0 0 40 40">
        <circle cx="20" cy="20" r="19" fill="#fff"/>
        <path d="m20 12 7.6 5.5-2.9 9h-9.4l-2.9-9ZM14 2.5 20 6l6-3.5a19 19 0 0 0-12 0ZM38.5 16l-4.5 4 1.5 7a19 19 0 0 0 3-11ZM30.5 35.5l-1.5-5-6 1.5-1 6.8a19 19 0 0 0 8.5-3.3ZM9.5 35.5l1.5-5 6 1.5 1 6.8a19 19 0 0 1-8.5-3.3ZM1.5 16 6 20l-1.5 7a19 19 0 0 1-3-11Z" fill="#1b2420"/>
        <path d="M20 12V6M27.6 17.5 34 20M24.7 26.5 29 30.5M15.3 26.5 11 30.5M12.4 17.5 6 20" stroke="#1b2420" stroke-width="1.3"/>
        </svg>
        <path d="M89 188h28q17 0 18 11H89Z" fill="#1b2420"/>
        <path d="M50 118C26 124 16 144 38 156" fill="none" stroke="#b01c30" stroke-width="21" stroke-linecap="round"/>
        <path d="M52 98c-22 20-27 58-20 82h104c7-24 2-62-20-82Z" fill="#d7263d"/>
        <rect x="28" y="174" width="112" height="14" rx="7" fill="#fff"/>
        <path d="M30 146h108v14H30Z" fill="#1b2420"/><rect x="72" y="143" width="24" height="20" rx="4" fill="#ffc93c"/><rect x="78" y="149" width="12" height="8" fill="#1b2420"/>
        <circle cx="40" cy="156" r="10" fill="#1b2420"/>
        <path d="M118 120c26 0 42-14 45-34" fill="none" stroke="#d7263d" stroke-width="21" stroke-linecap="round"/>
        <path d="m152 82 22 3" stroke="#fff" stroke-width="11" stroke-linecap="round"/>
        <circle cx="165" cy="66" r="11" fill="#1b2420"/><path d="m156 64-5-6" stroke="#1b2420" stroke-width="7" stroke-linecap="round"/>
        <svg x="24" y="0" width="120" height="129" viewBox="0 0 140 150">
        <path d="M28 60C32 22 60 3 88 9c26 6 40 30 37 58-6-11-13-18-21-21 3 5 5 10 6 14Z" fill="#d7263d"/>
        <path d="M88 9c26 6 40 30 37 58-6-11-13-18-21-21C102 32 98 20 88 9Z" fill="#b01c30"/>
        <ellipse cx="70" cy="76" rx="37" ry="32" fill="#f7cba8"/>
        <path d="M31 70c-9 14-8 27-3 34-1 12 6 20 14 22 4 10 13 14 19 13 3 5 6 7 9 9 3-2 6-4 9-9 6 1 15-3 19-13 8-2 15-10 14-22 5-7 6-20-3-34-1 14-9 22-20 20H51c-11 2-19-6-20-20Z" fill="#fff"/>
        <path d="M44 112c3 8 9 12 15 12M96 112c-3 8-9 12-15 12M66 134c2 2 6 2 8 0" fill="none" stroke="#cfdbe0" stroke-width="2.5" stroke-linecap="round"/>
        <path d="M59 101q11 15 22 0Z" fill="#9c2434"/>
        <path d="M70 93c-9-8-25-6-32 7 12 8 26 7 32-1 6 8 20 9 32 1-7-13-23-15-32-7Z" fill="#fff" stroke="#cfdbe0" stroke-width="1.5"/>
        <circle cx="46" cy="87" r="6.5" fill="#f08f7f" opacity=".6"/><circle cx="94" cy="87" r="6.5" fill="#f08f7f" opacity=".6"/>
        <ellipse cx="70" cy="88" rx="7.5" ry="6.5" fill="#ec9a7b"/>
        <circle cx="57" cy="78" r="3.8" fill="#26201d"/><circle cx="83" cy="78" r="3.8" fill="#26201d"/>
        <circle cx="58.3" cy="76.7" r="1.2" fill="#fff"/><circle cx="84.3" cy="76.7" r="1.2" fill="#fff"/>
        <path d="M50 71q6-5 12-1M78 70q6-4 12 1" fill="none" stroke="#fff" stroke-width="3.5" stroke-linecap="round"/>
        <rect x="24" y="49" width="92" height="18" rx="9" fill="#fff"/><path d="M33 63h74" stroke="#cfdbe0" stroke-width="2" stroke-linecap="round"/>
        <circle cx="124" cy="72" r="11" fill="#fff"/><path d="M118 79q6 4 12-1" fill="none" stroke="#cfdbe0" stroke-width="2" stroke-linecap="round"/>
        </svg>
        </svg>
        <div><h2>Feliz<br>Navidad</h2><p>Edu, Joserra, Carlos, Pascu y Pozo</p></div>
    </section>
<?php }
