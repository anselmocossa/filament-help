// help:record: plays the `record:` steps of a lesson in a headless browser and records the screen.
//
//     node record.mjs plan.json
//
// The plan is written by the artisan command: { base, login, steps, out, width, height }.
// Prints one JSON line: { "video": "<path of the .webm>", "start": <seconds to cut from the start> }.
//
// Playwright comes from the project (npm i -D playwright) or from FILAMENT_HELP_PLAYWRIGHT (the path
// of a playwright package). FILAMENT_HELP_CHROMIUM may point to a Chromium to use instead of the
// one Playwright downloads.
import { readFileSync, renameSync } from 'node:fs';
import { createRequire } from 'node:module';
import { join } from 'node:path';

const plan = JSON.parse(readFileSync(process.argv[2], 'utf8'));
const require = createRequire(join(process.cwd(), 'package.json'));

let playwright;

try {
    playwright = require(process.env.FILAMENT_HELP_PLAYWRIGHT || 'playwright');
} catch (error) {
    console.error('Playwright not found. Run `npm i -D playwright && npx playwright install chromium`, or set FILAMENT_HELP_PLAYWRIGHT.');
    process.exit(2);
}

const size = { width: plan.width || 1280, height: plan.height || 720 };
const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

function locate(page, target) {
    switch (target.kind) {
        case 'tag':
            return page.locator(`[data-help="${target.value.replace(/"/g, '\\"')}"]`).first();
        case 'button':
            return page.getByRole('button', { name: target.value, exact: true })
                .or(page.getByRole('link', { name: target.value, exact: true }))
                .first();
        case 'text':
            return page.getByText(target.value, { exact: true }).first();
        default:
            return page.locator(target.value).first();
    }
}

async function settle(page) {
    await page.waitForLoadState('networkidle', { timeout: 8000 }).catch(() => {});
    await sleep(600);
}

// A short ring around the element before acting on it, so the viewer sees where it happens.
async function point(element) {
    await element.scrollIntoViewIfNeeded();
    await element.evaluate((node) => {
        const previous = node.style.outline;
        node.style.outline = '3px solid rgb(22 163 74)';
        node.style.outlineOffset = '2px';
        setTimeout(() => { node.style.outline = previous; }, 700);
    });
    await sleep(700);
}

const browser = await playwright.chromium.launch(process.env.FILAMENT_HELP_CHROMIUM ? { executablePath: process.env.FILAMENT_HELP_CHROMIUM } : {});

try {
    // Sign in once, outside the recording.
    const signIn = await browser.newContext({ viewport: size });
    const signInPage = await signIn.newPage();
    const response = await signInPage.goto(plan.login);

    if (!response || response.status() >= 400 || new URL(signInPage.url()).pathname.endsWith('/login')) {
        throw new Error(`Sign-in failed (${response ? response.status() : 'no answer'}). Is the app running at ${plan.base} and not in production?`);
    }

    const state = await signIn.storageState();
    await signIn.close();

    const context = await browser.newContext({ viewport: size, storageState: state, colorScheme: 'light', recordVideo: { dir: plan.out, size } });
    const page = await context.newPage();
    const began = Date.now();
    let start = null;

    if (plan.steps[0]?.action !== 'open') {
        await page.goto(plan.base);
        await settle(page);
        start = (Date.now() - began) / 1000;
    }

    for (const [index, step] of plan.steps.entries()) {
        try {
            if (step.action === 'open') {
                await page.goto(plan.base.replace(/\/$/, '') + step.path);
                await settle(page);
                start ??= (Date.now() - began) / 1000;
                await sleep(900);
            } else if (step.action === 'click') {
                const element = locate(page, step.target);
                await point(element);
                await element.click();
                await settle(page);
            } else if (step.action === 'type') {
                let element = locate(page, step.target);
                const field = element.locator('input:not([type=hidden]), textarea, [contenteditable=true]').first();

                if (step.target.kind === 'tag' && (await field.count()) > 0) {
                    element = field;
                }

                await point(element);
                await element.click();
                // A field that already has a value (a 0 in a money field) is emptied first, so the
                // video shows what is typed and not "01500".
                if (await element.evaluate((node) => 'value' in node && node.value !== '').catch(() => false)) {
                    await element.fill('');
                }
                await element.pressSequentially(step.text, { delay: plan.typingDelay || 70 });
                await sleep(400);
            } else if (step.action === 'wait') {
                await sleep(step.seconds * 1000);
            }
        } catch (error) {
            throw new Error(`Step ${index + 1} (${step.action}): ${error.message.split('\n')[0]}`);
        }
    }

    await sleep(1500);

    const video = page.video();
    await context.close();

    const file = join(plan.out, 'recording.webm');
    renameSync(await video.path(), file);

    console.log(JSON.stringify({ video: file, start: start ?? 0 }));
} catch (error) {
    console.error(error.message);
    process.exitCode = 1;
} finally {
    await browser.close();
}
