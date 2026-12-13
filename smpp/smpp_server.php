<?php
declare(strict_types=1);

/**
 * SMS MONSTER — SMPP server (SMPP v3.4).
 *
 * This program is the SMPP connection point for other companies. The
 * Super Admin creates a System ID (username) + password in
 * Admin -> SMPP Connections and gives the connection information
 * (host, port, system ID, password) to the company. The company binds
 * to this server (bind_receiver / bind_transceiver) and forwards SMS
 * received on the allocated numbers with deliver_sm (submit_sm is also
 * accepted). Every SMS then enters the normal system pipeline
 * automatically: user account, billing, Danger SMS, Live Terminal.
 *
 * Run it as a long-running CLI program (it must stay running):
 *   php smpp/smpp_server.php              (port from Admin settings, default 2775)
 *   php smpp/smpp_server.php --port=2775 --host=0.0.0.0
 * On a VPS keep it alive with systemd/supervisor; on Windows/XAMPP run
 * it in a terminal window. See README.md "SMPP connection".
 */

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit('Forbidden');
}

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../app/Helpers/Security.php';
require_once __DIR__ . '/../app/Helpers/PaymentFields.php';
require_once __DIR__ . '/../app/Services/SmsBillingService.php';
require_once __DIR__ . '/../app/Services/SmsSyncService.php';

// ---------- options ----------
$opts = getopt('', ['port::', 'host::']);
$pdo = Database::getConnection();
$port = isset($opts['port']) ? (int)$opts['port'] : (int)(SystemSettings::get('smpp_port', '2775') ?: 2775);
$host = isset($opts['host']) && $opts['host'] !== false ? (string)$opts['host'] : '0.0.0.0';
if ($port < 1 || $port > 65535) {
    fwrite(STDERR, "Invalid port: {$port}\n");
    exit(1);
}

function smpp_log(string $line): void
{
    $dir = __DIR__ . '/../storage/logs';
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    $msg = '[' . gmdate('Y-m-d H:i:s') . '] ' . $line;
    @file_put_contents($dir . '/smpp.log', $msg . "\n", FILE_APPEND);
    echo $msg . "\n";
}

// ---------- SMPP constants ----------
const SMPP_BIND_RECEIVER    = 0x00000001;
const SMPP_BIND_TRANSMITTER = 0x00000002;
const SMPP_SUBMIT_SM        = 0x00000004;
const SMPP_DELIVER_SM       = 0x00000005;
const SMPP_UNBIND           = 0x00000006;
const SMPP_BIND_TRANSCEIVER = 0x00000009;
const SMPP_ENQUIRE_LINK     = 0x00000015;
const SMPP_GENERIC_NACK     = 0x80000000;

const ESME_ROK        = 0x00000000;
const ESME_RINVCMDID  = 0x00000003;
const ESME_RINVBNDSTS = 0x00000004;
const ESME_RSYSERR    = 0x00000008;
const ESME_RBINDFAIL  = 0x0000000D;
const ESME_RINVPASWD  = 0x0000000E;
const ESME_RINVSYSID  = 0x0000000F;

function smpp_pdu(int $commandId, int $status, int $sequence, string $body = ''): string
{
    return pack('NNNN', 16 + strlen($body), $commandId, $status, $sequence) . $body;
}

/** Read a null-terminated string from $buf at $pos (advances $pos). */
function smpp_cstr(string $buf, int &$pos): string
{
    $end = strpos($buf, "\0", $pos);
    if ($end === false) {
        $value = substr($buf, $pos);
        $pos = strlen($buf);
        return $value;
    }
    $value = substr($buf, $pos, $end - $pos);
    $pos = $end + 1;
    return $value;
}

function smpp_u8(string $buf, int &$pos): int
{
    $value = $pos < strlen($buf) ? ord($buf[$pos]) : 0;
    $pos++;
    return $value;
}

/** Decode GSM 03.38 7-bit packed text ($septets = character count). */
function smpp_gsm7_decode(string $bytes, int $septets): string
{
    static $map = null;
    if ($map === null) {
        // GSM 03.38 default alphabet, septet value -> UTF-8 character.
        $map = [
            '@','£','$','¥','è','é','ù','ì','ò','Ç',"\n",'Ø','ø',"\r",'Å','å',
            'Δ','_','Φ','Γ','Λ','Ω','Π','Ψ','Σ','Θ','Ξ',"\x1B",'Æ','æ','ß','É',
            ' ','!','"','#','¤','%','&',"'",'(',')','*','+',',','-','.','/',
            '0','1','2','3','4','5','6','7','8','9',':',';','<','=','>','?',
            '¡','A','B','C','D','E','F','G','H','I','J','K','L','M','N','O',
            'P','Q','R','S','T','U','V','W','X','Y','Z','Ä','Ö','Ñ','Ü','§',
            '¿','a','b','c','d','e','f','g','h','i','j','k','l','m','n','o',
            'p','q','r','s','t','u','v','w','x','y','z','ä','ö','ñ','ü','à',
        ];
    }
    $out = '';
    $bitPos = 0;
    $totalBits = strlen($bytes) * 8;
    for ($i = 0; $i < $septets && $bitPos + 7 <= $totalBits; $i++) {
        $byteIdx = intdiv($bitPos, 8);
        $shift = $bitPos % 8;
        $value = ord($bytes[$byteIdx]) >> $shift;
        if ($shift > 1 && $byteIdx + 1 < strlen($bytes)) {
            $value |= ord($bytes[$byteIdx + 1]) << (8 - $shift);
        }
        $out .= $map[$value & 0x7F] ?? '';
        $bitPos += 7;
    }
    return $out;
}

/** Decode short_message bytes according to SMPP data_coding. */
function smpp_decode_text(string $bytes, int $dataCoding, int $smLength): string
{
    if ($bytes === '') {
        return '';
    }
    switch ($dataCoding) {
        case 8: // UCS2 (UTF-16BE)
            return mb_convert_encoding($bytes, 'UTF-8', 'UTF-16BE');
        case 3: // Latin-1
            return mb_convert_encoding($bytes, 'UTF-8', 'ISO-8859-1');
        case 0: // GSM 7-bit default alphabet
            // Many senders put plain ASCII text here unpacked; if the raw
            // bytes are already printable text, they are not packed.
            if (preg_match('/^[\x20-\x7E\r\n\t]+$/', $bytes)) {
                return $bytes;
            }
            return smpp_gsm7_decode($bytes, $smLength > 0 ? $smLength : intdiv(strlen($bytes) * 8, 7));
        default: // IA5/ASCII and anything else: take the bytes as-is
            return $bytes;
    }
}

// ---------- server ----------
$server = @stream_socket_server("tcp://{$host}:{$port}", $errno, $errstr);
if ($server === false) {
    smpp_log("SMPP server could not listen on {$host}:{$port} — {$errstr} ({$errno}). Is the port already in use or blocked?");
    exit(1);
}
stream_set_blocking($server, false);
smpp_log("SMPP server listening on {$host}:{$port} (SMPP v3.4). Waiting for company connections...");

$running = true;
if (function_exists('pcntl_signal')) {
    pcntl_async_signals(true);
    $stop = function () use (&$running): void { $running = false; };
    pcntl_signal(SIGTERM, $stop);
    pcntl_signal(SIGINT, $stop);
}

/** @var array<int, array{sock: resource, ip: string, buffer: string, account: ?array, bind_type: ?string, log_id: ?int, messages: int, last_activity: int}> $clients */
$clients = [];

function smpp_write($sock, string $data): bool
{
    $offset = 0;
    $len = strlen($data);
    while ($offset < $len) {
        $read = null;
        $write = [$sock];
        $except = null;
        if (@stream_select($read, $write, $except, 5) === false || empty($write)) {
            return false;
        }
        $written = @fwrite($sock, substr($data, $offset));
        if ($written === false || $written === 0) {
            return false;
        }
        $offset += $written;
    }
    return true;
}

function smpp_close_client(array &$clients, int $id): void
{
    if (!isset($clients[$id])) {
        return;
    }
    $client = $clients[$id];
    if ($client['log_id'] !== null) {
        try {
            Database::getConnection()->prepare(
                "UPDATE smpp_connection_logs SET disconnected_at = CURRENT_TIMESTAMP, messages_received = ? WHERE id = ?"
            )->execute([$client['messages'], $client['log_id']]);
        } catch (Throwable $e) {
        }
    }
    smpp_log("Disconnected {$client['ip']}" . ($client['account'] ? " (system_id {$client['account']['system_id']}, {$client['messages']} SMS)" : ''));
    @fclose($client['sock']);
    unset($clients[$id]);
}

function smpp_handle_bind(array &$client, int $commandId, int $sequence, string $body): void
{
    $pos = 0;
    $systemId = smpp_cstr($body, $pos);
    $password = smpp_cstr($body, $pos);
    $bindType = [SMPP_BIND_RECEIVER => 'receiver', SMPP_BIND_TRANSMITTER => 'transmitter', SMPP_BIND_TRANSCEIVER => 'transceiver'][$commandId] ?? 'transceiver';
    $respId = $commandId | 0x80000000;

    $account = null;
    $status = ESME_ROK;
    try {
        $st = Database::getConnection()->prepare(
            "SELECT * FROM smpp_accounts WHERE system_id = ? LIMIT 1"
        );
        $st->execute([$systemId]);
        $account = $st->fetch() ?: null;
    } catch (Throwable $e) {
        $status = ESME_RSYSERR;
    }

    if ($status === ESME_ROK) {
        if ($account === null) {
            $status = ESME_RINVSYSID;
        } elseif ($account['status'] !== 'active') {
            $status = ESME_RBINDFAIL;
        } elseif (!password_verify($password, (string)$account['password_hash'])) {
            $status = ESME_RINVPASWD;
        } elseif (!empty($account['allowed_ip'])) {
            $allowed = array_filter(array_map('trim', explode(',', (string)$account['allowed_ip'])));
            if ($allowed && !in_array($client['ip'], $allowed, true)) {
                $status = ESME_RBINDFAIL;
            }
        }
    }

    if ($status !== ESME_ROK) {
        smpp_log("Bind rejected from {$client['ip']} system_id '{$systemId}' ({$bindType}), status 0x" . dechex($status));
        smpp_write($client['sock'], smpp_pdu($respId, $status, $sequence, "SMSMONSTER\0"));
        return;
    }

    $client['account'] = $account;
    $client['bind_type'] = $bindType;
    try {
        $pdo = Database::getConnection();
        $pdo->prepare("UPDATE smpp_accounts SET last_bind_at = CURRENT_TIMESTAMP, last_seen_at = CURRENT_TIMESTAMP WHERE id = ?")
            ->execute([$account['id']]);
        $pdo->prepare("INSERT INTO smpp_connection_logs (smpp_account_id, system_id, ip_address, bind_type) VALUES (?, ?, ?, ?)")
            ->execute([$account['id'], $systemId, $client['ip'], $bindType]);
        $client['log_id'] = (int)$pdo->lastInsertId();
    } catch (Throwable $e) {
    }
    smpp_log("Bound {$client['ip']} system_id '{$systemId}' ({$bindType}) — company connected.");
    // system_id + sc_interface_version TLV (SMPP 3.4)
    smpp_write($client['sock'], smpp_pdu($respId, ESME_ROK, $sequence, "SMSMONSTER\0" . pack('nnC', 0x0210, 1, 0x34)));
}

function smpp_handle_message(array &$client, int $commandId, int $sequence, string $body): void
{
    $respId = $commandId | 0x80000000;
    if ($client['account'] === null) {
        smpp_write($client['sock'], smpp_pdu($respId, ESME_RINVBNDSTS, $sequence, "\0"));
        return;
    }

    $pos = 0;
    smpp_cstr($body, $pos);            // service_type
    smpp_u8($body, $pos);              // source_addr_ton
    smpp_u8($body, $pos);              // source_addr_npi
    $sourceAddr = smpp_cstr($body, $pos);
    smpp_u8($body, $pos);              // dest_addr_ton
    smpp_u8($body, $pos);              // dest_addr_npi
    $destAddr = smpp_cstr($body, $pos);
    smpp_u8($body, $pos);              // esm_class
    smpp_u8($body, $pos);              // protocol_id
    smpp_u8($body, $pos);              // priority_flag
    smpp_cstr($body, $pos);            // schedule_delivery_time
    smpp_cstr($body, $pos);            // validity_period
    smpp_u8($body, $pos);              // registered_delivery
    smpp_u8($body, $pos);              // replace_if_present_flag
    $dataCoding = smpp_u8($body, $pos);
    smpp_u8($body, $pos);              // sm_default_msg_id
    $smLength = smpp_u8($body, $pos);
    $shortMessage = substr($body, $pos, $smLength);
    $pos += strlen($shortMessage);

    // Optional TLV parameters; message_payload (0x0424) carries long text.
    $payload = null;
    while ($pos + 4 <= strlen($body)) {
        $tag = unpack('n', substr($body, $pos, 2))[1];
        $len = unpack('n', substr($body, $pos + 2, 2))[1];
        $value = substr($body, $pos + 4, $len);
        if ($tag === 0x0424) {
            $payload = $value;
        }
        $pos += 4 + $len;
    }

    $textBytes = ($payload !== null && $payload !== '') ? $payload : $shortMessage;
    $text = smpp_decode_text($textBytes, $dataCoding, $smLength);
    $destDigits = preg_replace('/\D+/', '', $destAddr);
    $sender = trim($sourceAddr) !== '' ? trim($sourceAddr) : 'SMS';

    $messageId = (string)time() . random_int(100, 999);
    if ($destDigits !== '' && trim($text) !== '') {
        try {
            SmsSyncService::ingestMessage(
                (int)$client['account']['provider_id'],
                '+' . $destDigits,
                $sender,
                $text,
                gmdate('Y-m-d H:i:s'),
                null,
                (int)$client['account']['id']
            );
            $client['messages']++;
            $pdo = Database::getConnection();
            $pdo->prepare("UPDATE smpp_accounts SET last_seen_at = CURRENT_TIMESTAMP, total_messages = total_messages + 1 WHERE id = ?")
                ->execute([$client['account']['id']]);
            if ($client['log_id'] !== null) {
                $pdo->prepare("UPDATE smpp_connection_logs SET messages_received = ? WHERE id = ?")
                    ->execute([$client['messages'], $client['log_id']]);
            }
            smpp_log("SMS from {$sender} to +{$destDigits} via {$client['account']['system_id']} — entered system pipeline.");
        } catch (Throwable $e) {
            smpp_log('SMS ingest failed: ' . $e->getMessage());
            smpp_write($client['sock'], smpp_pdu($respId, ESME_RSYSERR, $sequence, $messageId . "\0"));
            return;
        }
    }

    smpp_write($client['sock'], smpp_pdu($respId, ESME_ROK, $sequence, $messageId . "\0"));
}

while ($running) {
    $read = [$server];
    foreach ($clients as $client) {
        $read[] = $client['sock'];
    }
    $write = null;
    $except = null;
    $ready = @stream_select($read, $write, $except, 5);
    if ($ready === false) {
        continue;
    }

    foreach ($read as $sock) {
        if ($sock === $server) {
            $conn = @stream_socket_accept($server, 0, $peer);
            if ($conn !== false) {
                stream_set_blocking($conn, false);
                $ip = explode(':', (string)$peer)[0];
                $clients[(int)$conn] = [
                    'sock' => $conn,
                    'ip' => $ip,
                    'buffer' => '',
                    'account' => null,
                    'bind_type' => null,
                    'log_id' => null,
                    'messages' => 0,
                    'last_activity' => time(),
                ];
                smpp_log("Connection from {$ip}, waiting for bind...");
            }
            continue;
        }

        $id = (int)$sock;
        if (!isset($clients[$id])) {
            continue;
        }
        $data = @fread($sock, 16384);
        if ($data === false || ($data === '' && feof($sock))) {
            smpp_close_client($clients, $id);
            continue;
        }
        if ($data === '') {
            continue;
        }
        $clients[$id]['buffer'] .= $data;
        $clients[$id]['last_activity'] = time();

        // Process every complete PDU in the buffer.
        while (isset($clients[$id]) && strlen($clients[$id]['buffer']) >= 16) {
            $header = unpack('Nlength/Ncommand/Nstatus/Nsequence', substr($clients[$id]['buffer'], 0, 16));
            $length = (int)$header['length'];
            if ($length < 16 || $length > 1048576) {
                smpp_log("Invalid PDU length {$length} from {$clients[$id]['ip']}, closing.");
                smpp_close_client($clients, $id);
                break;
            }
            if (strlen($clients[$id]['buffer']) < $length) {
                break; // wait for the rest
            }
            $pdu = substr($clients[$id]['buffer'], 0, $length);
            $clients[$id]['buffer'] = substr($clients[$id]['buffer'], $length);
            $commandId = (int)$header['command'];
            $sequence = (int)$header['sequence'];
            $body = substr($pdu, 16);

            switch ($commandId) {
                case SMPP_BIND_RECEIVER:
                case SMPP_BIND_TRANSMITTER:
                case SMPP_BIND_TRANSCEIVER:
                    smpp_handle_bind($clients[$id], $commandId, $sequence, $body);
                    break;
                case SMPP_DELIVER_SM:
                case SMPP_SUBMIT_SM:
                    smpp_handle_message($clients[$id], $commandId, $sequence, $body);
                    break;
                case SMPP_ENQUIRE_LINK:
                    smpp_write($sock, smpp_pdu(SMPP_ENQUIRE_LINK | 0x80000000, ESME_ROK, $sequence));
                    break;
                case SMPP_UNBIND:
                    smpp_write($sock, smpp_pdu(SMPP_UNBIND | 0x80000000, ESME_ROK, $sequence));
                    smpp_close_client($clients, $id);
                    break;
                default:
                    smpp_write($sock, smpp_pdu(SMPP_GENERIC_NACK, ESME_RINVCMDID, $sequence));
                    break;
            }
        }
    }

    // Drop connections idle for over 10 minutes (companies send
    // enquire_link regularly; silence means the link is dead).
    $now = time();
    foreach (array_keys($clients) as $id) {
        if ($now - $clients[$id]['last_activity'] > 600) {
            smpp_log("Idle timeout for {$clients[$id]['ip']}, closing.");
            smpp_close_client($clients, $id);
        }
    }
}

foreach (array_keys($clients) as $id) {
    smpp_close_client($clients, $id);
}
fclose($server);
smpp_log('SMPP server stopped.');
