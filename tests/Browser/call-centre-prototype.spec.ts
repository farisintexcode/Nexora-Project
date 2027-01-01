import { expect, test } from './fixtures';

test('admin creates schedules filters and controls simulated campaigns', async ({ page }) => {
    const password = process.env.DCMS_E2E_PASSWORD;
    const admin = process.env.DCMS_E2E_ADMIN_EMAIL;
    test.skip(!password || !admin, 'Requires an isolated synthetic Admin account.');
    const errors: string[] = [];
    page.on('pageerror', error => errors.push(error.message));
    await page.goto('/login');
    await page.getByLabel('Email', { exact: true }).fill(admin!);
    await page.getByLabel('Password', { exact: true }).fill(password!);
    await page.getByRole('button', { name: 'Sign in', exact: true }).click();
    await expect(page).toHaveURL(/\/admin$/);

    await page.goto('/admin/communications/campaigns/create');
    const next = page.getByRole('button', { name: 'Continue', exact: true });
    await next.click();
    await expect(page.getByRole('alert').filter({ hasText: 'Enter a campaign name.' })).toBeVisible();
    await page.getByLabel('Campaign name', { exact: true }).fill('Synthetic SMS campaign');
    await next.click();
    await page.getByRole('radio', { name: /^SMS/ }).check();
    await next.click();
    await page.getByRole('combobox', { name: 'Assignment', exact: true }).selectOption('ASG-26-0001');
    await page.getByRole('button', { name: /^Select all \d+ eligible customers$/ }).click();
    await next.click();
    await next.click();
    await next.click();
    await page.getByRole('button', { name: 'Confirm and launch', exact: true }).click();
    await page.getByRole('button', { name: 'Launch campaign', exact: true }).click();
    const details = page.getByRole('dialog', { name: 'Campaign details' });
    await expect(details.getByRole('heading', { name: 'Synthetic SMS campaign' })).toBeVisible();
    await details.getByRole('button', { name: 'Pause campaign' }).click();
    await expect(details.getByText('Paused', { exact: true })).toBeVisible();
    await details.getByRole('button', { name: 'Close' }).click();

    // One day must exclude campaigns scheduled for later days, although the calendar sets both dates separately.
    await page.getByRole('button', { name: /^Filters/ }).click();
    await page.locator('#campaign-date').click();
    await page.locator('.date-range-day[data-today="true"]:visible').dblclick();
    await expect(page.locator('.data-table tbody tr')).toHaveCount(2);

    for (const path of ['communications/overview', 'communications/email', 'communications/reports', 'call-centre', 'call-centre/smart-dialer', 'call-centre/call-logs', 'call-centre/reports']) {
        await page.goto(`/admin/${path}`);
        await expect(page.getByText('Prototype with sample data.')).toBeVisible();
        expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBeTruthy();
    }
    // Campaigns stay in their own section.
    await page.goto('/admin/call-centre/campaigns');
    await expect(page.locator('.data-table tbody tr').first()).toBeVisible();
    await page.getByLabel('Search campaigns', { exact: true }).fill('Synthetic SMS campaign');
    await expect(page.locator('.data-table tbody tr')).toHaveCount(0);
    expect(errors).toEqual([]);
});
