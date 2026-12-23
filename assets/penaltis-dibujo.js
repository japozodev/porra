const ANCHO = 240;
const ALTO = 320;
const ESCALA = 3;

const menosMovimiento = matchMedia('(prefers-reduced-motion: reduce)');
const lienzo = document.getElementById('campo');
const ctx = lienzo.getContext('2d');
ctx.scale(ESCALA, ESCALA);

const mezclar = (a, b, t) => a + (b - a) * t;
const limitar = (v, min = 0, max = 1) => Math.min(max, Math.max(min, v));
const suave = (t) => 1 - (1 - limitar(t)) ** 3;
const azarFijo = (n) => { const v = Math.sin(n * 127.1) * 43758.5453; return v - Math.floor(v); };

const RAMPAS = {
  piel: ['#2a0a14', '#571a1e', '#812c2e', '#a84a38', '#cc6e4e', '#e69670', '#f8c098', '#ffe6c4'],
  rojo: ['#2a0510', '#5a0a18', '#8e1020', '#bc1622', '#e42828', '#fa4a38', '#ff8464', '#ffd0b0'],
  azul: ['#050a3c', '#0a1470', '#101ea4', '#1a34d0', '#2c56f0', '#4e80ff', '#88b4ff', '#d4e8ff'],
  verde: ['#03200e', '#07401a', '#0c6424', '#108a30', '#1cb440', '#42d65c', '#88ee80', '#d8ffc0'],
  amarillo: ['#2a1206', '#5a2c10', '#8b5a1e', '#bb8c1c', '#e4c21e', '#f2d828', '#fbe850', '#fff6a8'],
  morado: ['#1a0636', '#340c66', '#501692', '#6c22be', '#8c3ce0', '#aa64f6', '#cc9cff', '#ecd8ff'],
  blanco: ['#2b2748', '#57547c', '#8684a8', '#b4b2d0', '#dcdcee', '#f0f0fa', '#fbfbff', '#ffffff'],
  negro: ['#07060f', '#131220', '#201f30', '#302e42', '#454358', '#605e74', '#8c8a9e', '#cccad8'],
  lima: ['#14300a', '#2c5a0c', '#4a8410', '#6fae18', '#97d428', '#bdf046', '#dcff86', '#f8ffd8'],
  azabache: ['#04030a', '#0a0912', '#13121e', '#1e1d2c', '#2c2b3e', '#403f56', '#605f7a', '#9492ae'],
  moreno: ['#060409', '#120c14', '#21161d', '#35242a', '#51383a', '#77554e', '#a5806c', '#d8b99a'],
  ojo: ['#0a0612', '#2b2748', '#57547c', '#8684a8', '#b4c4e8', '#a8d8ff', '#ffffff', '#ffffff'],
  boca: ['#1c040c', '#4a0a16', '#701420', '#a02430', '#cc4650', '#e87078', '#f8a0a0', '#ffd0d0'],
  sombra: ['#05060f', '#0b0e20', '#121731', '#1a2142', '#242d56', '#323d70', '#46548f', '#6877b4'],
};
const enRGB = (hex) => [1, 3, 5].map((i) => parseInt(hex.slice(i, i + 2), 16));
const empaquetar = ([r, g, b]) => ((255 << 24) | (b << 16) | (g << 8) | r) >>> 0;
const TONOS = Object.fromEntries(Object.entries(RAMPAS).map(([k, r]) => [k, r.map((hex) => empaquetar(enRGB(hex)))]));

const EQUIPACIONES = [
  { camiseta: 'rojo', pantalon: 'blanco', media: 'rojo', vivo: 'blanco', pelo: 'azabache', numero: 'blanco' },
  { camiseta: 'azul', pantalon: 'blanco', media: 'azul', vivo: 'blanco', pelo: 'moreno', numero: 'blanco' },
  { camiseta: 'verde', rayas: 'blanco', pantalon: 'negro', media: 'verde', vivo: 'negro', pelo: 'moreno', numero: 'negro' },
  { camiseta: 'amarillo', pantalon: 'azul', media: 'amarillo', vivo: 'azul', pelo: 'azabache', numero: 'azul' },
  { camiseta: 'morado', pantalon: 'negro', media: 'morado', vivo: 'amarillo', pelo: 'azabache', numero: 'blanco' },
];
const OCULTO = { id: 'oculto', nombre: '?', oculto: true, dorsal: '', camiseta: 'sombra', pantalon: 'sombra', media: 'sombra', vivo: 'sombra', pelo: 'sombra', piel: 'sombra', guante: 'sombra', bota: 'sombra' };

const imagenes = {};
const datosHoja = {};
const fotos = {};

async function cargarImagen(url) {
  const img = new Image();
  img.src = url;
  await img.decode();
  return img;
}

async function cargarArte(version, jugadores, hojas) {
  const vistas = hojas.length > 1 ? ['grada', 'fondo-cerca', 'fondo-fiesta'] : ['grada'];
  const nombres = ['atlas', 'porteria', 'cesped', ...vistas.flatMap((v) => [0, 1, 2].map((n) => `${v}-${n}`))];
  await Promise.all([
    ...nombres.map(async (n) => { imagenes[n] = await cargarImagen(`assets/penaltis/${n}.png?v=${version}`); }),
    ...hojas.map(async (n) => {
      const img = await cargarImagen(`assets/penaltis/figuras-${n}.png?v=${version}`);
      const c = lienzoNuevo(img.width, img.height, true);
      c.drawImage(img, 0, 0);
      datosHoja[n] = c.getImageData(0, 0, img.width, img.height);
    }),
    ...Object.entries(jugadores).filter(([, j]) => j.foto).map(async ([id, j]) => {
      await cargarImagen(j.foto).then((img) => { fotos[id] = img; }, () => {});
    }),
    document.fonts.load('italic 800 20px "Barlow Condensed"').catch(() => {}),
  ]);
}

function lienzoNuevo(ancho, alto, lectura = false) {
  const c = document.createElement('canvas');
  c.width = ancho;
  c.height = alto;
  const g = c.getContext('2d', { willReadFrequently: lectura });
  g.imageSmoothingEnabled = false;
  return g;
}

const MATERIALES = [null, 'piel', 'camiseta', 'espalda', 'pantalon', 'media', 'bota', 'guante', 'pelo', 'cara', 'vivo', 'suela', 'ojo', 'boca'];
const DORSAL = { ancho: 88, alto: 104 };

function mascaraDorsal(jugador, conNombre) {
  const clave = conNombre ? 'mascaraCerca' : 'mascaraLejos';
  if (jugador[clave]) return jugador[clave];
  const c = lienzoNuevo(DORSAL.ancho, DORSAL.alto, true);
  c.textAlign = 'center';
  c.fillStyle = '#fff';
  if (conNombre) {
    c.font = '800 19px "Barlow Condensed", sans-serif';
    c.fillText(jugador.nombre.toUpperCase(), DORSAL.ancho / 2, 32, 58);
  }
  c.font = `800 ${conNombre ? 56 : 68}px "Barlow Condensed", sans-serif`;
  c.fillText(jugador.dorsal, DORSAL.ancho / 2, conNombre ? 80 : 74);
  jugador[clave] = c.getImageData(0, 0, DORSAL.ancho, DORSAL.alto).data;
  return jugador[clave];
}

function colorCamiseta(jugador, espalda, u, v, conNombre) {
  if (espalda && !jugador.oculto) {
    const x = Math.min(DORSAL.ancho - 1, Math.floor((u / 255) * DORSAL.ancho));
    const y = Math.min(DORSAL.alto - 1, Math.floor((1 - v / 255) * DORSAL.alto));
    if (mascaraDorsal(jugador, conNombre)[(y * DORSAL.ancho + x) * 4 + 3] > 120) return jugador.numero;
  }
  if (jugador.rayas && espalda && Math.abs(u / 255 - 0.5) < 0.29) return jugador.rayas;
  return jugador.rayas && Math.floor((u / 255) * 9) % 2 ? jugador.rayas : jugador.camiseta;
}

const dePortero = (animacion) => animacion.startsWith('para') || animacion.startsWith('portero');

function rampaDe(jugador, material, portero) {
  if (jugador.oculto) return 'sombra';
  if (portero && material === 'pantalon') return 'negro';
  const fijos = { piel: 'piel', cara: 'piel', bota: 'negro', suela: 'blanco', ojo: 'ojo', boca: 'boca', guante: jugador.camiseta === 'azul' ? 'lima' : 'azul' };
  return fijos[material] ?? jugador[material] ?? jugador.camiseta;
}

const figuras = new Map();
const MAX_FIGURAS = 700;

function figura(jugador, animacion, n) {
  const clave = `${jugador.id}|${animacion}|${n}`;
  if (figuras.has(clave)) return figuras.get(clave);
  const { hoja, f } = FIGURAS[animacion];
  const [x0, y0, ancho, alto] = f[n];
  const { data, width } = datosHoja[hoja];
  const portero = dePortero(animacion);
  const paleta = MATERIALES.map((m) => m && TONOS[rampaDe(jugador, m, portero)]);
  const c = lienzoNuevo(ancho, alto);
  const salida = c.createImageData(ancho, alto);
  const pixeles = new Uint32Array(salida.data.buffer);
  for (let y = 0; y < alto; y++) {
    for (let x = 0; x < ancho; x++) {
      const i = ((y0 + y) * width + x0 + x) * 4;
      if (data[i + 3] < 128) continue;
      const material = data[i] >> 4;
      const tono = (data[i] & 15) >> 1;
      const espalda = MATERIALES[material] === 'espalda';
      const tonos = espalda || MATERIALES[material] === 'camiseta'
        ? TONOS[colorCamiseta(jugador, espalda, data[i + 1], data[i + 2], animacion === 'espaldas')]
        : paleta[material];
      pixeles[y * ancho + x] = tonos[tono];
    }
  }
  c.putImageData(salida, 0, 0);
  if (figuras.size >= MAX_FIGURAS) figuras.delete(figuras.keys().next().value);
  figuras.set(clave, c.canvas);
  return c.canvas;
}

const pendientes = [];

function adelantar(jugador, animacion) {
  FIGURAS[animacion].f.forEach((_, n) => pendientes.push([jugador, animacion, n]));
}

function colorearPendientes(ms) {
  const limite = performance.now() + ms;
  while (pendientes.length && performance.now() < limite) figura(...pendientes.shift());
}

function pintarFigura(c, jugador, animacion, n, x, y, espejo = false) {
  const [, , ancho, alto, ox, oy] = FIGURAS[animacion].f[n];
  c.save();
  c.imageSmoothingEnabled = false;
  c.translate(Math.round(x), Math.round(y));
  c.scale(espejo ? -1 : 1, 1);
  c.drawImage(figura(jugador, animacion, n), ox, oy, ancho, alto);
  c.restore();
}

function fotograma(animacion, s) {
  const { fps, bucle, f } = FIGURAS[animacion];
  const n = Math.floor(Math.max(s, 0) * fps);
  if (n < f.length) return n;
  return bucle === undefined ? f.length - 1 : bucle + ((n - bucle) % (f.length - bucle));
}

const MARCOS = { gol: ['#ffe96a', '#f09a10'], parada: ['#a8e4ff', '#1a58f0'], fuera: ['#ffb0a8', '#c01c34'] };

function pintarRetrato(c, jugador, x, y, lado, tipo, t) {
  if (t <= 0) return;
  const [claro, fuerte] = MARCOS[tipo];
  c.save();
  c.translate(Math.round(x + lado / 2), Math.round(y + lado / 2));
  const zoom = menosMovimiento.matches ? 1 : suave(t / 0.2);
  c.scale(zoom, zoom);
  c.translate(-lado / 2, -lado / 2);
  [['#14131f', 6], [claro, 5], [fuerte, 3], ['#14131f', 1]].forEach(([color, borde]) => {
    c.fillStyle = color;
    c.fillRect(-borde, -borde, lado + borde * 2, lado + borde * 2);
  });
  c.fillStyle = RAMPAS[jugador.camiseta][3];
  c.fillRect(0, 0, lado, lado);
  const foto = fotos[jugador.id];
  if (foto) {
    const corte = Math.min(foto.naturalWidth, foto.naturalHeight);
    c.imageSmoothingEnabled = true;
    c.imageSmoothingQuality = 'high';
    c.drawImage(foto, (foto.naturalWidth - corte) / 2, (foto.naturalHeight - corte) / 2, corte, corte, 0, 0, lado, lado);
  } else pieza(c, ATLAS.letras[jugador.nombre[0].toUpperCase()], lado / 2, lado / 2, lado / 56);
  c.restore();
}

function ficha(c, [sx, sy, ancho, alto], x, y) {
  c.drawImage(imagenes.atlas, sx, sy, ancho, alto, Math.round(x), Math.round(y), ancho, alto);
}

function pieza(c, [sx, sy, ancho, alto], x, y, zoom = 1, giro = 0) {
  c.save();
  c.imageSmoothingEnabled = false;
  c.translate(Math.round(x), Math.round(y));
  if (giro) c.rotate(giro);
  c.scale(zoom, zoom);
  c.drawImage(imagenes.atlas, sx, sy, ancho, alto, -Math.round(ancho / 2), -Math.round(alto / 2), ancho, alto);
  c.restore();
}

function golpeZoom(t) {
  if (menosMovimiento.matches) return 1;
  if (t < 0.16) return mezclar(3, 0.9, t / 0.16);
  return t < 0.26 ? mezclar(0.9, 1, (t - 0.16) / 0.1) : 1;
}

function pintarRotulo(c, nombre, t, y) {
  const p = ATLAS[nombre];
  pieza(c, Array.isArray(p[0]) ? p[Math.floor(t * 8) % p.length] : p, ANCHO / 2, y, golpeZoom(t));
}

function textoGrande(c, texto, y, t = 1) {
  const letras = [...texto].map((l) => ATLAS.letras[l] ?? null);
  const ancho = letras.reduce((s, l) => s + (l ? l[2] - 4 : 9), 4);
  let x = (ANCHO - ancho) / 2;
  letras.forEach((l, i) => {
    if (l) {
      const caida = menosMovimiento.matches ? 0 : (1 - suave((t - i * 0.05) / 0.25)) * -90;
      pieza(c, l, x + l[2] / 2, y + caida);
    }
    x += l ? l[2] - 4 : 9;
  });
}

const anchoMini = (texto) => [...texto].reduce((s, l) => s + (ATLAS.letrasMini[l] ?? ATLAS.letrasMini[' '])[2], 0);

function textoMini(c, texto, x, y, letras = ATLAS.letrasMini) {
  let px = Math.round(x);
  for (const l of texto) {
    const [sx, sy, ancho, alto] = letras[l] ?? letras[' '];
    c.drawImage(imagenes.atlas, sx, sy, ancho, alto, px, Math.round(y), ancho, alto);
    px += ancho;
  }
}

function sombra(c, x, y, rx, ry = 3) {
  c.fillStyle = 'rgba(12, 32, 4, .62)';
  for (let f = -ry; f <= ry; f++) {
    const medio = Math.round(rx * Math.sqrt(1 - (f / (ry + 0.5)) ** 2));
    c.fillRect(Math.round(x) - medio, Math.round(y) + f, medio * 2, 1);
  }
}

const COLORES_CONFETI = Object.values(ATLAS.confeti);

function confeti(c, t, n, inicio = 0) {
  for (let i = 0; i < n; i++) {
    const cae = 38 + azarFijo(i + 30) * 50;
    const y = azarFijo(i + 90) * (ALTO + 20) + t * cae - (inicio && ALTO);
    if (y < -10) continue;
    const giros = COLORES_CONFETI[i % COLORES_CONFETI.length];
    pieza(c, giros[Math.floor(t * 9 + i) % giros.length], azarFijo(i) * ANCHO + Math.sin(t * 2.4 + i) * 7, (y % (ALTO + 20)) - 8);
  }
}

function pintarFondo(c, vista, reloj, euforia) {
  const n = euforia ? Math.floor(reloj * 9) % 3 : Math.floor(reloj * 2.2) % 2;
  c.imageSmoothingEnabled = false;
  c.drawImage(imagenes[`fondo-${vista}-${n}`], 0, 0);
}

function temblar(c, fuerza, t) {
  if (!menosMovimiento.matches && fuerza > 0) c.translate(Math.round(Math.sin(t * 70) * fuerza), Math.round(Math.cos(t * 57) * fuerza * 0.7));
}
