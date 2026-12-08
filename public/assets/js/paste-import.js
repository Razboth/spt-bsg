/**
 * Import data lewat copy-paste dari Excel.
 *
 * Teks hasil paste (TSV) diurai di browser, dinormalisasi per tipe kolom, ditampilkan
 * sebagai tabel preview, lalu dikirim beberapa baris per request sebagai form biasa
 * (bukan upload file) sehingga tiap request kecil dan tetap diperiksa WAF.
 *
 * Dipakai oleh resources/views/components/form/import-form.blade.php:
 *   PasteImport.init(rootElement, { url, columns: [{label, type, unused}], batchBytes })
 *
 * Fungsi murni (parseTsv, normalizeDate, normalizeDecimal, ...) diekspos di
 * PasteImport.util agar bisa diuji tanpa DOM.
 */
(function (window) {
    "use strict";

    var MAX_ROWS_PER_REQUEST = 50; // harus sama dengan PasteImportController::MAX_ROWS_PER_REQUEST
    var MAX_ROWS_TOTAL = 2000;
    var DEFAULT_BATCH_BYTES = 1800;
    // Batas keras ukuran body satu request. WAF menolak POST di atas 5000 byte,
    // jadi sisakan margin. Tidak pernah dilewati, termasuk setelah batch dibelah.
    var MAX_BODY_BYTES = 4000;
    var MAX_ATTEMPTS = 3;

    var MONTHS = {
        jan: 1, feb: 2, mar: 3, apr: 4, mei: 5, may: 5, jun: 6, jul: 7,
        agu: 8, agt: 8, aug: 8, sep: 9, okt: 10, oct: 10, nov: 11, des: 12, dec: 12,
    };

    // ---------------------------------------------------------------- parsing

    /**
     * Urai TSV hasil copy dari Excel. Sel yang memuat tab, baris baru, atau tanda
     * kutip dibungkus kutip ganda oleh Excel, dan kutip di dalamnya digandakan.
     */
    function parseTsv(text) {
        var rows = [];
        var row = [];
        var cell = "";
        var inQuotes = false;
        var i = 0;
        var n = text.length;

        while (i < n) {
            var ch = text.charAt(i);

            if (inQuotes) {
                if (ch === '"') {
                    if (text.charAt(i + 1) === '"') {
                        cell += '"';
                        i += 2;
                        continue;
                    }
                    inQuotes = false;
                    i++;
                    continue;
                }
                cell += ch;
                i++;
                continue;
            }

            if (ch === '"' && cell === "") {
                inQuotes = true;
                i++;
            } else if (ch === "\t") {
                row.push(cell);
                cell = "";
                i++;
            } else if (ch === "\r") {
                i++;
            } else if (ch === "\n") {
                row.push(cell);
                rows.push(row);
                row = [];
                cell = "";
                i++;
            } else {
                cell += ch;
                i++;
            }
        }

        if (cell !== "" || row.length > 0) {
            row.push(cell);
            rows.push(row);
        }

        return rows;
    }

    // ---------------------------------------------------------- normalisasi

    function ok(value) {
        return { value: value, error: null };
    }

    function fail(message) {
        return { value: null, error: message };
    }

    function pad(n) {
        return (n < 10 ? "0" : "") + n;
    }

    function validDate(y, m, d) {
        if (!(m >= 1 && m <= 12) || d < 1 || y < 1900 || y > 2100) {
            return false;
        }
        return d <= new Date(y, m, 0).getDate();
    }

    function normalizeNumber(v) {
        return /^\d+$/.test(v) ? ok(v) : fail("harus berupa angka");
    }

    /**
     * Tanggal selalu dibaca hari/bulan/tahun. Hasilnya Y-m-d, bentuk yang tidak
     * ambigu bagi Carbon::parse() di sisi server.
     */
    function normalizeDate(v) {
        if (v === "") {
            return ok("");
        }

        var y, mo, d, m;

        if ((m = /^(\d{4})-(\d{1,2})-(\d{1,2})$/.exec(v))) {
            y = +m[1]; mo = +m[2]; d = +m[3];
        } else if ((m = /^(\d{1,2})[\/\-.](\d{1,2})[\/\-.](\d{4})$/.exec(v))) {
            d = +m[1]; mo = +m[2]; y = +m[3];
        } else if ((m = /^(\d{1,2})[ \-\/]([A-Za-z]{3,9})\.?[ \-\/,]+(\d{4})$/.exec(v))) {
            d = +m[1]; y = +m[3];
            mo = MONTHS[m[2].slice(0, 3).toLowerCase()];
        } else if (/^\d{5}$/.test(v)) {
            // Serial tanggal Excel (hari sejak 30-12-1899), bila user menyalin nilai mentah.
            var dt = new Date(Date.UTC(1899, 11, 30) + (+v) * 86400000);
            y = dt.getUTCFullYear(); mo = dt.getUTCMonth() + 1; d = dt.getUTCDate();
        } else {
            return fail("format tanggal tidak dikenali (gunakan dd/mm/yyyy)");
        }

        if (!mo || !validDate(y, mo, d)) {
            return fail("tanggal tidak valid");
        }

        return ok(y + "-" + pad(mo) + "-" + pad(d));
    }

    /**
     * Angka dengan pemisah ribuan. Pemisah divalidasi ketat terhadap format yang
     * dipilih ('id' = 1.234,56 ; 'en' = 1,234.56). Nilai yang tidak cocok ditolak,
     * bukan ditebak: "2.8" pada format id akan terbaca 28 kalau titiknya dibuang.
     */
    function normalizeDecimal(v, locale) {
        if (v === "") {
            return ok("");
        }

        var s = v.replace(/^(rp\.?|idr)\s*/i, "").replace(/[\s ]/g, "");
        var negative = false;

        if (/^\(.*\)$/.test(s)) {
            negative = true;
            s = s.slice(1, -1);
        }
        if (s.charAt(0) === "-") {
            negative = true;
            s = s.slice(1);
        }

        var en = locale === "en";
        var pattern = en
            ? /^(\d{1,3}(,\d{3})+|\d+)(\.\d+)?$/
            : /^(\d{1,3}(\.\d{3})+|\d+)(,\d+)?$/;

        if (!pattern.test(s)) {
            return fail(
                "angka tidak sesuai format " +
                (en ? "Inggris (1,234.56)" : "Indonesia (1.234,56)") +
                ", periksa pilihan format angka"
            );
        }

        var out = en ? s.replace(/,/g, "") : s.replace(/\./g, "").replace(",", ".");

        return ok((negative ? "-" : "") + out);
    }

    function normalizePercent(v) {
        if (v === "") {
            return ok("");
        }
        if (!/^-?\d+([.,]\d+)?\s*%?$/.test(v)) {
            return fail("persen tidak valid");
        }
        return ok(v.replace(/\s+/g, "").replace(",", "."));
    }

    function normalizeCell(type, raw, locale) {
        var v = raw.replace(/^\s+|\s+$/g, "");

        switch (type) {
            case "number": return normalizeNumber(v);
            case "date": return normalizeDate(v);
            case "decimal": return normalizeDecimal(v, locale);
            case "percent": return normalizePercent(v);
            default: return ok(v);
        }
    }

    /** Ubah hasil parse menjadi baris siap kirim, lengkap dengan daftar masalahnya. */
    function buildRows(parsed, columns, locale) {
        var out = [];

        parsed.forEach(function (cells) {
            var allEmpty = cells.every(function (c) {
                return c.replace(/\s+/g, "") === "";
            });
            if (allEmpty) {
                return;
            }

            var row = { cells: [], problems: [], status: "pending", message: "" };

            if (cells.length !== columns.length) {
                var hint = cells.length === columns.length - 1
                    ? " (kolom NO kemungkinan tidak ikut tersalin)"
                    : "";
                row.cells = cells.map(function (c) { return c.replace(/^\s+|\s+$/g, ""); });
                row.problems.push({
                    col: -1,
                    message: "jumlah kolom " + cells.length + ", seharusnya " + columns.length + hint,
                });
                out.push(row);
                return;
            }

            columns.forEach(function (col, idx) {
                var res = normalizeCell(col.type, cells[idx], locale);
                if (res.error) {
                    row.cells.push(cells[idx].replace(/^\s+|\s+$/g, ""));
                    row.problems.push({ col: idx, message: res.error });
                } else {
                    row.cells.push(res.value);
                }
            });

            if (encodedLength([row]) > MAX_BODY_BYTES) {
                row.problems.push({
                    col: -1,
                    message: "baris terlalu panjang untuk dikirim (maksimal sekitar " + MAX_BODY_BYTES + " byte), persingkat isinya",
                });
            }

            out.push(row);
        });

        return out;
    }

    function isValid(row) {
        return row.problems.length === 0;
    }

    // ---------------------------------------------------------------- batching

    function encodedLength(batch) {
        var payload = JSON.stringify(batch.map(function (r) { return r.cells; }));
        return ("action=rows&payload=" + encodeURIComponent(payload)).length;
    }

    /** Isi batch sebanyak mungkin selama ukuran body tidak melewati maxBytes (minimal 1 baris). */
    function buildBatch(queue, maxBytes) {
        var batch = [];
        maxBytes = Math.min(maxBytes, MAX_BODY_BYTES);

        for (var i = 0; i < queue.length && batch.length < MAX_ROWS_PER_REQUEST; i++) {
            var next = batch.concat([queue[i]]);
            if (batch.length > 0 && encodedLength(next) > maxBytes) {
                break;
            }
            batch = next;
        }

        return batch;
    }

    // ------------------------------------------------------------------ network

    function csrfToken() {
        var meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.getAttribute("content") : "";
    }

    /**
     * Kirim satu request dan klasifikasikan hasilnya:
     *   ok | waf | csrf | forbidden | invalid | network | server | unexpected
     */
    function send(url, body) {
        return fetch(url, {
            method: "POST",
            credentials: "same-origin",
            headers: {
                "X-CSRF-TOKEN": csrfToken(),
                "X-Requested-With": "XMLHttpRequest",
                Accept: "application/json",
                "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8",
            },
            body: body,
        }).then(function (res) {
            return res.text().then(function (text) {
                var json = null;
                try { json = JSON.parse(text); } catch (e) { /* bukan JSON */ }

                if (json !== null && res.status >= 200 && res.status < 300) {
                    return { kind: "ok", json: json };
                }
                if (res.status === 419) {
                    return { kind: "csrf", message: "Sesi habis. Muat ulang halaman lalu coba lagi." };
                }
                if (res.status === 403) {
                    return { kind: "forbidden", message: "Anda tidak memiliki akses untuk import pada menu ini." };
                }
                if (res.status === 422) {
                    return { kind: "invalid", message: (json && json.message) || "Data ditolak server." };
                }
                if (json === null && /rejected/i.test(text)) {
                    return { kind: "waf", message: "Ditolak WAF" };
                }
                if (res.status >= 500) {
                    return { kind: "server", message: (json && json.message) || "Kesalahan server (" + res.status + ")." };
                }
                return {
                    kind: "unexpected",
                    message: "Respons tidak dikenali. Kemungkinan sesi habis, muat ulang halaman.",
                };
            });
        }).catch(function () {
            return { kind: "network", message: "Koneksi terputus." };
        });
    }

    function sleep(ms) {
        return new Promise(function (resolve) { setTimeout(resolve, ms); });
    }

    function sendWithRetry(url, body) {
        var attempt = 0;

        function once() {
            attempt++;
            return send(url, body).then(function (res) {
                var retryable = res.kind === "network" || res.kind === "server";
                if (retryable && attempt < MAX_ATTEMPTS) {
                    return sleep(800 * attempt).then(once);
                }
                return res;
            });
        }

        return once();
    }

    // --------------------------------------------------------------------- UI

    function el(tag, className, text) {
        var node = document.createElement(tag);
        if (className) { node.className = className; }
        if (text !== undefined) { node.textContent = text; }
        return node;
    }

    var STATUS_LABEL = {
        pending: ["text-gray-500", "Menunggu"],
        sending: ["text-primary", "Mengirim..."],
        success: ["text-success", "Berhasil"],
        failed: ["text-danger", "Gagal"],
        error: ["text-danger", "Error"],
        skipped: ["text-warning", "Dilewati"],
        rejected: ["text-danger", "Ditolak WAF"],
    };

    function init(root, cfg) {
        if (!root || root.getAttribute("data-paste-ready") === "1") {
            return;
        }
        root.setAttribute("data-paste-ready", "1");

        var columns = cfg.columns;
        var $ = function (role) { return root.querySelector('[data-paste="' + role + '"]'); };

        var input = $("input");
        var summary = $("summary");
        var previewWrap = $("preview-wrap");
        var thead = $("thead");
        var tbody = $("tbody");
        var progressWrap = $("progress-wrap");
        var progressBar = $("progress-bar");
        var progressText = $("progress-text");
        var notice = $("notice");
        var help = $("help");
        var localeSelect = $("locale");
        var btnProcess = $("process");
        var btnReset = $("reset");

        var state = {
            rows: [],
            running: false,
            started: false,
            maxBytes: cfg.batchBytes || DEFAULT_BATCH_BYTES,
            tooMany: false,
        };

        // Modal bawaan sempit (650px); tabel preview butuh lebih lebar.
        var dialog = document.getElementById("modalDialogDefault");
        if (dialog && window.jQuery) {
            dialog.style.setProperty("max-width", "1100px", "important");
            window.jQuery("#modal-form").one("hidden.bs.modal", function () {
                dialog.style.removeProperty("max-width");
            });
        }

        function onBeforeUnload(e) {
            e.preventDefault();
            e.returnValue = "";
        }

        function setRunning(flag) {
            state.running = flag;
            input.disabled = flag;
            btnReset.disabled = flag;
            if (localeSelect) { localeSelect.disabled = flag; }
            if (flag) {
                window.addEventListener("beforeunload", onBeforeUnload);
            } else {
                window.removeEventListener("beforeunload", onBeforeUnload);
            }
            refreshButtons();
        }

        function showNotice(kind, message, linkUrl) {
            notice.innerHTML = "";
            if (!message) { return; }
            var box = el("div", "alert alert-" + kind + " py-3 mb-0");
            box.appendChild(document.createTextNode(message));
            if (linkUrl) {
                box.appendChild(document.createTextNode(" "));
                var a = el("a", "fw-bold", "Unduh log");
                a.href = linkUrl;
                a.setAttribute("download", "");
                box.appendChild(a);
            }
            notice.appendChild(box);
        }

        function counts() {
            var c = { total: state.rows.length, valid: 0, invalid: 0, success: 0, todo: 0, done: 0 };
            state.rows.forEach(function (r) {
                if (!isValid(r)) { c.invalid++; return; }
                c.valid++;
                if (r.status === "success") { c.success++; }
                if (r.status !== "success") { c.todo++; }
                if (r.status !== "pending" && r.status !== "sending") { c.done++; }
            });
            return c;
        }

        function refreshButtons() {
            var c = counts();
            btnProcess.disabled = state.running || c.todo === 0;
            btnProcess.textContent = c.success > 0 && c.todo > 0
                ? "Proses ulang yang belum berhasil (" + c.todo + ")"
                : "Proses " + c.todo + " baris";
            if (c.valid === 0) { btnProcess.textContent = "Proses"; }
        }

        function renderSummary() {
            var c = counts();
            if (c.total === 0) {
                summary.textContent = "";
                return;
            }
            var text = c.total + " baris terbaca, " + c.valid + " valid";
            if (c.invalid > 0) {
                text += ", " + c.invalid + " bermasalah (tidak akan dikirim)";
            }
            summary.textContent = text + ".";
            summary.className = "fs-7 mb-3 " + (c.invalid > 0 ? "text-danger" : "text-gray-700");
        }

        function statusCell(row) {
            var td = el("td", "text-nowrap");
            if (!isValid(row)) {
                td.className = "text-danger";
                td.textContent = row.problems.map(function (p) {
                    return (p.col >= 0 ? columns[p.col].label + ": " : "") + p.message;
                }).join("; ");
                td.style.whiteSpace = "normal";
                td.style.minWidth = "220px";
                return td;
            }
            var spec = STATUS_LABEL[row.status] || STATUS_LABEL.pending;
            td.className = spec[0];
            td.textContent = spec[1] + (row.message ? ": " + row.message : "");
            if (row.message) {
                td.style.whiteSpace = "normal";
                td.style.minWidth = "220px";
            }
            return td;
        }

        function renderHead() {
            thead.innerHTML = "";
            var tr = el("tr", "fw-bold text-gray-700");
            var heads = [el("th", "bg-light", "#"), el("th", "bg-light", "Status")];
            columns.forEach(function (col) {
                var th = el("th", "bg-light" + (col.unused ? " text-gray-500" : ""), col.label);
                if (col.unused) { th.title = "Kolom ini tidak dipakai importer, tapi harus tetap ada"; }
                heads.push(th);
            });
            heads.forEach(function (th) {
                th.style.whiteSpace = "nowrap";
                th.style.position = "sticky";
                th.style.top = "0";
                th.style.zIndex = "1";
                tr.appendChild(th);
            });
            thead.appendChild(tr);
        }

        function renderBody() {
            tbody.innerHTML = "";
            state.rows.forEach(function (row, idx) {
                var tr = el("tr", isValid(row) ? "" : "bg-light-danger");
                row.tr = tr;
                tr.appendChild(el("td", "text-gray-500", String(idx + 1)));
                tr.appendChild(statusCell(row));

                var bad = {};
                row.problems.forEach(function (p) { if (p.col >= 0) { bad[p.col] = p.message; } });

                columns.forEach(function (col, c) {
                    var value = row.cells[c] === undefined ? "" : row.cells[c];
                    var td = el("td", "", value);
                    if (col.unused) { td.className = "text-gray-500"; }
                    if (bad[c]) {
                        td.className = "text-danger fw-bold";
                        td.title = bad[c];
                    }
                    td.style.maxWidth = "220px";
                    td.style.overflow = "hidden";
                    td.style.textOverflow = "ellipsis";
                    td.style.whiteSpace = "nowrap";
                    tr.appendChild(td);
                });
                tbody.appendChild(tr);
            });
        }

        /** Perbarui hanya sel status satu baris (tanpa render ulang seluruh tabel). */
        function updateRowStatus(row) {
            if (!row.tr) { return; }
            var fresh = statusCell(row);
            row.tr.replaceChild(fresh, row.tr.children[1]);
        }

        function renderProgress() {
            var c = counts();
            if (!state.started) {
                progressWrap.classList.add("d-none");
                return;
            }
            progressWrap.classList.remove("d-none");
            var pct = c.valid === 0 ? 0 : Math.round((c.done / c.valid) * 100);
            progressBar.style.width = pct + "%";
            progressText.textContent = c.done + " dari " + c.valid + " baris selesai, " + c.success + " berhasil";
        }

        function reparse() {
            var text = input.value;
            btnProcess.removeAttribute("data-paste-done");

            if (help) { help.classList.toggle("d-none", text.replace(/\s+/g, "") !== ""); }

            if (text.replace(/\s+/g, "") === "") {
                state.rows = [];
                state.tooMany = false;
                previewWrap.classList.add("d-none");
                showNotice(null, "");
                renderSummary();
                refreshButtons();
                return;
            }

            var parsed = parseTsv(text);
            state.tooMany = parsed.length > MAX_ROWS_TOTAL;
            if (state.tooMany) {
                parsed = parsed.slice(0, MAX_ROWS_TOTAL);
            }

            state.rows = buildRows(parsed, columns, localeSelect ? localeSelect.value : "id");
            renderHead();
            renderBody();
            previewWrap.classList.remove("d-none");
            renderSummary();
            refreshButtons();

            showNotice(
                state.tooMany ? "warning" : null,
                state.tooMany ? "Hanya " + MAX_ROWS_TOTAL + " baris pertama yang dibaca. Bagi data menjadi beberapa kali import." : ""
            );
        }

        function applyResults(batch, results) {
            batch.forEach(function (row, i) {
                var r = results && results[i];
                if (!r) {
                    row.status = "error";
                    row.message = "Tidak ada hasil dari server";
                } else {
                    row.status = r.status;
                    row.message = r.message || "";
                }
                updateRowStatus(row);
            });
        }

        function setBatchStatus(batch, status) {
            batch.forEach(function (row) {
                row.status = status;
                row.message = "";
                updateRowStatus(row);
            });
        }

        async function run() {
            var queue = state.rows.filter(function (r) { return isValid(r) && r.status !== "success"; });
            if (queue.length === 0 || state.running) { return; }

            setRunning(true);
            showNotice(null, "");
            var haltMessage = null;

            if (!state.started) {
                var started = await sendWithRetry(cfg.url, "action=start");
                if (started.kind !== "ok") {
                    showNotice("danger", started.message);
                    setRunning(false);
                    return;
                }
                state.started = true;
            }

            queue.forEach(function (r) { r.status = "pending"; r.message = ""; updateRowStatus(r); });
            renderProgress();

            while (queue.length > 0 && !haltMessage) {
                var batch = buildBatch(queue, state.maxBytes);
                setBatchStatus(batch, "sending");

                var body = "action=rows&payload=" + encodeURIComponent(
                    JSON.stringify(batch.map(function (r) { return r.cells; }))
                );
                var res = await sendWithRetry(cfg.url, body);

                if (res.kind === "ok") {
                    applyResults(batch, res.json.results);
                    queue.splice(0, batch.length);
                } else if (res.kind === "waf") {
                    if (batch.length > 1) {
                        // Perkecil batch lalu ulangi baris yang sama. Selalu menyusut,
                        // jadi pasti berakhir di satu baris.
                        state.maxBytes = Math.floor(encodedLength(batch) / 2);
                        setBatchStatus(batch, "pending");
                    } else {
                        batch[0].status = "rejected";
                        batch[0].message = "isi baris ini memicu pemblokiran WAF";
                        updateRowStatus(batch[0]);
                        queue.splice(0, 1);
                    }
                } else {
                    setBatchStatus(batch, "pending");
                    haltMessage = res.message;
                }

                renderProgress();
                renderSummary();
            }

            var finished = await sendWithRetry(cfg.url, "action=finish");
            var logUrl = finished.kind === "ok" ? finished.json.url_log : null;

            var c = counts();
            if (haltMessage) {
                showNotice("danger", "Proses berhenti: " + haltMessage + " Data yang sudah berhasil tetap tersimpan.", logUrl);
            } else if (c.todo > 0) {
                showNotice("warning", c.success + " baris berhasil, " + c.todo + " belum berhasil. Periksa kolom status, lalu proses ulang bila perlu.", logUrl);
            } else {
                showNotice("success", "Selesai. " + c.success + " baris berhasil diproses.", logUrl);
            }

            setRunning(false);
            renderProgress();
            renderSummary();

            if (c.todo === 0) {
                btnProcess.textContent = "Selesai, muat ulang halaman";
                btnProcess.disabled = false;
                btnProcess.setAttribute("data-paste-done", "1");
            }
        }

        // ------------------------------------------------------------ events

        var debounce = null;
        input.addEventListener("input", function () {
            clearTimeout(debounce);
            debounce = setTimeout(reparse, 250);
        });

        if (localeSelect) {
            localeSelect.addEventListener("change", reparse);
        }

        btnReset.addEventListener("click", function () {
            input.value = "";
            state.rows = [];
            state.started = false;
            progressWrap.classList.add("d-none");
            btnProcess.removeAttribute("data-paste-done");
            reparse();
            input.focus();
        });

        btnProcess.addEventListener("click", function () {
            if (btnProcess.getAttribute("data-paste-done") === "1") {
                window.location.reload();
                return;
            }
            run();
        });

        reparse();
    }

    window.PasteImport = {
        init: init,
        util: {
            parseTsv: parseTsv,
            normalizeDate: normalizeDate,
            normalizeDecimal: normalizeDecimal,
            normalizePercent: normalizePercent,
            normalizeNumber: normalizeNumber,
            buildRows: buildRows,
            buildBatch: buildBatch,
            encodedLength: encodedLength,
        },
    };

    if (typeof module !== "undefined" && module.exports) {
        module.exports = window.PasteImport;
    }
})(typeof window !== "undefined" ? window : globalThis);
