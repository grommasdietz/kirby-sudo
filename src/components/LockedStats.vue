<template>
  <k-stats
    class="k-sudo-locked-stats"
    :aria-label="$t('grommasdietz.sudo.locked')"
    :reports="placeholders"
  />
</template>

<script>
export default {
  props: {
    labels: { type: Array, required: true },
  },
  computed: {
    placeholders() {
      return this.labels.map((label) => ({ label, value: "—", icon: "lock" }));
    },
  },
};
</script>
