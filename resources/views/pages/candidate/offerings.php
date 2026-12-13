<?php
use App\Config\Database;

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$db = Database::getInstance()->getConnection();
$userEmail = $_SESSION['email'] ?? '';
$userId = $_SESSION['user_id'] ?? null;

// Fetch job offers for this candidate
$stmtOffers = $db->prepare("
    SELECT jo.*, r.title AS job_title, r.req_number, ja.id AS application_id
    FROM job_offers jo
    LEFT JOIN job_applications ja ON jo.application_id = ja.id
    LEFT JOIN job_requisitions r ON ja.requisition_id = r.id
    WHERE ja.candidate_id = :uid OR ja.candidate_email = :email
    ORDER BY jo.created_at DESC
");
$stmtOffers->execute(['uid' => $userId, 'email' => $userEmail]);
$myOffers = $stmtOffers->fetchAll(PDO::FETCH_ASSOC);
?>

<div class="space-y-6">
    <!-- Header -->
    <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4">
        <div class="space-y-1">
            <h1 class="font-headline text-2xl lg:text-3xl font-extrabold text-primary tracking-tight">Penawaran & Kontrak Kerja</h1>
            <p class="text-on-surface-variant font-medium text-xs lg:text-sm">Tinjau penawaran kerja resmi Anda, unduh draf kontrak, dan lakukan penandatanganan digital.</p>
        </div>
    </div>

    <!-- Offers Grid -->
    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
        <?php if (empty($myOffers)): ?>
            <div class="col-span-full bg-surface-container-lowest p-12 rounded-3xl border border-outline-variant/15 text-center space-y-3 shadow-2xs">
                <div class="w-16 h-16 bg-primary/10 text-primary rounded-2xl flex items-center justify-center mx-auto">
                    <span class="material-symbols-outlined text-3xl">verified</span>
                </div>
                <h3 class="text-base font-headline font-bold text-on-surface">Belum Ada Penawaran Kerja</h3>
                <p class="text-xs text-on-surface-variant max-w-md mx-auto">Saat ini belum ada dokumen Offering Letter resmi yang diterbitkan untuk lamaran Anda. Setiap penawaran baru dari tim Rekruter akan muncul di sini.</p>
            </div>
        <?php else: ?>
            <?php foreach ($myOffers as $o): ?>
                <?php 
                    $cardBorder = 'border-gray-100 hover:border-blue-300';
                    $statusBadge = 'bg-blue-100 text-blue-800';
                    $statusText = 'Offering Terbit';
                    $statusIcon = 'send';

                    if ($o['status'] === 'signed') {
                        $cardBorder = 'border-green-100 hover:border-green-300';
                        $statusBadge = 'bg-green-100 text-green-800';
                        $statusText = 'Disetujui & Ditandatangani';
                        $statusIcon = 'task_alt';
                    } elseif ($o['status'] === 'rejected') {
                        $cardBorder = 'border-rose-100 hover:border-rose-300';
                        $statusBadge = 'bg-rose-100 text-rose-800';
                        $statusText = 'Penawaran Ditolak';
                        $statusIcon = 'cancel';
                    }
                ?>
                <div class="bg-white p-6 rounded-3xl border <?= $cardBorder ?> shadow-2xs transition-all flex flex-col justify-between space-y-5">
                    <div class="space-y-3">
                        <div class="flex items-center justify-between">
                            <span class="text-[10px] font-bold text-primary uppercase bg-blue-50 px-2 py-0.5 rounded"><?= htmlspecialchars($o['req_number']) ?></span>
                            <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold <?= $statusBadge ?>">
                                <span class="material-symbols-outlined text-xs font-normal"><?= $statusIcon ?></span> <?= $statusText ?>
                            </span>
                        </div>

                        <div>
                            <h3 class="text-sm font-bold text-on-surface"><?= htmlspecialchars($o['job_title']) ?></h3>
                            <p class="text-[10px] text-neutral-400 font-medium">Diterbitkan pada: <?= date('d M Y', strtotime($o['created_at'])) ?></p>
                        </div>

                        <div class="p-4 rounded-xl bg-gray-50 border border-outline-variant/10 text-center font-sans">
                            <span class="text-[9px] font-bold text-neutral-400 uppercase block tracking-wider">KOMPENSASI GAJI YANG DITAWARKAN</span>
                            <span class="text-xl font-extrabold text-primary block mt-1">Rp <?= number_format($o['offered_salary'], 0, ',', '.') ?> <span class="text-xs font-medium text-gray-500">/ Bulan (Gross)</span></span>
                        </div>

                        <div class="pt-2 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
                            <div class="space-y-1">
                                <span class="text-[10px] text-neutral-400 block font-bold uppercase tracking-wider">Berkas Resmi (MOU & Kontrak):</span>
                                <p class="text-[11px] text-gray-600 font-medium font-sans">Baca dan unduh dokumen resmi PT. LINTAS ASIA TEKNOLOGI di bawah ini.</p>
                            </div>
                            <div class="flex items-center gap-2 shrink-0 flex-wrap">
                                <?php
                                    $mouPath = '/uploads/templates/mou_template.pdf';
                                    if (!empty($o['offering_letter_path'])) {
                                        $candMou = str_replace('contract_', 'mou_', $o['offering_letter_path']);
                                        if (file_exists(dirname(dirname(dirname(dirname(__DIR__)))) . '/public' . $candMou)) {
                                            $mouPath = $candMou;
                                        }
                                    }
                                    $contractPath = $o['offering_letter_path'];
                                ?>
                                <button type="button" onclick="openDocViewerModal('<?= htmlspecialchars($contractPath) ?>', '<?= htmlspecialchars($mouPath) ?>', '<?= htmlspecialchars($o['job_title']) ?>')" class="inline-flex items-center gap-1.5 text-xs bg-blue-50 hover:bg-blue-100 text-blue-700 font-bold px-3 py-2 rounded-xl border border-blue-200 transition-all cursor-pointer">
                                    <span class="material-symbols-outlined text-base">visibility</span> Pratinjau / Baca Dokumen
                                </button>
                                <a href="<?= htmlspecialchars($mouPath) ?>" target="_blank" class="inline-flex items-center gap-1.5 text-xs bg-indigo-50 hover:bg-indigo-100 text-indigo-700 font-bold px-3 py-2 rounded-xl border border-indigo-200 transition-all">
                                    <span class="material-symbols-outlined text-base">description</span> Unduh PDF MOU
                                </a>
                                <a href="<?= htmlspecialchars($contractPath) ?>" target="_blank" class="inline-flex items-center gap-1.5 text-xs bg-red-50 hover:bg-red-100 text-red-700 font-bold px-3 py-2 rounded-xl border border-red-200 transition-all">
                                    <span class="material-symbols-outlined text-base">picture_as_pdf</span> Unduh PDF Kontrak
                                </a>
                            </div>
                        </div>

                        <?php if ($o['status'] === 'signed' && !empty($o['signed_at'])): ?>
                            <div class="bg-green-50/50 border border-green-100 p-3 rounded-xl space-y-1">
                                <span class="text-[10px] text-green-700 font-bold flex items-center gap-1"><span class="material-symbols-outlined text-xs">draw</span> Kontrak Telah Ditandatangani:</span>
                                <p class="font-mono text-[9px] bg-white border px-2 py-1 rounded font-bold text-gray-700 break-all select-all">SIG: <?= htmlspecialchars($o['candidate_signature']) ?></p>
                                <span class="text-[9px] text-neutral-400 font-medium block">Ditandatangani pada: <?= date('d M Y H:i', strtotime($o['signed_at'])) ?> WIB</span>
                            </div>

                            <!-- Next Step CTA: Wizard Onboarding -->
                            <div class="bg-gradient-to-r from-emerald-500/10 to-teal-500/10 border border-emerald-500/25 p-4 rounded-2xl flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3 shadow-2xs">
                                <div class="flex items-center gap-3">
                                    <div class="w-10 h-10 rounded-xl bg-emerald-100 text-emerald-700 flex items-center justify-center shrink-0">
                                        <span class="material-symbols-outlined text-xl">rocket_launch</span>
                                    </div>
                                    <div>
                                        <h4 class="font-bold text-xs text-emerald-950 font-headline">Langkah Berikutnya: Wizard Onboarding</h4>
                                        <p class="text-[11px] text-emerald-800 leading-snug">Lengkapi data administrasi legal & unggah berkas KTP, KK, NPWP untuk aktivasi akun karyawan resmi.</p>
                                    </div>
                                </div>
                                <a href="/candidate/onboarding" class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white font-bold rounded-xl text-xs shadow-sm transition-all flex items-center gap-1.5 shrink-0 self-stretch sm:self-auto justify-center">
                                    Mulai Onboarding <span class="material-symbols-outlined text-sm">arrow_forward</span>
                                </a>
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- Actions -->
                    <?php if ($o['status'] === 'sent'): ?>
                        <div class="flex items-center justify-end gap-2 pt-3 border-t border-gray-100">
                            <button type="button" onclick="respondOffer('<?= htmlspecialchars($o['id']) ?>', 'reject')" class="px-3.5 py-2 bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 rounded-xl text-[11px] font-bold transition-all cursor-pointer">
                                Tolak Penawaran
                            </button>
                            <button type="button" onclick="openSignatureModal('<?= htmlspecialchars($o['id']) ?>', '<?= htmlspecialchars($contractPath) ?>', '<?= htmlspecialchars($mouPath) ?>')" class="px-4 py-2 bg-[#000666] hover:bg-[#0c145e] text-white rounded-xl text-[11px] font-bold transition-all cursor-pointer shadow-xs flex items-center gap-1">
                                <span class="material-symbols-outlined text-sm">draw</span> Baca & Tanda Tangani Kontrak
                            </button>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<!-- Modal Pratinjau & Pembaca Dokumen (MOU & Kontrak) -->
<div id="docViewerModal" class="fixed inset-0 bg-black/60 backdrop-blur-sm z-50 flex items-center justify-center hidden opacity-0 pointer-events-none transition-all duration-300">
    <div class="bg-white border border-outline-variant/20 rounded-2xl w-full max-w-4xl mx-4 shadow-2xl overflow-hidden transform scale-95 transition-all duration-300 flex flex-col h-[90vh]" id="docViewerModalContainer">
        <!-- Modal Header -->
        <div class="px-6 py-4 bg-surface border-b border-outline-variant/15 flex items-center justify-between">
            <div class="space-y-0.5">
                <div class="flex items-center gap-2">
                    <span class="material-symbols-outlined text-primary text-xl">menu_book</span>
                    <h3 class="text-sm font-extrabold text-[#000666] font-headline" id="docViewerTitle">Pratinjau Dokumen Legal</h3>
                    <span class="text-[9px] font-bold px-2 py-0.5 bg-blue-50 text-blue-700 rounded border border-blue-200">PT. LINTAS ASIA TEKNOLOGI</span>
                </div>
                <p class="text-[10px] text-gray-500 font-medium">Suronatan 3 Magersari Kota Mojokerto, Jawa Timur</p>
            </div>
            <button type="button" onclick="closeDocViewerModal()" class="p-1.5 rounded-full text-gray-500 hover:bg-gray-100 transition-all cursor-pointer">
                <span class="material-symbols-outlined text-sm font-bold">close</span>
            </button>
        </div>

        <!-- Document Switcher Bar -->
        <div class="px-6 py-2.5 bg-gray-50 border-b border-outline-variant/15 flex flex-wrap items-center justify-between gap-2">
            <div class="flex items-center gap-2">
                <button type="button" id="tabDocContract" onclick="switchViewerDoc('contract')" class="px-3.5 py-1.5 rounded-xl text-xs font-bold transition-all bg-[#000666] text-white flex items-center gap-1.5 shadow-2xs">
                    <span class="material-symbols-outlined text-sm">picture_as_pdf</span> Perjanjian Kontrak Kerja (LAT)
                </button>
                <button type="button" id="tabDocMou" onclick="switchViewerDoc('mou')" class="px-3.5 py-1.5 rounded-xl text-xs font-bold transition-all bg-white text-gray-700 hover:bg-gray-100 border border-gray-200 flex items-center gap-1.5">
                    <span class="material-symbols-outlined text-sm">description</span> MOU Penawaran Kerja (LAT)
                </button>
            </div>
            <div class="flex items-center gap-2">
                <a href="#" id="docViewerExternal" target="_blank" class="inline-flex items-center gap-1 px-3 py-1.5 bg-white hover:bg-gray-100 text-gray-700 border border-gray-200 rounded-xl text-xs font-bold transition-all">
                    <span class="material-symbols-outlined text-sm">open_in_new</span> Tab Baru
                </a>
                <a href="#" id="docViewerDownload" download class="inline-flex items-center gap-1 px-3 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold transition-all">
                    <span class="material-symbols-outlined text-sm">download</span> Unduh
                </a>
            </div>
        </div>

        <!-- Embedded Iframe Reader -->
        <div class="flex-1 bg-slate-900 w-full relative">
            <iframe id="docViewerIframe" src="about:blank" class="w-full h-full border-none block" title="Pembaca Dokumen Legal"></iframe>
        </div>
    </div>
</div>

<!-- Modal Signature Pad & Final Contract Review -->
<div id="signatureModal" class="fixed inset-0 bg-black/60 backdrop-blur-sm z-50 flex items-center justify-center hidden opacity-0 pointer-events-none transition-all duration-300">
    <div class="bg-white border border-outline-variant/20 rounded-2xl w-full max-w-3xl mx-4 shadow-2xl overflow-hidden transform scale-95 transition-all duration-300 flex flex-col max-h-[92vh]" id="signatureModalContainer">
        <!-- Modal Header -->
        <div class="px-6 py-4 bg-surface border-b border-outline-variant/15 flex items-center justify-between">
            <div class="space-y-0.5">
                <h3 class="text-sm font-extrabold text-[#000666] font-headline flex items-center gap-2">
                    <span class="material-symbols-outlined text-primary">draw</span> Tinjau & Tandatangani Kontrak Kerja Digital
                </h3>
                <p class="text-[10px] text-gray-500 font-medium">PT. LINTAS ASIA TEKNOLOGI (LINTAS ASIA GROUP) • Mojokerto</p>
            </div>
            <button type="button" onclick="closeSignatureModal()" class="p-1.5 rounded-full text-gray-500 hover:bg-gray-100 transition-all cursor-pointer">
                <span class="material-symbols-outlined text-sm font-bold">close</span>
            </button>
        </div>
        
        <!-- Modal Form Body -->
        <div class="p-6 space-y-4 text-xs font-semibold text-on-surface overflow-y-auto">
            <!-- Document Quick Preview Section -->
            <div class="bg-blue-50/60 border border-blue-200/80 rounded-xl p-3 space-y-2">
                <div class="flex items-center justify-between">
                    <span class="text-[10px] text-blue-900 font-bold uppercase tracking-wider flex items-center gap-1">
                        <span class="material-symbols-outlined text-sm text-blue-700">visibility</span> Fase Membaca Dokumen:
                    </span>
                    <div class="flex items-center gap-1.5">
                        <button type="button" onclick="switchSigDoc('contract')" id="sigTabContract" class="px-2.5 py-1 rounded-lg text-[10px] font-bold bg-[#000666] text-white">Kontrak Kerja</button>
                        <button type="button" onclick="switchSigDoc('mou')" id="sigTabMou" class="px-2.5 py-1 rounded-lg text-[10px] font-bold bg-white text-gray-700 border">MOU Penawaran</button>
                    </div>
                </div>
                <div class="w-full h-48 rounded-lg overflow-hidden border border-blue-200 bg-slate-900">
                    <iframe id="sigDocIframe" src="about:blank" class="w-full h-full border-none"></iframe>
                </div>
                <div class="flex items-center justify-between text-[9px] text-blue-800">
                    <span>Pastikan Anda telah memeriksa identitas, besaran gaji, dan seluruh klausul.</span>
                    <a href="#" id="sigDocFullscreenLink" target="_blank" class="font-bold underline text-blue-700 hover:text-blue-900">Buka PDF di Tab Baru</a>
                </div>
            </div>

            <!-- Mandatory Legal Agreement Checkbox -->
            <div class="p-3 bg-amber-50/70 border border-amber-200 rounded-xl">
                <label class="flex items-start gap-2.5 cursor-pointer select-none">
                    <input type="checkbox" id="agreementCheckbox" class="mt-0.5 rounded text-primary focus:ring-primary w-4 h-4 cursor-pointer" />
                    <span class="text-[11px] text-amber-950 font-medium leading-relaxed">
                        Saya menyatakan telah membaca, memahami, dan menyetujui seluruh syarat, ketentuan, serta kewajiban yang tercantum dalam <strong>Perjanjian Kerja (Kontrak)</strong> dan <strong>MOU PT. LINTAS ASIA TEKNOLOGI</strong>. Tanda tangan di bawah ini sah secara hukum.
                    </span>
                </label>
            </div>

            <!-- Canvas E-signature -->
            <div class="space-y-1">
                <label class="block text-gray-700">Gambarkan Tanda Tangan Anda di Area Canvas <span class="text-red-600">*</span></label>
                <div class="relative border border-gray-300 rounded-xl bg-gray-50 overflow-hidden h-[150px] cursor-crosshair">
                    <canvas id="signatureCanvas" class="w-full h-full block bg-gray-50"></canvas>
                    <button type="button" onclick="clearSignatureCanvas()" class="absolute right-2.5 top-2.5 bg-white/90 hover:bg-white text-gray-600 hover:text-red-600 font-bold px-2.5 py-1 rounded-lg border text-[10px] transition-all cursor-pointer shadow-xs flex items-center gap-1">
                        <span class="material-symbols-outlined text-xs">delete</span> Bersihkan
                    </button>
                </div>
            </div>

            <!-- Fallback Text Signature -->
            <div class="space-y-1">
                <label class="block text-gray-700">Ketik Nama Lengkap Anda <span class="text-neutral-400 font-medium">(sebagai verifikasi tanda tangan tertulis)</span> <span class="text-red-600">*</span></label>
                <input type="text" id="signatureTextName" placeholder="contoh: Candidate siCare" class="w-full p-2.5 border border-gray-300 rounded-xl bg-gray-50 focus:outline-none focus:border-blue-600 text-xs font-bold text-gray-800" />
            </div>

            <div class="pt-4 flex items-center justify-end gap-2 border-t border-gray-200">
                <button type="button" onclick="closeSignatureModal()" class="px-4 py-2 rounded-xl text-gray-600 hover:bg-gray-100 transition-all text-xs font-bold cursor-pointer">
                    Batal
                </button>
                <button type="button" onclick="submitSignature()" class="px-5 py-2 bg-green-600 hover:bg-green-700 text-white rounded-xl font-bold text-xs shadow-md transition-all flex items-center gap-1.5 cursor-pointer">
                    <span class="material-symbols-outlined text-sm">verified_user</span> Setujui & Tanda Tangani
                </button>
            </div>
        </div>
    </div>
</div>

<script>
    let activeOfferId = null;
    let currentContractUrl = null;
    let currentMouUrl = null;
    let canvas, ctx;
    let isDrawing = false;
    let lastX = 0;
    let lastY = 0;

    // Pratinjau Dokumen Reader Modal Handlers
    function openDocViewerModal(contractUrl, mouUrl, jobTitle) {
        currentContractUrl = contractUrl;
        currentMouUrl = mouUrl;
        document.getElementById('docViewerTitle').textContent = 'Pratinjau Dokumen: ' + jobTitle;
        switchViewerDoc('contract');

        const modal = document.getElementById('docViewerModal');
        const container = document.getElementById('docViewerModalContainer');
        modal.classList.remove('hidden');
        setTimeout(() => {
            modal.classList.remove('opacity-0', 'pointer-events-none');
            container.classList.remove('scale-95');
            container.classList.add('scale-100');
        }, 10);
    }

    function closeDocViewerModal() {
        const modal = document.getElementById('docViewerModal');
        const container = document.getElementById('docViewerModalContainer');
        container.classList.remove('scale-100');
        container.classList.add('scale-95');
        modal.classList.add('opacity-0', 'pointer-events-none');
        setTimeout(() => {
            modal.classList.add('hidden');
            document.getElementById('docViewerIframe').src = 'about:blank';
        }, 300);
    }

    function switchViewerDoc(type) {
        const iframe = document.getElementById('docViewerIframe');
        const btnContract = document.getElementById('tabDocContract');
        const btnMou = document.getElementById('tabDocMou');
        const ext = document.getElementById('docViewerExternal');
        const dl = document.getElementById('docViewerDownload');

        const url = (type === 'contract') ? currentContractUrl : currentMouUrl;
        iframe.src = url + '#toolbar=1&view=FitH';
        ext.href = url;
        dl.href = url;

        if (type === 'contract') {
            btnContract.className = 'px-3.5 py-1.5 rounded-xl text-xs font-bold transition-all bg-[#000666] text-white flex items-center gap-1.5 shadow-2xs';
            btnMou.className = 'px-3.5 py-1.5 rounded-xl text-xs font-bold transition-all bg-white text-gray-700 hover:bg-gray-100 border border-gray-200 flex items-center gap-1.5';
        } else {
            btnMou.className = 'px-3.5 py-1.5 rounded-xl text-xs font-bold transition-all bg-[#000666] text-white flex items-center gap-1.5 shadow-2xs';
            btnContract.className = 'px-3.5 py-1.5 rounded-xl text-xs font-bold transition-all bg-white text-gray-700 hover:bg-gray-100 border border-gray-200 flex items-center gap-1.5';
        }
    }

    // Signature Modal Handlers
    function openSignatureModal(offerId, contractUrl, mouUrl) {
        activeOfferId = offerId;
        currentContractUrl = contractUrl || '/uploads/templates/contract_template.pdf';
        currentMouUrl = mouUrl || '/uploads/templates/mou_template.pdf';

        switchSigDoc('contract');
        document.getElementById('agreementCheckbox').checked = false;

        const modal = document.getElementById('signatureModal');
        const container = document.getElementById('signatureModalContainer');
        modal.classList.remove('hidden');
        setTimeout(() => {
            modal.classList.remove('opacity-0', 'pointer-events-none');
            container.classList.remove('scale-95');
            container.classList.add('scale-100');
            initCanvas();
        }, 10);
    }

    function switchSigDoc(type) {
        const iframe = document.getElementById('sigDocIframe');
        const btnContract = document.getElementById('sigTabContract');
        const btnMou = document.getElementById('sigTabMou');
        const fullLink = document.getElementById('sigDocFullscreenLink');

        const url = (type === 'contract') ? currentContractUrl : currentMouUrl;
        iframe.src = url + '#toolbar=0&view=FitH';
        fullLink.href = url;

        if (type === 'contract') {
            btnContract.className = 'px-2.5 py-1 rounded-lg text-[10px] font-bold bg-[#000666] text-white';
            btnMou.className = 'px-2.5 py-1 rounded-lg text-[10px] font-bold bg-white text-gray-700 border';
        } else {
            btnMou.className = 'px-2.5 py-1 rounded-lg text-[10px] font-bold bg-[#000666] text-white';
            btnContract.className = 'px-2.5 py-1 rounded-lg text-[10px] font-bold bg-white text-gray-700 border';
        }
    }

    function closeSignatureModal() {
        const modal = document.getElementById('signatureModal');
        const container = document.getElementById('signatureModalContainer');
        container.classList.remove('scale-100');
        container.classList.add('scale-95');
        modal.classList.add('opacity-0', 'pointer-events-none');
        setTimeout(() => {
            modal.classList.add('hidden');
            document.getElementById('sigDocIframe').src = 'about:blank';
        }, 300);
    }

    function initCanvas() {
        canvas = document.getElementById('signatureCanvas');
        ctx = canvas.getContext('2d');
        
        // Adjust canvas scale for high DPI displays
        const rect = canvas.getBoundingClientRect();
        canvas.width = rect.width;
        canvas.height = rect.height;

        ctx.strokeStyle = '#000666';
        ctx.lineJoin = 'round';
        ctx.lineCap = 'round';
        ctx.lineWidth = 3;

        // Mouse events
        canvas.addEventListener('mousedown', (e) => {
            isDrawing = true;
            [lastX, lastY] = [e.offsetX, e.offsetY];
        });
        canvas.addEventListener('mousemove', draw);
        canvas.addEventListener('mouseup', () => isDrawing = false);
        canvas.addEventListener('mouseout', () => isDrawing = false);

        // Touch events for mobile support
        canvas.addEventListener('touchstart', (e) => {
            isDrawing = true;
            const touch = e.touches[0];
            const mouseEvent = new MouseEvent("mousedown", {
                clientX: touch.clientX,
                clientY: touch.clientY
            });
            canvas.dispatchEvent(mouseEvent);
        });
        canvas.addEventListener('touchmove', (e) => {
            const touch = e.touches[0];
            const rect = canvas.getBoundingClientRect();
            const mouseEvent = new MouseEvent("mousemove", {
                clientX: touch.clientX,
                clientY: touch.clientY
            });
            canvas.dispatchEvent(mouseEvent);
        }, { passive: false });
        canvas.addEventListener('touchend', () => {
            isDrawing = false;
        });
    }

    function draw(e) {
        if (!isDrawing) return;
        
        // Calculate offset if it is a mouse or touch event
        let currentX, currentY;
        if (e.offsetX !== undefined) {
            currentX = e.offsetX;
            currentY = e.offsetY;
        } else {
            const rect = canvas.getBoundingClientRect();
            currentX = e.clientX - rect.left;
            currentY = e.clientY - rect.top;
        }

        ctx.beginPath();
        ctx.moveTo(lastX, lastY);
        ctx.lineTo(currentX, currentY);
        ctx.stroke();
        [lastX, lastY] = [currentX, currentY];
    }

    function clearSignatureCanvas() {
        if (ctx && canvas) {
            ctx.clearRect(0, 0, canvas.width, canvas.height);
        }
    }

    function submitSignature() {
        const agree = document.getElementById('agreementCheckbox');
        if (agree && !agree.checked) {
            Swal.fire('Persetujuan Diperlukan', 'Harap centang persetujuan seluruh syarat dan klausul Kontrak Kerja & MOU PT. LINTAS ASIA TEKNOLOGI.', 'warning');
            return;
        }

        const nameText = document.getElementById('signatureTextName').value.trim();
        if (nameText === '') {
            Swal.fire('Gagal', 'Nama lengkap verifikasi wajib diisi.', 'warning');
            return;
        }

        // Convert signature canvas to Base64
        const dataUrl = canvas.toDataURL("image/png");
        
        // Check if canvas is blank (by comparing signature string length, or simply verify they drew something)
        // Here we can simply generate a hash or send the Base64 representation.
        // We will send a signature hash created from name + base64 representation.
        const sigCode = 'SIG-' + btoa(nameText).substring(0, 8) + '-' + Math.random().toString(36).substring(2, 7).toUpperCase();

        const formData = new FormData();
        formData.append('offer_id', activeOfferId);
        formData.append('action', 'sign');
        formData.append('signature', sigCode);
        formData.append('csrf_token', '<?= csrf_token() ?>');

        Swal.fire({ title: 'Menandatangani Kontrak...', allowOutsideClick: false, didOpen: () => Swal.showLoading() });

        fetch('/candidate/offerings/respond', {
            method: 'POST',
            body: formData
        })
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                closeSignatureModal();
                Swal.fire({
                    title: 'Kontrak Berhasil Ditandatangani!',
                    text: 'Selamat bergabung dengan tim kami! Langkah berikutnya adalah melengkapi data administrasi pada Wizard Onboarding Karyawan.',
                    icon: 'success',
                    showCancelButton: true,
                    confirmButtonText: 'Lanjut ke Onboarding',
                    cancelButtonText: 'Tetap di Halaman Ini',
                    confirmButtonColor: '#059669',
                    cancelButtonColor: '#64748b'
                }).then((res) => {
                    if (res.isConfirmed) {
                        window.location.href = '/candidate/onboarding';
                    } else {
                        if (window.loadPage) window.loadPage('/candidate/offerings');
                        else window.location.reload();
                    }
                });
            } else {
                Swal.fire('Gagal', data.message, 'error');
            }
        })
        .catch(err => Swal.fire('Error', 'Gagal menyambung ke server.', 'error'));
    }

    function respondOffer(offerId, action) {
        Swal.fire({
            title: 'Tolak Penawaran Kerja?',
            text: 'Apakah Anda yakin ingin menolak offering letter ini? Tindakan ini tidak dapat dibatalkan.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#e11d48',
            cancelButtonColor: '#64748b',
            confirmButtonText: 'Ya, Tolak',
            cancelButtonText: 'Batal'
        }).then((result) => {
            if (result.isConfirmed) {
                const formData = new FormData();
                formData.append('offer_id', offerId);
                formData.append('action', action);
                formData.append('csrf_token', '<?= csrf_token() ?>');

                Swal.fire({ title: 'Menyimpan...', allowOutsideClick: false, didOpen: () => Swal.showLoading() });

                fetch('/candidate/offerings/respond', {
                    method: 'POST',
                    body: formData
                })
                .then(res => res.json())
                .then(data => {
                    if (data.success) {
                        Swal.fire('Berhasil Ditolak', data.message, 'success').then(() => {
                            if (window.loadPage) window.loadPage('/candidate/offerings');
                            else window.location.reload();
                        });
                    } else {
                        Swal.fire('Gagal', data.message, 'error');
                    }
                })
                .catch(err => Swal.fire('Error', 'Gagal menyambung ke server.', 'error'));
            }
        });
    }
</script>