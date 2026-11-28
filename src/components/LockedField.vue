<template>
  <k-field
    :help="strict ? $t('grommasdietz.sudo.field.strict') : undefined"
    :label="label"
    :name="name"
    class="k-sudo-field"
  >
    <template v-if="strictField || !headerUnlock" #options>
      <k-sudo-view-button size="xs" variant="filled" />
    </template>

    <k-empty v-if="collection" icon="lock">
      {{ $t("grommasdietz.sudo.locked") }}
    </k-empty>
    <k-input
      v-else
      :aria-label="label || name"
      :placeholder="$t('grommasdietz.sudo.locked')"
      disabled
      icon="lock"
      type="text"
    />
  </k-field>
</template>

<script>
export default {
  inheritAttrs: false,

  props: {
    collection: Boolean,
    label: [String, Boolean],
    name: String,
    strict: Boolean,
    strictField: Boolean,
  },

  computed: {
    headerUnlock() {
      return this.$panel.view.props.buttons?.some(
        (button) => button.component === "k-sudo-view-button" && button.props?.action === "unlock",
      );
    },
  },
};
</script>
