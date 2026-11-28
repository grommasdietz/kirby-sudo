import { h } from "vue";
import { state } from "./sudo.js";

export const MENU_ITEM = {
  component: "k-sudo-menu-button",
  key: "sudo",
  props: { id: "sudo" },
};

function isSudo(entry) {
  return (
    Boolean(entry) &&
    typeof entry === "object" &&
    (entry.key === "sudo" || entry.component === MENU_ITEM.component)
  );
}

function isLogout(entry) {
  return (
    Boolean(entry) &&
    typeof entry === "object" &&
    (entry.props?.id || entry.props?.link) === "logout"
  );
}

/**
 * Returns the Kirby menu items with the lock button above Log out. A menu
 * that already places the button, through the `panel.menu` option, stays
 * as it is.
 */
export function withMenuButton(items) {
  if (!Array.isArray(items) || state.menu === false || items.some(isSudo)) {
    return items;
  }

  const index = items.findIndex(isLogout);
  if (index === -1) return items;

  return [...items.slice(0, index), MENU_ITEM, ...items.slice(index)];
}

/**
 * Wraps Kirby's native menu and passes it the extended items. Kirby keeps
 * the menu state itself, so other plugins that wrap the menu the same way
 * chain with this one.
 */
export const menu = {
  install(app) {
    const Menu = app.component("k-panel-menu");
    if (!Menu) return;

    app.component("k-panel-menu", {
      inheritAttrs: false,
      render() {
        return h(
          Menu,
          { ...this.$attrs, items: withMenuButton(this.$attrs.items) },
          this.$slots,
        );
      },
    });
  },
};
