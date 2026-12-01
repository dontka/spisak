document.addEventListener('DOMContentLoaded', () => {
    if ('serviceWorker' in navigator && (window.isSecureContext || ['localhost', '127.0.0.1'].includes(window.location.hostname))) {
        navigator.serviceWorker.register('/sw.js').then((registration) => { window.spisakServiceWorker = registration; }).catch(() => {});
    }
    let installPrompt = null;
    const installBanner = document.querySelector('[data-pwa-install]');
    const installStorageKey = 'spisak.pwa.install.dismissed';
    const isStandalone = window.matchMedia?.('(display-mode: standalone)').matches || window.navigator.standalone === true;
    const isInstallDismissed = () => { try { return window.localStorage.getItem(installStorageKey) === '1'; } catch (error) { return false; } };
    const hideInstallBanner = () => { if (installBanner) installBanner.hidden = true; };
    const showInstallBanner = () => { if (installBanner && installPrompt && !isInstallDismissed() && !isStandalone) installBanner.hidden = false; };
    if (isStandalone || isInstallDismissed()) hideInstallBanner();
    window.addEventListener('beforeinstallprompt', (event) => { event.preventDefault(); installPrompt = event; showInstallBanner(); });
    document.querySelector('[data-pwa-install-button]')?.addEventListener('click', async () => {
        if (!installPrompt) {
            const help = document.querySelector('[data-pwa-install-help]');
            if (help) help.textContent = /iphone|ipad|ipod/i.test(navigator.userAgent) ? 'Sur iPhone/iPad : menu Partager puis « Sur l’écran d’accueil ».' : 'Ouvrez le menu du navigateur puis choisissez « Installer Spisak » ou « Ajouter à l’écran d’accueil ». Cette option apparaît après quelques secondes sur HTTPS.';
            return;
        }
        installPrompt.prompt(); await installPrompt.userChoice; installPrompt = null; hideInstallBanner(); try { window.localStorage.setItem(installStorageKey, '1'); } catch (error) {}
    });
    document.querySelector('[data-pwa-install-close]')?.addEventListener('click', () => { hideInstallBanner(); try { window.localStorage.setItem(installStorageKey, '1'); } catch (error) {} });
    window.addEventListener('appinstalled', () => { installPrompt = null; hideInstallBanner(); try { window.localStorage.setItem(installStorageKey, '1'); } catch (error) {} });

    const scanner = document.querySelector('[data-qr-scanner]');
    if (scanner) {
        const openButton = scanner.querySelector('[data-qr-scanner-open]');
        const closeButton = scanner.querySelector('[data-qr-scanner-close]');
        const fileInput = scanner.querySelector('[data-qr-scanner-file]');
        const panel = scanner.querySelector('[data-qr-scanner-panel]');
        const video = scanner.querySelector('[data-qr-scanner-video]');
        const status = scanner.querySelector('[data-qr-scanner-status]');
        let stream = null;
        let animationFrame = null;
        let detector = null;
        let jsQrPromise = null;
        let canvas = null;
        let canvasContext = null;
        let navigating = false;
        const setStatus = (message, isError = false) => { if (status) { status.textContent = message; status.classList.toggle('text-danger', isError); } };
        const stopCamera = () => { if (animationFrame) cancelAnimationFrame(animationFrame); animationFrame = null; if (stream) stream.getTracks().forEach((track) => track.stop()); stream = null; if (video) video.srcObject = null; if (panel) panel.hidden = true; };
        const openScannedUrl = (rawValue) => {
            if (navigating) return;
            try {
                const target = new URL(rawValue, window.location.origin);
                if (target.origin !== window.location.origin || target.pathname !== '/attendance/qr/site' || !target.searchParams.get('token')) throw new Error('QR non autorisé');
                navigating = true;
                stopCamera();
                window.location.assign(target.href);
            } catch (error) {
                setStatus('Ce QR n’est pas un QR de site Spisak valide.', true);
            }
        };
        const scanVideo = async () => {
            if ((!detector && !window.jsQR) || !video || navigating) return;
            try {
                if (detector) {
                    const results = await detector.detect(video);
                    if (results.length > 0) { openScannedUrl(results[0].rawValue); return; }
                } else if (canvas && canvasContext && video.readyState >= 2) {
                    canvas.width = video.videoWidth;
                    canvas.height = video.videoHeight;
                    canvasContext.drawImage(video, 0, 0, canvas.width, canvas.height);
                    const image = canvasContext.getImageData(0, 0, canvas.width, canvas.height);
                    const result = window.jsQR(image.data, image.width, image.height, { inversionAttempts: 'attemptBoth' });
                    if (result?.data) { openScannedUrl(result.data); return; }
                }
            } catch (error) {}
            animationFrame = requestAnimationFrame(scanVideo);
        };
        const loadJsQr = () => {
            if (window.jsQR) return Promise.resolve(window.jsQR);
            if (jsQrPromise) return jsQrPromise;
            jsQrPromise = new Promise((resolve, reject) => {
                const script = document.createElement('script');
                script.src = 'https://cdn.jsdelivr.net/npm/jsqr@1.4.0/dist/jsQR.min.js';
                script.async = true;
                script.onload = () => window.jsQR ? resolve(window.jsQR) : reject(new Error('jsQR indisponible'));
                script.onerror = () => reject(new Error('Chargement du lecteur QR impossible'));
                document.head.appendChild(script);
            });
            return jsQrPromise;
        };
        const createDetector = () => {
            if (!('BarcodeDetector' in window)) return null;
            try { return new window.BarcodeDetector({ formats: ['qr_code'] }); } catch (error) { return new window.BarcodeDetector(); }
        };
        openButton?.addEventListener('click', async () => {
            detector = createDetector();
            if (!navigator.mediaDevices?.getUserMedia) { setStatus('La caméra nécessite une connexion HTTPS et un navigateur autorisé.', true); return; }
            try {
                if (!detector) {
                    setStatus('Chargement du lecteur QR…');
                    await loadJsQr();
                    canvas = document.createElement('canvas');
                    canvasContext = canvas.getContext('2d', { willReadFrequently: true });
                }
                stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' } }, audio: false });
                video.srcObject = stream;
                panel.hidden = false;
                setStatus('Pointez la caméra vers le QR du site.');
                await video.play();
                scanVideo();
            } catch (error) { stopCamera(); setStatus('Accès à la caméra refusé ou indisponible. Autorisez la caméra dans le navigateur.', true); }
        });
        closeButton?.addEventListener('click', () => { stopCamera(); setStatus('Scanner fermé.'); });
        fileInput?.addEventListener('change', async () => {
            const file = fileInput.files?.[0];
            if (!file) return;
            detector = createDetector();
            try {
                const bitmap = await createImageBitmap(file);
                let result = null;
                if (detector) {
                    const results = await detector.detect(bitmap);
                    result = results[0]?.rawValue || null;
                } else {
                    await loadJsQr();
                    canvas = document.createElement('canvas');
                    canvas.width = bitmap.width;
                    canvas.height = bitmap.height;
                    canvasContext = canvas.getContext('2d', { willReadFrequently: true });
                    canvasContext.drawImage(bitmap, 0, 0);
                    const image = canvasContext.getImageData(0, 0, canvas.width, canvas.height);
                    result = window.jsQR(image.data, image.width, image.height, { inversionAttempts: 'attemptBoth' })?.data || null;
                }
                bitmap.close?.();
                if (result) openScannedUrl(result);
                else setStatus('Aucun QR de site détecté dans cette image.', true);
            } catch (error) { setStatus('Impossible de charger ou de lire cette image QR.', true); }
            fileInput.value = '';
        });
        window.addEventListener('pagehide', stopCamera);
    }

    const queueDb = () => new Promise((resolve, reject) => { const request = indexedDB.open('spisak-offline', 1); request.onupgradeneeded = () => request.result.createObjectStore('attendance-queue', { keyPath: 'id', autoIncrement: true }); request.onsuccess = () => resolve(request.result); request.onerror = () => reject(request.error); });
    const queueAttendance = async (form) => {
        const payload = Object.fromEntries(new FormData(form).entries());
        payload.synced_offline = '1'; payload.client_timestamp = new Date().toISOString();
        const db = await queueDb();
        await new Promise((resolve, reject) => { const tx = db.transaction('attendance-queue', 'readwrite'); tx.objectStore('attendance-queue').add({ url: form.action, payload }); tx.oncomplete = resolve; tx.onerror = () => reject(tx.error); });
        try { await window.spisakServiceWorker?.sync?.register('spisak-attendance-sync'); } catch (error) { window.spisakServiceWorker?.active?.postMessage({ type: 'SYNC_OFFLINE_ATTENDANCE' }); }
    };
    const offlineMessage = (text) => { const stack = document.querySelector('.toast-stack') || (() => { const item = document.createElement('div'); item.className = 'toast-stack'; document.body.append(item); return item; })(); const toast = document.createElement('div'); toast.className = 'app-toast app-toast-info'; toast.setAttribute('role', 'status'); toast.innerHTML = `<span class="app-toast-icon">i</span><div class="app-toast-message">${text}</div>`; stack.append(toast); setTimeout(() => toast.remove(), 7000); };
    document.querySelectorAll('form[data-geo-form]').forEach((form) => form.addEventListener('submit', async (event) => {
        if (navigator.onLine) return;
        event.preventDefault();
        event.stopImmediatePropagation();
        const button = form.querySelector('button[type="submit"]');
        if (button) button.disabled = true;
        try { await queueAttendance(form); offlineMessage('Pointage enregistré sur cet appareil. Il sera synchronisé dès le retour de la connexion.'); } catch (error) { if (button) button.disabled = false; offlineMessage('Impossible de conserver ce pointage hors connexion.'); }
    }, true));
    window.addEventListener('online', () => window.spisakServiceWorker?.active?.postMessage({ type: 'SYNC_OFFLINE_ATTENDANCE' }));
    const currentPath = window.location.pathname.replace(/\/$/, '') || '/';
    document.querySelectorAll('[data-app-nav]').forEach((link) => {
        const targetPath = new URL(link.href, window.location.origin).pathname.replace(/\/$/, '') || '/';
        const isActive = targetPath === '/' ? currentPath === '/' : currentPath === targetPath || currentPath.startsWith(`${targetPath}/`);
        link.classList.toggle('is-active', isActive);
        if (isActive) link.setAttribute('aria-current', 'page');
    });
    const sidebarToggle = document.querySelector('[data-sidebar-toggle]');
    const sidebarStorageKey = 'spisak.sidebar.hidden';
    const updateSidebarToggle = () => {
        const hidden = document.body.classList.contains('app-sidebar-hidden');
        if (!sidebarToggle) return;
        sidebarToggle.setAttribute('aria-expanded', hidden ? 'false' : 'true');
        sidebarToggle.setAttribute('title', hidden ? 'Afficher le menu' : 'Masquer le menu');
        sidebarToggle.setAttribute('aria-label', hidden ? 'Afficher le menu' : 'Masquer le menu');
    };
    if (sidebarToggle) {
        try {
            if (window.localStorage.getItem(sidebarStorageKey) === '1') document.body.classList.add('app-sidebar-hidden');
        } catch (error) { /* Le stockage local peut être désactivé. */ }
        updateSidebarToggle();
        sidebarToggle.addEventListener('click', () => {
            const hidden = document.body.classList.toggle('app-sidebar-hidden');
            try { window.localStorage.setItem(sidebarStorageKey, hidden ? '1' : '0'); } catch (error) { /* Ignorer les restrictions du navigateur. */ }
            updateSidebarToggle();
        });
    }
    document.querySelectorAll('.mobile-menu-panel a').forEach((link) => {
        link.addEventListener('click', () => { link.closest('details')?.removeAttribute('open'); });
    });
    const openConfirmModal = (message, onConfirm) => {
        const backdrop = document.createElement('div');
        backdrop.className = 'app-modal-backdrop';
        backdrop.innerHTML = `<div class="app-modal" role="dialog" aria-modal="true" aria-labelledby="app-modal-title"><div class="app-modal-icon">!</div><div class="app-modal-content"><h2 id="app-modal-title">Confirmer l’action</h2><p>${message}</p><div class="app-modal-actions"><button type="button" class="btn btn-outline-secondary" data-modal-cancel>Annuler</button><button type="button" class="btn btn-danger" data-modal-confirm>Confirmer</button></div></div></div>`;
        document.body.appendChild(backdrop);
        const close = () => backdrop.remove();
        backdrop.querySelector('[data-modal-cancel]').addEventListener('click', close);
        backdrop.querySelector('[data-modal-confirm]').addEventListener('click', () => { close(); onConfirm(); });
        backdrop.addEventListener('click', (event) => { if (event.target === backdrop) close(); });
        document.addEventListener('keydown', function escape(event) { if (event.key === 'Escape') { document.removeEventListener('keydown', escape); close(); } }, { once: true });
        backdrop.querySelector('[data-modal-cancel]').focus();
    };
    const openPromptModal = (message, defaultValue = '') => new Promise((resolve) => {
        const backdrop = document.createElement('div');
        backdrop.className = 'app-modal-backdrop';
        backdrop.innerHTML = `<div class="app-modal" role="dialog" aria-modal="true" aria-labelledby="app-prompt-title"><div class="app-modal-icon">i</div><div class="app-modal-content"><h2 id="app-prompt-title">${message}</h2><input class="form-control" data-modal-input value="${defaultValue.replace(/"/g, '&quot;')}"><div class="app-modal-actions"><button type="button" class="btn btn-outline-secondary" data-modal-cancel>Annuler</button><button type="button" class="btn btn-primary" data-modal-confirm>Continuer</button></div></div></div>`;
        document.body.appendChild(backdrop);
        const input = backdrop.querySelector('[data-modal-input]');
        const close = (value) => { backdrop.remove(); resolve(value); };
        backdrop.querySelector('[data-modal-cancel]').addEventListener('click', () => close(null));
        backdrop.querySelector('[data-modal-confirm]').addEventListener('click', () => close(input.value));
        input.addEventListener('keydown', (event) => { if (event.key === 'Enter') close(input.value); if (event.key === 'Escape') close(null); });
        input.focus(); input.select();
    });

    document.addEventListener('submit', (event) => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || form.dataset.confirmed === 'true') return;
        const attribute = form.getAttribute('onsubmit') || '';
        const match = attribute.match(/confirm\(['"]([\s\S]*?)['"]\)/);
        if (!match) return;
        event.preventDefault();
        event.stopImmediatePropagation();
        openConfirmModal(match[1], () => { form.dataset.confirmed = 'true'; form.submit(); });
    }, true);

    document.addEventListener('click', (event) => {
        const button = event.target.closest('[data-confirm], [onclick*="confirm("]');
        if (!button) return;
        const inline = button.getAttribute('onclick') || '';
        const inlineMatch = inline.match(/confirm\(['"]([\s\S]*?)['"]\)/);
        const message = button.dataset.confirm || (inlineMatch ? inlineMatch[1] : 'Confirmer cette action ?');
        event.preventDefault();
        event.stopImmediatePropagation();
        const form = button.form || button.closest('form');
        openConfirmModal(message, () => { if (form) { form.dataset.confirmed = 'true'; form.submit(); } });
    }, true);

    document.querySelectorAll('[data-auto-dismiss]').forEach((element) => {
        window.setTimeout(() => element.remove(), 5000);
    });

    document.querySelectorAll('[data-toast-close]').forEach((button) => {
        button.addEventListener('click', () => button.closest('.app-toast')?.remove());
    });

    document.querySelectorAll('[data-toggle-password]').forEach((button) => {
        button.addEventListener('click', () => {
            const input = document.getElementById(button.dataset.togglePassword);
            if (!input) return;
            const visible = input.type === 'text';
            input.type = visible ? 'password' : 'text';
            button.textContent = visible ? 'Afficher' : 'Masquer';
            button.setAttribute('aria-label', visible ? 'Afficher le mot de passe' : 'Masquer le mot de passe');
        });
    });

    document.querySelectorAll('form').forEach((form) => {
        form.addEventListener('submit', () => {
            const submit = form.querySelector('button[type="submit"]');
            if (submit && !submit.disabled) {
                submit.disabled = true;
                submit.dataset.originalText = submit.textContent;
                submit.textContent = 'Chargement…';
            }
        });
    });

    const passkeyStatus = document.querySelector('[data-passkey-status]');
    const csrf = document.querySelector('input[name="_csrf"]')?.value;
    const toBuffer = (value) => {
        const normalized = value.replace(/-/g, '+').replace(/_/g, '/');
        const padded = normalized + '='.repeat((4 - normalized.length % 4) % 4);
        const binary = atob(padded);
        return Uint8Array.from(binary, (character) => character.charCodeAt(0));
    };
    const toBase64Url = (buffer) => {
        const bytes = new Uint8Array(buffer);
        let binary = '';
        bytes.forEach((byte) => { binary += String.fromCharCode(byte); });
        return btoa(binary).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/g, '');
    };
    const setPasskeyStatus = (message, error = false) => {
        if (!passkeyStatus) return;
        passkeyStatus.textContent = message;
        passkeyStatus.className = `small mt-3 ${error ? 'text-danger' : 'text-success'}`;
    };
    const friendlyPasskeyError = (error) => {
        if (error?.name === 'NotAllowedError') return 'Aucune passkey utilisable n’a été sélectionnée, ou la demande a expiré. Réessayez ou utilisez votre mot de passe.';
        if (error?.name === 'InvalidStateError') return 'Cette passkey est déjà enregistrée sur cet appareil.';
        if (error?.name === 'SecurityError') return 'Cette adresse ne peut pas utiliser les passkeys. Ouvrez Spisak avec localhost ou en HTTPS.';
        return error?.message || 'La demande passkey n’a pas abouti.';
    };
    const postJson = async (url, payload) => {
        const response = await fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' }, body: JSON.stringify({ ...payload, csrf }) });
        const data = await response.json();
        if (!response.ok) throw new Error(data.message || 'La demande a échoué.');
        return data;
    };
    const passkeysAvailable = () => window.isSecureContext && window.PublicKeyCredential && navigator.credentials;
    const prepareCreationOptions = (options) => ({ ...options, challenge: toBuffer(options.challenge), user: { ...options.user, id: toBuffer(options.user.id) }, excludeCredentials: (options.excludeCredentials || []).map((item) => ({ ...item, id: toBuffer(item.id) })) });
    const prepareRequestOptions = (options) => ({ ...options, challenge: toBuffer(options.challenge), allowCredentials: (options.allowCredentials || []).map((item) => ({ ...item, id: toBuffer(item.id) })) });
    const credentialPayload = (credential) => {
        const response = credential.response;
        const responseData = { clientDataJSON: toBase64Url(response.clientDataJSON) };
        if ('attestationObject' in response) {
            responseData.attestationObject = toBase64Url(response.attestationObject);
            if (typeof response.getTransports === 'function') responseData.transports = response.getTransports();
        } else {
            responseData.authenticatorData = toBase64Url(response.authenticatorData);
            responseData.signature = toBase64Url(response.signature);
            if (response.userHandle) responseData.userHandle = toBase64Url(response.userHandle);
        }
        return { id: credential.id, rawId: toBase64Url(credential.rawId), type: credential.type, response: responseData };
    };

    document.querySelector('[data-passkey-register]')?.addEventListener('click', async (event) => {
        const button = event.currentTarget;
        if (!passkeysAvailable()) return setPasskeyStatus('Les passkeys exigent un navigateur compatible et une connexion HTTPS (ou localhost).', true);
        button.disabled = true;
        try {
            const options = await postJson('/profile/passkeys/options', {});
            const credential = await navigator.credentials.create({ publicKey: prepareCreationOptions(options) });
            if (!credential) throw new Error('La création a été annulée.');
            const name = (await openPromptModal('Nom de cette passkey', 'Mon appareil')) || 'Passkey';
            await postJson('/profile/passkeys/register', { credential: credentialPayload(credential), name });
            setPasskeyStatus('Passkey enregistrée. Rechargez la page pour voir la liste.');
            window.setTimeout(() => window.location.reload(), 900);
        } catch (error) {
            setPasskeyStatus(friendlyPasskeyError(error), true);
        } finally { button.disabled = false; }
    });

    document.querySelector('[data-passkey-login]')?.addEventListener('click', async (event) => {
        const button = event.currentTarget;
        if (!passkeysAvailable()) return setPasskeyStatus('Les passkeys exigent un navigateur compatible et une connexion HTTPS (ou localhost).', true);
        button.disabled = true;
        try {
            const options = await postJson('/passkeys/options', {});
            const credential = await navigator.credentials.get({ publicKey: prepareRequestOptions(options) });
            if (!credential) throw new Error('La connexion a été annulée.');
            const result = await postJson('/passkeys/login', { credential: credentialPayload(credential) });
            window.location.assign(result.redirect || '/dashboard');
        } catch (error) {
            setPasskeyStatus(friendlyPasskeyError(error), true);
        } finally { button.disabled = false; }
    });
});
