/* Parte pública: ajusta el diploma al ancho disponible y copia el enlace de verificación. */
(function () {
    'use strict';

    function fit() {
        document.querySelectorAll('.diploma-frame').forEach(function (frame) {
            const page = frame.querySelector('.diploma');
            if (!page) return;
            page.style.transform = 'none';
            const scale = frame.clientWidth / page.offsetWidth;
            page.style.transform = 'scale(' + scale + ')';
            frame.style.height = (page.offsetHeight * scale) + 'px';
        });
    }
    window.addEventListener('resize', fit);
    window.addEventListener('load', fit);
    fit();

    document.querySelectorAll('[data-copy]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const text = btn.dataset.copy;
            const done = function () {
                const label = btn.innerHTML;
                btn.innerHTML = '<i class="bx bx-check"></i> Enlace copiado';
                setTimeout(function () { btn.innerHTML = label; }, 2000);
            };
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(text).then(done);
            } else {
                const field = document.createElement('textarea');
                field.value = text;
                document.body.appendChild(field);
                field.select();
                document.execCommand('copy');
                field.remove();
                done();
            }
        });
    });
})();
