import { asset } from "./assets.js";
import { openVideo } from "./media/source.js";
import { render, check } from "./media/engine.js";
import { outputSize, logoBitmap, drawMark } from "./media/branding.js";
import { cleanup, outputTarget, disposeOutputs } from "./media/batch-output.js";

const $ = (id) => document.getElementById(id),
    queue = [],
    sample = $("sample"),
    overlay = $("overlay"),
    review = $("review"),
    config = $("batch").dataset;
let active,
    controller,
    logo,
    loading = false,
    serial = 0;
const ready = () => queue.filter((i) => i.blob);
function notice(message = "", failed = false) {
    const el = $("batch-status");
    $("batch-message").textContent = message;
    el.hidden = !message;
    el.classList.toggle("failed", failed);
}
function refresh() {
    const busy = !!controller;
    $("branding").disabled = $("files").disabled = busy;
    $("start").disabled = busy || loading || !queue.some((i) => !i.blob);
    $("clear").disabled = busy || !queue.length;
    $("total").textContent = queue.length;
    if ($("zip")) $("zip").disabled = busy || !ready().length;
    for (const item of queue) item.removeButton.disabled = busy;
}
function mark() {
    const image = $("mark").value === "logo" ? logo : null,
        text = $("mark").value === "text" ? $("caption").value.trim() : "";
    return image || text
        ? {
              image,
              text,
              color: $("color").value,
              position: $("position").value,
              scale: +$("scale").value,
              opacity: +$("opacity").value,
          }
        : null;
}
function preview() {
    for (const key of ["intro", "outro"])
        if ($(key)) $(key + "-picker").hidden = $(key).value !== "file";
    for (const key of ["scale", "opacity"])
        $(key + "-value").textContent = $(key).value + "%";
    const type = $("mark").value;
    $("logo-box").hidden = type !== "logo";
    $("color-box").hidden = $("text-box").hidden = type !== "text";
    $("placement").hidden = type === "off";
    if (!sample.videoWidth) return;
    const size = outputSize(
        sample.videoWidth,
        sample.videoHeight,
        +$("quality").value,
    );
    overlay.width = size.width;
    overlay.height = size.height;
    drawMark(overlay.getContext("2d"), size, mark());
}
$("branding").oninput = preview;
$("logo").onchange = async () => {
    loading = true;
    refresh();
    logo?.close();
    logo = null;
    $("logo").disabled = true;
    try {
        logo = await logoBitmap($("logo").files[0]);
        notice();
    } catch (e) {
        notice(e.message, true);
    } finally {
        loading = false;
        $("logo").disabled = false;
        preview();
        refresh();
    }
};
function select(item) {
    active?.row.classList.remove("active");
    sample.pause();
    if (sample.src) URL.revokeObjectURL(sample.src);
    sample.removeAttribute("src");
    sample.load();
    active = item;
    $("player").hidden = $("transport").hidden = true;
    $("sample-name").textContent = item?.file.name || "Select a video";
    if (!item) return;
    item.row.classList.add("active");
    sample.src = URL.createObjectURL(item.file);
}
sample.onloadedmetadata = () => {
    const ratio = sample.videoWidth / sample.videoHeight;
    if (!ratio) return;
    $("player").style.width = "min(100%, " + 340 * ratio + "px)";
    $("player").style.aspectRatio = ratio;
    $("player").hidden = $("transport").hidden = false;
    $("seek").max = sample.duration;
    preview();
};
sample.onerror = () => {
    if (active)
        $("sample-name").textContent = "Preview unavailable for this file";
};
sample.ontimeupdate = () => {
    $("seek").value = sample.currentTime;
    $("clock").textContent = sample.currentTime.toFixed(1) + "s";
};
$("seek").oninput = () => (sample.currentTime = +$("seek").value);
sample.onplay = () => ($("play").textContent = "Pause");
sample.onpause = () => ($("play").textContent = "Play");
$("play").onclick = () =>
    sample.paused
        ? sample.play().catch(() => notice("Unable to play preview.", true))
        : sample.pause();
$("close").onclick = () => review.close();
review.onclose = () => {
    const v = review.querySelector("video");
    v.pause();
    v.removeAttribute("src");
    v.load();
};
function save(url, name) {
    const a = document.createElement("a");
    a.href = url;
    a.download = name;
    a.click();
}
function button(parent, label, action, cls = "secondary") {
    const b = document.createElement("button");
    b.textContent = label;
    b.className = cls;
    b.onclick = action;
    parent.append(b);
    return b;
}
function remove(item) {
    queue.splice(queue.indexOf(item), 1);
    if (active === item) select(queue[0]);
    if (item.url) URL.revokeObjectURL(item.url);
    item.target?.remove();
    item.row.remove();
    if (!queue.length) $("queue").textContent = "Your videos will appear here.";
}
$("clear").onclick = () => {
    if (
        ready().length &&
        !confirm("Remove all results from this page? Save your MP4s first.")
    )
        return;
    queue.slice().forEach(remove);
    notice();
    refresh();
};
function add(files) {
    if (controller) return;
    let skipped = 0;
    for (const file of files) {
        if (
            !file.size ||
            (file.type && !file.type.startsWith("video/")) ||
            queue.some(
                (i) =>
                    i.file.name === file.name &&
                    i.file.size === file.size &&
                    i.file.lastModified === file.lastModified,
            )
        ) {
            skipped++;
            continue;
        }
        if (!queue.length) $("queue").replaceChildren();
        const row = document.createElement("div"),
            actions = document.createElement("div"),
            status = document.createElement("small"),
            bar = document.createElement("progress");
        row.className = "batch-row";
        actions.className = "row";
        bar.value = 0;
        bar.hidden = true;
        status.textContent = "Waiting";
        row.append(actions, status, bar);
        $("queue").append(row);
        const item = {
            file,
            actions,
            row,
            status,
            bar,
            name:
                ++serial +
                "-" +
                file.name
                    .replace(/\.[^.]+$/, "")
                    .replace(/[^\p{L}\p{N} _-]/gu, "_")
                    .slice(0, 100) +
                "-branded.mp4",
        };
        queue.push(item);
        button(actions, file.name, () => select(item), "file-name");
        item.removeButton = button(actions, "Remove", () => {
            if (item.blob && !confirm("Remove this result from the queue?"))
                return;
            remove(item);
            notice();
            refresh();
        });
        if (!active) select(item);
    }
    notice(
        skipped
            ? skipped + " duplicate, empty or unsupported files skipped."
            : "",
    );
    refresh();
}
$("files").onchange = (e) => {
    add(e.target.files);
    e.target.value = "";
};
$("drop").ondragover = (e) => e.preventDefault();
$("drop").ondrop = (e) => {
    e.preventDefault();
    add(e.dataTransfer.files);
};
async function api(op, data = {}) {
    const send = () =>
        fetch("/bulk/" + op, {
            method: "POST",
            headers: {
                Accept: "application/json",
                "Content-Type": "application/json",
                "X-CSRF-TOKEN": document.querySelector("meta[name=csrf-token]")
                    .content,
            },
            body: JSON.stringify(data),
            signal: AbortSignal.timeout(20000),
        });
    const response = await send()
        .catch(send)
        .catch(() => {
            throw Object.assign(Error("Check your connection and retry."), {
                stop: true,
            });
        });
    const result = await response.json().catch(() => ({}));
    if (!response.ok)
        throw Object.assign(
            Error(
                response.status === 419 || response.status === 401
                    ? "Session expired. Save ready files and sign in again."
                    : result.message || "Unable to verify your plan.",
            ),
            { stop: response.status !== 422 },
        );
    if (op !== "zip")
        $("balance").textContent =
            result.videos +
            " videos · " +
            result.downloads +
            " downloads left today";
    return result;
}
async function clip(key) {
    if (!$(key) || $(key).value === "none") return null;
    if ($(key).value === "saved") return asset(key);
    const file = $(key + "-file").files[0];
    if (!file || file.size > 20000000)
        throw Error("Choose an " + key + " video up to 20 MB.");
    return openVideo(file, 10);
}
async function processItem(item, intro, outro, style, signal) {
    const source = await openVideo(item.file, +config.limit);
    let target;
    try {
        item.nonce ??= crypto.randomUUID();
        const data = {
            nonce: item.nonce,
            duration: Math.ceil(source.duration),
            intro: !!intro,
            outro: !!outro,
            watermark: !!style,
            rights: true,
        };
        const plan = await api("check", data);
        const quality = Math.min(plan.height, +$("quality").value);
        const size = outputSize(
            await source.video.getDisplayWidth(),
            await source.video.getDisplayHeight(),
            quality,
        );
        const parts = [intro, source, outro].filter(Boolean).map((s) => ({
            source: s,
            start: 0,
            length: s.duration,
            main: s === source,
        }));
        const duration = parts.reduce((a, b) => a + b.length, 0);
        await check(
            quality,
            parts.some((p) => p.source.audio),
            size,
        );
        signal.throwIfAborted();
        target = await outputTarget(
            duration * (quality === 720 ? 400000 : 700000),
            ready().reduce(
                (sum, i) => sum + (i.target.stream ? 0 : i.blob.size),
                0,
            ),
        );
        const all = $("all-parts").checked;
        item.bar.value = 0;
        item.bar.hidden = false;
        const label = $("batch-message").textContent.split(" · ")[0];
        const blob = await target.read(
            await render(parts, quality, signal, false, {
                size,
                stream: target.stream,
                overlay(ctx, size, part) {
                    if (all || part.main) drawMark(ctx, size, style);
                },
                progress(time) {
                    item.bar.value = time / duration;
                    $("batch-message").textContent =
                        label +
                        " · " +
                        Math.floor(item.bar.value * 100) +
                        "% · Keep this tab open.";
                    item.status.textContent =
                        "Processing " + Math.floor(item.bar.value * 100) + "%";
                },
            }),
        );
        signal.throwIfAborted();
        if (!blob.size) throw Error("Empty MP4. Try another source.");
        $("cancel").disabled = true;
        item.status.textContent = "Finishing…";
        await api("export", data);
        item.target = target;
        item.blob = blob;
        item.url = URL.createObjectURL(blob);
        item.status.textContent =
            "Ready · " +
            size.width +
            " × " +
            size.height +
            " · " +
            (blob.size / 1e6).toFixed(1) +
            " MB";
        button(item.actions, "Preview", () => {
            sample.pause();
            review.querySelector("video").src = item.url;
            review.showModal();
        });
        button(
            item.actions,
            "Save MP4",
            () => save(item.url, item.name),
            "btn",
        );
    } finally {
        if (!item.blob) await target?.remove();
        source.input.dispose();
        item.bar.hidden = true;
        $("cancel").disabled = false;
    }
}
$("cancel").onclick = () => controller?.abort();
$("start").onclick = async () => {
    if (!window.isSecureContext || !crypto.randomUUID)
        return notice("Open this editor over HTTPS in Chrome or Edge.", true);
    if (!$("rights").checked)
        return notice("Confirm permission before processing.", true);
    const style = mark();
    if ($("mark").value === "logo" && !style)
        return notice("Choose a logo or turn off the watermark.", true);
    controller = new AbortController();
    const { signal } = controller;
    sample.pause();
    refresh();
    notice("Checking branding…");
    $("cancel").hidden = false;
    let intro, outro;
    try {
        intro = await clip("intro");
        outro = await clip("outro");
        if (!intro && !outro && !style)
            throw Error("Add an intro, outro or watermark to start.");
        const pending = queue.filter((i) => !i.blob);
        for (const [index, item] of pending.entries()) {
            signal.throwIfAborted();
            notice(
                "Processing " +
                    (index + 1) +
                    " of " +
                    pending.length +
                    " · Keep this tab open.",
            );
            item.status.classList.remove("failed");
            item.status.textContent = "Checking video…";
            try {
                await processItem(item, intro, outro, style, signal);
            } catch (e) {
                item.status.textContent = signal.aborted
                    ? "Stopped"
                    : e.message;
                item.status.classList.add("failed");
                if (e.stop || signal.aborted) throw e;
            }
        }
        notice(
            ready().length +
                " of " +
                queue.length +
                " ready. " +
                (ready().length === queue.length
                    ? "Save your files before leaving."
                    : "Check the queue and retry unfinished files."),
        );
    } catch (e) {
        notice(
            signal.aborted
                ? "Processing stopped. Ready files are still available."
                : e.message,
            true,
        );
    } finally {
        intro?.input.dispose();
        outro?.input.dispose();
        controller = null;
        $("cancel").hidden = true;
        refresh();
    }
};
if ($("zip"))
    $("zip").onclick = async () => {
        const items = ready();
        if (items.reduce((sum, i) => sum + i.blob.size, 0) > 350000000)
            return notice(
                "Batch exceeds 350 MB. Save each MP4 separately.",
                true,
            );
        controller = new AbortController();
        refresh();
        notice("Preparing ZIP…");
        try {
            await api("zip");
            const { default: Zip } = await import("jszip");
            const archive = new Zip();
            for (const item of items) archive.file(item.name, item.blob);
            const url = URL.createObjectURL(
                await archive.generateAsync({ type: "blob" }),
            );
            save(url, "PrimePort-batch.zip");
            setTimeout(() => URL.revokeObjectURL(url), 60000);
            notice("ZIP prepared.");
        } catch (e) {
            notice(e.message, true);
        } finally {
            controller = null;
            refresh();
        }
    };
window.addEventListener("beforeunload", (e) => {
    if (controller || ready().length) {
        e.preventDefault();
        e.returnValue = true;
    }
});
window.addEventListener("pagehide", (e) => {
    if (!e.persisted) disposeOutputs();
});
cleanup();
preview();
refresh();
