import { chromium } from "playwright";
import assert from "node:assert/strict";
const browser = await chromium.launch({ channel: "chrome", headless: true });
try {
    const p = await browser.newPage();
    const base = "http://127.0.0.1:8024";
    await p.goto(base + "/register");
    for (const [k, v] of Object.entries({
        name: "Speed QA",
        email: "speed" + Date.now() + "@example.com",
        password: "Test12345678",
        password_confirmation: "Test12345678",
    }))
        await p.fill("[name=" + k + "]", v);
    await p.locator("form.auth button").click();
    await p.waitForURL("**/dashboard");
    await p.goto(base + "/create", { waitUntil: "networkidle" });
    // Simulate fluctuating throughput, with and without source size metadata.
    let job = 0,
        size = 0;
    await p.route("**/projects/youtube", (r) =>
        r.fulfill({ json: { job: String(++job) } }),
    );
    await p.route("**/projects/youtube/*", (r) =>
        r.fulfill({
            json: {
                stage: "download",
                size: (size += 200000),
                total: job === 1 ? 4000000 : 0,
            },
        }),
    );
    await p.fill("#url", "https://youtu.be/abcdefghijk");
    assert(await p.isHidden("#rights"));
    assert(await p.isVisible("#yt-notice"));
    for (const known of [true, false]) {
        await p.click("#start");
        await p.waitForFunction(() =>
            document.getElementById("transfer-speed").innerText.includes("/s"),
        );
        await p.waitForTimeout(3700);
        console.log(await p.innerText("#transfer"));
        assert.equal(
            await p
                .locator("#transfer-bar")
                .evaluate((el) => el.hasAttribute("value")),
            known,
        );
        assert.equal(
            (await p.innerText("#transfer-percent")).includes("%"),
            known,
        );
        assert.equal(
            (await p.innerText("#transfer-eta")).startsWith("~"),
            known,
        );
        for (const width of [1280, 390, 320]) {
            await p.setViewportSize({ width, height: 860 });
            assert.equal(
                await p.evaluate(() => document.documentElement.scrollWidth),
                width,
            );
            if (known && width === 390)
                await p
                    .locator("#transfer")
                    .screenshot({ path: "storage/qa/transfer.jpg" });
        }
        await p.click("#abort-source");
        await p.waitForSelector("#transfer[data-state=failed]");
        assert(await p.isEnabled("#start"));
    }
    await p.unroute("**/projects/youtube/*");
    let step = 0;
    const states = [
        { stage: "retry", attempt: 2, attempts: 3 },
        { stage: "analyze", phase: "scenes", percent: 42 },
        { stage: "analyze", phase: "audio", percent: 25 },
        { stage: "render", completed: 1, count: 3, percent: 50 },
        { stage: "failed", message: "YouTube refused the stream (403)." },
    ];
    await p.route("**/projects/youtube/*", (r) =>
        r.fulfill({ json: states[Math.min(step++, states.length - 1)] }),
    );
    await p.click("#retry-source");
    await p.waitForSelector("#transfer[data-state=retry]");
    assert.match(await p.innerText("#transfer-title"), /Attempt 2 of 3/);
    await p.waitForSelector("#transfer[data-state=analyze]");
    const waitPercent = async (value) =>
        p.waitForFunction(
            (v) => document.getElementById("transfer-percent").innerText === v,
            value,
            { timeout: 5000 },
        );
    await waitPercent("37%");
    await p
        .locator("#transfer")
        .screenshot({ path: "storage/qa/analysis.png" });
    await waitPercent("92%");
    await waitPercent("50%");
    assert.equal(await p.locator("#clip-track .encoding").innerText(), "02");
    await p.setViewportSize({ width: 1100, height: 860 });
    await p.locator("#transfer").screenshot({ path: "storage/qa/render.png" });
    await p.waitForSelector("#transfer[data-state=failed]");
    assert.equal(await p.innerText("#transfer-percent"), "");
    assert(await p.isVisible("#retry-source"));
    assert.match(await p.innerText("#import-status"), /403/);
} finally {
    await browser.close();
}
