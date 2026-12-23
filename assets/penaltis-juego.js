const el = (id) => document.getElementById(id);
const arcade = el('arcade');
const config = JSON.parse(arcade.dataset.config);
const texto = el('arcade-texto');
const barra = el('parar');
const aguja = el('aguja');

const jugadores = Object.fromEntries(Object.entries(config.jugadores).map(([id, j]) => {
  const ropa = EQUIPACIONES[j.equipacion];
  return [id, { id, nombre: j.nombre, dorsal: String(j.dorsal), ...ropa }];
}));

const ROTULOS = { gol: 'gol', parada: 'paradon', fuera: 'fuera' };
const PRECISION = { verde: 'perfecto', amarillo: 'bien', rojo: 'fuera' };

let pintar = () => {};
let saltado = false;

const PRISA = 4;
let acelerable = false;
let prisa = false;
function permitirPrisa(si) {
  acelerable = si;
  prisa &&= si;
}

function bucle(ms) {
  pintar(ms / 1000);
  colorearPendientes(4);
  requestAnimationFrame(bucle);
}

function animar(duracion, dibujar) {
  return new Promise((listo) => {
    let t = 0;
    let anterior = null;
    pintar = (reloj) => {
      t += anterior === null ? 0 : Math.min(reloj - anterior, 0.05) * (prisa ? PRISA : 1);
      anterior = reloj;
      dibujar(Math.min(t, duracion), reloj);
      if (t >= duracion || saltado) listo();
    };
  });
}

async function animarPenalti({ cerca, ...escena }, alLlegar) {
  let golpeado = false;
  let llegado = false;
  const patada = () => { if (!saltado) sonido.patada(); golpeado = true; permitirPrisa(false); };
  const tramo = (desde, hasta) => animar(hasta - desde, (s, reloj) => {
    const t = s + desde;
    if (t >= CHUT && !golpeado) patada();
    if (!llegado && t >= LLEGADA) { llegado = true; alLlegar(); permitirPrisa(config.modo === 'ver' && escena.resultado !== 'gol'); }
    pintarPenalti({ ...escena, t }, reloj);
  });
  const deMedio = escena.remate.startsWith('medio');
  const fin = deMedio ? REACCION : DURACION;
  if (cerca) {
    await animar(DURACION_CERCA, (t, reloj) => {
      if (t >= GOLPE_CERCA && !golpeado) patada();
      pintarCerca(t, escena.tirador, reloj);
    });
    await tramo(CHUT + 0.1, fin);
  } else await tramo(0, fin);
  if (!llegado) alLlegar();
  if (deMedio) await animar(DURACION_MEDIO, (t, reloj) => pintarMedio(t, escena, reloj));
}

const enReposo = (escena) => { pintar = (reloj) => pintarPenalti({ ...escena, t: 0 }, reloj); };
const unClic = (boton) => new Promise((listo) => boton.addEventListener('click', listo, { once: true }));

async function elegirZona(tipo) {
  const zonas = el(`zonas-${tipo}`);
  zonas.hidden = false;
  const zona = await new Promise((listo) => {
    zonas.onclick = (ev) => { if (ev.target.value) listo(Number(ev.target.value)); };
  });
  zonas.hidden = true;
  sonido.elegir();
  return zona;
}

const velocidad = () => 85 + Math.random() * 75;

function pararBarra() {
  barra.hidden = false;
  barra.focus({ preventScroll: true });
  return new Promise((listo) => {
    let posicion = Math.random() < 0.5 ? 0 : 100;
    let sentido = posicion ? -1 : 1;
    let ritmo = velocidad();
    let anterior = performance.now();
    const inicio = anterior;
    let cuadro;
    const mover = (ahora) => {
      posicion += sentido * ritmo * Math.min(Math.max(ahora - anterior, 0) / 1000, 0.05);
      anterior = ahora;
      if (posicion <= 0 || posicion >= 100) {
        posicion = limitar(posicion, 0, 100);
        sentido = posicion ? -1 : 1;
        ritmo = velocidad();
      }
      aguja.style.transform = `translateX(${posicion}%)`;
      cuadro = requestAnimationFrame(mover);
    };
    cuadro = requestAnimationFrame(mover);

    const parar = (ev) => {
      if (performance.now() - inicio < 200) return;
      if (ev.type === 'click' && ev.detail !== 0) return;
      cancelAnimationFrame(cuadro);
      barra.onpointerdown = barra.onclick = null;
      setTimeout(() => { barra.hidden = true; }, 350);
      listo(posicion);
    };
    barra.onpointerdown = parar;
    barra.onclick = parar;
  });
}

function colorBarra(posicion) {
  const distancia = Math.abs(posicion - 50);
  if (distancia <= config.verde) return 'verde';
  return distancia <= config.amarillo ? 'amarillo' : 'rojo';
}

const escenaDe = (tipo) => (tipo === 'tiro'
  ? { tirador: jugadores[config.yo], portero: OCULTO }
  : { tirador: OCULTO, portero: jugadores[config.yo] });

const vibrar = (patron) => { if (!sonido.silencio) navigator.vibrate?.(patron); };
const VIBRACION = { verde: [20, 40, 20, 40, 60], amarillo: 30, rojo: 90 };
let racha = 0;

function marcarTurno(tipo, hechos) {
  arcade.dataset.turno = tipo;
  for (const pestana of el('turnos').children) {
    const suya = pestana.dataset.tipo === tipo;
    pestana.classList.toggle('activa', suya);
    pestana.querySelectorAll('i').forEach((punto, i) => {
      if (suya) punto.className = i < hechos ? 'hecho' : i === hechos ? 'ahora' : '';
      else if (tipo === 'parada') punto.className = 'hecho';
    });
  }
}

async function anunciarTurno(tipo) {
  sonido.pitido();
  await animar(DURACION_CORTINILLA, (t, reloj) => pintarCortinilla(t, tipo, jugadores[config.yo], reloj));
}

async function lanzarParada(guardar) {
  const escena = escenaDe('parada');
  enReposo({ ...escena, flechas: 'parada' });
  const zona = await elegirZona('parada');
  vibrar(30);
  await Promise.all([guardar({ zona }), animar(0.7, (t, reloj) => {
    pintarPenalti({ ...escena, t: 0 }, reloj);
    pintarSello(ctx, { tipo: 'parada', zona }, t);
  })]);
}

async function lanzarTiro(guardar) {
  const escena = escenaDe('tiro');
  enReposo({ ...escena, flechas: 'tiro' });
  const zona = await elegirZona('tiro');
  enReposo(escena);
  const posicion = await pararBarra();
  const color = colorBarra(posicion);
  sonido.parar(color);
  vibrar(VIBRACION[color]);
  racha = color === 'verde' ? racha + 1 : 0;
  const enRacha = racha;
  await Promise.all([guardar({ zona, posicion }), animar(1.1, (t, reloj) => {
    ctx.save();
    temblar(ctx, color === 'verde' ? Math.max(0, 4 - t * 12) : 0, t);
    pintarPenalti({ ...escena, t: 0 }, reloj);
    pintarSello(ctx, { tipo: 'tiro', zona, color }, t);
    if (color === 'verde') confeti(ctx, t + 1.5, 50);
    ctx.restore();
    pintarRotulo(ctx, PRECISION[color], t, 230);
    if (enRacha > 1) textoGrande(ctx, `¡RACHA ${enRacha}!`, 286, t);
  })]);
}

const LANZAR = { tiro: lanzarTiro, parada: lanzarParada };

function publicar(datos) {
  return fetch('penaltis.php', { method: 'POST', body: new URLSearchParams({ csrf: config.csrf, ...datos }) });
}

async function guardarLanzamiento(datos) {
  for (;;) {
    const r = await publicar({ accion: 'lanzar', duelo: config.duelo, ...datos }).catch(() => null);
    if (r?.ok) return;
    if (r) {
      location.reload();
      await new Promise(() => {});
    }
    texto.textContent = 'Sin conexión. Reintentando…';
    await new Promise((listo) => setTimeout(listo, 2000));
  }
}

function mostrarEnvio() {
  const formulario = el('enviar');
  formulario.hidden = false;
  formulario.scrollIntoView({ block: 'nearest' });
  formulario.querySelector('input[type=text], button').focus({ preventScroll: true });
}

async function modoJugar() {
  const [primero, ultimo] = config.porTipo;
  const total = ultimo - primero + 1;
  if (config.pendientes.length) await empezar(`${total} tiros y ${total} paradas. Los penaltis se ven cuando hayáis jugado los dos.`);
  if (config.pendientes[0]?.tipo === 'tiro' && config.pendientes[0].numero === primero) await soltarRecado();
  let anterior = null;
  for (const { tipo, numero } of config.pendientes) {
    const cuenta = `${numero - primero + 1} de ${total}`;
    marcarTurno(tipo, numero - primero);
    texto.textContent = tipo === 'tiro' ? `Tiro ${cuenta}: ¿dónde la pones?` : `Parada ${cuenta}: ¿adónde te tiras?`;
    if (tipo !== anterior) await anunciarTurno(tipo);
    anterior = tipo;
    await LANZAR[tipo]((datos) => guardarLanzamiento({ tipo, numero, ...datos }));
  }
  marcarTurno('parada', total);
  texto.textContent = '';
  enReposo(escenaDe('parada'));
  mostrarEnvio();
}

async function modoTutorial() {
  const pasos = [
    ['tiro', 'Toca una zona de la portería. Después para la barra en el verde.'],
    ['tiro', 'Otra vez. En rojo se va fuera. En verde puede entrar aunque te adivinen el lado.'],
    ['parada', 'Ahora eres el portero: adivina el lado y la paras.'],
  ];
  await empezar('Dos tiros y una parada de prueba. No cuentan.');
  for (const [i, [tipo, ayuda]] of pasos.entries()) {
    const primero = pasos.findIndex(([t]) => t === tipo);
    marcarTurno(tipo, i - primero);
    texto.textContent = ayuda;
    if (i === primero) await anunciarTurno(tipo);
    await LANZAR[tipo](async () => {});
  }
  texto.textContent = '';
  mostrarEnvio();
}

async function soltarRecado() {
  if (!config.recado) return;
  enReposo({ tirador: jugadores[config.yo], portero: jugadores[config.rival] });
  await decir(config.rival, config.recado);
}

async function decir(autor, mensaje) {
  if (!mensaje || saltado) return;
  permitirPrisa(false);
  const bocadillo = el('bocadillo');
  bocadillo.querySelector('b').textContent = jugadores[autor].nombre;
  bocadillo.querySelector('p').textContent = mensaje;
  bocadillo.classList.toggle('derecha', Number(autor) === config.b);
  bocadillo.hidden = false;
  texto.textContent = `${jugadores[autor].nombre}: ${mensaje}`;
  const fondo = pintar;
  await animar(3.2, (t, reloj) => fondo(reloj));
  bocadillo.hidden = true;
}

function crearMarcador() {
  const filas = [config.a, config.b].map((id, i) => ({ id, nombre: jugadores[id].nombre, marcas: [], total: config.marcador[i] }));
  const marcador = { filas, casillas: 5 };
  return {
    marcador,
    nuevaTanda(casillas) {
      marcador.casillas = casillas;
      filas.forEach((f) => { f.marcas = []; });
    },
    apuntar({ tirador, resultado }) {
      const fila = filas.find((f) => f.id === tirador);
      fila.marcas.push(resultado);
      if (resultado === 'gol') fila.total += 1;
    },
  };
}

function sonarResultado(resultado) {
  sonido[resultado]();
  if (resultado === 'gol') sonido.red();
  if (resultado === 'parada') sonido.guantes();
}

function narrar({ tirador, portero, resultado, tiro, parada }) {
  if (resultado === 'gol' && tiro.zona === parada.zona) return `¡Se le cuela a ${jugadores[portero].nombre}!`;
  return {
    gol: `Gol de ${jugadores[tirador].nombre}`,
    parada: `La para ${jugadores[portero].nombre}`,
    fuera: `${jugadores[tirador].nombre} la manda fuera`,
  }[resultado];
}

const REMATES = {
  gol: ['corre', 'medioGol', 'salta', 'medioYo', 'corre', 'medioPunos', 'salta', 'medioCorazon'],
  fallo: ['hundido', 'medioTapa', 'patea', 'medioRabia', 'tumba', 'medioFallo'],
};
const GESTOS_PORTERO = { gol: ['porteroTriste', 'porteroProtesta'], parada: ['porteroFeliz', 'porteroSalta'], fuera: ['porteroSalta', 'porteroFeliz'] };

function crearRealizador() {
  const vistos = { gol: config.fiesta, fallo: config.fiesta };
  return (j, i, ultimo) => {
    const tipo = j.resultado === 'gol' ? 'gol' : 'fallo';
    const n = vistos[tipo]++;
    return { cerca: ultimo || i === 3, remate: REMATES[tipo][n % REMATES[tipo].length], gestoPortero: GESTOS_PORTERO[j.resultado][Math.floor(n / 2) % 2] };
  };
}

async function reproducirTanda(jugadas, marcador, realizar) {
  const { tanda } = jugadas[0];
  marcador.nuevaTanda(tanda === 1 ? 5 : 3);
  const mensajes = config.mensajes[tanda] ?? {};
  const escenas = jugadas.map((j, i) => ({
    tirador: jugadores[j.tirador], portero: jugadores[j.portero], tiro: j.tiro, parada: j.parada,
    resultado: j.resultado, rotulo: ROTULOS[j.resultado], reaccion: true, marcador: marcador.marcador, cartel: true, ...realizar(j, i, i === jugadas.length - 1),
  }));
  adelantarPenalti(escenas[0]);
  for (const [i, j] of jugadas.entries()) {
    const escena = escenas[i];
    if (escenas[i + 1]) adelantarPenalti(escenas[i + 1]);
    else adelantarFinal();
    marcador.marcador.turno = j.tirador;
    enReposo(escena);
    if (i === 0) for (const id of [config.a, config.b]) await decir(id, mensajes[id]);
    texto.textContent = `Tira ${jugadores[j.tirador].nombre}`;
    if (!saltado) sonido.tension();
    acelerable = true;
    await animar(1, (t, reloj) => pintarPenalti({ ...escena, t: 0 }, reloj));
    await animarPenalti(escena, () => {
      if (!saltado) {
        sonarResultado(j.resultado);
        if (j.resultado === 'gol') vibrar([40, 60, 120]);
      }
      marcador.apuntar(j);
      texto.textContent = narrar(j);
    });
  }
  permitirPrisa(false);
}

async function rotuloMuerteSubita() {
  if (!saltado) sonido.empate();
  await animar(3, (t, reloj) => {
    pintarPenalti({ t: 0, tirador: jugadores[config.a], portero: jugadores[config.b] }, reloj);
    if (t < 1.1) pintarRotulo(ctx, 'empate', t, 160);
    else pintarRotulo(ctx, 'muerte', t - 1.1, 160);
  });
}

async function modoVer() {
  const { a, b } = config;
  el('saltar').hidden = !config.saltable;
  enReposo({ tirador: jugadores[a], portero: jugadores[b] });
  await empezar('Toca la pantalla para acelerar entre tiro y tiro.');
  document.querySelector('.arcade-pantalla').addEventListener('pointerdown', () => { prisa ||= acelerable; });
  sonido.ambiente(true);
  sonido.pitido();
  const marcador = crearMarcador();
  const realizar = crearRealizador();
  const tandas = [1, 2].map((n) => config.jugadas.filter((j) => j.tanda === n)).filter((t) => t.length);
  for (const [i, jugadas] of tandas.entries()) {
    if (i > 0) await rotuloMuerteSubita();
    await reproducirTanda(jugadas, marcador, realizar);
  }
  el('saltar').hidden = true;
  await terminar(marcador);
}

function adelantarFinal() {
  const { a, b, ganador } = config;
  if (!ganador) return;
  for (const animacion of ['espaldas', ...final.fiestas, 'foto']) adelantar(jugadores[ganador], animacion);
  adelantar(jugadores[ganador === a ? b : a], final.derrota);
}

async function terminar({ marcador }) {
  const goles = Object.fromEntries(marcador.filas.map((f) => [f.id, f.total]));
  const { a, b, ganador } = config;
  if (ganador) {
    const perdedor = ganador === a ? b : a;
    const equipos = [a, b].map((id) => ({ nombre: jugadores[id].nombre, goles: goles[id] }));
    let inicio = null;
    let acto = 0;
    pintar = (reloj) => {
      inicio ??= reloj;
      const t = reloj - inicio;
      if (acto === 0 && t > PLANOS.bis) { acto = 1; sonido.detener(); sonido.derrota(); }
      if (acto === 1 && t > PLANOS.derrota) { acto = 2; sonido.fiesta(); }
      pintarCelebracion(t, jugadores[ganador], jugadores[perdedor], final, equipos, config.desempate);
    };
    sonido.fiesta();
    texto.textContent = `Gana ${jugadores[ganador].nombre} (${goles[a]}-${goles[b]}). ${config.explicacion}`;
  } else {
    await rotuloMuerteSubita();
    texto.textContent = 'Empate. Se decide hoy en la muerte súbita.';
  }
  await publicar({ accion: 'visto', duelo: config.duelo }).catch(() => {});
  el('final').hidden = false;
}

async function empezar(aviso) {
  if (config.modo !== 'ver') enReposo(escenaDe('tiro'));
  texto.textContent = aviso;
  const boton = el('empezar');
  boton.disabled = false;
  boton.textContent = '▶ Empezar';
  await unClic(boton);
  boton.hidden = true;
  sonido.activar();
}

function pintarSilencio() {
  const boton = el('silencio');
  boton.textContent = sonido.silencio ? '🔇 Sin sonido' : '🔊 Con sonido';
}

el('silencio').addEventListener('click', () => { sonido.alternar(); pintarSilencio(); });
el('saltar').addEventListener('click', () => { saltado = true; });
pintarSilencio();

const final = config.modo === 'ver' ? elegirFinal(config.fiesta) : null;
const hojas = final ? ['juego', 'cerca', 'gol', 'fallo', ...(config.ganador ? ['espaldas', ...final.fiestas, final.derrota] : [])] : ['juego'];

const ESPERA_SONIDO = 5000;
const sonidoListo = () => Promise.race([sonido.preparar(config.version).catch(() => {}), new Promise((listo) => setTimeout(listo, ESPERA_SONIDO))]);

Promise.all([cargarArte(config.version, config.jugadores, hojas), sonidoListo()]).then(() => {
  requestAnimationFrame(bucle);
  return { jugar: modoJugar, tutorial: modoTutorial, ver: modoVer }[config.modo]();
});
