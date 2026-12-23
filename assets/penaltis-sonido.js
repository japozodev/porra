const sonido = (() => {
  const CLAVE = 'penaltis-silencio';
  const MUESTREO = 44100;
  const VOLUMEN = 0.8;
  const RETRASO_MAXIMO = 500;

  const segundos = (s) => Math.round(s * MUESTREO);
  const azar = (min, max) => min + Math.random() * (max - min);

  const unaVez = (crear) => { let valor; return () => (valor ??= crear()); };

  function crearRuido(dura, canales, forma) {
    const buffer = new AudioBuffer({ length: segundos(dura), numberOfChannels: canales, sampleRate: MUESTREO });
    for (let c = 0; c < canales; c++) {
      const datos = buffer.getChannelData(c);
      for (let i = 0; i < datos.length; i++) datos[i] = azar(-1, 1) * forma(i / datos.length);
    }
    return buffer;
  }

  const ruidoBlanco = unaVez(() => crearRuido(3, 1, () => 1));
  const ecoEstadio = unaVez(() => crearRuido(1.3, 2, (x) => (1 - x) ** 4));
  const curvaSaturada = unaVez(() => Float32Array.from({ length: 1025 }, (_, i) => Math.tanh((i / 512 - 1) * 3)));

  function crearMesa(ctx) {
    const suma = new BiquadFilterNode(ctx, { type: 'highpass', frequency: 32 });
    suma.connect(ctx.destination);
    const sala = new ConvolverNode(ctx, { buffer: ecoEstadio() });
    sala.connect(suma);
    return { ctx, suma, sala };
  }

  function canal({ ctx, suma, sala }, { nivel = 1, eco = 0, lado = 0, saturado = false, agudos = 0 } = {}) {
    const entrada = new GainNode(ctx);
    const fin = new GainNode(ctx, { gain: nivel });
    let nodo = entrada;
    if (saturado) nodo = nodo.connect(new WaveShaperNode(ctx, { curve: curvaSaturada() }));
    if (agudos) nodo = nodo.connect(new BiquadFilterNode(ctx, { type: 'lowpass', frequency: agudos }));
    nodo.connect(fin).connect(new StereoPannerNode(ctx, { pan: lado })).connect(suma);
    if (eco) fin.connect(new GainNode(ctx, { gain: eco })).connect(sala);
    return entrada;
  }

  function trazar(param, t, puntos) {
    puntos.forEach(([dt, valor], i) => (i ? param.linearRampToValueAtTime(valor, t + dt) : param.setValueAtTime(valor, t + dt)));
  }

  function caer(param, t, desde, hasta, dura) {
    param.setValueAtTime(desde, t);
    param.exponentialRampToValueAtTime(hasta, t + dura);
  }

  function oscilar(ctx, opciones, t = 0, fin = null) {
    const o = new OscillatorNode(ctx, opciones);
    o.start(t);
    if (fin !== null) o.stop(fin);
    return o;
  }

  const PARCHES = {
    bajo: {
      nivel: 0.9, ataque: 0.003, caida: 0.22, sosten: 0.35, soltar: 0.05,
      portadoras: [{ ratio: 1, mods: [{ ratio: 1, indice: 3.2, caida: 0.12, sosten: 0.3 }, { ratio: 5, indice: 2.4, caida: 0.025, sosten: 0.02 }] }],
    },
    metal: {
      nivel: 0.4, ataque: 0.02, caida: 0.15, sosten: 0.75, soltar: 0.09,
      portadoras: [
        { ratio: 1, afinado: -5, mods: [{ ratio: 1, indice: 2.8, ataque: 0.045, caida: 0.12, sosten: 0.6 }] },
        { ratio: 1, afinado: 6, mods: [{ ratio: 2, indice: 1.3, ataque: 0.06, caida: 0.15, sosten: 0.6 }] },
      ],
      vibrato: 9,
    },
    solista: {
      nivel: 0.55, ataque: 0.006, caida: 0.3, sosten: 0.8, soltar: 0.1, arrastre: -140, vibrato: 42,
      portadoras: [{ ratio: 1, mods: [{ ratio: 1, indice: 2.1, caida: 0.3, sosten: 0.75 }, { ratio: 3, indice: 0.7, caida: 0.1, sosten: 0.4 }] }],
    },
    guitarra: {
      nivel: 0.4, ataque: 0.003, caida: 0.12, sosten: 0.45, soltar: 0.04,
      portadoras: [{ ratio: 1, mods: [{ ratio: 1, indice: 2.6, caida: 0.09, sosten: 0.4 }] }],
    },
    campana: {
      nivel: 0.4, ataque: 0.002, caida: 0.16, sosten: 0.12, soltar: 0.3,
      portadoras: [
        { ratio: 1, mods: [{ ratio: 3.5, indice: 1.6, caida: 0.1, sosten: 0.1 }] },
        { ratio: 2, mods: [{ ratio: 7, indice: 0.7, caida: 0.04, sosten: 0 }] },
      ],
    },
    piano: {
      nivel: 0.4, ataque: 0.003, caida: 0.5, sosten: 0.3, soltar: 0.35, vibrato: 6,
      portadoras: [
        { ratio: 1, mods: [{ ratio: 1, indice: 1.3, caida: 0.4, sosten: 0.3 }] },
        { ratio: 1, afinado: 5, mods: [{ ratio: 14, indice: 0.35, caida: 0.05, sosten: 0 }] },
      ],
    },
  };

  const hercios = (nota) => 440 * 2 ** ((nota - 69) / 12);

  function envolver(param, t, dura, nivel, { ataque = 0.002, caida, sosten, soltar }) {
    param.setTargetAtTime(nivel, t, ataque / 3);
    param.setTargetAtTime(nivel * sosten, t + ataque, caida);
    param.setTargetAtTime(0, Math.max(t + dura, t + ataque), soltar / 4);
  }

  function vozFM(destino, parche) {
    const ctx = destino.context;
    const volumen = new GainNode(ctx, { gain: 0 });
    volumen.connect(destino);
    const osciladores = [];
    const mods = [];
    const crear = (ratio, afinado = 0) => {
      const o = oscilar(ctx, { detune: afinado });
      osciladores.push({ o, ratio, afinado });
      return o;
    };
    for (const { ratio, afinado, mods: moduladores } of parche.portadoras) {
      const portadora = crear(ratio, afinado);
      portadora.connect(volumen);
      for (const mod of moduladores) {
        const profundidad = new GainNode(ctx, { gain: 0 });
        crear(ratio * mod.ratio, afinado).connect(profundidad).connect(portadora.frequency);
        mods.push({ ...mod, soltar: parche.soltar, ratio: ratio * mod.ratio, profundidad });
      }
    }
    const temblor = new GainNode(ctx, { gain: 0 });
    if (parche.vibrato) {
      oscilar(ctx, { frequency: 5.8 }).connect(temblor);
      osciladores.forEach(({ o }) => temblor.connect(o.detune));
    }

    return (nota, t, dura, fuerza = 1) => {
      const f = hercios(nota);
      for (const { o, ratio, afinado } of osciladores) {
        o.frequency.setValueAtTime(f * ratio, t);
        if (parche.arrastre) trazar(o.detune, t, [[0, afinado + parche.arrastre], [0.05, afinado]]);
      }
      for (const mod of mods) envolver(mod.profundidad.gain, t, dura, mod.indice * f * mod.ratio, mod);
      envolver(volumen.gain, t, dura, parche.nivel * fuerza, parche);
      temblor.gain.setValueAtTime(0, t);
      if (parche.vibrato && dura > 0.25) temblor.gain.setTargetAtTime(parche.vibrato, t + 0.15, 0.08);
    };
  }

  function instrumento(destino, nombre, voces = 1) {
    const canales = Array.from({ length: voces }, () => vozFM(destino, PARCHES[nombre]));
    return (notas, t, dura, fuerza) => notas.forEach((nota, i) => canales[i](nota, t, dura, fuerza));
  }

  const SEMITONOS = { C: 0, D: 2, E: 4, F: 5, G: 7, A: 9, B: 11 };
  const ALTERACION = { '#': 1, b: -1 };

  function leerNota(texto) {
    const [, letra, alteracion, octava] = texto.match(/^([A-G])([#b]?)(\d)$/);
    return 12 * (Number(octava) + 1) + SEMITONOS[letra] + (ALTERACION[alteracion] ?? 0);
  }

  function interpretar(tocar, partitura, t, paso, ligado = 0.88) {
    for (const figura of partitura.trim().split(/\s+/)) {
      const [notas, pasos = 1] = figura.split('/');
      const dura = pasos * paso;
      if (notas !== '-') tocar(notas.split('+').map(leerNota), t, dura * ligado);
      t += dura;
    }
  }

  function soplo(destino, t, dura, { tipo = 'bandpass', filtro, hasta = filtro, q = 0.8, nivel = 1, sube = 0.001 }) {
    const ctx = destino.context;
    const fuente = new AudioBufferSourceNode(ctx, { buffer: ruidoBlanco(), loop: true });
    const f = new BiquadFilterNode(ctx, { type: tipo, frequency: filtro, Q: q });
    const g = new GainNode(ctx, { gain: 0 });
    if (hasta !== filtro) caer(f.frequency, t, filtro, hasta, dura);
    g.gain.setValueAtTime(0, t);
    g.gain.linearRampToValueAtTime(nivel, t + sube);
    g.gain.exponentialRampToValueAtTime(nivel * 0.001, t + dura);
    fuente.connect(f).connect(g).connect(destino);
    fuente.start(t, azar(0, 2.5));
    fuente.stop(t + dura);
  }

  function membrana(destino, t, dura, { desde, hasta, nivel = 1, onda = 'sine' }) {
    const ctx = destino.context;
    const o = oscilar(ctx, { type: onda }, t, t + dura);
    const g = new GainNode(ctx, { gain: 0 });
    caer(o.frequency, t, desde, hasta, dura * 0.45);
    caer(g.gain, t, nivel, nivel * 0.001, dura);
    o.connect(g).connect(destino);
  }

  const PIEZAS = {
    bombo: { dura: 0.3, golpe(destino) {
      membrana(destino, 0, 0.28, { desde: 190, hasta: 48 });
      soplo(destino, 0, 0.02, { filtro: 3500, nivel: 0.6 });
    } },
    caja: { dura: 0.22, golpe(destino) {
      membrana(destino, 0, 0.13, { desde: 290, hasta: 175, nivel: 0.6, onda: 'triangle' });
      soplo(destino, 0, 0.2, { tipo: 'highpass', filtro: 1500, nivel: 0.55 });
    } },
    plato: { dura: 0.06, golpe: (destino) => soplo(destino, 0, 0.05, { tipo: 'highpass', filtro: 8000, nivel: 0.3 }) },
    platillo: { dura: 1.35, golpe: (destino) => soplo(destino, 0, 1.3, { tipo: 'highpass', filtro: 5000, nivel: 0.45 }) },
    timbal: { dura: 0.32, golpe(destino) {
      membrana(destino, 0, 0.3, { desde: 240, hasta: 150, nivel: 0.8 });
      soplo(destino, 0, 0.04, { filtro: 1800, nivel: 0.3 });
    } },
  };
  const TONO_TIMBAL = 150;
  const muestras = {};

  const grabarBateria = unaVez(() => Promise.all(Object.entries(PIEZAS).map(async ([nombre, { dura, golpe }]) => {
    const ctx = new OfflineAudioContext(1, segundos(dura), MUESTREO);
    golpe(ctx.destination);
    muestras[nombre] = await ctx.startRendering();
  })));

  function golpear(destino, buffer, t, fuerza = 1, velocidad = 1) {
    const ctx = destino.context;
    const fuente = new AudioBufferSourceNode(ctx, { buffer, playbackRate: velocidad });
    fuente.connect(new GainNode(ctx, { gain: fuerza })).connect(destino);
    fuente.start(t);
  }

  function encadenar(destino, pieza, t, golpes) {
    const muestra = muestras[pieza].getChannelData(0);
    const cadena = new AudioBuffer({ length: segundos(golpes.at(-1)[0]) + muestra.length, sampleRate: MUESTREO });
    const datos = cadena.getChannelData(0);
    for (const [dt, fuerza] of golpes) {
      const inicio = segundos(dt);
      for (let i = 0; i < muestra.length; i++) datos[inicio + i] += muestra[i] * fuerza;
    }
    golpear(destino, cadena, t);
  }

  function ritmo(destino, pieza, dibujo, t, paso) {
    const golpes = [...dibujo].map((c, i) => [i * paso, { X: 1, x: 0.6 }[c]]).filter(([, fuerza]) => fuerza);
    encadenar(destino, pieza, t, golpes);
  }

  function redoble(destino, t, dura, golpes) {
    encadenar(destino, 'caja', t, Array.from({ length: golpes }, (_, i) => [(i * dura) / golpes, 0.15 + 0.75 * (i / golpes) ** 1.5]));
  }

  const BOCAS = {
    o: [475, 900, 2450, 3300],
    a: [760, 1250, 2600, 3500],
    u: [340, 760, 2300, 3300],
  };
  const NIVELES_BOCA = [0.9, 0.95, 0.9, 0.55];
  const RESONANCIA = [7, 10, 17, 17];

  function crearBoca(destino, vocal) {
    const ctx = destino.context;
    const entrada = new GainNode(ctx);
    BOCAS[vocal].forEach((frequency, i) => {
      entrada.connect(new BiquadFilterNode(ctx, { type: 'bandpass', frequency, Q: RESONANCIA[i] }))
        .connect(new GainNode(ctx, { gain: NIVELES_BOCA[i] })).connect(destino);
    });
    return { entrada };
  }

  function coro({ entrada }, { t, dura, nota, hasta = nota, voces = 6, nivel = 1, sube = 0.08, baja = 0.25 }) {
    const ctx = entrada.context;
    for (let i = 0; i < voces; i++) {
      const inicio = t + azar(0, 0.05);
      const fin = inicio + dura;
      const o = oscilar(ctx, { type: 'sawtooth', detune: azar(-35, 35) }, inicio, fin);
      caer(o.frequency, inicio, hercios(nota), hercios(hasta), dura);
      const g = new GainNode(ctx, { gain: 0 });
      trazar(g.gain, inicio, [[0, 0], [sube, nivel / voces], [dura - baja, nivel / voces], [dura, 0]]);
      o.connect(g).connect(entrada);
    }
  }

  function rugido(mesa, { t = 0, puntos, brillo = 1, eco = 0.2 }) {
    const { ctx } = mesa;
    for (const lado of [-0.8, 0.8]) {
      const destino = canal(mesa, { lado, eco });
      const fuerza = new GainNode(ctx, { gain: 0 });
      trazar(fuerza.gain, t, puntos);
      fuerza.connect(destino);
      const fuente = new AudioBufferSourceNode(ctx, { buffer: ruidoBlanco(), loop: true, playbackRate: azar(0.9, 1.1) });
      for (const [frecuencia, q, nivel] of [[480, 0.9, 1], [1050, 1, 0.8 * brillo], [2300, 0.9, 0.35 * brillo]]) {
        fuente.connect(new BiquadFilterNode(ctx, { type: 'bandpass', frequency: frecuencia, Q: q }))
          .connect(new GainNode(ctx, { gain: nivel })).connect(fuerza);
      }
      fuente.start(t, azar(0, 2.5));
    }
  }

  function tonada(nombre, partitura, paso, opciones) {
    return (mesa) => interpretar(instrumento(canal(mesa, { eco: 0.12, ...opciones }), nombre, 3), partitura, 0, paso);
  }

  function silbato(mesa) {
    const { ctx } = mesa;
    const destino = canal(mesa, { eco: 0.25 });
    for (const [t, dura] of [[0, 0.13], [0.19, 0.42]]) {
      const g = new GainNode(ctx, { gain: 0 });
      trazar(g.gain, t, [[0, 0], [0.012, 0.3], [dura - 0.03, 0.3], [dura, 0]]);
      const trino = new GainNode(ctx, { gain: 0.65 });
      oscilar(ctx, { frequency: 38 }, t, t + dura).connect(new GainNode(ctx, { gain: 0.35 })).connect(trino.gain);
      trino.connect(g).connect(destino);
      for (const f of [2750, 2930]) oscilar(ctx, { frequency: f }, t, t + dura).connect(trino);
      soplo(destino, t, dura, { filtro: 2900, q: 3, nivel: 0.12 });
    }
  }

  function chut(mesa) {
    const destino = canal(mesa, { saturado: true, eco: 0.1 });
    membrana(destino, 0, 0.2, { desde: 260, hasta: 55, nivel: 1 });
    membrana(destino, 0, 0.05, { desde: 900, hasta: 240, nivel: 0.5, onda: 'triangle' });
    soplo(destino, 0, 0.05, { filtro: 2200, nivel: 0.9 });
    soplo(destino, 0.03, 0.25, { filtro: 1500, hasta: 500, q: 1.5, nivel: 0.12 });
  }

  function balonEnRed(mesa) {
    const destino = canal(mesa, { eco: 0.12 });
    membrana(destino, 0, 0.14, { desde: 150, hasta: 70, nivel: 0.5 });
    soplo(destino, 0, 0.5, { filtro: 4200, hasta: 1300, q: 1.1, nivel: 0.8, sube: 0.015 });
    for (let i = 0; i < 9; i++) soplo(destino, 0.02 + i * 0.035 + azar(0, 0.012), 0.04, { filtro: azar(2500, 5500), q: 3, nivel: 0.7 * 0.8 ** i });
  }

  function palmada(mesa) {
    const destino = canal(mesa, { saturado: true, eco: 0.15 });
    for (const [t, fuerza] of [[0, 1], [0.045, 0.7]]) {
      soplo(destino, t, 0.07, { filtro: 1100, q: 1.2, nivel: fuerza });
      membrana(destino, t, 0.16, { desde: 210, hasta: 85, nivel: 0.8 * fuerza });
    }
  }

  function latidos(mesa) {
    const corazon = canal(mesa, { saturado: true, agudos: 700 });
    for (const [t, fuerza] of [[0, 0.8], [0.17, 0.55], [0.5, 1], [0.67, 0.7]]) membrana(corazon, t, 0.2, { desde: 125, hasta: 52, nivel: fuerza });
    redoble(canal(mesa, { nivel: 0.4, eco: 0.2 }), 0.1, 0.86, 18);
  }

  function fanfarria(mesa) {
    interpretar(instrumento(canal(mesa, { eco: 0.25 }), 'metal', 3),
      'D4+A4+D5/2 D4+A4+D5/1 F4+C5+F5/3 G4+D5+G5/2 A4+E5+A5/2 D5+F#5+A5/6', 0.75, 0.095);
  }

  function paradon(mesa) {
    rugido(mesa, { puntos: [[0, 0], [0.12, 0.4], [0.5, 0.3], [1.6, 0]] });
    coro(crearBoca(canal(mesa, { nivel: 0.9, eco: 0.4 }), 'o'), { t: 0.03, dura: 1.1, nota: 57, hasta: 52, voces: 9, baja: 0.7 });
    golpear(canal(mesa, { nivel: 0.9, eco: 0.2 }), muestras.timbal, 0, 1, 90 / TONO_TIMBAL);
    interpretar(instrumento(canal(mesa, { nivel: 0.55, eco: 0.2 }), 'metal', 3), 'E4+B4+E5/1 -/1 E4+B4+E5/1 G4+D5+G5/2 F#4+C#5+F#5/5', 0.12, 0.085);
  }

  function lamento(mesa) {
    rugido(mesa, { puntos: [[0, 0], [0.18, 0.3], [0.6, 0.22], [1.6, 0]], brillo: 0.6 });
    const gente = crearBoca(canal(mesa, { nivel: 0.8, eco: 0.4 }), 'u');
    for (const nota of [50, 57]) coro(gente, { t: 0.02, dura: 1.4, nota, hasta: nota - 7, voces: 8, sube: 0.15, baja: 0.8 });
    interpretar(instrumento(canal(mesa, { nivel: 0.6, eco: 0.2 }), 'metal', 2), 'Bb3+E4/2 A3+Eb4/2 Ab3+D4/2 G3+Db4/5', 0.1, 0.1);
  }

  function muerteSubita(mesa) {
    const paso = 0.11;
    const caja = canal(mesa, { eco: 0.3, saturado: true, nivel: 0.7 });
    ritmo(caja, 'timbal', 'X..X..X.X.......', 0, paso);
    ritmo(caja, 'bombo', 'X..X..X.X.......', 0, paso);
    interpretar(instrumento(canal(mesa, { nivel: 0.6, eco: 0.3 }), 'metal', 3), 'D4+A4+D5/2 -/1 D4+A4+D5/2 -/1 Eb4+Bb4+Eb5/2 D4+Ab4+D5/9', 0, paso);
    interpretar(instrumento(canal(mesa, { nivel: 0.7 }), 'bajo'), 'D2/3 D2/3 Eb2/2 D2/9', 0, paso);
    redoble(canal(mesa, { nivel: 0.3, eco: 0.3 }), 9 * paso, 7 * paso, 14);
  }

  function codaTriste(mesa) {
    interpretar(instrumento(canal(mesa, { nivel: 0.8, eco: 0.4 }), 'solista'), 'A4/3 G4/1 F4/3 E4/1 D4/2 C#4/2 D4/7', 0, 0.145, 0.95);
    interpretar(instrumento(canal(mesa, { nivel: 0.7, eco: 0.35 }), 'piano', 3), 'D3+F3+A3/4 Bb2+D3+G3/4 A2+E3+G3/4 D3+F3+A3/7', 0, 0.145, 0.95);
    interpretar(instrumento(canal(mesa, { nivel: 0.6 }), 'bajo'), 'D2/4 G2/4 A2/4 D2/6', 0, 0.145, 0.95);
    golpear(canal(mesa, { nivel: 0.5, eco: 0.4 }), muestras.timbal, 12 * 0.145, 1, 75 / TONO_TIMBAL);
  }

  const PULSO_GRADA = 0.6;
  const DURA_GRADA = 20 * PULSO_GRADA;
  const CRUCE = 2;

  function grada(mesa) {
    rugido(mesa, { puntos: [[0, 0], [CRUCE, 0.3], [5, 0.22], [8, 0.34], [DURA_GRADA, 0.3], [DURA_GRADA + CRUCE, 0]], brillo: 0.7 });
    const lejos = canal(mesa, { nivel: 0.8, eco: 0.9, lado: 0.3, agudos: 1500 });
    ritmo(lejos, 'timbal', 'X.X.XXX.X.X.XXX.X.X.X.X.XXXXX...X.X.XXX.', 0, PULSO_GRADA / 2);
    const gente = crearBoca(lejos, 'o');
    const cantar = ([nota], t, dura) => coro(gente, { t, dura: dura + 0.12, nota, voces: 5, nivel: 0.8 });
    interpretar(cantar, 'G3/1 G3/1 Bb3/2 A3/1 F3/3 G3/1 G3/1 C4/2 Bb3/1 A3/1 G3/2', PULSO_GRADA * 2, PULSO_GRADA);
  }

  const PASO = 60 / 140 / 4;
  const COMPAS = 16 * PASO;
  const ACORDES = ['D', 'D', 'F', 'G', 'Bb', 'Bb', 'C', 'A', 'D', 'D', 'G', 'G', 'Bb', 'C', 'D', 'A'];
  const RAIZ = { D: 38, F: 41, G: 43, Bb: 34, C: 36, A: 33 };

  const ESTRIBILLO = `
    D5/3 F#5/3 A5/2 -/2 G5/2 F#5/2 E5/2
    F5/3 A5/3 C6/2 B5/4 G5/2 A5/2
    Bb5/3 A5/3 F5/2 D5/4 F5/2 G5/2
    G5/3 E5/3 C5/2 C#5/2 E5/2 A5/4`;
  const SEGUNDA_VOZ = `
    A4/3 D5/3 F#5/2 -/2 D5/2 D5/2 C#5/2
    C5/3 F5/3 A5/2 G5/4 D5/2 D5/2
    F5/3 F5/3 D5/2 Bb4/4 D5/2 D5/2
    E5/3 C5/3 G4/2 A4/2 C#5/2 E5/4`;
  const SOLO = `
    A5/6 G5/1 F5/1 G5/2 F5/2 D5/2 C5/2
    D5/2 F5/2 G5/2 B5/6 A5/2 G5/2
    Bb5/2 A5/1 G5/1 F5/2 D5/2 E5/2 G5/2 C6/2 E6/2
    D6/10 C6/2 A5/2 C#6/2`;
  const COLCHON = `
    -/2 F4+A4+C5/4 F4+A4+C5/2 -/2 F4+A4+C5/4 F4+A4+D5/2
    -/2 G4+B4+D5/4 G4+B4+D5/2 -/2 G4+B4+D5/4 G4+B4+F5/2
    -/2 F4+Bb4+D5/4 F4+Bb4+D5/2 -/2 G4+C5+E5/4 G4+C5+E5/2
    F#4+A4+D5/8 G4+A4+C#5/2 -/1 G4+A4+C#5/2 -/1 G4+A4+C#5/2`;

  function tocarBajo(mesa) {
    const bajo = instrumento(canal(mesa, { nivel: 0.62, saturado: true }), 'bajo');
    const figuras = [[0, null, 12, 0, null, 7, 12, null], [0, 0, 12, null, 0, null, 7, 12]];
    ACORDES.forEach((acorde, i) => figuras[i % 2].forEach((intervalo, j) => {
      if (intervalo !== null) bajo([RAIZ[acorde] + intervalo], (i * 8 + j) * PASO, PASO * 0.85, intervalo === 12 ? 1 : 0.85);
    }));
  }

  function tocarGuitarras(mesa) {
    const guitarra = instrumento(canal(mesa, { nivel: 0.17, saturado: true, agudos: 4200, lado: -0.35, eco: 0.08 }), 'guitarra', 3);
    ACORDES.forEach((acorde, i) => {
      const raiz = RAIZ[acorde] + 12;
      [0, 2, 3, 6].forEach((j) => guitarra([raiz, raiz + 7, raiz + 12], (i * 8 + j) * PASO, PASO * (j === 3 ? 2.5 : 1.2), j ? 0.8 : 1));
    });
  }

  function tocarBateria(mesa) {
    const graves = canal(mesa, { nivel: 0.62, saturado: true });
    const caja = canal(mesa, { nivel: 0.6, saturado: true, eco: 0.12 });
    const platos = canal(mesa, { nivel: 0.5, lado: 0.3 });
    for (let c = 0; c < 8; c++) {
      const t = c * COMPAS;
      const remate = c === 7;
      ritmo(graves, 'bombo', remate ? 'X.....X.X...X...' : 'X..x..X.x.X...x.', t, PASO);
      ritmo(caja, 'caja', remate ? '....X...XxXx....' : '....X..x....X...', t, PASO);
      ritmo(platos, 'plato', 'X.x.X.x.X.x.X.xx', t, PASO);
      if (c % 4 === 0) golpear(platos, muestras.platillo, t);
    }
    [230, 190, 150, 110].forEach((tono, i) => golpear(caja, muestras.timbal, 7 * COMPAS + (12 + i) * PASO, 1, tono / TONO_TIMBAL));
  }

  function temaVictoria(mesa) {
    tocarBateria(mesa);
    tocarBajo(mesa);
    tocarGuitarras(mesa);
    interpretar(instrumento(canal(mesa, { nivel: 0.62, eco: 0.12 }), 'metal'), ESTRIBILLO, 0, PASO);
    interpretar(instrumento(canal(mesa, { nivel: 0.4, eco: 0.12, lado: 0.3 }), 'metal'), SEGUNDA_VOZ, 0, PASO);
    interpretar(instrumento(canal(mesa, { nivel: 0.3, eco: 0.15, lado: 0.35 }), 'piano', 3), COLCHON, 4 * COMPAS, PASO);
    interpretar(instrumento(canal(mesa, { nivel: 0.5, eco: 0.22, saturado: true, agudos: 6000 }), 'solista'), SOLO, 4 * COMPAS, PASO, 0.95);
  }

  const EFECTOS = {
    pitido: { dura: 0.9, pico: 0.4, tocar: silbato },
    elegir: { dura: 0.35, pico: 0.35, tocar: tonada('campana', 'A5/1 E6/2', 0.045) },
    verde: { dura: 0.8, pico: 0.5, tocar: tonada('campana', 'D5/1 A5/1 D6/1 F#6/4', 0.055) },
    amarillo: { dura: 0.5, pico: 0.45, tocar: tonada('campana', 'D5/1 G5/3', 0.07) },
    rojo: { dura: 0.5, pico: 0.5, tocar: tonada('metal', 'Eb3+A3/1 D3+Ab3/3', 0.08, { saturado: true }) },
    tension: { dura: 1.05, pico: 0.6, tocar: latidos },
    patada: { dura: 0.4, pico: 0.9, tocar: chut },
    red: { dura: 0.6, pico: 0.5, tocar: balonEnRed },
    guantes: { dura: 0.4, pico: 0.8, tocar: palmada },
    gol: { dura: 4.2, cae: 1.6, pico: 0.8, archivo: 'grito' },
    fanfarria: { dura: 2.6, pico: 0.3, tocar: fanfarria },
    parada: { dura: 1.8, pico: 0.75, tocar: paradon },
    fuera: { dura: 1.8, pico: 0.7, tocar: lamento },
    empate: { dura: 2.2, pico: 0.75, tocar: muerteSubita },
    grada: { dura: DURA_GRADA, cola: CRUCE, pico: 0.2, tocar: grada },
    derrota: { dura: 3.2, pico: 0.65, tocar: codaTriste },
    clamor: { dura: 8.5, cae: 4, pico: 0.6, archivo: 'grito' },
    victoria: { dura: 8 * COMPAS, cola: 1.5, pico: 0.8, tocar: temaVictoria },
  };

  function rematar(datos, largo, esBucle, cae) {
    if (esBucle) {
      for (let i = largo; i < datos.length; i++) datos[i - largo] += datos[i];
      return;
    }
    const fundido = segundos(cae);
    for (let i = 0; i < fundido; i++) datos[largo - 1 - i] *= i / fundido;
  }

  function normalizar(pistas, pico) {
    let maximo = 0;
    for (const datos of pistas) for (const v of datos) maximo = Math.max(maximo, Math.abs(v));
    for (const datos of pistas) for (let i = 0; i < datos.length; i++) datos[i] *= pico / maximo;
  }

  let version = '';

  async function leer(archivo) {
    const respuesta = await fetch(`assets/penaltis/${archivo}.mp3?v=${version}`);
    return new OfflineAudioContext(2, 1, MUESTREO).decodeAudioData(await respuesta.arrayBuffer());
  }

  async function sintetizar(tocar, largo) {
    await grabarBateria();
    const ctx = new OfflineAudioContext(2, largo, MUESTREO);
    tocar(crearMesa(ctx));
    return ctx.startRendering();
  }

  async function grabar({ dura, cola = 0, cae = 0.06, pico, tocar, archivo }) {
    const largo = segundos(dura);
    const toma = archivo ? await leer(archivo) : await sintetizar(tocar, largo + segundos(cola));
    const pistas = [0, 1].map((c) => toma.getChannelData(c));
    pistas.forEach((datos) => rematar(datos, largo, cola > 0, cae));
    const utiles = pistas.map((datos) => datos.subarray(0, largo));
    normalizar(utiles, pico);
    const buffer = new AudioBuffer({ length: largo, numberOfChannels: 2, sampleRate: MUESTREO });
    utiles.forEach((datos, c) => buffer.copyToChannel(datos, c));
    return buffer;
  }

  const cintas = {};
  const cinta = (nombre) => (cintas[nombre] ??= grabar(EFECTOS[nombre]));

  async function grabarTodo(v) {
    version = v;
    for (const nombre of Object.keys(EFECTOS)) await cinta(nombre);
  }

  let audio;
  let entrada;
  let salida;
  let silencio = localStorage.getItem(CLAVE) === '1';

  function activar() {
    if (!audio) {
      audio = new AudioContext();
      entrada = new DynamicsCompressorNode(audio, { threshold: -10, knee: 8, ratio: 5, attack: 0.012, release: 0.16 });
      salida = new GainNode(audio, { gain: silencio ? 0 : VOLUMEN });
      entrada.connect(salida).connect(audio.destination);
      document.addEventListener('visibilitychange', () => (document.hidden ? audio.suspend() : audio.resume()));
    }
    audio.resume();
  }

  function alternar() {
    silencio = !silencio;
    localStorage.setItem(CLAVE, silencio ? '1' : '0');
    salida?.gain.setTargetAtTime(silencio ? 0 : VOLUMEN, audio.currentTime, 0.02);
  }

  function reproducir(buffer, loop = false) {
    const fuente = new AudioBufferSourceNode(audio, { buffer, loop });
    const volumen = new GainNode(audio);
    fuente.connect(volumen).connect(entrada);
    fuente.onended = () => volumen.disconnect();
    fuente.start();
    return { fuente, volumen };
  }

  async function sonar(nombre) {
    if (!audio) return;
    const pedido = performance.now();
    const buffer = await cinta(nombre);
    if (performance.now() - pedido < RETRASO_MAXIMO) reproducir(buffer);
  }

  function crearBucle(nombre, fundido) {
    let encendido = false;
    let voz = null;
    return {
      async encender() {
        if (!audio || encendido) return;
        encendido = true;
        const buffer = await cinta(nombre);
        if (encendido) voz ??= reproducir(buffer, true);
      },
      apagar() {
        encendido = false;
        if (!voz) return;
        voz.volumen.gain.setTargetAtTime(0, audio.currentTime, fundido / 5);
        voz.fuente.stop(audio.currentTime + fundido);
        voz = null;
      },
    };
  }

  const murmullo = crearBucle('grada', 0.8);
  const victoria = crearBucle('victoria', 0.3);

  return {
    preparar: grabarTodo,
    activar,
    alternar,
    get silencio() { return silencio; },
    elegir: () => sonar('elegir'),
    parar: (color) => sonar({ verde: 'verde', rojo: 'rojo' }[color] ?? 'amarillo'),
    pitido: () => sonar('pitido'),
    tension: () => sonar('tension'),
    patada: () => sonar('patada'),
    red: () => sonar('red'),
    guantes: () => sonar('guantes'),
    gol: () => { sonar('gol'); sonar('fanfarria'); },
    parada: () => sonar('parada'),
    fuera: () => sonar('fuera'),
    empate: () => sonar('empate'),
    derrota: () => sonar('derrota'),
    ambiente: (activo) => (activo ? murmullo.encender() : murmullo.apagar()),
    fiesta: () => { sonar('clamor'); victoria.encender(); },
    detener: () => victoria.apagar(),
  };
})();
