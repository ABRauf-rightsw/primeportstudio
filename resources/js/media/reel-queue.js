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
        if (response.status === 409 && error.active_job) {
            const button = $("cancel-existing");
            button.hidden = false;
            button.onclick = async () => {
                if (
                    !window.confirm(
                        "Cancel your previous job? Its temporary clips will be removed.",
                    )
                )
                    return;
                button.disabled = true;
                try {
                    await request(
                        endpoint + "/" + encodeURIComponent(error.active_job),
                        { method: "DELETE" },
                    );
                    button.hidden = true;
                    $("import-status").textContent =
                        "Previous job cancelled. Select Retry to start this video.";
                } catch (e) {
                    $("import-status").textContent = e.message;
                } finally {
                    button.disabled = false;
                }
            };
        }
        throw Error(
            response.status === 429
                ? "Too many requests. Please wait a minute."
                : response.status === 503 && error.message
                  ? error.message
                  : response.status >= 500
                    ? "The video queue is unavailable. Please retry shortly."
                    : error.message || "Could not open this video.",
        );
    }
    return response;
}
const key = () => "pps-queue-" + $("studio").dataset.account;
export function pending() {
    try {
        return JSON.parse(sessionStorage.getItem(key()));
    } catch {
        return null;
    }
}
export function forget() {
    try {
        sessionStorage.removeItem(key());
    } catch {}
}
export function discard(job) {
    forget();
    if (job)
        fetch(endpoint + "/" + job, {
            method: "DELETE",
            keepalive: true,
            headers: headers(),
        }).catch(() => {});
}
export async function enqueue(id, signal) {
    const data = {
        id,
        height: +$("quality").value,
    };
    for (const k of ["maximum", "shortest", "longest"]) data[k] = +$(k).value;
    const platforms = [
        ...document.querySelectorAll("[name=platform]:checked"),
    ].map((t) => t.value);
    const saved = pending();
    if (saved?.data) delete saved.data.rights;
    let job,
        hosted = !!saved?.hosted;
    showStage("queued", "Waiting in queue");
    if (saved && JSON.stringify(saved.data) === JSON.stringify(data))
        job = saved.job;
    else {
        const result = await request(endpoint, {
            method: "POST",
            body: JSON.stringify(data),
            signal,
        });
        ({ job, hosted } = await result.json());
        try {
            sessionStorage.setItem(
                key(),
                JSON.stringify({
                    job,
                    hosted,
                    data,
                    platforms,
                    resume: !$("resume").hidden,
                    intro: $("intro")?.checked,
                    outro: $("outro")?.checked,
                }),
            );
        } catch {}
    }
    const url = endpoint + "/" + job;
    $("queue-label").textContent = hosted ? "Video queue" : "Local queue";
    const time = Date.now();
    let last,
        errors = 0;
    for (;;) {
        signal.throwIfAborted();
        let state;
        try {
            state = await (await request(url, { signal })).json();
            errors = 0;
        } catch (e) {
            if (signal.aborted || !(e instanceof TypeError) || ++errors > 5)
                throw e;
            showStage("connect", "Reconnecting to worker…");
            last = null;
            await new Promise((resolve) => setTimeout(resolve, 2000));
            continue;
        }
        const { stage, size, total, count, completed, rows } = state;
        if (stage === "failed") throw Error(state.message);
        if (Date.now() - time > (hosted ? 5400000 : 1900000))
            throw Error("Job timed out. Check the local worker and retry.");
        if (stage === "queued" && hosted)
            showStage(
                stage,
                "Waiting in queue · Position " + (state.position || 1),
            );
        else if (stage === "queued" && Date.now() - time > 20000)
            showStage(
                stage,
                "Still queued · Check that npm run worker is running",
            );
        if (stage === "connect") showStage(stage, "Checking YouTube video…");
        if (stage === "retry")
            showStage(
                stage,
                "Refreshing video stream · Attempt " +
                    state.attempt +
                    " of " +
                    state.attempts,
            );
        if (stage === "download") {
            if (last !== stage) {
                showStage(stage, "Downloading video");
                transfer.start();
            }
            transfer.update(size, total, true);
        }
        if (stage === "analyze") {
            const title = {
                scenes: "Analyzing scenes",
                audio: "Analyzing audio",
            }[state.phase];
            // Allocate the last tenth of analysis to audio so the dial never resets between passes.
            const pct = state.percent ?? 0;
            showStage(
                stage,
                title || "Finding highlights…",
                state.phase === "audio"
                    ? 90 + Math.floor(pct / 10)
                    : Math.floor(pct * 0.9),
            );
        }
        if (stage === "render") {
            const pct = state.percent ?? 0;
            clipTrack(count, completed, pct);
            showStage(
                stage,
                "Creating clip " + (completed + 1) + " of " + count,
                Math.floor((completed * 100 + pct) / count),
            );
        }
        if (stage === "transfer")
            showStage(
                stage,
                "Transferring video securely",
                Math.floor((100 * size) / total),
            );
        if (stage === "ready") {
            clipTrack(rows.length, rows.length, 100);
            showStage("render", "Opening " + rows.length + " clips", 100);
            const blob = await (
                await request(url + "/source", { signal })
            ).blob();
            const previews = [];
            let totalBytes = 0;
            for (let i = 0; i < rows.length; i++) {
                signal.throwIfAborted();
                const preview = await (
                    await request(url + "/" + i, { signal })
                ).blob();
                totalBytes += preview.size;
                if (totalBytes > 300000000)
                    throw Error("Choose fewer clips for this batch.");
                previews.push(preview);
            }
            return { blob, rows, previews, job, data };
        }
        last = stage;
        await new Promise((resolve) => setTimeout(resolve, 1600));
    }
}
