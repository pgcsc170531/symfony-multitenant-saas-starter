# make-handout.ps1 — turn one manual page into a PDF you can email or print.
#
#   powershell -ExecutionPolicy Bypass -File tools\make-handout.ps1
#   powershell -ExecutionPolicy Bypass -File tools\make-handout.ps1 -Slug cashier-day-at-the-till
#   powershell -ExecutionPolicy Bypass -File tools\make-handout.ps1 -Slug sign-in -Lang ar
#
# Why not print the in-app page? The manual is behind the login, so a headless
# browser only ever gets the login screen. This renders the same Markdown with
# the same library (tools\export_manual.php), then prints the standalone HTML.
#
# Requires: PHP (XAMPP) and Edge or Chrome. No Composer, no extra packages.
#
# The PDF is printed by tools\print-pdf.ps1, which drives the browser's DevTools
# protocol — the only way to get "Page n of m" in the footer.

param(
    [string]$Slug = 'getting-started',
    [string]$Lang = 'en',
    [string]$Out  = ''
)

$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot

# --- php ------------------------------------------------------------------
$php = 'C:\xampp\php\php.exe'
if (-not (Test-Path $php)) {
    $cmd = Get-Command php -ErrorAction SilentlyContinue
    if (-not $cmd) { throw 'php.exe not found. Install XAMPP or put php on PATH.' }
    $php = $cmd.Source
}

# --- render the HTML ------------------------------------------------------
$htmlFile = Join-Path $env:TEMP ("salepoint-handout-{0}-{1}.html" -f $Slug, $Lang)
& $php (Join-Path $PSScriptRoot 'export_manual.php') $Slug $Lang $htmlFile | Out-Null
if ($LASTEXITCODE -ne 0 -or -not (Test-Path $htmlFile)) {
    throw "Could not render '$Slug' ($Lang)."
}

# --- name and print -------------------------------------------------------
if ($Out -eq '') {
    $nice = (Get-Culture).TextInfo.ToTitleCase($Slug.Replace('-', ' ')).Replace(' ', '-')
    $Out = Join-Path $root ("docs\handout\Salepoint-{0}-{1}.pdf" -f $nice, $Lang.ToUpper())
}
$outDir = Split-Path -Parent $Out
if (-not (Test-Path $outDir)) { New-Item -ItemType Directory -Path $outDir -Force | Out-Null }
$Out = [System.IO.Path]::GetFullPath($Out)

# Printed through the DevTools protocol so the page carries a real footer:
# brand on the left, "Page n of m" on the right.
$brand = 'SALEPOINT'
& (Join-Path $PSScriptRoot 'print-pdf.ps1') -Html $htmlFile -Out $Out `
    -FooterLeft $brand -FooterRight 'Page {page} of {total}' | Out-Null

Remove-Item $htmlFile -ErrorAction SilentlyContinue

if (-not (Test-Path $Out)) { throw 'The browser returned no PDF.' }

$kb = [math]::Round((Get-Item $Out).Length / 1KB)
Write-Output ("PDF  {0}  ({1} KB)" -f $Out, $kb)
