document.addEventListener('DOMContentLoaded', () => {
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
            const name = window.prompt('Nom de cette passkey', 'Mon appareil') || 'Passkey';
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
