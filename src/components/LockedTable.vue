<template>
  <k-table
    class="k-sudo-locked-table"
    :aria-label="$t('grommasdietz.sudo.locked')"
    :columns="headers"
    :empty="$t('grommasdietz.sudo.dataLocked')"
    :index="false"
    :rows="[]"
  />
</template>

<script>
export default {
  props: {
    columns: { type: Object, required: true },
  },
  computed: {
    headers() {
      return Object.fromEntries(Object.entries(this.columns).map(([key, column]) => [
        key,
        {
          label: column.label,
          width: column.width,
          align: column.align,
          mobile: column.mobile,
          type: "text",
        },
      ]));
    },
  },
};
</script>
