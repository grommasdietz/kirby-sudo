<template>
  <k-panel-inside class="k-sudo-view">
    <k-header>{{ title ?? $t("grommasdietz.sudo.view.title") }}</k-header>
    <k-sudo-locked />
  </k-panel-inside>
</template>

<script>
/**
 * Stands in for a protected view while the session is locked.
 * The view reloads once sudo mode started.
 */
export default {
  inheritAttrs: false,

  props: {
    title: String,
  },
};
</script>
