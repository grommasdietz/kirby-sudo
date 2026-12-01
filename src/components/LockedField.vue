<template>
  <k-field
    :help="strict ? $t('grommasdietz.sudo.field.strict') : undefined"
    :label="label"
    :name="name"
    class="k-sudo-field"
  >
    <template v-if="!headerButton" #options>
      <k-sudo-view-button action="unlock" inline size="xs" variant="filled" />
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
import { buttons } from "../buttons.js";

/**
 * Stands in for a protected field. The view button in the header unlocks
 * it. A view without one, such as a custom view without Kirby's header,
 * gets an unlock button beside the label.
 */
export default {
  inheritAttrs: false,

  props: {
    collection: Boolean,
    label: [String, Boolean],
    name: String,
    // Sudo mode is on, but the field needs a strict unlock.
    strict: Boolean,
    strictField: Boolean,
  },

  computed: {
    headerButton() {
      return buttons.headers > 0;
    },
  },
};
</script>
