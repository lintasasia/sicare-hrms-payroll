<?php

namespace App\Models;

use App\Config\Database;
use PDO;

class User {
    private $db;

    public function __construct() {
        $this->db = Database::getInstance()->getConnection();
    }

    public function generateUuid() {
        return sprintf('%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
            mt_rand(0, 0xffff), mt_rand(0, 0xffff),
            mt_rand(0, 0xffff),
            mt_rand(0, 0x0fff) | 0x4000,
            mt_rand(0, 0x3fff) | 0x8000,
            mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0xffff)
        );
    }

    public function findByEmail($email) {
        if (empty(trim($email)) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return false;
        }
        $cleanEmail = strtolower(trim($email));
        $stmt = $this->db->prepare("
            SELECT u.* FROM users u
            WHERE LOWER(u.email) = :email
               OR u.id IN (SELECT user_id FROM user_emails WHERE LOWER(email) = :email_alias)
            LIMIT 1
        ");
        $stmt->execute(['email' => $cleanEmail, 'email_alias' => $cleanEmail]);
        return $stmt->fetch();
    }

    public function getUserEmails($userId) {
        $stmt = $this->db->prepare("SELECT email, label, is_primary FROM user_emails WHERE user_id = :user_id ORDER BY is_primary DESC, created_at ASC");
        $stmt->execute(['user_id' => $userId]);
        return $stmt->fetchAll();
    }

    public function addEmail($userId, $email, $label = 'work') {
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return false;
        }
        $cleanEmail = strtolower(trim($email));
        $stmt = $this->db->prepare("SELECT id FROM user_emails WHERE LOWER(email) = :email LIMIT 1");
        $stmt->execute(['email' => $cleanEmail]);
        if ($stmt->fetch()) {
            return false;
        }
        $stmt2 = $this->db->prepare("SELECT id FROM users WHERE LOWER(email) = :email AND id != :user_id LIMIT 1");
        $stmt2->execute(['email' => $cleanEmail, 'user_id' => $userId]);
        if ($stmt2->fetch()) {
            return false;
        }
        $id = $this->generateUuid();
        $ins = $this->db->prepare("INSERT INTO user_emails (id, user_id, email, label, is_primary) VALUES (:id, :user_id, :email, :label, 0)");
        return $ins->execute(['id' => $id, 'user_id' => $userId, 'email' => $cleanEmail, 'label' => $label]);
    }

    public function create($firstName, $lastName, $email, $password, $profilePicture = null) {
        $firstName = trim((string)$firstName);
        $lastName = trim((string)$lastName);
        $email = strtolower(trim((string)$email));
        if ($firstName === '' || $email === '' || empty($password)) {
            return false;
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) {
            return false;
        }
        if (mb_strlen($firstName) > 60 || mb_strlen($lastName) > 60) {
            return false;
        }
        $id = $this->generateUuid();
        $hash = password_hash($password, PASSWORD_BCRYPT);
        
        if (empty($profilePicture)) {
            if (!function_exists('resolveProfilePicture')) {
                require_once __DIR__ . '/../helpers.php';
            }
            $profilePicture = resolveProfilePicture($email);
        }
        
        // Resolve default candidate role_id from roles table
        $candRoleId = '4b5c6d7e-8f9a-0b1c-2d3e-4f5a6b7c8d9e';
        try {
            $stmtRole = $this->db->query("SELECT id FROM roles WHERE name = 'candidate' LIMIT 1");
            if ($stmtRole) {
                $rId = $stmtRole->fetchColumn();
                if (!empty($rId)) {
                    $candRoleId = $rId;
                }
            }
        } catch (\Exception $e) {}

        $stmt = $this->db->prepare("INSERT INTO users (id, first_name, last_name, email, profile_picture, password_hash, role, role_id, email_verified_at) VALUES (:id, :first_name, :last_name, :email, :profile_picture, :password_hash, 'candidate', :role_id, NOW())");
        
        $success = $stmt->execute([
            'id' => $id,
            'first_name' => $firstName,
            'last_name' => $lastName,
            'email' => $email,
            'profile_picture' => $profilePicture,
            'password_hash' => $hash,
            'role_id' => $candRoleId
        ]);

        if ($success) {
            try {
                $emailId = $this->generateUuid();
                $stmtEmail = $this->db->prepare("INSERT INTO user_emails (id, user_id, email, label, is_primary) VALUES (:id, :user_id, :email, 'primary', 1)");
                $stmtEmail->execute(['id' => $emailId, 'user_id' => $id, 'email' => strtolower(trim($email))]);
            } catch (\Exception $e) {}
            return $id;
        }
        return false;
    }

    public function updateProfilePicture($id, $url) {
        if (empty(trim($id)) || empty(trim($url))) {
            return false;
        }
        $url = substr(trim($url), 0, 2048);
        $stmt = $this->db->prepare("UPDATE users SET profile_picture = :url WHERE id = :id");
        return $stmt->execute(['url' => $url, 'id' => $id]);
    }

    /**
     * Mark a newly created candidate as pending email verification and return raw activation token.
     */
    public function setEmailVerificationToken(string $userId, int $expireHours = 24): string {
        $rawToken = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $rawToken);
        $hours = max(1, min(720, $expireHours));

        $stmt = $this->db->prepare("
            UPDATE users
            SET email_verified_at = NULL,
                email_verification_token = :tok,
                email_verification_expires_at = DATE_ADD(NOW(), INTERVAL {$hours} HOUR)
            WHERE id = :id
        ");
        $stmt->execute(['tok' => $tokenHash, 'id' => $userId]);
        return $rawToken;
    }

    /**
     * Lightweight, throttled auto-purge for unverified candidate accounts older than $hours.
     */
    public static function purgeUnverifiedCandidates(int $hours = 24, bool $force = false, bool $purgeAllUnverified = false): int {
        try {
            $cache = \App\Config\SimpleCache::getInstance();
            if (!$force && $cache->get('unverified_purge_last_run') !== null) {
                return 0;
            }
            $cache->set('unverified_purge_last_run', time(), 900);

            $db = Database::getInstance()->getConnection();
            $safeHours = max(1, min(720, $hours));

            $sqlFind = "SELECT id FROM users WHERE role = 'candidate' AND email_verified_at IS NULL";
            if (!$purgeAllUnverified) {
                $sqlFind .= " AND created_at < DATE_SUB(NOW(), INTERVAL {$safeHours} HOUR)";
            }
            $sqlFind .= " LIMIT 500";

            $ids = $db->query($sqlFind)->fetchAll(PDO::FETCH_COLUMN);
            if (empty($ids)) {
                return 0;
            }

            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $db->beginTransaction();
            try {
                $db->prepare("DELETE FROM user_emails WHERE user_id IN ($placeholders)")->execute($ids);
            } catch (\Throwable $e) {
                // Ignore if user_emails empty
            }
            $stmtDel = $db->prepare("DELETE FROM users WHERE id IN ($placeholders) AND role = 'candidate' AND email_verified_at IS NULL");
            $stmtDel->execute($ids);
            $deleted = $stmtDel->rowCount();
            $db->commit();
            return $deleted;
        } catch (\Throwable $e) {
            error_log('purgeUnverifiedCandidates warning: ' . $e->getMessage());
            return 0;
        }
    }
}
