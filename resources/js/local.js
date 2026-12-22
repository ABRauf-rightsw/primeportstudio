import { get, set, del, keys } from "idb-keyval";
const owner = document.body.dataset.owner;
const prefix = "cuts:" + owner + ":";
const history = document.querySelector("#local-history");
export async function readDraft(id) {
    const d = await get(prefix + id);
    if (!d || d.expires * 1000 <= Date.now())
        throw Error(
            "This project expired or belongs to another browser. Start a new project.",
        );
    return d;
}
export async function saveDraft(d) {
    await set(prefix + d.nonce, d);
}
let page = 1,
    projects = [];
const search = document.getElementById("project-query"),
    sort = document.getElementById("project-sort"),
    size = document.getElementById("project-size");
for (const field of [search, sort, size])
    if (field)
        field.oninput = () => {
            page = 1;
            showProjects();
        };
async function historyList() {
    const saved = [];
    for (const key of await keys()) {
        if (typeof key !== "string" || !key.startsWith(prefix)) continue;
        const d = await get(key);
        if (!d) continue;
        if (d.expires * 1000 <= Date.now()) {
            await del(key);
            continue;
        }
        if (history) saved.push(d);
    }
    if (!history) return;
    projects = saved;
    showProjects();
}
function showProjects() {
    const saved = projects.filter((d) =>
        d.title
            .toLowerCase()
            .includes(search?.value.trim().toLowerCase() || ""),
    );
    history.replaceChildren();
    if (!saved.length) {
        history.textContent = projects.length
            ? "No matching projects."
            : "No projects on this device yet.";
        return;
    }
    saved.sort((a, b) =>
        sort?.value === "title"
            ? a.title.localeCompare(b.title)
            : sort?.value === "old"
              ? a.created - b.created
              : b.created - a.created,
    );
    const limit = Number(history.dataset.limit) || Number(size.value);
    const last = Math.ceil(saved.length / limit);
    page = Math.min(last, page);
    const start = (page - 1) * limit;
    history.className = "records";
    history.innerHTML =
        '<table aria-label="Saved projects"><thead><tr><th>Project</th><th>Clips</th><th>Created</th><th>Expires</th><th>Actions</th></tr></thead><tbody></tbody></table>';
    for (const d of saved.slice(start, start + limit)) {
        const row = document.createElement("tr");
        row.innerHTML =
            '<td data-label="Project"><div><b></b></div></td><td data-label="Clips"></td><td data-label="Created"></td><td data-label="Expires"></td><td data-label="Actions"><div class="row compact"><a class="more">Reopen →</a><button class="secondary">Delete</button></div></td>';
        row.querySelector("b").textContent = d.title;
        row.cells[1].textContent = d.rows.length;
        row.cells[2].textContent = new Date(d.created).toLocaleDateString();
        row.cells[3].textContent = new Date(
            d.expires * 1000,
        ).toLocaleDateString();
        row.querySelector("a").href =
            "/create#resume=" + encodeURIComponent(d.nonce);
        row.querySelector("button").onclick = async () => {
            if (
                confirm(
                    "Delete the saved edits for this project from this browser?",
                )
            ) {
                await del(prefix + d.nonce);
                await historyList();
            }
        };
        if (/^[a-zA-Z0-9_-]{11}$/.test(d.youtube || "")) {
            const reference = document.createElement("a");
            reference.href = "https://www.youtube.com/watch?v=" + d.youtube;
            reference.rel = "noreferrer";
            reference.target = "_blank";
            reference.className = "more";
            reference.textContent = "YouTube source ↗";
            row.querySelector("div").append(
                document.createElement("br"),
                reference,
            );
        }
        history.querySelector("tbody").append(row);
    }
    if (!size) return;
    const nav = document.createElement("nav");
    nav.className = "pages";
    nav.setAttribute("aria-label", "Project pages");
    nav.innerHTML = "<span></span><div></div>";
    nav.firstChild.textContent =
        start +
        1 +
        "–" +
        Math.min(start + limit, saved.length) +
        " of " +
        saved.length;
    const numbers = new Set([1, page - 1, page, page + 1, last]);
    for (const n of numbers) {
        if (n < 1 || n > last) continue;
        const btn = document.createElement("button");
        btn.textContent = n;
        btn.setAttribute("aria-label", "Page " + n);
        if (n === page) btn.setAttribute("aria-current", "page");
        btn.onclick = () => {
            page = n;
            showProjects();
            search.scrollIntoView({ block: "center" });
        };
        nav.lastChild.append(btn);
    }
    history.append(nav);
}
if (owner && history)
    historyList().catch(() => {
        if (history)
            history.textContent =
                "Device storage is unavailable. Allow site storage to save project edits.";
    });
const picture = document.querySelector("#local-picture");
let photoURL;
async function showPhoto() {
    const blob = await get(owner + ":avatar");
    if (photoURL) URL.revokeObjectURL(photoURL);
    photoURL = blob ? URL.createObjectURL(blob) : null;
    document.querySelectorAll("[data-avatar]").forEach((img) => {
        img.hidden = !blob;
        if (img.closest("a")) img.closest("a").hidden = !blob;
        if (blob) img.src = photoURL;
        else img.removeAttribute("src");
    });
}
if (document.querySelector("[data-avatar]")) showPhoto().catch(() => {});
if (picture) {
    const field = picture.querySelector("input"),
        notice = picture.querySelector("small");
    field.onchange = async () => {
        const f = field.files[0];
        if (!f) return;
        try {
            if (
                !["image/jpeg", "image/png", "image/webp"].includes(f.type) ||
                f.size > 12000000
            )
                throw Error("Choose a JPEG, PNG or WebP under 12 MB.");
            const bitmap = await createImageBitmap(f);
            const c = document.createElement("canvas"),
                side = Math.min(bitmap.width, bitmap.height);
            c.width = c.height = Math.min(side, 320);
            c.getContext("2d").drawImage(
                bitmap,
                (bitmap.width - side) / 2,
                (bitmap.height - side) / 2,
                side,
                side,
                0,
                0,
                c.width,
                c.height,
            );
            bitmap.close();
            const blob = await new Promise((resolve) =>
                c.toBlob(resolve, "image/webp", 0.55),
            );
            if (!blob) throw Error("Choose another image.");
            await set(owner + ":avatar", blob);
            await showPhoto();
            notice.textContent = "Saved on this device.";
        } catch (e) {
            notice.textContent = e.message;
        }
    };
    picture.querySelector("button").onclick = async () => {
        await del(owner + ":avatar");
        field.value = "";
        await showPhoto();
        notice.textContent = "Photo removed.";
    };
}
window.addEventListener("pagehide", (event) => {
    if (!event.persisted && photoURL) URL.revokeObjectURL(photoURL);
});
