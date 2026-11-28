<template>
  <k-section :label="label" class="k-sudo-section">
    <k-sudo-locked
      :path="path"
      :strict="strict"
      :text="
        text ??
        $t(strict ? 'grommasdietz.sudo.section.strict' : 'grommasdietz.sudo.section.text')
      "
      inline
    />
  </k-section>
</template>

<script>
/**
 * Stands in for a section of protected values in a plugin view that keeps
 * its structure while locked: the section's label and an unlock button,
 * but none of its content. Like `k-sudo-gate`, this is presentation only.
 */
export default {
  props: {
    label: String,
    // The Panel path to unlock, by default the current view.
    path: String,
    // Sudo mode is on, but the section needs a strict unlock.
    strict: Boolean,
    text: String,
  },
};
</script>
