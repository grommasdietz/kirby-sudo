<template>
  <k-field v-bind="$props" class="k-demo-field">
    <p>{{ message }}</p>
  </k-field>
</template>

<script>
export default {
  props: {
    label: String,
    message: String,
  },
};
</script>

<style>
.k-demo-field p {
  color: var(--color-text);
}
</style>
