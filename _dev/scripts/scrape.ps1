param([string]$OutDir)
# Scrapes the legacy Webflow listings into a raw JSON file + downloads photos.
$ErrorActionPreference = 'Continue'
$base = 'https://www.jcpropertiesbelize.com'
$slugs = @(
 'for-rent-charming-fully-furnished-3-bedroom-copy','casa-franco-airbnb',
 '2-bedroom-1-bath-house-on-montalvo-street-las-flores-city-of-belmopan','2-bedroom-apartment-apt-4',
 'luxurious-7-bedroom-4-bathroom-house-in-belmopan','4-bedrooms-2-baths-brand-new-house-ground-floor-only',
 'exclusive-and-modern-2-bedroom-unfurnished-apartments-with-air-conditioning-apt-4','2010-zinger-zt-260-bh-trailer-home',
 'exclusive-and-modern-2-bedroom-unfurnished-apartments-with-air-conditioning','fully-furnished-4-bedroom-3-bath-house-in-las-flores-belmopan')

function Get-Html($url) { (Invoke-WebRequest -Uri $url -UseBasicParsing -UserAgent 'Mozilla/5.0').Content }
function Strip($s) { if ($null -eq $s) { return '' }; $t = [regex]::Replace($s, '<[^>]+>', ''); [System.Net.WebUtility]::HtmlDecode($t).Trim() }
function First($html, $pattern) { $m = [regex]::Match($html, $pattern, 'Singleline'); if ($m.Success) { $m.Groups[1].Value } else { $null } }

function Get-DivInner($html, $marker) {
  $i = $html.IndexOf($marker); if ($i -lt 0) { return '' }
  $start = $html.IndexOf('>', $i) + 1; $depth = 1; $pos = $start
  $rx = [regex]'<div\b|</div>'
  while ($depth -gt 0) {
    $m = $rx.Match($html, $pos); if (-not $m.Success) { break }
    if ($m.Value -eq '</div>') { $depth-- } else { $depth++ }
    $pos = $m.Index + $m.Length
    if ($depth -eq 0) { return $html.Substring($start, $m.Index - $start) }
  }
  ''
}

# Card data from index pages (thumbnail + purpose)
$purpose = @{}
foreach ($p in @(@{u='/rent'; v='rent'}, @{u='/for-sale'; v='sale'})) {
  $h = Get-Html ($base + $p.u)
  foreach ($m in [regex]::Matches($h, 'href="/listings/([^"]+)"')) { $purpose[$m.Groups[1].Value] = $p.v }
}

$all = @()
$imgDir = Join-Path $OutDir 'images'; New-Item -ItemType Directory -Force $imgDir | Out-Null
foreach ($s in $slugs) {
  Write-Host "Listing $s"
  $h = Get-Html "$base/listings/$s"
  $title = Strip (First $h '<h1[^>]*>(.*?)</h1>')
  $type = Strip (First $h '<h4 class="single-listing-type"[^>]*>(.*?)</h4>')
  $address = Strip (First $h '</h1>\s*<p class="paragraph"[^>]*>(.*?)</p>')
  $details = @([regex]::Matches($h, '<h3 class="detail"[^>]*>(.*?)</h3>', 'Singleline') | ForEach-Object { Strip $_.Groups[1].Value })
  $desc = Get-DivInner $h 'class="rich-text-block w-richtext"'
  $desc = [regex]::Replace($desc, '\s(class|id|style|data-[a-z-]+|role)="[^"]*"', '')
  $desc = [regex]::Replace($desc, '</?(div|span)>', '')
  $desc = [regex]::Replace($desc, '<p>‍</p>', '')
  $og = First $h '<meta content="([^"]+)" property="og:image"'
  if (-not $og) { $og = First $h 'property="og:image" content="([^"]+)"' }
  $gallery = [System.Collections.Generic.List[string]]::new()
  foreach ($m in [regex]::Matches($h, '<img[^>]*class="normal_img"[^>]*>|<img[^>]*src="[^"]+"[^>]*class="normal_img[^"]*"[^>]*>')) {
    $src = First $m.Value 'src="([^"]+)"'; if ($src -and -not $gallery.Contains($src)) { $gallery.Add($src) }
  }
  foreach ($m in [regex]::Matches($h, '<script type="application/json" class="w-json">(.*?)</script>', 'Singleline')) {
    try { $j = $m.Groups[1].Value | ConvertFrom-Json; foreach ($it in $j.items) { if ($it.url -and -not $gallery.Contains($it.url)) { $gallery.Add($it.url) } } } catch {}
  }
  $featSection = Get-DivInner $h 'class="section-2 features-section"'
  $features = @([regex]::Matches($featSection, '<h3 class="property-feature"[^>]*>(.*?)</h3>', 'Singleline') | ForEach-Object { Strip $_.Groups[1].Value })

  # Download images (prefer the 1600px responsive variant when Webflow has one)
  $local = @()
  $n = 0
  foreach ($u in (@($og) + $gallery | Where-Object { $_ } | Select-Object -Unique)) {
    $n++
    $ext = [IO.Path]::GetExtension(([uri]$u).AbsolutePath); if (-not $ext) { $ext = '.jpg' }
    $file = ('L{0:D2}-{1}-{2:D2}{3}' -f ($slugs.IndexOf($s) + 1), ($s.Substring(0, [Math]::Min(30, $s.Length))), $n, $ext.ToLower())
    $dest = Join-Path $imgDir $file
    if (-not (Test-Path $dest)) {
      $big = $u -replace '(\.[A-Za-z]+)$', '-p-1600$1'
      & curl.exe -sfL -o $dest $big
      if ($LASTEXITCODE -ne 0 -or -not (Test-Path $dest)) { Remove-Item $dest -ErrorAction SilentlyContinue; & curl.exe -sfL -o $dest $u }
    }
    $local += [pscustomobject]@{ url = $u; file = $file }
  }

  $all += [pscustomobject]@{
    slug = $s; title = $title; type = $type; address = $address; details = $details;
    purpose = $(if ($purpose.ContainsKey($s)) { $purpose[$s] } else { 'rent' });
    featured = $og; images = $local; features = $features; description = $desc.Trim()
  }
}
$all | ConvertTo-Json -Depth 6 | Out-File -Encoding utf8 (Join-Path $OutDir 'listings-raw.json')

# Site-wide brand assets
$brand = Join-Path $OutDir 'brand'; New-Item -ItemType Directory -Force $brand | Out-Null
$assets = @{
 'logo.png' = 'https://cdn.prod.website-files.com/625f2048a1d8b204ab8c5078/626c187fe572d13ef28f8a53_logo_chacon.png';
 'hero.jpg' = 'https://cdn.prod.website-files.com/625f2048a1d8b204ab8c5078/629bc314fb49d9b1d6f9c169_PXL_20211105_181232379.jpg';
 'pattern.png' = 'https://cdn.prod.website-files.com/625f2048a1d8b204ab8c5078/62602c2816218d08984c178a_webb.png';
 'agent.jpeg' = 'https://cdn.prod.website-files.com/625f2048a1d8b204ab8c5078/639e910dcabf588be894c0d5_WhatsApp%20Image%202022-12-17%20at%209.54.47%20PM%20(4).jpeg'
}
foreach ($k in $assets.Keys) { & curl.exe -sSfL -o (Join-Path $brand $k) $assets[$k] }
Write-Host "Done: $($all.Count) listings"
