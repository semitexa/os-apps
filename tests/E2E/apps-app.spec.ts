import { expect, test, type FrameLocator, type Locator, type Page } from '@playwright/test';
import { EMAIL, emptyDesktop, newest, signIn } from './support/shell';

/**
 * tk-os-apps-package: the owner opens Apps from the launcher, restricts one app in a window of its
 * own, makes a group and gives the app to it. The list behind says what changed without being asked.
 * Everything is put back at the end, by the same windows.
 */
const APP = 'Notes';

// The form component names the block around its form; the state's fieldset bears the same words.
const form = (frame: FrameLocator, name: string) => frame.getByRole('group', { name }).first();

/** A press where another window may lie over it: this is about the windows' words to each other, not about their places. */
const press = (target: Locator) => target.evaluate((element: HTMLElement) => element.click());

async function setState(frame: FrameLocator, choice: RegExp): Promise<void> {
    await press(frame.getByRole('radio', { name: choice }));
    await press(form(frame, 'Who opens it on this site').getByRole('button'));
}

async function badge(frame: FrameLocator, said: string): Promise<void> {
    await expect(frame.locator('.apps-head [ui~="badge"]')).toHaveText(said, { timeout: 15_000 });
}

async function start(page: Page): Promise<FrameLocator> {
    await signIn(page);
    await emptyDesktop(page);
    await page.locator('.os-launcher-default [data-act="open-dialog"][data-skill="Apps"]').first().click();

    return newest(page, 1);
}

test('an owner restricts an app and gives it to a group, each in a window of its own', async ({ page }) => {
    test.setTimeout(120_000);
    const list = await start(page);
    const row = list.locator(`[data-app="${APP}"]`);
    await expect(row).toBeVisible({ timeout: 15_000 });
    await expect(list.locator('[data-app="Settings"]'), 'nobody can be shut out of it').toContainText('Always there');

    await row.click();
    const app = await newest(page, 2);
    if (!(await app.getByRole('radio', { name: /^Not set/ }).isChecked())) await setState(app, /^Not set/); // a run that stopped half way
    await badge(app, 'Not set');
    await expect(row.locator('.apps-end')).toHaveText('Not set', { timeout: 10_000 });
    await expect(row, 'the list keeps its page').toBeVisible();

    await setState(app, /^Restricted/);
    await badge(app, 'Restricted');
    await expect(row.locator('.apps-end'), 'the list in the other window knows').toHaveText('Restricted', { timeout: 10_000 });

    // The owner opens every app, so there is nobody to give it to by the owner's own address.
    await app.locator('#grant-email').fill(EMAIL);
    await form(app, 'Give the app to a person').getByRole('button').click();
    await expect(form(app, 'Give the app to a person')).toContainText('has no account', { timeout: 10_000 });
    await app.locator('#grant-email').fill(''); // a page with something typed on it would not draw itself anew below

    // A group is made in its own window, under a name the store can keep.
    const name = `e2e-${Date.now().toString(36)}`;
    await press(list.getByRole('link', { name: 'Groups', exact: true }));
    const groups = await newest(page, 3);
    await groups.locator('#new-name').fill('каса');
    await press(form(groups, 'New group').getByRole('button'));
    await expect(form(groups, 'New group')).toContainText('A name of a group is made of', { timeout: 10_000 });
    await groups.locator('#new-name').fill(name);
    await press(form(groups, 'New group').getByRole('button'));
    await expect(groups.locator('[data-apps-group] h1')).toHaveText(name, { timeout: 15_000 });

    // The app's window offers it now, and gives itself to it; the group says what it opens.
    await app.locator('#grant-group').selectOption({ label: name });
    await press(form(app, 'Give the app to a group').getByRole('button'));
    const held = app.locator('[data-apps-holder="role"]', { hasText: name });
    await expect(held).toBeVisible({ timeout: 15_000 });
    await expect(row.locator('.apps-end')).toContainText('groups: 1', { timeout: 10_000 });
    await expect(groups.locator('[data-apps-group] + p')).toHaveText(`Opens: ${APP}`, { timeout: 10_000 });

    await press(held.getByRole('button', { name: 'Take back' }));
    await expect(app.locator('[data-apps-nobody]')).toBeVisible({ timeout: 15_000 });
    await setState(app, /^Not set/);
    await badge(app, 'Not set');
    await expect(row.locator('.apps-end')).toHaveText('Not set', { timeout: 10_000 });
    await press(app.locator('[data-apps-history] summary'));
    await expect(app.locator('[data-apps-history] li').first()).toContainText('set to “Not set”');
});
