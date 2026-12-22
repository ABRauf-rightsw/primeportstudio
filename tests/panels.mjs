import { chromium } from "playwright";
import { DatabaseSync } from "node:sqlite";
import assert from "node:assert/strict";
// Only run against a disposable seeded SQLite database, served on 8024.
const base = "http://127.0.0.1:8024",
    email = "ui" + Date.now() + "@example.com";
const browser = await chromium.launch({ channel: "chrome", headless: true });
try {
    const p = await browser.newPage();
    p.on("pageerror", (e) => console.log("error", e.message));
    await p.goto(base + "/register");
    for (const [name, val] of Object.entries({
        name: "Studio QA",
        email,
        password: "Test12345678",
        password_confirmation: "Test12345678",
    }))
        await p.fill("[name=" + name + "]", val);
    await p.locator("form.auth button").click();
    await p.waitForURL("**/dashboard");
    const db = new DatabaseSync("storage/qa/links.sqlite");
    assert.equal(
        db.prepare("update users set admin=1 where email=?").run(email).changes,
        1,
    );
    for (let i = 0; i < 23; i++) {
        const id = db
            .prepare(
                "insert into users (name,email,password,created_at) values(?,?,?,datetime('now',?))",
            )
            .run(
                ["Ayesha Malik", "Hamza Ali", "Sarah Khan", "Fahad Ahmed"][
                    i % 4
                ],
                i + email,
                "test",
                "-" + ((i * i) % 7) + " days",
            ).lastInsertRowid;
        if (i < 3) {
            const order = db
                .prepare(
                    "insert into subscriptions(user_id,plan_id,status,created_at) values(?,2,'pending',datetime('now'))",
                )
                .run(id).lastInsertRowid;
            db.prepare(
                "insert into payments(subscription_id,amount,provider,status,proof,created_at) values(?,1000,'manual','pending',?,datetime('now'))",
            ).run(order, "TID 1234-" + i);
        }
    }
    db.close();
    for (const path of [
        "admin",
        "admin/customers",
        "admin/payments",
        "admin/plans",
        "admin/methods",
        "admin/blog",
        "admin/blog/edit",
        "admin/activity",
        "admin/inbox",
        "projects",
        "billing",
        "dashboard",
        "create",
        "bulk",
        "settings",
    ]) {
        const res = await p.goto(base + "/" + path);
        if (!res.ok()) {
            console.log(
                path,
                res.status(),
                (await p.innerText("body")).slice(0, 300),
            );
            throw Error("Page failed");
        }
        await p.waitForSelector("#menu", { state: "attached" });
        for (const width of [320, 390, 768, 820, 1101, 1440]) {
            await p.setViewportSize({ width, height: 900 });
            const w = await p.evaluate(
                () => document.documentElement.scrollWidth,
            );
            assert.equal(w, width, path + " width");
            if (
                (width === 1440 || width === 390) &&
                ["admin", "admin/customers"].includes(path)
            )
                await p.screenshot({
                    path:
                        "storage/qa/" + path.replace("/", "-") + width + ".jpg",
                });
        }

        if (path === "projects") {
            await p.evaluate(
                () =>
                    new Promise((resolve, reject) => {
                        const req = indexedDB.open("keyval-store");
                        req.onerror = reject;
                        req.onsuccess = () => {
                            const db = req.result,
                                tx = db.transaction("keyval", "readwrite");
                            for (let i = 0; i < 22; i++)
                                tx.objectStore("keyval").put(
                                    {
                                        title: "Recording " + i,
                                        nonce: "test" + i,
                                        rows: [{}],
                                        created: Date.now() - i * 1000,
                                        expires: Date.now() / 1000 + 3600,
                                    },
                                    "cuts:" +
                                        document.body.dataset.owner +
                                        ":test" +
                                        i,
                                );
                            tx.oncomplete = () => {
                                db.close();
                                resolve();
                            };
                            tx.onerror = reject;
                        };
                    }),
            );
            await p.reload();
            await p.click("button[aria-label='Page 3']");
            assert.equal(await p.locator("#local-history tbody tr").count(), 2);
            await p.fill("#project-query", "Recording 9");
            assert.equal(await p.locator("#local-history tbody tr").count(), 1);
        }
        if (path === "admin") {
            await p.click("[data-open]");
            await p.waitForSelector("dialog[open]");
            await p.keyboard.press("Escape");
        }
        if (path === "admin/customers") {
            await p.click("a[rel=next]");
            assert.equal(await p.locator("tbody tr").count(), 10);
            await p.setViewportSize({ width: 390, height: 860 });
            await p.click("#menu");
            await p.click("#links a[href='/admin/activity']");
            await p.waitForURL("**/admin/activity");
        }
    }
} finally {
    await browser.close();
}
