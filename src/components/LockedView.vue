<template>
  <k-panel-inside class="k-sudo-view">
    <k-header>{{ title ?? $t("grommasdietz.sudo.view.title") }}</k-header>
    <k-empty class="k-sudo-view-empty" icon="lock">
      {{ $t(strict ? "grommasdietz.sudo.view.strict" : "grommasdietz.sudo.view.text") }}
    </k-empty>
  </k-panel-inside>
</template>

<script>
/**
 * Stands in for a protected view while the session is locked. The view
 * button in the header unlocks it, and the view reloads once unlocked.
 */
export default {
  inheritAttrs: false,

  props: {
    // Sudo mode is on, but the view needs a strict unlock.
    strict: Boolean,
    title: String,
  },
};
</script>
