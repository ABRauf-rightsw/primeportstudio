const field = (name) => document.getElementById("transfer-" + name);
const mb = (size) => (size / 1e6).toFixed(1) + " MB";
function time(seconds) {
    const s = Math.ceil(seconds);
    if (s < 60) return s + "s";
    if (s < 3600) return Math.floor(s / 60) + "m " + (s % 60) + "s";
    return Math.floor(s / 3600) + "h " + Math.floor((s % 3600) / 60) + "m";
}
let samples,
    bytes,
    total,
    estimated,
    prev,
    stamp,
    rate,
    timer,
    history,
    lastReceived;
function draw(done = false) {
    const known = Number.isFinite(total) && total > 0;
    const pct = done
        ? 100
        : known
          ? Math.min(99, Math.floor((bytes / total) * 100))
          : null;
    const stalled = performance.now() - lastReceived > 4000;
    const speed = stalled ? 0 : rate;
    field("title").textContent = done
        ? "Verifying video"
        : !bytes
          ? "Connecting…"
          : stalled
            ? "Waiting for data…"
            : "Downloading video";
    field("percent").textContent =
        pct === null ? "—" : (estimated && !done ? "≈" : "") + pct + "%";
    if (pct === null) field("bar").removeAttribute("value");
    else field("bar").value = pct;
    field("size").textContent =
        mb(bytes) +
        (known && !done ? " / " + (estimated ? "~" : "") + mb(total) : "");
    field("speed").textContent =
        speed > 0
            ? speed >= 1e6
                ? (speed / 1e6).toFixed(2) + " MB/s"
                : Math.round(speed / 1000) + " KB/s"
            : stalled && bytes
              ? "0 KB/s"
              : "—";
    field("eta").textContent = done
        ? "Done"
        : known &&
            speed > 0 &&
            total > bytes &&
            samples.length >= (estimated ? 3 : 7)
          ? "~" + time((total - bytes) / speed)
          : "—";
    const max = Math.max(1, ...history);
    const line = history
        .map(
            (v, i) =>
                (i ? "L" : "M") +
                (600 * i) / Math.max(1, history.length - 1) +
                " " +
                (58 - (54 * v) / max).toFixed(1),
        )
        .join(" ");
    document.getElementById("speed-line").setAttribute("d", line);
    document
        .getElementById("speed-area")
        .setAttribute("d", history.length > 1 ? line + " L600 60 L0 60 Z" : "");
}
function sample() {
    const now = performance.now();
    if (bytes) {
        if (now - stamp < 300) return;
        if (estimated && bytes === prev && now - lastReceived < 4000) {
            draw();
            return;
        }
        const current = ((bytes - prev) * 1000) / Math.max(1, now - stamp);
        samples.push({ now, bytes });
        if (samples.length > 21) samples.shift();
        const base = samples[0];
        rate = ((bytes - base.bytes) * 1000) / (now - base.now);
        history.push(current);
        if (history.length > 61) history.shift();
    }
    prev = bytes;
    stamp = now;
    draw();
}
export const transfer = {
    start() {
        clearInterval(timer);
        prev = bytes = total = rate = 0;
        estimated = false;
        samples = [];
        history = [0];
        stamp = lastReceived = performance.now();
        draw();
        timer = setInterval(sample, 500);
        document
            .getElementById("transfer")
            .scrollIntoView({ block: "nearest" });
    },
    update(size, length, approx = false) {
        const first = !bytes;
        if (approx && size === bytes && total === length) return;
        bytes = size;
        total = length;
        estimated = approx;
        lastReceived = performance.now();
        if (first && bytes) {
            stamp = lastReceived;
            samples.push({ now: stamp, bytes });
            prev = bytes;
            draw();
        } else if (approx) sample();
    },
    complete(size) {
        clearInterval(timer);
        bytes = total = size;
        draw(true);
    },
    stop() {
        clearInterval(timer);
    },
};
