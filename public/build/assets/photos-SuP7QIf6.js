import { r as readJsonScript, a as icon, o as openLightbox, b as confirmDialog, t as toast } from "./ui-B0K6DEZV.js";
import { D as Draft, c as compressImage, A as ACCEPTED_TYPES } from "./draft-DS7e_dM1.js";

export default async function initPhotos() {
    const grid = document.getElementById("photos-grid");
    const quota = readJsonScript("photos-quota") ?? { remaining: 5, limit: 5, window_hours: 48 };
    const quotaText = document.getElementById("photos-quota-text");
    const quotaBar = document.getElementById("photos-quota-bar");
    const empty = document.getElementById("photos-empty");
    const pcInput = document.getElementById("photos-pc-input");
    const urls = [];

    async function render() {
        urls.forEach((u) => URL.revokeObjectURL(u));
        urls.length = 0;
        const photos = await Draft.listPhotos("confirmed").catch(() => []);
        const used = photos.length;
        const remaining = Math.max(0, quota.remaining - used);
        quotaText.textContent = `${used} photo${used > 1 ? "s" : ""} ajoutée${used > 1 ? "s" : ""} · ${remaining} restante${remaining > 1 ? "s" : ""} (max. ${quota.limit} par ${quota.window_hours} h)`;
        quotaBar.style.width = quota.remaining ? `${Math.min(100, (used / quota.remaining) * 100)}%` : "100%";
        empty.hidden = used > 0;

        let html = photos.map((p, i) => {
            const url = URL.createObjectURL(p.blob);
            urls.push(url);
            return `<div class="photo-tile">
                <button type="button" style="all:unset;display:block;width:100%;height:100%;cursor:zoom-in" data-view="${url}" aria-label="Agrandir la photo ${i + 1}"><img src="${url}" alt="Photo ${i + 1}"></button>
                <div class="tile-actions">
                    <button type="button" class="btn btn-secondary btn-icon btn-sm" data-replace="${p.id}" aria-label="Reprendre la photo ${i + 1}" data-tip="Reprendre">${icon("camera", 14)}</button>
                    <button type="button" class="btn btn-secondary btn-icon btn-sm" data-remove="${p.id}" aria-label="Supprimer la photo ${i + 1}" data-tip="Supprimer">${icon("trash-2", 14)}</button>
                </div>
            </div>`;
        }).join("");
        if (remaining > 0) {
            html += `<label class="photo-tile add" for="photos-pc-input" style="cursor:pointer" aria-label="Importer une photo depuis le PC">${icon("upload", 26)}</label>`;
        }
        grid.innerHTML = html;

        grid.querySelectorAll("[data-view]").forEach((b) => b.addEventListener("click", () => openLightbox(b.dataset.view)));
        grid.querySelectorAll("[data-remove]").forEach((b) => b.addEventListener("click", async () => {
            const ok = await confirmDialog({ title: "Supprimer cette photo ?", text: "Elle sera retirée du brouillon et ne sera pas envoyée.", confirmLabel: "Supprimer", tone: "danger", iconName: "trash-2" });
            if (ok) {
                await Draft.removePhoto(b.dataset.remove);
                render();
            }
        }));
        grid.querySelectorAll("[data-replace]").forEach((b) => b.addEventListener("click", () => {
            const replacing = Number(b.dataset.replace);
            location.href = `${window.AMAN_BASE || ""}/report/camera?replace=${replacing}`;
        }));
        document.getElementById("add-camera")?.classList.toggle("is-disabled", remaining === 0);
        document.getElementById("add-pc-photo")?.classList.toggle("is-disabled", remaining === 0);
    }

    pcInput?.addEventListener("change", async () => {
        const files = [...(pcInput.files || [])];
        if (!files.length) return;
        const current = await Draft.listPhotos("confirmed").catch(() => []);
        let room = Math.max(0, quota.remaining - current.length);
        let added = 0;
        for (const f of files) {
            if (room <= 0) break;
            if (!ACCEPTED_TYPES.includes(f.type) && !/\.(jpe?g|png|webp)$/i.test(f.name || "")) {
                toast("Format non accepté (JPG, PNG ou WebP).", "danger");
                continue;
            }
            const blob = await compressImage(f).catch(() => f);
            await Draft.addPhoto(blob, "confirmed", null);
            room--;
            added++;
        }
        pcInput.value = "";
        if (added > 0) {
            await render();
            toast(`${added} photo${added > 1 ? "s" : ""} importée${added > 1 ? "s" : ""} depuis le PC.`, "success");
        }
    });

    await Draft.purgePending().catch(() => {});
    render();
}
