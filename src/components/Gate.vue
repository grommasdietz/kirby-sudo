<template>
  <slot v-if="unlocked" />
  <k-sudo-locked v-else :inline="inline" :text="text" />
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
    text: String,
  },

  computed: {
    unlocked() {
      return sudo.unlocked;
    },
  },

  mounted() {
    sudo.load();
  },
};
</script>
