// Passkey (WebAuthn): tlačítko [data-passkey="create|get"] ve formuláři [data-passkey-form] načte volby ze signálu
// (data-passkey-options), zavolá navigator.credentials a odpověď vloží do skrytého pole „credential“ a formulář odešle.
// Volby i odpověď jsou ve standardním JSON tvaru WebAuthn (binární hodnoty v base64url).

type Json = Record<string, unknown>;

export function initPasskeys(): void {
	document.addEventListener('click', (event) => {
		const button = (event.target as HTMLElement).closest<HTMLButtonElement>('[data-passkey]');
		if (button) {
			event.preventDefault();
			void run(button);
		}
	});
}

async function run(button: HTMLButtonElement): Promise<void> {
	const form = button.closest<HTMLFormElement>('[data-passkey-form]');
	const status = form?.querySelector<HTMLElement>('[data-passkey-status]') ?? null;
	const credentialField = form?.elements.namedItem('credential');
	if (!form || !(credentialField instanceof HTMLInputElement) || !button.dataset.passkeyOptions) {
		return;
	}
	const create = button.dataset.passkey === 'create';
	setStatus(status, '');
	if (!window.PublicKeyCredential || !navigator.credentials) {
		setStatus(status, status?.dataset.passkeyUnsupported ?? '');
		return;
	}
	// povinná pole (název passkey, potvrzení heslem) ještě před dotazem prohlížeče
	if (create) {
		for (const field of form.querySelectorAll<HTMLInputElement>('input[required]')) {
			if (field.value.trim() === '') {
				field.focus();
				field.reportValidity();
				return;
			}
		}
	}
	button.disabled = true;
	try {
		const response = await fetch(button.dataset.passkeyOptions, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
		if (!response.ok) {
			throw new Error(`HTTP ${response.status}`);
		}
		const options = (await response.json()) as Json;
		const credential = create
			? await navigator.credentials.create({ publicKey: creationOptions(options) })
			: await navigator.credentials.get({ publicKey: requestOptions(options) });
		if (!(credential instanceof PublicKeyCredential)) {
			throw new Error('Žádný credential');
		}
		credentialField.value = JSON.stringify(credentialToJson(credential));
		const remember = button.dataset.passkeyRemember ? document.getElementById(button.dataset.passkeyRemember) : null;
		const rememberField = form.elements.namedItem('remember');
		if (remember instanceof HTMLInputElement && rememberField instanceof HTMLInputElement) {
			rememberField.value = remember.checked ? '1' : '';
		}
		const submit = form.querySelector<HTMLButtonElement>('button[type="submit"], input[type="submit"]');
		form.requestSubmit(submit ?? undefined);
	} catch (error) {
		const cancelled = error instanceof DOMException && (error.name === 'NotAllowedError' || error.name === 'AbortError');
		setStatus(status, (cancelled ? status?.dataset.passkeyCancelled : status?.dataset.passkeyFailed) ?? '');
	} finally {
		button.disabled = false;
	}
}

function creationOptions(json: Json): PublicKeyCredentialCreationOptions {
	const user = json.user as Json;
	return {
		...(json as unknown as PublicKeyCredentialCreationOptions),
		challenge: decode(json.challenge as string),
		user: { ...(user as unknown as PublicKeyCredentialUserEntity), id: decode(user.id as string) },
		excludeCredentials: descriptors(json.excludeCredentials),
	};
}

function requestOptions(json: Json): PublicKeyCredentialRequestOptions {
	return {
		...(json as unknown as PublicKeyCredentialRequestOptions),
		challenge: decode(json.challenge as string),
		allowCredentials: descriptors(json.allowCredentials),
	};
}

function descriptors(list: unknown): PublicKeyCredentialDescriptor[] {
	return Array.isArray(list)
		? list.map((d: Json) => ({ ...(d as unknown as PublicKeyCredentialDescriptor), id: decode(d.id as string) }))
		: [];
}

function credentialToJson(credential: PublicKeyCredential): Json {
	const response = credential.response;
	const json: Json = {
		id: credential.id,
		rawId: encode(credential.rawId),
		type: credential.type,
		authenticatorAttachment: credential.authenticatorAttachment ?? undefined,
		clientExtensionResults: credential.getClientExtensionResults(),
	};
	if (response instanceof AuthenticatorAttestationResponse) {
		json.response = {
			clientDataJSON: encode(response.clientDataJSON),
			attestationObject: encode(response.attestationObject),
			transports: typeof response.getTransports === 'function' ? response.getTransports() : [],
		};
	} else if (response instanceof AuthenticatorAssertionResponse) {
		json.response = {
			clientDataJSON: encode(response.clientDataJSON),
			authenticatorData: encode(response.authenticatorData),
			signature: encode(response.signature),
			userHandle: response.userHandle ? encode(response.userHandle) : null,
		};
	}
	return json;
}

function decode(base64url: string): ArrayBuffer {
	const base64 = base64url.replace(/-/g, '+').replace(/_/g, '/').padEnd(Math.ceil(base64url.length / 4) * 4, '=');
	const binary = atob(base64);
	const bytes = new Uint8Array(binary.length);
	for (let i = 0; i < binary.length; i++) {
		bytes[i] = binary.charCodeAt(i);
	}
	return bytes.buffer;
}

function encode(buffer: ArrayBuffer): string {
	let binary = '';
	for (const byte of new Uint8Array(buffer)) {
		binary += String.fromCharCode(byte);
	}
	return btoa(binary).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
}

function setStatus(status: HTMLElement | null, text: string): void {
	if (status) {
		status.textContent = text;
		status.classList.toggle('field-error', text !== '');
		status.classList.toggle('field-hint', text === '');
	}
}
