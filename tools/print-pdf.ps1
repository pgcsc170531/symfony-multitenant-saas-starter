# print-pdf.ps1 — print an HTML file to PDF with a real page footer.
#
#   powershell -ExecutionPolicy Bypass -File tools\print-pdf.ps1 -Html in.html -Out out.pdf
#   ... -FooterLeft "SALEPOINT" -FooterRight "Page {page} of {total}"
#
# Why not `msedge --print-to-pdf`? That flag can only print the browser's own
# header/footer, and its footer is the file path — useless on a document you
# hand to a client. Cascading Style Sheets cannot number pages either (Chrome
# does not implement the @page margin boxes that would do it). So we drive the
# DevTools protocol directly: Page.printToPDF takes headerTemplate and
# footerTemplate, which is the only way to get "Page 2 of 7" in the margin.
#
# Requires Edge or Chrome. No packages.

param(
    [Parameter(Mandatory = $true)][string]$Html,
    [Parameter(Mandatory = $true)][string]$Out,
    [string]$FooterLeft  = 'SALEPOINT',
    [string]$FooterRight = 'Page {page} of {total}'
)

$ErrorActionPreference = 'Stop'

$Html = [System.IO.Path]::GetFullPath($Html)
$Out  = [System.IO.Path]::GetFullPath($Out)

$browser = $null
foreach ($p in @(
    'C:\Program Files (x86)\Microsoft\Edge\Application\msedge.exe',
    'C:\Program Files\Microsoft\Edge\Application\msedge.exe',
    'C:\Program Files\Google\Chrome\Application\chrome.exe',
    'C:\Program Files (x86)\Google\Chrome\Application\chrome.exe'
)) {
    if (Test-Path $p) { $browser = $p; break }
}
if (-not $browser) { throw 'Edge or Chrome not found.' }

# --- a free port ----------------------------------------------------------
$listener = New-Object System.Net.Sockets.TcpListener([System.Net.IPAddress]::Loopback, 0)
$listener.Start()
$port = $listener.LocalEndpoint.Port
$listener.Stop()

# --- start the browser with the debugger open ----------------------------
$profileDir = Join-Path $env:TEMP ("salepoint-print-" + [guid]::NewGuid().ToString('N').Substring(0, 8))
$logBase = Join-Path $env:TEMP ("salepoint-print-" + [guid]::NewGuid().ToString('N').Substring(0, 8))
$logOut  = "$logBase.out"
$logErr  = "$logBase.err"
$proc = Start-Process -FilePath $browser -PassThru -WindowStyle Hidden `
    -RedirectStandardOutput $logOut -RedirectStandardError $logErr -ArgumentList @(
    '--headless=new',
    '--disable-gpu',
    '--no-first-run',
    '--no-default-browser-check',
    '--disable-extensions',
    '--allow-file-access-from-files',
    "--remote-debugging-port=$port",
    "--user-data-dir=$profileDir",
    'about:blank'
)

function Remove-Tree($path) {
    # The browser's files stay locked for a moment after the process exits.
    for ($try = 0; $try -lt 6; $try++) {
        if (-not (Test-Path $path)) { return }
        Remove-Item $path -Recurse -Force -ErrorAction SilentlyContinue
        if (-not (Test-Path $path)) { return }
        Start-Sleep -Milliseconds 250
    }
}

try {
    # --- wait for the debugger -------------------------------------------
    $version = $null
    for ($i = 0; $i -lt 100; $i++) {
        try {
            $version = Invoke-RestMethod -Uri "http://127.0.0.1:$port/json/version" -TimeoutSec 2
            break
        } catch {
            Start-Sleep -Milliseconds 150
        }
    }
    if (-not $version) { throw 'The browser did not open its debugger port.' }

    $ws = New-Object System.Net.WebSockets.ClientWebSocket
    $ws.ConnectAsync([Uri]$version.webSocketDebuggerUrl, [Threading.CancellationToken]::None).Wait()

    $nextId = 0

    function Send-Cdp($method, $params, $session) {
        $script:nextId++
        $msg = @{ id = $script:nextId; method = $method }
        if ($params)  { $msg.params = $params }
        if ($session) { $msg.sessionId = $session }
        $json = $msg | ConvertTo-Json -Depth 20 -Compress
        $bytes = [System.Text.Encoding]::UTF8.GetBytes($json)
        $seg = New-Object System.ArraySegment[byte] -ArgumentList @(, $bytes)
        $ws.SendAsync($seg, [System.Net.WebSockets.WebSocketMessageType]::Text, $true, [Threading.CancellationToken]::None).Wait()
        return $script:nextId
    }

    function Receive-Cdp {
        $buf = New-Object byte[] 131072
        $sb = New-Object System.Text.StringBuilder
        do {
            $seg = New-Object System.ArraySegment[byte] -ArgumentList @(, $buf)
            $cts = New-Object Threading.CancellationTokenSource(30000)
            $res = $ws.ReceiveAsync($seg, $cts.Token).Result
            [void]$sb.Append([System.Text.Encoding]::UTF8.GetString($buf, 0, $res.Count))
        } while (-not $res.EndOfMessage)
        return ($sb.ToString() | ConvertFrom-Json)
    }

    function Invoke-Cdp($method, $params, $session) {
        $id = Send-Cdp $method $params $session
        while ($true) {
            $msg = Receive-Cdp
            if ($msg.PSObject.Properties.Name -contains 'id' -and $msg.id -eq $id) {
                if ($msg.PSObject.Properties.Name -contains 'error') {
                    throw ("CDP {0} failed: {1}" -f $method, $msg.error.message)
                }
                return $msg.result
            }
        }
    }

    # --- open the page ----------------------------------------------------
    $target = Invoke-Cdp 'Target.createTarget' @{ url = 'about:blank' } $null
    $attached = Invoke-Cdp 'Target.attachToTarget' @{ targetId = $target.targetId; flatten = $true } $null
    $sid = $attached.sessionId

    Invoke-Cdp 'Page.enable' @{} $sid | Out-Null
    Invoke-Cdp 'Page.navigate' @{ url = ('file:///' + ($Html -replace '\\', '/')) } $sid | Out-Null

    # Wait for the load event (or give up after a few seconds).
    $deadline = (Get-Date).AddSeconds(10)
    while ((Get-Date) -lt $deadline) {
        $msg = Receive-Cdp
        if ($msg.PSObject.Properties.Name -contains 'method' -and $msg.method -eq 'Page.loadEventFired') { break }
    }

    # --- the footer -------------------------------------------------------
    # Placeholders <span class="pageNumber"> and <span class="totalPages"> are
    # filled in by the browser on every page. Font size must be inline: the
    # template has no stylesheet.
    $left  = [System.Security.SecurityElement]::Escape($FooterLeft)
    $right = $FooterRight.Replace('{page}', '<span class="pageNumber"></span>').Replace('{total}', '<span class="totalPages"></span>')
    $footer = '<div style="width:100%;padding:0 15mm 4mm;font-family:-apple-system,Segoe UI,Roboto,Arial,sans-serif;' +
              'font-size:7.5pt;color:#9ca3af;display:flex;justify-content:space-between;align-items:flex-end;">' +
              '<span>' + $left + '</span><span>' + $right + '</span></div>'

    $printed = Invoke-Cdp 'Page.printToPDF' @{
        printBackground      = $true
        paperWidth           = 8.27     # A4, inches
        paperHeight          = 11.69
        marginTop            = 0.63     # 16 mm
        marginBottom         = 0.79     # 20 mm — the footer lives here
        marginLeft           = 0.59     # 15 mm
        marginRight          = 0.59
        displayHeaderFooter  = $true
        headerTemplate       = '<div></div>'
        footerTemplate       = $footer
        preferCSSPageSize    = $false
        transferMode         = 'ReturnAsBase64'
    } $sid

    $outDir = Split-Path -Parent $Out
    if (-not (Test-Path $outDir)) { New-Item -ItemType Directory -Path $outDir -Force | Out-Null }
    [System.IO.File]::WriteAllBytes($Out, [Convert]::FromBase64String($printed.data))

    Invoke-Cdp 'Browser.close' @{} $null | Out-Null
    $ws.Dispose()
}
finally {
    if ($proc -and -not $proc.HasExited) { Stop-Process -Id $proc.Id -Force -ErrorAction SilentlyContinue }
    Remove-Tree $profileDir
    Remove-Item $logOut, $logErr -Force -ErrorAction SilentlyContinue
}

if (-not (Test-Path $Out)) { throw 'The browser returned no PDF.' }
Write-Output ("PDF  {0}  ({1} KB)" -f $Out, [math]::Round((Get-Item $Out).Length / 1KB))
