// WebAuthn between the server and the browser: the server speaks JSON, its
// binary fields base64url-encoded (webauthn-lib's serializer), the browser
// wants ArrayBuffers and hands its answer back as binary too.
//
// The browsers' own `parseCreationOptionsFromJSON()` / `toJSON()` do the same,
// but not everywhere yet: done here, once, for both ceremonies.

type Json = Record<string, any>;

export default class WebauthnHelper {
  // Whether this browser can ask a device at all.
  static isSupported(): boolean {
    return typeof window !== 'undefined' && !!window.PublicKeyCredential && !!navigator.credentials;
  }

  // Adding a device: the server's options in, the device's answer out, as
  // the JSON the server checks.
  static async create(optionsUrl: string): Promise<string> {
    const options = await WebauthnHelper.fetchOptions(optionsUrl);

    const credential = (await navigator.credentials.create({
      publicKey: {
        ...options,
        challenge: WebauthnHelper.decode(options.challenge),
        user: { ...options.user, id: WebauthnHelper.decode(options.user.id) },
        excludeCredentials: (options.excludeCredentials ?? []).map(WebauthnHelper.decodeDescriptor),
      } as PublicKeyCredentialCreationOptions,
    })) as PublicKeyCredential;

    const response = credential.response as AuthenticatorAttestationResponse;

    return JSON.stringify({
      id: credential.id,
      rawId: WebauthnHelper.encode(credential.rawId),
      type: credential.type,
      response: {
        clientDataJSON: WebauthnHelper.encode(response.clientDataJSON),
        attestationObject: WebauthnHelper.encode(response.attestationObject),
        transports: response.getTransports?.() ?? [],
      },
    });
  }

  // Signing in: the server's challenge in, the device's signature out.
  static async get(optionsUrl: string): Promise<string> {
    const options = await WebauthnHelper.fetchOptions(optionsUrl);

    const credential = (await navigator.credentials.get({
      publicKey: {
        ...options,
        challenge: WebauthnHelper.decode(options.challenge),
        allowCredentials: (options.allowCredentials ?? []).map(WebauthnHelper.decodeDescriptor),
      } as PublicKeyCredentialRequestOptions,
    })) as PublicKeyCredential;

    const response = credential.response as AuthenticatorAssertionResponse;

    return JSON.stringify({
      id: credential.id,
      rawId: WebauthnHelper.encode(credential.rawId),
      type: credential.type,
      response: {
        clientDataJSON: WebauthnHelper.encode(response.clientDataJSON),
        authenticatorData: WebauthnHelper.encode(response.authenticatorData),
        signature: WebauthnHelper.encode(response.signature),
        userHandle: response.userHandle ? WebauthnHelper.encode(response.userHandle) : null,
      },
    });
  }

  // Posted, on the session: the options are kept there until the answer.
  static async post(url: string, body?: string): Promise<Response> {
    return fetch(url, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
      body,
    });
  }

  private static async fetchOptions(url: string): Promise<Json> {
    const response = await WebauthnHelper.post(url);

    if (!response.ok) {
      throw new Error(`WebAuthn options refused: ${response.status}`);
    }

    return response.json();
  }

  private static decodeDescriptor(descriptor: Json): PublicKeyCredentialDescriptor {
    return { ...descriptor, id: WebauthnHelper.decode(descriptor.id) } as PublicKeyCredentialDescriptor;
  }

  private static decode(value: string): ArrayBuffer {
    const base64 = value.replace(/-/g, '+').replace(/_/g, '/').padEnd(Math.ceil(value.length / 4) * 4, '=');
    const binary = atob(base64);
    const bytes = new Uint8Array(binary.length);

    for (let index = 0; index < binary.length; index++) {
      bytes[index] = binary.charCodeAt(index);
    }

    return bytes.buffer;
  }

  private static encode(buffer: ArrayBuffer): string {
    let binary = '';

    new Uint8Array(buffer).forEach((byte) => {
      binary += String.fromCharCode(byte);
    });

    return btoa(binary).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
  }
}
