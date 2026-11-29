panel.plugin("playground/reports", {
  components: {
    "k-playground-reports-view": {
      props: { secret: String, sudoLocked: Boolean, tab: String, tabs: Array },
      computed: {
        labels() {
          return this.tab === "costs" ? ["Costs by month"] : ["Revenue by month", "Open invoices"];
        },
      },
      template: `
        <k-panel-inside class="k-playground-reports-view" :data-state="sudoLocked ? 'locked' : 'ready'">
          <k-header>Reports</k-header>
          <k-tabs :tab="tab" :tabs="tabs" />
          <k-section label="Values">
            <k-sudo-locked-stats v-if="sudoLocked" :labels="labels" />
            <k-sudo-locked-table v-if="sudoLocked" :columns="{ month: { label: 'Month' }, total: { label: 'Total' } }" />
            <k-sudo-locked-list v-if="sudoLocked" />
            <p v-if="!sudoLocked" class="k-playground-reports-secret">{{ secret }}</p>
          </k-section>
        </k-panel-inside>
      `,
    },
  },
});
