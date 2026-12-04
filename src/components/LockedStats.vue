<template>
  <k-stats
    class="k-sudo-locked-stats"
    :aria-label="$t('grommasdietz.sudo.locked')"
    :reports="placeholders"
    :size="size"
  />
</template>

<script>
/**
 * Stands in for `k-stats` while locked. It takes the same `reports`, `size`
 * and class, so the grid keeps its columns. Each report keeps its place and
 * label with a lock icon. Values, info, themes, icons and actions are dropped.
 * `labels` is the short form for reports that only have a label.
 */
export default {
  props: {
    labels: Array,
    reports: Array,
    size: String,
  },
  computed: {
    placeholders() {
      const labels = this.reports?.map((report) => report?.label) ?? this.labels ?? [];

      return labels.map((label) => ({ label, icon: "lock" }));
    },
  },
};
</script>
