import { chromium } from "playwright";
import assert from "node:assert/strict";
process.loadEnvFile();
const browser = await chromium.launch({ channel: "chrome", headless: true });
const base = "http://127.0.0.1:8021";
const errors = [];
const page = async () => {
    const p = await browser.newPage({ viewport: { width: 1440, height: 970 } });
    p.setDefaultTimeout(6000);
    p.on("pageerror", (e) => errors.push(e.message));
    p.on("console", (m) => {
        if (m.type() === "error") errors.push(m.text());
    });
    p.on("response", (r) => {
        if (r.status() >= 400) errors.push([r.url(), r.status()]);
    });
    return p;
};
async function sizes(p, name) {
    await p.evaluate(() => document.fonts.ready);
    for (const width of [320, 390, 600, 768, 1024, 1120, 1440]) {
        await p.setViewportSize({ width, height: width < 620 ? 850 : 970 });
        const actual = await p.evaluate(() => document.body.scrollWidth);
        if (actual > width) errors.push([name, width, actual]);
        if ([390, 1440].includes(width))
            await p.screenshot({ path: "storage/" + name + width + ".jpg" });
    }
}
try {
    const a = await page(),
        c = await page();
    await c.goto(base);
    await sizes(c, "landing");
    await c.click("[data-mode=wide]");
    assert.equal(
        await c.getAttribute("[data-mode=wide]", "aria-pressed"),
        "true",
    );
    await a.goto(base + "/login");
    await a.fill("[name=email]", process.env.STUDIO_ADMIN_EMAIL);
    await a.fill("[name=password]", process.env.STUDIO_ADMIN_PASSWORD);
    await a.click("form.auth button");
    await a.waitForURL("**/admin");
    await sizes(a, "admin");
    const box = a.locator("#methods details").first();
    await box.locator("summary").click();
    await box.locator("[name=account]").fill("TEST-123456");
    await box.locator("[name=holder]").fill("Demo Recipient");
    await box.locator("[name=active]").check();
    await box.locator("button").click();
    await a.waitForURL("**/admin#methods");
    await a.waitForLoadState("networkidle");
    await c.goto(base + "/register");
    for (const [name, value] of Object.entries({
        name: "Alex",
        email: "qa" + Date.now() + "@example.test",
        password: "studioExample591",
        password_confirmation: "studioExample591",
    }))
        await c.fill("[name=" + name + "]", value);
    await c.click("form.auth button");
    await c.waitForURL("**/dashboard");
    await sizes(c, "dashboard");
    for (const path of [
        "settings",
        "projects",
        "create",
        "billing",
        "checkout/2",
    ]) {
        await c.goto(base + "/" + path);
        await sizes(c, path.split("/")[0]);
    }
    for (const decision of ["failed", "paid"]) {
        if (decision === "paid") await c.goto(base + "/checkout/2");
        await c.fill("textarea", "TID-" + Date.now());
        await c.click("form.checkout button");
        await c.waitForURL("**/billing");
        await c.getByText("UNDER REVIEW").waitFor();
        await a.goto(base + "/admin");
        await a
            .locator("#payments [name=note]")
            .first()
            .fill("Checked " + decision);
        await a
            .locator("#payments button[value=" + decision + "]")
            .first()
            .click();
        await a.waitForLoadState("networkidle");
        await c.reload();
        await c
            .getByText("Admin response · Checked " + decision)
            .first()
            .waitFor();
    }
    await c.goto(base + "/dashboard");
    await c.getByRole("heading", { name: "Creator" }).waitFor();
    console.log("Checkout, decline, approval and plan confirmed");
} finally {
    console.log(errors);
    await browser.close();
}
assert.deepEqual(errors, []);
