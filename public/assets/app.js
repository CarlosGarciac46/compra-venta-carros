// Validación y ayudas del lado del cliente
document.addEventListener('DOMContentLoaded', () => {
  // Modelos dependientes de la marca (formulario de vehículos)
  const marca = document.getElementById('sel-marca');
  const modelo = document.getElementById('sel-modelo');
  if (marca && modelo) {
    const opciones = Array.from(modelo.querySelectorAll('option[data-marca]'));
    const filtrar = () => {
      const actual = modelo.value;
      modelo.innerHTML = '<option value="">' + (marca.value ? '— Selecciona —' : '— Selecciona marca primero —') + '</option>';
      opciones.filter(o => o.dataset.marca === marca.value).forEach(o => modelo.appendChild(o));
      if (actual && Array.from(modelo.options).some(o => o.value === actual)) modelo.value = actual;
    };
    marca.addEventListener('change', () => { modelo.value = ''; filtrar(); });
    filtrar();
  }

  // Sugiere el precio del vehículo al elegirlo en una transacción
  const veh = document.getElementById('sel-vehiculo');
  const pf = document.getElementById('precio-final');
  if (veh && pf && !veh.disabled) {
    veh.addEventListener('change', () => {
      const p = veh.selectedOptions[0]?.dataset.precio;
      if (p && !pf.value) pf.value = p;
    });
  }

  // Placa en mayúsculas mientras se escribe
  const placa = document.querySelector('input[name="placa"]');
  if (placa) placa.addEventListener('input', () => { placa.value = placa.value.toUpperCase(); });
});

/* ============ Buscador de vehículos: sugerencias por inicial + resultados en vivo ============ */
document.addEventListener('DOMContentLoaded', () => {
  const form = document.querySelector('form.filtros');
  const q = document.getElementById('q');
  const lista = document.getElementById('sugerencias');
  if (!form || !q || !lista) return;

  let temporizador, abortarSug, abortarRes, activo = -1;

  const cerrar = () => { lista.hidden = true; q.setAttribute('aria-expanded', 'false'); activo = -1; };
  const marcar = i => {
    const items = lista.querySelectorAll('li');
    items.forEach((li, n) => li.classList.toggle('on', n === i));
    activo = i;
  };

  // Actualiza solo la grilla y el contador, sin recargar la página
  const refrescarResultados = () => {
    const params = new URLSearchParams(new FormData(form));
    for (const [k, v] of [...params]) if (v === '') params.delete(k);
    const url = 'vehiculos.php' + (params.toString() ? '?' + params : '');
    abortarRes?.abort(); abortarRes = new AbortController();
    document.getElementById('resultados').classList.add('cargando');
    fetch(url, { signal: abortarRes.signal })
      .then(r => r.text())
      .then(html => {
        const doc = new DOMParser().parseFromString(html, 'text/html');
        const nuevo = doc.getElementById('resultados');
        if (!nuevo) return;
        document.getElementById('resultados').replaceWith(nuevo);
        const tot = doc.getElementById('total');
        if (tot) document.getElementById('total').textContent = tot.textContent;
        history.replaceState(null, '', url);
      })
      .catch(err => { if (err.name !== 'AbortError') form.submit(); });
  };

  const sugerir = () => {
    const texto = q.value.trim();
    if (!texto) { cerrar(); return; }
    abortarSug?.abort(); abortarSug = new AbortController();
    fetch('vehiculos.php?action=sugerir&q=' + encodeURIComponent(texto), { signal: abortarSug.signal })
      .then(r => r.json())
      .then(datos => {
        lista.replaceChildren();
        datos.forEach(d => {
          const li = document.createElement('li');
          li.setAttribute('role', 'option');
          const t = document.createElement('span'); t.className = 'sug-texto';
          // resalta la parte que coincide con lo escrito
          const coincide = d.texto.toLowerCase().startsWith(texto.toLowerCase()) ? texto.length : 0;
          const b = document.createElement('b'); b.textContent = d.texto.slice(0, coincide);
          t.append(b, d.texto.slice(coincide));
          const m = document.createElement('small'); m.textContent = d.tipo + ' · ' + d.n + (d.n === 1 ? ' carro' : ' carros');
          li.append(t, m);
          li.addEventListener('mousedown', ev => { ev.preventDefault(); q.value = d.texto; cerrar(); refrescarResultados(); });
          lista.appendChild(li);
        });
        lista.hidden = datos.length === 0;
        q.setAttribute('aria-expanded', String(datos.length > 0));
        activo = -1;
      })
      .catch(() => {});
  };

  q.addEventListener('input', () => {
    clearTimeout(temporizador);
    temporizador = setTimeout(() => { sugerir(); refrescarResultados(); }, 160);
  });
  q.addEventListener('keydown', ev => {
    const items = lista.querySelectorAll('li');
    if (lista.hidden || !items.length) return;
    if (ev.key === 'ArrowDown') { ev.preventDefault(); marcar((activo + 1) % items.length); }
    else if (ev.key === 'ArrowUp') { ev.preventDefault(); marcar((activo - 1 + items.length) % items.length); }
    else if (ev.key === 'Enter' && activo >= 0) { ev.preventDefault(); items[activo].dispatchEvent(new MouseEvent('mousedown')); }
    else if (ev.key === 'Escape') cerrar();
  });
  q.addEventListener('blur', () => setTimeout(cerrar, 120));
  q.addEventListener('focus', () => { if (q.value.trim()) sugerir(); });

  // El resto de filtros también actualiza la lista al instante
  form.querySelectorAll('select, input[type=number]').forEach(el => {
    el.addEventListener(el.tagName === 'SELECT' ? 'change' : 'input', () => { clearTimeout(temporizador); temporizador = setTimeout(refrescarResultados, 250); });
  });
  form.addEventListener('submit', ev => { ev.preventDefault(); cerrar(); refrescarResultados(); });
  form.querySelector('a.sec')?.addEventListener('click', ev => {
    ev.preventDefault(); form.reset(); form.querySelectorAll('input,select').forEach(el => { if (el.name) el.value = ''; });
    cerrar(); refrescarResultados();
  });
});

/* ============ Detalles dinámicos: contadores animados y avisos que se cierran solos ============ */
document.addEventListener('DOMContentLoaded', () => {
  const reducir = matchMedia('(prefers-reduced-motion: reduce)').matches;
  document.querySelectorAll('[data-count]').forEach(el => {
    const fin = parseInt(el.dataset.count, 10) || 0;
    if (reducir || fin < 2) { el.textContent = fin.toLocaleString('es-EC'); return; }
    const t0 = performance.now(), dur = 900;
    const paso = t => {
      const p = Math.min(1, (t - t0) / dur), ease = 1 - Math.pow(1 - p, 3);
      el.textContent = Math.round(fin * ease).toLocaleString('es-EC');
      if (p < 1) requestAnimationFrame(paso);
    };
    requestAnimationFrame(paso);
  });
  document.querySelectorAll('.flash.ok').forEach(f => setTimeout(() => f.classList.add('oculto'), 4500));
});
