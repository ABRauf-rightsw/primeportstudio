import { transfer } from "./transfer.js";

const $ = (id) => document.getElementById(id);
const endpoint = "/projects/youtube";
const headers = () => ({
    Accept: "application/json",
    "Content-Type": "application/json",
    "X-CSRF-TOKEN": document.querySelector("[name=csrf-token]").content,
});
const stages = {
    queued: 0,
    connect: 1,
    download: 1,
    retry: 1,
    analyze: 2,
    render: 3,
    transfer: 3,
    ready: 4,
};
let frame;
const reduced = window.matchMedia("(prefers-reduced-motion: reduce)");
function animatePercent(stage, percent) {
    const label = $("transfer-percent"),
        bar = $("transfer-bar");
    cancelAnimationFrame(frame);
    if (percent == null) {
        label.textContent = "";
        bar.removeAttribute("value");
        return;
    }
    const last = $("transfer").dataset.state === stage ? bar.value : 0;
    const moving =
        ["analyze", "render"].includes(stage) &&
        !reduced.matches &&
        percent > last;
    const start = performance.now();
    function tick(now) {
        const t = moving ? Math.max(0, Math.min(1, (now - start) / 750)) : 1;
        const value = last + (percent - last) * t;
        bar.value = value;
        label.textContent = Math.round(value) + "%";
        if (t < 1) frame = requestAnimationFrame(tick);
    }
    tick(start);
}

function clipTrack(count, completed, percent) {
    const track = $("clip-track");
    if (track.childElementCount !== count) {
        track.replaceChildren(
            ...Array.from({ length: count }, (_, i) => {
                const tile = document.createElement("span");
                tile.textContent = String(i + 1).padStart(2, "0");
                return tile;
            }),
        );
    }
    [...track.children].forEach((tile, i) => {
        tile.classList.toggle("done", i < completed);
        tile.classList.toggle("encoding", i === completed);
        tile.style.setProperty(
            "--encoded",
            (i < completed ? 100 : i === completed ? percent : 0) + "%",
        );
    });
}

export function showStage(stage, text, percent) {
    const panel = $("transfer");
    panel.hidden = false;
    animatePercent(stage, percent);
    if (stage === "analyze" && !$("analysis-wave").childElementCount) {
        for (let i = 0; i < 84; i++) {
            const bar = document.createElement("span");
            bar.style.setProperty("--delay", -i * 0.13 + "s");
            bar.style.height =
                18 + 72 * Math.abs(Math.sin(i * 13) * Math.cos(i * 0.28)) + "%";
            $("analysis-wave").append(bar);
        }
    }
    panel.dataset.state = stage;
    transfer.stop();
    if (stage in stages)
        [...$("steps").children].forEach((el, i) => {
            el.classList.toggle("reached", i <= stages[stage]);
            el.classList.toggle("active", i === stages[stage]);
            el.classList.toggle("done", i < stages[stage] || stage === "ready");
        });
    panel.querySelector("i").className =
        "fa-solid fa-" +
        ({
            failed: "triangle-exclamation",
            ready: "check",
            render: "film",
            analyze: "wave-square",
            queued: "clock",
        }[stage] || "arrow-down");
    $("transfer-title").textContent = text;
}
async function request(path, opts) {
    const response = await fetch(path, {
        cache: "no-store",
        headers: headers(),
        ...opts,
    });
    if (!response.ok) {
        const error = await response.json().catch(() => ({}));
        const failure = Error(
            response.status === 429
                ? "Too many requests. Please wait a minute."
                : response.status >= 500 && response.status !== 503
                  ? "Video transfer interrupted. Retry the link."
                  : error.message || "Could not open this video.",
        );
        failure.status = response.status;
        failure.retryable =
            response.status === 503 &&
            response.headers.get("Retry-After") === "3";
        throw failure;
    }
    return response;
}
let job, timer, session, releasing;
export async function acquire() {
    await releasing;
    if (session) throw Error("Wait for the current video to finish.");
    session = new AbortController();
    const response = await request("/projects/processing", {
        method: "POST",
        signal: session.signal,
    });
    job = (await response.json()).job;
    const current = session;
    let refreshed = Date.now();
    timer = setInterval(async () => {
        if (current !== session) return;
        try {
            await request("/projects/processing/" + job, {
                method: "POST",
                signal: current.signal,
            });
            refreshed = Date.now();
        } catch (e) {
            const temporary =
                e instanceof TypeError || e.status >= 500 || e.status === 429;
            if (!temporary || Date.now() - refreshed > 120000)
                current.abort(
                    new Error(
                        "Could not renew this editing session. Retry the video.",
                    ),
                );
        }
    }, 45000);
    return current.signal;
}
export function release() {
    clearInterval(timer);
    const previous = job;
    session?.abort();
    job = session = null;
    if (previous)
        releasing = fetch("/projects/processing/" + previous, {
            method: "DELETE",
            headers: headers(),
            keepalive: true,
        }).catch(() => {});
}
window.addEventListener("pagehide", release);
export async function enqueue(id, signal) {
    const body = JSON.stringify({
        id,
        job,
        height: +$("quality").value,
        maximum: +$("maximum").value,
        shortest: +$("shortest").value,
        longest: +$("longest").value,
    });
    const resolve = async () => {
        const attempt = async () =>
            (await request(endpoint, { method: "POST", body, signal })).json();
        try {
            return await attempt();
        } catch (error) {
            if (!error.retryable || signal.aborted) throw error;
            showStage("retry", "Rechecking the video in 3 seconds…");
            await new Promise((done) => setTimeout(done, 3000));
            signal.throwIfAborted();
            showStage("connect", "Checking video again…");
            return attempt();
        }
    };
    showStage("connect", "Checking video…");
    let meta = await resolve();
    const total = meta.sizes.reduce((a, b) => a + b, 0);
    const tracks = [];
    let size = 0,
        refreshes = 0;
    showStage("download", "Downloading video");
    transfer.start();
    for (const [track, length] of meta.sizes.entries()) {
        const chunks = [];
        for (let offset = 0; offset < length; offset += meta.block) {
            for (let attempt = 1; ; attempt++) {
                signal.throwIfAborted();
                try {
                    const response = await request(endpoint + "/chunk", {
                        method: "POST",
                        signal,
                        body: JSON.stringify({
                            ticket: meta.ticket,
                            track,
                            offset,
                        }),
                    });
                    const chunk = await response.blob();
                    if (chunk.size !== Math.min(length - offset, meta.block))
                        throw new TypeError("Incomplete video transfer.");
                    chunks.push(chunk);
                    size += chunk.size;
                    transfer.update(size, total, true);
                    break;
                } catch (e) {
                    if (signal.aborted || attempt >= 3) throw e;
                    if (e.status === 410 && refreshes < 2) {
                        refreshes++;
                        const fresh = await resolve();
                        if (
                            JSON.stringify(fresh.sizes) !==
                                JSON.stringify(meta.sizes) ||
                            fresh.block !== meta.block
                        )
                            throw Error(
                                "The stream changed. Please retry the link.",
                            );
                        meta = fresh;
                    } else if (
                        !(e instanceof TypeError) &&
                        ![500, 502, 504].includes(e.status)
                    )
                        throw e;
                    await new Promise((r) => setTimeout(r, attempt * 900));
                }
            }
        }
        tracks.push(
            new Blob(chunks, { type: track ? "audio/mp4" : "video/mp4" }),
        );
    }
    transfer.complete(size);
    return { blob: tracks[0], audio: tracks[1] };
}
export function analysisStage(text, fraction) {
    const pct = text.startsWith("Ranking")
        ? 99
        : text.startsWith("Detecting")
          ? 35 + Math.floor(64 * (fraction || 0))
          : Math.floor(35 * (fraction || 0));
    showStage("analyze", text, pct);
}
let previousUpdate = 0;
export function previewStage(index, count, fraction) {
    const now = performance.now();
    if (fraction > 0 && fraction < 1 && now - previousUpdate < 200) return;
    previousUpdate = now;
    const pct = Math.min(100, Math.floor(fraction * 100));
    clipTrack(count, index, pct);
    showStage(
        "render",
        "Creating clip " + (index + 1) + " of " + count,
        Math.floor((index * 100 + pct) / count),
    );
}
