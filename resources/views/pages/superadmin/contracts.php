<?php
/**
 * Superadmin Portal - Document Preview (MOU & Employment Contract)
 * Location: /resources/views/pages/superadmin/contracts.php
 */
use App\Services\ViewHelper;

$db = \App\Config\Database::getInstance()->getConnection();

// Fetch all issued offers with candidate, requisition, and contract data
$stmtOffers = $db->query("
    SELECT jo.*, 
           ja.candidate_name, ja.candidate_email, ja.candidate_phone,
           r.title AS job_title, r.req_number, d.name AS dept_name,
           ec.contract_number, ec.contract_type, ec.start_date, ec.end_date, ec.status AS ec_status
    FROM job_offers jo
    JOIN job_applications ja ON jo.application_id = ja.id
    LEFT JOIN job_requisitions r ON ja.requisition_id = r.id
    LEFT JOIN departments d ON r.department_id = d.id
    LEFT JOIN employment_contracts ec ON ec.user_id = ja.candidate_id
    ORDER BY jo.created_at DESC
");
$offers = $stmtOffers->fetchAll(PDO::FETCH_ASSOC);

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

    // Update Frame Source
    frame.src = url + '#toolbar=1&view=FitH';
    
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
</script>
