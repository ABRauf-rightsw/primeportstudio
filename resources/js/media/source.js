import { Input, ALL_FORMATS, BlobSource } from "mediabunny";
export function youtubeId(value) {
    let u;
    try {
        const text = value.trim();
        u = new URL(
            /^(?:[\w-]+\.)?(?:youtube(?:-nocookie)?\.com|youtu\.be)\//i.test(
                text,
            )
                ? "https://" + text
                : text,
        );
    } catch {
        return null;
    }
    if (!["http:", "https:"].includes(u.protocol) || u.username || u.password)
        return null;
    const host = u.hostname.toLowerCase(),
        parts = u.pathname.split("/");
    let id;
    if (["youtu.be", "www.youtu.be"].includes(host)) id = parts[1];
    else if (
        [
            "youtube.com",
            "www.youtube.com",
            "m.youtube.com",
            "music.youtube.com",
            "youtube-nocookie.com",
            "www.youtube-nocookie.com",
        ].includes(host)
    ) {
        id = /^\/watch\/?$/.test(u.pathname)
            ? u.searchParams.get("v")
            : ["shorts", "live", "embed", "v"].includes(parts[1])
              ? parts[2]
              : null;
    }
    return /^[a-zA-Z0-9_-]{11}$/.test(id || "") ? id : null;
}
export const providers = {
    file: async (file) => file,
    direct: async (link, signal, report = () => {}) => {
        let url;
        try {
            url = new URL(link);
        } catch {
            throw Error("Enter a complete HTTPS video link.");
        }
        if (
            url.protocol !== "https:" ||
            url.username ||
            url.password ||
            /(^|\.)(youtube\.com|youtu\.be|youtube-nocookie\.com|instagram\.com|tiktok\.com|facebook\.com)$/i.test(
                url.hostname,
            )
        )
            throw Error(
                "Use a direct HTTPS media link. A social post or watch page cannot supply the source file.",
            );
        const res = await fetch(url, {
            signal,
            credentials: "omit",
            referrerPolicy: "no-referrer",
            cache: "no-store",
        }).catch(() => {
            signal.throwIfAborted();
            throw Error(
                "The host is unavailable or blocks browser access (CORS). Check the link or choose a file.",
            );
        });
        const total = Number(res.headers.get("content-length")),
            type = (res.headers.get("content-type") || "")
                .split(";")[0]
                .trim()
                .toLowerCase();
        const image = ["image/jpeg", "image/webp", "image/png"].includes(type);
        const limit = image ? 12000000 : 500000000;
        function reject(message) {
            res.body?.cancel().catch(() => {});
            throw Error(message);
        }
        if (!res.ok || !res.body || res.status === 206)
            reject(
                "Could not retrieve the full file (HTTP " +
                    res.status +
                    "). Check access and try a fresh link.",
            );
        if (
            !image &&
            !type.startsWith("video/") &&
            type &&
            type !== "application/octet-stream"
        )
            reject(
                "This link returned a page or unsupported format. Use a video, JPEG, PNG or WebP file URL.",
            );
        const tooLarge = image
            ? "Choose an image up to 12 MB."
            : "Video exceeds 500 MB. Choose a local file instead.";
        if (total > limit) reject(tooLarge);
        const reader = res.body.getReader(),
            chunks = [];
        let bytes = 0;
        while (true) {
            const { value, done } = await reader.read().catch(() => {
                signal.throwIfAborted();
                throw Error("Download interrupted. Retry the link.");
            });
            if (done) break;
            bytes += value.byteLength;
            if (bytes > limit) {
                await reader.cancel().catch(() => {});
                throw Error(tooLarge);
            }
            chunks.push(value);
            report(bytes, total);
        }
        if (!bytes) throw Error("This file is empty.");
        return new Blob(chunks, { type });
    },
};
export async function openVideo(blob, limit, audioBlob) {
    const separate = audioBlob
        ? new Input({ source: new BlobSource(audioBlob), formats: ALL_FORMATS })
        : null;
    const input = new Input({
        source: new BlobSource(blob),
        formats: ALL_FORMATS,
    });
    try {
        const video = await input.getPrimaryVideoTrack(),
            audio = await (separate || input).getPrimaryAudioTrack();
        if (
            !video ||
            (separate && !audio) ||
            !(await video.canDecode()) ||
            (audio && !(await audio.canDecode()))
        )
            throw Error();
        const duration = await input.computeDuration();
        if (!(duration > 0 && duration <= limit)) throw Error();
        return {
            video,
            audio,
            duration,
            input: separate
                ? {
                      dispose() {
                          input.dispose();
                          separate.dispose();
                      },
                  }
                : input,
        };
    } catch {
        input.dispose();
        separate?.dispose();
        throw Error(
            "Choose a playable video within " +
                limit +
                " seconds. Try H.264 MP4 with AAC audio.",
        );
    }
}
