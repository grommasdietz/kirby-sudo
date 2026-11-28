<template>
  <component :is="view" v-bind="layout" :sudo-locked="true" />
</template>

<script>
export default {
  inheritAttrs: false,
  props: {
    layout: { type: Object, required: true },
    view: { type: String, required: true },
  },
};
</script>
