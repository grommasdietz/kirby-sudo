<template>
  <k-panel-inside class="k-sudo-outline-view">
    <k-header>{{ title ?? $t("grommasdietz.sudo.view.title") }}</k-header>

    <k-tabs v-if="tabs.length" :tab="tab" :tabs="tabs" theme="notice" />

    <template v-if="sections.length">
      <k-sudo-section
        v-for="section in sections"
        :key="section.label"
        :label="section.label"
        :strict="strict"
        :text="section.text"
      />
    </template>
    <k-sudo-locked v-else :strict="strict" />
  </k-panel-inside>
</template>

<script>
/**
 * The outline of a locked plugin view in `values` mode: its title, tabs
 * and section labels. Users find their way first and unlock where they need
 * the values. The server sends it in place of the plugin's own view, which
 * loads once sudo mode started.
 */
export default {
  inheritAttrs: false,

  props: {
    sections: { type: Array, default: () => [] },
    // Sudo mode is on, but the area needs a strict unlock.
    strict: Boolean,
    tab: String,
    tabs: { type: Array, default: () => [] },
    title: String,
  },
};
</script>
