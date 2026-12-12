document.querySelectorAll('form[data-confirm]').forEach(form => {
  form.addEventListener('submit', event => {
    if (!window.confirm(form.dataset.confirm)) event.preventDefault();
  });
});
document.querySelectorAll('[data-print]').forEach(button => button.addEventListener('click', () => window.print()));
const rows = document.querySelector('#shift-rows');
function renumberShifts() {
  rows.querySelectorAll('.shift-row').forEach((row, index) => {
    row.querySelectorAll('[name]').forEach(input => { input.name = input.name.replace(/slots\[\d+\]/, `slots[${index}]`); });
  });
}
document.querySelector('#add-shift')?.addEventListener('click', () => {
  if (rows.children.length >= 100) return;
  const row = rows.firstElementChild.cloneNode(true);
  row.querySelectorAll('input,select').forEach(input => { input.value = ''; });
  rows.append(row);
  renumberShifts();
});
rows?.addEventListener('click', event => {
  if (event.target.matches('.remove-shift') && rows.children.length > 1) {
    event.target.closest('.shift-row').remove();
    renumberShifts();
  }
});

document.querySelectorAll('[data-rubric-toggle]').forEach(toggle => {
  toggle.addEventListener('change', () => {
    toggle.closest('.full').querySelectorAll('.rubric-fields input').forEach(input => {
      input.disabled = !toggle.checked;
      input.required = toggle.checked;
    });
  });
});
const navToggle = document.querySelector('.nav-toggle');
const isMobileNav = () => window.matchMedia('(max-width: 1100px)').matches;
navToggle?.addEventListener('click', () => {
  if (isMobileNav()) {
    const open = document.body.classList.toggle('sidebar-open');
    navToggle.setAttribute('aria-expanded', String(open));
  } else {
    const collapsed = document.body.classList.toggle('sidebar-collapse');
    navToggle.setAttribute('aria-expanded', String(!collapsed));
  }
});
document.querySelector('[data-sidebar-close]')?.addEventListener('click', () => {
  document.body.classList.remove('sidebar-open');
  navToggle?.setAttribute('aria-expanded', 'false');
});
document.addEventListener('keydown', event => {
  if (event.key === 'Escape' && document.body.classList.contains('sidebar-open')) {
    document.body.classList.remove('sidebar-open');
    navToggle?.setAttribute('aria-expanded', 'false');
    navToggle?.focus();
  }
});
document.querySelectorAll('[data-run-status]').forEach(async element => {
  const poll = async () => {
    try {
      const response = await fetch(element.dataset.runStatus, {headers:{Accept:'application/json'}});
      if (!response.ok) throw new Error();
      const run = await response.json();
      element.textContent = `Cálculo: ${run.execution_status} · Plan: ${run.plan_status}`;
      if (['en_cola','ejecutando'].includes(run.execution_status)) setTimeout(poll, 2500);
      else if (element.dataset.initial !== run.execution_status) location.reload();
    } catch { element.textContent = 'No se pudo consultar el progreso. Recarga la página para reintentar.'; }
  };
  if (['en_cola','ejecutando'].includes(element.dataset.initial)) poll();
});

const themeButtons = document.querySelectorAll('[data-theme-toggle]');
function renderThemeButtons() {
  const dark = document.documentElement.dataset.theme === 'dark';
  document.body.classList.toggle('dark-mode', dark);
  themeButtons.forEach(button => {
    button.textContent = dark ? 'Modo claro' : 'Modo oscuro';
    button.setAttribute('aria-pressed', String(dark));
    button.setAttribute('aria-label', dark ? 'Activar modo claro' : 'Activar modo oscuro');
  });
}
themeButtons.forEach(button => button.addEventListener('click', () => {
  const theme = document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark';
  document.documentElement.dataset.theme = theme;
  try { localStorage.setItem('siclin-theme', theme); } catch {}
  renderThemeButtons();
}));
renderThemeButtons();
document.querySelectorAll('[data-password-target]').forEach(button => {
  const input = document.getElementById(button.dataset.passwordTarget);
  const label = document.querySelector(`label[for="${input.id}"]`).textContent.toLowerCase();
  button.addEventListener('click', () => {
    const visible = input.type === 'password';
    input.type = visible ? 'text' : 'password';
    button.textContent = visible ? 'Ocultar' : 'Mostrar';
    button.setAttribute('aria-pressed', String(visible));
    button.setAttribute('aria-label', `${visible ? 'Ocultar' : 'Mostrar'} ${label}`);
  });
});
const topbar = document.querySelector('.topbar');
if (topbar && 'ResizeObserver' in window) {
  new ResizeObserver(() => document.documentElement.style.setProperty('--topbar-height', `${topbar.offsetHeight}px`)).observe(topbar);
}

// Investigación Operativa: actualización dinámica desde /api/dashboard-io
(function initOperationsResearch() {
  const sections = document.querySelectorAll('[data-io-module]');
  if (!sections.length) return;

  const escHtml = (value) => String(value ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const fmt = (n, d = 2) => (n === null || n === undefined) ? '—' : Number(n).toFixed(d);

  function renderQueueing(data) {
    const colas = data.colas;
    if (!colas) return;
    const e3 = colas.escenarios?.E3;
    const setText = (key, val) => document.querySelectorAll(`[data-io="${key}"]`).forEach(el => { el.textContent = val; });
    setText('colas-s', colas.s_tutores);
    setText('colas-hospital', colas.hospital);
    setText('colas-internos', colas.internos_habilitados);
    const setInput = (key, val) => document.querySelectorAll(`[data-io-input="${key}"]`).forEach(el => { if (val !== null && val !== undefined) el.value = val; });
    setInput('hospital_id', colas.hospital_id);
    setInput('tutors_count', colas.s_tutores);
    setInput('mu_without_interns', colas.mu_sin_internos);
    setInput('mu_with_interns', colas.mu_con_internos);
    if (colas.escenarios?.E1) setInput('lambda_e1', colas.escenarios.E1.lambda);
    if (colas.escenarios?.E2) setInput('lambda_e2', colas.escenarios.E2.lambda);
    if (colas.escenarios?.E3) setInput('lambda_e3', colas.escenarios.E3.lambda);
    if (e3) {
      setText('colas-e3-wq-sin', e3.sin_internos.wq_minutes !== null ? `${fmt(e3.sin_internos.wq_minutes)} min` : 'Saturado (ρ≥100%)');
      setText('colas-e3-rho-sin', `${fmt(e3.sin_internos.rho_pct, 1)}%`);
      setText('colas-e3-wq-con', e3.con_internos.wq_minutes !== null ? `${fmt(e3.con_internos.wq_minutes)} min` : 'Saturado (ρ≥100%)');
      setText('colas-e3-rho-con', `${fmt(e3.con_internos.rho_pct, 1)}%`);
      setText('colas-e3-red', e3.reduccion_wq_pct !== null ? `−${fmt(e3.reduccion_wq_pct, 1)}%` : 'Estabiliza cola');
      setText('colas-e3-red-min', e3.reduccion_wq_min !== null ? `−${fmt(e3.reduccion_wq_min)} min de espera` : 'Evita colapso del servicio');
    }
    const tbody = document.querySelector('[data-io="colas-tbody"]');
    if (tbody && colas.escenarios) {
      const rhoCell = (m) => `<div class="rho-cell"><span>${fmt(m.rho_pct, 1)}%</span>${m.sobrecarga ? '<span class="badge io-alert">Sobrecarga</span>' : ''}<div class="progress rho-bar"><span class="${m.sobrecarga ? 'overload' : ''}" style="width:${Math.min(100, m.rho_pct)}%"></span></div></div>`;
      tbody.innerHTML = Object.values(colas.escenarios).map(esc => `<tr>
        <td><strong>${escHtml(esc.nombre)}</strong></td>
        <td>${fmt(esc.lambda)}</td>
        <td>${esc.sin_internos.wq_minutes !== null ? `${fmt(esc.sin_internos.wq_minutes)} min` : '∞ (Inestable)'}</td>
        <td>${esc.sin_internos.l !== null ? `${fmt(esc.sin_internos.l)} pac` : '∞'}</td>
        <td>${rhoCell(esc.sin_internos)}</td>
        <td><strong>${esc.con_internos.wq_minutes !== null ? `${fmt(esc.con_internos.wq_minutes)} min` : '∞ (Inestable)'}</strong></td>
        <td>${esc.con_internos.l !== null ? `${fmt(esc.con_internos.l)} pac` : '∞'}</td>
        <td>${rhoCell(esc.con_internos)}</td>
      </tr>`).join('');
    }
  }

  function renderMarkov(data) {
    const m = data.markov;
    if (!m) return;
    const setText = (key, val) => document.querySelectorAll(`[data-io="${key}"]`).forEach(el => { el.textContent = val; });
    setText('markov-estado-actual', `${m.estado_actual} (${m.estado_actual_etiqueta})`);
    setText('markov-semaforo-titulo', m.semaforo.titulo);
    setText('markov-semaforo-accion', m.semaforo.accion);
    setText('markov-prob-e3', `${fmt(m.semaforo.prob_e3_pct, 1)}%`);
    setText('markov-pi-e1', `${fmt(m.estacionaria.E1_pct, 1)}%`);
    setText('markov-pi-e2', `${fmt(m.estacionaria.E2_pct, 1)}%`);
    setText('markov-pi-e3', `${fmt(m.estacionaria.E3_pct, 1)}%`);
    setText('markov-m13', `${fmt(m.tiempo_primer_paso.m13)} meses`);

    document.querySelectorAll('[data-io="markov-semaforo"]').forEach(el => {
      el.classList.remove('semaforo-verde', 'semaforo-amarillo', 'semaforo-rojo');
      el.classList.add(m.semaforo.css_class);
    });

    const tbody = document.querySelector('[data-io="markov-forecast-tbody"]');
    if (tbody) {
      tbody.innerHTML = m.prediccion_6_meses.map(step => `<tr>
        <td><strong>Mes +${step.mes}</strong></td>
        <td>${fmt(step.p_e1_pct, 1)}%</td>
        <td>${fmt(step.p_e2_pct, 1)}%</td>
        <td><strong>${fmt(step.p_e3_pct, 1)}%</strong></td>
        <td>${fmt(step.riesgo_e2_e3_pct, 1)}%</td>
      </tr>`).join('');
    }
    const chart = document.querySelector('[data-io="markov-chart"]');
    if (chart) {
      chart.innerHTML = m.prediccion_6_meses.map(step => `<div class="markov-bar-row">
        <span class="markov-bar-label">Mes +${step.mes}</span>
        <div class="markov-bar-track" title="E1: ${step.p_e1_pct}% · E2: ${step.p_e2_pct}% · E3: ${step.p_e3_pct}%">
          <span class="seg-e1" style="width:${step.p_e1_pct}%"></span>
          <span class="seg-e2" style="width:${step.p_e2_pct}%"></span>
          <span class="seg-e3" style="width:${step.p_e3_pct}%"></span>
        </div>
        <span class="markov-bar-val">${fmt(step.p_e3_pct, 1)}% E3</span>
      </div>`).join('');
    }
  }

  async function refreshDashboard(hospitalId = null) {
    const baseUrl = sections[0].dataset.ioApi;
    if (!baseUrl) return;
    const url = hospitalId ? `${baseUrl}?hospital_id=${encodeURIComponent(hospitalId)}` : baseUrl;
    try {
      const response = await fetch(url, { headers: { Accept: 'application/json' } });
      if (!response.ok) return;
      const data = await response.json();
      renderQueueing(data);
      renderMarkov(data);
      if (data.decisiones?.recomendacion) {
        document.querySelectorAll('[data-io="decisiones-ve"]').forEach(el => {
          el.textContent = fmt(data.decisiones.recomendacion.valor_esperado);
        });
      }
    } catch {}
  }

  document.querySelectorAll('[data-io-hospital-select]').forEach(select => {
    select.addEventListener('change', () => refreshDashboard(select.value));
  });
  document.querySelectorAll('[data-io-refresh]').forEach(button => {
    button.addEventListener('click', () => {
      const select = document.querySelector('[data-io-hospital-select]');
      refreshDashboard(select ? select.value : null);
    });
  });

  // Cargar datos en vivo desde /api/dashboard-io al abrir la vista (visible en Fetch/XHR)
  const initialSelect = document.querySelector('[data-io-hospital-select]');
  refreshDashboard(initialSelect ? initialSelect.value : null);

  // Enviar formularios de Investigación Operativa mediante fetch JSON
  sections.forEach(section => {
    section.querySelectorAll('form').forEach(form => {
      form.addEventListener('submit', async event => {
        if (event.defaultPrevented) return;
        event.preventDefault();
        const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
        const body = new FormData(form);
        const submitter = event.submitter;
        if (submitter && submitter.name) {
          body.append(submitter.name, submitter.value);
        }
        try {
          const response = await fetch(form.action, {
            method: (form.method || 'POST').toUpperCase(),
            headers: {
              Accept: 'application/json',
              'X-Requested-With': 'XMLHttpRequest',
              ...(csrf ? { 'X-CSRF-TOKEN': csrf } : {}),
            },
            body,
          });
          const data = await response.json().catch(() => ({}));
          if (!response.ok) {
            const messages = data.errors
              ? Object.values(data.errors).flat()
              : [data.message || 'No se pudo procesar la solicitud.'];
            showAjaxNotice('error', messages);
            return;
          }
          if (data.dashboard) {
            renderQueueing(data.dashboard);
            renderMarkov(data.dashboard);
          }
          showAjaxNotice('success', [data.message || 'Cambios guardados y recalculados.']);
          // Si se agregó o eliminó un cierre mensual, recargar la tabla histórica
          if (form.action.includes('estado-mensual')) {
            setTimeout(() => window.location.reload(), 600);
          }
        } catch {
          form.submit();
        }
      });
    });
  });
})();

function showAjaxNotice(type, messages) {
  const main = document.querySelector('#contenido');
  if (!main) return;
  main.querySelectorAll('.ajax-notice').forEach(el => el.remove());
  const box = document.createElement('div');
  box.className = `notice ${type === 'error' ? 'error' : 'success'} ajax-notice`;
  box.setAttribute('role', type === 'error' ? 'alert' : 'status');
  if (type === 'error') {
    const ul = document.createElement('ul');
    messages.forEach(msg => {
      const li = document.createElement('li');
      li.textContent = msg;
      ul.appendChild(li);
    });
    const strong = document.createElement('strong');
    strong.textContent = 'Revisa los datos';
    box.append(strong, ul);
  } else {
    box.textContent = messages[0] || 'Operación completada.';
  }
  main.prepend(box);
  box.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
}

// Sincronización inicial vía Fetch/XHR con los servicios JSON reales del backend
(function initLiveApiServices() {
  const main = document.querySelector('#contenido[data-page-api]');
  const apiUrl = main?.dataset.pageApi;
  if (apiUrl) {
    fetch(apiUrl, {
      headers: {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
      },
    })
      .then(res => (res.ok ? res.json() : null))
      .then(payload => {
        if (!payload || !payload.ok) return;
        if (typeof payload.total === 'number') {
          const countEl = document.querySelector('.record-count');
          if (countEl) {
            countEl.textContent = `${payload.total} ${payload.total === 1 ? 'registro' : 'registros'}`;
          }
        }
        if (payload.stats && typeof payload.stats === 'object') {
          const statCards = document.querySelectorAll('.stats .stat');
          const entries = Object.entries(payload.stats);
          statCards.forEach((card, idx) => {
            if (!entries[idx]) return;
            const strong = card.querySelector('strong');
            if (strong) strong.textContent = String(entries[idx][1]);
          });
        }
      })
      .catch(() => {});
  }

  // Estado en vivo del microservicio Quarkus (visible en Fetch/XHR y en /rotes)
  document.querySelectorAll('[data-quarkus-status]').forEach(async badge => {
    try {
      const res = await fetch(badge.dataset.quarkusStatus, {
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
      });
      const data = await res.json().catch(() => ({}));
      if (res.ok && data.status === 'UP') {
        badge.classList.remove('neutral');
        badge.textContent = `Motor Quarkus: Activo · ${data.engine || 'quarkus'} (Java ${data.java_version || '21'})`;
      } else {
        badge.textContent = `Motor local PHP (Quarkus: ${data.status || 'sin conexión'})`;
      }
    } catch {
      badge.textContent = 'Motor local PHP (Quarkus no disponible)';
    }
  });

  // Formularios CRUD con envío real vía Fetch/XHR
  document.querySelectorAll('form[data-api-form]').forEach(form => {
    form.addEventListener('submit', async event => {
      if (event.defaultPrevented) return;
      event.preventDefault();
      const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
      const body = new FormData(form);
      try {
        const response = await fetch(form.action, {
          method: (form.method || 'POST').toUpperCase(),
          headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            ...(csrf ? { 'X-CSRF-TOKEN': csrf } : {}),
          },
          body,
        });
        const data = await response.json().catch(() => ({}));
        if (!response.ok) {
          const messages = data.errors
            ? Object.values(data.errors).flat()
            : [data.message || 'No se pudo guardar el registro.'];
          showAjaxNotice('error', messages);
          return;
        }
        showAjaxNotice('success', [data.message || 'Registro guardado correctamente.']);
        if (data.redirect) {
          setTimeout(() => { window.location.href = data.redirect; }, 450);
        }
      } catch {
        form.submit();
      }
    });
  });
})();

(function initStrictInputGuards() {
  document.addEventListener('keydown', event => {
    const target = event.target;
    if (!(target instanceof HTMLInputElement)) return;
    if (target.type === 'number') {
      if (['-', '+', 'e', 'E'].includes(event.key)) {
        event.preventDefault();
      }
      const step = target.getAttribute('step') || '1';
      if (step === '1' && (event.key === '.' || event.key === ',')) {
        event.preventDefault();
      }
    }
    if (target.hasAttribute('data-only-letters')) {
      if (event.ctrlKey || event.metaKey || event.altKey || event.key.length > 1) return;
      if (!/^[A-Za-zÁÉÍÓÚáéíóúÑñÜü ]$/.test(event.key)) {
        event.preventDefault();
      }
    }
  });

  document.addEventListener('input', event => {
    const target = event.target;
    if (!(target instanceof HTMLInputElement)) return;
    if (target.type === 'number') {
      const val = target.value;
      if (val !== '' && Number(val) < 0) {
        target.value = val.replace(/-/g, '');
      }
    }
    if (target.hasAttribute('data-only-letters')) {
      const cleaned = target.value.replace(/[^A-Za-zÁÉÍÓÚáéíóúÑñÜü ]+/g, '');
      if (target.value !== cleaned) {
        target.value = cleaned;
      }
    }
  });
})();
