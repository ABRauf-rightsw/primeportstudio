const menu = document.querySelector("#menu"),
    links = document.querySelector("#links");
function show(open) {
    links.classList.toggle("open", open);
    menu.setAttribute("aria-expanded", String(open));
}
menu.onclick = () => show(!links.classList.contains("open"));
links.onclick = () => show(false);
document.addEventListener("keydown", (e) => {
    if (e.key === "Escape") show(false);
});
document.querySelectorAll("[data-mode]").forEach(
    (button) =>
        (button.onclick = () => {
            document
                .querySelector(".monitor")
                .classList.toggle("wide", button.dataset.mode === "wide");
            document
                .querySelectorAll("[data-mode]")
                .forEach((b) =>
                    b.setAttribute("aria-pressed", String(b === button)),
                );
        }),
);
if (document.querySelector("#studio")) import("./studio.js");
if (document.querySelector("#batch")) import("./bulk.js");
if (document.body.dataset.owner) import("./local.js");
if (document.querySelector("#assets")) import("./assets.js");
if (document.querySelector("[data-image]")) import("./images.js");
const minutes = document.querySelector("#source-min"),
    seconds = document.querySelector("#cut-sec");
if (minutes) {
    const calculate = () => {
        const total = minutes.valueAsNumber * 60;
        document.querySelector("#duration").textContent =
            minutes.value + " min";
        document.querySelector("#estimate").textContent = Math.floor(
            total / Number(seconds.value),
        );
        document.querySelector("#unused").textContent =
            "· " + (total % Number(seconds.value)) + "s left";
    };
    minutes.oninput = seconds.onchange = calculate;
    calculate();
}

for (const button of document.querySelectorAll("[data-open]")) {
    button.onclick = () =>
        document.getElementById(button.dataset.open).showModal();
}
menu.setAttribute("aria-controls", "links");
menu.setAttribute("aria-expanded", "false");
document.addEventListener("click", (event) => {
    if (!links.contains(event.target) && !menu.contains(event.target))
        show(false);
});

const customerForm = document.querySelector("[data-review-customer]");
customerForm?.addEventListener("submit", (e) => {
    const text = {
        toggle: "Change this customer’s access?",
        reset: "Reset this customer's daily video usage?",
        assign: "Replace the current subscription and cancel any pending payment request?",
    };
    if (!e.submitter || !confirm(text[e.submitter.value])) e.preventDefault();
});
