import { expect, test } from "@playwright/test";
import {
  api,
  dialog,
  login,
  menuButton,
  reportGrant,
  seed,
  submitPassword,
  unlockWithPassword,
  viewButton,
  viewComponent,
} from "./sudo";

// The playground protects the `system` area by config, the `vault` page by
// blueprint, the `apikey` site field and the `iban` user field by field. The
// `balance` field of the `ledger` page needs a strict unlock.
test.describe.configure({ mode: "serial" });

test.beforeAll(() => seed());

test.describe("Sudo mode", () => {
  test("adds the lock button above Log out", async ({ page }) => {
    await login(page);

    const items = page.locator(".k-panel-menu-buttons").last().locator(".k-panel-menu-button");
    await expect(items).toHaveText(["Changes", "Your account", "Unlock", "Log out"]);
    await expect(menuButton(page)).toHaveAttribute("aria-label", "Unlock");
    await expect(menuButton(page).locator(".k-icon")).toHaveAttribute("data-type", "unlock");
  });

  test("locks protected areas, pages and fields", async ({ page }) => {
    await login(page);

    // A protected field keeps its place but loses its value.
    await expect(page.locator(".k-sudo-field")).toHaveCount(1);
    await expect(page.locator(".k-sudo-field")).toContainText("API key");
    await expect(page.locator(".k-sudo-field input")).toBeDisabled();
    await expect(page.locator(".k-sudo-field input")).toHaveValue("");
    await expect(page.locator(".k-sudo-field .k-icon")).toHaveAttribute("data-type", "lock");
    await expect(page.locator(".k-sudo-field button")).toHaveCount(0);
    const latest = await page.evaluate(
      () => window.panel.view.props.versions.latest,
    );
    expect(latest.apikey).toBeUndefined();
    expect(await page.content()).not.toContain("playground-api-key-4711");

    // The options of a protected page offer to unlock.
    await page.locator(".k-item", { hasText: "Vault" }).locator("button").last().click();
    await expect(page.locator(".k-dropdown-content")).toHaveText(/Unlock/);
    await page.keyboard.press("Escape");

    await page.goto("/panel/pages/vault");
    await expect(page.locator(".k-sudo-view")).toBeVisible();
    await expect(page.getByRole("heading", { level: 1 })).toHaveText("Vault");
    await expect(viewButton(page)).toContainText("Unlock");
    expect(await page.content()).not.toContain("vault-code-0815");

    await page.goto("/panel/system");
    await expect(page.locator(".k-sudo-view")).toBeVisible();
    await expect(viewButton(page)).toHaveCount(1);

    // A custom buttons list without `sudo` still gets the view button first.
    await page.goto("/panel/account");
    await expect(page.locator(".k-sudo-field")).toContainText("IBAN");
    await expect(viewButton(page)).toHaveCount(1);
    await expect(page.locator(".k-sudo-field button")).toHaveCount(0);
    await viewButton(page).click();
    await submitPassword(page);
    await expect(page.locator(".k-field-name-iban input")).toBeEnabled();
  });

  test("a password unlocks protected content until it is locked", async ({ page }) => {
    await login(page);
    await page.goto("/panel/pages/vault");

    await menuButton(page).click();
    await expect(dialog(page)).toBeVisible();

    await submitPassword(page, "TEST-wrong-password");
    await expect(dialog(page).locator(".k-sudo-dialog-error")).toHaveText("The verification failed. Try again.");
    // A failed attempt never signs the user out.
    await expect(page).toHaveURL(/\/panel\/pages\/vault/);

    await submitPassword(page);
    await expect(dialog(page)).toBeHidden();
    // The notice outlives the dialog that unlocked.
    await expect(page.locator(".k-panel-notification")).toContainText("5 minutes");
    await expect(page.locator(".k-page-view")).toBeVisible();
    await expect(page.locator(".k-field-name-code input")).toHaveValue("vault-code-0815");
    await expect(menuButton(page).locator(".k-button-badge")).toHaveText("5:00");
    await expect(menuButton(page)).toContainText("Lock");
    await expect(menuButton(page).locator(".k-icon")).toHaveAttribute("data-type", "lock");

    await page.goto("/panel/site");
    await expect(page.locator(".k-field-name-apikey input")).toHaveValue("playground-api-key-4711");

    await page.goto("/panel/system");
    await expect(page.locator(".k-system-view")).toBeVisible();
    // Once open, the view leaves locking to the menu button.
    await expect(viewButton(page)).toHaveCount(0);

    await menuButton(page).click();
    await expect(page.locator(".k-sudo-view")).toBeVisible();
    await expect(menuButton(page)).toHaveAttribute("aria-label", "Unlock");
    await expect(viewButton(page)).toContainText("Unlock");
  });

  test("the default header button unlocks ordinary fields in place and steps back", async ({ page }) => {
    await login(page);

    const header = viewButton(page);
    await expect(header).toHaveCount(1);
    await expect(header.locator(".k-icon")).toHaveAttribute("data-type", "unlock");
    await header.click();
    await submitPassword(page);

    await expect(page.locator(".k-field-name-apikey input")).toHaveValue("playground-api-key-4711");
    expect(await viewComponent(page)).toBe("k-site-view");
    // Without a strict scope, the header offers no Lock, so it never locks the whole session.
    await expect(header).toHaveCount(0);

    await menuButton(page).click();
    await expect(page.locator(".k-sudo-field")).toHaveCount(1);
    await expect(header).toContainText("Unlock");
  });

  test("a strict field asks again on every visit", async ({ page }) => {
    await login(page);
    await page.goto("/panel/pages/ledger");

    const balance = page.locator(".k-field-name-balance input");
    const field = page.locator(".k-sudo-field");
    const button = viewButton(page);

    await expect(field).toContainText("Balance");
    await expect(button).toContainText("Unlock");
    await expect(field.locator("button")).toHaveCount(0);
    await expect(page.locator(".k-field-name-notes input")).toHaveValue("Public ledger notes");
    expect(await page.content()).not.toContain("ledger-balance-4711");

    // Unlocking from the menu also unlocks the view it is on.
    await unlockWithPassword(page);
    await expect(balance).toHaveValue("ledger-balance-4711");
    await expect(button).toContainText("Lock");

    // The Panel's own reload stays inside the page.
    await page.evaluate(() => window.panel.view.reload());
    await expect(balance).toHaveValue("ledger-balance-4711");

    // Leaving and coming back asks again, while sudo mode goes on.
    await page.evaluate(() => window.panel.view.open("pages/about"));
    await expect(page).toHaveURL(/\/panel\/pages\/about/);
    await page.goBack();
    await expect(field).toContainText("Confirm again");
    // The menu shows sudo mode, and the view shows what it still needs.
    await expect(menuButton(page)).toHaveAttribute("aria-label", "Lock");
    await expect(button).toContainText("Unlock");
    const latest = await page.evaluate(
      () => window.panel.view.props.versions.latest,
    );
    expect(latest.balance).toBeUndefined();

    await button.click();
    await submitPassword(page);
    await expect(balance).toHaveValue("ledger-balance-4711");

    // Lock in the header ends the strict unlock only.
    await button.click();
    await expect(field).toContainText("Confirm again");
    await expect(menuButton(page)).toHaveAttribute("aria-label", "Lock");
    await expect(page.locator(".k-field-name-notes input")).toHaveValue("Public ledger notes");
    expect(await page.evaluate(() => window.panel.plugins.thirdParty.sudo.allows("page:ledger"))).toBe(false);

    await button.click();
    await submitPassword(page);
    await expect(balance).toHaveValue("ledger-balance-4711");

    // A reload of the browser enters the page again.
    await page.reload();
    await expect(field).toContainText("Confirm again");

    await menuButton(page).click();
    await expect(menuButton(page)).toHaveAttribute("aria-label", "Unlock");
  });

  test("a strict plugin area keeps its layout and unlocks through its header", async ({ page }) => {
    await login(page);
    await unlockWithPassword(page);

    // Sudo mode is on, but the strict area asks again and shows its layout with empty values.
    await page.goto("/panel/reports");
    const outline = page.locator(".k-playground-reports-view[data-state=locked]");
    await expect(outline).toBeVisible();
    await expect(outline.locator(".k-tabs")).toContainText("Costs");
    const stats = outline.locator(".k-sudo-locked-stats");
    await expect(stats).toContainText("Revenue by month");
    await expect(stats).toContainText("Open invoices");
    await expect(stats.locator(".k-icon[data-type=lock]")).toHaveCount(2);
    await expect(stats.locator(".k-stat-value")).toHaveCount(0);
    const table = outline.locator(".k-sudo-locked-table");
    await expect(table.getByRole("columnheader")).toHaveText(["Month", "Total"]);
    await expect(table.getByRole("cell")).toHaveText(["Data is locked."]);
    await expect(table.getByRole("cell")).toHaveAttribute("colspan", "2");
    const list = outline.locator(".k-sudo-locked-list");
    await expect(list).toHaveText("Data is locked.");
    await expect(list.locator(".k-icon[data-type=lock]")).toHaveCount(1);
    // Sudo mode stays on in the menu. The view's header asks for the strict unlock.
    await expect(menuButton(page)).toHaveAttribute("aria-label", "Lock");
    await expect(viewButton(page)).toContainText("Unlock");
    expect(await page.content()).not.toContain("reports-secret-0815");

    // Users find their way first: the tabs stay links.
    await outline.locator(".k-tabs").getByText("Costs").click();
    await expect(page).toHaveURL(/\/panel\/reports\/costs/);
    await expect(outline.locator(".k-sudo-locked-stats")).toContainText("Costs by month");

    await viewButton(page).click();
    await submitPassword(page);
    const secret = page.locator(".k-playground-reports-secret");
    await expect(secret).toHaveText("reports-secret-0815");
    // The unlocked view mounts afresh, so state it set up while locked is gone.
    await expect(page.locator(".k-playground-reports-view")).toHaveAttribute("data-mounted", "ready");
    await expect(page.locator(".k-topbar-breadcrumb")).toContainText("Reports");

    // Moving inside the area keeps the strict unlock.
    await page.locator(".k-tabs").getByText("Revenue").click();
    await expect(page).toHaveURL(/\/panel\/reports$/);
    await expect(secret).toHaveText("reports-secret-0815");

    // Leaving and coming back asks again.
    await page.evaluate(() => window.panel.view.open("site"));
    await expect(page).toHaveURL(/\/panel\/site/);
    await page.goBack();
    await expect(outline).toBeVisible();
    await expect(secret).toHaveCount(0);
    await expect(menuButton(page)).toHaveAttribute("aria-label", "Lock");

    await viewButton(page).click();
    await submitPassword(page);
    await expect(secret).toBeVisible();
    await expect(viewButton(page)).toContainText("Lock");

    // Lock in the header locks the area again, and sudo mode goes on.
    await viewButton(page).click();
    await expect(outline).toBeVisible();
    await expect(secret).toHaveCount(0);
    await expect(menuButton(page)).toHaveAttribute("aria-label", "Lock");
  });

  test("an unlock reloads the view once, although the view mounts the dialog again", async ({ page }) => {
    await login(page);
    await page.goto("/panel/reports");
    await expect(page.locator(".k-playground-reports-view[data-state=locked]")).toBeVisible();

    const requests: string[] = [];
    page.on("request", (request) => {
      const url = new URL(request.url());
      if (url.pathname === "/panel/reports" || url.searchParams.has("path")) {
        requests.push(url.pathname);
      }
    });
    await viewButton(page).click();
    await submitPassword(page);
    await expect(page.locator(".k-playground-reports-secret")).toBeVisible();
    await expect(dialog(page)).toHaveCount(0);

    // The copy of the dialog that the reloading view mounts must not verify
    // or reload again. Give it the time it took to show up.
    await page.waitForTimeout(500);
    expect(requests).toEqual(["/panel/reports"]);
  });

  test("relocking removes visible values before the guarded view returns", async ({ page }) => {
    await login(page);
    await page.goto("/panel/reports/costs?period=annual");
    await unlockWithPassword(page);
    const secret = page.locator(".k-playground-reports-secret");
    await expect(secret).toBeVisible();

    // Hold both round trips. The old values must disappear on the click,
    // and stay gone while the server-rendered locked view is still in flight.
    let sendLock!: () => void;
    const pendingLock = new Promise<void>(resolve => { sendLock = resolve; });
    // The Panel may abort a held request, and an aborted route cannot continue.
    await page.route(/\/api\/sudo\/lock(?:\?|$)/, async route => {
      await pendingLock;
      await route.continue().catch(() => {});
    }, { times: 1 });
    let sendView!: () => void;
    const pendingView = new Promise<void>(resolve => { sendView = resolve; });
    await page.route("**/panel/reports/costs?**", async route => {
      await pendingView;
      await route.continue().catch(() => {});
    }, { times: 1 });
    try {
      await menuButton(page).click();
      await expect(secret).toHaveCount(0);
      const oldValue = await page.evaluate(
        () => window.panel.view.props.secret,
      );
      expect(oldValue).toBeUndefined();
      await expect(page.locator(".k-playground-reports-view[data-state=locked] .k-tabs")).toBeVisible();
      await expect(page.getByRole("columnheader", { name: "Total" })).toBeVisible();

      const reload = page.waitForRequest(request =>
        new URL(request.url()).pathname === "/panel/reports/costs",
      );
      sendLock();
      await reload;
      await expect(secret).toHaveCount(0);
    } finally {
      sendLock();
      sendView();
    }

    await expect(page.locator(".k-playground-reports-view[data-state=locked] .k-sudo-locked-stats")).toContainText("Costs by month");
    await expect(page).toHaveURL(/reports\/costs\?period=annual$/);
    // A repeated lock from an integration still restores the current tab.
    await page.evaluate(() => window.panel.plugins.thirdParty.sudo.lock());
    await expect(page.locator(".k-playground-reports-view[data-state=locked] .k-sudo-locked-stats")).toContainText("Costs by month");
  });

  test("follows the end of a strict unlock after signing in without a reload", async ({ page }) => {
    // Signing in keeps the page, so the menu button of the first view loads
    // the state. Moving on unmounts it.
    await login(page);
    await page.evaluate(() => window.panel.view.open("reports"));
    const outline = page.locator(".k-playground-reports-view[data-state=locked]");
    await expect(outline).toBeVisible();

    await menuButton(page).click();
    await submitPassword(page);
    await expect(page.locator(".k-playground-reports-secret")).toHaveText("reports-secret-0815");

    const allowed = () =>
      page.evaluate(() => window.panel.plugins.thirdParty.sudo.allows("area:reports") as boolean);
    expect(await allowed()).toBe(true);

    // Leaving the area ends its strict unlock, and the Panel follows.
    await page.evaluate(() => window.panel.view.open("site"));
    await expect(page).toHaveURL(/\/panel\/site/);
    await expect.poll(allowed).toBe(false);
    await expect(menuButton(page)).toHaveAttribute("aria-label", "Lock");

    await menuButton(page).click();
    await expect(menuButton(page)).toHaveAttribute("aria-label", "Unlock");
  });

  test("opens a locked dialog again after unlocking", async ({ page }) => {
    await login(page);

    await page.evaluate(() => window.panel.dialog.open("license"));
    await expect(dialog(page)).toBeVisible();

    await submitPassword(page);

    await expect(page.locator(".k-license-dialog")).toBeVisible();
    await page.keyboard.press("Escape");
    await menuButton(page).click();
  });

  test("keeps all tabs of the browser in sync", async ({ page, context }) => {
    await login(page);
    await page.goto("/panel/pages/vault");
    await unlockWithPassword(page);

    const other = await context.newPage();
    // The second tab displays the page before its first grant read completes.
    let release!: () => void;
    const delayed = new Promise<void>(resolve => { release = resolve; });
    await other.route(/\/api\/sudo(?:\?|$)/, async route => {
      const response = await route.fetch();
      await delayed;
      await route.fulfill({ response });
    }, { times: 1 });
    const reading = other.waitForRequest(/\/api\/sudo(?:\?|$)/);
    await other.goto("/panel/pages/vault");
    const initialRead = await reading;
    const reconciled = other.waitForResponse(response =>
      new URL(response.url()).pathname.endsWith("/api/sudo") && response.request() !== initialRead,
    );
    try {
      await expect(other.locator(".k-page-view")).toBeVisible();
      await menuButton(page).click();
      await expect(other.locator(".k-sudo-view")).toBeVisible();
    } finally {
      release();
    }
    await reconciled;
    await expect(menuButton(other)).toHaveAttribute("aria-label", "Unlock");
    await expect(other.locator(".k-sudo-view")).toBeVisible();
    await other.close();
  });

  test("a strict unlock ending in one tab hides server-rendered values in the other", async ({ page, context }) => {
    await login(page);
    const other = await context.newPage();
    await other.goto("/panel/site");
    await expect(menuButton(other)).toHaveAttribute("aria-label", "Unlock");

    await page.evaluate(() => window.panel.view.open("reports"));
    await unlockWithPassword(page);
    const secret = page.locator(".k-playground-reports-secret");
    await expect(secret).toHaveText("reports-secret-0815");
    await expect.poll(() => other.evaluate(() => window.panel.plugins.thirdParty.sudo.allows("area:reports"))).toBe(true);

    // Entering the area in the other tab removes the shared scope. Its
    // navigation already returned the locked view, so it needs only one view request.
    let views = 0;
    other.on("request", request => {
      if (new URL(request.url()).pathname === "/panel/reports") views++;
    });
    await other.evaluate(() => window.panel.view.open("reports"));
    await expect(other.locator(".k-playground-reports-view[data-state=locked]")).toBeVisible();
    await expect(page.locator(".k-playground-reports-view[data-state=locked]")).toBeVisible();
    await expect(secret).toHaveCount(0);
    expect(views).toBe(1);

    // Both are now inside. Unlock in A again, then leave in B. The view of A
    // reloads first, and a click before that would reach the old view's button.
    await page.evaluate(() => window.panel.plugins.thirdParty.sudo.refreshed());
    await viewButton(page).click();
    await submitPassword(page);
    await expect(secret).toBeVisible();
    await expect(other.locator(".k-playground-reports-secret")).toBeVisible();
    await other.evaluate(() => window.panel.view.open("site"));
    await expect(page.locator(".k-playground-reports-view[data-state=locked]")).toBeVisible();
    await expect(secret).toHaveCount(0);
    await expect(menuButton(page)).toHaveAttribute("aria-label", "Lock");
    await expect(viewButton(page)).toContainText("Unlock");
  });

  test("a forced state load after navigation supersedes the earlier response", async ({ page }) => {
    await login(page);
    await page.evaluate(() => window.panel.view.open("reports"));
    await unlockWithPassword(page);
    await expect(page.locator(".k-playground-reports-secret")).toBeVisible();

    let release!: () => void;
    const delayed = new Promise<void>(resolve => { release = resolve; });
    let captured!: () => void;
    const received = new Promise<void>(resolve => { captured = resolve; });
    await page.route(/\/api\/sudo(?:\?|$)/, async route => {
      const response = await route.fetch();
      captured();
      await delayed;
      await route.fulfill({ response });
    }, { times: 1 });

    const older = page.evaluate(
      () => window.panel.plugins.thirdParty.sudo.load({ force: true }),
    );
    await received;
    const allowed = () => page.evaluate(() => window.panel.plugins.thirdParty.sudo.allows("area:reports"));
    try {
      await page.evaluate(() => window.panel.view.open("site"));
      await expect.poll(allowed).toBe(false);
    } finally {
      release();
      await older;
    }
    expect(await allowed()).toBe(false);
  });

  test("locks itself after inactivity, and activity keeps it unlocked", async ({ page }) => {
    await page.clock.install();
    await login(page);
    await page.goto("/panel/pages/vault");
    await unlockWithPassword(page);
    await expect(page.locator(".k-page-view")).toBeVisible();

    await page.clock.fastForward("02:00");
    await expect(menuButton(page).locator(".k-button-badge")).toHaveText("3:00");

    await page.mouse.click(700, 500);
    await page.clock.fastForward("00:02");
    await expect(menuButton(page).locator(".k-button-badge")).toHaveText(/^4:5\d$/);

    // Only the browser clock advances. The server still holds the grant,
    // just as it would after another tab extended it.
    const timeoutCheck = page.waitForResponse(response => new URL(response.url()).pathname.endsWith("/sudo/lock"));
    await page.clock.fastForward("05:05");
    await timeoutCheck;
    await expect(menuButton(page).locator(".k-button-badge")).toHaveText(/^(5:00|4:5\d)$/);
    await expect(page.locator(".k-page-view")).toBeVisible();

    // End the fixture's server grant without notifying the browser. The
    // next timeout check must apply the locked state and reload the view.
    await api(page, "post", "sudo/lock");
    await page.clock.fastForward("05:05");
    await expect(page.locator(".k-sudo-view")).toBeVisible();
    await expect(menuButton(page)).toHaveAttribute("aria-label", "Unlock");
    await expect(page.locator(".k-panel-notification")).toContainText("locked after inactivity");
  });

  test("activity starts the countdown again at the full timeout", async ({ page }) => {
    await page.clock.install();
    await login(page);
    await page.goto("/panel/pages/vault");
    await unlockWithPassword(page);

    // Stop time half a second after the last tick, so that a click lands between two ticks.
    await page.clock.pauseAt(await page.evaluate(() => Date.now() + 1000));
    const gap = await page.evaluate(
      () => Date.now() - window.panel.plugins.thirdParty.sudo.state.now,
    );
    if (gap < 500) await page.clock.runFor(500 - gap);

    await page.mouse.click(700, 500);
    await expect(menuButton(page).locator(".k-button-badge")).toHaveText("5:00");
  });

  test("a duration ends sudo mode while the user is active", async ({ page }) => {
    // A site that allows seven minutes.
    const grant = { expiresIn: 300, endsIn: 420 };
    const seen = await reportGrant(page, grant);

    await page.clock.install();
    await login(page);
    await page.goto("/panel/pages/vault");
    await unlockWithPassword(page);
    await expect(page.locator(".k-page-view")).toBeVisible();
    await expect(menuButton(page)).toHaveAttribute("title", /without activity/);

    // Activity extends the countdown, but only up to the limit.
    await page.clock.fastForward("03:00");
    await expect(menuButton(page).locator(".k-button-badge")).toHaveText(/^(2:00|1:5\d)$/);
    Object.assign(grant, { expiresIn: 240, endsIn: 240 });
    const touched = page.waitForResponse((response) => response.url().includes("/sudo/touch"));
    await page.mouse.click(700, 500);
    await expect(menuButton(page).locator(".k-button-badge")).toHaveText(/^(4:00|3:5\d)$/);
    await touched;
    await expect(menuButton(page)).toHaveAttribute("title", /even while you are active/);

    // From then on, activity neither resets it nor reaches the server.
    await page.clock.fastForward("01:00");
    await page.mouse.click(700, 500);
    await page.clock.fastForward("00:10");
    await expect(menuButton(page).locator(".k-button-badge")).toHaveText(/^2:(50|4\d)$/);
    expect(seen.touches).toBe(1);

    // End the fixture's server grant without notifying the browser.
    await api(page, "post", "sudo/lock");
    await page.clock.fastForward("03:00");
    await expect(page.locator(".k-sudo-view")).toBeVisible();
    await expect(page.locator(".k-panel-notification")).toContainText("the time was up");
  });

  test("a notice announces the lock after inactivity, and activity takes it back", async ({ page }) => {
    await page.clock.install();
    await login(page);
    await page.goto("/panel/pages/vault");
    await unlockWithPassword(page);
    const notice = page.locator(".k-panel-notification");
    const badge = menuButton(page).locator(".k-button-badge");

    await page.clock.fastForward("04:25");
    await expect(badge).toHaveText(/^0:3\d$/);
    await expect(notice).toHaveCount(0);

    await page.clock.runFor(8000);
    await expect(notice).toContainText("Click or press a key to stay unlocked");
    await expect(notice).toHaveAttribute("data-theme", "notice");

    await page.keyboard.press("Shift");
    await page.clock.runFor(100);
    await expect(notice).toHaveCount(0);
    await expect(badge).toHaveText(/^(5:00|4:5\d)$/);

    // Nothing protected is open, so the lock takes nothing away.
    await page.goto("/panel/languages");
    await expect(badge).toBeVisible();
    await page.clock.fastForward("04:35");
    await expect(badge).toHaveText(/^0:[12]\d$/);
    await expect(notice).toHaveCount(0);
  });

  test("the notice leaves an open dialog alone, and the click that takes it back lands", async ({ page }) => {
    await page.clock.install();
    await login(page);
    await page.goto("/panel/pages/vault");
    await unlockWithPassword(page);
    await page.evaluate(() => window.panel.dialog.open("pages/vault/changeTitle"));
    const input = page.locator(".k-dialog input").first();
    const notice = page.locator(".k-dialog-notification");
    await input.fill("Half typed");

    await page.clock.fastForward("04:35");
    await expect(notice).toContainText("Click or press a key to stay unlocked");
    await expect(input).toBeFocused();
    await expect(input).toHaveValue("Half typed");

    // The dialog moves without the notice, so it waits for a slow click too.
    const cancel = page.locator(".k-dialog-footer button").first();
    await cancel.hover();
    await page.mouse.down();
    await page.clock.runFor(2000);
    await expect(menuButton(page).locator(".k-button-badge")).toHaveText(/^4:5\d$/);
    await expect(notice).toHaveCount(1);
    await page.mouse.up();
    await expect(page.locator(".k-dialog")).toHaveCount(0);
    await page.clock.runFor(1000);
    await expect(page.locator(".k-panel-notification")).toHaveCount(0);
  });

  test("a notice announces the end of the duration until the user closes it", async ({ page }) => {
    // A site that allows five minutes, whatever the activity.
    await reportGrant(page, { expiresIn: 300, endsIn: 300 });
    await page.clock.install();
    await login(page);
    await page.goto("/panel/pages/vault");
    await unlockWithPassword(page);
    const notice = page.locator(".k-panel-notification");

    await page.clock.fastForward("04:05");
    await expect(notice).toContainText("Finish what you are doing");

    // Activity cannot prevent this lock, so the notice stays.
    await page.keyboard.press("Shift");
    await page.clock.runFor(1500);
    await expect(notice).toContainText("Finish what you are doing");

    // Kirby's notice after saving covers it, and it comes back.
    await page.evaluate(() => window.panel.notification.success("Saved"));
    await page.clock.runFor(2000);
    await expect(notice).toHaveText("Saved");
    await page.clock.runFor(4000);
    await expect(notice).toContainText("Finish what you are doing");

    // It moves into a dialog that opens. Closed there, it stays closed.
    await page.evaluate(() => window.panel.dialog.open("pages/vault/changeTitle"));
    await page.clock.runFor(1500);
    const inDialog = page.locator(".k-dialog-notification");
    await expect(inDialog).toContainText("Finish what you are doing");
    await inDialog.locator("button").click();
    await page.clock.runFor(1500);
    await expect(inDialog).toHaveCount(0);
    await page.keyboard.press("Escape");
    await page.clock.runFor(1500);
    await expect(page.locator(".k-dialog")).toHaveCount(0);
    await expect(notice).toHaveCount(0);
  });

  test("a lock by hand takes the notice back", async ({ page }) => {
    await reportGrant(page, { expiresIn: 300, endsIn: 300 });
    await page.clock.install();
    await login(page);
    await page.goto("/panel/pages/vault");
    await unlockWithPassword(page);

    await page.clock.fastForward("04:05");
    await expect(page.locator(".k-panel-notification")).toContainText("locks soon");
    await menuButton(page).click();
    await expect(page.locator(".k-sudo-view")).toBeVisible();
    await expect(page.locator(".k-panel-notification")).toHaveCount(0);
  });

  test("adding a passkey or authenticator needs sudo mode", async ({ page }) => {
    await login(page);
    await page.goto("/panel/account");

    await page.evaluate(() => window.panel.drawer.open("account/security/method/webauthn"));
    await expect(page.locator(".k-sudo-drawer")).toBeVisible();

    await page.locator(".k-sudo-drawer .k-sudo-locked-button").click();
    await submitPassword(page);

    await expect(page.locator(".k-drawer").last()).toContainText("Create a new passkey");
    await page.keyboard.press("Escape");
    await menuButton(page).click();
  });

  test("refuses protected API requests while locked", async ({ page }) => {
    await login(page);

    expect(await api(page, "get", "pages/vault")).toEqual({ status: 423, key: "error.grommasdietz.sudo.required" });
    expect((await api(page, "post", "site/changes/save", { apikey: "TEST-attacker" })).status).toBe(423);
    expect((await api(page, "patch", "site", { apikey: "TEST-attacker" })).status).toBe(423);
    expect((await api(page, "post", "account/changes/save", { iban: "TEST-attacker" })).status).toBe(423);

    // Other fields stay editable.
    expect((await api(page, "post", "site/changes/save", { notes: "TEST-notes" })).status).toBe(200);
    expect((await api(page, "post", "site/changes/discard")).status).toBe(200);

    expect((await api(page, "post", "sudo/unlock", { method: "password", input: "TEST-wrong" })).status).toBe(403);
    expect((await api(page, "post", "sudo/unlock", { method: "password", input: "playwright" })).status).toBe(200);
    expect((await api(page, "get", "pages/vault")).status).toBe(200);
    expect((await api(page, "post", "sudo/lock")).status).toBe(200);
  });

  // Runs last: the passkey changes the methods of the account.
  test("a passkey unlocks directly and its dismissal leaves the view locked", async ({ page, context }) => {
    const cdp = await context.newCDPSession(page);
    await cdp.send("WebAuthn.enable");
    await cdp.send("WebAuthn.addVirtualAuthenticator", {
      options: {
        protocol: "ctap2",
        transport: "internal",
        hasResidentKey: true,
        hasUserVerification: true,
        isUserVerified: true,
        automaticPresenceSimulation: true,
      },
    });

    await login(page);

    // Adding a passkey needs sudo mode, then Kirby's own account settings create it.
    await page.goto("/panel/account");
    await unlockWithPassword(page);
    await page.locator(".k-view-buttons button").last().click();
    await page.locator(".k-dropdown-content").getByText("Security", { exact: true }).click();
    await page.locator(".k-drawer").getByText("Passkeys").first().click();
    await page.locator(".k-drawer").last().getByRole("button", { name: "Create" }).click();
    await expect(page.locator(".k-drawer").last()).toContainText("#1");
    await page.keyboard.press("Escape");
    await page.keyboard.press("Escape");
    await menuButton(page).click();
    await expect(menuButton(page)).toHaveAttribute("aria-label", "Unlock");

    await page.goto("/panel/pages/vault");
    await expect(page.locator(".k-sudo-view")).toBeVisible();

    await menuButton(page).hover();
    await menuButton(page).click();

    await expect(page.locator(".k-page-view")).toBeVisible();
    await expect(dialog(page)).toHaveCount(0);
    await expect(page.locator(".k-panel-notification")).toContainText("Unlocked for 5 minutes");

    await menuButton(page).click();
    const lockedView = page.locator(".k-sudo-view");
    await expect(lockedView.getByRole("heading", { name: "Vault" })).toBeVisible();
    await expect(menuButton(page)).toHaveAttribute("aria-label", "Unlock");
    await page.evaluate(() => {
      Object.defineProperty(navigator.credentials, "get", {
        configurable: true,
        value: async () => {
          throw new DOMException("Dismissed", "NotAllowedError");
        },
      });
    });

    const unlock = viewButton(page);
    await unlock.click();
    await expect(page.locator(".k-panel-notification")).toContainText("Choose Unlock again");
    await expect(dialog(page)).toHaveCount(0);
    await expect(lockedView).toBeVisible();
    expect((await api(page, "get", "pages/vault")).status).toBe(423);

    await unlock.click();
    await expect(dialog(page).locator("input[type=password]")).toBeVisible();
    await expect(dialog(page)).not.toContainText("Activity in the Panel");
    await submitPassword(page);
    await expect(page.locator(".k-page-view")).toBeVisible();
  });
});
