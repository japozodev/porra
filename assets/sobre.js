const dialogo = document.getElementById('sobre');
const sobre = dialogo.querySelector('.sobre');
const boton = dialogo.querySelector('.sobre-abrir');
const pista = document.getElementById('sobre-pista');
const RECORRIDO = 140;

const dedos = new Map();
let separacionInicial = 0;
let abierto = false;
let ultimoPuntero = '';

const separacion = () => {
  const [a, b] = [...dedos.values()];
  return Math.hypot(a.x - b.x, a.y - b.y);
};

const esperar = (ms) => new Promise((listo) => { setTimeout(listo, ms); });

const rasgar = (parte) => sobre.style.setProperty('--rasgado', parte);

function guardarCromo() {
  if (!dialogo.dataset.cromo) return;
  const datos = new FormData();
  datos.append('n', dialogo.dataset.cromo);
  datos.append('csrf', dialogo.dataset.csrf);
  fetch('cromo.php', { method: 'POST', body: datos, keepalive: true }).catch(() => {});
}

async function abrir() {
  if (abierto) return;
  abierto = true;
  guardarCromo();
  if (boton) navigator.vibrate?.([30, 40, 60]);
  if (boton) boton.hidden = true;
  dialogo.classList.add('abierto');
  const animaciones = dialogo.querySelector('.sobre-cromo').getAnimations();
  await Promise.allSettled(animaciones.map((a) => a.finished));
  document.getElementById('sobre-titulo').textContent = dialogo.dataset.titulo;
  pista.textContent = dialogo.dataset.pista;
  dialogo.classList.add('revelado');
}

function pedirDosDedos() {
  sobre.classList.remove('meneo');
  void sobre.offsetWidth;
  sobre.classList.add('meneo');
  pista.textContent = 'Con un dedo no se abre, ¡usa dos!';
}

function soltar(ev) {
  if (!dedos.has(ev.pointerId)) return;
  const eranDos = dedos.size === 2;
  dedos.delete(ev.pointerId);
  sobre.classList.remove('agarrado');
  if (!eranDos || abierto) return;
  if (ev.type === 'pointerup') abrir();
  else rasgar(0);
}

dialogo.addEventListener('pointerdown', (ev) => {
  ultimoPuntero = ev.pointerType;
  if (!boton || abierto || ev.pointerType !== 'touch' || dedos.size === 2) return;
  dedos.set(ev.pointerId, { x: ev.clientX, y: ev.clientY });
  if (dedos.size < 2) return;
  separacionInicial = separacion();
  sobre.classList.add('agarrado');
  navigator.vibrate?.(15);
});

dialogo.addEventListener('pointermove', (ev) => {
  if (!dedos.has(ev.pointerId)) return;
  dedos.set(ev.pointerId, { x: ev.clientX, y: ev.clientY });
  if (dedos.size < 2 || abierto) return;
  const parte = Math.min(Math.abs(separacion() - separacionInicial) / RECORRIDO, 1);
  rasgar(parte);
  if (parte === 1) abrir();
});

dialogo.addEventListener('pointerup', soltar);
dialogo.addEventListener('pointercancel', soltar);

boton?.addEventListener('click', (ev) => {
  if (ultimoPuntero === 'touch' && ev.detail !== 0) pedirDosDedos();
  else abrir();
});

async function abrirSolo() {
  await esperar(1400);
  sobre.classList.add('meneo');
  await esperar(700);
  sobre.classList.add('agarrado');
  await sobre.animate({ '--rasgado': [0, 1] }, { duration: 1100, easing: 'ease-in', fill: 'forwards' }).finished;
  abrir();
}

Promise.all([...dialogo.querySelectorAll('img')].map((img) => img.decode())).then(() => {
  dialogo.showModal();
  if (!boton) abrirSolo();
}, () => {});
