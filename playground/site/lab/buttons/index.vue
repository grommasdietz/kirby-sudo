<template>
  <k-lab-examples>
    <k-lab-example label="k-view-button">
      <k-view-button icon="open" text="Open" />
    </k-lab-example>
    <k-lab-example label="k-sudo-view-button: unlock">
      <k-sudo-view-button action="unlock" />
    </k-lab-example>
    <k-lab-example label="k-sudo-view-button: lock">
      <k-sudo-view-button action="lock" />
    </k-lab-example>
    <k-lab-example label="k-sudo-menu-button">
      <k-sudo-menu-button />
    </k-lab-example>

    <k-lab-example label="k-sudo-dialog">
      <k-button icon="unlock" text="Unlock" variant="filled" @click="$sudo.unlock({ force: true })" />
    </k-lab-example>
    <k-lab-example label="k-sudo-dialog: password">
      <k-button icon="key" text="Open" variant="filled" @click="$panel.dialog.open({ component: 'k-sudo-dialog', props: { method: 'password', prompt: false } })" />
    </k-lab-example>
    <k-lab-example label="k-sudo-drawer">
      <k-button icon="expand" text="Open" variant="filled" @click="$panel.drawer.open({ component: 'k-sudo-drawer', props: { retry: { drawer: 'archive/details' } } })" />
    </k-lab-example>
  </k-lab-examples>
</template>

<script>
// The buttons, the unlock dialog and the locked drawer use the session of
// the Lab: unlocking here unlocks the Panel, and the menu shows the countdown.
// The Lab view needs no sudo mode, so the view buttons name their action.
// Without one, a view button follows the current view and shows nothing here.
export default {};
</script>
