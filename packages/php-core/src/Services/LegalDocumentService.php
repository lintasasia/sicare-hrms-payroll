<?php

namespace App\Services;

use Dompdf\Dompdf;
use Dompdf\Options;
use PDO;
use Throwable;

/**
 * LegalDocumentService — Dynamic Web-to-PDF Generator for Employment Contracts & MOUs.
 */
class LegalDocumentService {
    public const AVAILABLE_PLACEHOLDERS = [
        '{{candidate_name}}'   => 'Nama Lengkap Kandidat',
        '{{candidate_email}}'  => 'Email Kandidat',
        '{{candidate_phone}}'  => 'No. Telepon Kandidat',
        '{{job_title}}'        => 'Jabatan / Posisi',
        '{{department_name}}'  => 'Nama Departemen',
        '{{offered_salary}}'   => 'Gaji Bulanan (Format Rp)',
        '{{start_date}}'       => 'Tanggal Mulai Kerja',
        '{{end_date}}'         => 'Tanggal Berakhir Kontrak',
        '{{probation_months}}' => 'Masa Percobaan (Bulan)',
        '{{work_location}}'    => 'Lokasi / Mode Kerja',
        '{{contract_number}}'  => 'Nomor Surat / Kontrak Resmi',
        '{{company_name}}'     => 'Nama Badan Hukum Perusahaan',
        '{{company_address}}'  => 'Alamat Perusahaan',
        '{{jurisdiction_city}}'=> 'Domisili Yurisdiksi Hukum',
        '{{issued_date}}'      => 'Tanggal Terbit Dokumen',
        '{{hr_director_name}}' => 'Nama Penandatangan Perusahaan',
        '{{hr_director_title}}'=> 'Jabatan Penandatangan Perusahaan',
    ];

    public static function generateUuid(): string {
        return sprintf(
            '%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
            mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0xffff),
            mt_rand(0, 0x0fff) | 0x4000, mt_rand(0, 0x3fff) | 0x8000,
            mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0xffff)
        );
    }

    /**
     * Seed default legal templates and Indonesian employment clauses if empty.
     */
    public static function ensureDefaultSeeds(PDO $db): void {
        try {
            $count = (int)$db->query("SELECT COUNT(*) FROM `legal_document_templates`")->fetchColumn();
            if ($count > 0) {
                return;
            }

            $templates = [
                [
                    'code' => 'contract_pkwt',
                    'name' => 'Kontrak Kerja Waktu Tertentu (PKWT)',
                    'doc_category' => 'contract',
                    'header_title' => 'PERJANJIAN KERJA WAKTU TERTENTU (PKWT)',
                    'opening_text' => 'Pada hari ini {{issued_date}}, bertempat di {{company_address}}, telah dibuat dan disepakati Perjanjian Kerja Waktu Tertentu antara {{company_name}} (selanjutnya disebut PIHAK PERTAMA) dengan {{candidate_name}} (selanjutnya disebut PIHAK KEDUA) untuk posisi {{job_title}} pada departemen {{department_name}}.',
                    'closing_text' => 'Demikian Perjanjian Kerja ini dibuat dalam rangkap 2 (dua) bermeterai cukup, ditandatangani secara sadar tanpa paksaan, dan apabila timbul perselisihan akan diselesaikan secara musyawarah atau melalui {{jurisdiction_city}}.',
                    'numbering_prefix' => 'LAT/EmploymentAgreement',
                    'is_default_master' => 1,
                    'clauses' => [
                        ['Ruang Lingkup Pekerjaan & Penempatan', 'PIHAK KEDUA diterima bekerja sebagai {{job_title}} di departemen {{department_name}} dengan lokasi/mode kerja {{work_location}} dan wajib menjalankan tugas sesuai SOP serta arahan atasan.', 1],
                        ['Jangka Waktu Perjanjian', 'Perjanjian kerja ini berlaku terhitung sejak tanggal {{start_date}} sampai dengan tanggal {{end_date}}, dengan masa evaluasi awal selama {{probation_months}} bulan.', 1],
                        ['Kompensasi & Tunjangan', 'PIHAK PERTAMA memberikan gaji pokok/bruto sebesar {{offered_salary}} per bulan yang dibayarkan sesuai siklus penggajian perusahaan serta dipotong kewajiban BPJS & PPh21 sesuai regulasi.', 1],
                        ['Jam Kerja & Kedisiplinan', 'PIHAK KEDUA wajib mematuhi jadwal kerja operasional perusahaan, melakukan presensi masuk dan pulang melalui sistem siCare, serta menjaga etika profesional.', 1],
                        ['Kerahasiaan & Kekayaan Intelektual', 'PIHAK KEDUA wajib menjaga kerahasiaan data perusahaan, klien, kode sumber, serta seluruh hasil karya selama bekerja menjadi hak milik eksklusif {{company_name}}.', 1],
                        ['Fasilitas Kerja & Benefit Tambahan', 'Perusahaan menyediakan akses perangkat lunak operasional, klaim reimbursement sesuai plafon departemen, dan hak cuti sesuai ketentuan perusahaan.', 0],
                    ],
                ],
                [
                    'code' => 'mou_offer',
                    'name' => 'Template MOU Penawaran Kerja (Offering Letter)',
                    'doc_category' => 'mou',
                    'header_title' => 'MEMORANDUM OF UNDERSTANDING (OFFERING LETTER)',
                    'opening_text' => 'Kepada Yth. {{candidate_name}} ({{candidate_email}}), bersama surat penawaran resmi ini {{company_name}} menyampaikan penawaran bergabung untuk posisi {{job_title}} di departemen {{department_name}} dengan rincian ketentuan berikut.',
                    'closing_text' => 'Penawaran ini berlaku selama 7 (tujuh) hari kalender sejak {{issued_date}}. Dengan menandatangani dokumen ini, kandidat menyatakan bersedia melanjutkan ke tahap onboarding resmi.',
                    'numbering_prefix' => 'LAT/OfferingMOU',
                    'is_default_master' => 1,
                    'clauses' => [
                        ['Posisi & Tanggal Bergabung', 'Kandidat ditawarkan posisi {{job_title}} (Departemen {{department_name}}) dengan target tanggal mulai bergabung pada {{start_date}} dan lokasi kerja {{work_location}}.', 1],
                        ['Paket Remunerasi', 'Kompensasi bulanan (gross) yang ditawarkan adalah sebesar {{offered_salary}} per bulan, termasuk perlindungan BPJS Ketenagakerjaan dan BPJS Kesehatan setelah aktif bekerja.', 1],
                        ['Masa Percobaan / Evaluasi', 'Kandidat akan menjalani masa evaluasi kinerja selama {{probation_months}} bulan sejak tanggal mulai bergabung.', 1],
                        ['Syarat Kelengkapan Onboarding', 'Kandidat wajib melengkapi dokumen KTP, NPWP, ijazah/sertifikat, dan rekening bank melalui portal onboarding siCare sebelum hari pertama bekerja.', 1],
                    ],
                ],
                [
                    'code' => 'contract_pkwtt',
                    'name' => 'Kontrak Kerja Karyawan Tetap (PKWTT)',
                    'doc_category' => 'contract',
                    'header_title' => 'PERJANJIAN KERJA WAKTU TIDAK TERTENTU (PKWTT)',
                    'opening_text' => 'Pada hari ini {{issued_date}}, {{company_name}} mengangkat {{candidate_name}} sebagai Karyawan Tetap untuk jabatan {{job_title}} pada departemen {{department_name}}.',
                    'closing_text' => 'Surat perjanjian karyawan tetap ini mengikat kedua belah pihak dan tunduk pada Peraturan Perusahaan serta hukum ketenagakerjaan Republik Indonesia di wilayah {{jurisdiction_city}}.',
                    'numbering_prefix' => 'LAT/PKWTT',
                    'is_default_master' => 0,
                    'clauses' => [
                        ['Status Pengangkatan & Jabatan', 'PIHAK KEDUA diangkat sebagai karyawan tetap untuk posisi {{job_title}} pada departemen {{department_name}} mulai tanggal {{start_date}} di {{work_location}}.', 1],
                        ['Masa Percobaan (Probation)', 'Sebelum pengangkatan penuh, berlaku masa percobaan selama {{probation_months}} bulan sesuai Undang-Undang Ketenagakerjaan.', 1],
                        ['Remunerasi & Kesejahteraan', 'PIHAK KEDUA berhak atas gaji bulanan sebesar {{offered_salary}}, tunjangan jabatan/operasional sesuai kebijakan HR, BPJS, serta THR proporsional.', 1],
                        ['Kerahasiaan & Konflik Kepentingan', 'PIHAK KEDUA dilarang membocorkan informasi rahasia perusahaan atau bekerja pada kompetitor selama terikat hubungan kerja dengan {{company_name}}.', 1],
                    ],
                ],
                [
                    'code' => 'contract_intern',
                    'name' => 'Perjanjian Program Magang (Internship)',
                    'doc_category' => 'contract',
                    'header_title' => 'PERJANJIAN PEMAGANGAN / INTERNSHIP',
                    'opening_text' => 'Pada tanggal {{issued_date}}, {{company_name}} menerima {{candidate_name}} sebagai Peserta Program Magang pada posisi {{job_title}} di departemen {{department_name}}.',
                    'closing_text' => 'Perjanjian pemagangan ini berlaku hingga periode berakhir dan dapat dievaluasi untuk rekrutmen penuh waktu berdasarkan kinerja peserta.',
                    'numbering_prefix' => 'LAT/Internship',
                    'is_default_master' => 0,
                    'clauses' => [
                        ['Periode & Lokasi Pemagangan', 'Program magang dilaksanakan mulai {{start_date}} sampai {{end_date}} dengan sistem kerja {{work_location}} di bawah bimbingan mentor departemen {{department_name}}.', 1],
                        ['Uang Saku / Tunjangan Magang', 'Peserta berhak menerima uang saku/kompensasi bulanan sebesar {{offered_salary}} yang dibayarkan setiap akhir siklus payroll.', 1],
                        ['Tata Tertib & Hak Kekayaan Intelektual', 'Peserta wajib menjaga etika kerja, absensi di sistem siCare, dan seluruh hasil pekerjaan selama magang menjadi milik {{company_name}}.', 1],
                    ],
                ],
            ];

            $stmtTpl = $db->prepare("
                INSERT INTO `legal_document_templates`
                (id, code, name, doc_category, header_title, opening_text, closing_text, numbering_prefix, is_default_master, is_active)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1)
            ");
            $stmtClause = $db->prepare("
                INSERT INTO `legal_document_clauses`
                (id, template_id, clause_order, title, body, is_required, is_active)
                VALUES (?, ?, ?, ?, ?, ?, 1)
            ");

            foreach ($templates as $tpl) {
                $tplId = self::generateUuid();
                $stmtTpl->execute([
                    $tplId,
                    $tpl['code'],
                    $tpl['name'],
                    $tpl['doc_category'],
                    $tpl['header_title'],
                    $tpl['opening_text'],
                    $tpl['closing_text'],
                    $tpl['numbering_prefix'],
                    $tpl['is_default_master'],
                ]);
                foreach ($tpl['clauses'] as $idx => $cl) {
                    $stmtClause->execute([
                        self::generateUuid(),
                        $tplId,
                        $idx + 1,
                        $cl[0],
                        $cl[1],
                        $cl[2],
                    ]);
                }
            }
        } catch (Throwable $e) {
            error_log('LegalDocumentService::ensureDefaultSeeds warning: ' . $e->getMessage());
        }
    }

    public static function getTemplatesWithClauses(PDO $db, bool $activeOnly = false): array {
        $whereTpl = $activeOnly ? "WHERE is_active = 1" : "";
        $templates = $db->query("
            SELECT * FROM `legal_document_templates`
            {$whereTpl}
            ORDER BY is_default_master DESC, doc_category ASC, name ASC
        ")->fetchAll(PDO::FETCH_ASSOC);

        if (empty($templates)) {
            return [];
        }

        $whereClause = $activeOnly ? "WHERE is_active = 1" : "";
        $clauses = $db->query("
            SELECT * FROM `legal_document_clauses`
            {$whereClause}
            ORDER BY clause_order ASC, created_at ASC
        ")->fetchAll(PDO::FETCH_ASSOC);

        $byTpl = [];
        foreach ($clauses as $c) {
            $byTpl[$c['template_id']][] = $c;
        }
        foreach ($templates as &$t) {
            $t['clauses'] = $byTpl[$t['id']] ?? [];
        }
        unset($t);

        return $templates;
    }

    public static function getCompanyContext(PDO $db): array {
        $settings = ViewHelper::getAllSettings();
        $companyName = ($settings['app_company_name'] ?? '') ?: 'PT. LINTAS ASIA TEKNOLOGI';
        $companyAddress = ($settings['app_company_address'] ?? '') ?: 'Suronatan 3 Magersari Kota Mojokerto, Jawa Timur';
        $jurisdiction = ($settings['app_legal_jurisdiction'] ?? '') ?: 'Pengadilan Negeri Mojokerto';

        $hrName = 'HR Operations Director';
        $hrTitle = 'Human Resources Department';
        try {
            $hr = $db->query("
                SELECT u.first_name, u.last_name, u.job_title
                FROM users u
                LEFT JOIN departments d ON u.department_id = d.id
                WHERE u.role IN ('hiring_manager', 'hr_ops')
                  AND (d.name LIKE '%Human Resources%' OR d.name LIKE '%HR%' OR u.role = 'hr_ops')
                  AND COALESCE(u.is_deleted, 0) = 0
                ORDER BY FIELD(u.role, 'hiring_manager', 'hr_ops')
                LIMIT 1
            ")->fetch(PDO::FETCH_ASSOC);
            if ($hr) {
                $hrName = trim(($hr['first_name'] ?? '') . ' ' . ($hr['last_name'] ?? '')) ?: $hrName;
                $hrTitle = ($hr['job_title'] ?? '') ?: $hrTitle;
            }
        } catch (Throwable $e) {
            // fallback
        }

        return [
            'company_name'      => $companyName,
            'company_address'   => $companyAddress,
            'jurisdiction_city' => $jurisdiction,
            'hr_director_name'  => $hrName,
            'hr_director_title' => $hrTitle,
        ];
    }

    private static function interpolate(string $text, array $vars): string {
        $replacements = [];
        foreach ($vars as $k => $v) {
            $replacements['{{' . $k . '}}'] = htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
        }
        $escapedText = htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
        $replaced = strtr($escapedText, $replacements);
        return nl2br($replaced, false);
    }

    public static function renderTemplateHtml(
        array $template,
        array $clauses,
        array $variables,
        array $overrides = [],
        string $extraPoint = ''
    ): string {
        $headerTitle = htmlspecialchars((string)($template['header_title'] ?? 'DOKUMEN LEGAL'), ENT_QUOTES, 'UTF-8');
        $docNumber   = htmlspecialchars((string)($variables['contract_number'] ?? ($template['numbering_prefix'] ?? 'LAT/DOC') . '/SAMPLE'), ENT_QUOTES, 'UTF-8');
        $companyName = htmlspecialchars((string)($variables['company_name'] ?? 'PT. LINTAS ASIA TEKNOLOGI'), ENT_QUOTES, 'UTF-8');
        $companyAddr = htmlspecialchars((string)($variables['company_address'] ?? ''), ENT_QUOTES, 'UTF-8');
        $candName    = htmlspecialchars((string)($variables['candidate_name'] ?? ''), ENT_QUOTES, 'UTF-8');
        $jobTitle    = htmlspecialchars((string)($variables['job_title'] ?? ''), ENT_QUOTES, 'UTF-8');
        $deptName    = htmlspecialchars((string)($variables['department_name'] ?? ''), ENT_QUOTES, 'UTF-8');
        $workLoc     = htmlspecialchars((string)($variables['work_location'] ?? ''), ENT_QUOTES, 'UTF-8');
        $salaryStr   = htmlspecialchars((string)($variables['offered_salary'] ?? ''), ENT_QUOTES, 'UTF-8');
        $startDate   = htmlspecialchars((string)($variables['start_date'] ?? ''), ENT_QUOTES, 'UTF-8');
        $probMonths  = htmlspecialchars((string)($variables['probation_months'] ?? '3'), ENT_QUOTES, 'UTF-8');
        $hrName      = htmlspecialchars((string)($variables['hr_director_name'] ?? 'HR Operations'), ENT_QUOTES, 'UTF-8');
        $hrTitle     = htmlspecialchars((string)($variables['hr_director_title'] ?? 'Human Resources'), ENT_QUOTES, 'UTF-8');
        $issuedDate  = htmlspecialchars((string)($variables['issued_date'] ?? date('d F Y')), ENT_QUOTES, 'UTF-8');

        $openingHtml = self::interpolate((string)($template['opening_text'] ?? ''), $variables);
        $closingHtml = self::interpolate((string)($template['closing_text'] ?? ''), $variables);

        $clausesHtml = '';
        $num = 1;
        foreach ($clauses as $cl) {
            $cid = (string)($cl['id'] ?? '');
            $title = htmlspecialchars((string)($cl['title'] ?? ''), ENT_QUOTES, 'UTF-8');
            $rawBody = isset($overrides[$cid]) && trim((string)$overrides[$cid]) !== ''
                ? (string)$overrides[$cid]
                : (string)($cl['body'] ?? '');
            $bodyHtml = self::interpolate($rawBody, $variables);

            $clausesHtml .= "
            <div class='clause'>
                <div class='clause-title'>PASAL {$num} — {$title}</div>
                <div class='clause-body'>{$bodyHtml}</div>
            </div>";
            $num++;
        }

        if (trim($extraPoint) !== '') {
            $extraHtml = self::interpolate(trim($extraPoint), $variables);
            $clausesHtml .= "
            <div class='clause'>
                <div class='clause-title'>PASAL {$num} — KETENTUAN KHUSUS POSISI</div>
                <div class='clause-body'>{$extraHtml}</div>
            </div>";
        }

        return <<<HTML
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<style>
    @page { margin: 20mm 18mm 20mm 18mm; }
    body { font-family: DejaVu Sans, Arial, sans-serif; font-size: 10.5pt; color: #1e293b; line-height: 1.55; }
    .kop { border-bottom: 2.5px solid #000666; padding-bottom: 10px; margin-bottom: 18px; }
    .kop-title { font-size: 14pt; font-weight: bold; color: #000666; letter-spacing: 0.4px; }
    .kop-sub { font-size: 8.5pt; color: #475569; margin-top: 2px; }
    .doc-heading { text-align: center; margin-bottom: 16px; }
    .doc-heading h1 { font-size: 13pt; margin: 0; color: #0f172a; text-decoration: underline; }
    .doc-heading .doc-no { font-size: 9.5pt; color: #334155; margin-top: 4px; font-weight: bold; }
    .opening, .closing { text-align: justify; margin-bottom: 14px; }
    .summary-box { width: 100%; border-collapse: collapse; margin-bottom: 16px; font-size: 9.5pt; }
    .summary-box td { border: 1px solid #cbd5e1; padding: 6px 9px; }
    .summary-box td.lbl { background: #f8fafc; width: 28%; font-weight: bold; color: #334155; }
    .clause { margin-bottom: 12px; page-break-inside: avoid; }
    .clause-title { font-weight: bold; font-size: 10pt; color: #000666; margin-bottom: 3px; }
    .clause-body { text-align: justify; }
    .signatures { width: 100%; margin-top: 28px; border-collapse: collapse; page-break-inside: avoid; }
    .signatures td { width: 50%; text-align: center; vertical-align: top; padding: 8px; }
    .sig-space { height: 58px; }
    .sig-name { font-weight: bold; text-decoration: underline; color: #0f172a; }
    .sig-role { font-size: 9pt; color: #475569; }
</style>
</head>
<body>
    <div class="kop">
        <div class="kop-title">{$companyName}</div>
        <div class="kop-sub">{$companyAddr}</div>
    </div>

    <div class="doc-heading">
        <h1>{$headerTitle}</h1>
        <div class="doc-no">Nomor: {$docNumber}</div>
    </div>

    <div class="opening">{$openingHtml}</div>

    <table class="summary-box">
        <tr>
            <td class="lbl">Nama Kandidat / Pihak II</td>
            <td>{$candName}</td>
            <td class="lbl">Jabatan / Posisi</td>
            <td>{$jobTitle}</td>
        </tr>
        <tr>
            <td class="lbl">Departemen</td>
            <td>{$deptName}</td>
            <td class="lbl">Lokasi / Mode Kerja</td>
            <td>{$workLoc}</td>
        </tr>
        <tr>
            <td class="lbl">Kompensasi (Gross/Bln)</td>
            <td>{$salaryStr}</td>
            <td class="lbl">Mulai / Evaluasi</td>
            <td>{$startDate} ({$probMonths} bln)</td>
        </tr>
    </table>

    {$clausesHtml}

    <div class="closing">{$closingHtml}</div>

    <table class="signatures">
        <tr>
            <td>
                <div>Diterbitkan pada {$issuedDate}</div>
                <div><strong>PIHAK PERTAMA</strong></div>
                <div class="sig-space"></div>
                <div class="sig-name">{$hrName}</div>
                <div class="sig-role">{$hrTitle}</div>
            </td>
            <td>
                <div>Menyetujui &amp; Menerima,</div>
                <div><strong>PIHAK KEDUA</strong></div>
                <div class="sig-space"></div>
                <div class="sig-name">{$candName}</div>
                <div class="sig-role">{$jobTitle}</div>
            </td>
        </tr>
    </table>
</body>
</html>
HTML;
    }

    public static function compilePdfToFile(string $html, string $targetPath): bool {
        try {
            $dir = dirname($targetPath);
            if (!is_dir($dir)) {
                @mkdir($dir, 0755, true);
            }
            $options = new Options();
            $options->set('isRemoteEnabled', false);
            $options->set('isHtml5ParserEnabled', true);
            $options->set('defaultFont', 'DejaVu Sans');
            $chrootPath = function_exists('sicare_app_path') ? sicare_app_path() : dirname(__DIR__, 2);
            $options->set('chroot', realpath($chrootPath) ?: $chrootPath);

            $dompdf = new Dompdf($options);
            $dompdf->loadHtml($html, 'UTF-8');
            $dompdf->setPaper('A4', 'portrait');
            $dompdf->render();

            $output = $dompdf->output();
            if ($output === null || $output === '') {
                return false;
            }
            return file_put_contents($targetPath, $output) !== false;
        } catch (Throwable $e) {
            error_log('LegalDocumentService::compilePdfToFile error: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Compile default master templates to public/uploads/templates/contract_template.pdf and mou_template.pdf.
     */
    public static function regenerateMasterTemplates(PDO $db): array {
        self::ensureDefaultSeeds($db);
        $templates = self::getTemplatesWithClauses($db, true);
        $ctx = self::getCompanyContext($db);
        $baseVars = array_merge($ctx, [
            'candidate_name'   => '[NAMA LENGKAP KANDIDAT]',
            'candidate_email'  => 'kandidat@contoh.com',
            'candidate_phone'  => '0812-0000-0000',
            'job_title'        => '[JABATAN / POSISI]',
            'department_name'  => '[NAMA DEPARTEMEN]',
            'offered_salary'   => 'Rp [NOMINAL GAJI]',
            'start_date'       => date('d F Y'),
            'end_date'         => date('d F Y', strtotime('+1 year')),
            'probation_months' => '3',
            'work_location'    => 'Kantor Pusat / Hybrid',
            'issued_date'      => date('d F Y'),
        ]);

        $results = ['contract' => false, 'mou' => false];
        $templatesDir = function_exists('sicare_app_path')
            ? sicare_app_path('public/uploads/templates')
            : dirname(__DIR__, 2) . '/public/uploads/templates';

        foreach (['contract' => 'contract_template.pdf', 'mou' => 'mou_template.pdf'] as $cat => $fileName) {
            $chosen = null;
            foreach ($templates as $t) {
                if ($t['doc_category'] === $cat && (int)$t['is_default_master'] === 1) {
                    $chosen = $t;
                    break;
                }
            }
            if (!$chosen) {
                foreach ($templates as $t) {
                    if ($t['doc_category'] === $cat) {
                        $chosen = $t;
                        break;
                    }
                }
            }
            if ($chosen) {
                $vars = $baseVars;
                $vars['contract_number'] = ($chosen['numbering_prefix'] ?: 'LAT/DOC') . '/' . date('Y/m') . '/MASTER';
                $html = self::renderTemplateHtml($chosen, $chosen['clauses'] ?? [], $vars);
                $results[$cat] = self::compilePdfToFile($html, $templatesDir . '/' . $fileName);
            }
        }

        return $results;
    }

    /**
     * Generate a candidate-specific Offering / Contract PDF from a dynamic HR template.
     */
    public static function generateOfferPdf(
        PDO $db,
        string $templateId,
        array $appRow,
        array $offerVars,
        array $selectedClauseIds = [],
        array $clauseOverrides = [],
        string $extraPoint = ''
    ): ?array {
        $stmt = $db->prepare("SELECT * FROM `legal_document_templates` WHERE id = ? AND is_active = 1 LIMIT 1");
        $stmt->execute([$templateId]);
        $template = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$template) {
            return null;
        }

        $stmtClauses = $db->prepare("
            SELECT * FROM `legal_document_clauses`
            WHERE template_id = ? AND is_active = 1
            ORDER BY clause_order ASC, created_at ASC
        ");
        $stmtClauses->execute([$templateId]);
        $allClauses = $stmtClauses->fetchAll(PDO::FETCH_ASSOC);

        $filteredClauses = [];
        $hasSelection = !empty($selectedClauseIds);
        foreach ($allClauses as $cl) {
            if ((int)$cl['is_required'] === 1 || !$hasSelection || in_array($cl['id'], $selectedClauseIds, true)) {
                $filteredClauses[] = $cl;
            }
        }

        $ctx = self::getCompanyContext($db);
        $salaryFormatted = 'Rp ' . number_format((float)($offerVars['offered_salary'] ?? 0), 0, ',', '.');
        $docNumber = ($template['numbering_prefix'] ?: 'LAT/DOC') . '/' . date('Y/m') . '/' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));

        $vars = array_merge($ctx, [
            'candidate_name'   => (string)($appRow['candidate_name'] ?? 'Kandidat'),
            'candidate_email'  => (string)($appRow['candidate_email'] ?? '-'),
            'candidate_phone'  => (string)($appRow['candidate_phone'] ?? '-'),
            'job_title'        => (string)($appRow['job_title'] ?? 'Staff'),
            'department_name'  => (string)($appRow['department_name'] ?? 'Umum'),
            'offered_salary'   => $salaryFormatted,
            'start_date'       => (string)($offerVars['start_date'] ?: date('d F Y')),
            'end_date'         => (string)($offerVars['end_date'] ?: '-'),
            'probation_months' => (string)($offerVars['probation_months'] !== '' ? $offerVars['probation_months'] : '3'),
            'work_location'    => (string)($offerVars['work_location'] ?: 'Kantor Pusat'),
            'contract_number'  => $docNumber,
            'issued_date'      => date('d F Y'),
        ]);

        $html = self::renderTemplateHtml($template, $filteredClauses, $vars, $clauseOverrides, $extraPoint);
        $prefix = $template['doc_category'] === 'mou' ? 'mou_offer_' : 'contract_offer_';
        $filename = $prefix . time() . '_' . bin2hex(random_bytes(3)) . '.pdf';
        $targetPath = function_exists('sicare_app_path')
            ? sicare_app_path('public/uploads/offerings/' . $filename)
            : dirname(__DIR__, 2) . '/public/uploads/offerings/' . $filename;

        if (!self::compilePdfToFile($html, $targetPath)) {
            return null;
        }

        return [
            'path'       => '/uploads/offerings/' . $filename,
            'doc_number' => $docNumber,
            'category'   => $template['doc_category'],
        ];
    }
}
