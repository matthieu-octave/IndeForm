[CmdletBinding()]
param(
    [Parameter(Mandatory)][string]$NodeExecutable,
    [Parameter(Mandatory)][string]$NodeModules,
    [Parameter(Mandatory)][ValidateSet('initialiser','ajouter','verifier')][string]$Mode,
    [Parameter(Mandatory)][string[]]$JournalArguments
)

$ErrorActionPreference = 'Stop'
$toolsTemp = Join-Path ([IO.Path]::GetTempPath()) ('formpilot-journal-' + [guid]::NewGuid().ToString('N'))
$modulesLink = Join-Path $toolsTemp 'node_modules'
$scriptCopy = Join-Path $toolsTemp 'journal-projet.mjs'
New-Item -ItemType Directory -Path $toolsTemp | Out-Null
try {
    New-Item -ItemType Junction -Path $modulesLink -Target $NodeModules | Out-Null
    Copy-Item -LiteralPath (Join-Path $PSScriptRoot 'journal-projet.mjs') -Destination $scriptCopy
    & $NodeExecutable $scriptCopy $Mode @JournalArguments
    if ($LASTEXITCODE -ne 0) {
        throw "Mise à jour du journal en échec (code $LASTEXITCODE)."
    }
} finally {
    if (Test-Path -LiteralPath $scriptCopy) { [IO.File]::Delete($scriptCopy) }
    if (Test-Path -LiteralPath $modulesLink) { [IO.Directory]::Delete($modulesLink) }
    [IO.Directory]::Delete($toolsTemp)
}
