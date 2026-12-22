import { get, set, del } from "idb-keyval";
import { openVideo } from "./media/source.js";
const key = (type) => document.body.dataset.owner + ":" + type;
export async function asset(type) {
    const file = await get(key(type));
    if (!file) throw Error("Save your " + type + " in Settings first.");
    return openVideo(file, 10);
}
for (const box of document.querySelectorAll("[data-key]")) {
    const k = key(box.dataset.key),
        label = box.querySelector("span"),
        field = box.querySelector("input");
    get(k)
        .then((f) => (label.textContent = f?.name || "None saved"))
        .catch(() => (label.textContent = "Browser storage unavailable"));
    if (field)
        field.onchange = async () => {
            const file = field.files[0];
            try {
                if (!file || file.size > 20000000)
                    throw Error("Select a file under 20 MB.");
                const source = await openVideo(file, 10);
                source.input.dispose();
                await set(k, file);
                label.textContent = file.name;
            } catch (e) {
                label.textContent = e.message;
            }
        };
    box.querySelector("button").onclick = async () => {
        await del(k);
        label.textContent = "Removed";
        if (field) field.value = "";
    };
}
