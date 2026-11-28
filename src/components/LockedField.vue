<template>
  <k-field :label="label" :name="name" class="k-sudo-field">
    <k-sudo-locked :text="$t('grommasdietz.sudo.field.text')" inline />
  </k-field>
</template>

<script>
/**
 * Stands in for a field with `sudo: true` while the session is locked.
 * It has no value and is never submitted. The view reloads with the
 * real field once sudo mode started.
 */
export default {
  inheritAttrs: false,

  props: {
    label: String,
    name: String,
  },
};
</script>
