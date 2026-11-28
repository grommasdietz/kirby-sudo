import { usePanel } from "kirbyuse";
import DemoField from "./components/DemoField.vue";

// Initialize kirbyuse once so Panel helpers are available across components
const panel = usePanel();

panel.plugin("grommasdietz/plugin", {
  fields: {
    demo: DemoField,
  },
});
