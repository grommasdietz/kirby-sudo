import { expect, test } from "@playwright/test";
import {
  api,
  dialog,
  login,
  menuButton,
  seed,
  submitPassword,
  unlockWithPassword,
  viewButton,
} from "./sudo";

// The areas of the `playground-areas` plugin, the strict `contract` page,
// the protected `passport` file and the Lab examples. See
// docs/contributions/playground.md for the manual checks they back.
test.describe.configure({ mode: "serial" });

test.beforeAll(() => seed());

test.describe("Playground variants", () => {
  test("a values area keeps its layout, and sudo mode shows its values", async ({ page }) => {
    await login(page);
    await page.goto("/panel/payroll");

    const view = page.locator(".k-playground-payroll-view");
    await expect(view).toHaveAttribute("data-state", "locked");
    await expect(view.locator(".k-sudo-locked-stats")).toContainText("Gross salaries");
    await expect(view.locator(".k-sudo-locked-table")).toContainText("Data is locked.");
    expect(await page.content()).not.toContain("payroll-secret-4711");
    // The plugin hides its own header buttons, and Kirby Sudo adds its view button.
    await expect(viewButton(page)).toHaveCount(1);
    await expect(viewButton(page)).toContainText("Unlock");

    // `Sudo::active()` leaves the value out instead of refusing the request.
    await view.locator(".k-playground-routes").getByRole("button", { name: "API" }).click();
    await expect(view.locator(".k-playground-response")).toHaveText('200 {"secret":null}');

    // The inline placeholder unlocks in place.
    await view.locator(".k-sudo-locked").getByRole("button", { name: "Unlock" }).click();
    await submitPassword(page);
    await expect(page.locator(".k-playground-payroll-secret")).toHaveText("payroll-secret-4711");
    await expect(page.locator(".k-playground-payroll-view")).toHaveAttribute("data-mounted", "ready");
    // Once open, the view leaves locking to the menu button.
    await expect(viewButton(page)).toHaveCount(0);
    await expect(page.locator(".k-header").getByRole("button", { name: "Details" })).toBeVisible();

    // Sudo mode alone opens an area that is not strict, also after leaving it.
    await page.evaluate(() => window.panel.view.open("site"));
    await page.evaluate(() => window.panel.view.open("payroll/bank"));
    await expect(page.locator(".k-playground-payroll-secret")).toBeVisible();
    await expect(page.locator(".k-stats")).toContainText("Accounts");
  });

  test("an area mode plugin area locks all of its routes", async ({ page }) => {
    await login(page);
    await page.goto("/panel/archive");

    await expect(page.locator(".k-sudo-view")).toBeVisible();
    await expect(page.getByRole("heading", { level: 1 })).toHaveText("Archive");
    await expect(viewButton(page)).toContainText("Unlock");
    expect(await page.content()).not.toContain("archive-secret-1312");
    expect(await api(page, "get", "playground/archive")).toEqual({
      status: 423,
      key: "error.grommasdietz.sudo.required",
    });

    // A locked dialog opens again after unlocking.
    await page.evaluate(() => window.panel.dialog.open("archive/details"));
    await expect(dialog(page)).toBeVisible();
    await submitPassword(page);
    await expect(page.locator(".k-dialog")).toContainText("Dialog secret: archive-secret-1312");
    await page.keyboard.press("Escape");

    await expect(page.locator(".k-playground-archive-secret")).toHaveText("archive-secret-1312");
    expect((await api(page, "get", "playground/archive")).status).toBe(200);

    // The open area is not strict, so its view button steps back.
    await expect(viewButton(page)).toHaveCount(0);
  });

  test("the site locks a plugin without support and turns off another", async ({ page }) => {
    await login(page);

    await page.goto("/panel/contacts");
    await expect(page.locator(".k-sudo-view")).toBeVisible();
    expect(await page.content()).not.toContain("contacts-secret-2342");
    // The plugin does not check, the site's `api` option does.
    expect((await api(page, "get", "playground/contacts")).status).toBe(423);

    await page.goto("/panel/journal");
    await expect(page.locator(".k-playground-journal-secret")).toHaveText("journal-secret-0007");
    expect((await api(page, "get", "playground/journal")).status).toBe(200);
    await page.locator(".k-playground-routes").getByRole("button", { name: "Dialog" }).click();
    await expect(page.locator(".k-dialog")).toContainText("journal-secret-0007");
  });

  test("protected files stay locked, and a strict page asks again in sudo mode", async ({ page }) => {
    await login(page);

    await page.goto("/panel/pages/about/files/passport.csv");
    await expect(page.locator(".k-sudo-view")).toBeVisible();
    await unlockWithPassword(page);
    await expect(page.locator(".k-file-view")).toBeVisible();

    await page.evaluate(() => window.panel.view.open("pages/contract"));
    const locked = page.locator(".k-sudo-view");
    await expect(locked).toContainText("Confirm again that it is you");
    expect(await page.content()).not.toContain("contract-terms-2026");
    // Sudo mode stays on, and only the view asks again.
    await expect(menuButton(page)).toHaveAttribute("aria-label", "Lock");
    await expect(viewButton(page)).toContainText("Unlock");

    await viewButton(page).click();
    await submitPassword(page);
    await expect(page.locator(".k-field-name-terms input")).toHaveValue("contract-terms-2026");
    await expect(viewButton(page)).toContainText("Lock");

    // Its files belong to its strict unlock.
    await page.evaluate(() => window.panel.view.open("pages/contract/files/terms.csv"));
    await expect(page.locator(".k-file-view")).toBeVisible();

    // Leaving asks again.
    await page.evaluate(() => window.panel.view.open("site"));
    await page.evaluate(() => window.panel.view.open("pages/contract"));
    await expect(page.locator(".k-sudo-view")).toContainText("Confirm again that it is you");

    // Lock in the header ends only the strict unlock of the page.
    await viewButton(page).click();
    await submitPassword(page);
    await expect(page.locator(".k-field-name-terms input")).toHaveValue("contract-terms-2026");
    await viewButton(page).click();
    await expect(page.locator(".k-sudo-view")).toContainText("Confirm again that it is you");
    expect(await page.content()).not.toContain("contract-terms-2026");
    await expect(menuButton(page)).toHaveAttribute("aria-label", "Lock");
  });

  test("other plugins reach the store, and the site option hides the menu button", async ({ page }) => {
    await login(page);

    const store = () =>
      page.evaluate(() => {
        const sudo = window.panel.plugins.thirdParty.sudo;
        return {
          ready: sudo.ready,
          unlocked: sudo.unlocked,
          remaining: sudo.remaining > 0,
          allows: sudo.allows(),
          strict: sudo.allows("area:reports"),
        };
      });

    const state = (unlocked: boolean) => ({
      ready: true,
      unlocked,
      remaining: unlocked,
      allows: unlocked,
      strict: false,
    });
    await expect.poll(store).toEqual(state(false));
    await unlockWithPassword(page);
    await expect.poll(store).toEqual(state(true));

    // `'menu' => false` reaches the Panel as this state.
    const setMenu = (menu: boolean) =>
      page.evaluate((value) => {
        window.panel.plugins.thirdParty.sudo.state.menu = value;
      }, menu);
    await setMenu(false);
    await expect(menuButton(page)).toHaveCount(0);
    // Without the menu button, the open view offers Lock itself.
    await expect(viewButton(page)).toContainText("Lock");
    await setMenu(true);
    await expect(menuButton(page)).toHaveCount(1);
    await expect(viewButton(page)).toHaveCount(0);
  });

  test("the Lab shows the components next to Kirby's own", async ({ page }) => {
    const errors: string[] = [];
    page.on("pageerror", (error) => errors.push(error.message));

    await login(page);

    await page.goto("/panel/lab/site/placeholders");
    await expect(page.locator(".k-sudo-locked")).toHaveCount(3);
    // Locked stats take the props of `k-stats` and keep its grid, with only the labels.
    const stats = page.locator(".k-stats:not(.k-sudo-locked-stats)");
    const lockedStats = page.locator(".k-sudo-locked-stats");
    await expect(lockedStats.locator(".k-stat")).toHaveCount(3);
    await expect(lockedStats.locator(".k-stat-label")).toHaveText(["Revenue by month", "Open invoices", "Overdue"]);
    await expect(lockedStats.locator(".k-icon[data-type=lock]")).toHaveCount(3);
    await expect(lockedStats.locator(".k-icon:not([data-type=lock]), .k-stat-value, .k-stat-info, [data-theme], button")).toHaveCount(0);
    await expect(lockedStats).toHaveClass(/k-lab-stats/);
    await expect(lockedStats).toHaveAttribute("data-size", "medium");
    const columns = (list: typeof stats) => list.evaluate((element) => getComputedStyle(element).gridTemplateColumns.split(" ").length);
    expect(await columns(stats)).toBe(2);
    expect(await columns(lockedStats)).toBe(2);
    await expect(page.locator(".k-sudo-locked-table")).toContainText("Data is locked.");
    await expect(page.locator(".k-sudo-locked-list")).toContainText("Data is locked.");

    await page.goto("/panel/lab/site/fields");
    await expect(page.locator(".k-sudo-field")).toHaveCount(4);
    await expect(page.locator(".k-sudo-field input")).toHaveCount(3);

    await page.goto("/panel/lab/site/buttons");
    // The Lab view needs no sudo mode, so the header gets no view button.
    await expect(page.locator(".k-sudo-view-button")).toHaveCount(2);
    await expect(viewButton(page)).toHaveCount(0);
    await page.getByRole("button", { name: "Open" }).nth(1).click();
    await expect(dialog(page).locator("input[type=password]")).toBeVisible();
    await page.keyboard.press("Escape");

    expect(errors).toEqual([]);
  });
});
