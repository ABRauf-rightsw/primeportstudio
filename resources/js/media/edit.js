export function defaults(clip) {
    return {
        from: 0,
        to: clip.length,
        framing: "cover",
        focus: 50,
        volume: 100,
        fade: false,
        tone: "Natural",
        title: "",
        color: "#e2fb54",
        position: "lower",
    };
}
export function segment(source, clip) {
    const edit = clip.edit || defaults(clip);
    return {
        source,
        start: clip.start + edit.from,
        length: edit.to - edit.from,
        edit,
    };
}
export async function framing(track, edit) {
    if (!edit) return { fit: "cover" };
    if (edit.framing === "contain") return { fit: "contain" };
    const w = await track.getDisplayWidth(),
        h = await track.getDisplayHeight();
    const width = Math.max(1, Math.min(w, Math.round((h * 9) / 16))),
        height = Math.max(1, Math.min(h, Math.round((w * 16) / 9)));
    return {
        fit: "cover",
        crop: {
            left: Math.round(((w - width) * edit.focus) / 100),
            top: Math.round(((h - height) * edit.focus) / 100),
            width,
            height,
        },
    };
}
export function paint(ctx, frame, size, edit) {
    if (!frame) return;
    ctx.save();
    ctx.filter =
        {
            Mono: "grayscale(100%)",
            Warm: "sepia(30%) saturate(120%)",
            Punch: "contrast(115%) saturate(125%)",
        }[edit?.tone] || "none";
    ctx.drawImage(frame.canvas, 0, 0);
    ctx.restore();
    if (!edit?.title) return;
    ctx.save();
    const x = size.width / 2,
        y =
            size.height *
            ({ lower: 0.75, middle: 0.5, upper: 0.22 }[edit.position] || 0.75);
    ctx.font = "800 " + size.width * 0.067 + "px Arial";
    ctx.textBaseline = "middle";
    ctx.textAlign = "center";
    const max = size.width * 0.85,
        width = Math.min(ctx.measureText(edit.title).width, max);
    ctx.fillStyle = "#090909df";
    ctx.fillRect(
        x - width / 2 - size.width * 0.035,
        y - size.width * 0.066,
        width + size.width * 0.07,
        size.width * 0.132,
    );
    ctx.fillStyle = edit.color;
    ctx.fillText(edit.title, x, y, max);
    ctx.restore();
}
export function controls(item, apply) {
    const panel = document.createElement("details"),
        clip = item.row;
    panel.className = "cut-tools";
    panel.innerHTML =
        '<summary>Edit clip</summary><form class="stack"><div class="row compact"><label>Start (sec)<input type="number" step="0.1" name="from" min="0" required></label><label>End (sec)<input type="number" step="0.1" name="to" min="1" required></label></div><small>Times are relative to this highlight. Keep at least one second.</small><label>Frame<select name="framing"><option value="cover">Fill 9:16</option><option value="contain">Fit full frame</option></select></label><label>Crop focus · left to right<input type="range" min="0" max="100" name="focus"></label><label>Look<select name="tone"><option>Natural</option><option>Mono</option><option>Warm</option><option>Punch</option></select></label><label>Title overlay<input name="title" placeholder="Optional headline" maxlength="48"></label><div class="row compact"><label>Position<select name="position"><option>upper</option><option>middle</option><option>lower</option></select></label><label>Text color<input name="color" type="color"></label></div><label>Audio level <output></output><input type="range" min="0" max="100" name="volume"></label><label><input type="checkbox" name="fade"> Fade audio in and out</label><button>Apply & preview</button><button type="button" class="secondary">Reset edits</button><small role="alert"></small></form>';
    const form = panel.querySelector("form"),
        f = form.elements;
    f.from.max = clip.length - 1;
    f.to.max = clip.length;
    const output = panel.querySelector("output");
    f.volume.oninput = () => (output.textContent = f.volume.value + "%");
    function populate(edit) {
        for (const [k, v] of Object.entries(edit))
            if (k === "fade") f.fade.checked = v;
            else f[k].value = v;
        f.volume.oninput();
    }
    populate(clip.edit || defaults(clip));
    const error = panel.querySelector("[role=alert]");
    form.oninput = () => {
        item.dirty = true;
        error.textContent = "Apply edits before downloading.";
    };
    form.querySelector("[type=button]").onclick = () => {
        populate(defaults(clip));
        form.oninput();
    };
    form.onsubmit = async (e) => {
        e.preventDefault();
        const edit = Object.fromEntries(new FormData(form));
        for (const k of ["from", "to", "focus", "volume"])
            edit[k] = Number(edit[k]);
        edit.fade = f.fade.checked;
        if (edit.to - edit.from < 1) {
            error.textContent = "Keep at least one second.";
            return;
        }
        error.textContent = "";
        await apply(item, edit);
    };
    return panel;
}
