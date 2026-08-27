<?php
/**
 * Manager Phone Access card.
 *
 * Shows the LAN URL + a scannable QR code + "Add to Home Screen" steps so the
 * manager can open the POS on a phone that is on the SAME Wi-Fi as this PC.
 *
 * The PC's Wi-Fi IP is detected at runtime, so this page stays correct even if
 * the router hands out a different IP. Open it on the PC and let the manager
 * scan the QR, or type the URL into the phone's browser once.
 */

/** Best-effort detection of this machine's primary LAN IPv4. */
function lan_ip(): string
{
    // Most reliable: ask the OS which local interface would route to the
    // internet. No packet is actually sent by a UDP "connect".
    $sock = @stream_socket_client('udp://8.8.8.8:53', $errno, $errstr, 1);
    if ($sock) {
        $name = @stream_socket_get_name($sock, false); // local "ip:port"
        @fclose($sock);
        if ($name && ($pos = strrpos($name, ':')) !== false) {
            $ip = substr($name, 0, $pos);
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) && $ip !== '127.0.0.1') {
                return $ip;
            }
        }
    }
    // Fallbacks
    $addr = $_SERVER['SERVER_ADDR'] ?? '';
    if (filter_var($addr, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) && $addr !== '127.0.0.1') {
        return $addr;
    }
    $host = gethostbyname(gethostname() ?: '');
    if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) && $host !== '127.0.0.1') {
        return $host;
    }
    return '127.0.0.1';
}

$ip   = lan_ip();
$port = (int)($_SERVER['SERVER_PORT'] ?? 8747);
$url  = "http://{$ip}:{$port}";
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Manager Phone Access · Muratina Café POS</title>
<script src="assets/js/qrcode.js"></script>
<style>
    :root {
        --bg: #f6f1ea; --card: #ffffff; --ink: #2b1d12; --muted: #7a6a5b;
        --brand: #b5651d; --brand-ink: #8a4a12; --line: #e7ddd0;
    }
    * { box-sizing: border-box; }
    body {
        margin: 0; background: var(--bg); color: var(--ink);
        font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
        display: flex; justify-content: center; padding: 24px;
    }
    .card {
        background: var(--card); border: 1px solid var(--line); border-radius: 18px;
        max-width: 720px; width: 100%; padding: 28px 30px 32px;
        box-shadow: 0 10px 30px rgba(60,40,20,.08);
    }
    .brand { display: flex; align-items: center; gap: 10px; color: var(--brand-ink); font-weight: 700; }
    .brand .dot { width: 34px; height: 34px; border-radius: 9px; background: var(--brand);
        color: #fff; display: grid; place-items: center; font-size: 18px; }
    h1 { font-size: 1.5rem; margin: 18px 0 4px; }
    .sub { color: var(--muted); margin: 0 0 22px; }
    .grid { display: grid; grid-template-columns: 220px 1fr; gap: 26px; align-items: start; }
    @media (max-width: 620px) { .grid { grid-template-columns: 1fr; } }
    .qr-wrap { text-align: center; }
    #qr { display: inline-block; padding: 12px; background: #fff; border: 1px solid var(--line); border-radius: 12px; }
    #qr svg, #qr img { width: 196px; height: 196px; display: block; }
    .qr-hint { color: var(--muted); font-size: .85rem; margin-top: 10px; }
    .url-box {
        display: flex; align-items: center; gap: 10px; margin-bottom: 6px;
        background: #faf5ee; border: 1px dashed var(--brand); border-radius: 12px; padding: 12px 14px;
    }
    .url-box code { font-size: 1.25rem; font-weight: 700; color: var(--brand-ink); word-break: break-all; }
    .copy-btn { margin-left: auto; border: 0; background: var(--brand); color: #fff; font-weight: 600;
        padding: 8px 14px; border-radius: 9px; cursor: pointer; white-space: nowrap; }
    .copy-btn:active { transform: translateY(1px); }
    h2 { font-size: 1rem; margin: 22px 0 8px; color: var(--brand-ink); }
    ol { margin: 0; padding-left: 20px; line-height: 1.65; }
    ol li { margin-bottom: 4px; }
    .note { margin-top: 22px; font-size: .85rem; color: var(--muted); border-top: 1px solid var(--line); padding-top: 14px; }
    .kbd { background: #efe7db; border-radius: 6px; padding: 1px 7px; font-weight: 600; color: var(--ink); }
</style>
</head>
<body>
<div class="card">
    <div class="brand"><span class="dot">☕</span> Muratina Café POS</div>
    <h1>Open the POS on your phone</h1>
    <p class="sub">Your phone must be on the <strong>same Wi-Fi</strong> as the café PC, and the PC must be switched on.</p>

    <div class="grid">
        <div class="qr-wrap">
            <div id="qr"></div>
            <div class="qr-hint">Scan with the phone camera</div>
        </div>

        <div>
            <div class="url-box">
                <code id="url"><?= htmlspecialchars($url, ENT_QUOTES) ?></code>
                <button class="copy-btn" id="copy">Copy</button>
            </div>
            <div class="qr-hint">…or type this address into the phone's browser.</div>

            <h2>📱 iPhone (Safari)</h2>
            <ol>
                <li>Open the address above in <strong>Safari</strong>.</li>
                <li>Tap the <strong>Share</strong> button <span class="kbd">↑</span>.</li>
                <li>Choose <strong>Add to Home Screen</strong> → <strong>Add</strong>.</li>
            </ol>

            <h2>🤖 Android (Chrome)</h2>
            <ol>
                <li>Open the address above in <strong>Chrome</strong>.</li>
                <li>Tap the <strong>⋮</strong> menu (top-right).</li>
                <li>Choose <strong>Add to Home screen</strong> → <strong>Install</strong>.</li>
            </ol>
        </div>
    </div>

    <p class="note">
        A <strong>Muratina POS</strong> icon now sits on the home screen and opens full-screen like a real app.
        If the address ever stops working, the PC's Wi-Fi IP may have changed — reopen this page on the PC
        to see the current address (or ask for a fixed IP so it never changes).
    </p>
</div>

<script>
    (function () {
        var url = <?= json_encode($url) ?>;

        // Render the QR (SVG for crisp scaling; falls back gracefully).
        try {
            var qr = qrcode(0, 'M');
            qr.addData(url);
            qr.make();
            document.getElementById('qr').innerHTML = qr.createSvgTag({ cellSize: 6, margin: 2, scalable: true });
        } catch (e) {
            document.getElementById('qr').textContent = 'QR unavailable — type the address below.';
        }

        // Copy-to-clipboard.
        var btn = document.getElementById('copy');
        btn.addEventListener('click', function () {
            navigator.clipboard && navigator.clipboard.writeText(url).then(function () {
                btn.textContent = 'Copied!';
                setTimeout(function () { btn.textContent = 'Copy'; }, 1500);
            });
        });
    })();
</script>
</body>
</html>
