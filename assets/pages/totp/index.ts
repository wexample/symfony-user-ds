import Page from '@wexample/symfony-loader/js/Class/Page';
import WebauthnHelper from '@wexample/symfony-user-ds/js/Helper/WebauthnHelper';

// Adding the device in hand: the browser asks it to make a key, the answer
// is sent, and the page goes where the server says — the backup codes, when
// this first device handed them out.
export default class extends Page {
  async pageReady() {
    const zone = this.el.querySelector<HTMLElement>('[data-webauthn-creation]');
    const button = zone?.querySelector<HTMLButtonElement>('[data-webauthn-add]');
    const failed = zone?.querySelector<HTMLElement>('[data-webauthn-failed]');

    if (!zone || !button) {
      return;
    }

    if (!WebauthnHelper.isSupported()) {
      button.disabled = true;
      failed?.removeAttribute('hidden');

      return;
    }

    button.addEventListener('click', async () => {
      failed?.setAttribute('hidden', '');
      button.disabled = true;

      try {
        const answer = await WebauthnHelper.create(zone.dataset.webauthnCreation!);
        const response = await WebauthnHelper.post(zone.dataset.webauthnRegister!, answer);
        const payload = await response.json();

        if (!payload.ok) {
          throw new Error('Refused');
        }

        window.location.assign(payload.url);
      } catch {
        // Cancelled, timed out, the device already added, or refused.
        failed?.removeAttribute('hidden');
        button.disabled = false;
      }
    });
  }
}
