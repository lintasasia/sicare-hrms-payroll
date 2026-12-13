<?php

namespace App\Controllers;

use App\Config\Database;
use App\Services\LegalDocumentService;
use PDO;
use Throwable;

class ContractTemplateController {
    private function authorize(array $roles, bool $requireCsrf = false): PDO {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        header('Content-Type: application/json; charset=utf-8');

        $role = $_SESSION['role'] ?? '';
        if (!isset($_SESSION['user_id']) || !in_array($role, $roles, true)) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Akses ditolak.']);
            exit;
        }
        if ($requireCsrf && !verify_csrf_token()) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Token CSRF tidak valid.']);
            exit;
        }

        $db = Database::getInstance()->getConnection();
        LegalDocumentService::ensureDefaultSeeds($db);
        return $db;
    }

    /**
     * GET /superadmin/contracts/templates
     */
    public function listTemplates(): void {
        $db = $this->authorize(['superadmin', 'admin', 'hr_ops', 'recruiter'], false);
        $activeOnly = (($_SESSION['role'] ?? '') === 'recruiter');
        $templates = LegalDocumentService::getTemplatesWithClauses($db, $activeOnly);

        echo json_encode([
            'success' => true,
            'templates' => $templates,
            'placeholders' => LegalDocumentService::AVAILABLE_PLACEHOLDERS,
        ]);
    }

    /**
     * POST /superadmin/contracts/template/save
     */
    public function saveTemplate(): void {
        $db = $this->authorize(['superadmin', 'admin', 'hr_ops'], true);

        $id = trim((string)($_POST['id'] ?? ''));
        $code = preg_replace('/[^a-z0-9_]/', '_', strtolower(trim((string)($_POST['code'] ?? ''))));
        $name = trim((string)($_POST['name'] ?? ''));
        $docCategory = ($_POST['doc_category'] ?? 'contract') === 'mou' ? 'mou' : 'contract';
        $headerTitle = trim((string)($_POST['header_title'] ?? ''));
        $openingText = trim((string)($_POST['opening_text'] ?? ''));
        $closingText = trim((string)($_POST['closing_text'] ?? ''));
        $numberingPrefix = trim((string)($_POST['numbering_prefix'] ?? 'LAT/EmploymentAgreement'));
        $isDefaultMaster = (int)(($_POST['is_default_master'] ?? '0') === '1' || ($_POST['is_default_master'] ?? '') === 'true');
        $isActive = (int)(($_POST['is_active'] ?? '1') === '1' || ($_POST['is_active'] ?? '') === 'true');

        if ($name === '' || $headerTitle === '' || $openingText === '' || $closingText === '') {
            echo json_encode(['success' => false, 'message' => 'Nama template, judul dokumen, pembuka, dan penutup wajib diisi.']);
            return;
        }

        try {
            $db->beginTransaction();
            if ($isDefaultMaster === 1) {
                $stmtReset = $db->prepare("UPDATE `legal_document_templates` SET is_default_master = 0 WHERE doc_category = ?");
                $stmtReset->execute([$docCategory]);
            }

            if ($id !== '') {
                $stmt = $db->prepare("
                    UPDATE `legal_document_templates`
                    SET name = ?, doc_category = ?, header_title = ?, opening_text = ?, closing_text = ?,
                        numbering_prefix = ?, is_default_master = ?, is_active = ?
                    WHERE id = ?
                ");
                $stmt->execute([$name, $docCategory, $headerTitle, $openingText, $closingText, $numberingPrefix, $isDefaultMaster, $isActive, $id]);
            } else {
                if ($code === '') {
                    $code = $docCategory . '_' . substr(bin2hex(random_bytes(3)), 0, 6);
                }
                $id = LegalDocumentService::generateUuid();
                $stmt = $db->prepare("
                    INSERT INTO `legal_document_templates`
                    (id, code, name, doc_category, header_title, opening_text, closing_text, numbering_prefix, is_default_master, is_active)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([$id, $code, $name, $docCategory, $headerTitle, $openingText, $closingText, $numberingPrefix, $isDefaultMaster, $isActive]);
            }
            $db->commit();

            $regen = LegalDocumentService::regenerateMasterTemplates($db);
            echo json_encode([
                'success' => true,
                'message' => 'Template dokumen legal berhasil disimpan dan PDF master diperbarui.',
                'id' => $id,
                'masters' => $regen,
            ]);
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            echo json_encode(['success' => false, 'message' => 'Gagal menyimpan template: ' . $e->getMessage()]);
        }
    }

    /**
     * POST /superadmin/contracts/clause/save
     */
    public function saveClause(): void {
        $db = $this->authorize(['superadmin', 'admin', 'hr_ops'], true);

        $id = trim((string)($_POST['id'] ?? ''));
        $templateId = trim((string)($_POST['template_id'] ?? ''));
        $clauseOrder = max(1, (int)($_POST['clause_order'] ?? 1));
        $title = trim((string)($_POST['title'] ?? ''));
        $body = trim((string)($_POST['body'] ?? ''));
        $isRequired = (int)(($_POST['is_required'] ?? '1') === '1' || ($_POST['is_required'] ?? '') === 'true');
        $isActive = (int)(($_POST['is_active'] ?? '1') === '1' || ($_POST['is_active'] ?? '') === 'true');

        if ($templateId === '' || $title === '' || $body === '') {
            echo json_encode(['success' => false, 'message' => 'Template, judul pasal, dan isi poin wajib diisi.']);
            return;
        }

        try {
            if ($id !== '') {
                $stmt = $db->prepare("
                    UPDATE `legal_document_clauses`
                    SET clause_order = ?, title = ?, body = ?, is_required = ?, is_active = ?
                    WHERE id = ? AND template_id = ?
                ");
                $stmt->execute([$clauseOrder, $title, $body, $isRequired, $isActive, $id, $templateId]);
            } else {
                $id = LegalDocumentService::generateUuid();
                $stmt = $db->prepare("
                    INSERT INTO `legal_document_clauses`
                    (id, template_id, clause_order, title, body, is_required, is_active)
                    VALUES (?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([$id, $templateId, $clauseOrder, $title, $body, $isRequired, $isActive]);
            }

            $regen = LegalDocumentService::regenerateMasterTemplates($db);
            echo json_encode([
                'success' => true,
                'message' => 'Poin/pasal berhasil disimpan dan PDF master diperbarui.',
                'id' => $id,
                'masters' => $regen,
            ]);
        } catch (Throwable $e) {
            echo json_encode(['success' => false, 'message' => 'Gagal menyimpan pasal: ' . $e->getMessage()]);
        }
    }

    /**
     * POST /superadmin/contracts/clause/delete
     */
    public function deleteClause(): void {
        $db = $this->authorize(['superadmin', 'admin', 'hr_ops'], true);

        $id = trim((string)($_POST['id'] ?? ''));
        if ($id === '') {
            echo json_encode(['success' => false, 'message' => 'ID pasal wajib diisi.']);
            return;
        }

        try {
            $stmt = $db->prepare("DELETE FROM `legal_document_clauses` WHERE id = ?");
            $stmt->execute([$id]);
            LegalDocumentService::regenerateMasterTemplates($db);

            echo json_encode(['success' => true, 'message' => 'Pasal berhasil dihapus dan PDF master diperbarui.']);
        } catch (Throwable $e) {
            echo json_encode(['success' => false, 'message' => 'Gagal menghapus pasal: ' . $e->getMessage()]);
        }
    }

    /**
     * POST /superadmin/contracts/regenerate-masters
     */
    public function regenerateMasters(): void {
        $db = $this->authorize(['superadmin', 'admin', 'hr_ops'], true);
        $regen = LegalDocumentService::regenerateMasterTemplates($db);
        echo json_encode([
            'success' => ($regen['contract'] || $regen['mou']),
            'message' => 'PDF master kontrak dan MOU berhasil di-generate ulang.',
            'masters' => $regen,
        ]);
    }
}
