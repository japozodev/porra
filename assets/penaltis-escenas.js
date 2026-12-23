function pintarMarcador(c, { filas, casillas, turno }, x = 9, y = 9) {
  const nombres = Math.max(...filas.map((f) => anchoMini(f.nombre.toUpperCase()))) + 8;
  const cuadros = casillas * 12 + 1;
  const marco = (borde, color) => {
    c.fillStyle = color;
    c.fillRect(x - borde, y + 10 - borde, nombres + cuadros + borde * 2, 27 + borde * 2);
    c.fillRect(x + nombres - borde, y - borde, cuadros + borde * 2, 12 + borde * 2);
  };
  marco(3, '#ff9cf4');
  marco(2, '#ff28e0');
  marco(0, '#0c3cf0');
  c.fillStyle = '#c05cff';
  c.fillRect(x, y + 23, nombres, 1);
  for (let k = 0; k < casillas; k++) ficha(c, ATLAS.cifrasMini[k + 1], x + nombres + 3 + k * 12, y + 1);
  filas.forEach((f, i) => {
    const fila = y + 11 + i * 12;
    textoMini(c, f.nombre.toUpperCase(), x + 3, fila + 2, f.id === turno ? ATLAS.letrasMiniOro : ATLAS.letrasMini);
    for (let k = 0; k < casillas; k++) {
      const casilla = !f.marcas[k] ? 'casillaBalon' : f.marcas[k] === 'gol' ? 'casillaGol' : 'casillaFallo';
      ficha(c, ATLAS[casilla], x + nombres + k * 12, fila);
    }
  });
}

const anchoCartel = (texto) => [...texto].reduce((s, l) => s + (ATLAS.letrasCartel[l] ?? ATLAS.letrasCartel[' '])[2] - 1, 1);

function textoCartel(c, texto, x, y) {
  for (const l of texto) {
    const letra = ATLAS.letrasCartel[l] ?? ATLAS.letrasCartel[' '];
    ficha(c, letra, x, y);
    x += letra[2] - 1;
  }
}

function pintarCartel(c, nombre, reloj) {
  const texto = nombre.toUpperCase();
  const ancho = anchoCartel(texto) + 12;
  const alto = 24;
  const x = 6;
  const y = 134;
  c.fillStyle = '#05060f';
  c.fillRect(x - 1, y - 1, ancho + 2, alto + 2);
  const fase = Math.floor(reloj * 8);
  const luz = (i) => { c.fillStyle = (Math.floor(i / 4) + fase) % 2 ? '#e8fbff' : '#28b4f4'; };
  for (let i = 0; i < ancho; i++) {
    luz(i);
    c.fillRect(x + i, y, 1, 2);
    c.fillRect(x + ancho - 1 - i, y + alto - 2, 1, 2);
  }
  for (let i = 0; i < alto; i++) {
    luz(i + 2);
    c.fillRect(x + ancho - 2, y + i, 2, 1);
    c.fillRect(x, y + alto - 1 - i, 2, 1);
  }
  textoCartel(c, texto, x + 6, y + 5);
  ficha(c, ATLAS.cartelPuntaDer, x + ancho - 12, y + alto - 2);
}

function pintarFlechas(c, tipo, reloj) {
  const bote = Math.round(Math.abs(Math.sin(reloj * 6)) * 3);
  if (tipo === 'tiro') {
    pieza(c, ATLAS.flechaTiro[1], 101 - bote, 263 - bote);
    pieza(c, ATLAS.flechaTiro[2], 122, 254 - bote);
    pieza(c, ATLAS.flechaTiro[3], 143 + bote, 263 - bote);
  } else {
    pieza(c, ATLAS.flechaPortero.izq, 82 - bote, 186);
    pieza(c, ATLAS.flechaPortero.der, 158 + bote, 186);
  }
}

const TINTAS = { verde: '#3fd04a', amarillo: '#ffc21a', rojo: '#d92b3a', parada: '#3a8cff' };

function pintarSello(c, { tipo, zona, color }, t) {
  const { col, baja } = centroZona(zona);
  const x = 90 + col * 62;
  const y = baja ? 132 : 87;
  const alto = tipo === 'parada' ? 88 : 43;
  c.fillStyle = TINTAS[color ?? tipo];
  c.globalAlpha = 0.45;
  c.fillRect(x, y, 60, alto);
  c.globalAlpha = 1;
  for (const [bx, by, bw, bh] of [[0, 0, 60, 3], [0, alto - 3, 60, 3], [0, 0, 3, alto], [57, 0, 3, alto]]) c.fillRect(x + bx, y + by, bw, bh);
  if (tipo === 'tiro') {
    pieza(c, ATLAS.balonMedio[0], x + 30, y + 21, golpeZoom(t));
    return;
  }
  c.save();
  c.translate(x + 30, y + alto / 2);
  c.scale(golpeZoom(t), golpeZoom(t));
  c.font = '26px sans-serif';
  c.textAlign = 'center';
  c.textBaseline = 'middle';
  c.fillText('🧤', 0, 0);
  c.restore();
}

const TURNOS = {
  tiro: { fondo: ['#f07a10', '#d85c08'], titulo: '¡A TIRAR!', animacion: 'espera', y: 296, ayuda: 'ELIGE EL SITIO' },
  parada: { fondo: ['#1a58f0', '#1040c8'], titulo: '¡A PARAR!', animacion: 'portero', y: 278, ayuda: 'ADIVINA EL LADO' },
};
const DURACION_CORTINILLA = 1.7;

function pintarCortinilla(t, tipo, jugador, reloj) {
  const c = ctx;
  const { fondo, titulo, animacion, y, ayuda } = TURNOS[tipo];
  const corre = menosMovimiento.matches ? 0 : (reloj * 40) % 48;
  c.fillStyle = fondo[0];
  c.fillRect(0, 0, ANCHO, ALTO);
  c.fillStyle = fondo[1];
  for (let x = -ALTO - 48; x < ANCHO; x += 48) {
    c.beginPath();
    c.moveTo(x + corre, ALTO);
    c.lineTo(x + corre + 24, ALTO);
    c.lineTo(x + corre + 24 + ALTO, 0);
    c.lineTo(x + corre + ALTO, 0);
    c.fill();
  }
  const entra = menosMovimiento.matches ? 1 : suave(t / 0.35);
  c.save();
  c.translate(Math.round(mezclar(tipo === 'tiro' ? -200 : 440, 120, entra)), y);
  const zoom = tipo === 'tiro' ? 1.34 : 2;
  c.scale(zoom, zoom);
  sombra(c, 0, 0, 34, 3);
  pintarFigura(c, jugador, animacion, fotograma(animacion, reloj), 0, 0);
  c.restore();
  if (tipo === 'tiro') pieza(c, ATLAS.balonGrande[Math.floor(reloj * 10) % 8], 196, 262, 0.6);
  textoGrande(c, titulo, 48, t);
  c.fillStyle = '#05060f';
  c.fillRect(0, 78, ANCHO, 22);
  textoCartel(c, ayuda, (ANCHO - anchoCartel(ayuda)) / 2, 82);
}

const PUNTO = { x: 122, y: 283 };
const TIRADOR = { x: 81, y: 294 };
const PORTERO = { x: 120, y: 178 };
const SUELO = 166;
const CHUT = 0.47;
const LLEGADA = 0.88;
const REACCION = 1.7;
const DURACION = 3.5;
const DURACION_MEDIO = 2.4;

const centroZona = (zona) => {
  const col = ((zona - 1) % 3) - 1;
  const baja = zona > 3;
  return { x: 120 + col * 68, y: baja ? 156 : 104, col, baja };
};

function pintarEstadio(c, avance, reloj, euforia) {
  const n = euforia ? Math.floor(reloj * 5) % 3 : Math.floor(reloj * 1.8) % 2;
  c.imageSmoothingEnabled = false;
  c.drawImage(imagenes[`grada-${n}`], 0, -12 + Math.round(avance * 7));
  if (!avance) {
    c.drawImage(imagenes.cesped, 0, SUELO);
    return;
  }
  for (let y = SUELO; y < ALTO; y++) {
    const cerca = (y - SUELO) / (ALTO - SUELO);
    c.drawImage(imagenes.cesped, 0, Math.floor(y - SUELO + avance * 48 * cerca ** 1.3), ANCHO, 1, 0, y, ANCHO, 1);
  }
}

function pintarRed(c, golpe) {
  c.drawImage(imagenes.porteria, 0, 0);
  if (!golpe) return;
  const r = 26;
  const crece = 1 + golpe.fuerza * 0.35;
  c.save();
  c.beginPath();
  c.rect(29, 88, 182, 87);
  c.clip();
  c.drawImage(imagenes.porteria, golpe.x - r, golpe.y - r, r * 2, r * 2, golpe.x - r * crece, golpe.y - r * crece, r * 2 * crece, r * 2 * crece);
  c.restore();
}

function animacionParada(zona) {
  const { col, baja } = centroZona(zona);
  return `para${col ? '' : 'Centro'}${baja ? 'Bajo' : 'Alto'}`;
}

function fotogramaPortero(e, t, reloj) {
  const quieto = { animacion: 'portero', n: fotograma('portero', reloj), x: PORTERO.x };
  const s = t - REACCION - 0.15;
  if (e.reaccion && s > 0) {
    const lado = e.parada ? centroZona(e.parada.zona).col : 0;
    const x = PORTERO.x + lado * 46;
    const { gestoPortero } = e;
    if (gestoPortero !== 'porteroFeliz') return { animacion: gestoPortero, n: fotograma(gestoPortero, s), x };
    const rumbo = lado || 1;
    return { animacion: 'porteroFeliz', n: fotograma('porteroFeliz', s), x: x - rumbo * s * 72, espejo: rumbo > 0 };
  }
  if (!e.parada) return quieto;
  const retraso = e.resultado === 'gol' && e.tiro?.zona === e.parada.zona ? 0.13 : 0;
  const vuelo = t - CHUT - retraso;
  if (vuelo < 0) return quieto;
  const animacion = animacionParada(e.parada.zona);
  return { animacion, n: fotograma(animacion, vuelo), x: PORTERO.x, espejo: centroZona(e.parada.zona).col < 0 };
}

const DURACION_TIRO = 1.2;

function fotogramaTirador(e, t, reloj) {
  const aIzquierda = e.parada && centroZona(e.parada.zona).col < 0;
  const x = mezclar(TIRADOR.x, aIzquierda ? 116 : 74, avanceCamara(t));
  const y = mezclar(TIRADOR.y, 246, avanceCamara(t));
  const s = t - REACCION;
  if (e.reaccion && s > 0) {
    if (e.remate === 'corre') {
      const rumbo = e.tirador.id % 2 ? 1 : -1;
      return { animacion: 'corre', n: fotograma('corre', s), x: x + rumbo * s * 112, y, espejo: rumbo < 0 };
    }
    return { animacion: e.remate, n: fotograma(e.remate, s), x, y };
  }
  if (t <= 0) return { animacion: 'espera', n: fotograma('espera', reloj), x, y };
  if (t < DURACION_TIRO) return { animacion: 'tiro', n: fotograma('tiro', t), x, y };
  return { animacion: 'mira', n: fotograma('mira', t - DURACION_TIRO), x, y };
}

function adelantarPenalti({ tirador, portero, parada, remate, gestoPortero }) {
  for (const animacion of ['tiro', 'mira', remate]) adelantar(tirador, animacion);
  for (const animacion of [animacionParada(parada.zona), gestoPortero]) adelantar(portero, animacion);
}

const avanceCamara = (t) => suave((t - CHUT - 0.08) / 0.6);

function posicionBalon(e, t) {
  if (t < CHUT || !e.tiro) return { ...PUNTO, tam: 'balonMedio', giro: 0 };
  const zona = centroZona(e.tiro.zona);
  const fuera = e.resultado === 'fuera';
  const destino = fuera ? { x: 120 + zona.col * 122, y: zona.col ? zona.y - 34 : 56 } : { x: zona.x + zona.col * 8, y: zona.y };
  const k = (t - CHUT) / (LLEGADA - CHUT);
  const giro = Math.floor(t * 30);
  if (k <= 1) return { x: mezclar(PUNTO.x, destino.x, k), y: mezclar(PUNTO.y, destino.y, suave(k * 0.8) / suave(0.8)), tam: k < 0.55 ? 'balonMedio' : 'balonChico', giro };
  const tras = t - LLEGADA;
  if (fuera) return { x: destino.x + zona.col * tras * 60, y: destino.y - tras * 60, tam: 'balonChico', giro, oculto: tras > 0.3 };
  if (e.resultado === 'parada') {
    const lado = zona.col || 1;
    return { x: destino.x + lado * tras * 70, y: Math.min(destino.y - tras * 70 + tras * tras * 230, 194), tam: tras > 0.35 ? 'balonMedio' : 'balonChico', giro };
  }
  return { x: destino.x - zona.col * Math.min(tras, 0.8) * 14, y: Math.min(destino.y + tras * tras * 220, 172), tam: 'balonChico', giro: tras < 0.8 ? giro : 0 };
}

function pintarBalon(c, balon, quieto) {
  if (balon.oculto) return;
  if (quieto) sombra(c, balon.x + 3, balon.y + 10, 12, 2);
  const giros = ATLAS[balon.tam];
  pieza(c, giros[balon.giro % giros.length], balon.x, balon.y);
}

const protagonista = ({ resultado, tirador, portero }) => (resultado === 'parada' ? portero : tirador);

function pintarPenalti(e, reloj) {
  const c = ctx;
  const { t } = e;
  const llegado = t > LLEGADA;
  const gol = llegado && e.resultado === 'gol';
  const golpe = gol && t < LLEGADA + 0.5 ? { ...centroZona(e.tiro.zona), fuerza: Math.sin(((t - LLEGADA) / 0.5) * Math.PI) } : null;
  const balon = posicionBalon(e, t);
  const p = fotogramaPortero(e, t, reloj);
  const f = fotogramaTirador(e, t, reloj);

  c.save();
  temblar(c, golpe ? golpe.fuerza * 2 : 0, t);
  pintarEstadio(c, avanceCamara(t), reloj, gol && e.reaccion);
  pintarRed(c, golpe);
  if (gol) pintarBalon(c, balon);
  const vuela = p.animacion === 'paraAlto' || p.animacion === 'paraBajo';
  sombra(c, p.x + (vuela ? (p.espejo ? -1 : 1) * Math.min(p.n * 3, 58) : 0), PORTERO.y, 19, 1);
  pintarFigura(c, e.portero, p.animacion, p.n, p.x, PORTERO.y, p.espejo);
  if (!gol) pintarBalon(c, balon, t < CHUT);
  sombra(c, f.x, f.y + 1, 28, 2);
  pintarFigura(c, e.tirador, f.animacion, f.n, f.x, f.y, f.espejo);

  const tepe = Math.floor((t - CHUT) * 16);
  if (e.tiro && tepe >= 0 && tepe < ATLAS.polvo.length) pieza(c, ATLAS.polvo[tepe], PUNTO.x - 4, PUNTO.y + 4 - avanceCamara(t) * 48, 1 / 3);

  if (e.flechas) pintarFlechas(c, e.flechas, reloj);

  if (llegado && e.resultado === 'parada') {
    const n = Math.floor((t - LLEGADA) * 16);
    if (n < ATLAS.impacto.length) pieza(c, ATLAS.impacto[n], centroZona(e.tiro.zona).x, centroZona(e.tiro.zona).y, 0.7);
  }
  if (gol && e.reaccion && t > REACCION) confeti(c, t, 60);
  c.restore();
  if (e.marcador && (t <= 0 || (e.reaccion && t > REACCION))) pintarMarcador(c, e.marcador);
  if (e.cartel && t <= 0) pintarCartel(c, e.tirador.nombre, reloj);
  if (e.rotulo && llegado && t < DURACION - 0.5) {
    pintarRotulo(c, e.rotulo, t - LLEGADA, 283);
    pintarRetrato(c, protagonista(e), 176, 14, 50, e.resultado, t - LLEGADA - 0.35);
  }
  fundido(c, (t - (e.remate?.startsWith('medio') ? REACCION : DURACION) + 0.12) / 0.1);
}

function pintarMedio(t, { remate, tirador, resultado, marcador, rotulo }, reloj) {
  const c = ctx;
  const gol = resultado === 'gol';
  pintarFondo(c, 'fiesta', reloj, gol);
  c.save();
  c.translate(46, 70);
  c.scale(5 / 3, 5 / 3);
  pintarMarcador(c, marcador, 0, 0);
  c.restore();
  pintarRotulo(c, rotulo, t, 32);
  pintarFigura(c, tirador, remate, fotograma(remate, t), 100, 424);
  if (gol) confeti(c, t, 70);
  pintarRetrato(c, tirador, 178, 256, 50, gol ? 'gol' : 'fuera', t - 0.2);
  destello(c, t);
  fundido(c, (t - DURACION_MEDIO + 0.22) / 0.2);
}

const GOLPE_CERCA = 0.5;
const DURACION_CERCA = 0.98;

function pintarCerca(t, tirador, reloj) {
  const c = ctx;
  const tras = t - GOLPE_CERCA;
  c.save();
  temblar(c, tras > 0 ? Math.max(0, 5 - tras * 16) : 0, t);
  pintarFondo(c, 'cerca', reloj, false);
  const parado = tras > 0 && tras < 0.12;
  sombra(c, 74, 307, 78, 8);
  if (tras < 0.12) {
    const [sx, sy, w, h] = ATLAS.sombraBalonGrande;
    c.drawImage(imagenes.atlas, sx, sy, w, h, 158, 298, w, h);
  }
  if (tras <= 0) pieza(c, ATLAS.balonGrande[0], 192, 262);
  else if (parado) pieza(c, ATLAS.balonGrandeGolpe[Math.min(2, Math.floor(tras / 0.04))], 194, 260);
  else {
    const k = limitar((tras - 0.12) / 0.3);
    pieza(c, ATLAS.balonGrande[Math.floor(t * 26) % 8], mezclar(196, 216, k), mezclar(256, 176, k), mezclar(1, 0.3, k));
  }
  pintarFigura(c, tirador, 'cerca', fotograma('cerca', t), 60, 308);
  if (tras > 0) {
    const i = Math.floor(tras * 18);
    if (i < ATLAS.polvo.length) pieza(c, ATLAS.polvo[i], 158, 288);
    if (i < ATLAS.impacto.length) pieza(c, ATLAS.impacto[i], 158, 272, 1.3);
  }
  c.restore();
}

const SUELO_FIESTA = 300;

const enElSitio = (animacion) => (t) => ({ n: fotograma(animacion, t), x: 120 });
const FIESTAS = {
  avion: (t) => ({ n: fotograma('avion', t), x: 120 + Math.sin(t * 1.3) * 34 }),
  rodillas: (t) => ({ n: fotograma('rodillas', t), x: mezclar(-110, 120, suave(t / 0.9)), polvo: t < 0.8 }),
  voltereta: (t) => {
    const ciclo = t % 2.24;
    const ida = Math.floor(t / 2.24) % 2 ? -1 : 1;
    const n = ciclo < 1 ? Math.floor(ciclo * 32) % 16 : 16 + Math.floor((ciclo - 1) * 25);
    return { n, x: 120 + ida * mezclar(-60, 60, limitar(ciclo)), alza: ciclo < 1 ? Math.sin(ciclo * Math.PI * 2) ** 2 * 18 : 0, espejo: ida < 0 };
  },
  baile: (t) => ({ n: fotograma('baile', t), x: 120 + Math.sin(t * 1.2) * 18 }),
  canon: (t) => ({ n: fotograma('canon', t), x: 120, golpe: t - 0.92 }),
  guitarra: enElSitio('guitarra'),
  cuna: enElSitio('cuna'),
  arquero: enElSitio('arquero'),
  robot: (t) => ({ n: fotograma('robot', t), x: 120 + Math.sin(t * 0.9) * 16 }),
  besos: enElSitio('besos'),
};
const DERROTAS = ['derrota', 'desmayo', 'pataleta', 'sentado'];

function elegirFinal(semilla) {
  const nombres = Object.keys(FIESTAS);
  const primera = semilla % nombres.length;
  const segunda = (primera + 1 + (Math.floor(semilla / 10) % (nombres.length - 1))) % nombres.length;
  return { fiestas: [nombres[primera], nombres[segunda]], derrota: DERROTAS[Math.floor(semilla / 100) % DERROTAS.length] };
}

function pintarFiesta(c, t, ganador, animacion, suelo) {
  pintarFondo(c, 'fiesta', t, true);
  const f = FIESTAS[animacion](t);
  c.save();
  if (f.golpe > 0) temblar(c, Math.max(0, 5 - f.golpe * 14), t);
  sombra(c, f.x, suelo + 1, 50, 5);
  if (f.polvo) for (let i = 0; i < 2; i++) pieza(c, ATLAS.polvo[(Math.floor(t * 14) + i * 2) % 5], f.x - 46 - i * 22, suelo - 14);
  pintarFigura(c, ganador, animacion, f.n, f.x, suelo - (f.alza ?? 0), f.espejo);
  c.restore();
  confeti(c, t, 110);
}

function pintarEspaldas(c, t, jugador) {
  pintarFondo(c, 'fiesta', t, true);
  pintarFigura(c, jugador, 'espaldas', fotograma('espaldas', t), 120, 342);
  confeti(c, t, 130);
}

function pintarDerrota(c, t, perdedor, animacion, suelo) {
  pintarFondo(c, 'fiesta', t * 0.3, false);
  c.save();
  c.globalCompositeOperation = 'multiply';
  c.fillStyle = '#4654a8';
  c.fillRect(0, 0, ANCHO, ALTO);
  c.restore();
  sombra(c, 120, suelo, 62, 7);
  pintarFigura(c, perdedor, animacion, fotograma(animacion, t), animacion === 'desmayo' ? 99 : 120, suelo);
  pintarRetrato(c, perdedor, 20, 24, 50, 'fuera', t - 0.3);
  c.fillStyle = 'rgba(170, 200, 255, .7)';
  for (let i = 0; i < 90; i++) {
    const y = (azarFijo(i) * ALTO + t * (330 + azarFijo(i + 9) * 120)) % ALTO;
    c.fillRect(Math.round(azarFijo(i + 60) * ANCHO - y * 0.12), Math.round(y), 1, 6 + (i % 4));
  }
}

function destello(c, t) {
  if (t >= 0) fundido(c, 1 - t / 0.14);
}

function fundido(c, cuanto) {
  if (cuanto <= 0) return;
  c.fillStyle = `rgba(255, 255, 255, ${limitar(cuanto)})`;
  c.fillRect(0, 0, ANCHO, ALTO);
}

const PLANTILLA = [[0, 32, 0], [0, 76, 1], [0, 120, 0], [0, 164, 1], [0, 208, 0], [1, 54, 2], [1, 98, 3], [1, 142, 2], [1, 186, 3]];

function pintarFoto(c, t, jugador) {
  pintarEstadio(c, 0, t, true);
  pintarRed(c, null);
  for (const [delante, x, n] of PLANTILLA) {
    const y = delante ? 256 : 236;
    sombra(c, x, y, 22, 2);
    pintarFigura(c, jugador, 'foto', n, x, y);
  }
}

function pintarResultado(c, t, [a, b]) {
  const cifra = (n, x) => pieza(c, ATLAS.cifras[n], x, 206, golpeZoom(t));
  cifra(a.goles, 44);
  cifra(b.goles, 196);
  pieza(c, ATLAS.cifras['-'], 120, 206, golpeZoom(t));
  for (const [{ nombre }, x] of [[a, 54], [b, 186]]) {
    const texto = nombre.toUpperCase();
    textoCartel(c, texto, limitar(x - anchoCartel(texto) / 2, 4, ANCHO - 4 - anchoCartel(texto)), 100);
  }
}

const ESPERA_DESEMPATE = 1.2;
function pintarDesempate(c, t, nombre, { rotulo, cifras }) {
  if (t < 0) return;
  const filas = [`GANA ${nombre}`, rotulo.toUpperCase()];
  c.save();
  c.translate(ANCHO / 2, 272);
  c.scale(golpeZoom(t), golpeZoom(t));
  c.fillStyle = '#ff28e0';
  c.fillRect(-98, -38, 196, 76);
  c.fillStyle = '#0c3cf0';
  c.fillRect(-96, -36, 192, 72);
  filas.forEach((f, i) => textoCartel(c, f, -anchoCartel(f) / 2, -31 + i * 17));
  c.imageSmoothingEnabled = false;
  c.scale(2, 2);
  const marca = cifras.join(' - ');
  textoMini(c, marca, -anchoMini(marca) / 2, 4, ATLAS.letrasMiniOro);
  c.restore();
}

const PLANOS = { espaldas: 2.4, fiesta: 5.9, bis: 9.4, derrota: 13, resultado: 15.8 };

function pintarCelebracion(t, ganador, perdedor, { fiestas, derrota }, equipos, desempate) {
  const c = ctx;
  const nombre = ganador.nombre.toUpperCase();
  const resultado = PLANOS.resultado + (desempate ? ESPERA_DESEMPATE + 1 : 0);
  if (t < PLANOS.espaldas) {
    pintarEspaldas(c, t, ganador);
    destello(c, t);
  } else if (t < PLANOS.bis) {
    const bis = t >= PLANOS.fiesta;
    const s = t - (bis ? PLANOS.fiesta : PLANOS.espaldas);
    pintarFiesta(c, s, ganador, fiestas[Number(bis)], SUELO_FIESTA);
    destello(c, s);
  } else if (t < PLANOS.derrota) {
    pintarDerrota(c, t - PLANOS.bis, perdedor, derrota, 292);
    destello(c, t - PLANOS.bis);
  } else {
    const s = t - PLANOS.derrota;
    pintarFoto(c, s, ganador);
    if (t < resultado) {
      pintarResultado(c, s, equipos);
      if (desempate) pintarDesempate(c, s - ESPERA_DESEMPATE, nombre, desempate);
    } else {
      confeti(c, s, 70);
      pintarRetrato(c, ganador, 87, 74, 66, 'gol', t - resultado - 0.15);
      pieza(c, ATLAS.ganador, ANCHO / 2, 176, golpeZoom(t - resultado));
      textoGrande(c, `¡${nombre}!`, 288, t - resultado - 0.3);
    }
    destello(c, s);
  }
}
