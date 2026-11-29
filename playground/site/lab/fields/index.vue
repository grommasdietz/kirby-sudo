<template>
  <k-lab-examples>
    <k-lab-example label="k-text-field">
      <k-text-field label="API key" name="apikey" value="playground-api-key" />
    </k-lab-example>
    <k-lab-example label="k-sudo-field">
      <k-sudo-field label="API key" name="apikey" />
    </k-lab-example>
    <k-lab-example label="k-sudo-field: strict field">
      <k-sudo-field label="Balance" name="balance" strict-field />
    </k-lab-example>
    <k-lab-example label="k-sudo-field: strict field in sudo mode">
      <k-sudo-field label="Balance" name="balance" strict strict-field />
    </k-lab-example>
    <k-lab-example label="k-sudo-field: collection">
      <k-sudo-field collection label="Contacts" name="contacts" />
    </k-lab-example>
  </k-lab-examples>
</template>

<script>
// The `sudo` field stands in for a protected field of a page, the site, a
// user or a file. The server sends it in place of the field, without value.
export default {};
</script>
