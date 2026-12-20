param([string]$OutputDirectory = (Join-Path $PSScriptRoot '..\dist'))
$ErrorActionPreference = 'Stop'
Add-Type -AssemblyName System.IO.Compression
$projectRoot = [IO.Path]::GetFullPath((Join-Path $PSScriptRoot '..'))
$releaseDirectory = [IO.Path]::GetFullPath($OutputDirectory)
[IO.Directory]::CreateDirectory($releaseDirectory) | Out-Null
$releasePath = Join-Path $releaseDirectory ('tcf-academy-' + [DateTime]::UtcNow.ToString('yyyyMMdd-HHmmss') + '.zip')
$roots = @('app', 'config', 'lang', 'resources', 'routes', 'scripts', 'tests', 'docs', 'public', 'database\migrations', 'database\seeders')
$files = @()
foreach ($directory in $roots) {
    $files += Get-ChildItem -LiteralPath (Join-Path $projectRoot $directory) -Recurse -File -Force
}
foreach ($filename in @('artisan', 'composer.json', 'composer.lock', 'README.md', 'phpunit.xml', '.env.example', '.gitignore', 'bootstrap\app.php', 'bootstrap\providers.php')) {
    $filePath = Join-Path $projectRoot $filename
    if (Test-Path -LiteralPath $filePath) { $files += Get-Item -LiteralPath $filePath -Force }
}
$stream = [IO.File]::Open($releasePath, [IO.FileMode]::CreateNew)
$archive = [IO.Compression.ZipArchive]::new($stream, [IO.Compression.ZipArchiveMode]::Create)
try {
    $count = 0
    foreach ($file in ($files | Sort-Object -Property FullName -Unique)) {
        $relative = $file.FullName.Substring($projectRoot.Length + 1).Replace('\', '/')
        if ($relative -match '^(public/images/uploads/|docs/preview/|tests/\.phpunit)' -or $relative -match '\.(sqlite|sql|log)$' -or $relative -match '(^|/)\.env$') { continue }
        $entry = $archive.CreateEntry($relative, [IO.Compression.CompressionLevel]::Optimal)
        $input = [IO.File]::OpenRead($file.FullName)
        $output = $entry.Open()
        try { $input.CopyTo($output) } finally { $output.Dispose(); $input.Dispose() }
        $count++
    }
    foreach ($directory in @('bootstrap/cache/', 'storage/app/private/', 'storage/app/public/', 'storage/framework/cache/data/', 'storage/framework/sessions/', 'storage/framework/views/', 'storage/logs/')) { $archive.CreateEntry($directory) | Out-Null }
} finally { $archive.Dispose(); $stream.Dispose() }
Write-Output "Release: $releasePath"
Write-Output "Source files: $count. Excludes .env, databases, uploaded user files, vendor, logs and runtime cache."
Write-Output 'Deployment is manual. See docs/DEPLOYMENT.md. Preserve existing server data and run Composer before Artisan.'
