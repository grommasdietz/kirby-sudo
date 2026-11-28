<template>
  <k-view-button
    v-bind="$attrs"
    :disabled="busy"
    :icon="busy ? 'loader' : icon"
    :text="text"
    :theme="theme"
    class="k-sudo-view-button"
    @click="run"
  />
</template>

<script>
import { sudo } from "../sudo.js";

/**
 * The `sudo` view button. The server only adds it while a field of the
 * view is locked, so it unlocks, also when only a strict unlock is missing.
 * With the menu button turned off, it locks instead. The view reloads once
 * sudo mode started or ended, which shows or hides the button.
 */
export default {
  inheritAttrs: false,

  props: {
    action: { type: String, default: "unlock" },
    icon: String,
    strict: Boolean,
    text: String,
    theme: String,
  },

  data() {
    return { busy: false };
  },

  mounted() {
    if (this.action !== "unlock") return;

    this.$el?.addEventListener?.("pointerenter", this.prepare);
    this.$el?.addEventListener?.("focus", this.prepare);
  },

  beforeUnmount() {
    this.$el?.removeEventListener?.("pointerenter", this.prepare);
    this.$el?.removeEventListener?.("focus", this.prepare);
  },

  methods: {
    prepare() {
      sudo.prepare({ force: true });
    },

    async run() {
      if (this.busy) return;

      this.busy = true;
      try {
        if (this.action === "lock") {
          await sudo.lock();
        } else {
          await sudo.unlock({ force: true });
        }
      } finally {
        this.busy = false;
      }
    },
  },
};
</script>
