<?php
/* ============================================================================
   One Design a Time — envoi d'emails
   Par défaut : PHP mail(). Si admin/config.php fournit un bloc 'smtp', envoi
   via SMTP authentifié (Infomaniak) — méthode la plus fiable.
   Repris du send.php du site Daniel Yule.
   ============================================================================ */
declare(strict_types=1);

/* Envoie un email (texte simple, UTF-8). Renvoie true si accepté. */
function odat_mail(string $to, string $subject, string $body, string $replyTo = ''): bool {
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) return false;

    $cfg  = function_exists('cfg') ? cfg()
          : (is_file(__DIR__ . '/admin/config.php') ? (include __DIR__ . '/admin/config.php') : []);
    $smtp = (is_array($cfg) && !empty($cfg['smtp']) && is_array($cfg['smtp'])) ? $cfg['smtp'] : null;

    // Journal optionnel (débogage) : config 'mail_log' => chemin.
    if (!empty($cfg['mail_log'])) {
        @file_put_contents((string)$cfg['mail_log'],
            "==== " . date('c') . " ====\nTo: $to\nSubject: $subject\n\n$body\n\n",
            FILE_APPEND | LOCK_EX);
    }

    if ($smtp) return odat_smtp_send($smtp, $to, $replyTo, $subject, $body);

    $host = preg_replace('/^www\./', '', (string)($_SERVER['HTTP_HOST'] ?? 'onedesignatime.ch'));
    $from = 'noreply@' . $host;
    $headers  = 'From: One Design a Time <' . $from . ">\r\n";
    if ($replyTo && filter_var($replyTo, FILTER_VALIDATE_EMAIL)) $headers .= 'Reply-To: ' . $replyTo . "\r\n";
    $headers .= "MIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n";
    $enc = '=?UTF-8?B?' . base64_encode($subject) . '?=';
    return @mail($to, $enc, $body, $headers);
}

/* Client SMTP minimal (SSL 465 ou STARTTLS 587). */
function odat_smtp_send(array $s, string $to, string $replyTo, string $subject, string $body): bool {
    $host = (string)($s['host'] ?? 'mail.infomaniak.com');
    $port = (int)($s['port'] ?? 465);
    $user = (string)($s['user'] ?? '');
    $pass = (string)($s['pass'] ?? '');
    $from = (string)($s['from'] ?? $user);
    if ($user === '' || $pass === '' || $from === '') return false;

    $transport = ($port === 465) ? 'ssl://' : '';
    $fp = @stream_socket_client($transport . $host . ':' . $port, $errno, $errstr, 15,
          STREAM_CLIENT_CONNECT, stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]));
    if (!$fp) return false;
    stream_set_timeout($fp, 15);

    $read = function () use ($fp) { $d = ''; while (($l = fgets($fp, 515)) !== false) { $d .= $l; if (isset($l[3]) && $l[3] === ' ') break; } return $d; };
    $cmd  = function ($c) use ($fp, $read) { fwrite($fp, $c . "\r\n"); return $read(); };
    $is   = function ($r, $code) { return strpos((string)$r, $code) === 0; };

    if (!$is($read(), '220')) { fclose($fp); return false; }
    if (!$is($cmd('EHLO ' . $host), '250')) { fclose($fp); return false; }
    if ($port === 587) {
        if (!$is($cmd('STARTTLS'), '220')) { fclose($fp); return false; }
        if (!@stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) { fclose($fp); return false; }
        $cmd('EHLO ' . $host);
    }
    if (!$is($cmd('AUTH LOGIN'), '334')) { fclose($fp); return false; }
    if (!$is($cmd(base64_encode($user)), '334')) { fclose($fp); return false; }
    if (!$is($cmd(base64_encode($pass)), '235')) { fclose($fp); return false; }
    if (!$is($cmd('MAIL FROM:<' . $from . '>'), '250')) { fclose($fp); return false; }
    if (!$is($cmd('RCPT TO:<' . $to . '>'), '250')) { fclose($fp); return false; }
    if (!$is($cmd('DATA'), '354')) { fclose($fp); return false; }

    $enc = '=?UTF-8?B?' . base64_encode($subject) . '?=';
    $hh  = 'Date: ' . date('r') . "\r\n";
    $hh .= 'From: One Design a Time <' . $from . ">\r\n";
    $hh .= 'To: <' . $to . ">\r\n";
    if ($replyTo && filter_var($replyTo, FILTER_VALIDATE_EMAIL)) $hh .= 'Reply-To: <' . $replyTo . ">\r\n";
    $hh .= 'Subject: ' . $enc . "\r\n";
    $hh .= "MIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n";

    $data = preg_replace('/\r\n?|\n/', "\r\n", $hh . "\r\n" . $body);
    $data = preg_replace('/^\./m', '..', $data);
    fwrite($fp, $data . "\r\n.\r\n");
    $resp = $read();
    $cmd('QUIT'); fclose($fp);
    return $is($resp, '250');
}
