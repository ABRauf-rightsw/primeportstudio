import {
    acquire,
    release,
    analysisStage,
    previewStage,
    showStage,
} from "./media/reel-queue.js";
import { setupImport } from "./import-source.js";
import { openVideo, youtubeId } from "./media/source.js";
import { check, analyze, render } from "./media/engine.js";
import { controls, segment } from "./media/edit.js";
import { asset } from "./assets.js";
import { readDraft, saveDraft } from "./local.js";

const $ = (id) => document.getElementById(id),
    config = $("studio").dataset,
    cards = [];
let remaining = +config.left,
    zipAllowed = +config.zip,
    day = config.day;
let project,
    controller,
    busy = false,
    source,
    parts = {},
    inputs = [],
    resume;
function progress(fraction) {
    if (!Number.isFinite(fraction)) {
        $("stage-bar").removeAttribute("value");
        $("stage-percent").textContent = "";
        return;
    }
    const value = Math.min(100, Math.max(0, Math.floor(fraction * 100)));
    $("stage-bar").value = value;
    $("stage-percent").textContent = value + "%";
}
function stage(text, fraction) {
    $("stage").textContent = text;
    progress(fraction);
}
function renderClip(row, height, signal, preview, index, count) {
    const parts = segments(row),
        length = parts.reduce((sum, p) => sum + p.length, 0);
    return render(parts, height, signal, preview, {
        progress: (time) => {
            progress((index + time / length) / count);
            if (preview && creating) previewStage(index, count, time / length);
        },
    });
}
function problem(text) {
    $("error").textContent = text;
    $("error").hidden = false;
    $("error").scrollIntoView({ block: "center" });
}
function unlock() {
    document.querySelector("dialog").showModal();
}
function begin(message) {
    busy = true;
    controller = new AbortController();
    $("error").hidden = true;
    $("processing").hidden = false;
    $("results").inert = true;
    stage(message);
    $("processing").scrollIntoView({ block: "center" });
    return controller.signal;
}
function end() {
    busy = false;
    $("processing").hidden = true;
    $("results").inert = false;
}
async function api(path, data) {
    const r = await fetch(path, {
        method: data ? "POST" : "GET",
        headers: {
            Accept: "application/json",
            "Content-Type": "application/json",
            "X-CSRF-TOKEN": document.querySelector("[name=csrf-token]").content,
        },
        body: data ? JSON.stringify(data) : undefined,
        cache: "no-store",
    });
    if (!r.ok) {
        if ([401, 419].includes(r.status))
            throw Error(
                "Session expired. Sign in again and reopen the project from this device.",
            );
        if (r.status === 429)
            throw Error("Too many attempts. Please wait a minute and retry.");
        if (r.status === 403 && path.endsWith("/download")) unlock();
        throw Error(
            [403, 409, 410, 422].includes(r.status)
                ? (await r.json()).message
                : "Could not verify access. Check your connection and retry.",
        );
    }
    return r.json();
}
function allowance(info) {
    remaining = info.remaining;
    day = info.day;
    $("balance").textContent =
        remaining + " downloads left today · Manage plan ↗";
    if (info.zip !== undefined) zipAllowed = info.zip;
}
async function persist() {
    try {
        await saveDraft(project);
        $("saved").textContent =
            "Edits saved on this device until " +
            new Date(project.expires * 1000).toLocaleString() +
            ". Reopen with the original file.";
    } catch {
        $("saved").textContent =
            "Device storage unavailable. Download before leaving this tab.";
    }
}
async function identify(file) {
    // Local matching hint only. Neither the fingerprint nor the file leaves this device.
    const bytes = await new Blob([
        file.slice(0, 65536),
        file.slice(-65536),
    ]).arrayBuffer();
    const hash = await crypto.subtle.digest("SHA-256", bytes);
    return file.size + "-" + Array.from(new Uint8Array(hash)).join(".");
}
function outputInfo() {
    const targets = [...document.querySelectorAll("[name=platform]:checked")];
    const width = Math.min(
        +config.height,
        +$("quality").value,
        ...targets.map((t) => +t.dataset.height),
    );
    const cap = Math.min(180, ...targets.map((t) => +t.dataset.seconds));
    $("reel-size").textContent = targets.length
        ? "Vertical MP4 · " +
          width +
          " × " +
          (width * 16) / 9 +
          " · Up to " +
          cap +
          "s" +
          (targets.length > 1
              ? " · One file per clip for all selected platforms"
              : "")
        : "Select a platform.";
}
document
    .querySelectorAll("[name=platform]")
    .forEach((t) => (t.onchange = outputInfo));
$("quality").onchange = outputInfo;
outputInfo();
const drop = document.querySelector(".drop");
const original = $("original");
let localUrl;
function releaseSource() {
    original.pause();
    original.removeAttribute("src");
    original.load();
    if (localUrl) URL.revokeObjectURL(localUrl);
    localUrl = null;
    $("source-monitor").hidden = true;
}
function showReference() {
    const yt = youtubeId($("url").value);

    if (!original.readyState || !Number.isFinite(original.duration)) return;
    const seconds = Math.floor(original.duration);
    let start = 0;
    if (yt) {
        const url = new URL($("url").value);
        const raw =
            url.searchParams.get("t") ||
            url.searchParams.get("start") ||
            url.hash.replace(/^#t=/, "");
        const match = raw.match(/^(?:(\d+)h)?(?:(\d+)m)?(?:(\d+)s?)?$/i);
        if (match)
            start =
                Number(match[1] || 0) * 3600 +
                Number(match[2] || 0) * 60 +
                Number(match[3] || 0);
    }
    const outside = start >= seconds;
    if (outside) start = 0;
    original.currentTime = start;
    $("mark-in").value = start;
    $("mark-out").value = Math.min(seconds, start + 30);
    $("file-info").textContent =
        original.videoWidth +
        " × " +
        original.videoHeight +
        " · " +
        seconds +
        " seconds" +
        (outside
            ? " · Link timestamp outside recording."
            : start
              ? " · Jumped to " + start + "s. Choose manual to cut from here."
              : "");
}
original.onloadedmetadata = showReference;
$("manual").onchange = () => {
    const manual = $("manual").checked;
    $("markers").hidden = !manual;
    $("clip-settings").hidden = manual;
    $("start").textContent = manual ? "Create this clip →" : "Create Shorts →";
};
$("set-in").onclick = () =>
    ($("mark-in").value = Math.floor(original.currentTime));
$("set-out").onclick = () =>
    ($("mark-out").value = Math.floor(original.currentTime));
drop.ondragover = (e) => {
    e.preventDefault();
    drop.classList.add("drag");
};
drop.ondragleave = () => drop.classList.remove("drag");
drop.ondrop = (e) => {
    e.preventDefault();
    drop.ondragleave();
    $("file").files = e.dataTransfer.files;
    $("file").onchange();
};
const importer = setupImport({
    clear() {
        releaseSource();
        $("manual").checked = false;
        $("manual").onchange();
        if (resume) {
            $("start").textContent = "Restore previews →";
            $("clip-settings").hidden = true;
        }
    },
    reference: showReference,
    limit: () =>
        resume ? Math.max(+config.limit, resume.duration + 1) : +config.limit,
    preview(blob) {
        localUrl = URL.createObjectURL(blob);
        if (!resume) {
            $("source-monitor").hidden = false;
            original.src = localUrl;
        }
        return localUrl;
    },
});
$("cancel").onclick = () => controller.abort();
const resumeId = new URLSearchParams(location.hash.slice(1)).get("resume");
if (resumeId) {
    $("start").disabled = true;
    readDraft(resumeId)
        .then((d) => {
            resume = d;
            $("quality").value = String(d.height);
            $("resume").hidden = false;
            $("resume").textContent =
                "Reopen “" +
                d.title +
                "” · Choose the same source to restore your edits. No new video credit needed.";
            $("start").textContent = "Restore previews →";
            $("limit-note")?.remove();
            $("export-options").hidden = $("branding-options").hidden = true;
            $("clip-settings").hidden = true;
            $("options").open = true;
            if (d.youtube) {
                $("url").value = "https://youtu.be/" + d.youtube;
                $("url").oninput();
            }
            for (const key of ["intro", "outro"])
                if ($(key)) $(key).parentElement.hidden = true;
        })
        .catch((e) => problem(e.message))
        .finally(() => ($("start").disabled = false));
}
function segments(row) {
    return [parts.intro, segment(source, row), parts.outro].filter(Boolean);
}
async function prepare(signal) {
    if (!window.isSecureContext || !window.VideoEncoder || !window.VideoDecoder)
        throw Error(
            "Local video editing needs HTTPS or localhost and a browser with WebCodecs. Try current desktop Chrome or Edge.",
        );
    const file = $("file").files[0],
        link = $("url").value,
        yt = youtubeId(link);
    if (!resume) {
        const access = await api("/allowance");
        allowance(access);
        if (!access.videos)
            throw Error(
                "No video credits left today. Reopen an existing project or try after midnight PKT.",
            );
    }
    const blob = importer.blob();
    const fingerprint = await identify(blob);
    if (resume && fingerprint !== resume.fingerprint)
        throw Error(
            "This file does not match the saved project. Select the original recording.",
        );
    source = await openVideo(
        blob,
        resume ? Math.max(+config.limit, resume.duration + 1) : +config.limit,
        importer.audio(),
    );
    inputs.push(source);
    parts = {};
    for (const k of ["intro", "outro"]) {
        if (!(resume ? resume[k] : $(k)?.checked)) continue;
        if (!$(k))
            throw Error("This project needs a plan with branding access.");
        const saved = await asset(k);
        inputs.push(saved);
        if (resume && Math.abs(saved.duration - resume[k]) > 0.01)
            throw Error("Restore the original " + k + " in settings first.");
        parts[k] = { source: saved, start: 0, length: saved.duration };
    }
    if (resume) {
        allowance(await api("/allowance"));
        project = resume;
        return;
    }
    const settings = Object.fromEntries(
        ["maximum", "shortest", "longest"].map((k) => [k, +$(k).value]),
    );
    settings.minimum = settings.maximum;
    const manual = $("manual").checked;
    const start = $("mark-in").valueAsNumber,
        length = $("mark-out").valueAsNumber - start;
    if (manual) {
        if (
            !Number.isInteger(length) ||
            length < 5 ||
            length > 180 ||
            start < 0 ||
            start + length > source.duration
        )
            throw Error(
                "Choose a range of 5–180 seconds within the recording.",
            );
        Object.assign(settings, {
            minimum: 1,
            maximum: 1,
            shortest: length,
            longest: length,
        });
    }
    if (
        settings.minimum > settings.maximum ||
        settings.shortest > settings.longest
    )
        throw Error("Check your minimum and maximum settings.");
    const platforms = [
        ...document.querySelectorAll("[name=platform]:checked"),
    ].map((t) => +t.value);
    if (!platforms.length) throw Error("Select at least one platform.");
    const details = {
        ...settings,
        height: +$("quality").value,
        platforms,
        source: yt ? "youtube" : file ? "file" : "direct",
        duration: Math.floor(source.duration),
        ...(!yt ? { rights: $("rights").checked } : {}),
        branding: Math.ceil(
            Object.values(parts).reduce((t, p) => t + p.length, 0),
        ),
        intro: !!parts.intro,
        outro: !!parts.outro,
    };
    const preset = await api("/projects/check", details);
    if (manual && length > preset.clips.longest)
        throw Error(
            "Shorten the manual cut or remove branding to fit this platform.",
        );
    await check(
        preset.height,
        inputs.some((s) => s.audio),
    );
    signal.throwIfAborted();
    const rows = manual
        ? [{ start, length, score: null }]
        : await analyze(
              source,
              { ...details, ...preset.clips },
              analysisStage,
              signal,
          );
    if (!rows.length)
        throw Error("No complete clips found. Choose a shorter length.");
    project = {
        nonce: crypto.randomUUID(),
        title: file?.name || "Linked recording",
        youtube: yt,
        created: Date.now(),
        duration: details.duration,
        fingerprint,
        intro: parts.intro?.length,
        outro: parts.outro?.length,
        rows,
        targets: preset.targets,
        minimum: settings.minimum,
        height: preset.height,
    };
    return { ...details, nonce: project.nonce, count: rows.length };
}
let creating = false;
$("editor").onsubmit = async (event) => {
    event.preventDefault();
    if (!resume && !$("manual").checked) {
        if (+$("shortest").value > +$("longest").value)
            return problem(
                "Minimum duration must be at most the maximum duration.",
            );
        if (!document.querySelector("[name=platform]:checked"))
            return problem("Select a platform.");
    }
    if (busy || creating) return;
    $("error").hidden = true;
    creating = true;
    $("start").disabled = true;
    try {
        const lease = await acquire();
        lease.addEventListener(
            "abort",
            () => {
                importer.abort(lease.reason);
                controller?.abort(lease.reason);
            },
            { once: true },
        );
        if (!(await importer.ready(!!resume))) return;
        lease.throwIfAborted();
        $("editor").hidden = true;
        original.pause();
        const signal = begin("Preparing source");
        $("processing").hidden = true;
        $("transfer").append($("cancel"));
        $("job-quality").textContent = $("quality").value + "p · 9:16";
        $("queue-label").textContent = "Browser processing";
        showStage("analyze", "Preparing source", 0);
        $("transfer").scrollIntoView({ block: "center" });
        try {
            const request = await prepare(signal);
            signal.throwIfAborted();
            const files = [];
            let total = 0;
            for (const row of project.rows) {
                stage(
                    "Rendering preview " +
                        (files.length + 1) +
                        " of " +
                        project.rows.length,
                );
                previewStage(files.length, project.rows.length, 0);
                const blob = await renderClip(
                    row,
                    288,
                    signal,
                    true,
                    files.length,
                    project.rows.length,
                );
                total += blob.size;
                if (total > 300000000)
                    throw Error(
                        "This batch is too large for local previews. Choose fewer clips.",
                    );
                files.push(blob);
            }
            signal.throwIfAborted();
            stage("Finalizing previews");
            $("cancel").disabled = true;
            if (request) {
                const result = await api("/projects", request).catch(
                    async (e) => {
                        if (!(e instanceof TypeError)) throw e;
                        stage("Reconnecting to verify access");
                        return api("/projects", request);
                    },
                );
                allowance(result);
                project.permit = result.permit;
                project.expires = result.expires;
            }
            await persist();
            releaseSource();
            project.rows.forEach((row, i) => card(row, files[i], i));
            if (!$("transfer").hidden)
                showStage(
                    "ready",
                    files.length +
                        (files.length === 1 ? " clip ready" : " clips ready"),
                    100,
                );
            $("results").hidden = false;
            $("results").scrollIntoView({ block: "start" });
            $("all").click();
            $("resume").hidden = true;
            update();
        } catch (e) {
            inputs.forEach((s) => s.input.dispose());
            inputs = [];
            $("editor").hidden = false;
            if (!$("transfer").hidden)
                showStage("failed", "Processing stopped", 0);
            problem(
                signal.aborted
                    ? signal.reason?.name === "Error"
                        ? signal.reason.message
                        : "Cancelled before completion. No video credit used."
                    : e.message,
            );
        } finally {
            $("cancel").disabled = false;
            $("processing").append($("cancel"));
            end();
        }
    } catch (e) {
        problem(e.message);
    } finally {
        release();
        creating = false;
        $("start").disabled = false;
    }
};
function timing(item) {
    const core = segment(source, item.row);
    const total = segments(item.row).reduce((s, p) => s + p.length, 0);
    item.label.textContent =
        core.start.toFixed(1) +
        "–" +
        (core.start + core.length).toFixed(1) +
        "s · " +
        total.toFixed(1) +
        "s output · " +
        project.targets.join(", ");
}
function card(row, blob, i) {
    const box = document.createElement("article");
    box.className = "panel stack";
    box.innerHTML =
        '<video controls controlsList="nodownload" playsinline></video><label><input type="checkbox"> <b></b></label><small></small><button class="get-clip"></button>';
    box.querySelector("b").textContent =
        "Clip " +
        (i + 1) +
        (row.score === null ? " · Manual cut" : " · Score " + row.score);
    const item = {
        row,
        id: i + 1,
        box,
        video: box.querySelector("video"),
        url: URL.createObjectURL(blob),
        button: box.querySelector("button"),
        input: box.querySelector("input"),
        label: box.querySelector("small"),
        name: "reel-" + String(i + 1).padStart(2, "0") + ".mp4",
    };
    item.video.src = item.url;
    timing(item);
    item.video.onplay = () =>
        cards.forEach((other) => {
            if (other !== item) other.video.pause();
        });
    item.button.onclick = () => download([item], false);
    item.input.onchange = () => {
        if (selected().filter((c) => !paid(c)).length > remaining) {
            item.input.checked = false;
            if (!remaining) unlock();
            else
                problem(
                    "Choose any " +
                        remaining +
                        " new clips. Deselect one first to change your picks.",
                );
        }
        update();
    };
    box.append(controls(item, apply));
    cards.push(item);
    $("clips").append(box);
}
async function apply(item, edit) {
    if (busy) return;
    const signal = begin("Applying edits to clip " + item.id);
    try {
        const preview = await render(
            segments({ ...item.row, edit }),
            288,
            signal,
            true,
        );
        signal.throwIfAborted();
        item.row.edit = edit;
        item.dirty = false;
        URL.revokeObjectURL(item.url);
        item.url = URL.createObjectURL(preview);
        item.video.src = item.url;
        timing(item);
        await persist();
        item.box.querySelector("details").open = false;
    } catch (e) {
        problem(
            signal.aborted
                ? "Edit cancelled. Your previous cut is unchanged."
                : e.message,
        );
    } finally {
        end();
        item.box.scrollIntoView({ block: "center" });
    }
}
const paid = (c) => c.row.day === day;
const selected = () => cards.filter((c) => c.input.checked);
function picks() {
    let left = remaining;
    return cards.filter((c) => paid(c) || left-- > 0);
}
function update() {
    for (const c of cards) {
        c.button.textContent = paid(c)
            ? "Download again"
            : remaining
              ? "Download MP4"
              : "Locked · Upgrade";
        c.box.classList.toggle("chosen", c.input.checked);
    }
    $("zip").disabled = selected().length === 0;
    $("zip").textContent = "Download ZIP (" + selected().length + ")";
    $("status").textContent =
        cards.length +
        (cards.length === 1 ? " highlight · " : " highlights · ") +
        remaining +
        " new downloads left today. Choose any clips. Same-day retries are free." +
        (cards.length < project.minimum
            ? " Made " +
              cards.length +
              " of " +
              project.minimum +
              " requested clips to fit the video."
            : "");
}
$("all").onclick = () => {
    const list = picks();
    cards.forEach((c) => (c.input.checked = list.includes(c)));
    update();
};
$("clear").onclick = () => {
    cards.forEach((c) => (c.input.checked = false));
    update();
};
$("zip").onclick = () => download(selected(), true);

$("dismiss").onclick = () => document.querySelector("dialog").close();
$("sync").onclick = $("refresh").onclick = async () => {
    document.querySelector("dialog").close();
    try {
        allowance(await api("/allowance"));
        update();
        $("error").hidden = true;
    } catch (e) {
        problem(e.message);
    }
};
async function download(list, zip) {
    if (busy) return;
    if (zip && !zipAllowed) return unlock();
    if (!list.length)
        return remaining ? problem("Select clips first.") : unlock();
    if (list.some((c) => c.dirty))
        return problem("Apply your edits before exporting.");
    if (list.filter((c) => !paid(c)).length > remaining) return unlock();
    const signal = begin("Checking download access");
    try {
        const seconds = list.reduce(
            (sum, c) => sum + segments(c.row).reduce((t, p) => t + p.length, 0),
            0,
        );
        if ((seconds * project.height) / 720 > 1200)
            throw Error("Choose fewer clips for a smaller ZIP.");
        const result = await api("/projects/download", {
            permit: project.permit,
            ids: list.map((c) => c.id),
            zip,
        });
        allowance(result);
        list.forEach((c) => (c.row.day = day));
        await persist();
        const exports = [];
        for (const c of list) {
            signal.throwIfAborted();
            stage(
                "Exporting MP4 · " +
                    (exports.length + 1) +
                    " of " +
                    list.length,
            );
            exports.push(
                await renderClip(
                    c.row,
                    result.height,
                    signal,
                    false,
                    exports.length,
                    list.length,
                ),
            );
        }
        signal.throwIfAborted();
        const a = document.createElement("a");
        let file = exports[0];
        if (zip) {
            const { default: Zip } = await import("jszip");
            const archive = new Zip();
            list.forEach((c, i) => archive.file(c.name, exports[i]));
            file = await archive.generateAsync(
                { type: "blob", streamFiles: true },
                (p) => stage("Preparing ZIP", p.percent / 100),
            );
            signal.throwIfAborted();
        }
        a.href = URL.createObjectURL(file);
        a.download = zip
            ? "PrimePortStudio-" + project.nonce.slice(0, 8) + ".zip"
            : list[0].name;
        setTimeout(() => URL.revokeObjectURL(a.href), 60000);
        a.click();
    } catch (e) {
        problem(
            signal.aborted
                ? "Export cancelled. Retry these clips today without extra credits."
                : e.message,
        );
    } finally {
        end();
        update();
    }
}
window.addEventListener("pagehide", (e) => {
    if (!e.persisted) {
        releaseSource();
        importer.abort();
        controller?.abort();
        cards.forEach((c) => URL.revokeObjectURL(c.url));
        inputs.forEach((s) => s.input.dispose());
    }
});
window.addEventListener("beforeunload", (e) => {
    if (
        busy ||
        cards.some((c) => c.dirty) ||
        $("saved").textContent.startsWith("Device storage unavailable")
    ) {
        e.preventDefault();
        e.returnValue = true;
    }
});
