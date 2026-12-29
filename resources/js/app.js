/**
 * What the pages of Checkin do in the browser, as named components.
 *
 * Livewire runs the build of Alpine that reads the expressions of the templates with a parser of its
 * own (config/livewire.php, `csp_safe`), so that the Content-Security-Policy needs no 'unsafe-eval'.
 * A template therefore holds nothing longer than a property, a call or a comparison: everything
 * else is here, in a file the policy allows because it comes from this installation.
 *
 * A component reads what the server has to tell it from `data-*` attributes of its element — never
 * from text written into an expression.
 *
 * Alpine's magic properties belong to the moment an expression is evaluated: after an `await`, or
 * inside a timer, they may be gone. Each component therefore takes what it needs while it still
 * can — its element in `init()`, the Livewire component before the first `await`.
 */

/** What to show for a failed passkey ceremony: nothing when the person just closed the dialog. */
const passkeyError = (error) => (error?.constructor?.name === 'UserCancelledError' ? null : error?.message || String(error));

const passkeysSupported = () => Boolean(window.Passkeys?.isSupported());

/** The name a passkey gets until the person writes a better one: "Chrome on Mac". */
const defaultPasskeyName = () => {
    const agent = navigator.userAgent;

    const browser = [
        { pattern: /Edg|Edge/, name: 'Edge' },
        { pattern: /OPR|Opera|OPiOS/, name: 'Opera' },
        { pattern: /Firefox|FxiOS/, name: 'Firefox' },
        { pattern: /Chrome|CriOS/, name: 'Chrome' },
        { pattern: /Safari/, name: 'Safari' },
    ].find(({ pattern }) => pattern.test(agent))?.name;

    const system = [
        { pattern: /iPhone/, name: 'iPhone' },
        { pattern: /iPad|Macintosh(?=.*Mobile)/, name: 'iPad' },
        { pattern: /Android/, name: 'Android' },
        { pattern: /Mac/, name: 'Mac' },
        { pattern: /Windows/, name: 'Windows' },
    ].find(({ pattern }) => pattern.test(agent))?.name;

    return [browser, system].filter(Boolean).join(' on ') || '';
};

const components = {
    /**
     * "Sign in with a passkey", "Confirm with passkey", and the passkey as a second factor.
     * data-options-url, data-submit-url: the two addresses of the ceremony.
     */
    passkeyVerify: () => {
        let routes = {};

        return {
            supported: false,
            loading: false,
            error: null,

            init() {
                routes = { options: this.$el.dataset.optionsUrl, submit: this.$el.dataset.submitUrl };
                this.supported = passkeysSupported();

                window.addEventListener('passkeys:ready', () => (this.supported = passkeysSupported()), { once: true });
            },

            async verify() {
                this.loading = true;
                this.error = null;

                try {
                    const response = await window.Passkeys.verify({ routes });

                    window.Livewire.navigate(response.redirect || '/dashboard');
                } catch (error) {
                    this.error = passkeyError(error);
                } finally {
                    this.loading = false;
                }
            },
        };
    },

    /** Settings → Security: a new passkey, with a name. */
    passkeyRegistration: () => {
        let root = null;

        return {
            supported: false,
            showForm: false,
            name: '',
            loading: false,
            error: null,

            init() {
                root = this.$el;
                this.name = defaultPasskeyName();
                this.supported = passkeysSupported();

                window.addEventListener('passkeys:ready', () => (this.supported = passkeysSupported()), { once: true });
            },

            get unnamed() {
                return this.name.trim() === '';
            },

            open() {
                this.showForm = true;
                this.$nextTick(() => root?.querySelector('[data-passkey-name] input, input[data-passkey-name]')?.focus());
            },

            async register() {
                if (this.unnamed) {
                    return;
                }

                const wire = this.$wire;

                this.loading = true;
                this.error = null;

                try {
                    await window.Passkeys.register({ name: this.name });
                    this.name = '';
                    this.showForm = false;
                    await wire.loadPasskeys();
                } catch (error) {
                    this.error = passkeyError(error);
                } finally {
                    this.loading = false;
                }
            },

            cancel() {
                this.showForm = false;
                this.name = '';
                this.error = null;
            },
        };
    },

    /**
     * The second step with the authenticator app: the six digits, or a recovery code instead.
     * data-recovery: "1" when the page comes back with an error on the recovery code.
     */
    twoFactorChallenge: () => {
        let root = null;

        const focus = (selector) => root?.querySelector(selector)?.focus();

        return {
            showRecoveryInput: false,
            code: '',
            recovery_code: '',

            init() {
                root = this.$el;
                this.showRecoveryInput = root.dataset.recovery === '1';

                if (! this.showRecoveryInput) {
                    this.$nextTick(() => focus('[data-otp] input'));
                }
            },

            toggleInput() {
                this.showRecoveryInput = ! this.showRecoveryInput;
                this.code = '';
                this.recovery_code = '';

                const selector = this.showRecoveryInput ? 'input[name=recovery_code]' : '[data-otp] input';

                this.$nextTick(() => focus(selector));
            },
        };
    },

    /** Puts the cursor in the first field of the element as it appears. */
    focusFirstInput: () => ({
        init() {
            const root = this.$el;

            this.$nextTick(() => root.querySelector('input')?.focus());
        },
    }),

    /**
     * A button that copies a value. data-copy: what to copy — read at the click, because Livewire
     * may write it after the component has started (the setup key arrives with the dialog).
     */
    copyValue: () => {
        let root = null;

        return {
            copied: false,

            init() {
                root = this.$el;
            },

            async copy() {
                try {
                    await navigator.clipboard.writeText(root?.dataset.copy || '');
                    this.copied = true;
                    setTimeout(() => (this.copied = false), 1500);
                } catch {
                    console.warn('Could not copy to clipboard');
                }
            },
        };
    },

    /** Something shown or hidden by a button. data-open: "1" when it starts open. */
    disclosure: () => ({
        open: false,

        init() {
            this.open = this.$el.dataset.open === '1';
        },

        toggle() {
            this.open = ! this.open;
        },

        show() {
            this.open = true;
        },

        hide() {
            this.open = false;
        },
    }),

    /**
     * Administration → Updates, while an update is asked for or running: what it is doing, and a
     * reload when it is done. data-status-url, data-message, data-switching.
     */
    updateProgress: () => {
        let root = null;
        let timer = null;

        return {
            message: '',

            init() {
                root = this.$el;
                this.message = root.dataset.message || '';
                timer = setInterval(() => this.poll(), 3000);
            },

            destroy() {
                clearInterval(timer);
            },

            async poll() {
                const switching = root.dataset.switching || this.message;

                try {
                    const response = await fetch(root.dataset.statusUrl, { headers: { Accept: 'application/json' } });

                    if (! response.ok) {
                        this.message = switching;

                        return;
                    }

                    const status = await response.json();

                    if (! status.busy) {
                        window.location.reload();

                        return;
                    }

                    if (status.status === 'running' && status.message) {
                        this.message = status.message;
                    }
                } catch {
                    this.message = switching;
                }
            },
        };
    },
};

const register = (Alpine) => Object.entries(components).forEach(([name, component]) => Alpine.data(name, component));

// Livewire has defined Alpine by the time a module runs, and starts it only once the page is read.
if (window.Alpine) {
    register(window.Alpine);
} else {
    document.addEventListener('alpine:init', () => register(window.Alpine), { once: true });
}
