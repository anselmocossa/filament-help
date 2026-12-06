// help:record: plays the `record:` steps of a lesson in a headless browser and records the screen.
//
//     node record.mjs plan.json
//
// The plan is written by the artisan command: { base, login or loginUser, steps, out, width, height }.
// Prints one JSON line: { "video": "<path of the .webm>", "start": <seconds to cut from the start>,
// "marks": [{ "step": <index>, "at": <seconds> }] } (when each step with a sentence began).
//
// The video looks like a person at work: a drawn mouse pointer glides to each element on a curve,
// rests on it, clicks with a ripple, and types at a human, uneven pace. A step with a sentence
// (`say`, with its length in `narration`) stays on screen until the sentence ends.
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

// The drawn pointer: headless Chromium records no mouse, so the page draws one that follows the
// real mouse events Playwright sends, and a ripple on each press. It is added to every page.
const pointerScript = () => {
    const draw = () => {
        if (document.getElementById('fh-pointer') || !document.body) {
            return;
        }

        const style = document.createElement('style');
        style.textContent = `
            #fh-pointer{position:fixed;left:0;top:0;width:22px;height:22px;z-index:2147483647;pointer-events:none;
                transform:translate(var(--x,-40px),var(--y,-40px));filter:drop-shadow(0 1px 1.5px rgba(0,0,0,.35))}
            .fh-ripple{position:fixed;width:34px;height:34px;margin:-17px 0 0 -17px;border-radius:999px;z-index:2147483646;
                pointer-events:none;border:2px solid rgba(22,163,74,.9);background:rgba(22,163,74,.18);animation:fh-ripple .55s ease-out forwards}
            @keyframes fh-ripple{from{transform:scale(.3);opacity:1}to{transform:scale(1.25);opacity:0}}`;
        document.head.appendChild(style);

        const pointer = document.createElement('div');
        pointer.id = 'fh-pointer';
        pointer.innerHTML = '<svg viewBox="0 0 22 22" width="22" height="22"><path d="M3 2l15 9.2-6.6 1.4L8.6 19z" fill="#111" stroke="#fff" stroke-width="1.4" stroke-linejoin="round"/></svg>';
        document.body.appendChild(pointer);

        const saved = JSON.parse(sessionStorage.getItem('fh-pointer') || 'null');
        const place = (x, y) => {
            pointer.style.setProperty('--x', x + 'px');
            pointer.style.setProperty('--y', y + 'px');
        };

        if (saved) {
            place(saved.x, saved.y);
        }

        addEventListener('mousemove', (event) => {
            place(event.clientX, event.clientY);
            sessionStorage.setItem('fh-pointer', JSON.stringify({ x: event.clientX, y: event.clientY }));
        }, true);
        addEventListener('mousedown', (event) => {
            const ripple = document.createElement('div');
            ripple.className = 'fh-ripple';
            ripple.style.left = event.clientX + 'px';
            ripple.style.top = event.clientY + 'px';
            document.body.appendChild(ripple);
            setTimeout(() => ripple.remove(), 700);
        }, true);
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', draw);
    } else {
        draw();
    }
};

const pointer = { x: size.width / 2, y: size.height / 2 };
const between = (low, high) => low + Math.random() * (high - low);
const ease = (t) => (t < 0.5 ? 4 * t * t * t : 1 - Math.pow(-2 * t + 2, 3) / 2);

// Brings the element into view with a smooth scroll (only when it is off screen), then glides the
// pointer to its middle on a gentle curve, slower over longer distances, and rests a moment.
async function point(page, element) {
    await element.waitFor({ state: 'visible', timeout: 10000 });

    const inView = await element.evaluate((node) => {
        const box = node.getBoundingClientRect();

        return box.top >= 60 && box.bottom <= innerHeight - 20;
    });

    if (!inView) {
        await element.evaluate((node) => node.scrollIntoView({ behavior: 'smooth', block: 'center' }));
        await sleep(700);
    }

    const box = await element.boundingBox();

    if (!box) {
        return;
    }

    const to = { x: box.x + box.width / 2, y: box.y + box.height / 2 };
    const from = { ...pointer };
    const distance = Math.hypot(to.x - from.x, to.y - from.y);
    const steps = Math.max(18, Math.min(60, Math.round(distance / 14)));
    // A control point off the straight line, so the path bends like a hand's.
    const bend = { x: (from.x + to.x) / 2 + between(-0.18, 0.18) * distance, y: (from.y + to.y) / 2 + between(-0.18, 0.18) * distance };

    for (let i = 1; i <= steps; i++) {
        const t = ease(i / steps);
        const x = (1 - t) * (1 - t) * from.x + 2 * (1 - t) * t * bend.x + t * t * to.x;
        const y = (1 - t) * (1 - t) * from.y + 2 * (1 - t) * t * bend.y + t * t * to.y;
        await page.mouse.move(x, y);
        await sleep(14);
    }

    pointer.x = to.x;
    pointer.y = to.y;
    await sleep(between(280, 420));
}

// Types like a person: an uneven pace, a little longer after a space.
async function typeText(page, text) {
    const base = plan.typingDelay || 85;

    for (const character of text) {
        await page.keyboard.type(character);
        await sleep(between(base * 0.6, base * 1.5) + (character === ' ' ? base * 0.6 : 0));
    }
}

async function typeIn(page, element, text) {
    await point(page, element);
    await element.click();

    if (await element.evaluate((node) => 'value' in node && node.value !== '').catch(() => false)) {
        await element.fill('');
    }

    await typeText(page, text);
    await sleep(400);
}

async function signInOnScreen(page, step) {
    const loginPage = new URL(page.url());
    if (loginPage.origin !== new URL(plan.base).origin) {
        throw new Error('The login form must be on the app being recorded.');
    }

    await typeIn(page, locate(page, step.email), plan.loginUser);

    if (step.continue) {
        const next = locate(page, step.continue);
        await point(page, next);
        await next.click();
    }

    const password = locate(page, step.password);
    await password.waitFor({ state: 'visible', timeout: 10000 });
    if (new URL(page.url()).origin !== loginPage.origin || (await password.getAttribute('type')) !== 'password') {
        throw new Error('The login step needs a password field on the app being recorded.');
    }

    await typeIn(page, password, process.env.FILAMENT_HELP_RECORD_PASSWORD);

    const submit = locate(page, step.submit);
    await point(page, submit);
    await submit.click();
    await page.waitForURL((url) => url.origin === loginPage.origin && url.pathname !== loginPage.pathname, { timeout: 10000 });
    await settle(page);
}

async function signedInState(browser) {
    if (!plan.login) {
        return undefined;
    }

    const context = await browser.newContext({ viewport: size });
    const page = await context.newPage();
    const response = await page.goto(plan.login);

    if (!response || response.status() >= 400 || new URL(page.url()).pathname.endsWith('/login')) {
        throw new Error(`Sign-in failed (${response ? response.status() : 'no answer'}). Is the app running at ${plan.base} and not in production?`);
    }

    const state = await context.storageState();
    await context.close();

    return state;
}

const browser = await playwright.chromium.launch(process.env.FILAMENT_HELP_CHROMIUM ? { executablePath: process.env.FILAMENT_HELP_CHROMIUM } : {});

try {
    const state = await signedInState(browser);
    const context = await browser.newContext({ viewport: size, storageState: state, colorScheme: 'light', recordVideo: { dir: plan.out, size } });
    await context.addInitScript(pointerScript);
    const page = await context.newPage();
    const marks = [];
    const startedAt = Date.now();
    let start = null;

    if (plan.steps[0]?.action !== 'open') {
        await page.goto(plan.base);
        await settle(page);
        start = (Date.now() - startedAt) / 1000;
    }

    for (const [index, step] of plan.steps.entries()) {
        let began = null;
        const mark = () => {
            began = Date.now();

            if (step.narration) {
                marks.push({ step: index, at: (began - startedAt) / 1000 });
            }
        };

        try {
            if (step.action === 'open') {
                await page.goto(plan.base.replace(/\/$/, '') + step.path);
                await settle(page);
                start ??= (Date.now() - startedAt) / 1000;
                mark();
                await sleep(900);
            } else if (step.action === 'login') {
                mark();
                await signInOnScreen(page, step);
            } else if (step.action === 'click') {
                mark();
                const element = locate(page, step.target);
                await point(page, element);
                await element.click();
                await settle(page);
            } else if (step.action === 'type') {
                mark();
                let element = locate(page, step.target);
                const field = element.locator('input:not([type=hidden]), textarea, [contenteditable=true]').first();

                if (step.target.kind === 'tag' && (await field.count()) > 0) {
                    element = field;
                }

                await typeIn(page, element, step.text);
            } else if (step.action === 'see') {
                await locate(page, step.target).waitFor({ state: 'visible', timeout: 10000 });
                mark();
            } else if (step.action === 'wait') {
                mark();
                await sleep(step.seconds * 1000);
            } else if (step.action === 'say') {
                mark();
            }

            // The step stays until its sentence ends, with a breath after it.
            if (step.narration) {
                const left = step.narration * 1000 + 450 - (Date.now() - began);

                if (left > 0) {
                    await sleep(left);
                }
            } else {
                await sleep(between(250, 450));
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

    console.log(JSON.stringify({ video: file, start: start ?? 0, marks }));
} catch (error) {
    console.error(error.message);
    process.exitCode = 1;
} finally {
    await browser.close();
}
