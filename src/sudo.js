// Sudo mode in the Panel.
//
// The server is the authority: it answers protected requests only while the
// session holds a grant. This store mirrors the grant for the menu button,
// the locked placeholders and other plugins, extends it after activity,
// shares it with other tabs of the browser and reloads what depends on it
// when it starts or ends.

import { effectScope, reactive, watch } from "vue";
import {
  passkeyCancelled,
  passkeysSupported,
  requestPasskeyAssertion,
} from "./webauthn.js";

const CHANNEL = "grommasdietz.sudo";
const ACTIVITY = ["pointerdown", "keydown", "wheel", "touchstart"];
// Activity that has not reached the server yet is sent this long before
// the server grant would end.
const FLUSH_BEFORE = 10_000;
// A notice announces the lock this long before inactivity ends sudo mode, and
// earlier when activity cannot prevent it, so that there is time to finish.
const WARN_BEFORE = 30_000;
const WARN_BEFORE_LIMIT = 60_000;
// A click has landed this long after the pointer was released.
const CLICK = 300;
// Components of Kirby Sudo itself, which stay open when sudo mode ends.
const OWN = ["k-sudo-dialog", "k-sudo-drawer"];
// A passkey challenge that is prepared on hover or focus stays usable this long.
const PREPARED_FOR = 60_000;

export const state = reactive({
  ready: false,
  // When the server grant ends, in milliseconds.
  expiresAt: 0,
  // When it ends whatever the activity, or 0 without a `duration` option.
  endsAt: 0,
  // The last activity that has not been sent to the server.
  activityAt: 0,
  now: Date.now(),
  timeout: 300,
  methods: [],
  menu: true,
  // Strict scopes that the session holds, such as `area:banking`.
  scopes: [],
});

let channel = null;
let dialog = null;
let lastTouch = 0;
let listening = false;
let loading = null;
let prepared = null;
let dismissedPasskeyPath = null;
// A dialog moves when its notice goes, so the notice waits for a click to land.
let pressed = false;
let releasedAt = 0;
let ticker = null;
let touching = null;
// The notice before a lock, once it is due: its message, the Panel context it
// was shown in, whether another notice covers it and whether the user closed it.
let warning = null;

const panel = () => window.panel;

function deadline() {
  if (state.expiresAt <= state.now) return state.expiresAt;

  // Activity resets the countdown at once. The server follows on the next touch.
  const pending =
    state.activityAt > lastTouch
      ? state.activityAt + state.timeout * 1000
      : 0;

  const end = Math.max(state.expiresAt, pending);

  return state.endsAt > 0 ? Math.min(end, state.endsAt) : end;
}

/** Whether the grant already lasts as long as the `duration` option allows. */
function limited() {
  return state.endsAt > 0 && state.expiresAt >= state.endsAt;
}

function usable() {
  return state.methods.filter(
    (method) => method !== "webauthn" || passkeysSupported(),
  );
}

export function duration(seconds) {
  const locale = panel()?.translation?.code || undefined;
  const minutes = seconds >= 60 && seconds % 60 === 0;

  try {
    return new Intl.NumberFormat(locale, {
      style: "unit",
      unit: minutes ? "minute" : "second",
      unitDisplay: "long",
    }).format(minutes ? seconds / 60 : seconds);
  } catch {
    return `${seconds} s`;
  }
}

async function post(path, body = {}) {
  return panel().api.post(path, body);
}

/** The Panel path of the current view, which an unlock is for by default. */
function viewPath() {
  return panel()?.view?.path ?? "";
}

/** The Panel path that a locked dialog or drawer opens again. */
export function retryPath(retry) {
  if (typeof retry?.dialog === "string") return `dialogs/${retry.dialog}`;
  if (typeof retry?.drawer === "string") return `drawers/${retry.drawer}`;
  return null;
}

function scopesOf(value) {
  return Array.isArray(value)
    ? value.filter((scope) => typeof scope === "string")
    : [];
}

function broadcast(locked) {
  try {
    channel?.postMessage({
      locked,
      expiresAt: state.expiresAt,
      endsAt: state.endsAt,
      timeout: state.timeout,
      methods: [...state.methods],
      menu: state.menu,
      scopes: [...state.scopes],
    });
  } catch {
    // Other tabs catch up with their next request.
  }
}

function schedule() {
  if (sudo.unlocked) {
    ticker ??= window.setInterval(tick, 1000);
  } else if (ticker) {
    window.clearInterval(ticker);
    ticker = null;
  }
}

let refreshing = Promise.resolve();

/** Drop the old view's props before waiting for the server-rendered replacement. */
function conceal() {
  const app = panel();
  const view = app?.view;
  const protectedView = view?.props?.sudo === true;
  let affected = false;

  for (const key of ["drawer", "dialog"]) {
    const modal = app?.[key];
    if (
      modal?.isOpen &&
      !OWN.includes(modal.component) &&
      (modal.props?.sudo === true || protectedView)
    ) {
      modal.close(true);
      affected = true;
    }
  }

  if (protectedView && !view.props.sudoLocked && view.component !== "k-sudo-view") {
    const layout = view.props.sudoLayout;
    // The header button of the locked view still knows what unlocks it.
    const sudoScopes = scopesOf(view.props.sudoScopes);
    const props = { sudo: true, sudoScopes };
    view.set({
      component: layout ? "k-sudo-area-layout" : "k-sudo-view",
      path: view.path,
      query: view.query,
      props: layout
        ? { ...props, sudoLocked: true, view: view.component, layout }
        : props,
    });
  }

  return affected || protectedView;
}

/**
 * Lets the unlocked view mount afresh. Kirby keys the view by its component
 * only, so the server's answer would patch the locked plugin view in place.
 * A component that read its locked props once, in `data()` or `mounted()`,
 * would then keep that state, for example a setup screen instead of its
 * records. Until the answer arrives, `k-sudo-area-layout` shows the same
 * locked layout, with the same title and breadcrumb.
 */
function reveal() {
  const view = panel()?.view;
  const props = view?.props;
  if (props?.sudo !== true || props.sudoLocked !== true) return;
  if (view.component === "k-sudo-area-layout") return;

  const layout = { ...props };
  delete layout.sudo;
  delete layout.sudoLocked;
  view.set({
    ...view.state(),
    component: "k-sudo-area-layout",
    props: {
      sudo: true,
      sudoLocked: true,
      sudoScopes: scopesOf(props.sudoScopes),
      view: view.component,
      layout,
    },
  });
}

function refresh(unlocked, { local, limit = false }) {
  const app = panel();
  let affected = false;
  if (unlocked) reveal();
  else affected = conceal();

  if (app?.view?.props?.sudo === true) {
    refreshing = app.view.reload();
    affected = true;
  }

  // The view shows the notice, as the unlock dialog that triggered it closes
  // right away and would take a notice in its own context with it.
  if (local && unlocked) {
    app?.notification?.success({
      context: "view",
      icon: "unlock",
      message: app.t("grommasdietz.sudo.notification.unlocked", {
        duration: duration(state.timeout),
      }),
    });
  } else if (local && affected) {
    app?.notification?.info({
      context: "view",
      icon: "lock",
      message: limit
        ? app.t("grommasdietz.sudo.notification.duration")
        : app.t("grommasdietz.sudo.notification.timeout"),
    });
  }
}

// The state that the Panel shows. The `unlocked` getter turns false as soon
// as time runs out, so changes are detected against this instead.
let shown = false;
// A state read or activity response can arrive after a lock from another tab.
let grantRevision = 0;

/**
 * `unlocked` marks the answer to a verification or to an unlock button. The
 * view reloads then, even when sudo mode was on already: the verification
 * may have added a strict scope that this tab still listed from before.
 * The source `forget` marks the answer to a view's own lock, which ends a
 * strict unlock while sudo mode goes on.
 */
function update(next, {
  local = true, share = true, source = "action", unlocked = false,
} = {}) {
  // The first state matches what the server already rendered.
  const known = state.ready;
  const was = shown;
  const held = state.scopes;
  // Whether time runs out although the user may be active.
  const limit = limited();

  Object.assign(state, next, { now: Date.now() });
  shown = sudo.unlocked;
  schedule();
  if (!shown) retract();

  // A strict unlock in sudo mode changes what the view may show as well.
  const added = shown && state.scopes.some((scope) => !held.includes(scope));
  const removed = held.some((scope) => !state.scopes.includes(scope));

  const changed = was !== shown || added || removed;
  if (changed || source === "lock") grantRevision++;

  // A new tab can enter a strict area before its store has loaded once.
  // Share its first server state too, so peers learn about the ended scope.
  if (share && (source !== "load" || !known || changed)) {
    broadcast(source === "lock" || (was && !shown));
  }

  // An explicit lock also restores the redacted view if another tab already
  // locked or this tab had not finished reading the initial grant.
  const locking = source === "lock" || source === "forget";
  if (!known && !locking) return;
  if (locking || was !== shown || added || (unlocked && shown)) {
    refresh(shown && !removed && !locking, { local, limit });
  } else if (removed && source !== "load") {
    // The navigating tab already rendered its new view on the server.
    refresh(false, { local });
  }
}

/** Applies the state the server reported for this session. */
function apply(server, options = {}) {
  if (!server || typeof server !== "object") return;

  lastTouch = Date.now();

  update(
    {
      ready: true,
      expiresAt:
        server.unlocked === true
          ? lastTouch + Math.max(0, Number(server.expiresIn) || 0) * 1000
          : 0,
      endsAt:
        server.unlocked === true && typeof server.endsIn === "number"
          ? lastTouch + Math.max(0, server.endsIn) * 1000
          : 0,
      activityAt: 0,
      timeout: Math.max(1, Number(server.timeout) || state.timeout),
      methods: Array.isArray(server.methods)
        ? server.methods.filter((method) => typeof method === "string")
        : state.methods,
      menu: server.menu !== false,
      scopes: server.unlocked === true ? scopesOf(server.scopes) : [],
    },
    options,
  );
}

function locked(error) {
  return [403, 423].includes(error?.response?.status);
}

function touch(force = false) {
  if (!sudo.unlocked || touching) return;

  // At most every tenth of the timeout, between 5 and 30 seconds.
  const throttle = Math.min(30_000, Math.max(5_000, state.timeout * 100));
  if (!force && Date.now() - lastTouch < throttle) return;

  const revision = grantRevision;
  touching = post("sudo/touch")
    .then((data) => {
      if (revision === grantRevision) apply(data);
    })
    .catch((error) => {
      if (revision === grantRevision && locked(error)) {
        update({ expiresAt: 0, endsAt: 0, activityAt: 0, scopes: [] });
      }
    })
    .finally(() => {
      touching = null;
    });
}

let expiring = null;

// The server locks first, so that reloaded views already see the lock.
function expire() {
  const revision = grantRevision;
  expiring ??= post("sudo/lock", { reason: "timeout" })
    .then((data) => {
      if (revision === grantRevision) apply(data);
    })
    .catch(() => {
      // An unconfirmed timeout only affects what this tab shows.
      if (revision === grantRevision && deadline() <= Date.now()) {
        update(
          { expiresAt: 0, endsAt: 0, activityAt: 0, scopes: [] },
          { share: false },
        );
      }
    })
    .finally(() => {
      expiring = null;
    });
}

/** Whether a lock would take protected content off the screen. */
function exposed() {
  const { view, drawer, dialog } = panel();

  return (
    (view?.props?.sudo === true &&
      !view.props.sudoLocked &&
      view.component !== "k-sudo-view") ||
    [drawer, dialog].some(
      (modal) =>
        modal?.isOpen &&
        modal.props?.sudo === true &&
        !OWN.includes(modal.component),
    )
  );
}

/** Takes the notice before a lock back. Another notice stays. */
function retract() {
  const notification = panel()?.notification;
  if (warning && notification?.isOpen && notification.message === warning.message) {
    notification.close();
  }
  warning = null;
}

/**
 * Announces a lock with Kirby's own notice, which shows in the open dialog or
 * drawer and leaves its input and focus alone. Kirby has one notice at a time
 * and closes it when a dialog opens, so this one comes back after both, unless
 * the user closed it.
 */
function warn() {
  const app = panel();
  const end = deadline();
  const left = end - state.now;
  if (left <= 0) return;

  // From here on, only a new verification helps, not activity.
  const limit = state.endsAt > 0 && end >= state.endsAt;
  const before = Math.min(
    limit ? WARN_BEFORE_LIMIT : WARN_BEFORE,
    state.timeout * 500,
  );

  if (left > before || !exposed()) {
    if (!pressed && Date.now() - releasedAt >= CLICK) retract();
    return;
  }

  const message = limit
    ? app.t("grommasdietz.sudo.warning.duration")
    : app.t("grommasdietz.sudo.warning.timeout");
  if (warning && warning.message !== message) retract();

  const { context, notification } = app;
  // The view shows errors in a dialog, but Kirby keeps their notice open.
  const visible =
    notification.isOpen &&
    (notification.type === "fatal" ||
      (notification.context === context &&
        (context !== "view" || notification.type !== "error")));

  if (visible) {
    if (notification.message !== message && !warning?.closed) {
      warning = { message, covered: true };
    }
    return;
  }

  if (warning && !warning.covered && warning.context === context) {
    warning.closed = true;
  }
  if (warning?.closed) return;

  warning = { message, context };
  // The lock replaces it. The extra time bridges the answer of the server.
  notification.info({
    icon: "clock",
    message,
    theme: "notice",
    timeout: left + 5000,
  });
}

function tick() {
  state.now = Date.now();

  const pending = state.activityAt > lastTouch;
  if (pending && state.expiresAt - state.now <= FLUSH_BEFORE) {
    touch(true);
  }

  if (deadline() <= state.now) expire();
  else warn();
}

function press(event) {
  pressed = event.type === "pointerdown";
  if (pressed) return;

  releasedAt = Date.now();
  if (warning) window.setTimeout(warn, CLICK);
}

function activity() {
  if (!sudo.unlocked || limited()) return;

  const now = Date.now();
  if (now - state.activityAt < 1000) return;

  // The countdown starts again from now, not from the last tick.
  state.now = now;
  state.activityAt = now;
  touch();
  if (warning) warn();
}

/**
 * The server ends a strict scope when a view request enters or leaves it.
 * While the session holds one, a new view asks for the current state, so
 * that `allows()` follows.
 *
 * The first `load()` may come from a component, such as the menu button
 * after signing in. A watcher created there would stop when that component
 * unmounts, so it gets a scope of its own.
 */
function follow() {
  effectScope(true).run(() => {
    watch(
      () => panel()?.view?.path,
      (path, previous) => {
        if (path !== previous && (state.scopes.length > 0 || loading)) {
          load({ force: true });
        }
      },
    );
  });
}

function listen() {
  if (listening || typeof window === "undefined") return;
  listening = true;
  follow();

  ["pointerdown", "pointerup", "pointercancel"].forEach((event) =>
    window.addEventListener(event, press, { passive: true, capture: true }),
  );
  ACTIVITY.forEach((event) =>
    window.addEventListener(event, activity, { passive: true, capture: true }),
  );

  if (typeof BroadcastChannel === "function") {
    channel = new BroadcastChannel(CHANNEL);
    channel.onmessage = (event) => {
      const data = event?.data ?? {};
      update(
        {
          ready: true,
          expiresAt: Math.max(0, Number(data.expiresAt) || 0),
          endsAt: Math.max(0, Number(data.endsAt) || 0),
          activityAt: 0,
          timeout: Math.max(1, Number(data.timeout) || state.timeout),
          methods: Array.isArray(data.methods) ? data.methods : state.methods,
          menu: data.menu !== false,
          scopes: scopesOf(data.scopes),
        },
        { local: false, share: false, source: data.locked === true ? "lock" : "broadcast" },
      );
    };
  }
}

/** Loads the state of this session once. */
function load({ force = false } = {}) {
  listen();

  if (state.ready && !force) return Promise.resolve();

  if (loading && !force) return loading;

  const revision = grantRevision;
  const request = panel()
    .api.get("sudo")
    .then((data) => {
      // A newer navigation has its own request. Ignore an older answer even
      // when it arrives last.
      if (loading !== request) return;
      // A broadcast or an unlock during the read may have changed the grant.
      if (revision !== grantRevision) return load({ force: true });
      apply(data, { local: false, source: "load" });
    })
    .catch(() => {
      // The Panel stays usable. Protected requests still answer locked.
    })
    .finally(() => {
      if (loading === request) loading = null;
    });

  loading = request;
  return request;
}

/**
 * Starts a verification for a Panel path. A passkey challenge that was
 * prepared on hover or focus for the same path is used once, so the browser
 * prompt follows the click right away. The answer has no `challenge` when
 * the session needs no verification for the path, for example because
 * another tab unlocked meanwhile.
 */
function challenge(method, path = viewPath()) {
  if (
    method === "webauthn" &&
    prepared?.path === path &&
    Date.now() - prepared.at < PREPARED_FOR
  ) {
    const { promise } = prepared;
    prepared = null;
    return promise;
  }

  // A new challenge replaces the prepared one on the server.
  prepared = null;
  return post("sudo/challenge", { method, path });
}

/** Whether a challenge answer says that no verification is needed. */
export function settled(data) {
  return !data?.challenge && data?.state?.unlocked === true;
}

/**
 * Prepares a passkey challenge before the user clicks an unlock button.
 * `force` prepares it in sudo mode too, for a strict unlock.
 */
function prepare({ path = viewPath(), force = false } = {}) {
  if (!state.ready || usable()[0] !== "webauthn") return;
  if (sudo.unlocked && !force) return;
  if (prepared?.path === path && Date.now() - prepared.at < PREPARED_FOR) {
    return;
  }

  const promise = post("sudo/challenge", { method: "webauthn", path });
  prepared = { at: Date.now(), path, promise };
  promise.catch(() => {
    if (prepared?.promise === promise) prepared = null;
  });
}

async function passkey(path) {
  const data = await challenge("webauthn", path);

  if (settled(data)) {
    apply(data.state, { unlocked: true });
    return true;
  }

  const input = await requestPasskeyAssertion(data?.challenge?.publicKey);
  apply(await post("sudo/unlock", { method: "webauthn", input, path }), {
    unlocked: true,
  });

  return sudo.unlocked;
}

function openDialog(props = {}) {
  return new Promise((resolve) => {
    settle(false);
    dialog = resolve;
    panel().dialog.open({ component: "k-sudo-dialog", props });
  });
}

/** Resolves the promise of an unlock dialog that this store opened. */
function settle(result) {
  const resolve = dialog;
  dialog = null;
  resolve?.(result);
}

function errorMessage(error) {
  if (!error) return null;
  if (error.name === "SecurityError") {
    return panel().t("error.login.webauthn.security");
  }

  return error.response?.json?.message ?? error.message ?? null;
}

/**
 * Enters sudo mode. With a passkey as the first method, the browser prompt
 * opens right away. Dismissing it leaves the view locked. A second unlock
 * on the same path uses another method when the account has one.
 *
 * The verification is for a Panel path, by default the current view, and
 * also unlocks the strict scopes of that path. In sudo mode, it returns
 * right away unless `force` asks the server whether a strict unlock is
 * missing, as a locked placeholder does.
 */
async function unlock({ path = viewPath(), force = false, retry } = {}) {
  await load();

  const offerAlternative = dismissedPasskeyPath === path;
  dismissedPasskeyPath = null;
  if (sudo.unlocked && !force) return true;

  const [first, alternative] = usable();
  if (first === "webauthn") {
    if (offerAlternative && alternative) {
      return openDialog({ method: alternative, prompt: false, path, retry });
    }

    try {
      if (await passkey(path)) return true;
    } catch (error) {
      if (passkeyCancelled(error)) {
        if (alternative) {
          dismissedPasskeyPath = path;
          const app = panel();
          app.notification.info({
            context: "view",
            message: app.t("grommasdietz.sudo.passkey.dismissed"),
          });
        }
        return false;
      }

      return openDialog({
        method: alternative ?? "webauthn",
        prompt: false,
        error: errorMessage(error),
        path,
        retry,
      });
    }
  }

  return openDialog({ path, retry });
}

/**
 * Hide server-rendered content immediately. Reload the current view and
 * notify other tabs only after the server confirms the lock.
 *
 * With `path`, only the strict unlock of that Panel path ends, usually the
 * current view's. Sudo mode goes on for everything else.
 */
async function lock({ path } = {}) {
  conceal();
  try {
    if (typeof path === "string") {
      apply(await post("sudo/lock", { path }), { local: false, source: "forget" });
    } else {
      apply(await post("sudo/lock"), { local: false, source: "lock" });
    }
    await refreshing;
  } catch (error) {
    panel().error(error);
  }
}

/** The public API, also available as `this.$sudo` and `panel.plugins.thirdParty.sudo`. */
export const sudo = {
  state,

  get ready() {
    return state.ready;
  },

  get unlocked() {
    return deadline() > state.now;
  },

  /** Seconds until sudo mode ends without activity. */
  get remaining() {
    const seconds = Math.ceil((deadline() - state.now) / 1000);
    return Math.min(state.timeout, Math.max(0, seconds));
  },

  /** Whether activity no longer extends sudo mode. */
  get limited() {
    return limited();
  },

  /** Verification methods this user can complete in this browser. */
  get methods() {
    return usable();
  },

  /**
   * Whether the session is in sudo mode and holds the strict scope, such
   * as `area:banking`. Without a scope, whether it is in sudo mode.
   */
  allows(scope) {
    return this.unlocked && (!scope || state.scopes.includes(scope));
  },

  apply,
  challenge,
  load,
  lock,
  prepare,
  settle,
  unlock,

  /** Resolves once the view that depends on sudo mode has reloaded. */
  refreshed() {
    return refreshing;
  },
};

export default sudo;
