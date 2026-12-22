import { chromium } from "playwright";
import assert from "node:assert/strict";
process.loadEnvFile();
const browser = await chromium.launch({ channel: "chrome", headless: true });
const base = "http://127.0.0.1:8018";
try {
    const p = await browser.newPage();
    p.setDefaultTimeout(10000);
    const errors = [];
    p.on("console", (m) => {
        if (m.type() === "error") errors.push(m.text());
    });
    p.on("response", (r) => {
        if (r.status() >= 400) errors.push(r.url());
    });
    async function check(path) {
        await p.goto(base + path);
        await p.evaluate(() => document.fonts.ready);
        for (const width of [320, 390, 768, 1024, 1101, 1280, 1440]) {
            await p.setViewportSize({ width, height: 850 });
            const result = await p.evaluate(() => [
                document.body.scrollWidth,
                document.querySelector("nav").scrollWidth,
                document.querySelector("nav").clientWidth,
            ]);
            if (result[0] > width || result[1] > result[2])
                errors.push([path, width, result]);
            if (width === 390 && path === "/blog")
                await p.screenshot({ path: "storage/blog-mobile.jpg" });
            if (width === 1280 && path === "/blog")
                await p.screenshot({ path: "storage/blog-wide.jpg" });
            if (width === 1280 && path === "/")
                await p
                    .locator(".planner")
                    .screenshot({ path: "storage/planner.jpg" });
        }
    }
    await check("/");
    await p.selectOption("#cut-sec", "45");
    assert.equal(await p.innerText("#estimate"), "6");
    await check("/blog");
    await check("/blog/podcast-clips-that-stand-alone");
    console.log(
        await p.evaluate(
            () =>
                JSON.parse(
                    document.querySelector('script[type="application/ld+json"]')
                        .textContent,
                )["@type"],
        ),
    );
    await check("/contact");
    await p.goto(base + "/login");
    await p.fill("[name=email]", process.env.STUDIO_ADMIN_EMAIL);
    await p.fill("[name=password]", process.env.STUDIO_ADMIN_PASSWORD);
    await p.click("form.auth button");
    await p.waitForURL("**/admin");
    for (const path of [
        "/admin/blog",
        "/admin/blog/edit",
        "/admin/inbox",
        "/settings",
    ])
        await check(path);
    await p.setInputFiles("[name=avatar]", "public/ride.webp");
    await p
        .locator("#local-picture [role=status], #local-picture small")
        .filter({ hasText: "Saved on this device" })
        .waitFor();
    await p.reload();
    await p.locator("#local-picture img").waitFor();
    await p.locator("#local-picture button").click();
    await p.getByText("Photo removed.").waitFor();
    await p.click("header form button");
    console.log(errors);
    assert.deepEqual(errors, []);
} finally {
    await browser.close();
}
