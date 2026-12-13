<?php

namespace App\Services;

use Throwable;

/**
 * SmtpMailer — Lightweight native PHP SMTP client (zero Composer dependencies).
 * Reads SMTP configuration from cached ViewHelper::getAllSettings().
 */
class SmtpMailer {
    private const TIMEOUT_SEC = 8;

    public static function isConfigured(): bool {
        $cfg = ViewHelper::getAllSettings();
        $host = trim((string)($cfg['smtp_host'] ?? ''));
        $port = (int)($cfg['smtp_port'] ?? 0);
        $from = trim((string)($cfg['smtp_from_address'] ?? ''));
        return ($host !== '' && $port > 0 && filter_var($from, FILTER_VALIDATE_EMAIL) !== false);
    }

    private static function sanitizeHeaderValue(string $value): string {
        return trim(str_replace(["\r", "\n", "\0"], '', $value));
    }

    private static function readResponse($fp): array {
        $data = '';
        $code = 0;
        while (!feof($fp)) {
            $line = fgets($fp, 515);
            if ($line === false) {
                break;
            }
            $data .= $line;
            if (preg_match('/^(\d{3})([ -])/', $line, $m)) {
                $code = (int)$m[1];
                if ($m[2] === ' ') {
                    break;
                }
            } else {
                break;
            }
        }
        return [$code, $data];
    }

    private static function sendCommand($fp, string $command, array $expectedCodes): array {
        fwrite($fp, $command . "\r\n");
        [$code, $resp] = self::readResponse($fp);
        if (!in_array($code, $expectedCodes, true)) {
            return [false, "SMTP error ({$code}): " . trim($resp)];
        }
        return [true, $resp];
    }

    public static function send(string $toEmail, string $toName, string $subject, string $htmlBody): array {
        $toEmail = self::sanitizeHeaderValue($toEmail);
        if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'error' => 'Alamat email penerima tidak valid.'];
        }

        $cfg = ViewHelper::getAllSettings();
        $host = self::sanitizeHeaderValue((string)($cfg['smtp_host'] ?? ''));
        $port = (int)($cfg['smtp_port'] ?? 587);
        $enc = strtolower(trim((string)($cfg['smtp_encryption'] ?? 'tls')));
        $user = self::sanitizeHeaderValue((string)($cfg['smtp_username'] ?? ''));
        $pass = (string)($cfg['smtp_password'] ?? '');
        $fromAddr = self::sanitizeHeaderValue((string)($cfg['smtp_from_address'] ?? ''));
        $fromName = self::sanitizeHeaderValue((string)($cfg['smtp_from_name'] ?? 'siCare HRMS'));

        if ($host === '' || $port <= 0 || !filter_var($fromAddr, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'error' => 'Konfigurasi SMTP server belum lengkap.'];
        }

        $transport = ($enc === 'ssl' || $port === 465) ? 'ssl://' : 'tcp://';
        $errno = 0;
        $errstr = '';

        $context = stream_context_create([
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
                'allow_self_signed' => false,
            ],
        ]);

        try {
            $fp = @stream_socket_client(
                $transport . $host . ':' . $port,
                $errno,
                $errstr,
                self::TIMEOUT_SEC,
                STREAM_CLIENT_CONNECT,
                $context
            );
            if (!$fp) {
                return ['success' => false, 'error' => "Koneksi SMTP gagal ({$errno}): {$errstr}"];
            }
            stream_set_timeout($fp, self::TIMEOUT_SEC);

            [$greetCode, $greetResp] = self::readResponse($fp);
            if ($greetCode !== 220) {
                fclose($fp);
                return ['success' => false, 'error' => 'SMTP banner ditolak: ' . trim($greetResp)];
            }

            $ehloHost = preg_replace('/[^a-zA-Z0-9.-]/', '', (string)($_SERVER['SERVER_NAME'] ?? 'localhost')) ?: 'localhost';
            [$ok, $err] = self::sendCommand($fp, "EHLO {$ehloHost}", [250]);
            if (!$ok) {
                fclose($fp);
                return ['success' => false, 'error' => $err];
            }

            if ($enc === 'tls' && $transport === 'tcp://') {
                [$ok, $err] = self::sendCommand($fp, 'STARTTLS', [220]);
                if (!$ok) {
                    fclose($fp);
                    return ['success' => false, 'error' => $err];
                }
                if (!@stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                    fclose($fp);
                    return ['success' => false, 'error' => 'Gagal mengaktifkan enkripsi STARTTLS.'];
                }
                [$ok, $err] = self::sendCommand($fp, "EHLO {$ehloHost}", [250]);
                if (!$ok) {
                    fclose($fp);
                    return ['success' => false, 'error' => $err];
                }
            }

            if ($user !== '') {
                [$ok, $err] = self::sendCommand($fp, 'AUTH LOGIN', [334]);
                if (!$ok) {
                    fclose($fp);
                    return ['success' => false, 'error' => $err];
                }
                [$ok, $err] = self::sendCommand($fp, base64_encode($user), [334]);
                if (!$ok) {
                    fclose($fp);
                    return ['success' => false, 'error' => $err];
                }
                [$ok, $err] = self::sendCommand($fp, base64_encode($pass), [235]);
                if (!$ok) {
                    fclose($fp);
                    return ['success' => false, 'error' => 'Autentikasi SMTP gagal: ' . $err];
                }
            }

            [$ok, $err] = self::sendCommand($fp, "MAIL FROM:<{$fromAddr}>", [250]);
            if (!$ok) {
                fclose($fp);
                return ['success' => false, 'error' => $err];
            }

            [$ok, $err] = self::sendCommand($fp, "RCPT TO:<{$toEmail}>", [250, 251]);
            if (!$ok) {
                fclose($fp);
                return ['success' => false, 'error' => $err];
            }

            [$ok, $err] = self::sendCommand($fp, 'DATA', [354]);
            if (!$ok) {
                fclose($fp);
                return ['success' => false, 'error' => $err];
            }

            $cleanSubject = self::sanitizeHeaderValue($subject);
            $encodedSubject = '=?UTF-8?B?' . base64_encode($cleanSubject) . '?=';
            $cleanToName = self::sanitizeHeaderValue($toName);

            $headers = [
                'Date: ' . date('r'),
                'From: =?UTF-8?B?' . base64_encode($fromName) . '?= <' . $fromAddr . '>',
                'To: ' . ($cleanToName !== '' ? '=?UTF-8?B?' . base64_encode($cleanToName) . '?= ' : '') . "<{$toEmail}>",
                'Subject: ' . $encodedSubject,
                'MIME-Version: 1.0',
                'Content-Type: text/html; charset=UTF-8',
                'Content-Transfer-Encoding: base64',
            ];

            $bodyB64 = chunk_split(base64_encode($htmlBody));
            $message = implode("\r\n", $headers) . "\r\n\r\n" . $bodyB64;
            $message = str_replace("\r\n.", "\r\n..", $message);

            fwrite($fp, $message . "\r\n.\r\n");
            [$dataCode, $dataResp] = self::readResponse($fp);
            self::sendCommand($fp, 'QUIT', [221, 250]);
            fclose($fp);

            if ($dataCode !== 250) {
                return ['success' => false, 'error' => 'Server menolak isi email: ' . trim($dataResp)];
            }
            return ['success' => true, 'error' => ''];
        } catch (Throwable $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    public static function sendVerificationEmail(string $toEmail, string $toName, string $verifyUrl, int $expireHours = 24): array {
        $cfg = ViewHelper::getAllSettings();
        $appName = htmlspecialchars((string)(($cfg['app_name'] ?? '') ?: 'siCare'), ENT_QUOTES, 'UTF-8');
        $companyName = htmlspecialchars((string)(($cfg['app_company_name'] ?? '') ?: 'Lintas Asia Group'), ENT_QUOTES, 'UTF-8');
        $safeName = htmlspecialchars($toName !== '' ? $toName : 'Kandidat', ENT_QUOTES, 'UTF-8');
        $safeUrl = htmlspecialchars($verifyUrl, ENT_QUOTES, 'UTF-8');
        $safeHours = max(1, $expireHours);

        $html = <<<HTML
<!DOCTYPE html>
<html lang="id">
<body style="font-family: Arial, sans-serif; background:#f8fafc; padding:24px; color:#1e293b;">
  <div style="max-width:560px; margin:0 auto; background:#ffffff; border-radius:12px; padding:28px; border:1px solid #e2e8f0;">
    <h2 style="margin:0 0 12px; color:#000666;">Aktivasi Akun Kandidat — {$appName}</h2>
    <p style="font-size:14px; line-height:1.6;">Halo <strong>{$safeName}</strong>,</p>
    <p style="font-size:14px; line-height:1.6;">Terima kasih telah mendaftar di portal karir <strong>{$companyName}</strong>. Klik tombol di bawah ini untuk memverifikasi alamat email Anda dan mengaktifkan akun:</p>
    <p style="margin:24px 0; text-align:center;">
      <a href="{$safeUrl}" style="display:inline-block; background:#000666; color:#ffffff; text-decoration:none; padding:12px 24px; border-radius:8px; font-weight:bold; font-size:14px;">Verifikasi &amp; Aktifkan Akun</a>
    </p>
    <p style="font-size:12px; color:#64748b; line-height:1.5;">Jika tombol tidak berfungsi, salin tautan berikut ke browser Anda:<br><a href="{$safeUrl}" style="color:#000666; word-break:break-all;">{$safeUrl}</a></p>
    <hr style="border:none; border-top:1px solid #e2e8f0; margin:20px 0;">
    <p style="font-size:12px; color:#dc2626; margin:0;">Penting: Demi menjaga keamanan dan kebersihan data, akun yang tidak diverifikasi dalam <strong>{$safeHours} jam</strong> akan dihapus otomatis oleh sistem.</p>
  </div>
</body>
</html>
HTML;

        return self::send($toEmail, $toName, "Verifikasi Email Pendaftaran — {$appName}", $html);
    }
}
