# Shares the local test site on a temporary public https://….trycloudflare.com link.
# Run:  powershell -ExecutionPolicy Bypass -File _dev\share-online.ps1      Stop: Ctrl+C
# The link works only while this window (and this PC) stays on, and it changes every time.
$dev = $PSScriptRoot
$php = Join-Path $dev 'php\php.exe'
$cf  = Join-Path $dev 'tools\cloudflared.exe'

# Start the local WordPress server unless it is already running.
$started = $null
$listening = Get-NetTCPConnection -LocalPort 8088 -State Listen -ErrorAction SilentlyContinue
if (-not $listening) {
	Write-Host 'Starting the local WordPress server on port 8088...'
	$started = Start-Process -FilePath $php -ArgumentList @('-S', '127.0.0.1:8088', '-t', "`"$dev\wordpress`"", "`"$dev\router.php`"") -WorkingDirectory $dev -WindowStyle Hidden -PassThru
	Start-Sleep -Seconds 2
}

Write-Host ''
Write-Host 'Opening the tunnel. Your public link is the https://....trycloudflare.com address printed below.' -ForegroundColor Cyan
Write-Host 'Keep this window open while your client looks at the site. Press Ctrl+C to stop sharing.' -ForegroundColor Cyan
Write-Host ''
try {
	# HTTP/2 measured ~2x faster than the default QUIC protocol on this connection.
	$shown = $false
	& $cf tunnel --no-autoupdate --protocol http2 --url http://127.0.0.1:8088 2>&1 | ForEach-Object {
		$line = "$_"
		if (-not $shown -and $line -match 'https://[a-z0-9-]+\.trycloudflare\.com') {
			$shown = $true
			Write-Host ''
			Write-Host ('  PUBLIC LINK:  ' + $Matches[0]) -ForegroundColor Green
			Write-Host ''
			Write-Host '  (It can take up to a minute before the link starts working.)'
			Write-Host ''
		} elseif ($line -match '\bERR\b' -and $line -notmatch 'canceled|context canceled|broken pipe') {
			# Visitors closing a page mid-load show up as "canceled"; only real problems are printed.
			Write-Host $line -ForegroundColor Yellow
		}
	}
} finally {
	if ($started) { Stop-Process -Id $started.Id -ErrorAction SilentlyContinue }
	Write-Host 'Sharing stopped.'
}
