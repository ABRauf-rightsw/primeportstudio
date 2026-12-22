// Downsize before sending. Laravel independently validates and encodes every file.
for (const input of document.querySelectorAll("input[data-image]")) {
    input.addEventListener("change", async () => {
        const file = input.files[0];
        if (
            !file ||
            !["image/jpeg", "image/png", "image/webp"].includes(file.type) ||
            file.size > 24000000
        )
            return;
        const buttons = input.form.querySelectorAll("button[type=submit]");
        buttons.forEach((b) => (b.disabled = true));
        let bitmap;
        try {
            bitmap = await createImageBitmap(file);
            const ratio = Math.min(
                1,
                Number(input.dataset.image) /
                    Math.max(bitmap.width, bitmap.height),
            );
            const canvas = document.createElement("canvas");
            canvas.width = Math.max(1, Math.round(bitmap.width * ratio));
            canvas.height = Math.max(1, Math.round(bitmap.height * ratio));
            canvas
                .getContext("2d")
                .drawImage(bitmap, 0, 0, canvas.width, canvas.height);
            const blob = await new Promise((resolve) =>
                canvas.toBlob(resolve, "image/webp", 0.76),
            );
            if (
                blob?.type === "image/webp" &&
                blob.size < file.size &&
                input.files[0] === file
            ) {
                const transfer = new DataTransfer();
                transfer.items.add(
                    new File([blob], "photo.webp", { type: blob.type }),
                );
                input.files = transfer.files;
            }
        } catch {
            /* Allow the server decoder to handle supported fallback formats. */
        } finally {
            bitmap?.close();
            buttons.forEach((b) => (b.disabled = false));
        }
    });
}
