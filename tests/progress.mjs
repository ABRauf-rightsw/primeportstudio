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
    await p.route("**/projects/youtube", (r) =>
        r.fulfill({
            json: { ticket: "sample", sizes: [5000000], block: 200000 },
        }),
    );
    await p.route("**/projects/youtube/chunk", async (r) => {
        await new Promise((resolve) => setTimeout(resolve, 350));
        await r.fulfill({
            contentType: "application/octet-stream",
            body: Buffer.alloc(200000),
        });
    });
    await p.fill("#url", "https://youtu.be/abcdefghijk");
    await p.click("#start");
    await p.waitForFunction(() =>
        document.getElementById("transfer-speed").innerText.includes("/s"),
    );
    for (const width of [1280, 390, 320]) {
        await p.setViewportSize({ width, height: 860 });
        assert.equal(
            await p.evaluate(() => document.documentElement.scrollWidth),
            width,
        );
    }
    assert.match(await p.innerText("#transfer-percent"), /%/);
    await p.click("#abort-source");
    await p.waitForSelector("#transfer[data-state=failed]");
    assert(await p.isVisible("#retry-source"));
    assert.match(await p.innerText("#import-status"), /cancelled/);
    await p.unroute("**/projects/youtube/chunk");
    await p.route("**/projects/youtube/chunk", (r) =>
        r.fulfill({ status: 410, json: { message: "Stream expired." } }),
    );
    await p.click("#retry-source");
    await p.getByText("Stream expired.", { exact: true }).waitFor();
    assert(await p.isVisible("#retry-source"));
} finally {
    await browser.close();
}
