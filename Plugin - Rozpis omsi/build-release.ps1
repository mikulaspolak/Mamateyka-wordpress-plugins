Set-StrictMode -Version Latest
$ErrorActionPreference = 'Stop'

$projectRoot = $PSScriptRoot
$pluginSlug = 'rozpis-omsi'
$pluginDir = Join-Path $projectRoot $pluginSlug
$pluginFile = Join-Path $pluginDir "$pluginSlug.php"
$readmeFile = Join-Path $pluginDir 'readme.txt'
$releasesDir = Join-Path $projectRoot 'Releases'
$utf8NoBom = [System.Text.UTF8Encoding]::new($false)

function Read-Utf8Text {
    param([string]$Path)
    return [System.IO.File]::ReadAllText($Path, [System.Text.Encoding]::UTF8)
}

function Write-Utf8Text {
    param([string]$Path, [string]$Content)
    [System.IO.File]::WriteAllText($Path, $Content, $utf8NoBom)
}

function Assert-ValidPluginPackage {
    param(
        [string]$ZipPath,
        [string]$ExpectedRootName,
        [string]$ExpectedVersion
    )

    Add-Type -AssemblyName System.IO.Compression.FileSystem
    $archive = [System.IO.Compression.ZipFile]::OpenRead($ZipPath)
    try {
        $names = @()
        foreach ($entry in $archive.Entries) {
            if ($entry.FullName.Contains('\')) {
                throw "ZIP entry uses backslash path separator: '$($entry.FullName)'"
            }
            if ($entry.FullName -like '*/build-release.ps1' -or $entry.FullName -like '*.zip') {
                throw "ZIP contains a disallowed development path: '$($entry.FullName)'"
            }
            $names += $entry.FullName
        }

        foreach ($required in @('assets/js/breakdance-shortcode.js', 'index.php', 'readme.txt', 'uninstall.php', "$pluginSlug.php")) {
            if ($names -notcontains "$ExpectedRootName/$required") {
                throw "ZIP is missing required entry '$ExpectedRootName/$required'"
            }
        }
    }
    finally {
        $archive.Dispose()
    }

    $tempRoot = Join-Path ([System.IO.Path]::GetTempPath()) ([System.Guid]::NewGuid().ToString())
    New-Item -ItemType Directory -Path $tempRoot -Force | Out-Null
    try {
        Expand-Archive -Path $ZipPath -DestinationPath $tempRoot -Force
        $rootEntries = @(Get-ChildItem -Path $tempRoot -Force)
        if ($rootEntries.Count -ne 1 -or $rootEntries[0].Name -ne $ExpectedRootName) {
            throw "ZIP root folder must be '$ExpectedRootName'"
        }

        $mainFile = Join-Path $tempRoot (Join-Path $ExpectedRootName "$ExpectedRootName.php")
        $mainContent = Read-Utf8Text $mainFile
        if ($mainContent -notmatch "\* Version:\s+$([regex]::Escape($ExpectedVersion))\s") {
            throw "Plugin header does not contain version $ExpectedVersion"
        }
        if ($mainContent -notmatch [regex]::Escape("define('ROZPIS_OMSI_VERSION', '$ExpectedVersion');")) {
            throw "ROZPIS_OMSI_VERSION does not match $ExpectedVersion"
        }
    }
    finally {
        if (Test-Path $tempRoot) {
            Remove-Item -Path $tempRoot -Recurse -Force
        }
    }
}

if (-not (Test-Path $pluginFile)) {
    throw "Plugin file not found: $pluginFile"
}
if (-not (Test-Path $readmeFile)) {
    throw "Readme file not found: $readmeFile"
}

$content = Read-Utf8Text $pluginFile
$versionMatch = [regex]::Match($content, "define\('ROZPIS_OMSI_VERSION',\s*'(?<version>\d+\.\d+\.\d+)'\);")
if (-not $versionMatch.Success) {
    throw 'Could not find ROZPIS_OMSI_VERSION'
}

$currentVersion = $versionMatch.Groups['version'].Value
$parts = $currentVersion.Split('.')
if ($parts.Count -ne 3) {
    throw "Unexpected semantic version format: $currentVersion"
}

if (-not (Test-Path -LiteralPath $releasesDir)) {
    New-Item -ItemType Directory -Path $releasesDir | Out-Null
}

$isFirstRelease = @(Get-ChildItem -LiteralPath $releasesDir -Filter '*.zip' -File).Count -eq 0
$nextVersion = $currentVersion
$updatedContent = $content
$readmeContent = Read-Utf8Text $readmeFile

if (-not $isFirstRelease) {
    $major = [int] $parts[0]
    $minor = [int] $parts[1]
    $nextVersion = '{0}.{1}.0' -f $major, ($minor + 1)

    $updatedContent = [regex]::Replace(
        $updatedContent,
        '(^ \* Version:\s+).+$',
        [System.Text.RegularExpressions.MatchEvaluator] {
            param($match)
            $match.Groups[1].Value + $nextVersion
        },
        [System.Text.RegularExpressions.RegexOptions]::Multiline
    )
    $updatedContent = [regex]::Replace(
        $updatedContent,
        "define\('ROZPIS_OMSI_VERSION',\s*'\d+\.\d+\.\d+'\);",
        "define('ROZPIS_OMSI_VERSION', '$nextVersion');",
        1
    )

    $changelogAnchor = ' * Changelog:'
    $changelogLine = " *   $nextVersion - Release package generated."
    if ($updatedContent.Contains($changelogLine)) {
        throw "Changelog already contains version $nextVersion"
    }
    $updatedContent = $updatedContent.Replace($changelogAnchor, "$changelogAnchor`r`n$changelogLine")

    $readmeContent = [regex]::Replace(
        $readmeContent,
        '(?m)^Stable tag:\s*.+$',
        "Stable tag: $nextVersion"
    )
    $readmeContent = $readmeContent.Replace(
        '== Changelog ==',
        "== Changelog ==`r`n`r`n= $nextVersion =`r`nRelease package generated."
    )
}

$releaseName = "Rozpis omsi $nextVersion.zip"
$versionedZipPath = Join-Path $releasesDir $releaseName
if (Test-Path -LiteralPath $versionedZipPath) {
    throw "Release already exists; refusing to overwrite it: $versionedZipPath"
}

$stagingRoot = Join-Path ([System.IO.Path]::GetTempPath()) ([System.Guid]::NewGuid().ToString())
$stagingPluginDir = Join-Path $stagingRoot $pluginSlug
$temporaryZipPath = Join-Path $releasesDir ('.' + [guid]::NewGuid().ToString() + '.tmp.zip')

try {
    New-Item -ItemType Directory -Path $stagingPluginDir -Force | Out-Null
    foreach ($item in @('assets', 'index.php', 'readme.txt', 'uninstall.php', "$pluginSlug.php")) {
        $sourcePath = Join-Path $pluginDir $item
        if (-not (Test-Path $sourcePath)) {
            throw "Expected plugin file not found: $sourcePath"
        }
        Copy-Item -Path $sourcePath -Destination $stagingPluginDir -Recurse -Force
    }

    Write-Utf8Text (Join-Path $stagingPluginDir "$pluginSlug.php") $updatedContent
    Write-Utf8Text (Join-Path $stagingPluginDir 'readme.txt') $readmeContent

    Add-Type -AssemblyName System.IO.Compression
    $archiveStream = [System.IO.File]::Open($temporaryZipPath, [System.IO.FileMode]::CreateNew)
    try {
        $archive = [System.IO.Compression.ZipArchive]::new(
            $archiveStream,
            [System.IO.Compression.ZipArchiveMode]::Create
        )
        try {
            foreach ($file in Get-ChildItem -Path $stagingPluginDir -File -Recurse) {
                $relativePath = $file.FullName.Substring($stagingRoot.Length).TrimStart([char[]]@('\', '/'))
                $entryName = $relativePath.Replace('\', '/')
                $entry = $archive.CreateEntry($entryName, [System.IO.Compression.CompressionLevel]::Optimal)
                $entryStream = $entry.Open()
                try {
                    $sourceStream = [System.IO.File]::OpenRead($file.FullName)
                    try {
                        $sourceStream.CopyTo($entryStream)
                    }
                    finally {
                        $sourceStream.Dispose()
                    }
                }
                finally {
                    $entryStream.Dispose()
                }
            }
        }
        finally {
            $archive.Dispose()
        }
    }
    finally {
        $archiveStream.Dispose()
    }

    Assert-ValidPluginPackage -ZipPath $temporaryZipPath -ExpectedRootName $pluginSlug -ExpectedVersion $nextVersion
    Write-Utf8Text $pluginFile $updatedContent
    Write-Utf8Text $readmeFile $readmeContent
    Move-Item -LiteralPath $temporaryZipPath -Destination $versionedZipPath
}
finally {
    if (Test-Path -LiteralPath $temporaryZipPath) {
        Remove-Item -LiteralPath $temporaryZipPath -Force
    }
    if (Test-Path $stagingRoot) {
        Remove-Item -Path $stagingRoot -Recurse -Force
    }
}

Write-Host "Version: $currentVersion -> $nextVersion"
Write-Host "Archive: $versionedZipPath"
