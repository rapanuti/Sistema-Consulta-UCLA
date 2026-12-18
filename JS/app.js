/*
 * Comportamiento común del panel.
 *
 * - Menú lateral en móvil.
 * - Avisos (toastr) a partir de los mensajes del servidor.
 * - [data-section-switch]: un <select> que muestra el bloque [data-section="valor"].
 * - [data-record]: botones que abren un modal y rellenan su formulario por "name".
 *   data-mode="view" deja los campos de solo lectura; "edit" permite modificar;
 *   "create" vacía el formulario con el registro dado y oculta [data-existing-only].
 * - [data-show-when="campo=valor"]: bloque de un formulario que solo se muestra (y envía)
 *   cuando ese campo del mismo formulario tiene ese valor.
 * - [data-confirm] en un botón submit: pide confirmación antes de enviar.
 * - table.data-table: tabla con búsqueda y paginación (DataTables).
 */
(function () {
    'use strict';

    const App = {};

    // ---------- Avisos ----------
    App.showFlashes = function (messages) {
        if (!window.toastr || !Array.isArray(messages)) return;
        toastr.options = {
            closeButton: true,
            progressBar: true,
            positionClass: 'toast-top-right',
            timeOut: 5000,
        };
        messages.forEach(function (m) {
            const title = m.type === 'success' ? 'Listo' : 'Atención';
            (toastr[m.type] || toastr.info)(m.message, title);
        });
    };

    // ---------- Menú lateral ----------
    function initSidebar() {
        const toggle = document.getElementById('header-toggle');
        const nav = document.getElementById('navbar');
        if (!toggle || !nav) return;
        toggle.addEventListener('click', function () {
            nav.classList.toggle('show-menu');
            toggle.classList.toggle('bx-x');
        });
    }

    // ---------- Selector de secciones ----------
    function initSectionSwitch() {
        document.querySelectorAll('[data-section-switch]').forEach(function (select) {
            const scope = document.querySelector(select.dataset.sectionSwitch) || document;
            function apply() {
                scope.querySelectorAll('[data-section]').forEach(function (section) {
                    const visible = section.dataset.section === select.value;
                    section.hidden = !visible;
                    // Los campos ocultos no se validan ni se envían.
                    section.querySelectorAll('input, select, textarea, button').forEach(function (el) {
                        el.disabled = !visible;
                    });
                });
                if (select.value) {
                    const url = new URL(window.location.href);
                    url.searchParams.set(select.name || 'section', select.value);
                    window.history.replaceState(null, '', url);
                }
            }
            select.addEventListener('change', apply);
            apply();
        });
    }

    // ---------- Modal de registro (ver / editar) ----------
    function applyConditions(form) {
        form.querySelectorAll('[data-show-when]').forEach(function (block) {
            const [name, value] = block.dataset.showWhen.split('=');
            const field = form.elements[name];
            const visible = !!field && field.value === value;
            block.hidden = !visible;
            block.querySelectorAll('input, select, textarea').forEach(function (el) {
                // Oculto: no se valida ni se envía. Visible: respeta el modo (ver o editar).
                if (!visible) el.disabled = true;
                else if (form.dataset.mode !== 'view' && !el.hasAttribute('data-readonly')) el.disabled = false;
            });
        });
    }

    document.addEventListener('change', function (event) {
        const form = event.target.form;
        if (form && form.querySelector('[data-show-when]')) applyConditions(form);
    });

    function fillForm(form, record, mode) {
        form.dataset.mode = mode;
        const editable = mode === 'edit' || mode === 'create';
        form.querySelectorAll('input, select, textarea').forEach(function (field) {
            if (!field.name || field.type === 'hidden' && field.name === 'csrf_token') return;
            if (Object.prototype.hasOwnProperty.call(record, field.name)) {
                const value = record[field.name] === null ? '' : String(record[field.name]);
                field.value = value;
                // Si un <select> no tiene la opción (p. ej. registro inactivo), se agrega para no perder el dato.
                if (field.tagName === 'SELECT' && field.value !== value && value !== '') {
                    const option = new Option(value + ' (inactivo)', value, true, true);
                    field.add(option);
                }
            }
            if (field.type !== 'hidden') {
                field.disabled = !editable || field.hasAttribute('data-readonly');
            }
        });
        form.querySelectorAll('[data-edit-only]').forEach(function (el) {
            el.hidden = !editable;
        });
        // Lo que solo tiene sentido sobre un registro existente (p. ej. eliminar).
        form.querySelectorAll('[data-existing-only]').forEach(function (el) {
            el.hidden = mode === 'create';
        });
        applyConditions(form);
    }

    function initRecordButtons() {
        document.addEventListener('click', function (event) {
            const button = event.target.closest('[data-record]');
            if (!button) return;
            const modalEl = document.querySelector(button.dataset.target);
            if (!modalEl) return;
            let record;
            try {
                record = JSON.parse(button.dataset.record);
            } catch (e) {
                return;
            }
            const form = modalEl.querySelector('form');
            const mode = button.dataset.mode || 'view';
            if (form) fillForm(form, record, mode);
            const title = modalEl.querySelector('[data-modal-title]');
            const prefix = { create: 'Nueva ', edit: 'Editar ' }[mode] || 'Detalle de ';
            if (title) {
                // data-modal-new: título completo del alta cuando «Nueva …» no concuerda (p. ej., «Nuevo tipo»).
                title.textContent = mode === 'create' && title.dataset.modalNew ? title.dataset.modalNew : prefix + (title.dataset.modalTitle || '');
            }
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
        });
    }

    // ---------- Confirmación antes de enviar ----------
    function confirmDialog(message, danger) {
        return new Promise(function (resolve) {
            const wrapper = document.createElement('div');
            wrapper.className = 'modal fade';
            wrapper.tabIndex = -1;
            wrapper.innerHTML =
                '<div class="modal-dialog modal-dialog-centered modal-sm"><div class="modal-content">' +
                '<div class="modal-body text-center pt-4"></div>' +
                '<div class="modal-footer justify-content-center">' +
                '<button type="button" class="btn btn-secondary" data-answer="no">Cancelar</button>' +
                '<button type="button" class="btn ' + (danger ? 'btn-danger' : 'btn-primary') + '" data-answer="yes">Confirmar</button>' +
                '</div></div></div>';
            wrapper.querySelector('.modal-body').textContent = message;
            document.body.appendChild(wrapper);
            const modal = new bootstrap.Modal(wrapper);
            let answer = false;
            wrapper.addEventListener('click', function (e) {
                const btn = e.target.closest('[data-answer]');
                if (!btn) return;
                answer = btn.dataset.answer === 'yes';
                modal.hide();
            });
            wrapper.addEventListener('hidden.bs.modal', function () {
                wrapper.remove();
                resolve(answer);
            });
            modal.show();
        });
    }

    function initConfirm() {
        document.addEventListener('submit', function (event) {
            const form = event.target;
            const submitter = event.submitter;
            if (!submitter || !submitter.dataset.confirm || form.dataset.confirmed === '1') return;
            event.preventDefault();
            confirmDialog(submitter.dataset.confirm, submitter.classList.contains('btn-danger')).then(function (ok) {
                if (!ok) return;
                form.dataset.confirmed = '1';
                // Conserva el botón pulsado (name/value) al reenviar.
                if (submitter.name) {
                    const hidden = document.createElement('input');
                    hidden.type = 'hidden';
                    hidden.name = submitter.name;
                    hidden.value = submitter.value;
                    form.appendChild(hidden);
                }
                form.submit();
            });
        });
    }

    // ---------- Tablas ----------
    const DT_LANGUAGE = {
        emptyTable: 'No hay registros',
        info: 'Mostrando _START_ a _END_ de _TOTAL_',
        infoEmpty: 'Sin registros',
        infoFiltered: '(filtrado de _MAX_)',
        lengthMenu: 'Mostrar _MENU_',
        search: 'Buscar:',
        zeroRecords: 'No se encontraron coincidencias',
        paginate: { first: '«', last: '»', next: '›', previous: '‹' },
    };

    function initTables() {
        if (!window.DataTable) return;
        document.querySelectorAll('table.data-table').forEach(function (table) {
            new DataTable(table, {
                language: DT_LANGUAGE,
                order: [],
                pageLength: 10,
                autoWidth: false,
                columnDefs: [{ targets: 'no-sort', orderable: false, searchable: false }],
            });
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        initSidebar();
        initSectionSwitch();
        initRecordButtons();
        // Formularios fuera de un modal con bloques condicionales: estado inicial.
        document.querySelectorAll('form').forEach(function (form) {
            if (!form.closest('.modal') && form.querySelector('[data-show-when]')) applyConditions(form);
        });
        initConfirm();
        initTables();
    });

    window.App = App;
})();
