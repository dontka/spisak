(function () {
    function ready(callback) {
        if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', callback);
        else callback();
    }

    ready(function () {
        var buttons = document.querySelectorAll('[data-toggle-password]');
        var i;
        for (i = 0; i < buttons.length; i += 1) {
            buttons[i].addEventListener('click', function () {
                var input = document.getElementById(this.getAttribute('data-toggle-password'));
                var visible;
                if (!input) return;
                visible = input.type === 'text';
                input.type = visible ? 'password' : 'text';
                this.textContent = visible ? 'Afficher' : 'Masquer';
            });
        }

        var closeButtons = document.querySelectorAll('[data-toast-close]');
        for (i = 0; i < closeButtons.length; i += 1) {
            closeButtons[i].addEventListener('click', function () {
                var toast = this.parentNode;
                if (toast && toast.parentNode) toast.parentNode.removeChild(toast);
            });
        }

        var dismissible = document.querySelectorAll('[data-auto-dismiss]');
        for (i = 0; i < dismissible.length; i += 1) {
            (function (element) {
                window.setTimeout(function () {
                    if (element && element.parentNode) element.parentNode.removeChild(element);
                }, 5000);
            }(dismissible[i]));
        }

        var install = document.querySelector('[data-pwa-install]');
        if (install) {
            install.hidden = true;
        }

        var scannerStatus = document.querySelector('[data-qr-scanner-status]');
        if (scannerStatus) {
            scannerStatus.textContent = 'Le scanner QR nécessite un navigateur plus récent. Vous pouvez utiliser la caméra native du téléphone pour ouvrir le QR du site.';
        }
    });
}());
