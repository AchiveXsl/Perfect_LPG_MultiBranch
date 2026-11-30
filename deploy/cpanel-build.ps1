# Builds a cPanel upload zip (Layout B: app in ~/perfect-lpg, web files in ~/public_html).
# Run through CpanelBuild.bat. It asks which package to build:
#   1 Full build    - every file the server needs, incl. vendor (first install, or when unsure)
#   2 Changes only  - only files added or modified since the last build (or a commit you name);
#                     deleted files are listed in README-DEPLOY.txt for removal on the server.
# Output: dist\perfect-lpg-cpanel-<yyyyMMdd-HHmm>.zip (full) or dist\perfect-lpg-cpanel-changes-<yyyyMMdd-HHmm>.zip
# The commit each build was made from is kept in dist\.last-cpanel-build.txt (dist is not in git).
$ErrorActionPreference = 'Stop'
$root  = Split-Path -Parent $PSScriptRoot
$stamp = Get-Date -Format 'yyyyMMdd-HHmm'
$work  = Join-Path $env:TEMP "lpg-cpanel-$stamp"
$app   = Join-Path $work 'perfect-lpg'
$web   = Join-Path $work 'public_html'
$dist  = Join-Path $root 'dist'
$mark  = Join-Path $dist '.last-cpanel-build.txt'

function Step($m) { Write-Host "`n== $m" -ForegroundColor Cyan }
function Copy-Dir($from, $to) {
    # robocopy exit codes below 8 mean success
    robocopy $from $to /E /NFL /NDL /NJH /NJS /NP /XD .git node_modules | Out-Null
    if ($LASTEXITCODE -ge 8) { throw "Copy failed: $from" }
}
function Copy-One($from, $to) {
    New-Item -ItemType Directory -Force (Split-Path $to) | Out-Null
    Copy-Item -LiteralPath $from -Destination $to -Force
}
function Invoke-Git([string[]]$a) {
    # PS 5.1 turns redirected stderr of a program into a fatal error under 'Stop' (git prints LF/CRLF warnings).
    $eap = $ErrorActionPreference; $ErrorActionPreference = 'Continue'
    try { $out = & git.exe -C $root @a 2>$null } finally { $ErrorActionPreference = $eap }
    if ($LASTEXITCODE -ne 0) { throw "git $($a -join ' ') failed" }
    # The comma keeps a one-line result an array, so callers can take [0].
    return ,@($out | Where-Object { $_ -ne '' })
}
# public/index.php must point at ../perfect-lpg on the server.
function Write-WebIndex($dest) {
    $text = [IO.File]::ReadAllText((Join-Path $root 'public\index.php'))
    $new  = $text.Replace("FCPATH . '../app/Config/Paths.php'", "FCPATH . '../perfect-lpg/app/Config/Paths.php'")
    if ($new -eq $text) { throw 'Could not point public_html/index.php at ../perfect-lpg (line not found).' }
    New-Item -ItemType Directory -Force (Split-Path $dest) | Out-Null
    [IO.File]::WriteAllText($dest, $new)
}
# Where a repository file goes in the package, or $null when the server does not need it.
$appRootFiles = 'spark', 'preload.php', 'composer.json', 'composer.lock', 'env'
function Target-Of([string]$path) {
    $p = $path -replace '\\', '/'
    if ($p -match '^(app|system|database)/') { return "perfect-lpg/$p" }
    if ($appRootFiles -contains $p) { return "perfect-lpg/$p" }
    if ($p -match '^writable/.*(/index\.html|/\.htaccess)$' -or $p -in 'writable/index.html', 'writable/.htaccess') { return "perfect-lpg/$p" }
    if ($p -eq 'public/.htaccess') { return $null }                     # the server uses deploy/cpanel.htaccess
    if ($p -eq 'deploy/cpanel.htaccess') { return 'public_html/.htaccess' }
    if ($p -match '^public/(.+)$') { return "public_html/$($Matches[1])" }
    return $null                                                        # tests, docs, installer, ... stay out
}

# ---- Which package -------------------------------------------------------------------------------
$head = (Invoke-Git @('rev-parse', 'HEAD'))[0]
$last = if (Test-Path $mark) { (Get-Content $mark -TotalCount 1).Trim() } else { '' }
Write-Host ''
Write-Host 'PERFECT LPG - cPanel build' -ForegroundColor Cyan
Write-Host '  1  Full build    (all files incl. vendor - first install, or when unsure)'
if ($last) {
    $lastInfo = (Invoke-Git @('log', '-1', '--format=%h %cd %s', '--date=format:%d-%b-%Y %H:%M', $last))[0]
    Write-Host "  2  Changes only  (new / modified files since the last build: $lastInfo)"
} else {
    Write-Host '  2  Changes only  (new / modified files since a commit you name - no earlier build recorded)'
}
$choice = (Read-Host 'Choose 1 or 2 [1]').Trim()
$changesOnly = $choice -eq '2'

$base = ''
if ($changesOnly) {
    $prompt = if ($last) { "Compare with which commit / tag? Enter = last build ($($last.Substring(0, 7)))" } else { 'Compare with which commit / tag (e.g. the version on the server)?' }
    $base = (Read-Host $prompt).Trim()
    if (-not $base) { $base = $last }
    if (-not $base) { throw 'No commit to compare with. Run a Full build first, or enter the commit that is on the server.' }
    $base = (Invoke-Git @('rev-parse', '--verify', "$base^{commit}"))[0]
}
$dirty = Invoke-Git @('status', '--porcelain')
if ($dirty.Count) { Write-Host "Note: $($dirty.Count) uncommitted change(s) in the working folder are included." -ForegroundColor Yellow }

New-Item -ItemType Directory -Force $dist | Out-Null
$kind = if ($changesOnly) { 'changes-' } else { '' }
$zip  = Join-Path $dist "perfect-lpg-cpanel-$kind$stamp.zip"

if (-not $changesOnly) {
    # ---- Full build ------------------------------------------------------------------------------
    Step 'Preparing work folder'
    New-Item -ItemType Directory -Force $app, $web | Out-Null

    Step 'Copying application files'
    foreach ($d in 'app', 'system', 'database') { Copy-Dir (Join-Path $root $d) (Join-Path $app $d) }
    foreach ($f in $appRootFiles) {
        if (Test-Path (Join-Path $root $f)) { Copy-Item (Join-Path $root $f) $app }
    }

    # writable: folders and protection files only, so extracting never overwrites server logs, sessions or uploads
    foreach ($f in Get-ChildItem (Join-Path $root 'writable') -Recurse -File -Include 'index.html', '.htaccess' -Force) {
        Copy-One $f.FullName (Join-Path $app ($f.FullName.Substring($root.Length + 1)))
    }

    # .env template (the real .env is never packaged)
    @"
CI_ENVIRONMENT = production
app.baseURL = 'https://YOUR-DOMAIN/'

database.default.hostname = localhost
database.default.database = CPANELUSER_lpg
database.default.username = CPANELUSER_lpguser
database.default.password = CHANGE_ME
database.default.DBDriver = MySQLi
database.default.port = 3306

encryption.key =
"@ | Set-Content -Encoding ascii (Join-Path $app '.env.example')

    Step 'Copying vendor folder (no PHP or Composer needed)'
    if (-not (Test-Path (Join-Path $root 'vendor\autoload.php'))) { throw 'vendor folder is missing. Copy it from a working install first.' }
    Copy-Dir (Join-Path $root 'vendor') (Join-Path $app 'vendor')

    Step 'Preparing public_html'
    Copy-Dir (Join-Path $root 'public') $web
    # cPanel .htaccess: https + no-www redirect, LiteSpeed cache off, PHP 8.5 handler
    Copy-Item (Join-Path $PSScriptRoot 'cpanel.htaccess') (Join-Path $web '.htaccess') -Force
    Write-WebIndex (Join-Path $web 'index.php')

    $readme = @"
PERFECT LPG - cPanel FULL PACKAGE ($stamp, commit $($head.Substring(0, 7)))
=====================================
perfect-lpg/  -> extract to /home/CPANELUSER/perfect-lpg   (outside public_html)
public_html/  -> extract to /home/CPANELUSER/public_html   (index.php already points to ../perfect-lpg)

FIRST INSTALL
 1. Upload this zip to /home/CPANELUSER and Extract (File Manager, Show Hidden Files ON).
 2. PHP 8.2+ with intl, mbstring, mysqli, zip, curl, openssl.
 3. Create the MySQL database and user (ALL PRIVILEGES).
 4. Rename perfect-lpg/.env.example to .env and fill in domain + database.
 5. Permissions: folders 755, files 644 (never 777).
 6. Open https://YOUR-DOMAIN/installation

UPDATE
 1. Upload and Extract over the old files (your .env, logs, sessions and uploads are not in the zip and stay).
 2. Log in as admin > Installation page > Execute Pending Migrations (if any).
 3. Refresh the browser (Ctrl+F5).
See docs/cpanel-deployment.md for details.
"@
} else {
    # ---- Changes only ----------------------------------------------------------------------------
    Step "Finding files changed since $($base.Substring(0, 7))"
    # Compared with the working folder, so uncommitted edits are included; plus new untracked files.
    $changed = (Invoke-Git @('diff', '--name-only', '--diff-filter=ACMRT', $base)) + (Invoke-Git @('ls-files', '--others', '--exclude-standard'))
    $deleted = (Invoke-Git @('diff', '--name-only', '--diff-filter=D', $base))
    # A rename shows the old path as deleted.
    $deleted += @((Invoke-Git @('diff', '--name-status', '--diff-filter=R', $base)) | ForEach-Object { ($_ -split "`t")[1] })

    New-Item -ItemType Directory -Force $work | Out-Null
    $packed = New-Object System.Collections.Generic.List[string]
    foreach ($p in ($changed | Sort-Object -Unique)) {
        $t = Target-Of $p
        if (-not $t) { continue }
        $dest = Join-Path $work $t
        if ($t -eq 'public_html/index.php') { Write-WebIndex $dest }
        elseif ($t -eq 'public_html/.htaccess') { Copy-One (Join-Path $PSScriptRoot 'cpanel.htaccess') $dest }
        else { Copy-One (Join-Path $root $p) $dest }
        $packed.Add($t)
    }
    $removeOnServer = @($deleted | Sort-Object -Unique | ForEach-Object { Target-Of $_ } | Where-Object { $_ })

    # composer.lock changed: the libraries changed, so the whole vendor folder goes in.
    $vendorNote = ''
    if ($packed -contains 'perfect-lpg/composer.lock') {
        if (-not (Test-Path (Join-Path $root 'vendor\autoload.php'))) { throw 'composer.lock changed but the vendor folder is missing.' }
        Step 'composer.lock changed: adding the whole vendor folder'
        Copy-Dir (Join-Path $root 'vendor') (Join-Path $work 'perfect-lpg\vendor')
        $vendorNote = "`nvendor/ is included because composer.lock changed. Delete the old perfect-lpg/vendor folder on the server first, then extract.`n"
    }

    if ($packed.Count -eq 0 -and $removeOnServer.Count -eq 0) {
        Remove-Item $work -Recurse -Force -ErrorAction SilentlyContinue
        Write-Host "`nNo server files changed since $($base.Substring(0, 7)). Nothing to build." -ForegroundColor Yellow
        exit 0
    }
    $migrations = @($packed | Where-Object { $_ -like 'perfect-lpg/database/migrations/*' })
    Write-Host "  $($packed.Count) file(s) packed, $($removeOnServer.Count) to delete on the server, $($migrations.Count) new / changed migration(s)."

    $delText = if ($removeOnServer.Count) { ($removeOnServer | ForEach-Object { "   $_" }) -join "`r`n" } else { '   (none)' }
    $migText = if ($migrations.Count) { 'YES - ' + (($migrations | ForEach-Object { Split-Path $_ -Leaf }) -join ', ') } else { 'none' }
    $readme = @"
PERFECT LPG - cPanel CHANGES-ONLY PACKAGE ($stamp)
=====================================
Changes from commit $($base.Substring(0, 7)) to $($head.Substring(0, 7)): $($packed.Count) file(s).
Use it ONLY on a server that already runs commit $($base.Substring(0, 7)) (or the build made from it).
If unsure, use a Full build instead.

 1. Upload this zip to /home/CPANELUSER and Extract (File Manager, Show Hidden Files ON),
    replacing existing files. Your .env, logs, sessions and uploads are not touched.
 2. Delete these files on the server (they were removed from the app):
$delText
 3. Migrations: $migText
    Log in as admin > Installation page > Execute Pending Migrations.
 4. Refresh the browser (Ctrl+F5).
$vendorNote
FILES IN THIS PACKAGE
$(($packed | ForEach-Object { "   $_" }) -join "`r`n")
"@
}

$readme | Set-Content -Encoding ascii (Join-Path $work 'README-DEPLOY.txt')

Step 'Creating zip'
if (Test-Path $zip) { Remove-Item $zip -Force }
$items = @('README-DEPLOY.txt') + @('perfect-lpg', 'public_html' | Where-Object { Test-Path (Join-Path $work $_) })
# tar.exe writes forward-slash paths, which cPanel extracts correctly
& (Join-Path $env:SystemRoot 'System32\tar.exe') -a -c -f $zip -C $work @items
if ($LASTEXITCODE -ne 0) { throw 'tar failed' }
Remove-Item $work -Recurse -Force

# The next "Changes only" build starts from this commit.
Set-Content -Encoding ascii $mark $head

$mb = [math]::Round((Get-Item $zip).Length / 1MB, 2)
Write-Host "`nDone: $zip ($mb MB)" -ForegroundColor Green
Write-Host 'Read README-DEPLOY.txt inside the zip before uploading.'
