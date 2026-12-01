import { h } from "vue";
import { placedByServer } from "./buttons.js";

/**
 * Wraps Kirby's view header. A view that needs sudo mode gets the view
 * button first among its header buttons, unless the server placed it among
 * Kirby's view buttons already. Plugin views therefore show it without
 * changes, also while they hide their own buttons. Kirby keeps the header
 * itself, so other plugins that wrap it the same way chain with this one.
 */
export const header = {
  install(app) {
    const Header = app.component("k-header");
    if (!Header) return;

    app.component("k-header", {
      inheritAttrs: false,
      render() {
        const view = this.$panel?.view;
        const slots = { ...this.$slots };

        if (view?.props?.sudo === true && !placedByServer(view)) {
          const own = this.$slots.buttons;
          slots.buttons = () => [
            h(app.component("k-sudo-view-button"), { automatic: true }),
            ...(own?.() ?? []),
          ];
        }

        return h(Header, this.$attrs, slots);
      },
    });
  },
};
