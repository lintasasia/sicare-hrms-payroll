<?php
/**
 * Superadmin Portal - Document Preview (MOU & Employment Contract)
 * Location: /resources/views/pages/superadmin/contracts.php
 */
use App\Services\ViewHelper;

$offers = ViewHelper::getContractsData();

// Template paths
$templateContract = '/uploads/templates/contract_template.pdf';
$templateMou = '/uploads/templates/mou_template.pdf';

// Default document to preview
$defaultDoc = $templateContract;
$defaultTitle = 'Template Kontrak Kerja PT. LINTAS ASIA TEKNOLOGI';
?>

<div class="space-y-6">
    <!-- Header Section -->
    <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4">
        <div class="space-y-1">
            <div class="flex items-center gap-2.5 flex-wrap">
                <h1 class="font-headline text-2xl lg:text-3xl font-extrabold text-primary tracking-tight">Pratinjau Dokumen Kontrak & MOU</h1>
                <span class="bg-blue-50 text-blue-700 text-xs font-bold px-3 py-1 rounded-full border border-blue-200 flex items-center gap-1">
                    <span class="material-symbols-outlined text-[13px]">verified</span> PT. LINTAS ASIA TEKNOLOGI
                </span>
            </div>
            <p class="text-on-surface-variant font-medium text-xs lg:text-sm">
                Pusat verifikasi dan pratinjau dokumen legal resmi Memorandum of Understanding (MOU) dan Kontrak Kerja Karyawan LINTAS ASIA GROUP.
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <span class="bg-primary/5 text-primary text-xs font-extrabold px-3.5 py-2 rounded-xl border border-primary/10 flex items-center gap-1.5 shadow-2xs">
                <span class="material-symbols-outlined text-[15px]">shield_person</span> Otoritas Super Admin
            </span>
            <button type="button" onclick="toggleTemplateEditor()" class="inline-flex items-center gap-1.5 bg-primary hover:bg-primary/90 text-white font-bold text-xs px-3.5 py-2 rounded-xl shadow-xs transition-all cursor-pointer">
                <span class="material-symbols-outlined text-[15px]">edit_document</span> Kelola Template &amp; Poin Dinamis
            </button>
            <button type="button" onclick="regenerateMasterPdfs()" class="inline-flex items-center gap-1.5 bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-200 font-bold text-xs px-3.5 py-2 rounded-xl shadow-xs transition-all cursor-pointer">
                <span class="material-symbols-outlined text-[15px]">autorenew</span> Generate Ulang PDF Master
            </button>
            <a href="<?= htmlspecialchars($templateContract) ?>" download target="_blank" class="inline-flex items-center gap-1.5 bg-white hover:bg-gray-50 text-gray-700 border border-gray-200 font-bold text-xs px-3.5 py-2 rounded-xl shadow-xs transition-all">
                <span class="material-symbols-outlined text-[15px] text-red-600">file_download</span> Unduh Template Kontrak
            </a>
            <a href="<?= htmlspecialchars($templateMou) ?>" download target="_blank" class="inline-flex items-center gap-1.5 bg-white hover:bg-gray-50 text-gray-700 border border-gray-200 font-bold text-xs px-3.5 py-2 rounded-xl shadow-xs transition-all">
                <span class="material-symbols-outlined text-[15px] text-indigo-600">file_download</span> Unduh Template MOU
            </a>
        </div>
    </div>

    <!-- Company Legal Identity Banner -->
    <div class="bg-gradient-to-r from-blue-900 to-indigo-900 text-white rounded-2xl p-5 shadow-sm border border-blue-800">
        <div class="grid grid-cols-1 md:grid-cols-4 gap-4 items-center">
            <div class="md:col-span-2 space-y-1">
                <span class="text-[10px] uppercase font-bold text-blue-200 tracking-wider">Identitas Badan Hukum Dokumen</span>
                <h3 class="text-base font-extrabold text-white font-headline">PT. LINTAS ASIA TEKNOLOGI (LINTAS ASIA GROUP)</h3>
                <p class="text-xs text-blue-100 flex items-center gap-1">
                    <span class="material-symbols-outlined text-sm">location_on</span> Suronatan 3 Magersari Kota Mojokerto, Jawa Timur
                </p>
            </div>
            <div class="bg-white/10 rounded-xl p-3 border border-white/10 backdrop-blur-xs">
                <span class="text-[9px] uppercase font-bold text-blue-200 tracking-wider block">Standar Penomoran Resmi</span>
                <span class="text-xs font-mono font-bold text-white block mt-0.5">LAT/EmploymentAgreement/...</span>
            </div>
            <div class="bg-white/10 rounded-xl p-3 border border-white/10 backdrop-blur-xs">
                <span class="text-[9px] uppercase font-bold text-blue-200 tracking-wider block">Domisili Yurisdiksi Hukum</span>
                <span class="text-xs font-bold text-white block mt-0.5">Pengadilan Negeri Mojokerto</span>
            </div>
        </div>
    </div>

    <!-- Dynamic Template & Clause Editor Panel (HR / Admin / Superadmin) -->
    <div id="templateEditorPanel" class="hidden bg-surface-container-lowest rounded-2xl border border-primary/20 shadow-sm p-5 space-y-5">
        <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-3 border-b border-outline-variant/15 pb-3">
            <div>
                <h2 class="text-base font-extrabold text-primary flex items-center gap-2">
                    <span class="material-symbols-outlined text-lg">tune</span>
                    Editor Template &amp; Poin Pasal Dinamis (Web → PDF)
                </h2>
                <p class="text-xs text-on-surface-variant">Ubah struktur, pembuka, penutup, dan poin-poin pasal. Menyimpan perubahan akan otomatis memperbarui file PDF master.</p>
            </div>
            <div class="flex items-center gap-2">
                <select id="editorTemplateSelect" onchange="selectEditorTemplate(this.value)" class="px-3 py-2 text-xs font-bold border border-outline-variant/30 rounded-xl bg-surface"></select>
                <button type="button" onclick="newEditorTemplate()" class="px-3 py-2 text-xs font-bold bg-emerald-50 text-emerald-700 border border-emerald-200 rounded-xl hover:bg-emerald-100 cursor-pointer">+ Template Baru</button>
            </div>
        </div>

        <div id="placeholderChips" class="flex flex-wrap gap-1.5 items-center text-[10px]">
            <span class="font-bold text-on-surface-variant mr-1">Placeholder (klik untuk salin):</span>
        </div>

        <form id="templateMetaForm" onsubmit="saveTemplateMeta(event)" class="grid grid-cols-1 md:grid-cols-2 gap-3 text-xs">
            <input type="hidden" id="tpl_id" name="id" />
            <div>
                <label class="block font-bold text-on-surface-variant mb-1">Nama Template</label>
                <input type="text" id="tpl_name" name="name" required class="w-full px-3 py-2 border border-outline-variant/30 rounded-xl bg-surface font-semibold" />
            </div>
            <div class="grid grid-cols-2 gap-2">
                <div>
                    <label class="block font-bold text-on-surface-variant mb-1">Kategori</label>
                    <select id="tpl_category" name="doc_category" class="w-full px-3 py-2 border border-outline-variant/30 rounded-xl bg-surface font-semibold">
                        <option value="contract">Kontrak Kerja</option>
                        <option value="mou">MOU Penawaran</option>
                    </select>
                </div>
                <div>
                    <label class="block font-bold text-on-surface-variant mb-1">Prefix Penomoran</label>
                    <input type="text" id="tpl_prefix" name="numbering_prefix" class="w-full px-3 py-2 border border-outline-variant/30 rounded-xl bg-surface font-mono" />
                </div>
            </div>
            <div class="md:col-span-2">
                <label class="block font-bold text-on-surface-variant mb-1">Judul Dokumen (Header PDF)</label>
                <input type="text" id="tpl_header" name="header_title" required class="w-full px-3 py-2 border border-outline-variant/30 rounded-xl bg-surface font-bold" />
            </div>
            <div>
                <label class="block font-bold text-on-surface-variant mb-1">Paragraf Pembuka</label>
                <textarea id="tpl_opening" name="opening_text" rows="3" required class="w-full px-3 py-2 border border-outline-variant/30 rounded-xl bg-surface"></textarea>
            </div>
            <div>
                <label class="block font-bold text-on-surface-variant mb-1">Paragraf Penutup</label>
                <textarea id="tpl_closing" name="closing_text" rows="3" required class="w-full px-3 py-2 border border-outline-variant/30 rounded-xl bg-surface"></textarea>
            </div>
            <div class="md:col-span-2 flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-center gap-4">
                    <label class="inline-flex items-center gap-1.5 font-semibold cursor-pointer">
                        <input type="checkbox" id="tpl_default" name="is_default_master" value="1" class="rounded text-primary" />
                        Jadikan Master Default (contract_template / mou_template)
                    </label>
                    <label class="inline-flex items-center gap-1.5 font-semibold cursor-pointer">
                        <input type="checkbox" id="tpl_active" name="is_active" value="1" checked class="rounded text-primary" />
                        Aktif untuk Rekruter
                    </label>
                </div>
                <button type="submit" class="px-4 py-2 bg-primary hover:bg-primary/90 text-white font-bold rounded-xl text-xs cursor-pointer">
                    Simpan Template &amp; Update PDF
                </button>
            </div>
        </form>

        <!-- Clauses List -->
        <div id="clausesSection" class="border-t border-outline-variant/15 pt-4 space-y-3">
            <div class="flex items-center justify-between">
                <h3 class="text-xs font-extrabold uppercase tracking-wider text-on-surface">Daftar Poin / Pasal Dinamis</h3>
                <button type="button" onclick="openClauseForm()" class="px-3 py-1.5 bg-primary/10 text-primary hover:bg-primary/20 font-bold rounded-lg text-xs cursor-pointer">+ Tambah Pasal</button>
            </div>
            <div id="clausesList" class="space-y-2"></div>

            <form id="clauseEditorForm" onsubmit="saveClause(event)" class="hidden bg-surface p-4 rounded-xl border border-primary/20 space-y-3 text-xs">
                <input type="hidden" id="cl_id" name="id" />
                <input type="hidden" id="cl_template_id" name="template_id" />
                <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
                    <div>
                        <label class="block font-bold text-on-surface-variant mb-1">Urutan Pasal</label>
                        <input type="number" id="cl_order" name="clause_order" min="1" value="1" required class="w-full px-3 py-2 border border-outline-variant/30 rounded-lg bg-white" />
                    </div>
                    <div class="md:col-span-3">
                        <label class="block font-bold text-on-surface-variant mb-1">Judul Pasal</label>
                        <input type="text" id="cl_title" name="title" required class="w-full px-3 py-2 border border-outline-variant/30 rounded-lg bg-white font-semibold" />
                    </div>
                </div>
                <div>
                    <label class="block font-bold text-on-surface-variant mb-1">Isi Pasal (mendukung placeholder {{...}})</label>
                    <textarea id="cl_body" name="body" rows="3" required class="w-full px-3 py-2 border border-outline-variant/30 rounded-lg bg-white"></textarea>
                </div>
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="flex items-center gap-4">
                        <label class="inline-flex items-center gap-1.5 font-semibold cursor-pointer">
                            <input type="checkbox" id="cl_required" name="is_required" value="1" checked class="rounded text-primary" />
                            Wajib (selalu tampil)
                        </label>
                        <label class="inline-flex items-center gap-1.5 font-semibold cursor-pointer">
                            <input type="checkbox" id="cl_active" name="is_active" value="1" checked class="rounded text-primary" />
                            Aktif
                        </label>
                    </div>
                    <div class="flex items-center gap-2">
                        <button type="button" onclick="document.getElementById('clauseEditorForm').classList.add('hidden')" class="px-3 py-1.5 rounded-lg bg-gray-100 font-bold cursor-pointer">Batal</button>
                        <button type="submit" class="px-4 py-1.5 rounded-lg bg-primary text-white font-bold cursor-pointer">Simpan Pasal</button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- Main Preview Section -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
        <!-- Left: Document Navigation Menu (4 cols) -->
        <div class="lg:col-span-4 space-y-4">
            <!-- Official Templates Card -->
            <div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/15 shadow-sm p-4 space-y-3">
                <div class="flex items-center gap-2 border-b border-outline-variant/15 pb-2.5">
                    <span class="material-symbols-outlined text-primary text-lg">folder_shared</span>
                    <h3 class="text-xs font-bold text-on-surface uppercase tracking-wider">Template Resmi Perusahaan</h3>
                </div>
                <div class="space-y-2">
                    <button type="button" 
                            onclick="setPreviewDocument('<?= htmlspecialchars($templateContract) ?>', 'Template Kontrak Kerja PT. LINTAS ASIA TEKNOLOGI', 'Template Master Kontrak')" 
                            id="btnDocTemplateContract" 
                            class="doc-selector-btn w-full p-3 rounded-xl border border-primary bg-primary/5 text-left transition-all flex items-start gap-3">
                        <div class="w-8 h-8 rounded-lg bg-red-100 text-red-700 flex items-center justify-center shrink-0 mt-0.5">
                            <span class="material-symbols-outlined text-base">picture_as_pdf</span>
                        </div>
                        <div class="min-w-0 flex-1">
                            <h4 class="text-xs font-bold text-on-surface truncate">Template Kontrak Kerja (LAT)</h4>
                            <p class="text-[10px] text-on-surface-variant">Perjanjian Kerja Magang / Waktu Tertentu</p>
                            <span class="inline-block mt-1 text-[9px] font-bold px-2 py-0.5 bg-red-50 text-red-700 rounded-md border border-red-200">contract_template.pdf</span>
                        </div>
                    </button>

                    <button type="button" 
                            onclick="setPreviewDocument('<?= htmlspecialchars($templateMou) ?>', 'Template MOU Penawaran PT. LINTAS ASIA TEKNOLOGI', 'Template Master MOU')" 
                            id="btnDocTemplateMou" 
                            class="doc-selector-btn w-full p-3 rounded-xl border border-outline-variant/20 hover:border-outline-variant/40 bg-surface text-left transition-all flex items-start gap-3">
                        <div class="w-8 h-8 rounded-lg bg-indigo-100 text-indigo-700 flex items-center justify-center shrink-0 mt-0.5">
                            <span class="material-symbols-outlined text-base">description</span>
                        </div>
                        <div class="min-w-0 flex-1">
                            <h4 class="text-xs font-bold text-on-surface truncate">Template MOU Penawaran (LAT)</h4>
                            <p class="text-[10px] text-on-surface-variant">Memorandum of Understanding / Job Offer</p>
                            <span class="inline-block mt-1 text-[9px] font-bold px-2 py-0.5 bg-indigo-50 text-indigo-700 rounded-md border border-indigo-200">mou_template.pdf</span>
                        </div>
                    </button>
                </div>
            </div>

            <!-- Issued Documents for Candidates Card -->
            <div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/15 shadow-sm p-4 space-y-3">
                <div class="flex items-center justify-between border-b border-outline-variant/15 pb-2.5">
                    <div class="flex items-center gap-2">
                        <span class="material-symbols-outlined text-emerald-600 text-lg">badge</span>
                        <h3 class="text-xs font-bold text-on-surface uppercase tracking-wider">Dokumen Terbit Kandidat</h3>
                    </div>
                    <span class="text-[10px] font-bold px-2 py-0.5 bg-emerald-50 text-emerald-700 rounded-full border border-emerald-200">
                        <?= count($offers) ?> Berkas
                    </span>
                </div>

                <?php if (empty($offers)): ?>
                    <p class="text-xs text-neutral-400 italic py-2">Belum ada offering letter diterbitkan.</p>
                <?php else: ?>
                    <div class="space-y-2 max-h-[380px] overflow-y-auto pr-1">
                        <?php foreach ($offers as $o): ?>
                            <?php 
                                $candName = $o['candidate_name'];
                                $candContract = $o['offering_letter_path'];
                                $candMou = str_replace('contract_', 'mou_', $candContract);
                                if (!file_exists(dirname(dirname(dirname(dirname(__DIR__)))) . '/public' . $candMou)) {
                                    $candMou = '/uploads/templates/mou_template.pdf';
                                }
                            ?>
                            <div class="p-3 rounded-xl border border-outline-variant/20 bg-surface/50 space-y-2">
                                <div class="flex items-start justify-between gap-2">
                                    <div>
                                        <h4 class="text-xs font-bold text-on-surface"><?= htmlspecialchars($candName) ?></h4>
                                        <p class="text-[10px] text-neutral-500 font-medium"><?= htmlspecialchars($o['job_title']) ?></p>
                                    </div>
                                    <span class="text-[9px] font-bold px-2 py-0.5 rounded-full <?= $o['status'] === 'signed' ? 'bg-green-50 text-green-700 border border-green-200' : 'bg-blue-50 text-blue-700 border border-blue-200' ?>">
                                        <?= strtoupper($o['status']) ?>
                                    </span>
                                </div>

                                <div class="grid grid-cols-2 gap-1.5 pt-1">
                                    <button type="button" 
                                            onclick="setPreviewDocument('<?= htmlspecialchars($candContract) ?>', 'Kontrak Kerja - <?= htmlspecialchars($candName) ?> (PT LAT)', 'Kontrak Kandidat: <?= htmlspecialchars($candName) ?>')" 
                                            class="px-2 py-1.5 rounded-lg bg-red-50 hover:bg-red-100 text-red-700 border border-red-200 text-[10px] font-bold transition-all flex items-center justify-center gap-1">
                                        <span class="material-symbols-outlined text-[13px]">picture_as_pdf</span> Kontrak
                                    </button>
                                    <button type="button" 
                                            onclick="setPreviewDocument('<?= htmlspecialchars($candMou) ?>', 'MOU Penawaran - <?= htmlspecialchars($candName) ?> (PT LAT)', 'MOU Kandidat: <?= htmlspecialchars($candName) ?>')" 
                                            class="px-2 py-1.5 rounded-lg bg-indigo-50 hover:bg-indigo-100 text-indigo-700 border border-indigo-200 text-[10px] font-bold transition-all flex items-center justify-center gap-1">
                                        <span class="material-symbols-outlined text-[13px]">description</span> MOU
                                    </button>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Right: Interactive PDF Previewer (8 cols) -->
        <div class="lg:col-span-8 space-y-4">
            <div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/15 shadow-sm overflow-hidden flex flex-col">
                <!-- Viewer Top Bar Controls -->
                <div class="px-5 py-3.5 bg-gray-50/80 border-b border-outline-variant/15 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3">
                    <div class="space-y-0.5 min-w-0">
                        <div class="flex items-center gap-2">
                            <span id="previewDocBadge" class="text-[9px] font-bold px-2 py-0.5 bg-primary text-white rounded">Template Master Kontrak</span>
                            <span class="text-[10px] text-gray-400 font-mono" id="previewDocPath">/uploads/templates/contract_template.pdf</span>
                        </div>
                        <h3 class="text-sm font-bold text-on-surface truncate" id="previewDocTitle">Template Kontrak Kerja PT. LINTAS ASIA TEKNOLOGI</h3>
                    </div>

                    <div class="flex items-center gap-2 shrink-0">
                        <a href="<?= htmlspecialchars($defaultDoc) ?>" target="_blank" id="previewExternalLink" class="inline-flex items-center gap-1 px-3 py-1.5 bg-white hover:bg-gray-100 text-gray-700 border border-gray-200 rounded-xl text-xs font-bold transition-all shadow-2xs">
                            <span class="material-symbols-outlined text-sm">open_in_new</span> Buka Tab Baru
                        </a>
                        <a href="<?= htmlspecialchars($defaultDoc) ?>" download id="previewDownloadLink" class="inline-flex items-center gap-1 px-3 py-1.5 bg-primary hover:bg-primary/90 text-white rounded-xl text-xs font-bold transition-all shadow-2xs">
                            <span class="material-symbols-outlined text-sm">download</span> Unduh PDF
                        </a>
                    </div>
                </div>

                <!-- Iframe PDF Display -->
                <div class="w-full bg-slate-900 relative">
                    <iframe id="pdfPreviewFrame" 
                            src="<?= htmlspecialchars($defaultDoc) ?>#toolbar=1&view=FitH" 
                            class="w-full h-[650px] md:h-[750px] border-none block" 
                            title="Pratinjau Dokumen PDF">
                    </iframe>
                </div>

                <!-- Bottom Document Specs -->
                <div class="px-5 py-3 bg-surface border-t border-outline-variant/15 text-[11px] text-gray-600 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-2">
                    <div class="flex items-center gap-4 flex-wrap">
                        <span class="flex items-center gap-1 font-medium">
                            <span class="material-symbols-outlined text-xs text-green-600">check_circle</span> Dokumen Resmi Terverifikasi
                        </span>
                        <span class="flex items-center gap-1 font-medium">
                            <span class="material-symbols-outlined text-xs text-blue-600">apartment</span> PT. LINTAS ASIA TEKNOLOGI
                        </span>
                        <span class="flex items-center gap-1 font-medium">
                            <span class="material-symbols-outlined text-xs text-amber-600">pin_drop</span> Mojokerto, Jawa Timur
                        </span>
                    </div>
                    <span class="text-[10px] text-gray-400">Pembaruan: 30 Nov 2026 • Format Dokumen: PDF/A Compatible</span>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function setPreviewDocument(url, title, badge) {
    const frame = document.getElementById('pdfPreviewFrame');
    const titleEl = document.getElementById('previewDocTitle');
    const badgeEl = document.getElementById('previewDocBadge');
    const pathEl = document.getElementById('previewDocPath');
    const extLink = document.getElementById('previewExternalLink');
    const dlLink = document.getElementById('previewDownloadLink');

    // Update Frame Source with cache buster
    const sep = url.includes('?') ? '&' : '?';
    frame.src = url + sep + 'v=' + Date.now() + '#toolbar=1&view=FitH';
    
    // Update Meta
    titleEl.textContent = title;
    badgeEl.textContent = badge;
    pathEl.textContent = url;
    extLink.href = url;
    dlLink.href = url;

    // Scroll viewer smoothly into view if on mobile
    if (window.innerWidth < 1024) {
        frame.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
}

let legalTemplatesCache = [];
let currentEditorTplId = '';
const csrfTokenContracts = '<?= csrf_token() ?>';

function toggleTemplateEditor() {
    const panel = document.getElementById('templateEditorPanel');
    panel.classList.toggle('hidden');
    if (!panel.classList.contains('hidden') && legalTemplatesCache.length === 0) {
        loadLegalTemplates();
    }
}

function loadLegalTemplates(selectId = '') {
    fetch('/superadmin/contracts/templates')
        .then(r => r.json())
        .then(res => {
            if (!res.success) return;
            legalTemplatesCache = res.templates || [];
            renderPlaceholderChips(res.placeholders || {});
            const sel = document.getElementById('editorTemplateSelect');
            sel.innerHTML = '';
            legalTemplatesCache.forEach(t => {
                const opt = document.createElement('option');
                opt.value = t.id;
                opt.textContent = `${t.name} [${t.doc_category.toUpperCase()}]`;
                sel.appendChild(opt);
            });
            const targetId = selectId || currentEditorTplId || (legalTemplatesCache[0]?.id || '');
            if (targetId) {
                sel.value = targetId;
                selectEditorTemplate(targetId);
            }
        });
}

function renderPlaceholderChips(placeholders) {
    const box = document.getElementById('placeholderChips');
    box.innerHTML = '<span class="font-bold text-on-surface-variant mr-1">Placeholder (klik salin):</span>';
    Object.keys(placeholders).forEach(ph => {
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'px-2 py-0.5 bg-primary/5 hover:bg-primary/15 text-primary border border-primary/20 rounded font-mono cursor-pointer';
        btn.title = placeholders[ph];
        btn.textContent = ph;
        btn.onclick = () => {
            navigator.clipboard?.writeText(ph);
            Swal.fire({ toast: true, position: 'top-end', icon: 'success', title: `Disalin: ${ph}`, showConfirmButton: false, timer: 1200 });
        };
        box.appendChild(btn);
    });
}

function selectEditorTemplate(tplId) {
    currentEditorTplId = tplId;
    const tpl = legalTemplatesCache.find(t => t.id === tplId);
    if (!tpl) return;
    document.getElementById('tpl_id').value = tpl.id;
    document.getElementById('tpl_name').value = tpl.name || '';
    document.getElementById('tpl_category').value = tpl.doc_category || 'contract';
    document.getElementById('tpl_prefix').value = tpl.numbering_prefix || '';
    document.getElementById('tpl_header').value = tpl.header_title || '';
    document.getElementById('tpl_opening').value = tpl.opening_text || '';
    document.getElementById('tpl_closing').value = tpl.closing_text || '';
    document.getElementById('tpl_default').checked = Number(tpl.is_default_master) === 1;
    document.getElementById('tpl_active').checked = Number(tpl.is_active) === 1;
    document.getElementById('clausesSection').classList.remove('hidden');
    renderClausesList(tpl.clauses || []);
}

function newEditorTemplate() {
    currentEditorTplId = '';
    document.getElementById('tpl_id').value = '';
    document.getElementById('tpl_name').value = '';
    document.getElementById('tpl_category').value = 'contract';
    document.getElementById('tpl_prefix').value = 'LAT/EmploymentAgreement';
    document.getElementById('tpl_header').value = '';
    document.getElementById('tpl_opening').value = '';
    document.getElementById('tpl_closing').value = '';
    document.getElementById('tpl_default').checked = false;
    document.getElementById('tpl_active').checked = true;
    document.getElementById('clausesSection').classList.add('hidden');
}

function renderClausesList(clauses) {
    const list = document.getElementById('clausesList');
    if (!clauses.length) {
        list.innerHTML = '<p class="text-xs text-gray-400 italic">Belum ada pasal pada template ini.</p>';
        return;
    }
    list.innerHTML = '';
    clauses.forEach(cl => {
        const div = document.createElement('div');
        div.className = 'p-3 rounded-xl border border-outline-variant/20 bg-surface flex items-start justify-between gap-3 text-xs';
        div.innerHTML = `
            <div class="min-w-0 flex-1 space-y-1">
                <div class="flex items-center gap-2 flex-wrap">
                    <span class="px-2 py-0.5 rounded bg-primary/10 text-primary font-bold text-[10px]">Pasal ${Number(cl.clause_order)}</span>
                    <span class="font-bold text-on-surface">${escapeHtmlLegal(cl.title)}</span>
                    <span class="px-1.5 py-0.5 rounded text-[9px] font-bold ${Number(cl.is_required) === 1 ? 'bg-blue-50 text-blue-700' : 'bg-amber-50 text-amber-700'}">${Number(cl.is_required) === 1 ? 'WAJIB' : 'OPSIONAL'}</span>
                    ${Number(cl.is_active) === 0 ? '<span class="px-1.5 py-0.5 rounded text-[9px] font-bold bg-gray-100 text-gray-500">NONAKTIF</span>' : ''}
                </div>
                <p class="text-[11px] text-on-surface-variant whitespace-pre-line">${escapeHtmlLegal(cl.body)}</p>
            </div>
            <div class="flex items-center gap-1 shrink-0">
                <button type="button" class="px-2.5 py-1 rounded-lg bg-white border border-gray-200 hover:bg-gray-50 font-bold text-[11px] cursor-pointer" onclick="editClause('${cl.id}')">Edit</button>
                <button type="button" class="px-2.5 py-1 rounded-lg bg-red-50 text-red-600 border border-red-200 hover:bg-red-100 font-bold text-[11px] cursor-pointer" onclick="deleteClause('${cl.id}')">Hapus</button>
            </div>
        `;
        list.appendChild(div);
    });
}

function escapeHtmlLegal(str) {
    return String(str || '').replace(/[&<>"']/g, m => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[m]));
}

function openClauseForm(clause = null) {
    const form = document.getElementById('clauseEditorForm');
    form.classList.remove('hidden');
    document.getElementById('cl_template_id').value = currentEditorTplId;
    document.getElementById('cl_id').value = clause ? clause.id : '';
    document.getElementById('cl_order').value = clause ? clause.clause_order : ((legalTemplatesCache.find(t => t.id === currentEditorTplId)?.clauses?.length || 0) + 1);
    document.getElementById('cl_title').value = clause ? clause.title : '';
    document.getElementById('cl_body').value = clause ? clause.body : '';
    document.getElementById('cl_required').checked = clause ? Number(clause.is_required) === 1 : true;
    document.getElementById('cl_active').checked = clause ? Number(clause.is_active) === 1 : true;
}

function editClause(clauseId) {
    const tpl = legalTemplatesCache.find(t => t.id === currentEditorTplId);
    const cl = tpl?.clauses?.find(c => c.id === clauseId);
    if (cl) openClauseForm(cl);
}

function saveTemplateMeta(e) {
    e.preventDefault();
    const fd = new FormData(e.target);
    fd.set('csrf_token', csrfTokenContracts);
    if (!document.getElementById('tpl_default').checked) fd.set('is_default_master', '0');
    if (!document.getElementById('tpl_active').checked) fd.set('is_active', '0');

    fetch('/superadmin/contracts/template/save', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(res => {
            if (res.success) {
                Swal.fire('Berhasil', res.message, 'success');
                loadLegalTemplates(res.id);
                refreshCurrentPreview();
            } else {
                Swal.fire('Gagal', res.message, 'error');
            }
        });
}

function saveClause(e) {
    e.preventDefault();
    const fd = new FormData(e.target);
    fd.set('csrf_token', csrfTokenContracts);
    if (!document.getElementById('cl_required').checked) fd.set('is_required', '0');
    if (!document.getElementById('cl_active').checked) fd.set('is_active', '0');

    fetch('/superadmin/contracts/clause/save', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(res => {
            if (res.success) {
                document.getElementById('clauseEditorForm').classList.add('hidden');
                Swal.fire('Berhasil', res.message, 'success');
                loadLegalTemplates(currentEditorTplId);
                refreshCurrentPreview();
            } else {
                Swal.fire('Gagal', res.message, 'error');
            }
        });
}

function deleteClause(clauseId) {
    Swal.fire({ title: 'Hapus pasal ini?', icon: 'warning', showCancelButton: true, confirmButtonText: 'Hapus' }).then(r => {
        if (!r.isConfirmed) return;
        const fd = new FormData();
        fd.set('id', clauseId);
        fd.set('csrf_token', csrfTokenContracts);
        fetch('/superadmin/contracts/clause/delete', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(res => {
                if (res.success) {
                    Swal.fire('Terhapus', res.message, 'success');
                    loadLegalTemplates(currentEditorTplId);
                    refreshCurrentPreview();
                } else {
                    Swal.fire('Gagal', res.message, 'error');
                }
            });
    });
}

function regenerateMasterPdfs() {
    const fd = new FormData();
    fd.set('csrf_token', csrfTokenContracts);
    Swal.fire({ title: 'Men-generate ulang PDF Master...', allowOutsideClick: false, didOpen: () => Swal.showLoading() });
    fetch('/superadmin/contracts/regenerate-masters', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(res => {
            if (res.success) {
                Swal.fire('Berhasil', res.message, 'success');
                refreshCurrentPreview();
            } else {
                Swal.fire('Gagal', res.message, 'error');
            }
        });
}

function refreshCurrentPreview() {
    const path = document.getElementById('previewDocPath').textContent.trim();
    const title = document.getElementById('previewDocTitle').textContent.trim();
    const badge = document.getElementById('previewDocBadge').textContent.trim();
    setPreviewDocument(path, title, badge);
}
</script>
