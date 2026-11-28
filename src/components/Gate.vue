<template>
  <slot v-if="unlocked" />
  <k-sudo-locked v-else :inline="inline" :strict="strict" :text="text" />
</template>

<script>
import { sudo } from "../sudo.js";

/**
 * Shows its content only in sudo mode, otherwise an unlock placeholder.
 * This is presentation only: the server must keep protected data back,
 * for example with `Sudo::ensure()` in the route that returns it.
 */
export default {
  props: {
    inline: Boolean,
    // A strict scope that the content also needs, such as `area:banking`.
    scope: String,
    text: String,
  },

  computed: {
    unlocked() {
      return sudo.allows(this.scope);
    },

    strict() {
      return Boolean(this.scope) && sudo.unlocked;
    },
  },

  mounted() {
    sudo.load();
  },
};
</script>
