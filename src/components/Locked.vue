<template>
  <div class="k-sudo-locked" :data-inline="inline">
    <k-icon type="lock" class="k-sudo-locked-icon" />
    <p class="k-sudo-locked-text">
      {{ text ?? $t("grommasdietz.sudo.view.text") }}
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
 * Emits `unlocked` once sudo mode started.
 */
export default {
  props: {
    inline: Boolean,
    text: String,
  },

  emits: ["unlocked"],

  data() {
    return { busy: false };
  },

  mounted() {
    sudo.load();

    const button = this.$refs.button?.$el;
    button?.addEventListener?.("pointerenter", sudo.prepare);
    button?.addEventListener?.("focus", sudo.prepare);
  },

  beforeUnmount() {
    const button = this.$refs.button?.$el;
    button?.removeEventListener?.("pointerenter", sudo.prepare);
    button?.removeEventListener?.("focus", sudo.prepare);
  },

  methods: {
    async unlock() {
      if (this.busy) return;

      this.busy = true;
      try {
        if (await sudo.unlock()) this.$emit("unlocked");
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
