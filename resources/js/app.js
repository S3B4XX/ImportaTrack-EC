/**
 * ImportaTrack EC — comportamiento de la administración.
 *
 * El JavaScript solo mejora la experiencia (cargar capítulos, mostrar pistas).
 * Toda la validación real la hace el servidor con FormRequests de Laravel.
 */

const escapeHtml = (text) =>
    String(text).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);

/**
 * La sesión venció (por ejemplo, después de `php artisan migrate:fresh`, que también borra
 * las sesiones guardadas en la base): fetch recibe 401. Al recargar, Laravel lleva al login
 * y, después de iniciar sesión, devuelve a esta misma página.
 */
function reloadToLogin() {
    window.location.reload();
}

/**
 * Dropdown en cascada.
 * <select data-cascade-target="id_del_select_hijo" data-cascade-url="/.../__ID__/...">
 * Al cambiar el padre, pide al servidor los hijos en JSON ({id, code, name}) y llena el select hijo.
 * Se puede encadenar (Sección → Capítulo → Partida): al llenarse, el hijo avisa "change" y,
 * si también es padre de otro select, ese tercer nivel se actualiza solo.
 * Los mensajes salen de data-*-text en el select hijo; si no los tiene, se habla de capítulos.
 */
function initCascades() {
    document.querySelectorAll('[data-cascade-target]').forEach((parent) => {
        const child = document.getElementById(parent.dataset.cascadeTarget);
        if (!child) return;

        const text = {
            empty: child.dataset.emptyText ?? 'Primero elige una sección',
            loading: child.dataset.loadingText ?? 'Cargando capítulos…',
            choose: child.dataset.chooseText ?? 'Selecciona un capítulo',
            error: child.dataset.errorText ?? 'No se pudieron cargar los capítulos',
        };

        parent.addEventListener('change', async () => {
            child.disabled = true;

            if (!parent.value) {
                child.innerHTML = `<option value="">${text.empty}</option>`;
                child.dispatchEvent(new Event('change', { bubbles: true }));
                return;
            }

            child.innerHTML = `<option value="">${text.loading}</option>`;

            try {
                const url = parent.dataset.cascadeUrl.replace('__ID__', encodeURIComponent(parent.value));
                const response = await fetch(url, { headers: { Accept: 'application/json' } });
                if (response.status === 401) return reloadToLogin();
                if (!response.ok) throw new Error(`HTTP ${response.status}`);
                const options = await response.json();

                child.innerHTML =
                    `<option value="">${text.choose}</option>` +
                    options
                        .map((o) => `<option value="${o.id}" data-code="${escapeHtml(o.code)}">${escapeHtml(o.code)} — ${escapeHtml(o.name)}</option>`)
                        .join('');
                child.disabled = false;
            } catch (error) {
                console.error('[cascada] No se pudo cargar la lista', error);
                child.innerHTML = `<option value="">${text.error}</option>`;
            }

            // bubbles: true para que el simulador (que escucha en el <form>) también se entere.
            child.dispatchEvent(new Event('change', { bubbles: true }));
        });
    });
}

/** Muestra con qué dígitos debe empezar el código según el capítulo elegido. */
function initCodeHints() {
    document.querySelectorAll('[data-code-hint]').forEach((select) => {
        const hint = document.getElementById(select.dataset.codeHint);
        if (!hint) return;
        const original = hint.textContent;

        const update = () => {
            const code = select.selectedOptions[0]?.dataset.code;
            hint.textContent = code
                ? `10 dígitos y debe empezar con ${code} (capítulo elegido). Ej. ${code}xx.xx.xx.xx`
                : original;
        };

        select.addEventListener('change', update);
        update();
    });
}

/** En el formulario de usuarios, marca RUC y empresa como obligatorios cuando el rol es Cliente. */
function initRoleSelect() {
    const select = document.querySelector('[data-role-select]');
    if (!select) return;

    const labels = ['ruc', 'company_name'].map((id) => document.querySelector(`label[for="${id}"]`));

    const update = () => {
        const isClient = select.selectedOptions[0]?.dataset.code === 'CLIENTE';
        labels.forEach((label) => {
            if (!label) return;
            let mark = label.querySelector('[data-dynamic-required]');
            if (isClient && !mark) {
                mark = document.createElement('span');
                mark.dataset.dynamicRequired = '';
                mark.className = 'text-peligro';
                mark.textContent = ' *';
                label.appendChild(mark);
            } else if (!isClient && mark) {
                mark.remove();
            }
        });
    };

    select.addEventListener('change', update);
    update();
}

/**
 * Muestra (o quita) los errores de validación que devolvió el servidor, junto a cada campo.
 * errors tiene la forma de Laravel: { campo: ['mensaje', ...] }.
 */
function showFieldErrors(form, errors) {
    form.querySelectorAll('[data-field-error]').forEach((p) => p.remove());

    [...form.elements].forEach((control) => {
        if (!control.name) return;
        const messages = errors[control.name];

        control.classList.toggle('border-peligro', Boolean(messages));
        control.classList.toggle('border-slate-300', !messages);

        if (messages) {
            const p = document.createElement('p');
            p.id = `${control.name}-error`;
            p.dataset.fieldError = '';
            p.className = 'mt-1 text-xs font-medium text-peligro';
            p.textContent = messages[0]; // textContent: el mensaje nunca se interpreta como HTML
            control.parentElement.append(p);
            control.setAttribute('aria-invalid', 'true');
            control.setAttribute('aria-describedby', p.id);
        } else {
            control.removeAttribute('aria-invalid');
            control.removeAttribute('aria-describedby');
        }
    });
}

/**
 * Simulador en vivo.
 * Mientras el usuario escribe, espera una pausa de 400 ms (para no llamar al servidor en cada tecla),
 * envía el formulario con fetch y pega el bloque de resultado que devuelve el servidor.
 * El cálculo y la validación son del servidor (SimulationRequest + modelo Import):
 * aquí no se repite ninguna fórmula. Sin JavaScript, el botón Calcular hace lo mismo con la página completa.
 */
function initSimulator() {
    const form = document.querySelector('[data-simulator]');
    if (!form) return;

    const result = document.getElementById(form.dataset.simulatorResult);
    const summary = form.querySelector('output');
    let timer;
    let pending; // AbortController del pedido en curso

    const isComplete = () => [...form.elements].filter((el) => el.required).every((el) => el.value.trim() !== '');

    const updateSummary = () => {
        summary.textContent = result.querySelector('[data-summary]')?.dataset.summary ?? '';
    };

    // force = true al presionar Calcular. Mientras escribe, solo se calcula cuando ya llenó
    // todos los campos obligatorios: así no se le reclama por campos que todavía no ha tocado.
    const calculate = async (force = false) => {
        if (!force && !isComplete()) {
            result.classList.add('opacity-50'); // el resultado anterior ya no corresponde a los datos
            return;
        }

        pending?.abort(); // si había un cálculo en camino, ya no sirve: se cancela
        pending = new AbortController();
        const url = `${form.action}?${new URLSearchParams(new FormData(form))}`;
        form.setAttribute('aria-busy', 'true');

        try {
            // X-Requested-With: es un pedido de JavaScript → el controlador responde solo el bloque de resultado.
            // Accept: application/json → si la validación falla, Laravel responde los errores en JSON (422)
            // en lugar de redirigir al formulario como haría sin JavaScript.
            const response = await fetch(url, {
                headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
                signal: pending.signal,
            });

            if (response.status === 401) return reloadToLogin();

            if (response.status === 422) {
                const data = await response.json();
                showFieldErrors(form, data.errors);
                result.classList.add('opacity-50');
                return;
            }
            if (!response.ok) throw new Error(`HTTP ${response.status}`);

            result.innerHTML = await response.text();
            result.classList.remove('opacity-50');
            showFieldErrors(form, {});
            updateSummary();

            // La barra de direcciones queda con los datos: se puede recargar o compartir la simulación.
            history.replaceState(null, '', url);
        } catch (error) {
            if (error.name === 'AbortError') return;
            console.error('[simulador] No se pudo calcular', error);
            summary.textContent = 'No se pudo calcular. Presiona Calcular para intentar de nuevo.';
        } finally {
            form.removeAttribute('aria-busy');
        }
    };

    const schedule = () => {
        clearTimeout(timer);
        timer = setTimeout(() => calculate(false), 400);
    };

    form.addEventListener('input', schedule);
    form.addEventListener('change', schedule);
    form.addEventListener('submit', (event) => {
        event.preventDefault(); // con JavaScript no hace falta recargar la página
        clearTimeout(timer);
        calculate(true);
    });

    updateSummary(); // si la página ya llegó con un resultado (recarga o enlace compartido)
}

document.addEventListener('DOMContentLoaded', () => {
    initCascades();
    initCodeHints();
    initRoleSelect();
    initSimulator();
});
