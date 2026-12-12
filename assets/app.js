// Formulario de jornada: añadir/quitar filas de partidos
const filas = document.getElementById('filas');
if (filas) {
  const plantilla = document.getElementById('plantilla-fila');
  let n = filas.children.length;

  document.getElementById('anadir').addEventListener('click', () => {
    const fechas = filas.querySelectorAll('[type=datetime-local]');
    filas.insertAdjacentHTML('beforeend', plantilla.innerHTML.replaceAll('__i__', 'n' + n++));
    const nueva = filas.lastElementChild;
    // La nueva fila hereda la fecha de la anterior: suele ser el mismo finde
    const fecha = fechas.length ? fechas[fechas.length - 1].value : '';
    if (fecha) nueva.querySelector('[type=datetime-local]').value = fecha;
    nueva.querySelector('input:not([type=hidden])').focus();
  });

  filas.addEventListener('click', (ev) => {
    const boton = ev.target.closest('.quitar');
    if (!boton) return;
    const fila = boton.closest('.fila');
    if (fila.dataset.tienePron === '1' && !confirm('¿Quitar este partido? Se borrarán sus pronósticos al guardar.')) return;
    fila.remove();
  });
}

// Inputs de goles: seleccionar al enfocar y saltar al siguiente al escribir
document.querySelectorAll('.goles input').forEach((input) => {
  input.addEventListener('focus', () => input.select());
  input.addEventListener('input', () => {
    input.value = input.value.replace(/\D/g, '');
    if (input.value.length === 1 && input.nextElementSibling?.tagName === 'I') {
      input.parentElement.querySelector('input:last-of-type').focus();
    }
  });
});

// Perfil: recortar la foto a cuadrado 320x320 en el navegador y subirla
const subirFoto = document.getElementById('subir-foto');
if (subirFoto) {
  const estado = document.getElementById('estado-foto');
  subirFoto.addEventListener('change', async () => {
    const archivo = subirFoto.files[0];
    if (!archivo) return;
    estado.textContent = 'Subiendo…';
    try {
      const img = await createImageBitmap(archivo);
      const lado = Math.min(img.width, img.height);
      const T = 320;
      const canvas = document.createElement('canvas');
      canvas.width = canvas.height = T;
      canvas.getContext('2d').drawImage(img, (img.width - lado) / 2, (img.height - lado) / 2, lado, lado, 0, 0, T, T);
      const blob = await new Promise((ok) => canvas.toBlob(ok, 'image/jpeg', 0.85));
      const datos = new FormData();
      datos.append('accion', 'foto');
      datos.append('csrf', subirFoto.dataset.csrf);
      datos.append('foto', blob, 'foto.jpg');
      const r = await fetch('perfil.php', { method: 'POST', body: datos });
      if (!r.ok) throw new Error(await r.text());
      location.reload();
    } catch (e) {
      estado.textContent = 'No se pudo subir la foto 😕';
    }
  });
}

// Ocultar el aviso de "Guardado"
const toast = document.querySelector('.toast');
if (toast) {
  setTimeout(() => toast.classList.add('fuera'), 1800);
  history.replaceState(null, '', location.href.replace(/[?&]ok\b/, ''));
}

// Confirmación antes de enviar formularios peligrosos (sin JS inline, por la CSP)
document.querySelectorAll('form[data-confirmar]').forEach((form) => {
  form.addEventListener('submit', (ev) => {
    if (!confirm(form.dataset.confirmar)) ev.preventDefault();
  });
});

// Pie: va cambiando la frase cada 3 segundos con un fundido
const firma = document.getElementById('firma');
if (firma) {
  const frases = JSON.parse(firma.dataset.frases);
  let i = 0;
  setInterval(() => {
    firma.classList.add('fuera');
    setTimeout(() => {
      i = (i + 1) % frases.length;
      firma.textContent = frases[i];
      firma.classList.remove('fuera');
    }, 400);
  }, 3000);
}
