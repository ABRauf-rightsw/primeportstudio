import { transfer } from "./media/transfer.js";
import { providers, openVideo, youtubeId } from "./media/source.js";
import { photoVideo } from "./media/photo.js";

const $ = (id) => document.getElementById(id);
import { enqueue, showStage, discard, pending } from "./media/reel-queue.js";
export function setupImport({ preview, clear, reference, limit }) {
    let leaving = false;
    let selected,
        batch,
        request,
        version = 0,
        previous = null;
    const yt = () => youtubeId($("url").value);
    const direct = () => $("url").value.trim();
    const local = () => $("file").files[0];
    const message = (text) => {
        $("import-status").hidden = !text;
        $("import-status").textContent = text;
    };
    function buttons() {
        $("rights").disabled = $("rights").parentElement.hidden = !!yt();
        $("yt-notice").hidden = !yt();
        $("fetch-source").hidden =
            !direct() || !!yt() || !!selected || !!request;
        $("abort-source").hidden = !request;
        $("editor").inert = !!request;
        $("start").hidden = !!request;
        $("start").disabled = !!request;
        if ($("resume").hidden && !$("manual").checked)
            $("start").textContent = request
                ? "Fetching video…"
                : "Create Shorts →";
    }
    function reset() {
        version++;
        transfer.stop();
        request?.abort();
        request = null;
        selected = batch = null;
        $("transfer").hidden = true;
        $("cancel-existing").hidden = true;
        $("retry-source").hidden = true;
        clear();
        $("save-source").hidden = true;
        $("save-source").removeAttribute("href");
        $("error").hidden = true;
        message("");
    }
    function display(blob, text) {
        selected = blob;
        const url = preview(blob);
        if (url && !yt()) {
            $("save-source").href = url;
            $("save-source").hidden = false;
            $("save-source").download =
                "source." +
                ({
                    "video/mp4": "mp4",
                    "video/webm": "webm",
                    "video/quicktime": "mov",
                    "video/x-matroska": "mkv",
                }[blob.type] || "video");
        }
        message(text);
    }
    $("url").oninput = () => {
        if (yt() && yt() === previous) {
            reference();
            return;
        }
        reset();
        previous = yt();
        $("file").value = "";
        buttons();
    };
    $("file").onchange = () => {
        reset();
        previous = null;
        $("url").value = "";
        buttons();
        if (local()) {
            preview(local());
            $("options").open = true;
        }
    };
    async function fetchSource() {
        if (selected || local()) return true;
        $("error").hidden = true;
        if (!direct()) return false;
        const token = version;
        request = new AbortController();
        const signal = request.signal;
        buttons();
        message("");
        $("cancel-existing").hidden = true;
        $("retry-source").hidden = true;
        $("queue-label").textContent = yt()
            ? "Video queue"
            : "Local processing";
        $("job-quality").textContent = $("quality").value + "p · 9:16";
        showStage("download", "Connecting…");
        $("transfer").scrollIntoView({ block: "center" });
        if (!yt()) transfer.start();
        try {
            let blob = yt()
                ? (batch = await enqueue(yt(), signal)).blob
                : await providers.direct(direct(), signal, transfer.update);
            signal.throwIfAborted();
            if (!yt()) transfer.complete(blob.size);
            if (yt()) {
                const input = await openVideo(blob, limit());
                input.input.dispose();
                signal.throwIfAborted();
                selected = blob;
                discard(batch.job);
                return true;
            }
            const image = blob.type.startsWith("image/");
            if (image) {
                message("Creating a 15-second image clip…");
                blob = await photoVideo(blob, signal);
            }
            message("Checking format and duration…");
            const video = await openVideo(blob, limit());
            video.input.dispose();
            signal.throwIfAborted();
            if (image) {
                $("shortest").value = 15;
                $("longest").value = 15;
                $("maximum").value = 1;
            }

            display(
                blob,
                image
                    ? "Image ready · 15 seconds, no audio. Download the MP4 to reopen later."
                    : "Video ready · " +
                          (blob.size / 1e6).toFixed(1) +
                          " MB · No credit used.",
            );
            return true;
        } catch (e) {
            if (token === version) {
                if (yt() && !leaving) discard(pending()?.job);
                showStage(
                    "failed",
                    signal.aborted ? "Cancelled" : "Import stopped",
                    undefined,
                );
                $("retry-source").hidden = false;
                message(
                    signal.aborted
                        ? "Import cancelled. No credit used."
                        : e.message,
                );
            }
            return false;
        } finally {
            if (token === version) {
                transfer.stop();
                request = null;
                buttons();
            }
        }
    }
    $("quality").addEventListener("change", () => {
        if (yt()) {
            reset();
            buttons();
        }
    });
    $("retry-source").onclick = () => $("editor").requestSubmit();
    $("fetch-source").onclick = fetchSource;
    $("abort-source").onclick = () => request?.abort();

    return {
        blob: () => local() || selected,
        batch: () =>
            batch &&
            ["maximum", "shortest", "longest"].every(
                (k) => batch.data[k] === +$(k).value,
            )
                ? batch
                : null,
        async ready() {
            if (request) return false;
            if (local() || selected) return true;
            if (!direct()) {
                message("Paste a YouTube link or choose a video.");
                $("url").focus();
                return false;
            }
            const ok = await fetchSource();
            if (!ok) $("import-status").scrollIntoView({ block: "center" });
            return ok;
        },
        abort() {
            leaving = true;
            request?.abort();
        },
    };
}
