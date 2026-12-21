/**
 * Reproductor de recorridos animados (Ayuda).
 *
 * Un recorrido es una réplica liviana de una pantalla del sistema (HTML) y una lista de pasos.
 * Cada paso mueve el cursor a un elemento, lo resalta, muestra un subtítulo y, si hace clic,
 * aplica cambios a la réplica. No hay video: pesa unos pocos KB y funciona sin internet.
 *
 * Paso: { at: selector, caption: texto, click: bool, hold: ms, do: [operación…] }
 * Operaciones: {screen: nombre} · {show: sel} · {hide: sel} · {text: [sel, texto]}
 *              {add: [sel, clase]} · {remove: [sel, clase]}
 */
(function () {
    'use strict';

    const root = document.querySelector('[data-tour]');
    if (!root) return;

    const tour = JSON.parse(root.querySelector('script[type="application/json"]').textContent);
    const steps = tour.steps;
    const viewport = root.querySelector('.tour-viewport');
    const frame = root.querySelector('.tour-frame');
    const stage = root.querySelector('.tour-stage');
    const screens = stage.querySelector('.tour-screens');
    const original = screens.innerHTML;
    const cursor = stage.querySelector('.tour-cursor');
    const ring = stage.querySelector('.tour-ring');
    const caption = root.querySelector('.tour-caption');
    const counter = root.querySelector('.tour-counter');
    const bar = root.querySelector('.tour-progress > span');
    const btnPlay = root.querySelector('[data-tour-play]');
    const btnPrev = root.querySelector('[data-tour-prev]');
    const btnNext = root.querySelector('[data-tour-next]');
    const btnRestart = root.querySelector('[data-tour-restart]');
    const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const WIDTH = 1000;
    const HEIGHT = 640;
    const MOVE_MS = reduced ? 0 : 750;

    let index = -1;
    let playing = false;
    let timers = [];
    let scale = 1;

    // ---------- Tamaño: la réplica se dibuja a 1000×640 y se escala al ancho disponible y al alto de la
    // ventana, para que la réplica, el subtítulo y los controles se vean juntos sin desplazar la página ----------
    const GAP = 12;
    function fixedTop() {
        const header = document.querySelector('header');
        const position = header ? getComputedStyle(header).position : '';
        return position === 'fixed' || position === 'sticky' ? header.offsetHeight : 0;
    }
    // Reserva el alto del subtítulo más largo: así el cuadro no cambia de tamaño entre un paso y otro.
    function reserveCaption() {
        const probe = caption.cloneNode(false);
        probe.removeAttribute('aria-live');
        probe.style.minHeight = '0';
        caption.hidden = true;
        caption.after(probe);
        let tallest = 0;
        steps.forEach(function (step) {
            probe.textContent = step.caption;
            tallest = Math.max(tallest, probe.offsetHeight);
        });
        probe.remove();
        caption.hidden = false;
        caption.style.minHeight = tallest + 'px';
    }
    function fit() {
        const border = frame.offsetWidth - frame.clientWidth;
        const top = fixedTop();
        const byWidth = (root.clientWidth - border) / WIDTH;
        frame.style.maxWidth = '';
        // Dos vueltas: el ancho del cuadro cambia las líneas del subtítulo, y estas, el alto disponible.
        for (let i = 0; i < 2; i++) {
            reserveCaption();
            const chrome = frame.offsetHeight - viewport.offsetHeight;
            const byHeight = (window.innerHeight - top - chrome - GAP * 2) / HEIGHT;
            scale = Math.min(1, byWidth, Math.max(0.45, byHeight));
            frame.style.maxWidth = Math.floor(WIDTH * scale) + border + 'px';
        }
        reserveCaption();
        frame.style.scrollMargin = (top + GAP) + 'px 0 ' + GAP + 'px';
        stage.style.transform = 'scale(' + scale + ')';
        viewport.style.height = Math.round(HEIGHT * scale) + 'px';
        if (index >= 0) place(steps[index], false);
    }
    // Se observa el contenedor, no el cuadro: el cuadro cambia de ancho aquí mismo.
    new ResizeObserver(fit).observe(root);
    window.addEventListener('resize', fit);
    // Baja la página solo lo necesario para que se vea el cuadro completo.
    function reveal() {
        frame.scrollIntoView({ behavior: reduced ? 'auto' : 'smooth', block: 'nearest' });
    }

    // ---------- Operaciones sobre la réplica ----------
    function each(selector, fn) {
        screens.querySelectorAll(selector).forEach(fn);
    }
    function apply(ops) {
        (ops || []).forEach(function (op) {
            if (op.screen) {
                each('[data-screen]', function (el) { el.hidden = el.dataset.screen !== op.screen; });
            }
            if (op.show) each(op.show, function (el) { el.hidden = false; });
            if (op.hide) each(op.hide, function (el) { el.hidden = true; });
            if (op.text) each(op.text[0], function (el) { el.textContent = op.text[1]; });
            if (op.add) each(op.add[0], function (el) { el.classList.add(op.add[1]); });
            if (op.remove) each(op.remove[0], function (el) { el.classList.remove(op.remove[1]); });
        });
    }
    function reset() {
        screens.innerHTML = original;
        ring.hidden = true;
    }

    // ---------- Cursor y resaltado ----------
    function rectOf(selector) {
        const el = selector ? screens.querySelector(selector) : null;
        if (!el || el.closest('[hidden]')) return null;
        const r = el.getBoundingClientRect();
        const s = stage.getBoundingClientRect();
        return { x: (r.left - s.left) / scale, y: (r.top - s.top) / scale, w: r.width / scale, h: r.height / scale };
    }
    function place(step, animate) {
        const r = rectOf(step.at);
        cursor.style.transitionDuration = animate ? MOVE_MS + 'ms' : '0ms';
        ring.style.transitionDuration = animate ? MOVE_MS + 'ms' : '0ms';
        if (!r) {
            ring.hidden = true;
            return;
        }
        cursor.style.transform = 'translate(' + Math.round(r.x + r.w / 2) + 'px,' + Math.round(r.y + r.h / 2) + 'px)';
        ring.hidden = false;
        ring.style.transform = 'translate(' + Math.round(r.x - 6) + 'px,' + Math.round(r.y - 6) + 'px)';
        ring.style.width = Math.round(r.w + 12) + 'px';
        ring.style.height = Math.round(r.h + 12) + 'px';
    }

    // ---------- Pasos ----------
    function later(fn, ms) {
        timers.push(setTimeout(fn, ms));
    }
    function clearTimers() {
        timers.forEach(clearTimeout);
        timers = [];
    }
    function holdTime(step) {
        return step.hold || Math.max(3200, Math.min(9000, 1600 + step.caption.length * 45));
    }
    // mode: 'animate' (reproducción: el cursor viaja y luego hace clic), 'step' (paso a paso: el cursor
    // aparece en su lugar y el clic llega un instante después) o 'still' (primer cuadro, sin clic).
    function show(i, mode) {
        const animate = mode === 'animate';
        clearTimers();
        index = i;
        const step = steps[i];
        caption.textContent = step.caption;
        counter.textContent = 'Paso ' + (i + 1) + ' de ' + steps.length;
        bar.style.width = ((i + 1) / steps.length * 100) + '%';
        btnPrev.disabled = i === 0;
        btnNext.disabled = i === steps.length - 1;
        root.classList.toggle('is-finished', false);
        place(step, animate);
        const act = function () {
            if (step.click && !reduced) {
                cursor.classList.add('is-clicking');
                later(function () { cursor.classList.remove('is-clicking'); }, 220);
            }
            apply(step.do);
            // Lo que el clic hizo aparecer puede mover el elemento: se vuelve a ubicar el resaltado.
            later(function () { place(step, false); }, 30);
            later(function () { place(step, true); }, 650);
        };
        if (animate) {
            later(act, MOVE_MS + 80);
        } else if (mode === 'step') {
            later(act, step.click ? 500 : 0);
        }
        if (playing) {
            later(function () {
                if (i + 1 < steps.length) {
                    show(i + 1, 'animate');
                } else {
                    finish();
                }
            }, (animate ? MOVE_MS + 80 : 0) + holdTime(step));
        }
    }
    // Ir a un paso: se rehace la réplica desde el principio con los cambios de los pasos anteriores.
    function goTo(i, mode) {
        reset();
        for (let k = 0; k < i; k++) apply(steps[k].do);
        show(i, mode || 'step');
    }
    function finish() {
        setPlaying(false);
        root.classList.add('is-finished');
        btnPlay.querySelector('span').textContent = 'Ver de nuevo';
    }
    function setPlaying(value) {
        playing = value;
        root.classList.toggle('is-playing', value);
        btnPlay.setAttribute('aria-pressed', value ? 'true' : 'false');
        btnPlay.querySelector('i').className = 'bx ' + (value ? 'bx-pause' : 'bx-play');
        btnPlay.querySelector('span').textContent = value ? 'Pausa' : (index < 0 ? 'Reproducir' : 'Continuar');
    }

    // ---------- Controles ----------
    btnPlay.addEventListener('click', function () {
        if (playing) {
            clearTimers();
            setPlaying(false);
            return;
        }
        reveal();
        const restart = index < 0 || root.classList.contains('is-finished');
        setPlaying(true);
        if (restart) {
            goTo(0);
        } else {
            show(index, 'step');
        }
    });
    btnPrev.addEventListener('click', function () { if (index > 0) goTo(index - 1); });
    btnNext.addEventListener('click', function () { if (index < steps.length - 1) goTo(index + 1); });
    btnRestart.addEventListener('click', function () { setPlaying(true); goTo(0); });
    root.addEventListener('keydown', function (e) {
        if (e.target.closest('button') && (e.key === ' ' || e.key === 'Enter')) return;
        if (e.key === ' ') { e.preventDefault(); btnPlay.click(); }
        if (e.key === 'ArrowRight') { e.preventDefault(); btnNext.click(); }
        if (e.key === 'ArrowLeft') { e.preventDefault(); btnPrev.click(); }
    });
    document.querySelectorAll('[data-tour-goto]').forEach(function (link) {
        link.addEventListener('click', function (e) {
            e.preventDefault();
            clearTimers();
            setPlaying(false);
            goTo(Number(link.dataset.tourGoto));
            reveal();
        });
    });

    // Primer cuadro: la pantalla inicial, sin moverse hasta que la persona pulse «Reproducir».
    fit();
    goTo(0, 'still');
    setPlaying(false);
    btnPlay.querySelector('span').textContent = 'Reproducir';
    reveal();
})();
