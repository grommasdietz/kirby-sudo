<template>
  <div class="k-sudo-locked" :data-inline="inline">
    <k-icon type="lock" class="k-sudo-locked-icon" />
    <p class="k-sudo-locked-text">
      {{ text ?? $t(strict ? "grommasdietz.sudo.view.strict" : "grommasdietz.sudo.view.text") }}
    </p>
    <k-button
      ref="button"
      :disabled="busy"
      :icon="busy ? 'loader' : 'unlock'"
      :text="$t('grommasdietz.sudo.unlock')"
      :size="inline ? 'xs' : 'sm'"
      class="k-sudo-locked-button"
      variant="filled"
      @click="unlock"
    />
  </div>
</template>

<script>
import { sudo } from "../sudo.js";

/**
 * Placeholder for protected content with an unlock button.
 * Emits `unlocked` once sudo mode started and the content may show.
 *
 * The verification is for `path`, by default the current view, so that it
 * also unlocks the strict scope of what is locked. In sudo mode, it asks
 * the server whether only a strict unlock is missing.
 */
export default {
  props: {
    inline: Boolean,
    // The Panel path to unlock, by default the current view.
    path: String,
    // Sudo mode is on, but a strict unlock is missing.
    strict: Boolean,
    text: String,
  },

  emits: ["unlocked"],

  data() {
    return { busy: false };
  },

  mounted() {
    sudo.load();

    const button = this.$refs.button?.$el;
    button?.addEventListener?.("pointerenter", this.prepare);
    button?.addEventListener?.("focus", this.prepare);
  },

  beforeUnmount() {
    const button = this.$refs.button?.$el;
    button?.removeEventListener?.("pointerenter", this.prepare);
    button?.removeEventListener?.("focus", this.prepare);
  },

  methods: {
    options() {
      return { path: this.path ?? this.$panel.view.path, force: true };
    },

    prepare() {
      sudo.prepare(this.options());
    },

    async unlock() {
      if (this.busy) return;

      this.busy = true;
      try {
        if (await sudo.unlock(this.options())) this.$emit("unlocked");
      } finally {
        this.busy = false;
      }
    },
  },
};
</script>

<style>
.k-sudo-locked {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: var(--spacing-3);
  padding: var(--spacing-12) var(--spacing-6);
  border: 1px dashed var(--color-border);
  border-radius: var(--rounded);
  color: var(--color-text-dimmed);
  text-align: center;
}

.k-sudo-locked[data-inline="true"] {
  flex-direction: row;
  justify-content: flex-start;
  padding: var(--spacing-2) var(--spacing-3);
  min-height: var(--input-height);
  text-align: start;
}

.k-sudo-locked-text {
  max-width: 30rem;
}

.k-sudo-locked[data-inline="true"] .k-sudo-locked-text {
  flex-grow: 1;
  max-width: none;
  font-size: var(--text-sm);
}
</style>
