const assert = require('node:assert/strict');
const { chromium } = require('playwright-core');

const baseUrl = process.env.CRM_BASE_URL || 'https://127.0.0.1:18443/crm';
const chromePath = process.env.CHROME_BIN || '/usr/bin/google-chrome';
const search = 'Pagination fixture #';
const status = 'Σε εξέλιξη';
const fixtureTitle = (number) => search + String(number).padStart(2, '0');
const ascending = (count) => Array.from({ length: count }, (_, index) => index + 1);

async function follow(page, control) {
  const [response] = await Promise.all([page.waitForNavigation(), control.click()]);
  assert.equal(response.status(), 200);
}

async function observeUpwardScroll(link, pageSize) {
  await link.scrollIntoViewIfNeeded();
  await pageSize.evaluate((selector) => {
    const initialY = window.scrollY;
    const resultsY = initialY + selector.getBoundingClientRect().top;
    sessionStorage.removeItem('tasks-pagination-scrolled');
    sessionStorage.removeItem('tasks-pagination-reached-results');
    window.addEventListener('scroll', () => {
      if (window.scrollY > resultsY + 20 && window.scrollY < initialY - 5) {
        sessionStorage.setItem('tasks-pagination-scrolled', 'yes');
      }
    }, { passive: true });
    window.addEventListener('pagehide', () => {
      if (Math.abs(window.scrollY - resultsY) <= 40) {
        sessionStorage.setItem('tasks-pagination-reached-results', 'yes');
      }
    }, { once: true });
  });
}

(async () => {
  const browser = await chromium.launch({
    executablePath: chromePath,
    headless: true,
    args: ['--no-sandbox'],
  });
  try {
    const page = await browser.newPage({
      ignoreHTTPSErrors: true,
      viewport: { width: 1440, height: 900 },
    });
    await page.goto(`${baseUrl}/login.php`);
    await page.locator('input[name="username"]').fill('w01-fake-user');
    await page.locator('input[name="password"]').fill('W01-Fictional-Password-2026');
    await follow(page, page.locator('button[type="submit"]'));
    assert.equal(page.url(), `${baseUrl}/index.php`);

    const filters = new URLSearchParams({ search, status });
    const response = await page.goto(`${baseUrl}/tasks.php?${filters}`);
    assert.equal(response.status(), 200);
    const desktopTitles = page.locator('.desktop-table tbody .tasks-table-title');
    const mobileTitles = page.locator('.mobile-cards .mobile-card-title');
    const checkTitles = async (expected) => {
      const titles = expected.map(fixtureTitle);
      assert.equal(await desktopTitles.count(), titles.length, 'render only the current page of task rows');
      assert.deepEqual((await desktopTitles.allTextContents()).map((value) => value.trim()), titles);
      assert.deepEqual(await mobileTitles.allTextContents(), titles);
    };

    const newestFirst = ascending(52).reverse();
    await checkTitles(newestFirst.slice(0, 50));
    const pageSize = page.getByRole('combobox', { name: 'Εργασίες ανά σελίδα' });
    assert.equal(await pageSize.count(), 1, 'provide a page size selector');
    const sizes = await pageSize.locator('option').allTextContents();
    assert.deepEqual(sizes.map((size) => size.trim()), ['25', '50', '100']);
    assert.equal(await pageSize.inputValue(), '50');
    const headers = page.locator('.desktop-table thead th');
    assert.equal(await headers.locator('.table-sort-link').count(), 8);
    assert.equal(await headers.filter({ hasText: 'Ενέργειες' }).locator('a, button').count(), 0);
    assert.equal(await headers.filter({ hasText: 'Ημ/νία' }).getAttribute('aria-sort'), 'descending');
    const checkResultsPosition = async (mobile = false) => {
      assert.equal(new URL(page.url()).hash, '#task-results', 'page links should return to the start of the task results');
      const results = await page.locator('#task-results').boundingBox();
      const size = await pageSize.boundingBox();
      const firstResult = await (mobile ? mobileTitles.first() : headers.first()).boundingBox();
      assert.ok(results && results.y >= -1 && results.y <= 32, 'the results should start near the top of the viewport');
      assert.ok(size && size.y >= 0 && size.y + size.height <= 120, 'the page size selector should be near the top');
      assert.ok(firstResult && firstResult.y >= 0 && firstResult.y + firstResult.height <= 200,
        'the table heading or first card should be near the top');
    };
    const balance = headers.filter({ hasText: 'Υπόλοιπο' });
    await follow(page, balance.getByRole('link'));
    assert.equal(await balance.getAttribute('aria-sort'), 'ascending');
    await checkTitles([...ascending(49), 52]);

    const pageTwo = page.getByRole('link', { name: '2', exact: true });
    await observeUpwardScroll(pageTwo, pageSize);
    await follow(page, pageTwo);
    await checkResultsPosition();
    assert.equal(await page.evaluate(() => sessionStorage.getItem('tasks-pagination-scrolled')), 'yes',
      'the previous page should scroll upward through intermediate positions before navigating');
    assert.equal(await page.evaluate(() => sessionStorage.getItem('tasks-pagination-reached-results')), 'yes',
      'the previous page should reach the results before navigating');
    assert.equal(new URL(page.url()).searchParams.get('page'), '2');
    assert.equal(await page.locator('[aria-current="page"]').innerText(), '2');
    assert.equal(await balance.getAttribute('aria-sort'), 'ascending');
    assert.equal(await page.locator('input[name="search"]').inputValue(), search);
    assert.equal(await page.locator('select[name="status"]').inputValue(), status);
    await checkTitles([51, 50]);

    await follow(page, balance.getByRole('link'));
    assert.equal(await balance.getAttribute('aria-sort'), 'descending');
    assert.equal(new URL(page.url()).searchParams.get('page') ?? '1', '1');
    await checkTitles(newestFirst.slice(0, 50));

    await page.setViewportSize({ width: 390, height: 844 });
    await page.emulateMedia({ reducedMotion: 'reduce' });
    await observeUpwardScroll(pageTwo, pageSize);
    await follow(page, pageTwo);
    await checkResultsPosition(true);
    assert.equal(await page.evaluate(() => sessionStorage.getItem('tasks-pagination-scrolled')), null,
      'reduced-motion navigation should skip the upward scroll animation');
    await page.emulateMedia({ reducedMotion: 'no-preference' });
    assert.equal(await mobileTitles.first().isVisible(), true);
    assert.equal(await page.locator('[aria-current="page"]').isVisible(), true);
    await checkTitles([2, 1]);
    await follow(page, page.locator('.filter-btn'));
    assert.equal(new URL(page.url()).searchParams.get('page') ?? '1', '1');
    assert.equal(await balance.getAttribute('aria-sort'), 'descending');
    await checkTitles(newestFirst.slice(0, 50));

    const invalid = new URLSearchParams(filters);
    invalid.set('sort[]', 'balance');
    invalid.set('dir[]', 'asc');
    invalid.set('page[]', '2');
    assert.equal((await page.goto(`${baseUrl}/tasks.php?${invalid}`)).status(), 200);
    assert.equal(await headers.filter({ hasText: 'Ημ/νία' }).getAttribute('aria-sort'), 'descending');
    await checkTitles(newestFirst.slice(0, 50));

    assert.equal((await page.goto(`${baseUrl}/tasks.php?${filters}&page=999`)).status(), 200);
    assert.equal(await page.locator('[aria-current="page"]').innerText(), '2');
    await checkTitles([2, 1]);

    for (const [searchTerm, expected] of [[fixtureTitle(1), [1]], [fixtureTitle(99), []]]) {
      const shortList = new URLSearchParams({ search: searchTerm, status, page: '2' });
      assert.equal((await page.goto(`${baseUrl}/tasks.php?${shortList}`)).status(), 200);
      await checkTitles(expected);
      assert.equal(await page.locator('[aria-current="page"], a[href*="page="]').count(), 0);
    }

    await page.setViewportSize({ width: 1440, height: 900 });
    const changePageSize = async (size) => {
      const [navigation] = await Promise.all([page.waitForNavigation(), pageSize.selectOption(size)]);
      assert.equal(navigation.status(), 200);
      assert.equal(await pageSize.inputValue(), size);
      assert.equal(new URL(page.url()).searchParams.get('page') ?? '1', '1');
      assert.equal(await page.locator('input[name="search"]').inputValue(), search);
      assert.equal(await page.locator('select[name="status"]').inputValue(), status);
    };

    assert.equal((await page.goto(`${baseUrl}/tasks.php?${filters}&sort=balance&dir=asc&page=2`)).status(), 200);
    const balancesAscending = [...ascending(49), 52, 51, 50];
    await changePageSize('25');
    assert.equal(await balance.getAttribute('aria-sort'), 'ascending');
    await checkTitles(balancesAscending.slice(0, 25));
    await follow(page, pageTwo);
    assert.equal(await pageSize.inputValue(), '25');
    await checkTitles(balancesAscending.slice(25, 50));
    await follow(page, balance.getByRole('link'));
    assert.equal(await pageSize.inputValue(), '25');
    assert.equal(await balance.getAttribute('aria-sort'), 'descending');
    await checkTitles(newestFirst.slice(0, 25));

    await follow(page, pageTwo);
    await page.setViewportSize({ width: 390, height: 844 });
    assert.equal(await pageSize.isVisible(), true);
    await changePageSize('100');
    assert.equal(await balance.getAttribute('aria-sort'), 'descending');
    await checkTitles(newestFirst);
    assert.equal(await page.locator('[aria-current="page"], a[href*="page="]').count(), 0);
    await page.locator('select[name="status"]').selectOption('Ολοκληρωμένη');
    await follow(page, page.locator('.filter-btn'));
    assert.equal(await pageSize.inputValue(), '100');
    await checkTitles([53]);

    assert.equal((await page.goto(`${baseUrl}/tasks.php?${filters}&page_size=75`)).status(), 200);
    assert.equal(await pageSize.inputValue(), '50');
    await checkTitles(newestFirst.slice(0, 50));

    console.log('PASS Tasks filters, sorting, page sizes, and pagination scrolling work on desktop and mobile');
  } finally {
    await browser.close();
  }
})().catch((error) => {
  console.error(error);
  process.exitCode = 1;
});
