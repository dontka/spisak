document.addEventListener('DOMContentLoaded', () => {
    const currentPath = window.location.pathname.replace(/\/$/, '') || '/';
    document.querySelectorAll('[data-app-nav]').forEach((link) => {
        const targetPath = new URL(link.href, window.location.origin).pathname.replace(/\/$/, '') || '/';
        const isActive = targetPath === '/' ? currentPath === '/' : currentPath === targetPath || currentPath.startsWith(`${targetPath}/`);
        link.classList.toggle('is-active', isActive);
        if (isActive) link.setAttribute('aria-current', 'page');
    });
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
