<#
  KYA-HI POS / Salepoint - app icon generator (Windows / PowerShell 5.1)
  ============================================================================
  Redraws every APPLICATION icon from one description: an accent rounded square
  with a white "S". This is the software's own brand mark.

  It deliberately does NOT touch the CLIENT's branding, which is user-defined in
  the business profile:
      assets/img/logo/logo.jpg     (default) and site_setting.site_logo
  Those appear on receipts and invoices and belong to the shop, not to us.

      powershell -ExecutionPolicy Bypass -File tools\make-icons.ps1

  Outputs (all committed, so a deploy does not need this script):
      favicon.ico                            app root: 16 + 32 + 48, the tab icon
      apple-touch-icon.png                   app root: 180, iOS home screen
      assets/img/logo/favicon.svg            crisp at any screen density
      assets/img/logo/favicon.png            64px, clients that ignore SVG
      assets/img/logo/icon-192.png           PWA / Android home screen
      assets/img/logo/icon-512.png           PWA / Android home screen
      assets/img/logo/icon-maskable-512.png  full bleed, for Android's mask crop

  The first two sit at the app root because that is where browsers and iOS look
  without being told. The rest keep the paths manifest.json and sw.js already use,
  so nothing on an installed device breaks.

  WHY SYSTEM.DRAWING AND NOT PHP: this box's PHP CLI has no GD, and the app never
  draws an image at runtime - icons are build output. .NET also renders the glyph
  from a real hinted font, which is what makes a 16px letter look like a letter.

  The letter is filled as a VECTOR PATH and centred on its ink box, not drawn with
  DrawString: DrawString centres the line box (ascender + descender space), which
  leaves a capital S visibly high in a square.
#>

$ErrorActionPreference = 'Stop'
Add-Type -AssemblyName System.Drawing

$root        = Split-Path -Parent $PSScriptRoot
$accent      = '#0f766e'   # the Salepoint accent - same as the marketing site
$letter      = 'S'
$emRatio     = 0.84        # font em as a fraction of the icon; the S ink is ~0.73 em tall
$maskEmRatio = 0.72        # smaller inside a maskable icon, to stay in the safe zone
$cornerRatio = 0.22        # corner radius for tab/home-screen shapes

function New-IconBitmap {
    param([int]$Size, [bool]$Rounded, [single]$Em = $emRatio)

    $bmp = New-Object System.Drawing.Bitmap($Size, $Size, [System.Drawing.Imaging.PixelFormat]::Format32bppArgb)
    $g = [System.Drawing.Graphics]::FromImage($bmp)
    $g.SmoothingMode     = [System.Drawing.Drawing2D.SmoothingMode]::AntiAlias
    $g.PixelOffsetMode   = [System.Drawing.Drawing2D.PixelOffsetMode]::HighQuality
    $g.TextRenderingHint = [System.Drawing.Text.TextRenderingHint]::AntiAliasGridFit
    $g.Clear([System.Drawing.Color]::Transparent)

    $brush = New-Object System.Drawing.SolidBrush ([System.Drawing.ColorTranslator]::FromHtml($accent))

    if ($Rounded) {
        $r = [single]($Size * $cornerRatio)
        $d = [single]($r * 2)
        $s = [single]$Size
        $path = New-Object System.Drawing.Drawing2D.GraphicsPath
        $path.AddArc(0, 0, $d, $d, 180, 90)
        $path.AddArc(($s - $d), 0, $d, $d, 270, 90)
        $path.AddArc(($s - $d), ($s - $d), $d, $d, 0, 90)
        $path.AddArc(0, ($s - $d), $d, $d, 90, 90)
        $path.CloseFigure()
        $g.FillPath($brush, $path)
        $path.Dispose()
    } else {
        # Full bleed. Required for a maskable icon (the launcher applies its own
        # mask; transparent corners would show as notches) and correct for the iOS
        # touch icon, which iOS rounds itself.
        $g.FillRectangle($brush, 0, 0, $Size, $Size)
    }

    $family = New-Object System.Drawing.FontFamily('Arial')
    $em = [single]($Size * $Em)
    $glyph = New-Object System.Drawing.Drawing2D.GraphicsPath
    $glyph.AddString($letter, $family, [int][System.Drawing.FontStyle]::Bold, $em,
                     (New-Object System.Drawing.PointF(0, 0)),
                     [System.Drawing.StringFormat]::GenericDefault)

    # Centre on the ink, so the S is optically balanced at every size.
    $ink = $glyph.GetBounds()
    $m = New-Object System.Drawing.Drawing2D.Matrix
    $m.Translate([single](($Size - $ink.Width) / 2 - $ink.X), [single](($Size - $ink.Height) / 2 - $ink.Y))
    $glyph.Transform($m)
    $g.FillPath([System.Drawing.Brushes]::White, $glyph)

    $m.Dispose(); $glyph.Dispose(); $family.Dispose()
    $brush.Dispose(); $g.Dispose()
    return $bmp
}

function Get-PngBytes {
    param([System.Drawing.Bitmap]$Bitmap)
    $ms = New-Object System.IO.MemoryStream
    $Bitmap.Save($ms, [System.Drawing.Imaging.ImageFormat]::Png)
    $bytes = $ms.ToArray()
    $ms.Dispose()
    return ,$bytes
}

function Save-Png {
    param([int]$Size, [bool]$Rounded, [string]$Path, [single]$Em = $emRatio)
    $bmp = New-IconBitmap -Size $Size -Rounded $Rounded -Em $Em
    $dir = Split-Path -Parent $Path
    if (-not (Test-Path $dir)) { New-Item -ItemType Directory -Path $dir -Force | Out-Null }
    $bmp.Save($Path, [System.Drawing.Imaging.ImageFormat]::Png)
    $bmp.Dispose()
    Write-Host ('  wrote ' + $Path.Replace($root + '\', '') + '  (' + $Size + 'px)')
}

# --- The .ico: 16 + 32 + 48, PNG payloads ------------------------------------
# Every modern browser reads PNG inside an .ico; the container is 6 bytes of header
# plus one 16 byte directory entry per image.
function Save-Ico {
    param([int[]]$Sizes, [string]$Path)

    $payloads = @()
    foreach ($s in $Sizes) {
        $bmp = New-IconBitmap -Size $s -Rounded $true
        $payloads += ,(Get-PngBytes -Bitmap $bmp)
        $bmp.Dispose()
    }

    $ms = New-Object System.IO.MemoryStream
    $bw = New-Object System.IO.BinaryWriter($ms)
    $bw.Write([UInt16]0)                  # reserved
    $bw.Write([UInt16]1)                  # type: icon
    $bw.Write([UInt16]$Sizes.Count)

    $offset = 6 + (16 * $Sizes.Count)
    for ($i = 0; $i -lt $Sizes.Count; $i++) {
        $bw.Write([byte]$Sizes[$i])       # width  (0 would mean 256)
        $bw.Write([byte]$Sizes[$i])       # height
        $bw.Write([byte]0)                # palette colours
        $bw.Write([byte]0)                # reserved
        $bw.Write([UInt16]1)              # colour planes
        $bw.Write([UInt16]32)             # bits per pixel
        $bw.Write([UInt32]$payloads[$i].Length)
        $bw.Write([UInt32]$offset)
        $offset += $payloads[$i].Length
    }
    foreach ($p in $payloads) { $bw.Write($p) }
    $bw.Flush()
    [System.IO.File]::WriteAllBytes($Path, $ms.ToArray())
    $bw.Dispose(); $ms.Dispose()
    Write-Host ('  wrote ' + $Path.Replace($root + '\', '') + '  (' + ($Sizes -join ' + ') + 'px)')
}

# --- The SVG twin ------------------------------------------------------------
# Same mark as vectors. The S is a <text> node rather than a hand-traced path: a
# traced S would be a second, silently divergent copy of the glyph.
function Save-Svg {
    param([string]$Path)
    $svg = @"
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64" role="img" aria-label="Salepoint">
  <rect width="64" height="64" rx="14" fill="$accent"/>
  <text x="32" y="32" fill="#ffffff" font-family="Arial, Helvetica, sans-serif"
        font-size="54" font-weight="700" text-anchor="middle" dominant-baseline="central">$letter</text>
</svg>
"@
    $dir = Split-Path -Parent $Path
    if (-not (Test-Path $dir)) { New-Item -ItemType Directory -Path $dir -Force | Out-Null }
    [System.IO.File]::WriteAllText($Path, $svg)
    Write-Host ('  wrote ' + $Path.Replace($root + '\', ''))
}

$logo = Join-Path $root 'assets\img\logo'

Write-Host ''
Write-Host 'Salepoint - redrawing the application icons'
Write-Host ('=' * 70)

Save-Ico  -Sizes @(16, 32, 48) -Path (Join-Path $root 'favicon.ico')
Save-Png  -Size 180 -Rounded $false -Path (Join-Path $root 'apple-touch-icon.png')
Save-Png  -Size 64  -Rounded $true  -Path (Join-Path $logo 'favicon.png')
Save-Svg  -Path (Join-Path $logo 'favicon.svg')
Save-Png  -Size 192 -Rounded $true  -Path (Join-Path $logo 'icon-192.png')
Save-Png  -Size 512 -Rounded $true  -Path (Join-Path $logo 'icon-512.png')
Save-Png  -Size 512 -Rounded $false -Em $maskEmRatio -Path (Join-Path $logo 'icon-maskable-512.png')

Write-Host ('=' * 70)
Write-Host 'Done. Declared in the head partials; listed in manifest.json.'
Write-Host ''
Write-Host 'Already-installed home-screen apps keep the OLD icon until the device'
Write-Host 'fetches the manifest again (open the app once, then remove and re-add the'
Write-Host 'shortcut if it does not refresh). sw.js CACHE was bumped so the offline'
Write-Host 'shell cannot serve the old artwork.'
Write-Host ''
