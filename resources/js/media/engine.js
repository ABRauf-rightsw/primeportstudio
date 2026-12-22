import { framing, paint } from "./edit.js";
import {
    AudioBufferSink,
    CanvasSink,
    Output,
    BufferTarget,
    StreamTarget,
    Mp4OutputFormat,
    CanvasSource,
    AudioBufferSource,
    canEncodeVideo,
    canEncodeAudio,
} from "mediabunny";

const dimensions = (height) => ({ width: height, height: (height * 16) / 9 });
export async function check(height, sound, size = dimensions(height)) {
    if (
        !(await canEncodeVideo("avc", size)) ||
        (sound &&
            !(await canEncodeAudio("aac", {
                sampleRate: 48000,
                numberOfChannels: 2,
            })))
    )
        throw Error(
            "MP4 encoding unavailable. Try desktop Chrome or Edge over HTTPS with hardware acceleration.",
        );
}
export async function analyze(source, settings, stage, signal) {
    const n = settings.duration,
        energy = Array(n).fill(0),
        motion = Array(n).fill(0);
    if (source.audio) {
        stage("Analyzing audio and pauses");
        for await (const { buffer, timestamp } of new AudioBufferSink(
            source.audio,
        ).buffers()) {
            signal.throwIfAborted();
            const samples = buffer.getChannelData(0),
                i = Math.floor(timestamp);
            if (i < 0 || i >= n) continue;
            let total = 0;
            for (let j = 0; j < samples.length; j += 8)
                total += samples[j] ** 2;
            if (!energy[i] && i % 2 === 0)
                stage("Analyzing audio and pauses", i / n);
            energy[i] += total / buffer.sampleRate;
        }
    }
    const sink = new CanvasSink(source.video, {
        width: 32,
        height: 18,
        fit: "fill",
        poolSize: 1,
    });
    let previous,
        i = 0;
    for await (const frame of sink.canvasesAtTimestamps(
        energy.map((_, i) => i + 0.2),
    )) {
        signal.throwIfAborted();
        if (i % 5 === 0) stage("Detecting visual changes", i / n);
        if (frame) {
            const pixels = frame.canvas
                .getContext("2d")
                .getImageData(0, 0, 32, 18).data;
            let delta = 0;
            if (previous)
                for (let j = 0; j < pixels.length; j += 4)
                    delta += Math.abs(pixels[j + 1] - previous[j + 1]);
            motion[i] = Math.min(1, delta / (32 * 18 * 60));
            previous = pixels;
        }
        i++;
    }
    stage("Ranking candidate clips");
    return new Promise((resolve, reject) => {
        const worker = new Worker(
            new URL("./rank.worker.js", import.meta.url),
            { type: "module" },
        );
        worker.onmessage = (e) => {
            worker.terminate();
            resolve(e.data);
        };
        worker.onerror = () => {
            worker.terminate();
            reject(Error("Analysis failed. Try a shorter video."));
        };
        signal.addEventListener(
            "abort",
            () => {
                worker.terminate();
                reject(signal.reason);
            },
            { once: true },
        );
        worker.postMessage({ energy, motion, settings });
    });
}

// Render each bounded segment at the same sample rate for seamless branding joins.
async function soundtrack({ source, start, length, edit }, signal) {
    const ctx = new OfflineAudioContext(2, Math.round(length * 48000), 48000);
    const gain = ctx.createGain();
    gain.connect(ctx.destination);
    const level = (edit?.volume ?? 100) / 100;
    gain.gain.value = level;
    if (edit?.fade) {
        const ramp = Math.min(0.4, length / 3);
        gain.gain.setValueAtTime(0, 0);
        gain.gain.linearRampToValueAtTime(level, ramp);
        gain.gain.setValueAtTime(level, length - ramp);
        gain.gain.linearRampToValueAtTime(0, length);
    }
    if (source.audio)
        for await (const { timestamp, buffer } of new AudioBufferSink(
            source.audio,
        ).buffers(start, start + length)) {
            signal.throwIfAborted();
            const node = ctx.createBufferSource();
            node.buffer = buffer;
            node.connect(gain);
            node.start(
                Math.max(0, timestamp - start),
                Math.max(0, start - timestamp),
            );
        }
    return ctx.startRendering();
}
async function appendAudio(audio, part, signal, chunked) {
    // Whole recordings can be hours long. Decode bounded windows for batch exports.
    const step = chunked ? 12 : part.length;
    for (let offset = 0; offset < part.length; offset += step) {
        signal.throwIfAborted();
        const length = Math.min(step, part.length - offset);
        if (Math.round(length * 48000) < 1) break;
        const buffer = await soundtrack(
            { ...part, start: part.start + offset, length },
            signal,
        );
        signal.throwIfAborted();
        await audio.add(buffer);
    }
}
export async function render(
    parts,
    height,
    signal,
    preview = false,
    options = {},
) {
    const size = options.size ?? dimensions(height),
        canvas = document.createElement("canvas");
    Object.assign(canvas, size);
    const ctx = canvas.getContext("2d");
    const output = new Output({
        target: options.stream
            ? new StreamTarget(options.stream, {
                  chunked: true,
                  chunkSize: 2 * 1024 * 1024,
              })
            : new BufferTarget(),
        format: new Mp4OutputFormat(),
    });
    const video = new CanvasSource(canvas, {
        codec: "avc",
        bitrate: preview ? 480000 : height === 720 ? 2500000 : 4500000,
    });
    output.addVideoTrack(video);
    const audio = parts.some((p) => p.source.audio)
        ? new AudioBufferSource({ codec: "aac", bitrate: 128000 })
        : null;
    if (audio) output.addAudioTrack(audio);
    await output.start();
    let offset = 0;
    try {
        for (const part of parts) {
            const { source, start, length } = part;
            const sink = new CanvasSink(source.video, {
                ...size,
                ...(options.size
                    ? { fit: "contain" }
                    : await framing(source.video, part.edit)),
                poolSize: 2,
            });
            const count = Math.ceil(length * (preview ? 15 : 30)),
                dt = length / count;
            let index = 0;
            const pictures = async () => {
                for await (const frame of sink.canvasesAtTimestamps(
                    Array.from({ length: count }, (_, i) => start + i * dt),
                )) {
                    signal.throwIfAborted();
                    if (options.size)
                        ctx.clearRect(0, 0, size.width, size.height);
                    paint(ctx, frame, size, part.edit);
                    if (options.overlay) options.overlay(ctx, size, part);
                    if (preview) {
                        ctx.font = "bold 14px sans-serif";
                        ctx.fillStyle = "#0009";
                        ctx.fillRect(12, 15, 184, 30);
                        ctx.fillStyle = "white";
                        ctx.fillText("PrimePortStudio · Preview", 19, 35);
                    }
                    await video.add(offset + index * dt, dt);
                    index++;
                    if (index % 10 === 0 || index === count)
                        options.progress?.(offset + index * dt);
                }
            };
            await Promise.all([
                pictures(),
                audio && appendAudio(audio, part, signal, !!options.size),
            ]);
            offset += length;
        }
        await output.finalize();
        if (!options.stream)
            return new Blob([output.target.buffer], { type: "video/mp4" });
    } catch (e) {
        await output.cancel().catch(() => {});
        throw e;
    }
}
