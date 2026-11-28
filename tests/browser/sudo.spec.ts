import { expect, test } from "@playwright/test";
import {
  api,
  dialog,
  login,
  menuButton,
  seed,
  submitPassword,
  unlockWithPassword,
  viewComponent,
} from "./sudo";

// The playground protects the `system` area by config, the `vault` page by
// blueprint, the `apikey` site field and the `iban` user field by field.
test.describe.configure({ mode: "serial" });

test.beforeAll(() => seed());

test.describe("Sudo mode", () => {
  test("adds the lock button above Log out", async ({ page }) => {
    await login(page);

    const items = page.locator(".k-panel-menu-buttons").last().locator(".k-panel-menu-button");
    await expect(items).toHaveText(["Changes", "Your account", "Unlock", "Log out"]);
    await expect(menuButton(page)).toHaveAttribute("aria-label", "Unlock");
  });

  test("locks protected areas, pages and fields", async ({ page }) => {
    await login(page);

    // A protected field keeps its place but loses its value.
    await expect(page.locator(".k-sudo-field")).toHaveCount(1);
    await expect(page.locator(".k-sudo-field")).toContainText("API key");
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
    expect(await page.content()).not.toContain("vault-code-0815");

    await page.goto("/panel/system");
    await expect(page.locator(".k-sudo-view")).toBeVisible();

    await page.goto("/panel/account");
    await expect(page.locator(".k-sudo-field")).toContainText("IBAN");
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
    await expect(page.locator(".k-page-view")).toBeVisible();
    await expect(page.locator(".k-field-name-code input")).toHaveValue("vault-code-0815");
    await expect(menuButton(page).locator(".k-button-badge")).toHaveText("5:00");
    await expect(menuButton(page)).toContainText("Lock");

    await page.goto("/panel/site");
    await expect(page.locator(".k-field-name-apikey input")).toHaveValue("playground-api-key-4711");

    await page.goto("/panel/system");
    await expect(page.locator(".k-system-view")).toBeVisible();

    await menuButton(page).click();
    await expect(page.locator(".k-sudo-view")).toBeVisible();
    await expect(menuButton(page)).toHaveAttribute("aria-label", "Unlock");
  });

  test("the unlock button of a placeholder unlocks in place", async ({ page }) => {
    await login(page);

    await page.locator(".k-sudo-field .k-sudo-locked-button").click();
    await submitPassword(page);

    await expect(page.locator(".k-field-name-apikey input")).toHaveValue("playground-api-key-4711");
    expect(await viewComponent(page)).toBe("k-site-view");

    await menuButton(page).click();
    await expect(page.locator(".k-sudo-field")).toHaveCount(1);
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
    await other.goto("/panel/pages/vault");
    await expect(other.locator(".k-page-view")).toBeVisible();

    await menuButton(page).click();

    await expect(other.locator(".k-sudo-view")).toBeVisible();
    await expect(menuButton(other)).toHaveAttribute("aria-label", "Unlock");
    await other.close();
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

    await page.clock.fastForward("05:05");

    await expect(page.locator(".k-sudo-view")).toBeVisible();
    await expect(menuButton(page)).toHaveAttribute("aria-label", "Unlock");
    await expect(page.locator(".k-panel-notification")).toContainText("locked after inactivity");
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
  test("a passkey unlocks right away, without a dialog", async ({ page, context }) => {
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
  });
});
