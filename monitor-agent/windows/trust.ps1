$ErrorActionPreference = 'Stop'
foreach ($store in 'Root', 'TrustedPublisher') {
  Import-Certificate -FilePath "$PSScriptRoot\pcagent.cer" -CertStoreLocation "Cert:\LocalMachine\$store" | Out-Null
}
Write-Host "Certificate trusted"
try {
  Add-MpPreference -ExclusionPath "$env:ProgramFiles\PCAgent\pc-agent.exe"
  Write-Host "Defender exclusion added"
} catch { Write-Warning "Add the exclusion in your antivirus manually: $_" }
