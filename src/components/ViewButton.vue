<template>
  <k-view-button
    v-bind="$attrs"
    :disabled="busy"
    :icon="busy ? 'loader' : (icon ?? action)"
    :text="text ?? $t('grommasdietz.sudo.' + action)"
    :theme="theme"
    class="k-sudo-view-button"
    @click="run"
  />
</template>

<script>
import { sudo } from "../sudo.js";

/**
 * The header action for views with protected fields, and for plugin views
 * when the site turns the menu button off.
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
    this.$el?.addEventListener?.("focusin", this.prepare);
  },

  beforeUnmount() {
    this.$el?.removeEventListener?.("pointerenter", this.prepare);
    this.$el?.removeEventListener?.("focusin", this.prepare);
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
