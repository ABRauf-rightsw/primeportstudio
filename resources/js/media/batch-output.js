// Keep large batches off the JS heap when browser-private file storage is available.
const temp = new Map();
async function directory() {
    const root = await navigator.storage.getDirectory();
    return root.getDirectoryHandle("primeport-batch", { create: true });
}
export async function cleanup() {
    try {
        const dir = await directory();
        for await (const name of dir.keys()) {
            if (
                /^\d{13}-[a-f0-9-]+\.mp4$/.test(name) &&
                Number(name.slice(0, 13)) < Date.now() - 86400000 &&
                !temp.has(name)
            )
                await dir.removeEntry(name).catch(() => {});
        }
    } catch {
        /* Private file storage is optional. */
    }
}
export async function outputTarget(bytes, inMemory) {
    let dir, handle, stream;
    const name = Date.now() + "-" + crypto.randomUUID() + ".mp4";
    const remove = async () => {
        temp.delete(name);
        if (stream && !stream.locked) await stream.abort().catch(() => {});
        await dir?.removeEntry(name).catch(() => {});
    };
    try {
        dir = await directory();
        handle = await dir.getFileHandle(name, { create: true });
        stream = await handle.createWritable();
    } catch {
        if (handle) await remove();
        if (bytes + inMemory > 240000000)
            throw Error(
                "Not enough temporary storage. Save ready files and remove them, or use a shorter video.",
            );
        return { remove: () => {}, read: (blob) => blob };
    }
    temp.set(name, remove);
    return { stream, remove, read: async () => handle.getFile() };
}
export function disposeOutputs() {
    for (const remove of temp.values()) void remove();
}
