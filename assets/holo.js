const quieto = matchMedia('(prefers-reduced-motion: reduce)');
const acotar = (v) => Math.min(Math.max(v, 0), 1);

function animarHolo(carta) {
  let destino = null;
  let [x, y] = [0.5, 0.4];
  let cuadro = 0;

  const mover = (ms) => {
    const t = ms / 1000;
    const [dx, dy] = destino ?? (quieto.matches ? [0.5, 0.4] : [0.5 + Math.sin(t * 0.9) * 0.38, 0.45 + Math.cos(t * 0.7) * 0.25]);
    x += (dx - x) * 0.12;
    y += (dy - y) * 0.12;
    carta.style.setProperty('--x', x.toFixed(3));
    carta.style.setProperty('--y', y.toFixed(3));
    cuadro = requestAnimationFrame(mover);
  };

  carta.addEventListener('pointermove', (ev) => {
    const r = carta.getBoundingClientRect();
    destino = [acotar((ev.clientX - r.left) / r.width), acotar((ev.clientY - r.top) / r.height)];
  });
  for (const fin of ['pointerleave', 'pointercancel']) carta.addEventListener(fin, () => { destino = null; });
  addEventListener('deviceorientation', ({ beta, gamma }) => {
    if (gamma !== null && !quieto.matches) destino = [acotar(0.5 + gamma / 50), acotar(0.5 + (beta - 45) / 60)];
  });

  new IntersectionObserver(([{ isIntersecting }]) => {
    cancelAnimationFrame(cuadro);
    if (isIntersecting) cuadro = requestAnimationFrame(mover);
  }).observe(carta);
}

document.querySelectorAll('.holo').forEach(animarHolo);
