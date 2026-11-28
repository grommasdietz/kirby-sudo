<template>
  <k-panel-inside class="k-sudo-outline-view">
    <k-header>
      {{ title ?? $t("grommasdietz.sudo.view.title") }}
      <template v-if="showUnlock" #buttons>
        <k-sudo-view-button size="sm" variant="filled" />
      </template>
    </k-header>

    <k-tabs v-if="tabs.length" :tab="tab" :tabs="tabs" />
    <k-box v-if="strict || !sections.length" icon="lock" theme="info">
      {{ $t(strict ? "grommasdietz.sudo.view.strict" : "grommasdietz.sudo.view.text") }}
    </k-box>
    <k-items v-if="sections.length" :items="items" :link="false" layout="list" />
  </k-panel-inside>
</template>

<script>
export default {
  inheritAttrs: false,

  props: {
    sections: { type: Array, default: () => [] },
    showUnlock: Boolean,
    strict: Boolean,
    tab: String,
    tabs: { type: Array, default: () => [] },
    title: String,
  },

  computed: {
    items() {
      return this.sections.map((section) => ({
        text: section.label,
        info: section.text,
        image: { icon: "lock", alt: this.$t("grommasdietz.sudo.locked") },
      }));
    },
  },
};
</script>
