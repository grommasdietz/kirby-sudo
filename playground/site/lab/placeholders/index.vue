<template>
  <k-lab-examples>
    <k-lab-example label="k-sudo-locked">
      <k-sudo-locked />
    </k-lab-example>
    <k-lab-example label="k-sudo-locked: strict">
      <k-sudo-locked strict />
    </k-lab-example>
    <k-lab-example label="k-sudo-locked: inline">
      <k-sudo-locked inline text="Confirm it is you to see the balance." />
    </k-lab-example>

    <k-lab-example label="k-stats">
      <k-stats :reports="reports" />
    </k-lab-example>
    <k-lab-example label="k-sudo-locked-stats">
      <k-sudo-locked-stats :labels="reports.map((report) => report.label)" />
    </k-lab-example>

    <k-lab-example label="k-table">
      <k-table :columns="columns" :index="false" :rows="rows" />
    </k-lab-example>
    <k-lab-example label="k-sudo-locked-table">
      <k-sudo-locked-table :columns="columns" />
    </k-lab-example>

    <k-lab-example label="k-items">
      <k-items :items="items" />
    </k-lab-example>
    <k-lab-example label="k-sudo-locked-list">
      <k-sudo-locked-list />
    </k-lab-example>
  </k-lab-examples>
</template>

<script>
// Each Kirby Sudo placeholder next to the Kirby component it stands in for.
// The placeholders keep the labels and columns and drop every value.
export default {
  computed: {
    columns() {
      return {
        month: { label: "Month" },
        total: { label: "Total", align: "right" },
      };
    },
    items() {
      return [
        { text: "Invoice 2026-041", info: "€ 1,200", image: { icon: "file" } },
        { text: "Invoice 2026-042", info: "€ 860", image: { icon: "file" } },
      ];
    },
    reports() {
      return [
        { label: "Revenue by month", value: "€ 12,400", info: "+8 %" },
        { label: "Open invoices", value: "3" },
      ];
    },
    rows() {
      return [
        { month: "January", total: "€ 4,100" },
        { month: "February", total: "€ 3,900" },
      ];
    },
  },
};
</script>
