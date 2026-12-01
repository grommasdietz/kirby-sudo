import { reactive } from "vue";

/**
 * The view buttons of Kirby Sudo in the current view's header.
 *
 * `placed` counts buttons that a blueprint, Kirby's default buttons or a
 * plugin view placed itself. The button that Kirby Sudo adds to the header
 * on its own steps back for them. `headers` counts the header buttons that
 * the view has, also while they wait for the session state. A locked field
 * offers its own unlock button only without one.
 */
export const buttons = reactive({ placed: 0, headers: 0 });

/** Whether the server already placed the button among the view's buttons. */
export function placedByServer(view) {
  const list = view?.props?.buttons;

  return (
    Array.isArray(list) &&
    list.some((button) => button?.component === "k-sudo-view-button")
  );
}
