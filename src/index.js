import { usePanel } from "kirbyuse";
import AreaLayout from "./components/AreaLayout.vue";
import Gate from "./components/Gate.vue";
import Locked from "./components/Locked.vue";
import LockedDrawer from "./components/LockedDrawer.vue";
import LockedField from "./components/LockedField.vue";
import LockedList from "./components/LockedList.vue";
import LockedSection from "./components/LockedSection.vue";
import LockedStats from "./components/LockedStats.vue";
import LockedTable from "./components/LockedTable.vue";
import LockedView from "./components/LockedView.vue";
import MenuButton from "./components/MenuButton.vue";
import OutlineView from "./components/OutlineView.vue";
import UnlockDialog from "./components/UnlockDialog.vue";
import ViewButton from "./components/ViewButton.vue";
import { menu } from "./menu.js";
import { sudo } from "./sudo.js";

const panel = usePanel();

panel.plugin("grommasdietz/sudo", {
  components: {
    "k-sudo-area-layout": AreaLayout,
    "k-sudo-dialog": UnlockDialog,
    "k-sudo-drawer": LockedDrawer,
    "k-sudo-gate": Gate,
    "k-sudo-locked": Locked,
    "k-sudo-locked-list": LockedList,
    "k-sudo-locked-stats": LockedStats,
    "k-sudo-locked-table": LockedTable,
    "k-sudo-menu-button": MenuButton,
    "k-sudo-outline-view": OutlineView,
    "k-sudo-section": LockedSection,
    "k-sudo-view": LockedView,
    "k-sudo-view-button": ViewButton,
  },
  fields: {
    sudo: LockedField,
  },
  // Other plugins reach sudo mode through `this.$sudo` or
  // `panel.plugins.thirdParty.sudo`.
  thirdParty: {
    sudo,
  },
  use: [
    menu,
    {
      install(app) {
        app.config.globalProperties.$sudo = sudo;
      },
    },
  ],
  created(app) {
    if (app.$panel?.user?.id) sudo.load();
  },
});
