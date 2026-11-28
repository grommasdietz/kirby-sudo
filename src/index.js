import { usePanel } from "kirbyuse";
import Gate from "./components/Gate.vue";
import Locked from "./components/Locked.vue";
import LockedDrawer from "./components/LockedDrawer.vue";
import LockedField from "./components/LockedField.vue";
import LockedView from "./components/LockedView.vue";
import MenuButton from "./components/MenuButton.vue";
import UnlockDialog from "./components/UnlockDialog.vue";
import { menu } from "./menu.js";
import { sudo } from "./sudo.js";

const panel = usePanel();

panel.plugin("grommasdietz/sudo", {
  components: {
    "k-sudo-dialog": UnlockDialog,
    "k-sudo-drawer": LockedDrawer,
    "k-sudo-gate": Gate,
    "k-sudo-locked": Locked,
    "k-sudo-menu-button": MenuButton,
    "k-sudo-view": LockedView,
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
