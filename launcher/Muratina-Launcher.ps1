# Muratina Café POS Desktop Launcher
# Starts MySQL + the PHP built-in server if not already running, then opens the
# app in a dedicated browser app window (no tabs/address bar) so it feels like
# a desktop app.

$ErrorActionPreference = 'SilentlyContinue'

$phpExe    = 'C:\laragon\bin\php\php-8.5.1-nts-Win32-vs17-x64\php.exe'
$mysqlExe  = 'C:\laragon\bin\mysql\mysql-8.4.3-winx64\bin\mysqld.exe'
$mysqlData = 'C:\laragon\data\mysql-8.4'
$appDir    = 'C:\laragon\www\Muratinacaffe-main'
$port      = 8747
$appUrl    = "http://127.0.0.1:$port"

function Test-Port($p) {
    $client = New-Object System.Net.Sockets.TcpClient
    try {
        $client.Connect('127.0.0.1', $p)
        $client.Close()
        return $true
    } catch { return $false }
}

# 1. Ensure MySQL is running
if (-not (Test-Port 3306)) {
    Start-Process -FilePath $mysqlExe -ArgumentList "--datadir=`"$mysqlData`"" -WindowStyle Hidden
    $tries = 0
    while (-not (Test-Port 3306) -and $tries -lt 30) { Start-Sleep -Milliseconds 500; $tries++ }
}

# 2. Ensure the app server is running
# Bind to 0.0.0.0 so other devices on the same Wi-Fi (e.g. the manager's phone)
# can reach the app at http://<this-PC-LAN-IP>:$port, not just this PC.
if (-not (Test-Port $port)) {
    $env:PHP_CLI_SERVER_WORKERS = '8'
    Start-Process -FilePath $phpExe `
        -ArgumentList "-S", "0.0.0.0:$port", "-t", "`"$appDir`"", "`"$appDir\launcher\router.php`"" `
        -WorkingDirectory $appDir -WindowStyle Hidden
    $tries = 0
    while (-not (Test-Port $port) -and $tries -lt 30) { Start-Sleep -Milliseconds 500; $tries++ }
}

# 3. Open in an app-mode window (Edge preferred, Chrome fallback)
$edge   = "C:\Program Files (x86)\Microsoft\Edge\Application\msedge.exe"
$chrome = "C:\Program Files\Google\Chrome\Application\chrome.exe"

# --force-device-scale-factor=1 opens the app at a true 100% regardless of the
# Windows display-scaling setting (e.g. 125%), so the UI is not zoomed.
if (Test-Path $edge) {
    Start-Process -FilePath $edge -ArgumentList "--app=$appUrl", "--force-device-scale-factor=1"
} elseif (Test-Path $chrome) {
    Start-Process -FilePath $chrome -ArgumentList "--app=$appUrl", "--force-device-scale-factor=1"
} else {
    Start-Process $appUrl
}
