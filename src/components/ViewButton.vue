<template>
  <k-view-button
    v-if="visible"
    v-bind="$attrs"
    :disabled="busy"
    :icon="busy ? 'loader' : (icon ?? current)"
    :text="text ?? $t('grommasdietz.sudo.' + current)"
    :theme="theme ?? (current === 'lock' ? 'notice' : undefined)"
    :title="title"
    class="k-sudo-view-button"
    @click="run"
  />
</template>

<script>
import { buttons } from "../buttons.js";
import { duration, sudo } from "../sudo.js";

/**
 * The header button of a view that needs sudo mode.
 *
 * Without `action`, it follows the current view: Unlock while the view is
 * locked, also when only its strict unlock is missing. Once a strict view is
 * open, Lock ends only the view's own unlock. Other views hide the button
 * once open and leave locking to the menu button, unless the site turned
 * that off. On a view that needs no sudo mode, it shows nothing.
 *
 * With `action="unlock"` or `action="lock"`, it always does the same.
 */
export default {
  inheritAttrs: false,

  props: {
    action: String,
    // Kirby Sudo added it to the header, and it steps back for a placed one.
    automatic: Boolean,
    icon: String,
    // Stands in for the header button, such as beside a locked field.
    inline: Boolean,
    // With a fixed `action`, whether a strict unlock is missing.
    strict: Boolean,
    text: String,
    theme: String,
  },

  data() {
    return { busy: false, counted: false, element: null };
  },

  computed: {
    props() {
      return this.$panel.view?.props ?? {};
    },

    /** The strict scopes of the view, which the server names. */
    scopes() {
      const scopes = this.props.sudoScopes;
      return Array.isArray(scopes) ? scopes.filter((scope) => typeof scope === "string") : [];
    },

    /** The server sent the locked view. */
    viewLocked() {
      return this.$panel.view?.component === "k-sudo-view" || this.props.sudoLocked === true;
    },

    locked() {
      if (this.viewLocked) return true;
      return !sudo.unlocked || this.scopes.some((scope) => !sudo.allows(scope));
    },

    current() {
      return this.action ?? (this.locked ? "unlock" : "lock");
    },

    isStrict() {
      return this.action ? this.strict : this.scopes.length > 0;
    },

    /** Whether the view has this button, also before it can tell its state. */
    present() {
      if (this.action) return true;
      if (this.props.sudo !== true) return false;
      return !this.automatic || buttons.placed === 0;
    },

    visible() {
      if (!this.present) return false;
      if (this.action) return true;

      // Before the session state has loaded, only a locked view is certain.
      if (!this.viewLocked && !sudo.ready) return false;

      // Once open, a view without a strict scope leaves locking to the menu
      // button, so that its Lock never locks the whole session by accident.
      return this.locked || this.isStrict || !sudo.state.menu;
    },

    title() {
      if (this.current === "unlock") {
        return this.$t(
          this.isStrict && sudo.unlocked ? "grommasdietz.sudo.view.strict" : "grommasdietz.sudo.view.text",
        );
      }

      if (this.isStrict && !this.action) {
        return this.$t("grommasdietz.sudo.view.lock");
      }

      if (sudo.limited) return this.$t("grommasdietz.sudo.menu.limited");

      return this.$t("grommasdietz.sudo.menu.unlocked", {
        duration: duration(sudo.state.timeout),
      });
    },
  },

  watch: {
    present: {
      handler(present) {
        this.count(present && !this.inline);
      },
      immediate: true,
    },
  },

  created() {
    if (!this.automatic && !this.inline) buttons.placed++;
  },

  mounted() {
    sudo.load();
    this.bind();
  },

  updated() {
    this.bind();
  },

  beforeUnmount() {
    if (!this.automatic && !this.inline) buttons.placed--;
    this.count(false);
    this.bind(true);
  },

  methods: {
    /** Tracks whether the view has this header button. */
    count(present) {
      if (present === this.counted) return;
      this.counted = present;
      buttons.headers += present ? 1 : -1;
    },

    /**
     * Kirby's button only forwards aria attributes, so the listeners that
     * prepare a passkey challenge go on the element itself. It changes when
     * the button shows or hides.
     */
    bind(release = false) {
      const element = release || !(this.$el instanceof Element) ? null : this.$el;
      if (element === this.element) return;

      this.element?.removeEventListener("pointerenter", this.prepare);
      this.element?.removeEventListener("focusin", this.prepare);
      element?.addEventListener("pointerenter", this.prepare);
      element?.addEventListener("focusin", this.prepare);
      this.element = element;
    },

    prepare() {
      if (this.current === "unlock") sudo.prepare({ force: true });
    },

    async run() {
      if (this.busy) return;

      this.busy = true;
      try {
        if (this.current === "unlock") {
          await sudo.unlock({ force: true });
        } else if (this.isStrict && !this.action) {
          await sudo.lock({ path: this.$panel.view.path });
        } else {
          await sudo.lock();
        }
      } finally {
        this.busy = false;
      }
    },
  },
};
</script>
