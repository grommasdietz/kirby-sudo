<template>
  <k-dialog
    v-bind="$attrs"
    :visible="visible"
    :cancel-button="true"
    :submit-button="submitButton"
    size="small"
    class="k-sudo-dialog"
    :data-method="current"
    @cancel="cancel"
    @close="cancel"
    @submit="submit"
  >
    <k-text v-if="strict" class="k-sudo-dialog-hint">
      {{ $t("grommasdietz.sudo.view.strict") }}
    </k-text>

    <k-box
      v-if="message"
      class="k-sudo-dialog-error"
      icon="alert"
      role="alert"
      theme="negative"
      :text="message"
    />

    <k-box
      v-if="ready && usable.length === 0 && !message"
      icon="alert"
      theme="notice"
      :text="$t('grommasdietz.sudo.noMethods')"
    />

    <k-text v-else-if="current === 'webauthn'" class="k-sudo-dialog-hint">
      {{ $t("grommasdietz.sudo.passkey.text") }}
    </k-text>

    <k-fieldset
      v-else-if="current"
      ref="form"
      :key="current"
      :disabled="busy"
      :fields="fields"
      :value="{ secret }"
      @input="secret = $event.secret ?? ''"
    />

    <div v-if="alternatives.length" class="k-sudo-dialog-methods">
      <k-button
        v-for="option in alternatives"
        :key="option"
        :disabled="busy"
        :icon="methodIcon(option)"
        :text="methodText(option)"
        size="xs"
        variant="filled"
        @click="choose(option)"
      />
    </div>
  </k-dialog>
</template>

<script>
import { retryPath, settled, sudo } from "../sudo.js";
import {
  passkeyCancelled,
  passkeysSupported,
  requestPasskeyAssertion,
} from "../webauthn.js";

const icons = {
  webauthn: "fingerprint",
  totp: "qr-code",
  email: "email",
  password: "key",
};

// The Panel mounts an open dialog again when the view below it changes, as
// it does while the view reloads after the unlock. The IDs of Kirby dialogs
// that already unlocked keep such a copy from verifying or reloading again.
const done = new Set();

/**
 * Verifies the user with one of their own Kirby credentials.
 * Opens again what was locked, if any, once sudo mode started.
 */
export default {
  inheritAttrs: false,

  props: {
    error: String,
    // The method to start with.
    method: String,
    // The Panel path to unlock, by default what `retry` opens or the view.
    path: String,
    // Ask for the passkey right away when it is the first method.
    prompt: { type: Boolean, default: true },
    // What to open again after unlocking: { dialog } or { drawer }.
    retry: Object,
    // Sudo mode is on, but the path needs a strict unlock.
    strict: Boolean,
    visible: Boolean,
  },

  // Declaring Kirby's dialog events keeps the Panel's own submit listener off
  // k-dialog, so the dialog only closes once the server confirmed the unlock.
  emits: ["cancel", "close", "input", "submit", "success"],

  data() {
    return {
      busy: false,
      current: null,
      message: this.error ?? "",
      publicKey: null,
      ready: sudo.ready,
      secret: "",
      settled: false,
    };
  },

  computed: {
    usable() {
      return sudo.methods;
    },

    alternatives() {
      return this.usable.filter((option) => option !== this.current);
    },

    // The strict scopes of this path are unlocked with the verification.
    target() {
      return this.path ?? retryPath(this.retry) ?? this.$panel.view.path ?? "";
    },

    fields() {
      if (this.current === "password") {
        return {
          secret: {
            autocomplete: "current-password",
            autofocus: true,
            // Verifies an existing password, whatever rules it was set with.
            counter: false,
            minlength: 0,
            label: this.$t("grommasdietz.sudo.label.password"),
            required: true,
            type: "password",
          },
        };
      }

      const known = ["totp", "email"].includes(this.current);

      return {
        secret: {
          autocomplete: "one-time-code",
          autofocus: true,
          counter: false,
          icon: icons[this.current] ?? "key",
          label: this.$t(
            `grommasdietz.sudo.label.${known ? this.current : "code"}`,
          ),
          required: true,
          spellcheck: false,
          type: "text",
        },
      };
    },

    submitButton() {
      const passkey = this.current === "webauthn";

      return {
        disabled:
          this.busy || !this.current || (passkey && !this.publicKey),
        icon: this.busy ? "loader" : passkey ? "fingerprint" : "unlock",
        text: this.$t(
          passkey
            ? "grommasdietz.sudo.unlockWithPasskey"
            : "grommasdietz.sudo.unlock",
        ),
      };
    },
  },

  watch: {
    error(value) {
      this.message = value ?? "";
    },
  },

  async mounted() {
    if (done.has(this.dialogId())) return;

    await sudo.load();
    this.ready = true;

    // In sudo mode, only a missing strict unlock needs a verification.
    if (sudo.unlocked && (await this.allowed())) {
      this.success();
      return;
    }

    const first = this.usable.includes(this.method)
      ? this.method
      : this.usable[0];

    if (!first) {
      if (sudo.state.methods.includes("webauthn") && !passkeysSupported()) {
        this.message = this.$t("grommasdietz.sudo.passkey.unsupported");
      }
      return;
    }

    await this.choose(first, { keepError: true });

    // The click that opened the dialog may still allow the browser prompt.
    if (first === "webauthn" && this.prompt && this.publicKey) {
      this.submit({ quiet: true });
    }
  },

  beforeUnmount() {
    this.finish(false);
  },

  methods: {
    async allowed() {
      try {
        const state = await this.$api.get("sudo", { path: this.target });
        sudo.apply(state, { unlocked: state?.allowed === true });
        return state?.allowed === true;
      } catch {
        return false;
      }
    },

    methodIcon(option) {
      return icons[option] ?? "key";
    },

    methodText(option) {
      const key = `grommasdietz.sudo.method.${option}`;
      const text = this.$t(key);

      return text === key ? this.$t("grommasdietz.sudo.method.other") : text;
    },

    focusAction() {
      this.$nextTick(() => {
        if (this.current === "webauthn") {
          this.$el
            ?.querySelector?.('.k-dialog-footer button[type="submit"]')
            ?.focus();
          return;
        }

        this.$refs.form?.focus?.("secret");
      });
    },

    async choose(option, { keepError = false } = {}) {
      this.current = option;
      this.publicKey = null;
      this.secret = "";
      if (!keepError) this.message = "";

      // A password needs no challenge.
      if (option === "password") {
        this.focusAction();
        return;
      }

      this.busy = true;

      try {
        const data = await sudo.challenge(option, this.target);

        // Another tab of this session unlocked meanwhile.
        if (settled(data)) {
          sudo.apply(data.state, { unlocked: true });
          this.success();
          return;
        }

        this.publicKey = data?.challenge?.publicKey ?? null;
      } catch (error) {
        this.message = this.errorText(error);
      } finally {
        this.busy = false;
        this.focusAction();
      }
    },

    async submit({ quiet = false } = {}) {
      if (this.busy || !this.current) return;

      let input = this.secret;

      if (this.current === "webauthn") {
        if (!this.publicKey) return;

        this.busy = true;
        try {
          input = await requestPasskeyAssertion(this.publicKey);
        } catch (error) {
          this.busy = false;

          // A dismissed or refused prompt keeps the challenge for the button.
          if (!passkeyCancelled(error) && !quiet) {
            this.message =
              error?.name === "SecurityError"
                ? this.$t("error.login.webauthn.security")
                : error?.message || this.$t("error.grommasdietz.sudo.failed");
          }

          this.focusAction();
          return;
        }
      } else if (String(input).trim() === "") {
        this.$refs.form?.focus?.("secret");
        return;
      }

      this.busy = true;
      this.message = "";

      try {
        const state = await this.$api.post("sudo/unlock", {
          method: this.current,
          input,
          path: this.target,
        });
        sudo.apply(state, { unlocked: true });
        this.success();
      } catch (error) {
        this.message = this.errorText(error);
        this.busy = false;

        const key = error?.response?.json?.key;

        // Passkey nonces are single-use, and an expired code needs a new one.
        if (
          this.current === "webauthn" ||
          key === "error.grommasdietz.sudo.expired"
        ) {
          await this.choose(this.current, { keepError: true });
          return;
        }

        this.secret = "";
        this.focusAction();
      }
    },

    async success() {
      this.finish(true);

      // A reloading view would close what opens before it is done.
      await sudo.refreshed();

      if (typeof this.retry?.dialog === "string") {
        this.$panel.dialog.open(this.retry.dialog);
        return;
      }

      this.$panel.dialog.close();

      if (typeof this.retry?.drawer === "string") {
        this.$panel.drawer.open(this.retry.drawer);
      }
    },

    cancel() {
      this.finish(false);
      this.$panel.dialog.close();
    },

    finish(result) {
      if (this.settled) return;
      this.settled = true;

      // A copy mounted after a closed or remounted dialog sets itself up anew.
      const id = this.dialogId();
      if (result && id) done.add(id);

      sudo.settle(result);
    },

    /** The ID of Kirby's dialog state while it shows this dialog. */
    dialogId() {
      const dialog = this.$panel.dialog;
      return dialog?.component === "k-sudo-dialog" ? dialog.id : null;
    },

    errorText(error) {
      return (
        error?.response?.json?.message ||
        error?.message ||
        this.$t("error.grommasdietz.sudo.failed")
      );
    },
  },
};
</script>

<style>
.k-sudo-dialog .k-dialog-body {
  display: grid;
  gap: var(--spacing-4);
}

.k-sudo-dialog-hint {
  color: var(--color-text-dimmed);
}

.k-sudo-dialog-methods {
  display: flex;
  flex-wrap: wrap;
  gap: var(--spacing-2);
}
</style>
