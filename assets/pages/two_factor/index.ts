import Page from '@wexample/symfony-loader/js/Class/Page';
import WebauthnHelper from '@wexample/symfony-user-ds/js/Helper/WebauthnHelper';

// The button sending a new code, held while a code has just been sent: let go
// once the wait the server gave is over, without the page being reloaded.
// A device asked on a touch: its signature fills the form, which is sent.
export default class extends Page {
  private resendTimer?: number;

  async pageReady() {
    this.initResend();
    this.initDevice();
  }

  private initResend() {
    const button = this.el.querySelector<HTMLButtonElement>('[data-resend-wait]');
    const wait = Number(button?.dataset.resendWait);

    if (!button || !wait) {
      return;
    }

    this.resendTimer = window.setTimeout(() => {
      button.disabled = false;
      button.removeAttribute('title');
    }, wait * 1000);
  }

  private initDevice() {
    const zone = this.el.querySelector<HTMLElement>('[data-webauthn-options]');
    const button = zone?.querySelector<HTMLButtonElement>('[data-webauthn-start]');
    const form = this.el.querySelector<HTMLFormElement>('form');
    const field = form?.querySelector<HTMLInputElement>('input[type="hidden"][name$="[code]"]');

    if (!zone || !button || !form || !field) {
      return;
    }

    if (!WebauthnHelper.isSupported()) {
      button.disabled = true;
      zone.querySelector<HTMLElement>('[data-webauthn-failed]')?.removeAttribute('hidden');

      return;
    }

    button.addEventListener('click', async () => {
      const failed = zone.querySelector<HTMLElement>('[data-webauthn-failed]');
      failed?.setAttribute('hidden', '');
      button.disabled = true;

      try {
        field.value = await WebauthnHelper.get(zone.dataset.webauthnOptions!);
        form.requestSubmit();
      } catch {
        // Cancelled, timed out, or no matching device here.
        failed?.removeAttribute('hidden');
      } finally {
        button.disabled = false;
      }
    });
  }
}
