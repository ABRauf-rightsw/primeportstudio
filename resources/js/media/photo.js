import {
    CanvasSource,
    BufferTarget,
    Output,
    Mp4OutputFormat,
} from "mediabunny";
export async function photoVideo(blob, signal) {
    const bitmap = await createImageBitmap(blob).catch(() => {
        throw Error("Unable to read this image.");
    });
    const canvas = document.createElement("canvas");
    canvas.width = 720;
    canvas.height = 1280;
    const ctx = canvas.getContext("2d"),
        target = new BufferTarget();
    const output = new Output({ target, format: new Mp4OutputFormat() });
    const track = new CanvasSource(canvas, { codec: "avc", bitrate: 1500000 });
    output.addVideoTrack(track);
    function draw(scale) {
        const w = bitmap.width * scale,
            h = bitmap.height * scale;
        ctx.drawImage(bitmap, (720 - w) / 2, (1280 - h) / 2, w, h);
    }
    try {
        await output.start();
        ctx.fillStyle = "#101010";
        ctx.fillRect(0, 0, 720, 1280);
        ctx.filter = "blur(26px) brightness(50%)";
        draw(1.2 * Math.max(720 / bitmap.width, 1280 / bitmap.height));
        ctx.filter = "none";
        draw(Math.min(720 / bitmap.width, 1280 / bitmap.height));
        for (let i = 0; i < 15; i++) {
            signal.throwIfAborted();
            await track.add(i, 1);
        }
        await output.finalize();
        return new Blob([target.buffer], { type: "video/mp4" });
    } catch (e) {
        await output.cancel().catch(() => {});
        throw e;
    } finally {
        bitmap.close();
    }
}
