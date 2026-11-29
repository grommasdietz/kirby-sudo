// One view for every playground area. In `values` mode, it follows the
// plugin integration guide: the layout stays, Kirby Sudo's placeholders stand
// in for the values, and header buttons hide while locked. The routes
// section stays visible on purpose, so that the server's answers can be tried.
panel.plugin("playground/areas", {
  components: {
    "k-playground-area-view": {
      props: {
        about: String,
        area: String,
        columns: Object,
        labels: Array,
        rows: Array,
        secret: String,
        stats: Array,
        sudoLocked: Boolean,
        tab: String,
        tabs: { type: Array, default: () => [] },
      },
      // Read once, like plugin views that set up their state from the first props.
      data() {
        return { mounted: this.sudoLocked ? "locked" : "ready", response: null };
      },
      methods: {
        async request() {
          try {
            const data = await this.$panel.api.get(`playground/${this.area}`);
            this.response = `200 ${JSON.stringify(data)}`;
          } catch (error) {
            this.response = `${error.response?.status ?? "?"} ${error.message}`;
          }
        },
      },
      template: `
        <k-panel-inside
          :class="['k-playground-area-view', 'k-playground-' + area + '-view']"
          :data-state="sudoLocked ? 'locked' : 'ready'"
          :data-mounted="mounted"
        >
          <k-header>
            {{ $panel.view.title }}
            <template v-if="!sudoLocked" #buttons>
              <k-button
                icon="expand"
                size="sm"
                text="Details"
                variant="filled"
                @click="$panel.drawer.open(area + '/details')"
              />
            </template>
          </k-header>
          <k-tabs v-if="tabs.length" :tab="tab" :tabs="tabs" />

          <k-box class="k-playground-about" icon="info" style="margin-bottom: var(--spacing-8)" theme="info" :text="about" />

          <k-section label="Stats">
            <k-sudo-locked-stats v-if="sudoLocked" :labels="labels" />
            <k-stats v-else :reports="stats" />
          </k-section>

          <k-section label="Table">
            <k-sudo-locked-table v-if="sudoLocked" :columns="columns" />
            <k-table v-else :columns="columns" :index="false" :rows="rows" />
          </k-section>

          <k-section label="List">
            <k-sudo-locked-list v-if="sudoLocked" />
            <k-items v-else :items="[{ text: secret, image: { icon: 'lock' } }]" />
          </k-section>

          <k-section label="Secret">
            <k-sudo-locked v-if="sudoLocked" inline text="Confirm it is you to see the secret." />
            <p v-else :class="['k-playground-secret', 'k-playground-' + area + '-secret']">{{ secret }}</p>
          </k-section>

          <k-section class="k-playground-routes" label="Routes of the area">
            <k-button-group>
              <k-button icon="window" size="sm" text="Dialog" variant="filled" @click="$panel.dialog.open(area + '/details')" />
              <k-button icon="expand" size="sm" text="Drawer" variant="filled" @click="$panel.drawer.open(area + '/details')" />
              <k-button icon="dots" size="sm" text="Dropdown" variant="filled" @click="$refs.dropdown.toggle()" />
              <k-button icon="code" size="sm" text="API" variant="filled" @click="request" />
            </k-button-group>
            <k-dropdown ref="dropdown" :options="$dropdown(area)" />
            <p v-if="response" class="k-playground-response"><code>{{ response }}</code></p>
          </k-section>
        </k-panel-inside>
      `,
    },
  },
});
