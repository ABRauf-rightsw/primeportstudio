import { chromium } from "playwright";
import { DatabaseSync } from "node:sqlite";
import assert from "node:assert/strict";
// Serve the seeded storage/qa/batch.sqlite test database on port 8022.
import { execFileSync } from "node:child_process";
import { existsSync } from "node:fs";
for (const [name, pattern, length, audio] of [
    ["landscape", "testsrc2=size=640x360", 14, true],
    ["vertical", "color=blue:size=360x640", 2, false],
    ["title", "color=red:size=640x360", 1, true],
    ["end", "color=green:size=640x360", 1, false],
]) {
    const file = "storage/" + name + ".mp4";
    if (!existsSync(file))
        execFileSync("ffmpeg", [
            "-v",
            "error",
            "-f",
            "lavfi",
            "-i",
            pattern + ":rate=30",
            ...(audio
                ? ["-f", "lavfi", "-i", "sine=frequency=400", "-c:a", "aac"]
                : []),
            "-t",
            String(length),
            "-c:v",
            "libx264",
            "-pix_fmt",
            "yuv420p",
            file,
        ]);
}
const browser = await chromium.launch({ channel: "chrome", headless: true });
const p = await browser.newPage(),
    base = "http://127.0.0.1:8022",
    email = "bulk" + Date.now() + "@example.com";
try {
    p.on("pageerror", (e) => console.log(e.message));
    p.on("console", (m) => {
        if (m.type() === "error") console.log(m.text());
    });
    await p.goto(base + "/register");
    for (const [key, value] of Object.entries({
        name: "Batch QA",
        email,
        password: "Test12345678",
        password_confirmation: "Test12345678",
    }))
        await p.fill("[name=" + key + "]", value);
    await p.locator("form.auth button").click();
    await p.waitForURL("**/dashboard");
    const db = new DatabaseSync("storage/qa/batch.sqlite");
    db.prepare(
        "update subscriptions set plan_id=2 where user_id=(select id from users where email=?)",
    ).run(email);
    db.close();
    await p.goto(base + "/bulk", { waitUntil: "networkidle" });
    await p.setInputFiles("#files", [
        "storage/landscape.mp4",
        "storage/vertical.mp4",
    ]);
    for (const [key, name] of [
        ["intro", "title"],
        ["outro", "end"],
    ]) {
        await p.selectOption("#" + key, "file");
        await p.setInputFiles("#" + key + "-file", "storage/" + name + ".mp4");
    }
    await p.fill("#caption", "@PrimePort");
    await p.check("#rights");
    for (const width of [320, 390, 768, 1024, 1102, 1440]) {
        await p.setViewportSize({ width, height: 900 });
        assert.equal(await p.evaluate(() => document.body.scrollWidth), width);
    }
    await p.evaluate(() => window.scrollTo(0, 0));
    await p.waitForTimeout(600);
    await p.screenshot({ path: "storage/bulk.jpg" });
    await p.click("#start");
    await p.waitForSelector(".batch-row progress:visible");
    await p.click("#cancel");
    await p.waitForSelector("#cancel", { state: "hidden" });
    assert.match(await p.innerText("#batch-message"), /stopped/);
    await p.click("#start");
    await p.waitForSelector("#cancel", { state: "hidden", timeout: 90000 });
    console.log(
        await p.innerText("#queue"),
        await p.innerText("#batch-status"),
    );
    assert.equal(await p.getByText("Save MP4").count(), 2);
    const download = p.waitForEvent("download");
    await p.click("#zip");
    await (await download).saveAs("storage/batch.zip");

    assert.match(await p.innerText("#balance"), /3 videos/);
    await p.getByText("Preview", { exact: true }).last().click();
    await p.click("#close");
    p.on("dialog", (d) => d.accept());
    await p.click("#clear");
    await p.selectOption("#mark", "logo");
    await p.setInputFiles("#logo", "storage/bulk.jpg");
    await p.setInputFiles("#files", [
        { name: "bad.mp4", mimeType: "video/mp4", buffer: Buffer.from("bad") },
    ]);
    await p.setInputFiles("#files", "storage/vertical.mp4");
    await p.click("#start");
    await p.waitForSelector("#cancel", { state: "hidden" });
    console.log(await p.innerText("#queue"));
    assert.equal(await p.getByText("Save MP4").count(), 1);
    assert.match(await p.innerText("#balance"), /2 videos/);
} finally {
    await browser.close();
}
