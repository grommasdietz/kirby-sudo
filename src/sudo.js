// Sudo mode in the Panel.
//
// The server is the authority: it answers protected requests only while the
// session holds a grant. This store mirrors the grant for the menu button,
// the locked placeholders and other plugins, extends it after activity,
// shares it with other tabs of the browser and reloads what depends on it
// when it starts or ends.

import { reactive } from "vue";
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
// A passkey challenge that is prepared on hover or focus stays usable this long.
const PREPARED_FOR = 60_000;

export const state = reactive({
  ready: false,
  // When the server grant ends, in milliseconds.
  expiresAt: 0,
  // The last activity that has not been sent to the server.
  activityAt: 0,
  now: Date.now(),
  timeout: 300,
  methods: [],
  menu: true,
});

let channel = null;
let dialog = null;
let lastTouch = 0;
let listening = false;
let loading = null;
let prepared = null;
let ticker = null;
let touching = null;

const panel = () => window.panel;

function deadline() {
  if (state.expiresAt <= state.now) return state.expiresAt;

  // Activity resets the countdown at once. The server follows on the next touch.
  const pending =
    state.activityAt > lastTouch
      ? state.activityAt + state.timeout * 1000
      : 0;

  return Math.max(state.expiresAt, pending);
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

function broadcast() {
  try {
    channel?.postMessage({
      expiresAt: state.expiresAt,
      timeout: state.timeout,
      methods: [...state.methods],
      menu: state.menu,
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

/**
 * Reloads what depends on sudo mode: the current view when it carries the
 * `sudo` prop, and on lock any dialog or drawer that does.
 */
function refresh(unlocked, { local }) {
  const app = panel();
  let affected = false;

  if (unlocked === false) {
    for (const key of ["drawer", "dialog"]) {
      const modal = app?.[key];
      if (modal?.isOpen && modal.props?.sudo === true) {
        modal.close(true);
        affected = true;
      }
    }
  }

  if (app?.view?.props?.sudo === true) {
    refreshing = Promise.resolve(app.view.reload()).catch(() => {});
    affected = true;
  }

  if (local && unlocked) {
    app?.notification?.success({
      icon: "unlock",
      message: app.t("grommasdietz.sudo.notification.unlocked", {
        duration: duration(state.timeout),
      }),
    });
  } else if (local && affected) {
    app?.notification?.info({
      icon: "lock",
      message: app.t("grommasdietz.sudo.notification.timeout"),
    });
  }
}

// The state that the Panel shows. The `unlocked` getter turns false as soon
// as time runs out, so changes are detected against this instead.
let shown = false;

function update(next, { local = true, share = true } = {}) {
  // The first state matches what the server already rendered.
  const known = state.ready;
  const was = shown;

  Object.assign(state, next, { now: Date.now() });
  shown = sudo.unlocked;
  schedule();

  if (share) broadcast();
  if (known && was !== shown) refresh(shown, { local });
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
      activityAt: 0,
      timeout: Math.max(1, Number(server.timeout) || state.timeout),
      methods: Array.isArray(server.methods)
        ? server.methods.filter((method) => typeof method === "string")
        : state.methods,
      menu: server.menu !== false,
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

  touching = post("sudo/touch")
    .then((data) => apply(data))
    .catch((error) => {
      if (locked(error)) update({ expiresAt: 0, activityAt: 0 });
    })
    .finally(() => {
      touching = null;
    });
}

let expiring = null;

// The server locks first, so that reloaded views already see the lock.
function expire() {
  expiring ??= post("sudo/lock", { reason: "timeout" })
    .catch(() => {})
    .finally(() => {
      expiring = null;
      update({ expiresAt: 0, activityAt: 0 });
    });
}

function tick() {
  state.now = Date.now();

  const pending = state.activityAt > lastTouch;
  if (pending && state.expiresAt - state.now <= FLUSH_BEFORE) {
    touch(true);
  }

  if (deadline() <= state.now) expire();
}

function activity() {
  if (!sudo.unlocked) return;

  const now = Date.now();
  if (now - state.activityAt < 1000) return;

  state.activityAt = now;
  touch();
}

function listen() {
  if (listening || typeof window === "undefined") return;
  listening = true;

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
          activityAt: 0,
          timeout: Math.max(1, Number(data.timeout) || state.timeout),
          methods: Array.isArray(data.methods) ? data.methods : state.methods,
          menu: data.menu !== false,
        },
        { local: false, share: false },
      );
    };
  }
}

/** Loads the state of this session once. */
function load({ force = false } = {}) {
  listen();

  if (state.ready && !force) return Promise.resolve();

  loading ??= panel()
    .api.get("sudo")
    .then((data) => apply(data, { local: false, share: false }))
    .catch(() => {
      // The Panel stays usable. Protected requests still answer locked.
    })
    .finally(() => {
      loading = null;
    });

  return loading;
}

/**
 * Starts a verification. A passkey challenge that was prepared on hover or
 * focus is used once, so the browser prompt follows the click right away.
 */
function challenge(method) {
  if (
    method === "webauthn" &&
    prepared &&
    Date.now() - prepared.at < PREPARED_FOR
  ) {
    const { promise } = prepared;
    prepared = null;
    return promise;
  }

  // A new challenge replaces the prepared one on the server.
  prepared = null;
  return post("sudo/challenge", { method });
}

/** Prepares a passkey challenge before the user clicks an unlock button. */
function prepare() {
  if (!state.ready || sudo.unlocked || usable()[0] !== "webauthn") return;
  if (prepared && Date.now() - prepared.at < PREPARED_FOR) return;

  const promise = post("sudo/challenge", { method: "webauthn" });
  prepared = { at: Date.now(), promise };
  promise.catch(() => {
    if (prepared?.promise === promise) prepared = null;
  });
}

async function passkey() {
  const data = await challenge("webauthn");

  // Another tab of this session unlocked meanwhile.
  if (data?.state?.unlocked === true) {
    apply(data.state);
    return true;
  }

  const input = await requestPasskeyAssertion(data?.challenge?.publicKey);
  apply(await post("sudo/unlock", { method: "webauthn", input }));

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
  if (!error || passkeyCancelled(error)) return null;
  if (error.name === "SecurityError") {
    return panel().t("error.login.webauthn.security");
  }

  return error.response?.json?.message ?? error.message ?? null;
}

/**
 * Enters sudo mode. With a passkey as the first method, the browser prompt
 * opens right away. A dialog follows when that is not possible, fails or is
 * dismissed, and for all other methods.
 */
async function unlock() {
  await load();

  if (sudo.unlocked) return true;

  if (usable()[0] === "webauthn") {
    try {
      if (await passkey()) return true;
    } catch (error) {
      return openDialog({
        method: "webauthn",
        prompt: false,
        error: errorMessage(error),
      });
    }
  }

  return openDialog();
}

/**
 * Ends sudo mode for this session and all its tabs. The server locks
 * first, so that reloaded views already see the lock.
 */
async function lock() {
  try {
    apply(await post("sudo/lock"), { local: false });
  } catch {
    update({ expiresAt: 0, activityAt: 0 }, { local: false });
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
    return Math.max(0, Math.ceil((deadline() - state.now) / 1000));
  },

  /** Verification methods this user can complete in this browser. */
  get methods() {
    return usable();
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
