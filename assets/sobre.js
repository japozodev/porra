const dialogo = document.getElementById('sobre');
const sobre = dialogo.querySelector('.sobre');
const boton = dialogo.querySelector('.sobre-abrir');
const pista = document.getElementById('sobre-pista');
const RECORRIDO = 140; // píxeles que hay que separar los dedos para rasgarlo entero

const dedos = new Map();
let separacionInicial = 0;
let abierto = false;
let ultimoPuntero = '';

const separacion = () => {
  const [a, b] = [...dedos.values()];
  return Math.hypot(a.x - b.x, a.y - b.y);
};

const rasgar = (parte) => sobre.style.setProperty('--rasgado', parte);

function guardarCromo() {
  const datos = new FormData();
  datos.append('n', dialogo.dataset.cromo);
  datos.append('csrf', dialogo.dataset.csrf);
  // Si falla, el sobre vuelve a salir en la próxima visita
  fetch('cromo.php', { method: 'POST', body: datos, keepalive: true }).catch(() => {});
}

async function abrir() {
  if (abierto) return;
  abierto = true;
  guardarCromo();
  navigator.vibrate?.([30, 40, 60]);
  boton.hidden = true;
  dialogo.classList.add('abierto');
  const animaciones = dialogo.querySelector('.sobre-cromo').getAnimations();
  await Promise.allSettled(animaciones.map((a) => a.finished));
  document.getElementById('sobre-titulo').textContent = '¡Cromo nuevo!';
  pista.textContent = 'Ya lo tienes pegado en tu álbum';
  dialogo.classList.add('revelado');
}

function pedirDosDedos() {
  sobre.classList.remove('meneo');
  void sobre.offsetWidth; // reinicia la animación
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
  if (abierto || ev.pointerType !== 'touch' || dedos.size === 2) return;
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

// detail 0: clic de teclado o de lector de pantalla
boton.addEventListener('click', (ev) => {
  if (ultimoPuntero === 'touch' && ev.detail !== 0) pedirDosDedos();
  else abrir();
});

// Con la foto ya cargada, para que no salga un cromo en blanco
dialogo.querySelector('img').decode().then(() => dialogo.showModal(), () => {});
