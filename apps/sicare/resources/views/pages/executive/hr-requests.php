<?php
/**
 * Executive Portal — Read-Only Overview of Leaves & Reimbursements
 * Location: /resources/views/pages/executive/hr-requests.php
 */
use App\Services\ViewHelper;

$hrData = ViewHelper::getExecutiveHrRequestsData();
$leaves = $hrData['leaves'] ?? [];
$reimbursements = $hrData['reimbursements'] ?? [];
$summary = $hrData['summary'] ?? [];
?>

<div class="space-y-6">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
        <div class="space-y-1">
            <div class="flex items-center gap-2">
                <h1 class="font-headline text-3xl font-extrabold text-primary tracking-tight">Ringkasan Cuti &amp; Reimbursement</h1>
                <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-blue-50 text-blue-700 border border-blue-200">
                    <span class="material-symbols-outlined text-xs">visibility</span> Read-Only Eksekutif
                </span>
            </div>
            <p class="text-on-surface-variant font-medium text-sm">Pantauan real-time pengajuan cuti/izin karyawan dan klaim reimbursement lintas departemen.</p>
        </div>
    </div>

    <!-- KPI Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-surface-container-lowest border border-outline-variant/15 rounded-2xl p-5 shadow-sm">
            <p class="text-[11px] font-bold text-on-surface-variant uppercase tracking-wider">Cuti Menunggu Persetujuan</p>
            <h3 class="text-2xl font-black text-amber-600 mt-1"><?= (int)($summary['leave_pending'] ?? 0) ?></h3>
        </div>
        <div class="bg-surface-container-lowest border border-outline-variant/15 rounded-2xl p-5 shadow-sm">
            <p class="text-[11px] font-bold text-on-surface-variant uppercase tracking-wider">Cuti Disetujui</p>
            <h3 class="text-2xl font-black text-emerald-600 mt-1"><?= (int)($summary['leave_approved'] ?? 0) ?></h3>
        </div>
        <div class="bg-surface-container-lowest border border-outline-variant/15 rounded-2xl p-5 shadow-sm">
            <p class="text-[11px] font-bold text-on-surface-variant uppercase tracking-wider">Reimbursement Pending</p>
            <h3 class="text-2xl font-black text-amber-600 mt-1"><?= (int)($summary['reimb_pending'] ?? 0) ?></h3>
            <p class="text-xs text-on-surface-variant mt-0.5">Rp <?= number_format((float)($summary['reimb_pending_amount'] ?? 0), 0, ',', '.') ?></p>
        </div>
        <div class="bg-surface-container-lowest border border-outline-variant/15 rounded-2xl p-5 shadow-sm">
            <p class="text-[11px] font-bold text-on-surface-variant uppercase tracking-wider">Reimbursement Disetujui / Dibayar</p>
            <h3 class="text-lg font-black text-primary mt-1">Rp <?= number_format((float)($summary['reimb_approved_amount'] ?? 0), 0, ',', '.') ?></h3>
        </div>
    </div>

    <!-- Leaves Table -->
    <div class="bg-surface-container-lowest border border-outline-variant/15 rounded-2xl shadow-sm overflow-hidden">
        <div class="px-6 py-4 border-b border-outline-variant/15 flex items-center justify-between">
            <h2 class="text-base font-extrabold text-on-surface flex items-center gap-2">
                <span class="material-symbols-outlined text-primary">event_busy</span>
                Pengajuan Cuti &amp; Izin Terbaru
            </h2>
            <span class="text-xs font-semibold text-on-surface-variant"><?= count($leaves) ?> data terbaru</span>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="bg-surface-container-low border-b border-outline-variant/15 text-[10px] font-bold uppercase tracking-wider text-on-surface-variant">
                        <th class="py-3 px-6">Karyawan</th>
                        <th class="py-3 px-6">Departemen</th>
                        <th class="py-3 px-6">Jenis</th>
                        <th class="py-3 px-6">Tanggal</th>
                        <th class="py-3 px-6">Alasan</th>
                        <th class="py-3 px-6 text-center">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-outline-variant/10 text-xs">
                    <?php if (empty($leaves)): ?>
                    <tr><td colspan="6" class="py-8 text-center text-on-surface-variant">Belum ada data pengajuan cuti.</td></tr>
                    <?php else: foreach ($leaves as $lv): ?>
                    <tr class="hover:bg-surface-container-low/40">
                        <td class="py-3 px-6 font-bold text-on-surface">
                            <?= htmlspecialchars((string)($lv['employee_name'] ?? '-'), ENT_QUOTES, 'UTF-8') ?>
                            <div class="text-[10px] text-on-surface-variant font-mono"><?= htmlspecialchars((string)($lv['nik'] ?? '-'), ENT_QUOTES, 'UTF-8') ?></div>
                        </td>
                        <td class="py-3 px-6 text-on-surface-variant"><?= htmlspecialchars((string)($lv['department_name'] ?? 'Umum'), ENT_QUOTES, 'UTF-8') ?></td>
                        <td class="py-3 px-6 font-semibold"><?= htmlspecialchars((string)($lv['leave_type'] ?? '-'), ENT_QUOTES, 'UTF-8') ?></td>
                        <td class="py-3 px-6 font-mono"><?= htmlspecialchars((string)($lv['start_date'] ?? ''), ENT_QUOTES, 'UTF-8') ?> s/d <?= htmlspecialchars((string)($lv['end_date'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                        <td class="py-3 px-6 max-w-xs truncate"><?= htmlspecialchars((string)($lv['reason'] ?? '-'), ENT_QUOTES, 'UTF-8') ?></td>
                        <td class="py-3 px-6 text-center">
                            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase bg-primary/10 text-primary">
                                <?= htmlspecialchars((string)($lv['status'] ?? 'pending'), ENT_QUOTES, 'UTF-8') ?>
                            </span>
                        </td>
                    </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Reimbursements Table -->
    <div class="bg-surface-container-lowest border border-outline-variant/15 rounded-2xl shadow-sm overflow-hidden">
        <div class="px-6 py-4 border-b border-outline-variant/15 flex items-center justify-between">
            <h2 class="text-base font-extrabold text-on-surface flex items-center gap-2">
                <span class="material-symbols-outlined text-primary">receipt_long</span>
                Klaim Reimbursement Terbaru
            </h2>
            <span class="text-xs font-semibold text-on-surface-variant"><?= count($reimbursements) ?> data terbaru</span>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="bg-surface-container-low border-b border-outline-variant/15 text-[10px] font-bold uppercase tracking-wider text-on-surface-variant">
                        <th class="py-3 px-6">Karyawan</th>
                        <th class="py-3 px-6">Departemen</th>
                        <th class="py-3 px-6">Kategori</th>
                        <th class="py-3 px-6 text-right">Nominal</th>
                        <th class="py-3 px-6">Keterangan</th>
                        <th class="py-3 px-6 text-center">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-outline-variant/10 text-xs">
                    <?php if (empty($reimbursements)): ?>
                    <tr><td colspan="6" class="py-8 text-center text-on-surface-variant">Belum ada data klaim reimbursement.</td></tr>
                    <?php else: foreach ($reimbursements as $rb): ?>
                    <tr class="hover:bg-surface-container-low/40">
                        <td class="py-3 px-6 font-bold text-on-surface">
                            <?= htmlspecialchars((string)($rb['employee_name'] ?? '-'), ENT_QUOTES, 'UTF-8') ?>
                            <div class="text-[10px] text-on-surface-variant font-mono"><?= htmlspecialchars((string)($rb['nik'] ?? '-'), ENT_QUOTES, 'UTF-8') ?></div>
                        </td>
                        <td class="py-3 px-6 text-on-surface-variant"><?= htmlspecialchars((string)($rb['department_name'] ?? 'Umum'), ENT_QUOTES, 'UTF-8') ?></td>
                        <td class="py-3 px-6 font-semibold"><?= htmlspecialchars((string)($rb['category'] ?? '-'), ENT_QUOTES, 'UTF-8') ?></td>
                        <td class="py-3 px-6 text-right font-mono font-bold text-primary">Rp <?= number_format((float)($rb['amount'] ?? 0), 0, ',', '.') ?></td>
                        <td class="py-3 px-6 max-w-xs truncate"><?= htmlspecialchars((string)($rb['description'] ?? '-'), ENT_QUOTES, 'UTF-8') ?></td>
                        <td class="py-3 px-6 text-center">
                            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase bg-primary/10 text-primary">
                                <?= htmlspecialchars((string)($rb['status'] ?? 'pending'), ENT_QUOTES, 'UTF-8') ?>
                            </span>
                        </td>
                    </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
