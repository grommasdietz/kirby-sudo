panel.plugin("playground/reports", {
  components: {
    "k-playground-reports-view": {
      props: { secret: String, tab: String, tabs: Array },
      template: `
        <k-panel-inside class="k-playground-reports-view">
          <k-header>Reports</k-header>
          <k-tabs :tab="tab" :tabs="tabs" />
          <k-section label="Values">
            <p class="k-playground-reports-secret">{{ secret }}</p>
          </k-section>
        </k-panel-inside>
      `,
    },
  },
});
