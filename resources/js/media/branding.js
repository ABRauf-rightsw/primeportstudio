export function outputSize(w, h, quality) {
    const ratio = Math.min(
        1,
        quality / Math.min(w, h),
        (quality * 16) / 9 / Math.max(w, h),
    );
    const even = (n) => Math.max(2, Math.round((n * ratio) / 2) * 2);
    return { width: even(w), height: even(h) };
}
export async function logoBitmap(file) {
    if (
        !file ||
        !["image/png", "image/webp", "image/jpeg"].includes(file.type) ||
        file.size > 12000000
    )
        throw Error("Use a PNG, JPEG or WebP logo up to 12 MB.");
    const bitmap = await createImageBitmap(file);
    try {
        const ratio = Math.min(1, 960 / Math.max(bitmap.width, bitmap.height));
        const canvas = document.createElement("canvas");
        canvas.width = Math.max(1, Math.round(bitmap.width * ratio));
        canvas.height = Math.max(1, Math.round(bitmap.height * ratio));
        canvas
            .getContext("2d")
            .drawImage(bitmap, 0, 0, canvas.width, canvas.height);
        const blob = await new Promise((resolve) =>
            canvas.toBlob(resolve, "image/webp", 0.74),
        );
        if (!blob) throw Error("This logo could not be read.");
        return await createImageBitmap(blob);
    } finally {
        bitmap.close();
    }
}
export function drawMark(ctx, { width: w, height: h }, style) {
    if (!style) return;
    const max = (w * style.scale) / 100,
        padding = Math.min(w, h) * 0.045;
    const [vertical, horizontal] = style.position;
    ctx.save();
    ctx.globalAlpha = style.opacity / 100;
    let width, height;
    if (style.image) {
        const ratio = Math.min(
            max / style.image.width,
            (h * 0.35) / style.image.height,
        );
        width = style.image.width * ratio;
        height = style.image.height * ratio;
    } else {
        ctx.font = "bold 100px Arial, sans-serif";
        const fontSize = Math.min(
            h * 0.11,
            (100 * max) / Math.max(1, ctx.measureText(style.text).width),
        );
        ctx.font = "bold " + fontSize + "px Arial, sans-serif";
        width = ctx.measureText(style.text).width;
        height = fontSize;
        ctx.textBaseline = "middle";
        ctx.fillStyle = style.color;
        ctx.shadowColor = "#000c";
        ctx.shadowBlur = Math.max(2, height * 0.13);
        ctx.shadowOffsetY = height * 0.05;
    }
    const x =
        horizontal === "l"
            ? padding
            : horizontal === "r"
              ? w - width - padding
              : (w - width) / 2;
    const y =
        vertical === "t"
            ? padding
            : vertical === "b"
              ? h - height - padding
              : (h - height) / 2;
    if (style.image) ctx.drawImage(style.image, x, y, width, height);
    else ctx.fillText(style.text, x, y + height / 2);
    ctx.restore();
}
