import { execFileSync } from "node:child_process";
import path from "node:path";
import { expect, type Locator, type Page } from "@playwright/test";

export const EMAIL = process.env.KIRBY_USER_EMAIL ?? "admin@kirby-sudo.test";
export const PASSWORD = process.env.KIRBY_USER_PASSWORD ?? "playwright";

// Playwright runs from the repository root, like playwright.config.ts assumes.
const root = process.cwd();

/** Resets accounts and sessions, so that no passkey of an earlier run is left. */
export function seed(): void {
  execFileSync("php", [path.join(root, "tools", "seed-playground.php")], {
    cwd: root,
    stdio: "ignore",
    env: { ...process.env },
  });
}

export async function login(page: Page): Promise<void> {
  await page.goto("/panel/login");
  await page.getByLabel("Email").fill(EMAIL);
  await page.getByLabel("Password").fill(PASSWORD);
  await page.getByRole("button", { name: "Log in" }).click();
  await expect(page).toHaveURL(/\/panel\/site/);
}

export function menuButton(page: Page): Locator {
  return page.locator(".k-panel-menu .k-sudo-menu-button");
}

/** The view button in the header of the current view. */
export function viewButton(page: Page): Locator {
  return page.locator(".k-header .k-sudo-view-button");
}

export function dialog(page: Page): Locator {
  return page.locator(".k-sudo-dialog");
}

/** Unlocks with the password in the unlock dialog that is already open. */
export async function submitPassword(page: Page, password = PASSWORD) {
  await dialog(page).locator("input[type=password]").fill(password);
  await dialog(page).locator(".k-dialog-footer button[type=submit]").click();
}

export async function unlockWithPassword(page: Page): Promise<void> {
  await menuButton(page).click();
  await submitPassword(page);
  await expect(menuButton(page)).toHaveAttribute("aria-label", "Lock");
}

export async function viewComponent(page: Page): Promise<string> {
  return page.evaluate(() => window.panel.view.component as string);
}

/** Calls the Kirby API through the Panel, with its session and CSRF token. */
export async function api(
  page: Page,
  method: "get" | "post" | "patch",
  path: string,
  body?: Record<string, unknown>,
): Promise<{ status: number; key?: string }> {
  return page.evaluate(
    async ([method, path, body]) => {
      try {
        await window.panel.api[method](path, body);
        return { status: 200 };
      } catch (error) {
        type Failure = {
          response?: { status: number; json?: { key?: string } };
        };
        const response = (error as Failure).response;
        return { status: response?.status ?? 0, key: response?.json?.key };
      }
    },
    [method, path, body] as const,
  );
}

/**
 * Reports a time limit for the grant, as the server of a site with another
 * `duration` would. The playground sets none. Change `grant` along the way.
 */
export async function reportGrant(
  page: Page,
  grant: { expiresIn: number; endsIn: number },
): Promise<{ touches: number }> {
  const seen = { touches: 0 };

  await page.route(/\/api\/sudo(\/\w+)?(\?|$)/, async (route) => {
    if (route.request().url().includes("/sudo/touch")) seen.touches++;
    const response = await route.fetch();
    const json = await response.json();
    await route.fulfill({
      response,
      json: json.unlocked === true ? { ...json, ...grant } : json,
    });
  });

  return seen;
}

declare global {
  interface Window {
    // The Panel exposes its state on `window.panel`.
    // eslint-disable-next-line @typescript-eslint/no-explicit-any
    panel: any;
  }
}
