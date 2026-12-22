import { readFileSync } from "node:fs";
import { chromium } from "playwright";
import { DatabaseSync } from "node:sqlite";
import assert from "node:assert/strict";
const paid = process.argv.includes("--paid");
const base = "http://127.0.0.1:8020";
const email = "test" + Date.now() + "@example.com";
const browser = await chromium.launch({ channel: "chrome", headless: true });
try {
    const p = await browser.newPage({ viewport: { width: 1440, height: 940 } });
    p.on("pageerror", (e) => console.log("ERROR", e.message));
    p.on("console", (m) => {
        if (m.type() === "error") console.log(m.text());
    });
    p.on("response", (r) => {
        if (r.status() >= 400) console.log(r.status(), r.url());
    });
    p.on("requestfailed", (r) => console.log("failed", r.url(), r.failure()));
    await p.goto(base);
    await p.screenshot({ path: "storage/home.jpg" });
    for (const width of [320, 390, 768, 1024, 1280]) {
        await p.setViewportSize({ width, height: 850 });
        assert.equal(await p.evaluate(() => document.body.scrollWidth), width);
        if (width === 390) await p.screenshot({ path: "storage/phone.jpg" });
    }
    await p.goto(base + "/register");
    for (const [name, val] of Object.entries({
        name: "Browser QA",
        email,
        password: "Test12345678",
        password_confirmation: "Test12345678",
    }))
        await p.fill("[name=" + name + "]", val);
    await p.locator("form.auth button").click();
    await p.waitForURL("**/dashboard", { timeout: 5000 });
    if (paid) {
        const db = new DatabaseSync("storage/qa/test.sqlite");
        const changed = db
            .prepare(
                "update subscriptions set plan_id=2 where user_id=(select id from users where email=?)",
            )
            .run(email);
        db.close();
        assert.equal(changed.changes, 1);
    }
    for (const page of ["projects", "billing", "settings"])
        await p.goto(base + "/" + page, { waitUntil: "networkidle" });
    if (paid) {
        for (const key of ["intro", "outro"]) {
            const box = p.locator('[data-key="' + key + '"]');
            await box.locator("input").setInputFiles("storage/brand.mp4");
            await box.getByText("brand.mp4").waitFor();
        }
    }
    await p.goto(base + "/create", { waitUntil: "networkidle" });

    p.on("request", (r) => {
        if (r.url().includes("/projects") && r.method() === "POST") {
            const data = r.postDataJSON();
            for (const key of [
                "title",
                "url",
                "edits",
                "clips",
                "fingerprint",
                "file",
            ])
                assert(!Object.hasOwn(data, key));
        }
    });
    await p.setInputFiles("#file", {
        name: "abcdefghijk.mp4",
        mimeType: "video/mp4",
        buffer: readFileSync("storage/test.mp4"),
    });
    await p.waitForSelector("#source-monitor");
    await p.fill("#maximum", "4");
    if (paid) {
        await p.check("#intro");
        await p.check("#outro");

        await p.fill("#maximum", "1");
    }
    await p.fill("#shortest", "5");
    await p.fill("#longest", "5");
    if (paid) {
        await p.check("#manual");
        await p.fill("#mark-in", "7");
        await p.fill("#mark-out", "12");
    }
    await p.locator("#rights").check();
    await p.click("#start");
    const ready = async () => {
        await p.waitForSelector("#results:visible,#error:visible", {
            timeout: 120000,
        });
        console.log(await p.locator("main").innerText());
        assert(await p.locator("#results").isVisible());
    };
    await ready();
    const card = p.locator("#clips article").last();
    const expected = paid ? 1 : 4;
    assert.equal(await p.locator("#clips video").count(), expected);
    await card.locator("summary").click();
    await card.locator("[name=from]").fill("1");
    await card.locator("[name=to]").fill("4");
    await card.locator("[name=focus]").fill("20");
    await card.locator("[name=title]").fill("Local edit");
    await card.locator("[name=fade]").check();
    await card.locator("[name=tone]").selectOption("Mono");
    await card.getByText("Apply & preview").click();
    await card
        .locator("details:not([open])")
        .waitFor({ state: "attached", timeout: 30000 });
    if (!paid) {
        await p.goto(base + "/projects", { waitUntil: "networkidle" });
        await p.getByText("Reopen →").click();
        await p.locator("#resume").waitFor();
        await p.setInputFiles("#file", {
            name: "abcdefghijk.mp4",
            mimeType: "video/mp4",
            buffer: readFileSync("storage/test.mp4"),
        });
        await p.locator("#rights").check();
        await p.click("#start");
        await ready();
        assert.equal(
            await card.locator("[name=title]").inputValue(),
            "Local edit",
        );
        for (const i of [1, 2, 3])
            await p
                .locator("#clips article")
                .nth(i)
                .locator("label input[type=checkbox]")
                .first()
                .check();
    }
    const download = p.waitForEvent("download", { timeout: 100000 });
    await p.click(paid ? "#clips .get-clip" : "#zip");
    await (
        await download
    ).saveAs(paid ? "storage/branded.mp4" : "storage/export.zip");
    if (!paid) {
        await p.getByText("Locked · Upgrade").first().click();
        await p.waitForSelector("dialog[open]");
    }
    console.log("Editing and export OK");
} finally {
    await browser.close();
}
