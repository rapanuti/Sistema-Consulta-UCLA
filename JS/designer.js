/*
 * Diseñador de diplomas. Lee la configuración de #designer-config (JSON), dibuja la página con las
 * mismas clases que includes/diploma.php y deja mover (arrastrar o flechas), redimensionar el ancho
 * y editar cada elemento. Al guardar, envía el layout en el campo oculto "layout".
 */
(function () {
    'use strict';

    const cfgEl = document.getElementById('designer-config');
    if (!cfgEl) return;
    const cfg = JSON.parse(cfgEl.textContent);
    const PX_PER_MM = 96 / 25.4;
    const SIZES = { letter: [215.9, 279.4], legal: [215.9, 355.6], a4: [210, 297] };

    const form = document.getElementById('designer-form');
    const viewport = document.getElementById('designer-viewport');
    const panel = document.getElementById('designer-props');
    const list = document.getElementById('designer-elements');
    const state = {
        layout: cfg.layout,
        size: cfg.size,
        orientation: cfg.orientation,
        background: cfg.background,
        selected: null,
        dirty: false,
        scale: 1,
        signerChoice: Object.assign({}, cfg.signerChoice || {}),
    };
    if (cfg.canWrite) viewport.classList.add('is-editable');

    // ---------- Utilidades ----------
    function esc(s) {
        return String(s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }
    function mm(v) { return (Math.round(v * 10) / 10) + 'mm'; }
    function pageDims() {
        const d = SIZES[state.size] || SIZES.letter;
        return state.orientation === 'portrait' ? [d[0], d[1]] : [d[1], d[0]];
    }
    function fill(text) {
        return text.replace(/\{([a-z_]+)\}/g, function (m, k) { return k in cfg.data ? cfg.data[k] : m; });
    }
    function find(id) { return state.layout.elements.find(function (e) { return e.id === id; }); }
    function markDirty() { state.dirty = true; }
    function newId() {
        let n = 1;
        while (find('e' + n)) n++;
        return 'e' + n;
    }
    function signerFor(slot) {
        if (!cfg.signers) return null;
        const id = state.signerChoice[slot];
        return cfg.signers.find(function (s) { return String(s.id) === String(id); }) || null;
    }

    // ---------- Dibujo (mismo HTML que render_diploma) ----------
    function elementHtml(el) {
        const box = 'left:' + mm(el.x) + ';top:' + mm(el.y) + ';width:' + mm(el.w) + ';';
        const sel = el.id === state.selected ? ' is-selected' : '';
        const handle = cfg.canWrite && el.id === state.selected ? '<div class="d-handle" data-handle></div>' : '';
        const attrs = ' data-id="' + esc(el.id) + '"';
        switch (el.type) {
            case 'text':
                return '<div class="d-el d-text d-font-' + el.font + sel + '"' + attrs + ' style="' + box
                    + 'font-size:' + el.size + 'pt;text-align:' + el.align + ';font-weight:' + el.weight
                    + ';font-style:' + el.style + ';color:' + el.color + '">'
                    + esc(fill(el.text)).replace(/\n/g, '<br>') + handle + '</div>';
            case 'signature': {
                const s = signerFor(el.slot);
                return '<div class="d-el d-sign' + sel + '"' + attrs + ' style="' + box + 'font-size:' + el.size + 'pt">'
                    + '<div class="d-sign-img">' + (s && s.image ? '<img src="' + esc(s.image) + '" alt="">' : '') + '</div>'
                    + '<div class="d-sign-line"></div>'
                    + '<div class="d-sign-name">' + esc(s ? s.name : 'Firma ' + el.slot) + '</div>'
                    + '<div class="d-sign-title">' + esc(s ? s.title : 'Cargo') + '</div>' + handle + '</div>';
            }
            case 'qr':
                return '<div class="d-el d-qr' + sel + '"' + attrs + ' style="' + box + 'height:' + mm(el.w) + '"><span>QR</span>' + handle + '</div>';
            case 'logo': {
                const src = cfg.logos[el.source];
                if (src) {
                    return '<div class="d-el d-logo' + sel + '"' + attrs + ' style="' + box + '"><img src="' + esc(src) + '" alt="" style="width:100%;display:block" draggable="false">' + handle + '</div>';
                }
                return '<div class="d-el d-logo d-missing' + sel + '"' + attrs + ' style="' + box + 'height:' + mm(el.w * 0.6) + '">Logo: '
                    + esc(cfg.logoLabels[el.source]) + handle + '</div>';
            }
        }
        return '';
    }

    function render() {
        const [w, h] = pageDims();
        let html = '<div class="diploma" style="width:' + mm(w) + ';height:' + mm(h) + '">';
        if (state.background) html += '<img class="diploma-bg" src="' + esc(state.background) + '" alt="" draggable="false">';
        state.layout.elements.forEach(function (el) { html += elementHtml(el); });
        viewport.innerHTML = html + '</div>';
        fit();
        renderList();
    }

    function fit() {
        const page = viewport.querySelector('.diploma');
        const [w, h] = pageDims();
        state.scale = Math.min(1.5, viewport.parentElement.clientWidth / (w * PX_PER_MM));
        page.style.transform = 'scale(' + state.scale + ')';
        viewport.style.height = (h * PX_PER_MM * state.scale) + 'px';
    }
    window.addEventListener('resize', fit);

    function renderList() {
        list.innerHTML = state.layout.elements.map(function (el) {
            let label = cfg.types[el.type];
            if (el.type === 'text') label = el.text.split('\n')[0].slice(0, 40) || label;
            if (el.type === 'signature') label = 'Firma ' + el.slot;
            if (el.type === 'logo') label = 'Logo: ' + cfg.logoLabels[el.source];
            return '<button type="button" class="list-group-item list-group-item-action py-1 small' + (el.id === state.selected ? ' active' : '')
                + '" data-pick="' + esc(el.id) + '">' + esc(label) + '</button>';
        }).join('');
    }

    // ---------- Propiedades ----------
    function input(label, name, value, attrs, col) {
        return '<div class="' + (col || 'col-4') + '"><label class="form-label small mb-0">' + label + '</label>'
            + '<input class="form-control form-control-sm" data-prop="' + name + '" value="' + esc(value) + '" ' + (attrs || '') + '></div>';
    }
    function select(label, name, value, options, col) {
        return '<div class="' + (col || 'col-6') + '"><label class="form-label small mb-0">' + label + '</label><select class="form-select form-select-sm" data-prop="' + name + '">'
            + Object.keys(options).map(function (k) {
                return '<option value="' + esc(k) + '"' + (String(k) === String(value) ? ' selected' : '') + '>' + esc(options[k]) + '</option>';
            }).join('') + '</select></div>';
    }

    function renderProps() {
        const el = find(state.selected);
        if (!el) {
            panel.innerHTML = '<p class="text-muted small mb-0">Seleccione un elemento en la página o en la lista.</p>';
            return;
        }
        const ro = cfg.canWrite ? '' : ' disabled';
        let html = '<div class="row g-2">'
            + input('X (mm)', 'x', el.x, 'type="number" step="any"' + ro)
            + input('Y (mm)', 'y', el.y, 'type="number" step="any"' + ro)
            + input(el.type === 'qr' ? 'Lado (mm)' : 'Ancho (mm)', 'w', el.w, 'type="number" step="any" min="5"' + ro);
        if (el.type === 'text') {
            html += '<div class="col-12"><label class="form-label small mb-0">Texto</label>'
                + '<textarea class="form-control form-control-sm" rows="3" data-prop="text"' + ro + '>' + esc(el.text) + '</textarea>'
                + (cfg.canWrite ? '<div class="d-flex flex-wrap gap-1 mt-1">' + Object.keys(cfg.fields).map(function (k) {
                    return '<button type="button" class="btn btn-light border field-chip" data-insert="' + k + '" title="' + esc(cfg.fields[k]) + '">{' + k + '}</button>';
                }).join('') + '</div>' : '') + '</div>'
                + input('Tamaño (pt)', 'size', el.size, 'type="number" step="any" min="5" max="72"' + ro)
                + input('Color', 'color', el.color, 'type="color"' + ro)
                + select('Alineación', 'align', el.align, { left: 'Izquierda', center: 'Centro', right: 'Derecha' }, 'col-4')
                + select('Letra', 'font', el.font, cfg.fonts)
                + select('Grosor', 'weight', el.weight, { normal: 'Normal', bold: 'Negrita' }, 'col-3')
                + select('Estilo', 'style', el.style, { normal: 'Normal', italic: 'Cursiva' }, 'col-3');
        } else if (el.type === 'signature') {
            const slots = {};
            for (let i = 1; i <= cfg.maxSlots; i++) slots[i] = 'Casilla ' + i;
            html += select('Casilla', 'slot', el.slot, slots) + input('Tamaño (pt)', 'size', el.size, 'type="number" step="any" min="6" max="16"' + ro, 'col-6');
        } else if (el.type === 'logo') {
            html += select('Logo de', 'source', el.source, cfg.logoLabels, 'col-12');
        }
        html += '</div>';
        if (cfg.canWrite) {
            html += '<div class="d-flex gap-2 mt-3"><button type="button" class="btn btn-sm btn-outline-secondary" data-action="duplicate">Duplicar</button>'
                + '<button type="button" class="btn btn-sm btn-outline-danger ms-auto" data-action="remove">Quitar</button></div>';
        }
        panel.innerHTML = html;
        if (!cfg.canWrite) panel.querySelectorAll('select').forEach(function (s) { s.disabled = true; });
    }

    panel.addEventListener('input', function (ev) {
        const prop = ev.target.dataset.prop;
        const el = find(state.selected);
        if (!prop || !el || !cfg.canWrite) return;
        const numeric = ['x', 'y', 'w', 'size', 'slot'];
        el[prop] = numeric.indexOf(prop) >= 0 ? (parseFloat(ev.target.value) || 0) : ev.target.value;
        markDirty();
        render();
        if (prop === 'slot') renderSigners();
    });
    panel.addEventListener('click', function (ev) {
        const el = find(state.selected);
        const chip = ev.target.closest('[data-insert]');
        if (chip && el) {
            const ta = panel.querySelector('textarea[data-prop="text"]');
            const token = '{' + chip.dataset.insert + '}';
            const at = ta.selectionStart || ta.value.length;
            ta.value = ta.value.slice(0, at) + token + ta.value.slice(ta.selectionEnd || at);
            el.text = ta.value;
            ta.focus();
            ta.selectionStart = ta.selectionEnd = at + token.length;
            markDirty();
            render();
            return;
        }
        const action = ev.target.dataset.action;
        if (action === 'remove' && el) {
            state.layout.elements = state.layout.elements.filter(function (e) { return e !== el; });
            state.selected = null;
        } else if (action === 'duplicate' && el) {
            const copy = JSON.parse(JSON.stringify(el));
            copy.id = newId();
            copy.y = Math.min(el.y + 8, pageDims()[1] - 5);
            if (copy.type === 'signature') copy.slot = nextSlot();
            if (copy.type === 'qr') return;
            state.layout.elements.push(copy);
            state.selected = copy.id;
        } else {
            return;
        }
        markDirty();
        render();
        renderProps();
        renderSigners();
    });

    list.addEventListener('click', function (ev) {
        const b = ev.target.closest('[data-pick]');
        if (!b) return;
        state.selected = b.dataset.pick;
        render();
        renderProps();
    });

    // ---------- Agregar ----------
    function nextSlot() {
        const used = state.layout.elements.filter(function (e) { return e.type === 'signature'; }).map(function (e) { return e.slot; });
        for (let i = 1; i <= cfg.maxSlots; i++) if (used.indexOf(i) < 0) return i;
        return 0;
    }
    document.querySelectorAll('[data-add]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const [w, h] = pageDims();
            const type = btn.dataset.add;
            const el = { id: newId(), type: type, x: w / 2 - 30, y: h / 2 - 10, w: 60 };
            if (type === 'text') Object.assign(el, { text: 'Texto nuevo', size: 12, align: 'center', weight: 'normal', style: 'normal', font: 'serif', color: '#1d1d1f' });
            if (type === 'signature') {
                el.slot = nextSlot();
                el.size = 9;
                if (!el.slot) { alert('Ya están las ' + cfg.maxSlots + ' casillas de firma.'); return; }
            }
            if (type === 'qr') {
                if (state.layout.elements.some(function (e) { return e.type === 'qr'; })) { alert('El diploma ya tiene su código QR.'); return; }
                el.w = 25;
            }
            if (type === 'logo') { el.source = 'institution'; el.w = 25; }
            state.layout.elements.push(el);
            state.selected = el.id;
            markDirty();
            render();
            renderProps();
            renderSigners();
        });
    });

    // ---------- Arrastrar y redimensionar ----------
    let drag = null;
    viewport.addEventListener('pointerdown', function (ev) {
        const node = ev.target.closest('.d-el');
        if (!node) return;
        const id = node.dataset.id;
        if (state.selected !== id) {
            state.selected = id;
            render();
            renderProps();
        }
        if (!cfg.canWrite) return;
        const el = find(id);
        drag = { el: el, resize: !!ev.target.closest('[data-handle]'), startX: ev.clientX, startY: ev.clientY, x: el.x, y: el.y, w: el.w };
        viewport.setPointerCapture(ev.pointerId);
        ev.preventDefault();
    });
    viewport.addEventListener('pointermove', function (ev) {
        if (!drag) return;
        const k = 1 / (PX_PER_MM * state.scale);
        const dx = (ev.clientX - drag.startX) * k;
        const dy = (ev.clientY - drag.startY) * k;
        const [w, h] = pageDims();
        const snap = function (v) { return Math.round(v * 2) / 2; };
        if (drag.resize) {
            drag.el.w = Math.max(5, Math.min(w - drag.el.x, snap(drag.w + dx)));
        } else {
            drag.el.x = Math.max(0, Math.min(w - 5, snap(drag.x + dx)));
            drag.el.y = Math.max(0, Math.min(h - 3, snap(drag.y + dy)));
        }
        const node = viewport.querySelector('[data-id="' + CSS.escape(drag.el.id) + '"]');
        node.style.left = mm(drag.el.x);
        node.style.top = mm(drag.el.y);
        node.style.width = mm(drag.el.w);
        if (drag.el.type === 'qr') node.style.height = mm(drag.el.w);
        drag.moved = true;
    });
    viewport.addEventListener('pointerup', function () {
        if (drag && drag.moved) {
            markDirty();
            renderProps();
        }
        drag = null;
    });
    document.addEventListener('keydown', function (ev) {
        const el = find(state.selected);
        if (!el || !cfg.canWrite || ev.target.closest('input, textarea, select')) return;
        const step = ev.shiftKey ? 5 : 0.5;
        const moves = { ArrowLeft: [-step, 0], ArrowRight: [step, 0], ArrowUp: [0, -step], ArrowDown: [0, step] };
        if (!moves[ev.key]) return;
        ev.preventDefault();
        el.x = Math.max(0, el.x + moves[ev.key][0]);
        el.y = Math.max(0, el.y + moves[ev.key][1]);
        markDirty();
        render();
        renderProps();
    });

    // ---------- Página y fondo ----------
    form.querySelectorAll('[name="page_size"], [name="orientation"]').forEach(function (sel) {
        sel.addEventListener('change', function () {
            state.size = form.page_size.value;
            state.orientation = form.orientation.value;
            markDirty();
            render();
        });
    });
    const bgInput = form.querySelector('[name="background"]');
    const bgRemove = form.querySelector('[name="remove_background"]');
    if (bgInput) {
        bgInput.addEventListener('change', function () {
            if (bgInput.files[0]) {
                state.background = URL.createObjectURL(bgInput.files[0]);
                if (bgRemove) bgRemove.checked = false;
                markDirty();
                render();
            }
        });
    }
    if (bgRemove) {
        bgRemove.addEventListener('change', function () {
            state.background = bgRemove.checked ? null : cfg.background;
            markDirty();
            render();
        });
    }

    // ---------- Firmantes por casilla (diseño de una cohorte) ----------
    const signersBox = document.getElementById('designer-signers');
    function renderSigners() {
        if (!signersBox || !cfg.signers) return;
        const slots = state.layout.elements.filter(function (e) { return e.type === 'signature'; })
            .map(function (e) { return e.slot; }).sort(function (a, b) { return a - b; });
        if (!slots.length) {
            signersBox.innerHTML = '<p class="text-muted small mb-0">El diseño no tiene casillas de firma.</p>';
            return;
        }
        signersBox.innerHTML = slots.map(function (slot) {
            return '<div class="mb-2"><label class="form-label small mb-0">Casilla ' + slot + '</label>'
                + '<select class="form-select form-select-sm" name="signers[' + slot + ']" data-slot="' + slot + '"' + (cfg.canWrite ? '' : ' disabled') + '>'
                + '<option value="">— Sin asignar —</option>'
                + cfg.signers.map(function (s) {
                    return '<option value="' + s.id + '"' + (String(state.signerChoice[slot]) === String(s.id) ? ' selected' : '')
                        + (s.current ? '' : ' disabled') + '>' + esc(s.label) + '</option>';
                }).join('') + '</select></div>';
        }).join('');
    }
    if (signersBox) {
        signersBox.addEventListener('change', function (ev) {
            const slot = ev.target.dataset.slot;
            if (!slot) return;
            state.signerChoice[slot] = ev.target.value;
            markDirty();
            render();
        });
    }

    // ---------- Guardar ----------
    function missing() {
        const text = state.layout.elements.filter(function (e) { return e.type === 'text'; }).map(function (e) { return e.text; }).join(' ');
        const out = cfg.required.filter(function (f) { return text.indexOf('{' + f + '}') < 0; }).map(function (f) { return '{' + f + '}'; });
        if (!state.layout.elements.some(function (e) { return e.type === 'qr'; })) out.push('el código QR');
        return out;
    }
    form.addEventListener('submit', function (ev) {
        const lack = missing();
        if (lack.length) {
            ev.preventDefault();
            alert('El diploma debe mostrar: ' + lack.join(', ') + '.');
            return;
        }
        form.layout.value = JSON.stringify(state.layout);
        state.dirty = false;
    });
    window.addEventListener('beforeunload', function (ev) {
        if (state.dirty && cfg.canWrite) {
            ev.preventDefault();
            ev.returnValue = '';
        }
    });
    if (cfg.dirty) state.dirty = true;

    render();
    renderProps();
    renderSigners();
})();
