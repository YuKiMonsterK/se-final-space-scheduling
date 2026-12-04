param([switch]$Init, [switch]$Demo, [int]$Port = 8000)

$phpExe = (Get-Command php -ErrorAction Stop).Source
$extensionFolder = Join-Path (Split-Path $phpExe) 'ext'
$phpOptions = @()
if ((& $phpExe -m) -notcontains 'pdo_sqlite') {
    $phpOptions = @('-d', "extension_dir=$extensionFolder", '-d', 'extension=pdo_sqlite')
}
if ((& $phpExe @phpOptions -m) -notcontains 'pdo_sqlite') {
    throw 'PHP needs the pdo_sqlite extension enabled.'
}

if ($Init -or $Demo) {
    $seedOptions = @()
    if ($Demo) { $seedOptions += '--demo' }
    & $phpExe @phpOptions (Join-Path $PSScriptRoot 'database/init.php') @seedOptions
} else {
    & $phpExe @phpOptions -S "127.0.0.1:$Port" -t (Join-Path $PSScriptRoot 'public')
}
exit $LASTEXITCODE
