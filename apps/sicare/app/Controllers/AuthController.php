<?php

namespace App\Controllers;

use App\Models\User;

/**
 * Class AuthController
 * 
 * Handles all authentication-related requests in the application.
 * Part of the MVC Controller layer, interacting with the User Model
 * and returning redirects or JSON responses to MVC Views.
 * 
 * @package App\Controllers
 */
class AuthController {
    
    /**
     * Authenticates a user using email and password.
     * 
     * - OOP: Instantiates the App\Models\User class to query database.
     * - MVC: Acting as Controller, processes HTTP POST inputs ("email", "password", "remember-me")
     *   and returns JSON output to sign-in views.
     * - Connections: Connects to App\Models\User (Model), App\Config\Database (Database Access),
     *   sets up session variables for global state, and sets the "login_just_occurred" cookie.
     * 
     * @return void
     */
    public function login() {
        header("Content-Type: application/json");
        
        $email = $_POST["email"] ?? "";
        $password = $_POST["password"] ?? "";
        $remember = isset($_POST["remember-me"]) && ($_POST["remember-me"] === "on" || $_POST["remember-me"] == "1" || $_POST["remember-me"] == "true");
        
        if (empty($email) || empty($password)) {
            echo json_encode(["success" => false, "message" => "Email dan kata sandi wajib diisi."]);
            return;
        }

        try {
            $db = \App\Config\Database::getInstance()->getConnection();
            $ipAddress = $_SERVER["REMOTE_ADDR"] ?? "127.0.0.1";
            $purgeHours = max(1, (int)\App\Services\ViewHelper::getSetting('unverified_purge_hours', '24'));
            User::purgeUnverifiedCandidates($purgeHours);

            // Global IP rate limit against credential stuffing / email enumeration (max 20 failed attempts / 15m)
            $loginIpKey = 'login_ip_rate_' . md5($ipAddress);
            $loginCache = \App\Config\SimpleCache::getInstance();
            $loginRateData = $loginCache->get($loginIpKey);
            $loginIpFails = is_array($loginRateData) ? (int)($loginRateData['count'] ?? 0) : 0;
            if ($loginIpFails >= 20) {
                http_response_code(429);
                echo json_encode([
                    "success" => false,
                    "message" => "Terlalu banyak percobaan login dari IP Anda. Silakan tunggu 15 menit."
                ]);
                return;
            }

            // 1. Check if user exists first. If not, increment IP throttle and return early.
            $userModel = new User();
            $user = $userModel->findByEmail($email);

            if (!$user) {
                $loginCache->set($loginIpKey, ['count' => $loginIpFails + 1, 'ts' => time()], 900);
                echo json_encode([
                    "success" => false,
                    "message" => "Email tidak terdaftar. Silakan mendaftar terlebih dahulu atau periksa kembali email yang Anda masukkan."
                ]);
                return;
            }

            // Check if user is soft deleted
            if (isset($user["is_deleted"]) && (int)$user["is_deleted"] === 1) {
                echo json_encode([
                    "success" => false,
                    "message" => "Akun Anda telah dihapus. Silakan hubungi administrator."
                ]);
                return;
            }

            // Check if user is suspended
            if (isset($user["is_suspended"]) && (int)$user["is_suspended"] === 1) {
                echo json_encode([
                    "success" => false,
                    "message" => "Akun Anda ditangguhkan (suspend). Silakan hubungi admin."
                ]);
                return;
            }

            // Require email activation for candidates when column exists
            if (($user["role"] ?? "") === "candidate" && array_key_exists("email_verified_at", $user) && empty($user["email_verified_at"])) {
                echo json_encode([
                    "success" => false,
                    "message" => "Akun Anda belum diaktivasi. Silakan cek kotak masuk email Anda untuk tautan aktivasi."
                ]);
                return;
            }

            // 2. Check current login attempts and locks
            $stmtAttempt = $db->prepare("SELECT attempts, locked_until FROM login_attempts WHERE email = ? AND ip_address = ?");
            $stmtAttempt->execute([$email, $ipAddress]);
            $record = $stmtAttempt->fetch(\PDO::FETCH_ASSOC);

            if ($record) {
                $attempts = (int)$record["attempts"];
                if ($attempts >= 15) {
                    echo json_encode([
                        "success" => false,
                        "message" => "Akun diblokir, silakan hubungi admin.",
                        "attempts" => $attempts,
                        "is_blocked" => true
                    ]);
                    return;
                }

                if ($record["locked_until"] !== null) {
                    $lockedTime = strtotime($record["locked_until"]);
                    if ($lockedTime > time()) {
                        $remaining = $lockedTime - time();
                        echo json_encode([
                            "success" => false,
                            "message" => "Terlalu banyak percobaan. Harap tunggu {$remaining} detik sebelum mencoba lagi.",
                            "attempts" => $attempts,
                            "lockout_duration" => $remaining
                        ]);
                        return;
                    }
                }
            }

            if (password_verify($password, $user["password_hash"])) {
                // Success: clear login attempts & IP throttle
                $db->prepare("DELETE FROM login_attempts WHERE email = ? AND ip_address = ?")->execute([$email, $ipAddress]);
                $loginCache->delete($loginIpKey);

                if (session_status() === PHP_SESSION_NONE) session_start();
                if (PHP_SAPI !== "cli") {
                    session_regenerate_id(true);
                }
                $_SESSION["user_id"] = $user["id"];
                $_SESSION["role"] = $user["role"];
                $_SESSION["role_id"] = $user["role_id"];
                $_SESSION["department_id"] = $user["department_id"];
                $_SESSION["name"] = $user["first_name"] . " " . $user["last_name"];
                $_SESSION["email"] = $user["email"];
                $_SESSION["profile_picture"] = $user["profile_picture"];
                $_SESSION["login_just_occurred"] = true;

                // Generate JWT Token for CRUD authorization
                $jwtPayload = [
                    "user_id" => $user["id"],
                    "name" => $user["first_name"] . " " . $user["last_name"],
                    "email" => $user["email"],
                    "role" => $user["role"]
                ];
                $jwtToken = \App\Config\JwtHelper::createToken($jwtPayload);
                $_SESSION["jwt_token"] = $jwtToken;
                
                // Set dynamic database flag for login tracking
                try {
                    $db->prepare("UPDATE users SET login_just_occurred = 1 WHERE id = ?")->execute([$user["id"]]);
                } catch (\Exception $e) {
                    // Fail-safe
                }
                
                // Set secure and samesite cookie parameters correctly
                $isSecure = (!empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off") || (isset($_SERVER["HTTP_X_FORWARDED_PROTO"]) && $_SERVER["HTTP_X_FORWARDED_PROTO"] === "https");
                
                // Set JWT token cookie
                if (PHP_VERSION_ID >= 70300) {
                    setcookie("jwt_token", $jwtToken, [
                        "expires" => time() + 604800,
                        "path" => "/",
                        "domain" => "",
                        "secure" => $isSecure,
                        "httponly" => false,
                        "samesite" => "Lax"
                    ]);
                    setcookie("login_just_occurred", "1", [
                        "expires" => time() + 300,
                        "path" => "/",
                        "domain" => "",
                        "secure" => $isSecure,
                        "httponly" => false,
                        "samesite" => "Lax"
                    ]);
                } else {
                    setcookie("jwt_token", $jwtToken, time() + 604800, "/; SameSite=Lax", "", $isSecure, false);
                    setcookie("login_just_occurred", "1", time() + 300, "/; SameSite=Lax", "", $isSecure, false);
                }
                
                if ($remember) {
                    $_SESSION["remember_me"] = true;
                    $_SESSION["login_time"] = time();
                    
                    // Generate remember token
                    $rememberToken = bin2hex(random_bytes(32));
                    $hashedToken = hash('sha256', $rememberToken);
                    
                    // Save hashed token to database
                    $db->prepare("UPDATE users SET remember_token = ? WHERE id = ?")->execute([$hashedToken, $user["id"]]);
                    
                    // Set cookie remember_me_token (30 days) with raw token
                    $isSecure = (!empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off") || (isset($_SERVER["HTTP_X_FORWARDED_PROTO"]) && $_SERVER["HTTP_X_FORWARDED_PROTO"] === "https");
                    if (PHP_VERSION_ID >= 70300) {
                        setcookie("remember_me_token", $rememberToken, [
                            "expires" => time() + 30 * 86400,
                            "path" => "/",
                            "domain" => "",
                            "secure" => $isSecure,
                            "httponly" => true,
                            "samesite" => "Lax"
                        ]);
                    } else {
                        setcookie("remember_me_token", $rememberToken, time() + 30 * 86400, "/; SameSite=Lax", "", $isSecure, true);
                    }
                }
                
                session_write_close();
                
                $redirect = sanitize_redirect_path($_POST["redirect"] ?? "", "/dashboard");
                
                echo json_encode(["success" => true, "message" => "Berhasil masuk!", "redirect" => $redirect]);
            } else {
                // Failure: increment global IP throttle & login attempts
                $loginCache->set($loginIpKey, ['count' => $loginIpFails + 1, 'ts' => time()], 900);
                $newAttempts = $record ? (int)$record["attempts"] + 1 : 1;
                $duration = $this->getLockoutDuration($newAttempts);
                
                if ($duration == -1) {
                    $lockedUntil = null;
                } elseif ($duration > 0) {
                    $lockedUntil = date("Y-m-d H:i:s", time() + $duration);
                } else {
                    $lockedUntil = null;
                }
                
                if ($record) {
                    $upStmt = $db->prepare("UPDATE login_attempts SET attempts = ?, locked_until = ? WHERE email = ? AND ip_address = ?");
                    $upStmt->execute([$newAttempts, $lockedUntil, $email, $ipAddress]);
                } else {
                    $insStmt = $db->prepare("INSERT INTO login_attempts (email, ip_address, attempts, locked_until) VALUES (?, ?, ?, ?)");
                    $insStmt->execute([$email, $ipAddress, $newAttempts, $lockedUntil]);
                }
                
                if ($newAttempts >= 15) {
                    echo json_encode([
                        "success" => false,
                        "message" => "Akun diblokir, silakan hubungi admin.",
                        "attempts" => $newAttempts,
                        "is_blocked" => true
                    ]);
                } elseif ($duration > 0) {
                    echo json_encode([
                        "success" => false,
                        "message" => "Terlalu banyak percobaan. Harap tunggu {$duration} detik sebelum mencoba lagi.",
                        "attempts" => $newAttempts,
                        "lockout_duration" => $duration
                    ]);
                } else {
                    $errorDetail = "Kata sandi salah.";
                    $remaining = max(0, 4 - $newAttempts);
                    echo json_encode([
                        "success" => false,
                        "message" => "{$errorDetail} Percobaan ke-{$newAttempts}. Tersisa {$remaining} kali percobaan sebelum dikunci.",
                        "attempts" => $newAttempts,
                        "remaining_attempts" => $remaining
                    ]);
                }
            }
        } catch (\Exception $e) {
            echo json_encode(["success" => false, "message" => "Koneksi database bermasalah: " . $e->getMessage()]);
        }
    }

    /**
     * Registers a new user account.
     * 
     * - OOP: Utilizes the App\Models\User class to create records in the database.
     * - MVC: Acts as Controller to handle POST registration data, validate password strength
     *   via helpers, and output a JSON response.
     * - Connections: Interfaces with App\Models\User for user existence checks and insertion.
     *   Password strength helper "validate_password_strength()" is defined in helper files.
     * 
     * @return void
     */
    public function register() {
        header("Content-Type: application/json");

        $settings = \App\Services\ViewHelper::getAllSettings();
        $purgeHours = max(1, min(720, (int)($settings['unverified_purge_hours'] ?? 24)));
        User::purgeUnverifiedCandidates($purgeHours);

        if (($settings['allow_public_registration'] ?? '1') === '0') {
            http_response_code(403);
            echo json_encode(["success" => false, "message" => "Pendaftaran publik sedang ditutup oleh administrator."]);
            return;
        }

        if (!verify_csrf_token()) {
            http_response_code(403);
            echo json_encode(["success" => false, "message" => "Token CSRF tidak valid. Silakan muat ulang halaman."]);
            return;
        }

        // Honeypot anti-bot field
        if (!empty($_POST['website_url'] ?? '')) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Permintaan pendaftaran ditolak."]);
            return;
        }

        // Rate limit per IP (max 3 attempts / 15 minutes)
        $clientIp = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        $rateKey = 'reg_rate_' . md5($clientIp);
        $cache = \App\Config\SimpleCache::getInstance();
        $rateData = $cache->get($rateKey);
        $attempts = is_array($rateData) ? (int)($rateData['count'] ?? 0) : 0;
        if ($attempts >= 3) {
            http_response_code(429);
            echo json_encode(["success" => false, "message" => "Terlalu banyak percobaan pendaftaran dari IP Anda. Silakan coba lagi dalam 15 menit."]);
            return;
        }
        $cache->set($rateKey, ['count' => $attempts + 1, 'ts' => time()], 900);

        $firstName = trim((string)($_POST["first_name"] ?? ""));
        $lastName = trim((string)($_POST["last_name"] ?? ""));
        $email = strtolower(trim((string)($_POST["email"] ?? "")));
        $password = $_POST["password"] ?? "";
        $phone = $_POST["phone"] ?? "";

        if ($firstName === '' || $email === '' || empty($password) || empty($phone)) {
            echo json_encode(["success" => false, "message" => "Semua kolom wajib diisi."]);
            return;
        }

        if (mb_strlen($firstName) < 2 || mb_strlen($firstName) > 60 || mb_strlen($lastName) > 60) {
            echo json_encode(["success" => false, "message" => "Nama depan harus 2–60 karakter dan nama belakang maksimal 60 karakter."]);
            return;
        }

        if (strlen($email) > 150 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            echo json_encode(["success" => false, "message" => "Format alamat email tidak valid atau terlalu panjang (maks 150 karakter)."]);
            return;
        }

        $domain = substr((string)strrchr($email, '@'), 1);
        if (PHP_SAPI !== 'cli' && ($_ENV['APP_ENV'] ?? '') !== 'testing') {
            if (empty($domain) || (!@checkdnsrr($domain, 'MX') && !@checkdnsrr($domain, 'A'))) {
                echo json_encode(["success" => false, "message" => "Domain email tidak valid atau tidak dapat menerima email."]);
                return;
            }
        }

        // Cloudflare Turnstile verification when configured
        $turnstileSite = trim((string)($settings['turnstile_site_key'] ?? ''));
        $turnstileSecret = trim((string)($settings['turnstile_secret_key'] ?? ''));
        if ($turnstileSite !== '' && $turnstileSecret !== '') {
            $cfToken = trim((string)($_POST['cf-turnstile-response'] ?? ''));
            if ($cfToken === '') {
                echo json_encode(["success" => false, "message" => "Silakan selesaikan verifikasi keamanan (Cloudflare Turnstile)."]);
                return;
            }
            $chTs = curl_init('https://challenges.cloudflare.com/turnstile/v0/siteverify');
            curl_setopt_array($chTs, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST => true,
                CURLOPT_TIMEOUT => 5,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_POSTFIELDS => http_build_query([
                    'secret' => $turnstileSecret,
                    'response' => $cfToken,
                    'remoteip' => $clientIp,
                ]),
            ]);
            $tsResp = curl_exec($chTs);
            if (PHP_VERSION_ID < 80000) {
                curl_close($chTs);
            }
            $tsJson = json_decode((string)$tsResp, true);
            if (empty($tsJson['success'])) {
                echo json_encode(["success" => false, "message" => "Verifikasi anti-bot gagal. Silakan coba lagi."]);
                return;
            }
        }

        $requireVerify = (($settings['require_email_verification'] ?? '1') === '1');
        if ($requireVerify && PHP_SAPI !== 'cli' && !\App\Services\SmtpMailer::isConfigured()) {
            echo json_encode(["success" => false, "message" => "Konfigurasi SMTP server belum diatur oleh administrator. Silakan hubungi admin."]);
            return;
        }

        // Validate and format phone number
        $phoneMsg = "";
        $formattedPhone = validate_and_format_phone($phone, $phoneMsg);
        if ($formattedPhone === false) {
            echo json_encode(["success" => false, "message" => $phoneMsg]);
            return;
        }

        // Validate password strength
        $pwError = "";
        if (!validate_password_strength($password, $pwError)) {
            echo json_encode(["success" => false, "message" => $pwError]);
            return;
        }

        $userModel = new User();
        
        // Check if email exists
        if ($userModel->findByEmail($email)) {
            echo json_encode(["success" => false, "message" => "Email sudah terdaftar."]);
            return;
        }

        $id = $userModel->create($firstName, $lastName, $email, $password);
        
        if ($id) {
            // Handle Resume and Cover Letter Uploads
            $resumePath = null;
            $coverLetterPath = null;
            
            $uploadDirResumes = __DIR__ . '/../../public/uploads/resumes/';
            $uploadDirLetters = __DIR__ . '/../../public/uploads/cover_letters/';
            
            if (!file_exists($uploadDirResumes)) mkdir($uploadDirResumes, 0755, true);
            if (!file_exists($uploadDirLetters)) mkdir($uploadDirLetters, 0755, true);
            
            $docMimeMap = [
                'application/pdf' => 'pdf',
                'application/msword' => 'doc',
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
            ];

            if (isset($_FILES['resume']) && $_FILES['resume']['error'] === UPLOAD_ERR_OK) {
                $file = $_FILES['resume'];
                if ($file['size'] <= 5242880) {
                    $finfo = finfo_open(FILEINFO_MIME_TYPE);
                    $realMime = finfo_file($finfo, $file['tmp_name']);
                    finfo_close($finfo);
                    if (isset($docMimeMap[$realMime])) {
                        $ext = $docMimeMap[$realMime];
                        $filename = 'resume_' . bin2hex(random_bytes(8)) . '.' . $ext;
                        if (move_uploaded_file($file['tmp_name'], $uploadDirResumes . $filename)) {
                            $resumePath = '/uploads/resumes/' . $filename;
                        }
                    }
                }
            }
            
            if (isset($_FILES['cover_letter']) && $_FILES['cover_letter']['error'] === UPLOAD_ERR_OK) {
                $file = $_FILES['cover_letter'];
                if ($file['size'] <= 5242880) {
                    $finfo = finfo_open(FILEINFO_MIME_TYPE);
                    $realMime = finfo_file($finfo, $file['tmp_name']);
                    finfo_close($finfo);
                    if (isset($docMimeMap[$realMime])) {
                        $ext = $docMimeMap[$realMime];
                        $filename = 'cover_' . bin2hex(random_bytes(8)) . '.' . $ext;
                        if (move_uploaded_file($file['tmp_name'], $uploadDirLetters . $filename)) {
                            $coverLetterPath = '/uploads/cover_letters/' . $filename;
                        }
                    }
                }
            }
            
            // Save candidate metadata to database
            try {
                $db = \App\Config\Database::getInstance()->getConnection();
                $stmtUpdate = $db->prepare("
                    UPDATE users 
                    SET no_telepon = :phone,
                        tautan_profesional = :portfolio,
                        pendidikan_terakhir = :education,
                        ekspektasi_gaji = :salary,
                        riwayat_pekerjaan = :experience,
                        resume_file = :resume_file,
                        cover_letter_file = :cover_letter_file
                    WHERE id = :id
                ");
                $stmtUpdate->execute([
                    'phone' => $formattedPhone,
                    'portfolio' => $_POST['portfolio'] ?? null,
                    'education' => $_POST['education'] ?? null,
                    'salary' => !empty($_POST['salary']) ? floatval($_POST['salary']) : null,
                    'experience' => $_POST['experience'] ?? null,
                    'resume_file' => $resumePath,
                    'cover_letter_file' => $coverLetterPath,
                    'id' => $id
                ]);
            } catch (\Exception $e) {
                // Log or handle error if necessary
            }

            if ($requireVerify) {
                $rawToken = $userModel->setEmailVerificationToken($id, $purgeHours);
                $isHttps = (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
                $scheme = $isHttps ? 'https' : 'http';
                $host = preg_replace('/[^a-zA-Z0-9.:-]/', '', (string)($_SERVER['HTTP_HOST'] ?? 'localhost'));
                $verifyUrl = "{$scheme}://{$host}/auth/verify-email?token=" . urlencode($rawToken);

                if (\App\Services\SmtpMailer::isConfigured()) {
                    $mailRes = \App\Services\SmtpMailer::sendVerificationEmail($email, trim($firstName . ' ' . $lastName), $verifyUrl, $purgeHours);
                    if (!$mailRes['success']) {
                        error_log('Verification email send failed: ' . ($mailRes['error'] ?? 'unknown'));
                    }
                }
                echo json_encode([
                    "success" => true,
                    "requires_verification" => true,
                    "message" => "Pendaftaran berhasil! Silakan cek kotak masuk email Anda untuk mengaktivasi akun dalam {$purgeHours} jam.",
                    "redirect" => "/signin"
                ]);
            } else {
                echo json_encode(["success" => true, "message" => "Pendaftaran berhasil! Silakan masuk.", "redirect" => "/signin"]);
            }
        } else {
            echo json_encode(["success" => false, "message" => "Terjadi kesalahan sistem."]);
        }
    }

    public function updateCandidateProfile() {
        if (session_status() === PHP_SESSION_NONE) session_start();
        header('Content-Type: application/json');

        $userId = $_SESSION['user_id'] ?? null;
        if (!$userId) {
            echo json_encode(['success' => false, 'message' => 'Sesi login telah berakhir. Silakan masuk kembali.']);
            return;
        }

        $firstName = trim($_POST['first_name'] ?? '');
        $lastName = trim($_POST['last_name'] ?? '');
        $phone = $_POST['phone'] ?? '';
        $education = trim($_POST['education'] ?? '');
        $salary = !empty($_POST['salary']) ? floatval($_POST['salary']) : null;
        $portfolio = trim($_POST['portfolio'] ?? '');
        $experience = trim($_POST['experience'] ?? '');

        if (empty($firstName) || empty($phone)) {
            echo json_encode(['success' => false, 'message' => 'Nama depan dan nomor telepon wajib diisi.']);
            return;
        }

        $phoneMsg = "";
        $formattedPhone = validate_and_format_phone($phone, $phoneMsg);
        if ($formattedPhone === false) {
            echo json_encode(['success' => false, 'message' => $phoneMsg]);
            return;
        }

        try {
            $db = \App\Config\Database::getInstance()->getConnection();

            // Fetch existing user data for file reference
            $stmtUser = $db->prepare("SELECT resume_file, cover_letter_file FROM users WHERE id = :id LIMIT 1");
            $stmtUser->execute(['id' => $userId]);
            $existing = $stmtUser->fetch(\PDO::FETCH_ASSOC);

            $resumePath = $existing['resume_file'] ?? null;
            $coverLetterPath = $existing['cover_letter_file'] ?? null;

            $uploadDirResumes = __DIR__ . '/../../public/uploads/resumes/';
            $uploadDirLetters = __DIR__ . '/../../public/uploads/cover_letters/';

            if (!file_exists($uploadDirResumes)) mkdir($uploadDirResumes, 0755, true);
            if (!file_exists($uploadDirLetters)) mkdir($uploadDirLetters, 0755, true);

            // Allowed MIME types for documents
            $allowedDocMimes = [
                'application/pdf',
                'application/msword',
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            ];

            // Handle Resume File Upload
            if (isset($_FILES['resume']) && $_FILES['resume']['error'] === UPLOAD_ERR_OK) {
                $file = $_FILES['resume'];
                if ($file['size'] > 5242880) {
                    echo json_encode(['success' => false, 'message' => 'Ukuran file CV/Resume maksimal 5MB.']);
                    return;
                }
                // Real MIME validation via finfo (checks file bytes, not just extension)
                $finfo = finfo_open(FILEINFO_MIME_TYPE);
                $realMime = finfo_file($finfo, $file['tmp_name']);
                finfo_close($finfo);
                if (!in_array($realMime, $allowedDocMimes)) {
                    echo json_encode(['success' => false, 'message' => 'Format file CV tidak valid. Hanya PDF dan DOCX yang diperbolehkan. File Anda terdeteksi sebagai: ' . $realMime]);
                    return;
                }
                $docMimeExtMap = [
                    'application/pdf' => 'pdf',
                    'application/msword' => 'doc',
                    'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
                ];
                $ext = $docMimeExtMap[$realMime] ?? 'pdf';
                $filename = 'resume_' . bin2hex(random_bytes(8)) . '.' . $ext;
                if (move_uploaded_file($file['tmp_name'], $uploadDirResumes . $filename)) {
                    // Delete old resume file from disk safely within uploads base
                    if (!empty($existing['resume_file'])) {
                        $uploadsBase = realpath(__DIR__ . '/../../public/uploads');
                        $oldFile = realpath(__DIR__ . '/../../public/' . ltrim((string)$existing['resume_file'], '/'));
                        if ($uploadsBase && $oldFile && strpos($oldFile, $uploadsBase . DIRECTORY_SEPARATOR) === 0 && is_file($oldFile)) {
                            @unlink($oldFile);
                        }
                    }
                    $resumePath = '/uploads/resumes/' . $filename;
                }
            }

            // Handle Cover Letter File Upload
            if (isset($_FILES['cover_letter']) && $_FILES['cover_letter']['error'] === UPLOAD_ERR_OK) {
                $file = $_FILES['cover_letter'];
                if ($file['size'] > 5242880) {
                    echo json_encode(['success' => false, 'message' => 'Ukuran file Surat Lamaran maksimal 5MB.']);
                    return;
                }
                // Real MIME validation via finfo
                $finfo = finfo_open(FILEINFO_MIME_TYPE);
                $realMime = finfo_file($finfo, $file['tmp_name']);
                finfo_close($finfo);
                if (!in_array($realMime, $allowedDocMimes)) {
                    echo json_encode(['success' => false, 'message' => 'Format file Surat Lamaran tidak valid. Hanya PDF dan DOCX yang diperbolehkan. File Anda terdeteksi sebagai: ' . $realMime]);
                    return;
                }
                $docMimeExtMap = [
                    'application/pdf' => 'pdf',
                    'application/msword' => 'doc',
                    'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
                ];
                $ext = $docMimeExtMap[$realMime] ?? 'pdf';
                $filename = 'cover_' . bin2hex(random_bytes(8)) . '.' . $ext;
                if (move_uploaded_file($file['tmp_name'], $uploadDirLetters . $filename)) {
                    // Delete old cover letter file from disk safely within uploads base
                    if (!empty($existing['cover_letter_file'])) {
                        $uploadsBase = realpath(__DIR__ . '/../../public/uploads');
                        $oldFile = realpath(__DIR__ . '/../../public/' . ltrim((string)$existing['cover_letter_file'], '/'));
                        if ($uploadsBase && $oldFile && strpos($oldFile, $uploadsBase . DIRECTORY_SEPARATOR) === 0 && is_file($oldFile)) {
                            @unlink($oldFile);
                        }
                    }
                    $coverLetterPath = '/uploads/cover_letters/' . $filename;
                }
            }

            $stmtUpdate = $db->prepare("
                UPDATE users SET
                    first_name = :first_name,
                    last_name = :last_name,
                    no_telepon = :phone,
                    pendidikan_terakhir = :education,
                    ekspektasi_gaji = :salary,
                    tautan_profesional = :portfolio,
                    riwayat_pekerjaan = :experience,
                    resume_file = :resume_file,
                    cover_letter_file = :cover_letter_file,
                    updated_at = NOW()
                WHERE id = :id
            ");
            $stmtUpdate->execute([
                'first_name' => $firstName,
                'last_name' => $lastName,
                'phone' => $formattedPhone,
                'education' => $education,
                'salary' => $salary,
                'portfolio' => $portfolio,
                'experience' => $experience,
                'resume_file' => $resumePath,
                'cover_letter_file' => $coverLetterPath,
                'id' => $userId
            ]);

            // Update session name
            $_SESSION['name'] = trim($firstName . ' ' . $lastName);

            echo json_encode(['success' => true, 'message' => 'Data dan profil pribadi Anda berhasil diperbarui!']);

        } catch (\Exception $e) {
            echo json_encode(['success' => false, 'message' => 'Kesalahan server: ' . $e->getMessage()]);
        }
    }

    public function serveInlineDocument() {
        if (session_status() === PHP_SESSION_NONE) session_start();

        if (empty($_SESSION['user_id'])) {
            http_response_code(403);
            echo 'Akses ditolak.';
            exit;
        }

        $file = $_GET['file'] ?? '';
        if (empty($file)) {
            http_response_code(400);
            echo 'File tidak ditentukan.';
            exit;
        }

        $file = str_replace(["\0", '..'], '', $file);
        if (strpos($file, '/uploads/') !== 0) {
            http_response_code(403);
            echo 'Akses ditolak.';
            exit;
        }

        $fullPath    = realpath(__DIR__ . '/../../public' . $file);
        $allowedBase = realpath(__DIR__ . '/../../public/uploads');

        $normFull = str_replace('\\', '/', strtolower($fullPath ?: ''));
        $normBase = rtrim(str_replace('\\', '/', strtolower($allowedBase ?: '')), '/') . '/';

        if (!$fullPath || !$allowedBase || strpos($normFull, $normBase) !== 0 || !is_file($fullPath)) {
            http_response_code(404);
            echo 'File tidak ditemukan.';
            exit;
        }

        // Verify ownership or privileged recruiter/HR/manager role
        $sessRole = $_SESSION['role'] ?? 'candidate';
        $sessUserId = (string)($_SESSION['user_id'] ?? '');
        $privilegedDocRoles = ['superadmin', 'admin', 'hr_ops', 'recruiter', 'hiring_manager', 'executive'];
        if (!in_array($sessRole, $privilegedDocRoles, true)) {
            try {
                $dbDoc = \App\Config\Database::getInstance()->getConnection();
                $stmtOwn = $dbDoc->prepare("SELECT id FROM users WHERE id = :uid AND (resume_file = :f1 OR cover_letter_file = :f2) LIMIT 1");
                $stmtOwn->execute(['uid' => $sessUserId, 'f1' => $file, 'f2' => $file]);
                if (!$stmtOwn->fetchColumn()) {
                    http_response_code(403);
                    echo 'Akses ditolak.';
                    exit;
                }
            } catch (\Exception $e) {
                http_response_code(403);
                echo 'Akses ditolak.';
                exit;
            }
        }

        $finfo    = finfo_open(FILEINFO_MIME_TYPE);
        $realMime = finfo_file($finfo, $fullPath);
        finfo_close($finfo);

        $allowedMimes = [
            'application/pdf',
            'application/msword',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ];
        if (!in_array($realMime, $allowedMimes)) {
            http_response_code(403);
            echo 'Tipe file tidak diizinkan.';
            exit;
        }

        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        header('Content-Type: ' . $realMime);
        header('Content-Disposition: inline; filename="' . basename($fullPath) . '"');
        header('Content-Length: ' . filesize($fullPath));
        header('Cache-Control: private, max-age=3600, must-revalidate');

        readfile($fullPath);
        exit;
    }

    /**
     * Determines and returns the appropriate Google OAuth callback URL.
     * 
     * - OOP: Method encapsulation within the AuthController helper layer.
     * - MVC: Serves as a helper for authentication flow routing logic.
     * - Connections: Utilizes system $_ENV variables, $_SERVER request details, and proxy
     *   headers to resolve HTTPS protocols and correct hostnames.
     * 
     * @return string
     */
    private function getGoogleRedirectUri() {
        $envUri = $_ENV["GOOGLE_REDIRECT_URI"] ?? "";
        $protocol = (!empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off") ? "https" : "http";
        if (isset($_SERVER["HTTP_X_FORWARDED_PROTO"]) && $_SERVER["HTTP_X_FORWARDED_PROTO"] === "https") {
            $protocol = "https";
        }

        if (!empty($envUri)) {
            if ($protocol === "https" && str_starts_with($envUri, "http://")) {
                return "https://" . substr($envUri, 7);
            }
            return $envUri;
        }

        $appUrl = $_ENV["APP_URL"] ?? "";
        if (!empty($appUrl)) {
            return rtrim($appUrl, "/") . "/auth/google/callback";
        }

        $host = $_SERVER["SERVER_NAME"] ?? $_SERVER["HTTP_HOST"] ?? "localhost:8000";
        $host = preg_replace('/[^a-zA-Z0-9.\-:]/', '', (string)$host) ?: "localhost:8000";
        return "{$protocol}://{$host}/auth/google/callback";
    }

    /**
     * Redirects the user's browser to the Google OAuth Consent screen.
     * 
     * - OOP: Encapsulated within the AuthController class.
     * - MVC: Functions as a controller route handler directing the view client out-of-app.
     * - Connections: Reads Google credentials from $_ENV and redirects the browser using header().
     * 
     * @return void
     */
    public function googleRedirect() {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        $oauthState = bin2hex(random_bytes(24));
        $_SESSION["oauth_state"] = $oauthState;

        $clientId = $_ENV["GOOGLE_CLIENT_ID"] ?? "";
        $redirectUri = urlencode($this->getGoogleRedirectUri());
        $scope = urlencode("email profile");
        
        $url = "https://accounts.google.com/o/oauth2/v2/auth?client_id=" . urlencode($clientId) . "&redirect_uri={$redirectUri}&response_type=code&scope={$scope}&access_type=online&state=" . urlencode($oauthState);
        header("Location: $url");
        exit;
    }

    /**
     * Handles the callback request redirected back from Google OAuth.
     * 
     * - OOP: Instantiates and updates the App\Models\User model with profile pictures.
     * - MVC: Controller action that accepts OAuth authorization codes, exchanges them for tokens,
     *   fetches Google profiles, maps users, sets session variables, and redirects to dashboard.
     * - Connections: Interacts with external Google APIs via cURL, queries/updates the App\Models\User model,
     *   sets up user session, sets "login_just_occurred" tracking values, and handles "remember_google" cookie.
     * 
     * @return void
     */
    public function googleCallback() {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        $code = $_GET["code"] ?? null;
        $state = (string)($_GET["state"] ?? "");
        $expectedState = (string)($_SESSION["oauth_state"] ?? "");
        unset($_SESSION["oauth_state"]);

        if (!$code || empty($state) || empty($expectedState) || !hash_equals($expectedState, $state)) {
            header("Location: /signin?error=auth_failed");
            exit;
        }

        $ch = curl_init("https://oauth2.googleapis.com/token");
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query([
            "client_id" => $_ENV["GOOGLE_CLIENT_ID"] ?? "",
            "client_secret" => $_ENV["GOOGLE_CLIENT_SECRET"] ?? "",
            "redirect_uri" => $this->getGoogleRedirectUri(),
            "grant_type" => "authorization_code",
            "code" => $code
        ]));
        $response = curl_exec($ch);
        curl_close($ch);
        
        $tokenData = json_decode((string)$response, true);
        if (isset($tokenData["access_token"])) {
            $ch = curl_init("https://www.googleapis.com/oauth2/v2/userinfo");
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, 15);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
            curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
            curl_setopt($ch, CURLOPT_HTTPHEADER, ["Authorization: Bearer " . $tokenData["access_token"]]);
            $profileResponse = curl_exec($ch);
            curl_close($ch);
            
            $profile = json_decode((string)$profileResponse, true);
            
            if (isset($profile["email"])) {
                $userModel = new User();
                $user = $userModel->findByEmail($profile["email"]);
                $googlePic = $profile["picture"] ?? null;
                
                if (!$user) {
                    if (\App\Services\ViewHelper::getSetting('allow_public_registration', '1') === '0') {
                        header("Location: /signin?error=registration_closed");
                        exit;
                    }
                    $infoMsg = "Akun dengan email " . $profile["email"] . " tidak ditemukan. Silakan mendaftar terlebih dahulu untuk menggunakan layanan siCare.";
                    header("Location: /signup?info=" . urlencode($infoMsg));
                    exit;
                }
                if (array_key_exists("email_verified_at", $user) && empty($user["email_verified_at"])) {
                    try {
                        $db = \App\Config\Database::getInstance()->getConnection();
                        $db->prepare("UPDATE users SET email_verified_at = NOW(), email_verification_token = NULL, email_verification_expires_at = NULL WHERE id = ?")->execute([$user["id"]]);
                    } catch (\Exception $e) {}
                }
                if (!empty($user["is_deleted"]) || !empty($user["is_suspended"])) {
                    header("Location: /signin?error=account_suspended");
                    exit;
                }

                $resolvedPic = resolveProfilePicture($profile["email"], $googlePic);
                $userModel->updateProfilePicture($user["id"], $resolvedPic);
                $user["profile_picture"] = $resolvedPic;

                if ($user) {
                    if (PHP_SAPI !== "cli") {
                        session_regenerate_id(true);
                    }
                    $_SESSION["user_id"] = $user["id"];
                    $_SESSION["role"] = $user["role"];
                    $_SESSION["role_id"] = $user["role_id"] ?? null;
                    $_SESSION["department_id"] = $user["department_id"] ?? null;
                    $_SESSION["name"] = trim($user["first_name"] . " " . ($user["last_name"] ?? ""));
                    $_SESSION["email"] = $user["email"];
                    $_SESSION["profile_picture"] = $user["profile_picture"] ?? null;
                    $_SESSION["login_just_occurred"] = true;
                    
                    // Generate JWT Token for CRUD authorization
                    $jwtPayload = [
                        "user_id" => $user["id"],
                        "name" => $user["first_name"] . " " . $user["last_name"],
                        "email" => $user["email"],
                        "role" => $user["role"]
                    ];
                    $jwtToken = \App\Config\JwtHelper::createToken($jwtPayload);
                    $_SESSION["jwt_token"] = $jwtToken;

                    // Set dynamic database flag for login tracking
                    try {
                        $db = \App\Config\Database::getInstance()->getConnection();
                        $db->prepare("UPDATE users SET login_just_occurred = 1 WHERE id = ?")->execute([$user["id"]]);
                    } catch (\Exception $e) {
                        // Fail-safe
                    }
                    
                    // Set secure and samesite cookie parameters correctly
                    $isSecure = (!empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off") || (isset($_SERVER["HTTP_X_FORWARDED_PROTO"]) && $_SERVER["HTTP_X_FORWARDED_PROTO"] === "https");
                    
                    // Set JWT token cookie
                    if (PHP_VERSION_ID >= 70300) {
                        setcookie("jwt_token", $jwtToken, [
                            "expires" => time() + 604800,
                            "path" => "/",
                            "domain" => "",
                            "secure" => $isSecure,
                            "httponly" => false,
                            "samesite" => "Lax"
                        ]);
                        setcookie("login_just_occurred", "1", [
                            "expires" => time() + 300,
                            "path" => "/",
                            "domain" => "",
                            "secure" => $isSecure,
                            "httponly" => false,
                            "samesite" => "Lax"
                        ]);
                    } else {
                        setcookie("jwt_token", $jwtToken, time() + 604800, "/; SameSite=Lax", "", $isSecure, false);
                        setcookie("login_just_occurred", "1", time() + 300, "/; SameSite=Lax", "", $isSecure, false);
                    }
                    
                    if (isset($_COOKIE["remember_google"]) && $_COOKIE["remember_google"] === "1") {
                        $_SESSION["remember_me"] = true;
                        $_SESSION["login_time"] = time();
                        
                        // Clear the cookie immediately
                        setcookie("remember_google", "", time() - 3600, "/");
                        
                        // Explicitly send a persistent cookie (7 days)
                        $params = session_get_cookie_params();
                        setcookie(
                            session_name(),
                            session_id(),
                            [
                                "expires" => time() + 7 * 86400,
                                "path" => $params["path"] ?: "/",
                                "domain" => $params["domain"] ?? "",
                                "secure" => $isSecure,
                                "httponly" => true,
                                "samesite" => "Lax"
                            ]
                        );
                    }
    
                    header("Location: /dashboard");
                    exit;
                }
            }
        }
        
        header("Location: /signin?error=google_auth_failed");
        exit;
    }

    /**
     * Updates the authenticated user's profile information.
     * 
     * - OOP: Interacts with the shared Database connection singleton object.
     * - MVC: Controller handler for profile update forms, processing incoming fields
     *   and returning structured JSON response results.
     * - Connections: Authenticates session, validates if the email is taken by other users in the DB,
     *   optionally validates/updates password hash, and updates the local session variables.
     * 
     * @return void
     */
    public function saveProfile() {
        header("Content-Type: application/json");
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        if (!isset($_SESSION["user_id"])) {
            echo json_encode(["success" => false, "message" => "Akses ditolak."]);
            return;
        }

        // CSRF Token Validation
        $csrfToken = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        if (empty($csrfToken) || !hash_equals($_SESSION['csrf_token'] ?? '', $csrfToken)) {
            echo json_encode(["success" => false, "message" => "Token CSRF tidak valid atau kedaluwarsa. Silakan muat ulang halaman."]);
            return;
        }

        $userId = $_SESSION["user_id"];
        $phone = $_POST["no_telepon"] ?? "";
        $domisili = $_POST["alamat_domisili"] ?? "";
        $emailCadangan = trim($_POST["email_cadangan"] ?? ($_POST["email"] ?? ""));
        $lat = isset($_POST["home_latitude"]) && $_POST["home_latitude"] !== "" ? (float)$_POST["home_latitude"] : null;
        $lng = isset($_POST["home_longitude"]) && $_POST["home_longitude"] !== "" ? (float)$_POST["home_longitude"] : null;

        if (empty($phone) || empty($domisili)) {
            echo json_encode(["success" => false, "message" => "Nomor telepon dan alamat domisili wajib diisi."]);
            return;
        }

        $phoneMsg = "";
        $formattedPhone = validate_and_format_phone($phone, $phoneMsg);
        if ($formattedPhone === false) {
            echo json_encode(["success" => false, "message" => $phoneMsg]);
            return;
        }

        try {
            $db = \App\Config\Database::getInstance()->getConnection();
            
            // If backup email is provided, validate and check if already taken by another user
            if (!empty($emailCadangan)) {
                if (!filter_var($emailCadangan, FILTER_VALIDATE_EMAIL)) {
                    echo json_encode(["success" => false, "message" => "Format email cadangan tidak valid."]);
                    return;
                }
                $cleanBackup = strtolower(trim($emailCadangan));
                $stmt = $db->prepare("SELECT id FROM users WHERE LOWER(email) = :email AND id != :id UNION SELECT user_id as id FROM user_emails WHERE LOWER(email) = :email2 AND user_id != :id2 LIMIT 1");
                $stmt->execute(["email" => $cleanBackup, "id" => $userId, "email2" => $cleanBackup, "id2" => $userId]);
                if ($stmt->fetch()) {
                    echo json_encode(["success" => false, "message" => "Email cadangan sudah terdaftar oleh pengguna lain."]);
                    return;
                }
            }

            $password = $_POST["password"] ?? "";

            $query = "UPDATE users SET no_telepon = :phone, alamat_domisili = :domisili, home_latitude = :lat, home_longitude = :lng, updated_at = NOW()";
            $params = [
                "phone" => $formattedPhone,
                "domisili" => $domisili,
                "lat" => $lat,
                "lng" => $lng,
                "id" => $userId
            ];

            if (!empty($password)) {
                // Validate password strength
                $pwError = "";
                if (!validate_password_strength($password, $pwError)) {
                    echo json_encode(["success" => false, "message" => $pwError]);
                    return;
                }
                $password_hash = password_hash($password, PASSWORD_DEFAULT);
                $query .= ", password_hash = :password_hash";
                $params["password_hash"] = $password_hash;
            }

            $query .= " WHERE id = :id";

            $stmt = $db->prepare($query);
            $stmt->execute($params);

            if (!empty($password)) {
                purge_user_sessions($db, $userId, session_id(), true);
                if (PHP_SAPI !== "cli") {
                    session_regenerate_id(true);
                }
            }

            // Update backup email in user_emails
            if (!empty($emailCadangan)) {
                $cleanBackup = strtolower(trim($emailCadangan));
                $curPrimary = $db->prepare("SELECT email FROM users WHERE id = :id LIMIT 1");
                $curPrimary->execute(['id' => $userId]);
                $primaryEmail = strtolower($curPrimary->fetchColumn() ?: '');

                if ($cleanBackup !== $primaryEmail) {
                    $delStmt = $db->prepare("DELETE FROM user_emails WHERE user_id = :uid AND label = 'cadangan'");
                    $delStmt->execute(['uid' => $userId]);

                    $insStmt = $db->prepare("INSERT INTO user_emails (id, user_id, email, label, is_primary) VALUES (UUID(), :uid, :email, 'cadangan', 0)");
                    $insStmt->execute(['uid' => $userId, 'email' => $cleanBackup]);
                }
            }

            echo json_encode(["success" => true, "message" => "Profil berhasil diperbarui."]);
        } catch (\Exception $e) {
            echo json_encode(["success" => false, "message" => "Kesalahan server: " . $e->getMessage()]);
        }
    }

    /**
     * Destroys the active session and logs out the current user.
     * 
     * - OOP: Standard routing controller action.
     * - MVC: Controller layer logic to clean session state and trigger browser redirects.
     * - Connections: Calls session_start(), session_destroy(), and issues a Location redirect.
     * 
     * @return void
     */
    public function logout() {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        
        $userId = $_SESSION["user_id"] ?? null;
        if ($userId) {
            try {
                $db = \App\Config\Database::getInstance()->getConnection();
                $db->prepare("UPDATE users SET remember_token = NULL WHERE id = ?")->execute([$userId]);
            } catch (\Exception $e) {
                // Fail-safe
            }
        }
        
        // Hapus cookie remember_me_token
        setcookie("remember_me_token", "", time() - 3600, "/");
        
        // Hapus cookie jwt_token
        setcookie("jwt_token", "", time() - 3600, "/");
        
        // Hapus session
        $_SESSION = [];
        if (ini_get("session.use_cookies")) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000,
                $params["path"], $params["domain"],
                $params["secure"], $params["httponly"]
            );
        }
        session_destroy();
        header("Location: /");
        exit;
    }

    /**
     * Initiates user impersonation/simulation for Super Admins.
     * 
     * - OOP: Interacts with PDO database connection and session state models.
     * - MVC: Controller action executing authorization checks, querying user profiles,
     *   storing original admin states, and switching active session data to target users.
     * - Connections: Requires superadmin role/privileges, updates session variables, fetches target
     *   user records from the DB, generates Gravatar URL fallback if profile picture is empty,
     *   and responds with a redirection URL.
     * 
     * @return void
     */
    public function impersonate() {
        header("Content-Type: application/json");
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        if (!verify_csrf_token()) {
            echo json_encode(["success" => false, "message" => "Token CSRF tidak valid."]);
            return;
        }
        
        // Impersonation is only allowed for Super Admins
        $isSuperAdmin = ($_SESSION["role"] ?? "") === "superadmin" || ($_SESSION["original_role"] ?? "") === "superadmin";
        if (!$isSuperAdmin) {
            echo json_encode(["success" => false, "message" => "Akses ditolak. Hanya Super Admin yang diizinkan melakukan simulasi login."]);
            return;
        }

        $targetUserId = $_POST["user_id"] ?? "";
        if (empty($targetUserId)) {
            echo json_encode(["success" => false, "message" => "ID pengguna wajib diisi."]);
            return;
        }

        try {
            $db = \App\Config\Database::getInstance()->getConnection();
            $stmt = $db->prepare("SELECT * FROM users WHERE id = :id AND is_deleted = 0 AND is_suspended = 0 LIMIT 1");
            $stmt->execute(["id" => $targetUserId]);
            $targetUser = $stmt->fetch(\PDO::FETCH_ASSOC);

            if (!$targetUser) {
                echo json_encode(["success" => false, "message" => "Pengguna tidak ditemukan atau tidak aktif."]);
                return;
            }

            if (PHP_SAPI !== "cli") {
                session_regenerate_id(true);
            }

            // Save original session data if we aren't already impersonating
            if (!isset($_SESSION["original_user_id"])) {
                $_SESSION["original_user_id"] = $_SESSION["user_id"];
                $_SESSION["original_role"]    = $_SESSION["role"];
                $_SESSION["original_role_id"] = $_SESSION["role_id"] ?? null;
                $_SESSION["original_department_id"] = $_SESSION["department_id"] ?? null;
                $_SESSION["original_name"]    = $_SESSION["name"];
                $_SESSION["original_email"]   = $_SESSION["email"];
                $_SESSION["original_profile_picture"] = $_SESSION["profile_picture"] ?? null;
            }

            // Set session to target user
            $_SESSION["user_id"] = $targetUser["id"];
            $_SESSION["role"] = $targetUser["role"];
            $_SESSION["role_id"] = $targetUser["role_id"];
            $_SESSION["department_id"] = $targetUser["department_id"];
            $_SESSION["name"] = $targetUser["first_name"] . " " . $targetUser["last_name"];
            $_SESSION["email"] = $targetUser["email"];
            
            $pp = $targetUser["profile_picture"];
            if (empty($pp)) {
                $hash = md5(strtolower(trim($targetUser["email"])));
                $pp = "https://www.gravatar.com/avatar/{$hash}?d=identicon&s=200";
            }
            $_SESSION["profile_picture"] = $pp;

            // Rotate JWT & CSRF tokens to bind to the impersonated user_id
            $jwtToken = \App\Config\JwtHelper::createToken([
                "user_id" => $targetUser["id"],
                "name" => $_SESSION["name"],
                "email" => $targetUser["email"],
                "role" => $targetUser["role"]
            ]);
            $_SESSION["jwt_token"] = $jwtToken;
            $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
            $isSecure = (!empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off") || (isset($_SERVER["HTTP_X_FORWARDED_PROTO"]) && $_SERVER["HTTP_X_FORWARDED_PROTO"] === "https");
            if (PHP_SAPI !== "cli") {
                setcookie("jwt_token", $jwtToken, [
                    "expires" => time() + 604800,
                    "path" => "/",
                    "domain" => "",
                    "secure" => $isSecure,
                    "httponly" => false,
                    "samesite" => "Lax"
                ]);
            }

            echo json_encode(["success" => true, "redirect" => "/dashboard"]);
        } catch (\Exception $e) {
            echo json_encode(["success" => false, "message" => "Terjadi kesalahan saat simulasi login."]);
        }
    }

    /**
     * Terminates the simulation/impersonation mode and restores original Super Admin session.
     * 
     * - OOP: Controller encapsulated method.
     * - MVC: Controller action restoring system state models.
     * - Connections: Resets session values back to original Super Admin properties and cleans
     *   up temporary session storage markers, redirecting to user management page.
     * 
     * @return void
     */
    public function stopImpersonating() {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        if (isset($_SESSION["original_user_id"])) {
            if (PHP_SAPI !== "cli") {
                session_regenerate_id(true);
            }
            // Restore original session data
            $_SESSION["user_id"] = $_SESSION["original_user_id"];
            $_SESSION["role"]    = $_SESSION["original_role"];
            $_SESSION["role_id"] = $_SESSION["original_role_id"] ?? null;
            $_SESSION["department_id"] = $_SESSION["original_department_id"] ?? null;
            $_SESSION["name"]    = $_SESSION["original_name"];
            $_SESSION["email"]   = $_SESSION["original_email"];
            $_SESSION["profile_picture"] = $_SESSION["original_profile_picture"];

            // Clean up original session markers
            unset($_SESSION["original_user_id"]);
            unset($_SESSION["original_role"]);
            unset($_SESSION["original_role_id"]);
            unset($_SESSION["original_department_id"]);
            unset($_SESSION["original_name"]);
            unset($_SESSION["original_email"]);
            unset($_SESSION["original_profile_picture"]);

            $jwtToken = \App\Config\JwtHelper::createToken([
                "user_id" => $_SESSION["user_id"],
                "name" => $_SESSION["name"],
                "email" => $_SESSION["email"],
                "role" => $_SESSION["role"]
            ]);
            $_SESSION["jwt_token"] = $jwtToken;
            $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
            $isSecure = (!empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off") || (isset($_SERVER["HTTP_X_FORWARDED_PROTO"]) && $_SERVER["HTTP_X_FORWARDED_PROTO"] === "https");
            if (PHP_SAPI !== "cli") {
                setcookie("jwt_token", $jwtToken, [
                    "expires" => time() + 604800,
                    "path" => "/",
                    "domain" => "",
                    "secure" => $isSecure,
                    "httponly" => false,
                    "samesite" => "Lax"
                ]);
            }

            header("Location: /superadmin/users");
            exit;
        }

        header("Location: /dashboard");
        exit;
    }

    /**
     * Records the user's login geographical location, IP address, and user agent.
     * 
     * - OOP: Interacts with Database connection singleton and PDO statements.
     * - MVC: Controller endpoint returning JSON response status.
     * - Connections: Reads request JSON inputs, gets server $_SERVER remote variables,
     *   inserts entries into the login_logs DB table, verifies session/cookie login status flags,
     *   and clears the login_just_occurred flags.
     * 
     * @return void
     */
    public function recordLoginLocation() {
        header("Content-Type: application/json");
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        if (!isset($_SESSION["user_id"])) {
            echo json_encode(["success" => false, "message" => "Akses ditolak. Silakan masuk terlebih dahulu."]);
            return;
        }

        if (!verify_csrf_token()) {
            echo json_encode(["success" => false, "message" => "Token CSRF tidak valid."]);
            return;
        }

        // Parse JSON input or POST parameters
        $input = json_decode(file_get_contents("php://input"), true) ?: $_POST;
        $lat = (isset($input["lat"]) && $input["lat"] !== "") ? (float)$input["lat"] : null;
        $lng = (isset($input["lng"]) && $input["lng"] !== "") ? (float)$input["lng"] : null;

        $userId = $_SESSION["user_id"];
        $ipAddress = $_SERVER["REMOTE_ADDR"] ?? null;
        $userAgent = $_SERVER["HTTP_USER_AGENT"] ?? null;
        
        // Generate UUID
        $uuid = sprintf("%04x%04x-%04x-%04x-%04x-%04x%04x%04x",
            mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0xffff),
            mt_rand(0, 0x0fff) | 0x4000, mt_rand(0, 0x3fff) | 0x8000,
            mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0xffff)
        );

        // Determine status
        $status = "Akses Aplikasi";
        $db = \App\Config\Database::getInstance()->getConnection();
        
        // Check database flag as the primary source of truth for login event
        $loginJustOccurredDb = false;
        try {
            $stmtCheck = $db->prepare("SELECT login_just_occurred FROM users WHERE id = :id LIMIT 1");
            $stmtCheck->execute(["id" => $userId]);
            $loginJustOccurredDb = ((int)$stmtCheck->fetchColumn() === 1);
        } catch (\Exception $e) {
            // Fail-safe
        }

        if ($loginJustOccurredDb || (isset($_COOKIE["login_just_occurred"]) && $_COOKIE["login_just_occurred"] === "1") || isset($_SESSION["login_just_occurred"])) {
            $status = "Login";
            
            // Clear all flags (db, session, cookie)
            try {
                $db->prepare("UPDATE users SET login_just_occurred = 0 WHERE id = ?")->execute([$userId]);
            } catch (\Exception $e) {
                // Fail-safe
            }
            
            $isSecure = (!empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off") || (isset($_SERVER["HTTP_X_FORWARDED_PROTO"]) && $_SERVER["HTTP_X_FORWARDED_PROTO"] === "https");
            if (PHP_VERSION_ID >= 70300) {
                setcookie("login_just_occurred", "", [
                    "expires" => time() - 3600,
                    "path" => "/",
                    "domain" => "",
                    "secure" => $isSecure,
                    "httponly" => false,
                    "samesite" => "Lax"
                ]);
            } else {
                setcookie("login_just_occurred", "", time() - 3600, "/; SameSite=Lax", "", $isSecure, false);
            }
            unset($_SESSION["login_just_occurred"]);
        }

        try {
            $db = \App\Config\Database::getInstance()->getConnection();
            $stmt = $db->prepare("
                INSERT INTO login_logs (id, user_id, latitude, longitude, ip_address, user_agent, status, login_at)
                VALUES (:id, :user_id, :latitude, :longitude, :ip_address, :user_agent, :status, NOW())
            ");
            $stmt->execute([
                "id" => $uuid,
                "user_id" => $userId,
                "latitude" => $lat,
                "longitude" => $lng,
                "ip_address" => $ipAddress,
                "user_agent" => $userAgent,
                "status" => $status
            ]);

            $_SESSION["login_location_recorded"] = true;
            echo json_encode(["success" => true, "message" => "Aktivitas akses berhasil direkam."]);
        } catch (\Exception $e) {
            echo json_encode(["success" => false, "message" => "Gagal merekam aktivitas akses: " . $e->getMessage()]);
        }
    }

    /**
     * Calculates the lockout duration in seconds based on failed login attempts.
     * 
     * - 1-9 attempts: 0 seconds (no lockout)
     * - 10-12 attempts: 15s to 150s (10th: 15s, 11th: 60s, 12th: 150s)
     * - 13-16 attempts: 2x duration of previous attempt (13th: 300s, 14th: 600s, 15th: 1200s, 16th: 2400s)
     * - 17-20 attempts: 2x duration of previous attempt (17th: 4800s, 18th: 9600s, 19th: 19200s, 20th: 38400s)
     * - >=21 attempts: blocked (-1)
     * 
     * @param int $attempts Number of failed attempts
     * @return int Lockout duration in seconds, or -1 for permanent block
     */
    private function getLockoutDuration($attempts) {
        if ($attempts < 5) {
            return 0;
        }
        if ($attempts == 5) return 15;
        if ($attempts == 6) return 60;
        if ($attempts == 7) return 150;
        if ($attempts >= 8 && $attempts <= 11) {
            return 150 * pow(2, $attempts - 7);
        }
        if ($attempts >= 12 && $attempts <= 14) {
            return 2400 * pow(2, $attempts - 11);
        }
        return -1; // -1 represents blocked (>= 15 attempts)
    }

    /**
     * Auto-login via remember_me_token cookie.
     */
    public static function processRememberMe(): void {
        if (!isset($_SESSION['user_id']) && isset($_COOKIE['remember_me_token'])) {
            $token = $_COOKIE['remember_me_token'];
            $hashedToken = hash('sha256', $token);
            try {
                $db = \App\Config\Database::getInstance()->getConnection();
                $stmt = $db->prepare("SELECT * FROM users WHERE remember_token = ? AND is_deleted = 0 AND is_suspended = 0 LIMIT 1");
                $stmt->execute([$hashedToken]);
                $user = $stmt->fetch(\PDO::FETCH_ASSOC);
                if ($user) {
                    if (PHP_SAPI !== "cli" && session_status() === PHP_SESSION_ACTIVE) {
                        session_regenerate_id(true);
                    }
                    $_SESSION["user_id"] = $user["id"];
                    $_SESSION["role"] = $user["role"];
                    $_SESSION["role_id"] = $user["role_id"] ?? null;
                    $_SESSION["department_id"] = $user["department_id"] ?? null;
                    $_SESSION["name"] = trim($user["first_name"] . " " . ($user["last_name"] ?? ""));
                    $_SESSION["email"] = $user["email"];
                    $_SESSION["profile_picture"] = $user["profile_picture"] ?? null;
                    $_SESSION["remember_me"] = true;
                    
                    $jwtPayload = [
                        "user_id" => $user["id"],
                        "name" => $user["first_name"] . " " . $user["last_name"],
                        "email" => $user["email"],
                        "role" => $user["role"]
                    ];
                    $jwtToken = \App\Config\JwtHelper::createToken($jwtPayload);
                    $_SESSION["jwt_token"] = $jwtToken;
                    
                    $isSecure = (!empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off") || (isset($_SERVER["HTTP_X_FORWARDED_PROTO"]) && $_SERVER["HTTP_X_FORWARDED_PROTO"] === "https");
                    if (PHP_VERSION_ID >= 70300) {
                        setcookie("jwt_token", $jwtToken, [
                            "expires" => time() + 604800,
                            "path" => "/",
                            "domain" => "",
                            "secure" => $isSecure,
                            "httponly" => false,
                            "samesite" => "Lax"
                        ]);
                    } else {
                        setcookie("jwt_token", $jwtToken, time() + 604800, "/; samesite=Lax", "", $isSecure, false);
                    }
                }
            } catch (\Exception $e) {
                // Fail-safe
            }
        }
    }

    /**
     * Validate profile reset token for employee profile fill page.
     */
    public static function validateProfileResetToken(string $token): array {
        try {
            $db = \App\Config\Database::getInstance()->getConnection();
            $stmt = $db->prepare("SELECT id FROM users WHERE profile_reset_token = :token LIMIT 1");
            $stmt->execute(['token' => $token]);
            $user = $stmt->fetch();
            if (!$user) {
                return ['valid' => false, 'error' => 'Tautan pengisian identitas tidak valid, sudah digunakan, atau kedaluwarsa.'];
            }
            if (isset($_SESSION['user_id']) && $user['id'] !== $_SESSION['user_id']) {
                return ['valid' => false, 'error' => 'Tautan ini diperuntukkan bagi akun lain. Silakan keluar (logout) dan masuk dengan akun yang sesuai.'];
            }
            return ['valid' => true, 'user_id' => $user['id']];
        } catch (\Exception $e) {
            return ['valid' => false, 'error' => 'Terjadi kesalahan sistem: ' . $e->getMessage()];
        }
    }

    /**
     * GET /auth/verify-email?token=... — Activate registered candidate account.
     */
    public function verifyEmail(): void {
        $rawToken = trim((string)($_GET['token'] ?? ''));
        if ($rawToken === '' || !preg_match('/^[a-f0-9]{64}$/', $rawToken)) {
            header('Location: /signin?error=invalid_verification_token');
            exit;
        }

        try {
            $db = \App\Config\Database::getInstance()->getConnection();
            $tokenHash = hash('sha256', $rawToken);
            $stmt = $db->prepare("
                SELECT id FROM users
                WHERE email_verification_token = :tok
                  AND email_verification_expires_at >= NOW()
                  AND email_verified_at IS NULL
                LIMIT 1
            ");
            $stmt->execute(['tok' => $tokenHash]);
            $uid = $stmt->fetchColumn();

            if (!$uid) {
                header('Location: /signin?error=invalid_verification_token');
                exit;
            }

            $upd = $db->prepare("
                UPDATE users
                SET email_verified_at = NOW(),
                    email_verification_token = NULL,
                    email_verification_expires_at = NULL
                WHERE id = :id
            ");
            $upd->execute(['id' => $uid]);

            header('Location: /signin?verified=1');
            exit;
        } catch (\Exception $e) {
            header('Location: /signin?error=invalid_verification_token');
            exit;
        }
    }

    /**
     * POST /superadmin/users/purge-unverified — Manual cleanup of unverified candidates.
     */
    public function purgeUnverifiedNow(): void {
        if (session_status() === PHP_SESSION_NONE) session_start();
        header('Content-Type: application/json');

        $role = $_SESSION['role'] ?? '';
        if (!isset($_SESSION['user_id']) || !in_array($role, ['superadmin', 'admin'], true)) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Akses ditolak.']);
            return;
        }

        if (!verify_csrf_token()) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Token CSRF tidak valid.']);
            return;
        }

        $purgeAll = (($_POST['purge_all'] ?? '0') === '1');
        $hours = max(1, (int)\App\Services\ViewHelper::getSetting('unverified_purge_hours', '24'));
        $deleted = User::purgeUnverifiedCandidates($hours, true, $purgeAll);

        echo json_encode([
            'success' => true,
            'deleted' => $deleted,
            'message' => "Berhasil membersihkan {$deleted} akun kandidat yang belum terverifikasi."
        ]);
    }
}

