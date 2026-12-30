import { expect, type FrameLocator, type Locator, type Page } from '@playwright/test';

/** The owner every install under test has. */
export const EMAIL = process.env.CMS_E2E_EMAIL ?? 'owner@semitexa.test';
const PASSWORD = process.env.CMS_E2E_PASSWORD ?? '';

export async function signIn(page: Page): Promise<void> {
    await page.goto('/os/login', { waitUntil: 'domcontentloaded' });
    await page.locator('input[name="email"]').fill(EMAIL);
    await page.locator('input[name="password"]').fill(PASSWORD);
    await Promise.all([
        page.waitForURL((url) => !url.pathname.endsWith('/login')),
        page.locator('form button[type="submit"]').first().click(),
    ]);
}

/** The shell with no window of an earlier visit in it: they are kept per account. */
export async function emptyDesktop(page: Page): Promise<void> {
    await page.evaluate(async () => {
        const token = decodeURIComponent((document.cookie.split(/;\s*/).find((c) => c.startsWith('XSRF-TOKEN=')) ?? '').slice(11));
        const kept = ((await (await fetch('/os/dialogs', { headers: { Accept: 'application/json' } })).json()).dialogs ?? []) as { id: string }[];
        for (const { id } of kept) {
            await fetch('/os/dialog/close', { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-Token': token }, body: JSON.stringify({ id }) });
        }
    });
    await page.goto('/os', { waitUntil: 'domcontentloaded' });
    const assistant = await page.evaluate(() => JSON.parse(document.getElementById('os-boot')?.textContent || '{}').features?.assistant !== false);
    if (assistant) await page.locator('.os-modebtn[data-mode="focus"]').click();
    await expect(page.locator('#launcher-input')).toBeVisible({ timeout: 10_000 });
}

export const windows = (page: Page): Locator => page.locator('#wm-layer .os-win');

/** The page inside the newest window, once there are `count` of them. */
export async function newest(page: Page, count: number): Promise<FrameLocator> {
    await expect(windows(page)).toHaveCount(count, { timeout: 15_000 });

    return windows(page).nth(count - 1).frameLocator('iframe');
}
