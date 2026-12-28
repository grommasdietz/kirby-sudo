<template>
  <k-button
    :badge="badge"
    :disabled="busy"
    :icon="busy ? 'loader' : unlocked ? 'lock' : 'unlock'"
    :text="unlocked ? $t('grommasdietz.sudo.lock') : $t('grommasdietz.sudo.unlock')"
    :theme="unlocked ? 'notice' : undefined"
    :title="title"
    class="k-sudo-menu-button"
    @click="toggle"
  />
</template>

<script>
import { duration, sudo } from "../sudo.js";

/**
 * The lock button in the Panel menu. It shows sudo mode of the session
 * only, whatever the current view needs. A strict view that still needs its
 * own unlock offers it in its header.
 */
export default {
  data() {
    return { busy: false };
  },

  computed: {
    unlocked() {
      return sudo.unlocked;
    },

    badge() {
      if (!this.unlocked) return null;

      const seconds = sudo.remaining;
      const minutes = Math.floor(seconds / 60);
      const rest = String(seconds % 60).padStart(2, "0");

      return { text: `${minutes}:${rest}`, theme: "notice" };
    },

    title() {
      if (!this.unlocked) return this.$t("grommasdietz.sudo.menu.locked");
      if (sudo.limited) return this.$t("grommasdietz.sudo.menu.limited");

      return this.$t("grommasdietz.sudo.menu.unlocked", {
        duration: duration(sudo.state.timeout),
      });
    },
  },

  mounted() {
    sudo.load();

    // Kirby's button only forwards aria attributes, so the listeners that
    // prepare a passkey challenge go on the element itself.
    this.$el?.addEventListener?.("pointerenter", this.prepare);
    this.$el?.addEventListener?.("focus", this.prepare);
  },

  beforeUnmount() {
    this.$el?.removeEventListener?.("pointerenter", this.prepare);
    this.$el?.removeEventListener?.("focus", this.prepare);
  },

  methods: {
    prepare() {
      sudo.prepare();
    },

    async toggle() {
      if (this.busy) return;

      this.busy = true;
      try {
        if (!sudo.ready) await sudo.load();
        if (this.unlocked) await sudo.lock();
        else await sudo.unlock();
      } finally {
        this.busy = false;
      }
    },
  },
};
</script>

<style>
/* Kirby's badge moves out by 40% of its width, which pushes the wide countdown
   to the edge of the menu. A fixed offset keeps it in line with short badges. */
.k-sudo-menu-button .k-button-badge {
  transform: translate(var(--spacing-1), -20%);
}
</style>
