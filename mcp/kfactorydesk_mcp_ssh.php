<?php
/**
 * Kurage Factory Desk — MCP（stdio）。サーバーに SSH で入って Kurage Factory Desk を呼ぶ中継
 *
 * なぜ SSH か:
 *   合言葉を HTTP で送らずに済む。サーバーを管理するのと同じ SSH で、
 *   サーバーの上のコマンド（php artisan kfactorydesk:mcp-call）を直接呼ぶ。パスワードで入るサーバー向け（sshpass が要る）。
 *
 * 登録（Claude Code）:
 *   claude mcp add kfactorydesk -s user -- php /path/to/kfactorydesk/mcp/kfactorydesk_mcp_ssh.php
 *
 * SSH の接続先とパスワードは、同じフォルダの kfactorydesk_mcp.env（SSH_HOST・SSH_PORT・SSH_USER・SSH_PASS。600 にする）から読む。
 * Claude Code の設定には書かない。別の場所に置くときは、環境変数 KFACTORYDESK_ENV_FILE で指す。
 * 1回目の呼び出しで SSH の接続を作り、10分間は使い回す（ControlMaster）。2回目からは速い。
 *
 * プロトコル: MCP stdio（JSON-RPC 2.0・1行1メッセージ）。
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// Claude Code は標準入力をソケットでつなぐので、PHP の default_socket_timeout（60秒）で fgets が切れる。待ち時間の上限を外す。
ini_set('default_socket_timeout', '-1');
stream_set_timeout(STDIN, 86400 * 365);

$envFile = getenv('KFACTORYDESK_ENV_FILE') ?: __DIR__ . '/kfactorydesk_mcp.env';
$env = [];
foreach (@file($envFile, FILE_IGNORE_NEW_LINES) ?: [] as $l) {
    if (preg_match('/^\s*([A-Z0-9_]+)\s*=\s*(.*)$/', $l, $m)) { $env[$m[1]] = trim($m[2], " \t\"'"); }
}
// 項目名は SSH_*（前の版の HETEML_SSH_* も読む）
$g = fn (string $k, string $d = '') => $env['SSH_' . $k] ?? $env['HETEML_SSH_' . $k] ?? $d;
$host = $g('HOST'); $port = $g('PORT', '22');
$user = $g('USER'); $pass = $g('PASS');
$app = getenv('KFACTORYDESK_APP_DIR') ?: '~/kfactorydesk_app';
$php = getenv('KFACTORYDESK_PHP') ?: 'php';
$client = getenv('KFACTORYDESK_MCP_CLIENT') ?: 'Claude Code（SSH）';
$ctl = sys_get_temp_dir() . '/kfactorydesk-ssh-%r@%h-%p';

function out(array $m): void { fwrite(STDOUT, json_encode($m, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n"); fflush(STDOUT); }

/** サーバーで kfactorydesk:mcp-call を動かし、1行送って1行受け取る。 */
function call_remote(string $line): array
{
    global $host, $port, $user, $pass, $app, $php, $client, $ctl;
    $remote = 'cd ' . $app . ' && ' . $php . ' artisan kfactorydesk:mcp-call --client=' . escapeshellarg($client);
    $cmd = ['sshpass', '-e', 'ssh', '-o', 'StrictHostKeyChecking=no', '-o', 'ControlMaster=auto', '-o', 'ControlPath=' . $ctl,
            '-o', 'ControlPersist=600', '-o', 'ConnectTimeout=20', '-p', $port, $user . '@' . $host, $remote];
    $p = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, ['SSHPASS' => $pass, 'PATH' => getenv('PATH') ?: '/usr/bin:/bin']);
    if (!is_resource($p)) { return [null, 'SSH を始められませんでした']; }
    fwrite($pipes[0], $line . "\n"); fclose($pipes[0]);
    $o = stream_get_contents($pipes[1]); $e = stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]); $rc = proc_close($p);
    // 返事は読み直さずにそのまま渡す（読み直すと空の {} が [] に変わり、道具の形が壊れる）
    foreach (array_reverse(explode("\n", trim((string) $o))) as $l) {
        if (is_array(json_decode($l, true))) { return [trim($l), null]; }
    }
    return [null, 'Kurage Factory Desk から返事がありませんでした（終了コード ' . $rc . '）' . ($e ? ' ' . mb_substr(trim($e), 0, 200) : '')];
}

if ($host === '' || $user === '' || $pass === '') {
    fwrite(STDERR, "kfactorydesk_mcp.env に SSH_HOST・SSH_USER・SSH_PASS がありません\n");
}
while (($line = fgets(STDIN)) !== false) {
    $line = trim($line);
    if ($line === '') { continue; }
    $msg = json_decode($line, true);
    if (!is_array($msg)) { out(['jsonrpc' => '2.0', 'id' => null, 'error' => ['code' => -32700, 'message' => 'JSON として読めません']]); continue; }
    $id = $msg['id'] ?? null;
    $method = (string) ($msg['method'] ?? '');
    if ($id === null && str_starts_with($method, 'notifications/')) { continue; }   // 通知には返事をしない
    [$raw, $err] = call_remote($line);
    if ($raw !== null) { fwrite(STDOUT, $raw . "\n"); fflush(STDOUT); continue; }
    out(['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => -32000, 'message' => $err]]);
}
