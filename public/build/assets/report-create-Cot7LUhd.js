import { c as createMap, L } from "./map-B6fPuQNH.js";
import { r as readJsonScript, c as csrfToken, t as toast, b as confirmDialog, a as icon, e as escapeHtml } from "./ui-B0K6DEZV.js";
import { D as Draft, c as compressImage, A as ACCEPTED_TYPES } from "./draft-DS7e_dM1.js";
import { t as translateText, g as getCurrentLang } from "./app-BUE9LErz.js";
import "./leaflet-B-cGh6Q2.js";

const isAr = () => getCurrentLang() === "ar";
const isEn = () => getCurrentLang() === "en";
const tr = (fr, ar, en = null) => {
    const lang = getCurrentLang();
    if (lang === "ar") return ar;
    if (lang === "en") return en ?? translateText(fr, "en");
    return fr;
};

function createIncidentPinIcon() {
    return L.divIcon({
        className: "aman-gps-pin-wrap",
        html: `
            <div class="aman-gps-pin">
                <span class="aman-gps-pin-pulse"></span>
                <span class="aman-gps-pin-core">
                    <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="#FFFFFF" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"></path>
                        <circle cx="12" cy="10" r="3"></circle>
                    </svg>
                </span>
            </div>
        `,
        iconSize: [42, 42],
        iconAnchor: [21, 36],
    });
}

function detectGpsPosition() {
    return new Promise((resolve, reject) => {
        if (!("geolocation" in navigator)) {
            reject({ code: 0, message: "unsupported" });
            return;
        }
        navigator.geolocation.getCurrentPosition(
            (pos) => resolve({ lat: pos.coords.latitude, lng: pos.coords.longitude, accuracy: pos.coords.accuracy }),
            (err) => {
                if (err.code === 1) {
                    reject(err);
                    return;
                }
                navigator.geolocation.getCurrentPosition(
                    (pos2) => resolve({ lat: pos2.coords.latitude, lng: pos2.coords.longitude, accuracy: pos2.coords.accuracy }),
                    (err2) => reject(err2),
                    { enableHighAccuracy: false, timeout: 8000, maximumAge: 60000 }
                );
            },
            { enableHighAccuracy: true, timeout: 6000, maximumAge: 15000 }
        );
    });
}

function computeCanvasPhotoMetrics(blob) {
    return createImageBitmap(blob).then((bmp) => {
        const sw = 120, sh = 120;
        const c = document.createElement("canvas");
        c.width = sw;
        c.height = sh;
        const ctx = c.getContext("2d");
        ctx.drawImage(bmp, 0, 0, sw, sh);
        bmp.close?.();
        const data = ctx.getImageData(0, 0, sw, sh).data;
        const buckets = new Map();
        let flatAdj = 0, totAdj = 0, darkPx = 0, brightPx = 0;
        const totPx = sw * sh;
        for (let y = 0; y < sh; y++) {
            let pR = -99, pG = -99, pB = -99;
            for (let x = 0; x < sw; x++) {
                const idx = (y * sw + x) * 4;
                const r = data[idx], g = data[idx + 1], b = data[idx + 2];
                const lum = 0.299 * r + 0.587 * g + 0.114 * b;
                if (lum < 14) darkPx++;
                if (lum > 244) brightPx++;
                const bk = ((r >> 4) << 8) | ((g >> 4) << 4) | (b >> 4);
                buckets.set(bk, (buckets.get(bk) || 0) + 1);
                if (x > 0) {
                    totAdj++;
                    if (Math.abs(r - pR) + Math.abs(g - pG) + Math.abs(b - pB) <= 4) flatAdj++;
                }
                pR = r; pG = g; pB = b;
            }
        }
        const sorted = [...buckets.values()].sort((a, b) => b - a);
        const top1_pct = Math.round(((sorted[0] || 0) / totPx) * 1000) / 10;
        const top3_pct = Math.round((((sorted[0] || 0) + (sorted[1] || 0) + (sorted[2] || 0)) / totPx) * 1000) / 10;
        const flat_pct = Math.round((flatAdj / Math.max(1, totAdj)) * 1000) / 10;
        const dark_pct = Math.round((darkPx / totPx) * 1000) / 10;
        const bright_pct = Math.round((brightPx / totPx) * 1000) / 10;
        const is_synthetic = dark_pct > 85 || bright_pct > 82 || top1_pct > 62 || (flat_pct > 70 && top3_pct > 72);
        return { top1_pct, top3_pct, flat_pct, dark_pct, bright_pct, is_synthetic };
    }).catch(() => null);
}

function formatLiveNow() {
    try {
        const locale = isAr() ? "ar-MA" : isEn() ? "en-GB" : "fr-MA";
        return new Date().toLocaleString(locale, {
            day: "2-digit", month: "short", year: "numeric", hour: "2-digit", minute: "2-digit",
        }) + tr(" · En direct (Auto)", " · مباشر (تلقائي)", " · Live (Auto)");
    } catch {
        return tr("Automatique à l’envoi", "تلقائي عند الإرسال", "Automatic on submit");
    }
}

export default async function initReport() {
    const form = document.getElementById("report-form");
    if (!form) return;

    const cfg = readJsonScript("map-config");
    const cities = readJsonScript("report-cities") ?? [];
    const quota = readJsonScript("report-quota") ?? { remaining: 5, limit: 5, window_hours: 48 };
    const panels = [...form.querySelectorAll(".step-panel")];
    const steps = [...document.querySelectorAll(".stepper .step")];
    const FIELD_NAMES = ["category_id", "title", "description", "city_id", "latitude", "longitude", "address", "is_anonymous"];
    let current = 0;
    let pickMap = null;
    let pickMarker = null;
    let gpsRequestInFlight = false;
    let fallbackMemoryPhotos = [];

    const liveClockEl = document.getElementById("live-report-datetime");
    if (liveClockEl) {
        liveClockEl.textContent = formatLiveNow();
        setInterval(() => { liveClockEl.textContent = formatLiveNow(); }, 30000);
    }

    let saved = null;
    try {
        saved = await Draft.getFields();
        await Draft.purgePending();
    } catch {}
    if (saved) {
        for (const name of FIELD_NAMES) {
            form.querySelectorAll(`[name="${name}"]`).forEach((input) => {
                if (saved[name] === undefined) return;
                if (input.type === "radio") input.checked = String(input.value) === String(saved[name]);
                else if (input.type === "checkbox") input.checked = !!saved[name];
                else input.value = saved[name];
            });
        }
    }

    const collect = () => {
        const fd = new FormData(form);
        const out = {};
        for (const name of FIELD_NAMES) {
            if (name === "is_anonymous") out[name] = form.querySelector('[name="is_anonymous"]').checked;
            else out[name] = fd.get(name) ?? "";
        }
        out.step = current;
        return out;
    };
    const persist = () => Draft.saveFields(collect()).catch(() => {});
    form.addEventListener("input", persist);
    form.addEventListener("change", persist);

    const setError = (name, message) => {
        const box = form.querySelector(`[data-error-for="${name}"]`);
        const field = box?.closest(".field");
        if (box) {
            box.innerHTML = message ? `${icon("circle-alert", 14)} <span>${escapeHtml(message)}</span>` : "";
            box.hidden = !message;
        }
        field?.classList.toggle("is-invalid", !!message);
    };

    // ---------- Étape 2 : Localisation (GPS ou Carte interactive PC) ----------
    const latInput = form.querySelector('[name="latitude"]');
    const lngInput = form.querySelector('[name="longitude"]');
    const locLabel = document.getElementById("loc-label");
    const gpsCard = document.getElementById("gps-mandatory-card");
    const gpsTitle = document.getElementById("gps-status-title");
    const useLocBtn = document.getElementById("use-location");
    const useLocText = document.getElementById("use-location-text");
    const useCityMapBtn = document.getElementById("use-city-map");
    const citySelect = form.querySelector('[name="city_id"]');

    function setPosition(lat, lng, accuracy = null, pan = true, source = "gps") {
        latInput.value = Number(lat).toFixed(6);
        lngInput.value = Number(lng).toFixed(6);

        const accText = accuracy ? ` · ±${Math.max(5, Math.round(accuracy))} ${tr("m", "م")}` : "";
        if (locLabel) {
            const labelPrefix = source === "map"
                ? tr("Position choisie sur la carte (cliquez ou glissez pour ajuster)", "تم اختيار الموقع على الخريطة (انقر أو اسحب للتعديل)", "Selected on map (click or drag pin to adjust)")
                : tr("Coordonnées GPS certifiées", "إحداثيات GPS موثقة", "Verified GPS coordinates");
            locLabel.innerHTML = `${labelPrefix} : <strong>${Number(lat).toFixed(5)}, ${Number(lng).toFixed(5)}</strong>${accText}`;
        }
        if (gpsTitle) {
            gpsTitle.textContent = source === "map"
                ? tr("Emplacement validé sur la carte", "تم تحديد الموقع على الخريطة", "Map location selected")
                : tr("Position GPS vérifiée en direct", "تم التحقق من موقع GPS مباشرة", "Live GPS position verified");
        }
        if (gpsCard) {
            gpsCard.classList.add("is-verified");
            gpsCard.classList.remove("is-error");
        }
        if (useLocText) {
            useLocText.textContent = tr("Actualiser mon GPS", "تحديث GPS", "Refresh GPS");
        }

        setError("latitude", "");

        if (pickMap) {
            if (!pickMarker) {
                pickMarker = L.marker([lat, lng], {
                    icon: createIncidentPinIcon(),
                    draggable: true,
                    interactive: true,
                }).addTo(pickMap);
                pickMarker.on("dragend", () => {
                    const pos = pickMarker.getLatLng();
                    setPosition(pos.lat, pos.lng, null, false, "map");
                });
            } else {
                pickMarker.setLatLng([lat, lng]);
            }
            if (pan) pickMap.setView([lat, lng], Math.max(pickMap.getZoom() || 14, 15));
        }
        persist();
    }

    function placeAtSelectedCity(pan = true) {
        initPickMap();
        const city = cities.find((c) => String(c.id) === String(citySelect.value)) || cities[0];
        const lat = city ? Number(city.latitude) : cfg.center[0];
        const lng = city ? Number(city.longitude) : cfg.center[1];
        if (pickMap && pan) {
            pickMap.setView([lat, lng], city?.default_zoom ?? 14);
        }
        setPosition(lat, lng, null, false, "map");
    }

    function initPickMap() {
        if (pickMap) {
            setTimeout(() => pickMap.invalidateSize(), 60);
            return;
        }
        const city = cities.find((c) => String(c.id) === String(citySelect.value));
        const hasCoords = Boolean(latInput.value && lngInput.value);
        const center = hasCoords
            ? [Number(latInput.value), Number(lngInput.value)]
            : city
                ? [city.latitude, city.longitude]
                : cfg.center;

        pickMap = createMap(document.getElementById("pick-map"), cfg, {
            center,
            zoom: hasCoords ? 16 : (city?.default_zoom ?? cfg.zoom),
        });

        // Clic direct sur la carte depuis un PC ou mobile pour placer le marqueur
        pickMap.on("click", (ev) => {
            setPosition(ev.latlng.lat, ev.latlng.lng, null, false, "map");
            toast(tr("Point placé sur la carte.", "تم وضع العلامة على الخريطة.", "Pin placed on map."), "success", 2200);
        });

        if (hasCoords) {
            setPosition(Number(latInput.value), Number(lngInput.value), null, false, "map");
        }
        setTimeout(() => pickMap.invalidateSize(), 90);
    }

    async function requestGpsOrFallbackToCity({ autoAdvance = false } = {}) {
        if (gpsRequestInFlight) return false;
        gpsRequestInFlight = true;

        useLocBtn?.classList.add("is-loading");
        if (useLocBtn) useLocBtn.disabled = true;
        if (gpsTitle) gpsTitle.textContent = tr("Détection GPS en cours…", "جاري تحديد الموقع عبر GPS…", "Detecting GPS…");

        try {
            const pos = await detectGpsPosition();
            initPickMap();
            setPosition(pos.lat, pos.lng, pos.accuracy, true, "gps");

            const nearest = cities
                .map((c) => ({ c, d: Math.hypot(c.latitude - pos.lat, c.longitude - pos.lng) }))
                .sort((a, b) => a.d - b.d)[0];
            if (nearest && nearest.d < 0.8 && citySelect.value !== String(nearest.c.id)) {
                citySelect.value = String(nearest.c.id);
            }
            toast(tr("Position GPS confirmée avec succès.", "تم تأكيد موقع GPS بنجاح.", "GPS location confirmed."), "success");
            if (autoAdvance) go(2);
            return true;
        } catch {
            // Sur PC sans GPS actif : on positionne automatiquement le marqueur déplaçable sur la ville choisie !
            placeAtSelectedCity(true);
            toast(
                tr(
                    "Mode PC : marqueur placé sur la ville choisie. Cliquez sur la carte pour ajuster l'endroit exact.",
                    "وضع الحاسوب: تم وضع العلامة على المدينة المختارة. انقر على الخريطة لتحديد المكان بدقة.",
                    "PC mode: pin placed on selected city. Click anywhere on the map to adjust."
                ),
                "info",
                4500
            );
            return true;
        } finally {
            gpsRequestInFlight = false;
            useLocBtn?.classList.remove("is-loading");
            if (useLocBtn) useLocBtn.disabled = false;
        }
    }

    useLocBtn?.addEventListener("click", () => { requestGpsOrFallbackToCity(); });
    useCityMapBtn?.addEventListener("click", () => {
        placeAtSelectedCity(true);
        toast(tr("Cliquez sur la carte ou glissez le marqueur vert pour préciser le lieu.", "انقر على الخريطة أو اسحب العلامة الخضراء لتحديد المكان.", "Click the map or drag the green pin to set the exact spot."), "success", 3500);
    });
    citySelect?.addEventListener("change", () => {
        if (pickMap) placeAtSelectedCity(true);
    });

    // ---------- Étape 3 : Import de photos depuis le PC + Drag & Drop + Caméra ----------
    const grid = document.getElementById("photo-grid");
    const quotaText = document.getElementById("quota-text");
    const quotaBar = document.getElementById("quota-bar");
    const pcPhotoInput = document.getElementById("pc-photo-input");
    const dropzone = document.getElementById("photo-dropzone");
    const urls = [];

    async function listAllConfirmedPhotos() {
        try {
            const dbPhotos = await Draft.listPhotos("confirmed");
            if (dbPhotos && dbPhotos.length >= 0) return dbPhotos;
        } catch {}
        return fallbackMemoryPhotos;
    }

    async function addFilesFromPc(fileList) {
        const files = [...(fileList || [])];
        if (!files.length) return;
        const currentPhotos = await listAllConfirmedPhotos();
        let room = Math.max(0, quota.remaining - currentPhotos.length);
        if (room <= 0) {
            toast(tr("Nombre maximal de photos atteint.", "تم الوصول إلى الحد الأقصى للصور.", "Maximum number of photos reached."), "warning");
            return;
        }

        let addedCount = 0;
        for (const file of files) {
            if (room <= 0) break;
            if (!ACCEPTED_TYPES.includes(file.type) && !/\.(jpe?g|png|webp)$/i.test(file.name || "")) {
                toast(tr("Format non accepté (JPG, PNG ou WebP uniquement).", "صيغة غير مقبولة (JPG أو PNG أو WebP فقط).", "Unsupported format (JPG, PNG or WebP only)."), "danger");
                continue;
            }
            const compressed = await compressImage(file).catch(() => file);
            try {
                await Draft.addPhoto(compressed, "confirmed", null);
            } catch {
                fallbackMemoryPhotos.push({ id: Date.now() + Math.random(), blob: compressed });
            }
            room--;
            addedCount++;
        }

        if (pcPhotoInput) pcPhotoInput.value = "";
        if (addedCount > 0) {
            await renderPhotos();
            toast(
                tr(
                    `${addedCount} photo${addedCount > 1 ? "s" : ""} ajoutée${addedCount > 1 ? "s" : ""} depuis votre appareil !`,
                    `تمت إضافة ${addedCount} صورة بنجاح!`,
                    `${addedCount} photo${addedCount > 1 ? "s" : ""} added!`
                ),
                "success"
            );
        }
    }

    pcPhotoInput?.addEventListener("change", () => addFilesFromPc(pcPhotoInput.files));

    if (dropzone) {
        dropzone.addEventListener("click", () => {
            if (!document.getElementById("open-pc-files")?.hasAttribute("aria-disabled")) {
                pcPhotoInput?.click();
            }
        });
        ["dragenter", "dragover"].forEach((evtName) => {
            dropzone.addEventListener(evtName, (ev) => {
                ev.preventDefault();
                ev.stopPropagation();
                dropzone.style.borderColor = "#27E792";
                dropzone.style.background = "rgba(4, 180, 116, 0.12)";
            });
        });
        ["dragleave", "drop"].forEach((evtName) => {
            dropzone.addEventListener(evtName, (ev) => {
                ev.preventDefault();
                ev.stopPropagation();
                dropzone.style.borderColor = "";
                dropzone.style.background = "";
            });
        });
        dropzone.addEventListener("drop", (ev) => {
            if (ev.dataTransfer?.files?.length) {
                addFilesFromPc(ev.dataTransfer.files);
            }
        });
    }

    async function renderPhotos() {
        urls.forEach((u) => URL.revokeObjectURL(u));
        urls.length = 0;
        const photos = await listAllConfirmedPhotos();
        const used = photos.length;
        quotaText.textContent = isAr()
            ? `${used} / ${quota.remaining} صور مضافة (الحصة : ${quota.limit} كل ${quota.window_hours} ساعة)`
            : isEn()
                ? `${used} / ${quota.remaining} photo${quota.remaining > 1 ? "s" : ""} added (quota: ${quota.limit} per ${quota.window_hours}h)`
                : `${used} / ${quota.remaining} photo${quota.remaining > 1 ? "s" : ""} ajoutée${used > 1 ? "s" : ""} (quota : ${quota.limit} par ${quota.window_hours} h)`;
        quotaBar.style.width = quota.remaining ? `${Math.min(100, (used / quota.remaining) * 100)}%` : "100%";

        grid.innerHTML = photos
            .map((p) => {
                const url = URL.createObjectURL(p.blob);
                urls.push(url);
                return `<div class="photo-tile">
                    <img src="${url}" alt="Photo ajoutée">
                    <div class="tile-actions">
                        <button type="button" class="btn btn-secondary btn-icon btn-sm" data-remove="${p.id}" aria-label="Supprimer la photo" data-tip="Supprimer">${icon("trash-2", 14)}</button>
                    </div>
                </div>`;
            })
            .join("");

        grid.querySelectorAll("[data-remove]").forEach((b) =>
            b.addEventListener("click", async () => {
                const targetId = b.dataset.remove;
                try {
                    await Draft.removePhoto(targetId);
                } catch {}
                fallbackMemoryPhotos = fallbackMemoryPhotos.filter((item) => String(item.id) !== String(targetId));
                renderPhotos();
            })
        );

        const full = used >= quota.remaining;
        document.querySelectorAll("[data-photo-action]").forEach((el) => {
            el.classList.toggle("is-disabled", full);
            el.toggleAttribute("aria-disabled", full);
        });
        document.getElementById("quota-full").hidden = !(full && quota.remaining > 0);
        document.getElementById("quota-none").hidden = quota.remaining > 0;
        return photos;
    }

    const openCameraBtn = document.getElementById("open-camera");
    openCameraBtn?.addEventListener("click", async (e) => {
        e.preventDefault();
        const targetHref = openCameraBtn.getAttribute("href") || `${window.AMAN_BASE || ""}/report/camera`;
        await persist().catch(() => {});
        window.location.href = targetHref;
    });

    // ---------- Navigation entre les 4 étapes ----------
    function go(index) {
        current = Math.max(0, Math.min(panels.length - 1, index));
        panels.forEach((p, i) => p.classList.toggle("is-active", i === current));
        steps.forEach((s, i) => {
            s.classList.toggle("is-done", i < current);
            s.classList.toggle("is-current", i === current);
            s.setAttribute("aria-current", i === current ? "step" : "false");
        });
        window.scrollTo({ top: 0, behavior: "smooth" });

        if (current === 1) {
            initPickMap();
            if (!latInput.value || !lngInput.value) {
                requestGpsOrFallbackToCity();
            } else {
                setPosition(Number(latInput.value), Number(lngInput.value), null, true, "map");
            }
        }
        if (current === 2) renderPhotos();
        if (current === 3) renderSummary();

        persist();
        const url = new URL(location.href);
        url.searchParams.set("step", String(current + 1));
        history.replaceState(null, "", url);
    }

    function validateStep(index) {
        let ok = true;
        const v = collect();
        const check = (cond, name, msg) => {
            setError(name, cond ? "" : msg);
            if (!cond) ok = false;
        };
        if (index === 0) {
            check(!!v.category_id, "category_id", tr("Veuillez choisir une catégorie.", "يرجى اختيار نوع الحادث."));
            check(v.title.trim().length >= 5, "title", tr("Le titre doit contenir au moins 5 caractères.", "يجب أن يحتوي العنوان على 5 أحرف على الأقل."));
            check(v.description.trim().length >= 10, "description", tr("La description doit contenir au moins 10 caractères.", "يجب أن يحتوي الوصف على 10 أحرف على الأقل."));
            check(!!v.city_id, "city_id", tr("Veuillez choisir une ville.", "يرجى اختيار المدينة."));
        }
        if (index === 1) {
            if (!v.latitude || !v.longitude) {
                placeAtSelectedCity(true);
            }
            check(Boolean(latInput.value && lngInput.value), "latitude", tr("Veuillez sélectionner un emplacement sur la carte.", "يرجى تحديد موقع الحادث على الخريطة."));
        }
        if (!ok) {
            form.querySelector(".is-invalid input, .is-invalid textarea, .is-invalid select")?.focus();
        }
        return ok;
    }

    form.querySelectorAll("[data-next]").forEach((b) =>
        b.addEventListener("click", () => {
            if (validateStep(current)) go(current + 1);
        })
    );
    form.querySelectorAll("[data-prev]").forEach((b) => b.addEventListener("click", () => go(current - 1)));
    form.querySelectorAll("[data-goto]").forEach((b) => b.addEventListener("click", () => go(Number(b.dataset.goto))));

    async function renderSummary() {
        const v = collect();
        const cat = form.querySelector('[name="category_id"]:checked');
        const city = cities.find((c) => String(c.id) === String(v.city_id));
        const photos = await listAllConfirmedPhotos();
        const catName = cat?.dataset.label ?? "—";
        const cityName = city?.name ?? "—";
        const lang = getCurrentLang();
        const rows = [
            [tr("Catégorie", "الفئة"), translateText(catName, lang), 0],
            [tr("Titre", "العنوان"), v.title, 0],
            [tr("Description", "الوصف"), v.description, 0],
            [tr("Date & heure", "التاريخ والوقت"), formatLiveNow(), null],
            [tr("Ville", "المدينة"), translateText(cityName, lang), 0],
            [tr("Position GPS", "موقع GPS"), v.latitude ? `${Number(v.latitude).toFixed(5)}, ${Number(v.longitude).toFixed(5)}` : "—", 1],
            [tr("Photos", "الصور"), isAr() ? `${photos.length} صورة` : `${photos.length} photo${photos.length > 1 ? "s" : ""}`, 2],
        ];
        document.getElementById("summary").innerHTML = rows
            .map(([k, val, step]) => {
                const editBtn = step !== null
                    ? `<button type="button" class="summary-edit-btn" data-goto="${step}" aria-label="${tr("Modifier", "تعديل")} : ${k}">${icon("pencil", 13)}</button>`
                    : `<span class="auto-date-badge">${tr("Auto", "تلقائي")}</span>`;
                return `<div class="s-row"><dt>${k}</dt><dd><span class="s-val">${escapeHtml(val)}</span> ${editBtn}</dd></div>`;
            })
            .join("");
        document.querySelectorAll("#summary [data-goto]").forEach((b) =>
            b.addEventListener("click", () => go(Number(b.dataset.goto)))
        );
    }

    form.addEventListener("submit", async (e) => {
        e.preventDefault();
        for (let i = 0; i < 2; i++) {
            if (!validateStep(i)) {
                go(i);
                return;
            }
        }
        const btn = document.getElementById("submit-report");
        btn.classList.add("is-loading");
        btn.disabled = true;

        const fd = new FormData();
        const v = collect();
        for (const name of FIELD_NAMES) {
            if (name === "is_anonymous") fd.append(name, v.is_anonymous ? "1" : "0");
            else if (v[name] !== "") fd.append(name, v[name]);
        }
        const photos = await listAllConfirmedPhotos();
        photos.forEach((p, i) => fd.append("photos[]", p.blob, `photo-${i + 1}.jpg`));
        if (photos.length > 0) {
            const metrics = await computeCanvasPhotoMetrics(photos[0].blob);
            if (metrics) fd.append("photo_metrics", JSON.stringify(metrics));
        }

        try {
            const res = await fetch(form.action, {
                method: "POST",
                body: fd,
                credentials: "same-origin",
                headers: { Accept: "application/json", "X-CSRF-TOKEN": csrfToken() },
            });
            const json = await res.json().catch(() => ({}));
            if (res.status === 201) {
                await Draft.clear().catch(() => {});
                fallbackMemoryPhotos = [];
                location.href = json.redirect;
                return;
            }
            if (res.status === 422 && json.errors) {
                const stepOf = { category_id: 0, title: 0, description: 0, city_id: 0, latitude: 1, longitude: 1 };
                let firstStep = 3;
                for (const [key, msgs] of Object.entries(json.errors)) {
                    const base = key.split(".")[0];
                    setError(base, msgs[0]);
                    if (base === "photos") toast(msgs[0], "danger", 7000);
                    firstStep = Math.min(firstStep, stepOf[base] ?? 2);
                }
                go(firstStep);
            } else {
                toast(tr("L'envoi a échoué. Votre brouillon est conservé, réessayez.", "فشل الإرسال. تم الاحتفاظ بالمسودة، أعد المحاولة."), "danger", 6000);
            }
        } catch {
            toast(tr("Connexion indisponible. Votre brouillon est conservé, réessayez plus tard.", "الاتصال غير متاح. تم حفظ المسودة، أعد المحاولة لاحقاً."), "danger", 6000);
        } finally {
            btn.classList.remove("is-loading");
            btn.disabled = false;
        }
    });

    document.getElementById("reset-draft")?.addEventListener("click", async () => {
        const ok = await confirmDialog({
            title: tr("Effacer le brouillon ?", "حذف المسودة؟"),
            text: tr("Les informations et photos non envoyées seront supprimées de cet appareil.", "سيتم حذف المعلومات والصور غير المرسلة من هذا الجهاز."),
            confirmLabel: tr("Effacer", "حذف"),
            tone: "danger",
            iconName: "trash-2",
        });
        if (ok) {
            await Draft.clear().catch(() => {});
            fallbackMemoryPhotos = [];
            location.href = location.pathname;
        }
    });

    const startStep = Number(new URLSearchParams(location.search).get("step") || form.dataset.initialStep || 1) - 1;
    go(Number.isFinite(startStep) ? startStep : 0);
}
