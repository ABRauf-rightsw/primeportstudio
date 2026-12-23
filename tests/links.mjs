import { DatabaseSync } from "node:sqlite";
import JSZip from "jszip";
import { readFileSync, writeFileSync, unlinkSync } from "node:fs";
import { chromium } from "playwright";
import assert from "node:assert/strict";
import { execFileSync } from "node:child_process";

// Use an isolated seeded SQLite app at localhost:8024. For --live, set DB_DATABASE to that same temporary DB and use only authorized media.
const base = process.env.TEST_BASE || "http://127.0.0.1:8024",
    yt =
        process.env.TEST_VIDEO_URL ||
        "https://www.youtube.com/watch?v=LjG5F7EZnXI",
    origin = "https://media.example.test/";
const mp4 = execFileSync(
    "ffmpeg",
    [
        "-v",
        "error",
        "-f",
        "lavfi",
        "-i",
        "testsrc2=size=360x640:rate=25",
        "-f",
        "lavfi",
        "-i",
        "sine=frequency=490",
        "-t",
        "12",
        "-c:v",
        "libx264",
        "-c:a",
        "aac",
        "-movflags",
        "frag_keyframe+empty_moov",
        "-f",
        "mp4",
        "pipe:1",
    ],
    { maxBuffer: 10000000 },
);
const browser = await chromium.launch({ channel: "chrome", headless: true });
try {
    for (const mode of process.argv.includes("--live")
        ? ["live"]
        : ["local", "direct", "video", "image"]) {
        const p = await browser.newPage();
        p.on("pageerror", (e) => console.log(e.message));
        await p.goto(base + "/register");
        const email = "links" + Date.now() + "@example.com";
        for (const [name, val] of Object.entries({
            name: "Source QA",
            email,
            password: "Test12345678",
            password_confirmation: "Test12345678",
        }))
            await p.fill("[name=" + name + "]", val);
        await p.locator("form.auth button").click();
        await p.waitForURL("**/dashboard");
        if (mode === "live") {
            const db = new DatabaseSync(
                process.env.DB_DATABASE || "storage/qa/speed.sqlite",
            );
            const result = db
                .prepare(
                    "update subscriptions set plan_id=3 where user_id=(select id from users where email=?)",
                )
                .run(email);
            db.close();
            assert.equal(result.changes, 1);
        }
        await p.goto(base + "/create", { waitUntil: "networkidle" });
        const jpg = await p.screenshot({ type: "jpeg" });
        let requests = 0;
        await p.route(origin + "**", (route) => {
            const name = route.request().url().slice(origin.length);
            if (name === "bad")
                return route.fulfill({
                    contentType: "text/html",
                    body: "<html></html>",
                    headers: { "access-control-allow-origin": "*" },
                });
            requests++;
            return route.fulfill({
                headers: { "access-control-allow-origin": "*" },
                contentType: name === "image" ? "image/jpeg" : "video/mp4",
                body: name === "image" ? jpg : mp4,
            });
        });

        await p.locator("#rights").check();
        await p.fill("#url", origin + "bad");
        await p.click("#start");
        await p.getByText("This link returned", { exact: false }).waitFor();
        if (mode === "video" || mode === "live") {
            if (mode === "video") {
                await p.route("**/projects/youtube", (r) =>
                    r.fulfill({
                        json: {
                            ticket: "test",
                            sizes: [mp4.length],
                            block: 2097152,
                        },
                    }),
                );
                await p.route("**/projects/youtube/chunk", (r) => {
                    const { offset } = r.request().postDataJSON();
                    return r.fulfill({
                        body: mp4.subarray(offset, offset + 2097152),
                        contentType: "application/octet-stream",
                    });
                });
            }
            await p.uncheck("#rights");
            await p.fill("#url", yt);
            assert(await p.isHidden("#rights"));
            assert.equal(await p.locator("#connect-folder").count(), 0);
            for (const width of [320, 390, 768, 1150]) {
                await p.setViewportSize({ width, height: 800 });
                assert.equal(
                    await p.evaluate(
                        () => document.documentElement.scrollWidth,
                    ),
                    width,
                );
            }
            if (mode === "live") {
                p.on("response", async (r) => {
                    if (
                        r.url().includes("/projects/youtube") &&
                        r.headers()["content-type"]?.includes("json")
                    )
                        console.log(
                            r.status(),
                            r.ok()
                                ? (await r.json().catch(() => ({}))).sizes
                                : (await r.json()).message,
                        );
                });
                if (process.argv.includes("--hd"))
                    await p.selectOption("#quality", "1080");
            }
        } else if (mode === "local" || mode === "direct") {
            assert(await p.isVisible("#file"));
            assert.equal(await p.locator("#options #file").count(), 0);
            await p.setInputFiles("#file", {
                name: "my-video.mp4",
                mimeType: "video/mp4",
                buffer: mp4,
            });
            assert.equal(await p.inputValue("#url"), "");
            assert.equal(await p.innerText("#source-filename"), "my-video.mp4");
            if (mode === "direct") {
                await p.fill("#url", origin + mode);
                assert.equal(await p.inputValue("#file"), "");
                assert.equal(
                    await p.innerText("#source-filename"),
                    "Upload a video",
                );
            }
        } else await p.fill("#url", origin + mode);
        if (mode !== "image") {
            await p.locator("label:has-text('Facebook Reels') input").check();
            for (const key of ["shortest", "longest"])
                await p.fill("#" + key, key === "shortest" ? "5" : "6");
            if (mode === "local") {
                await p.fill("#shortest", "15");
                await p.fill("#longest", "30");
            }
            await p.fill(
                "#maximum",
                mode === "local" || mode === "direct" ? "10" : "2",
            );
        }
        p.on("response", (r) => {
            if (r.url().includes("/projects/"))
                console.log(
                    r.status(),
                    new URL(r.url()).pathname.split("/").slice(0, 3).join("/"),
                );
        });
        const check = p.waitForRequest(
            (r) => r.url().endsWith("/projects/check"),
            { timeout: 1900000 },
        );
        check.catch(() => {});
        await p.click("#start");
        if (mode === "live") {
            if (process.argv.includes("--reload")) {
                await p.waitForSelector(
                    "#transfer[data-state=connect],#transfer[data-state=download],#transfer[data-state=failed]",
                    { timeout: 60000 },
                );
                await p.reload();
                await p.fill("#url", yt);
                await p.fill("#maximum", "2");
                await p.fill("#shortest", "5");
                await p.fill("#longest", "6");
                await p.click("#start");
            }
            await p.waitForSelector(
                "#transfer[data-state=failed],#processing:visible,#results:visible,#error:visible",
                { timeout: 1900000 },
            );
            if (await p.isVisible("#error"))
                throw Error(await p.innerText("#error"));
            if (await p.isVisible("#import-status"))
                throw Error(await p.innerText("#import-status"));
        }
        const payload = (await check).postDataJSON();
        assert.equal(payload.intro, false);
        assert.equal(payload.outro, false);
        await p.waitForSelector("#results:visible,#error:visible", {
            timeout: mode === "live" ? 900000 : 90000,
        });
        console.log(
            await p.innerText("#error"),
            await p.locator("#clips video").count(),
        );
        assert(await p.isVisible("#results"));
        if (mode === "video") {
            for (const width of [320, 1440]) {
                await p.setViewportSize({ width, height: 900 });
                await p
                    .locator(".job-icon")
                    .evaluate((el) =>
                        Promise.all(el.getAnimations().map((a) => a.finished)),
                    );
                const icon = await p.locator(".job-icon").boundingBox();
                const glyph = await p.locator(".job-icon i").boundingBox();
                assert(Math.abs(icon.width - icon.height) < 0.1);
                assert(
                    Math.abs(
                        icon.x + icon.width / 2 - glyph.x - glyph.width / 2,
                    ) < 1,
                );
                await p
                    .locator("#transfer")
                    .screenshot({ path: "storage/qa/ready-" + width + ".png" });
            }
        }
        const dl = p.waitForEvent("download", { timeout: 120000 });
        if (mode !== "image") {
            const expected = mode === "local" ? 1 : 2;
            assert.equal(await p.locator("#clips video").count(), expected);
            if (mode === "local" || mode === "direct")
                assert(
                    (await p.innerText("#status")).includes(
                        expected + " of 10",
                    ),
                );
            await p.click("#zip");
            const download = await dl;
            const zip = await JSZip.loadAsync(
                readFileSync(await download.path()),
                { checkCRC32: true },
            );
            assert.equal(Object.keys(zip.files).length, expected);
            for (const f of Object.values(zip.files)) {
                const bytes = await f.async("nodebuffer");
                const clipPath = "storage/qa/check-zip-" + process.pid + ".mp4";
                writeFileSync(clipPath, bytes);
                const result = JSON.parse(
                    execFileSync(
                        "ffprobe",
                        [
                            "-v",
                            "error",
                            "-show_entries",
                            "stream=codec_name,width,height:format=duration",
                            "-of",
                            "json",
                            clipPath,
                        ],
                        {},
                    ).toString(),
                );
                unlinkSync(clipPath);
                console.log(f.name, result);
                assert.equal(result.streams[1].codec_name, "aac");
                assert.equal(result.streams[0].codec_name, "h264");
                assert.equal(result.streams[0].width, payload.height);
                assert.equal(
                    result.streams[0].height,
                    (payload.height * 16) / 9,
                );
                if (mode === "local")
                    assert(Math.abs(+result.format.duration - 12) < 0.1);
                else
                    assert(
                        +result.format.duration >= 5 &&
                            +result.format.duration < 6.1,
                    );
            }
            if (mode === "live" && process.env.TEST_ZIP_PATH)
                await download.saveAs(process.env.TEST_ZIP_PATH);
        } else {
            await p.locator("#clips .get-clip").first().click();
            const path = await (await dl).path();
            console.log(
                execFileSync("ffprobe", [
                    "-v",
                    "error",
                    "-show_entries",
                    "stream=codec_name,width,height,duration",
                    "-of",
                    "csv",
                    path,
                ]).toString(),
            );
        }
        assert.equal(
            requests,
            ["live", "video", "local"].includes(mode) ? 0 : 1,
        );
        await p.close();
    }
} finally {
    await browser.close();
}
