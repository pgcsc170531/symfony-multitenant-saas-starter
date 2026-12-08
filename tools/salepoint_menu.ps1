# Salepoint - client computer helper (offline edition).
#
#   salepoint.bat                  -> menu
#   salepoint.bat -Mode apply      -> apply the package found on the stick
#   salepoint.bat -Mode verify     -> verification report only
#   salepoint.bat -Mode rollback   -> restore the last package backup
#
# Everything is signature-checked. Nothing is applied without a manifest signed by the vendor.
[CmdletBinding()]
param(
    [ValidateSet('menu', 'apply', 'verify', 'rollback')][string]$Mode = 'menu',
    [string]$AppPath = '',
    [string]$PackageDir = '',
    [string]$PhpExe = '',
    [switch]$Force
)

$ErrorActionPreference = 'Continue'
$BackupRoot = Join-Path $env:ProgramData 'Salepoint\backups'
$LogDir     = Join-Path $env:ProgramData 'Salepoint\logs'

function Say([string]$m, [string]$c = 'Gray') { Write-Host $m -ForegroundColor $c }

# ---------------------------------------------------------------- locate things
function Find-App([string]$given) {
    $candidates = @()
    if ($given) { $candidates += $given }
    $candidates += (Split-Path -Parent $PSScriptRoot)                 # tools\.. = app root
    foreach ($c in @('C:\xampp\htdocs', 'D:\xampp\htdocs')) {
        if (Test-Path -LiteralPath $c) {
            foreach ($d in @(Get-ChildItem -LiteralPath $c -Directory -ErrorAction SilentlyContinue)) {
                $candidates += $d.FullName
            }
        }
    }
    foreach ($c in $candidates) {
        if ($c -and (Test-Path -LiteralPath (Join-Path $c 'index.php')) -and
            (Test-Path -LiteralPath (Join-Path $c 'guard\Guard.php'))) {
            return (Resolve-Path -LiteralPath $c).Path.TrimEnd('\')
        }
    }
    return ''
}

function Find-Package([string]$given) {
    if ($given -and (Test-Path -LiteralPath (Join-Path $given 'VERSION.txt'))) { return (Resolve-Path -LiteralPath $given).Path }
    $roots = @($PSScriptRoot, (Split-Path -Parent $PSScriptRoot), (Get-Location).Path)
    foreach ($r in $roots) {
        if (-not $r) { continue }
        if (Test-Path -LiteralPath (Join-Path $r 'VERSION.txt')) { return (Resolve-Path -LiteralPath $r).Path }
        foreach ($d in @(Get-ChildItem -LiteralPath $r -Directory -Filter 'package-*' -ErrorAction SilentlyContinue)) {
            if (Test-Path -LiteralPath (Join-Path $d.FullName 'VERSION.txt')) { return $d.FullName }
        }
    }
    return ''
}

function Get-Php([string]$given, [string]$app) {
    if ($given -and (Test-Path -LiteralPath $given)) { return $given }
    $try = @()
    if ($app) { $try += (Join-Path (Split-Path -Parent (Split-Path -Parent $app)) 'php\php.exe') }
    $try += 'C:\xampp\php\php.exe'
    $try += 'D:\xampp\php\php.exe'
    foreach ($p in $try) { if ($p -and (Test-Path -LiteralPath $p)) { return $p } }
    $cmd = Get-Command php.exe -ErrorAction SilentlyContinue
    if ($cmd) { return $cmd.Source }
    return ''
}

# mysql.exe lives next to php.exe's install, in \mysql\bin.
function Get-Mysql([string]$app) {
    $try = @()
    if ($app) { $try += (Join-Path (Split-Path -Parent (Split-Path -Parent $app)) 'mysql\bin\mysql.exe') }
    $try += 'C:\xampp\mysql\bin\mysql.exe'
    $try += 'D:\xampp\mysql\bin\mysql.exe'
    foreach ($p in $try) { if ($p -and (Test-Path -LiteralPath $p)) { return $p } }
    $cmd = Get-Command mysql.exe -ErrorAction SilentlyContinue
    if ($cmd) { return $cmd.Source }
    return ''
}

# The client's own connection settings, read from the file the setup wizard wrote.
# Never assume root/no-password: the installer may have set anything.
function Read-DbConfig([string]$app) {
    $p = Join-Path $app 'application\config\database.php'
    if (-not (Test-Path -LiteralPath $p)) { return $null }
    $t = [string](Get-Content -LiteralPath $p -Raw)
    $cfg = @{}
    foreach ($k in @('hostname', 'username', 'password', 'database')) {
        if ($t -match ("'" + $k + "'\s*=>\s*'([^']*)'")) { $cfg[$k] = $Matches[1] }
    }
    if (-not $cfg.ContainsKey('database') -or -not $cfg['database']) { return $null }
    if (-not $cfg.ContainsKey('hostname') -or -not $cfg['hostname']) { $cfg['hostname'] = 'localhost' }
    if (-not $cfg.ContainsKey('username')) { $cfg['username'] = 'root' }
    if (-not $cfg.ContainsKey('password')) { $cfg['password'] = '' }
    return $cfg
}

# Credentials go in a temporary option file, never on the command line,
# so the password is not visible in the process list or in the log.
function New-MysqlOptionFile($cfg) {
    $tmp = Join-Path $env:TEMP ('sp_my_' + [guid]::NewGuid().ToString('N') + '.cnf')
    $lines = @('[client]', ('user="' + $cfg['username'] + '"'), ('password="' + $cfg['password'] + '"'))
    if ($cfg['hostname'] -and $cfg['hostname'] -ne 'localhost' -and $cfg['hostname'] -ne '127.0.0.1') {
        $lines += ('host=' + $cfg['hostname'])
    }
    Set-Content -LiteralPath $tmp -Value $lines -Encoding ASCII
    return $tmp
}

# Runs SQL text through mysql.exe and returns @{ code; out }.
# The SQL is written to a temp file and fed on stdin: piping a string from PowerShell
# into mysql hangs on this build, and passing the file text after -e/--execute makes
# mysql print its usage screen instead of running it. A file on stdin is the only
# form that behaves the same for one statement and for a whole migration.
function Invoke-Mysql([string]$mysql, $cfg, [string]$sqlText) {
    $tag  = [guid]::NewGuid().ToString('N')
    $cnf  = New-MysqlOptionFile $cfg
    $inF  = Join-Path $env:TEMP ('sp_sql_' + $tag + '.sql')
    $outF = Join-Path $env:TEMP ('sp_sql_' + $tag + '.out')
    $errF = Join-Path $env:TEMP ('sp_sql_' + $tag + '.err')
    try {
        [System.IO.File]::WriteAllText($inF, $sqlText, (New-Object System.Text.UTF8Encoding($false)))
        $proc = Start-Process -FilePath $mysql -NoNewWindow -Wait -PassThru \
            -ArgumentList @("--defaults-extra-file=$cnf", '--batch', '--skip-column-names', '--default-character-set=utf8', $cfg['database']) \
            -RedirectStandardInput $inF -RedirectStandardOutput $outF -RedirectStandardError $errF
        $out = if (Test-Path -LiteralPath $outF) { [string](Get-Content -LiteralPath $outF -Raw) } else { '' }
        $err = if (Test-Path -LiteralPath $errF) { [string](Get-Content -LiteralPath $errF -Raw) } else { '' }
        return @{ code = $proc.ExitCode; out = ($out + $err).Trim() }
    } finally {
        Remove-Item -LiteralPath $cnf, $inF, $outF, $errF -Force -ErrorAction SilentlyContinue
    }
}

# "043_pos_hold_toggle.sql" or "db_upgrade_043_pos_hold_toggle.sql" -> "043".
# The number is what schema_migrations keys on, so renaming the descriptive part
# never re-runs a migration.
function Get-MigrationId([string]$name) {
    if ($name -match '(?:^|_)(\d{3})(?:_|\.)') { return $Matches[1] }
    if ($name -match '^(\d+)') { return $Matches[1] }
    return ($name -replace '\.sql$', '')
}

function Get-InstalledManifest([string]$app) {
    $p = Join-Path $app 'guard\integrity.json'
    if (-not (Test-Path -LiteralPath $p)) { return $null }
    try { return (Get-Content -LiteralPath $p -Raw | ConvertFrom-Json) } catch { return $null }
}

function Read-VersionFile([string]$pkg) {
    $out = @{}
    foreach ($line in (Get-Content -LiteralPath (Join-Path $pkg 'VERSION.txt'))) {
        if ($line -match '^\s*([a-z]+)\s*=\s*(.+?)\s*$') { $out[$Matches[1]] = $Matches[2] }
    }
    return $out
}

function Stop-Apache {
    $svc = Get-Service -Name 'Apache2.4' -ErrorAction SilentlyContinue
    if ($svc -and $svc.Status -eq 'Running') {
        try { Stop-Service -Name 'Apache2.4' -Force -ErrorAction Stop; return $true } catch { return $false }
    }
    return $false
}

function Start-Apache([bool]$was) {
    if (-not $was) { return }
    try { Start-Service -Name 'Apache2.4' -ErrorAction Stop } catch { }
}

function Run-Verify([string]$app, [string]$php) {
    $verifier = Join-Path $app 'tools\verify_hardening.ps1'
    if (-not (Test-Path -LiteralPath $verifier)) { Say '  (verifier not installed - skipping)' 'Yellow'; return @() }
    $leaf = Split-Path -Leaf $app
    $url = if ($leaf -ieq 'htdocs') { 'http://localhost/' } else { "http://localhost/$leaf/" }
    $out = & powershell -NoProfile -ExecutionPolicy Bypass -File $verifier -AppPath $app -AppUrl $url 2>&1
    return @($out | Where-Object { $_ -match 'Offline edition seal|Guard boot record|Licence guard|Licence verifies|PASS \d|VERDICT' })
}

# ---------------------------------------------------------------- apply
function Apply-Package([string]$app, [string]$pkg, [string]$php) {
    $ver = Read-VersionFile $pkg
    $from = $ver['from']; $to = $ver['to']; $client = $ver['client']
    if (-not $from -or -not $to) { Say 'REFUSED: VERSION.txt is incomplete.' 'Red'; return 1 }

    $inst = Get-InstalledManifest $app
    if ($inst -eq $null) { Say 'REFUSED: this install carries no sealed manifest.' 'Red'; return 1 }
    if ($inst.version -ne $from -and -not $Force) {
        Say ("REFUSED: this PC runs {0}, the package is {1} -> {2}." -f $inst.version, $from, $to) 'Red'
        Say '         Build the package from the version this PC actually runs.' 'Yellow'
        return 1
    }

    Say ("  package : {0} -> {1}  ({2})" -f $from, $to, $client)
    Say ("  installed: {0}" -f $inst.version)

    # 1. signature - prefer the copy inside guard/ (it is sealed, so it cannot be edited)
    $verifier = Join-Path $app 'guard\seal_check.php'
    if (-not (Test-Path -LiteralPath $verifier)) { $verifier = Join-Path $app 'tools\seal_verify.php' }
    if (-not (Test-Path -LiteralPath $verifier)) { $verifier = Join-Path $pkg 'seal_verify.php' }
    if (-not $php -or -not (Test-Path -LiteralPath $php)) { Say 'REFUSED: php.exe not found.' 'Red'; return 1 }
    if (-not (Test-Path -LiteralPath $verifier)) { Say 'REFUSED: seal_verify.php not found.' 'Red'; return 1 }
    $vout = & $php $verifier --manifest (Join-Path $pkg 'manifest\integrity.json') --sig (Join-Path $pkg 'manifest\integrity.sig') --key (Join-Path $app 'guard\public_key.pem') 2>&1
    if ($LASTEXITCODE -ne 0) {
        Say 'REFUSED: the package manifest does not verify:' 'Red'
        Say ("  " + ($vout -join ' ')) 'Red'
        return 1
    }
    Say ("  manifest: " + ($vout -join ' ')) 'Green'

    # 2. backup
    $stamp = Get-Date -Format 'yyyyMMdd_HHmmss'
    $bak = Join-Path $BackupRoot ($to + '_' + $stamp)
    New-Item -ItemType Directory -Force -Path (Join-Path $bak 'files') | Out-Null
    New-Item -ItemType Directory -Force -Path (Join-Path $bak 'manifest') | Out-Null

    $filesRoot = Join-Path $pkg 'files'
    $copied = 0
    if (Test-Path -LiteralPath $filesRoot) {
        foreach ($f in @(Get-ChildItem -LiteralPath $filesRoot -Recurse -File -ErrorAction SilentlyContinue)) {
            $rel = $f.FullName.Substring($filesRoot.Length).TrimStart('\')
            $target = Join-Path $app $rel
            if (Test-Path -LiteralPath $target) {
                $b = Join-Path $bak ('files\' + $rel)
                $bp = Split-Path -Parent $b
                if (-not (Test-Path -LiteralPath $bp)) { New-Item -ItemType Directory -Force -Path $bp | Out-Null }
                Copy-Item -LiteralPath $target -Destination $b -Force
            }
        }
    }
    Copy-Item -LiteralPath (Join-Path $app 'guard\integrity.json') -Destination (Join-Path $bak 'manifest\integrity.json') -Force
    Copy-Item -LiteralPath (Join-Path $app 'guard\integrity.sig')  -Destination (Join-Path $bak 'manifest\integrity.sig')  -Force
    (@{ from = $from; to = $to; client = $client; stamp = $stamp } | ConvertTo-Json) |
        Set-Content -LiteralPath (Join-Path $bak 'meta.json') -Encoding UTF8
    Say ("  backup  : {0}" -f $bak) 'Gray'

    # 3. stop apache
    $stopped = Stop-Apache
    if (-not $stopped) { Say '  apache  : not a service - close the XAMPP window if it is open' 'Yellow' }

    # 3b. database migrations - dump first, then apply what is not yet recorded.
    #     Deliberately BEFORE the file copy: if a migration fails, this PC is still on
    #     its old, sealed, working code (old code simply ignores a new column) and the
    #     visit can be retried. Copying files first would leave new code with the old
    #     manifest, which the seal blocks - a till that cannot sell.
    $sqlFiles = @()
    $appliedSql = @()
    $dumpFile = ''
    $sqlDir = Join-Path $pkg 'sql'
    if (Test-Path -LiteralPath $sqlDir) {
        $sqlFiles = @(Get-ChildItem -LiteralPath $sqlDir -File -Filter '*.sql' | Sort-Object Name)
    }
    if ($sqlFiles.Count -gt 0) {
        $mysql = Get-Mysql $app
        $cfg = Read-DbConfig $app
        if (-not $mysql) { Say 'REFUSED: mysql.exe not found - cannot run the enclosed SQL.' 'Red'; Start-Apache $stopped; return 1 }
        if (-not $cfg) { Say 'REFUSED: could not read the database settings from application\config\database.php.' 'Red'; Start-Apache $stopped; return 1 }

        $dumpExe = Join-Path (Split-Path -Parent $mysql) 'mysqldump.exe'
        if (-not (Test-Path -LiteralPath $dumpExe)) { Say 'REFUSED: mysqldump.exe not found - a backup is mandatory before SQL.' 'Red'; Start-Apache $stopped; return 1 }
        $dumpFile = Join-Path $bak ('db\' + $cfg['database'] + '_' + $stamp + '.sql')
        New-Item -ItemType Directory -Force -Path (Split-Path -Parent $dumpFile) | Out-Null
        $tmpCnf = New-MysqlOptionFile $cfg
        & $dumpExe "--defaults-extra-file=$tmpCnf" --single-transaction --routines --events --databases $cfg['database'] "--result-file=$dumpFile" 2>&1 | Out-Null
        $dumpOk = ($LASTEXITCODE -eq 0) -and (Test-Path -LiteralPath $dumpFile) -and ((Get-Item -LiteralPath $dumpFile).Length -gt 0)
        Remove-Item -LiteralPath $tmpCnf -Force -ErrorAction SilentlyContinue
        if (-not $dumpOk) {
            Say 'REFUSED: the database backup failed. Nothing was changed.' 'Red'
            Say '         Check that MySQL is running, then try again.' 'Yellow'
            Start-Apache $stopped
            return 1
        }
        Say ("  db dump : {0}" -f $dumpFile) 'Gray'

        $r = Invoke-Mysql $mysql $cfg "CREATE TABLE IF NOT EXISTS schema_migrations (version VARCHAR(32) NOT NULL PRIMARY KEY, applied_at DATETIME NOT NULL, note VARCHAR(255) NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8;"
        if ($r.code -ne 0) {
            Say ('REFUSED: could not prepare the schema_migrations table. Nothing was changed.' + $(if ($r.out) { ' (' + $r.out + ')' } else { '' })) 'Red'
            Start-Apache $stopped
            return 1
        }

        foreach ($sf in $sqlFiles) {
            $ver = Get-MigrationId $sf.Name
            $r = Invoke-Mysql $mysql $cfg ("SELECT COUNT(*) FROM schema_migrations WHERE version = '" + $ver.Replace("'", "''") + "';")
            if ($r.code -ne 0) {
                Say ("REFUSED: could not read schema_migrations ({0}). Nothing was changed." -f $sf.Name) 'Red'
                Start-Apache $stopped
                return 1
            }
            if (($r.out -replace '\s', '') -ne '0') {
                Say ("  sql     : {0} already applied - skipped" -f $sf.Name) 'DarkGray'
                continue
            }
            Say ("  sql     : {0}" -f $sf.Name) 'Cyan'
            $r = Invoke-Mysql $mysql $cfg ([string](Get-Content -LiteralPath $sf.FullName -Raw))
            if ($r.code -ne 0) {
                Say ("REFUSED: {0} failed. Files were NOT touched; the database may be partly migrated." -f $sf.Name) 'Red'
                if ($r.out) { Say ('         ' + $r.out) 'Red' }
                Say ("         Restore from {0} only with the owner's agreement." -f $dumpFile) 'Yellow'
                Start-Apache $stopped
                return 1
            }
            $note = ($sf.Name -replace "'", "''")
            $r = Invoke-Mysql $mysql $cfg ("INSERT INTO schema_migrations (version, applied_at, note) VALUES ('" + $ver.Replace("'", "''") + "', NOW(), '" + $note + "');")
            if ($r.code -ne 0) {
                Say ("REFUSED: {0} ran but could not be recorded - do not repeat the patch blindly." -f $sf.Name) 'Red'
                Start-Apache $stopped
                return 1
            }
            $appliedSql += $sf.Name
        }
    }

    # 4. copy files
    if (Test-Path -LiteralPath $filesRoot) {
        foreach ($f in @(Get-ChildItem -LiteralPath $filesRoot -Recurse -File -ErrorAction SilentlyContinue)) {
            $rel = $f.FullName.Substring($filesRoot.Length).TrimStart('\')
            $target = Join-Path $app $rel
            $tp = Split-Path -Parent $target
            if (-not (Test-Path -LiteralPath $tp)) { New-Item -ItemType Directory -Force -Path $tp | Out-Null }
            Copy-Item -LiteralPath $f.FullName -Destination $target -Force
            $copied++
        }
    }

    # 5. deletions
    $removed = 0
    $removeFile = Join-Path $pkg 'remove.txt'
    if (Test-Path -LiteralPath $removeFile) {
        foreach ($rel in (Get-Content -LiteralPath $removeFile)) {
            $rel = $rel.Trim()
            if ($rel -eq '') { continue }
            $target = Join-Path $app ($rel -replace '/', '\')
            if (Test-Path -LiteralPath $target) { Remove-Item -LiteralPath $target -Force; $removed++ }
        }
    }

    # 6. manifest LAST
    Copy-Item -LiteralPath (Join-Path $pkg 'manifest\integrity.json') -Destination (Join-Path $app 'guard\integrity.json') -Force
    Copy-Item -LiteralPath (Join-Path $pkg 'manifest\integrity.sig')  -Destination (Join-Path $app 'guard\integrity.sig')  -Force
    foreach ($stale in @('guard\repair.json', 'guard\zone.json')) {
        $p = Join-Path $app $stale
        if (Test-Path -LiteralPath $p) { Remove-Item -LiteralPath $p -Force }
    }
    Say ("  applied : {0} file(s), {1} deleted, {2} sql" -f $copied, $removed, $appliedSql.Count) 'Green'
    if ($dumpFile -ne '') { Say ("  db dump : {0}" -f $dumpFile) 'Gray' }

    Start-Apache $stopped
    Start-Sleep -Seconds 2

    # 7. verify
    $res = Run-Verify $app $php
    foreach ($line in $res) { Say ("  " + $line) }
    $h45 = ($res | Where-Object { $_ -match 'Offline edition seal' } | Select-Object -First 1)
    $okVersion = ($h45 -ne $null) -and ($h45 -match [regex]::Escape($to))

    # 8. visit record
    try {
        $visits = Join-Path $pkg 'visits'
        if (-not (Test-Path -LiteralPath $visits)) { New-Item -ItemType Directory -Force -Path $visits | Out-Null }
        $rec = @{
            stamp = (Get-Date -Format 'yyyy-MM-dd HH:mm:ss'); computer = $env:COMPUTERNAME
            client = $client; from = $from; to = $to; files = $copied; deleted = $removed
            sql = ($appliedSql -join ','); dump = $dumpFile
            backup = $bak; verify = ($res -join ' | ')
        }
        ($rec | ConvertTo-Json) | Set-Content -LiteralPath (Join-Path $visits ((Get-Date -Format 'yyyy-MM-dd_HHmm') + '.json')) -Encoding UTF8
    } catch { }

    if ($okVersion) { Say '' ; Say ("OK - this PC is now on {0}" -f $to) 'Green'; return 0 }
    Say '' ; Say 'APPLIED, but the report does not confirm the new version. Run salepoint.bat -> 2.' 'Yellow'
    return 2
}

# ---------------------------------------------------------------- rollback
function Rollback-Last([string]$app) {
    if (-not (Test-Path -LiteralPath $BackupRoot)) { Say 'No backups found.' 'Red'; return 1 }
    $last = Get-ChildItem -LiteralPath $BackupRoot -Directory | Sort-Object LastWriteTime -Descending | Select-Object -First 1
    if ($last -eq $null) { Say 'No backups found.' 'Red'; return 1 }
    Say ("  restoring: {0}" -f $last.FullName)
    $files = Join-Path $last.FullName 'files'
    if (Test-Path -LiteralPath $files) {
        foreach ($f in @(Get-ChildItem -LiteralPath $files -Recurse -File)) {
            $rel = $f.FullName.Substring($files.Length).TrimStart('\')
            $target = Join-Path $app $rel
            $tp = Split-Path -Parent $target
            if (-not (Test-Path -LiteralPath $tp)) { New-Item -ItemType Directory -Force -Path $tp | Out-Null }
            Copy-Item -LiteralPath $f.FullName -Destination $target -Force
        }
    }
    foreach ($n in @('integrity.json', 'integrity.sig')) {
        $src = Join-Path $last.FullName ('manifest\' + $n)
        if (Test-Path -LiteralPath $src) { Copy-Item -LiteralPath $src -Destination (Join-Path $app ('guard\' + $n)) -Force }
    }
    Say '  files and manifest restored' 'Green'
    return 0
}

# ---------------------------------------------------------------- main
Say ''
Say 'SALEPOINT - client computer' 'Cyan'
Say '-------------------------' 'Cyan'

$app = Find-App $AppPath
if (-not $app) { Say 'The Salepoint folder was not found. Run with -AppPath "C:\xampp\htdocs\salepoint".' 'Red'; exit 1 }
$php = Get-Php $PhpExe $app
$pkg = Find-Package $PackageDir

Say ("  app     : {0}" -f $app)
Say ("  php     : {0}" -f $(if ($php) { $php } else { '(not found)' }))
$inst = Get-InstalledManifest $app
if ($inst) { Say ("  version : {0}  ({1} files sealed)" -f $inst.version, @($inst.files.PSObject.Properties).Count) }
Say ("  package : {0}" -f $(if ($pkg) { $pkg } else { '(none found)' }))
Say ''

if ($Mode -eq 'menu') {
    Say '  1  Apply the package from the USB'
    Say '  2  Verify only (report)'
    Say '  3  Roll back the last package'
    Say '  4  Quit'
    Say ''
    $choice = Read-Host '  Choose'
    switch ($choice) {
        '1' { $Mode = 'apply' }
        '2' { $Mode = 'verify' }
        '3' { $Mode = 'rollback' }
        default { exit 0 }
    }
}

switch ($Mode) {
    'apply' {
        if (-not $pkg) { Say 'No package found on the stick (VERSION.txt missing).' 'Red'; exit 1 }
        exit (Apply-Package $app $pkg $php)
    }
    'verify' {
        $res = Run-Verify $app $php
        foreach ($line in $res) { Say ("  " + $line) }
        exit 0
    }
    'rollback' {
        exit (Rollback-Last $app)
    }
}
