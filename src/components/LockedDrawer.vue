<template>
  <k-drawer
    v-bind="$props"
    :title="$t('grommasdietz.sudo.view.title')"
    class="k-sudo-drawer"
    icon="lock"
    @cancel="$emit('cancel')"
    @crumb="$emit('crumb', $event)"
    @submit="$emit('cancel')"
    @tab="$emit('tab', $event)"
  >
    <k-sudo-locked @unlocked="reopen" />
  </k-drawer>
</template>

<script>
/**
 * Stands in for a protected drawer while the session is locked
 * and opens the drawer again once sudo mode started.
 */
export default {
  mixins: ["drawer"],

  props: {
    retry: Object,
  },

  emits: ["cancel", "crumb", "input", "submit", "tab"],

  methods: {
    async reopen() {
      // A reloading view would close the drawer before it is done.
      await this.$sudo.refreshed();

      if (typeof this.retry?.drawer === "string") {
        this.$panel.drawer.open(this.retry.drawer);
      } else {
        this.$panel.drawer.close();
      }
    },
  },
};
</script>
