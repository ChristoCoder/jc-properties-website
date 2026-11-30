# Builds dist/jc-rentals.zip and dist/jc-properties.zip with forward-slash paths (safe for Linux hosts).
param([string]$Root = (Split-Path -Parent $PSScriptRoot))
Add-Type -AssemblyName System.IO.Compression
Add-Type -AssemblyName System.IO.Compression.FileSystem

function New-WpZip([string]$SourceDir, [string]$FolderName, [string]$ZipPath) {
	if (Test-Path $ZipPath) { Remove-Item $ZipPath -Force }
	$zip = [System.IO.Compression.ZipFile]::Open($ZipPath, 'Create')
	try {
		Get-ChildItem $SourceDir -Recurse -File | ForEach-Object {
			$rel = $_.FullName.Substring($SourceDir.Length).TrimStart('\', '/') -replace '\\', '/'
			[System.IO.Compression.ZipFileExtensions]::CreateEntryFromFile($zip, $_.FullName, "$FolderName/$rel", 'Optimal') | Out-Null
		}
	} finally { $zip.Dispose() }
	"{0}: {1:N0} KB" -f (Split-Path $ZipPath -Leaf), ((Get-Item $ZipPath).Length / 1KB)
}

New-Item -ItemType Directory -Force "$Root\dist" | Out-Null
New-WpZip "$Root\wp-content\plugins\jc-rentals" 'jc-rentals' "$Root\dist\jc-rentals.zip"
New-WpZip "$Root\wp-content\themes\jc-properties" 'jc-properties' "$Root\dist\jc-properties.zip"
